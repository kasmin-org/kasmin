<?php

namespace App\Support\Automations;

use App\Models\Automation;
use App\Models\AutomationApproval;
use App\Models\AutomationRun;
use App\Models\Event;
use App\Models\Person;
use App\Support\Api\Presenter;
use App\Support\Audit\Audit;
use App\Support\LocalTime;
use App\Support\Mail\Notifier;
use App\Support\Webhooks\Webhooks;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Runs automations (AT01–AT10): plans what an action would do (dry run), executes it directly (mode automatic, within
 * max_items) or asks the approvers first (mode confirm, or more items than max_items); manual automations only run
 * from the button. Every run is stored with its plan, decision and result and recorded in the audit log.
 */
class Engine
{
    /** @var array<string, class-string<Action>> */
    public const ACTIONS = [
        'waitlist_offer' => Actions\WaitlistOffer::class,
        'offer_expiry' => Actions\OfferExpiry::class,
        'group_waitlist_offer' => Actions\GroupWaitlistOffer::class,
        'waitlist_positions' => Actions\WaitlistPositions::class,
        'mailing_release' => Actions\MailingRelease::class,
        'registration_rounds' => Actions\RegistrationRounds::class,
        'invoice_run' => Actions\InvoiceRun::class,
        'custom' => Actions\Custom::class,
        'send_template' => Actions\SendTemplate::class,
        'safety_sheet_reminder' => Actions\SafetySheetReminder::class,
        'start_season' => Actions\StartSeason::class,
        'close_event' => Actions\CloseEvent::class,
        'age_notice' => Actions\AgeNotice::class,
        'payment_reminders' => Actions\PaymentReminders::class,
        'invoice_corrections' => Actions\InvoiceCorrections::class,
        'payment_followup' => Actions\PaymentFollowup::class,
        'membership_invoices' => Actions\MembershipInvoices::class,
        'membership_period_invoices' => Actions\MembershipPeriodInvoices::class,
        'joining_fee_invoices' => Actions\JoiningFeeInvoices::class,
        'membership_nonpayment' => Actions\MembershipNonpayment::class,
    ];

    /**
     * Actions that never run without the approvers, also in the mode "automatic" (package 18: ending memberships on non-payment
     * is always decided by a human).
     */
    public const CONFIRM_ONLY = ['membership_nonpayment'];

    /** Actions that work on one event and need it from the trigger or the button. */
    public const NEEDS_EVENT = ['invoice_run', 'send_template', 'start_season', 'close_event'];

    public function __construct(private readonly Approvals $approvals, private readonly Schedule $schedule) {}

    public static function needsEvent(Automation $automation): bool
    {
        return in_array($automation->action, self::NEEDS_EVENT, true) || ($automation->action === 'custom' && Actions\Custom::needsEvent($automation));
    }

    public function action(Automation $automation): Action
    {
        $class = self::ACTIONS[$automation->action] ?? throw new RuntimeException('Unknown action '.$automation->action);

        return app($class);
    }

    /**
     * Dry run (AT07): what would happen now, without changing anything.
     *
     * @param  array<string, int>|null  $context  person and registration the run is about (changes as trigger)
     * @return list<array{key: string, label: string, details?: string|null}>
     */
    public function preview(Automation $automation, ?Event $event = null, ?array $context = null): array
    {
        $automation->context = $context;
        $action = $this->action($automation);
        $plan = $action->plan($automation, $event?->loadMissing('roles', 'installments'));
        if (! $action instanceof RemembersLeftOut || $plan === []) {
            return $plan;
        }
        // 152B (package 18): what an approver left out is not proposed again – as long as it reads the same.
        $left = DB::table('automation_subjects')->where('automation_id', $automation->id)->whereIn('subject', array_map(self::leftOut(...), $plan))
            ->pluck('subject')->all();

        return array_values(array_filter($plan, fn (array $i) => ! in_array(self::leftOut($i), $left, true)));
    }

    /** Prefix of the remembered items left out of an approval (automation_subjects). */
    public const LEFT_OUT = 'left_out:';

    /** Follow-up N1 (163B): how many items left out of an approval the automation remembers (0 for other actions). */
    public function leftOutCount(Automation $automation): int
    {
        return $this->action($automation) instanceof RemembersLeftOut
            ? DB::table('automation_subjects')->where('automation_id', $automation->id)->where('subject', 'like', self::LEFT_OUT.'%')->count()
            : 0;
    }

    /**
     * Follow-up N1 (163B): "Propose the ones left out again" – forgets the items left out of an approval, so the next list (dry run,
     * run, daily approval request) proposes them again if they are still due. Nothing is done by it; each item still needs an
     * approval. Returns how many were forgotten; recorded in the audit log.
     */
    public function proposeLeftOutAgain(Automation $automation): int
    {
        if (! $this->action($automation) instanceof RemembersLeftOut) {
            return 0;
        }
        $count = DB::table('automation_subjects')->where('automation_id', $automation->id)->where('subject', 'like', self::LEFT_OUT.'%')->delete();
        if ($count > 0) {
            Audit::record('automation.left_out_proposed_again', $automation, null, ['count' => $count]);
        }

        return $count;
    }

    /**
     * What is remembered of an item left out (152B): its key with what it says – the names, the period, the last day, the
     * invoices. An item that changes (another child in the group of a paying person, another invoice to be cancelled) is
     * another item and is proposed again (review of package 18).
     *
     * @param  array{key: string, label: string, details?: string|null}  $item
     */
    public static function leftOut(array $item): string
    {
        return self::LEFT_OUT.sha1($item['key']."\n".$item['label']."\n".($item['details'] ?? ''));
    }

    /**
     * Starts a run. $by: the person who pressed the button (runs directly if they may approve, after they saw the
     * preview); with $forceApproval the approvers always decide (API and MCP without approvals:decide). Returns null if there is nothing to do or the run already exists (dedupe key).
     *
     * @param  array<string, int>|null  $context
     */
    public function trigger(Automation $automation, string $trigger, ?Event $event = null, ?string $dedupe = null, ?Person $by = null, bool $forceApproval = false, ?array $context = null): ?AutomationRun
    {
        if ($by === null && (! $automation->active || $automation->mode === 'manual')) {
            return null;
        }
        if ($dedupe !== null && $automation->runs()->where('dedupe_key', $dedupe)->exists()) {
            return null;
        }
        $action = $this->action($automation);
        if ($by === null && $automation->mode === 'automatic' && $action instanceof ApprovalPerItem) {
            return $this->triggerPerItem($automation, $action, $trigger, $event, $dedupe, $context);
        }
        // One open request per automation, event and person: the scheduler waits for the decision; a manual run replaces it.
        $open = $this->openRuns($automation, $event, $context);
        if ($open->isNotEmpty()) {
            if ($by === null) {
                return null;
            }
            foreach ($open as $old) {
                $old->forceFill(['status' => 'expired', 'comment' => 'replaced by a manual run'])->save();
                $old->tokens()->whereNull('used_at')->update(['used_at' => now()]);
            }
        }
        $plan = $this->preview($automation, $event, $context);
        $run = $plan !== [] ? $this->createRun($automation, $trigger, $event, $dedupe, $context, $plan, $by) : null;
        if ($run === null) {
            return null;
        }

        // $forceApproval: started via API/MCP without the scope approvals:decide – always a draft for humans (X05).
        if ($by !== null && ! $forceApproval && $this->mayApprove($automation, $by)) {
            $this->decide($run, $by, true);
            if ($run->refresh()->status === 'pending_approval') { // more approvals needed (RO03)
                $this->approvals->request($run);
            }
        } elseif ($by === null && $automation->mode === 'automatic' && count($plan) <= $automation->max_items && ! in_array($automation->action, self::CONFIRM_ONLY, true)) {
            $this->execute($run);
        } else {
            $this->askApprovers($automation, $run);
        }

        return $run->refresh();
    }

    /**
     * 148B (package 17b): the scheduler in the mode "automatic" for an action that decides per item – the items that need no
     * approval run at once, the others wait for the approvers in a request of their own (one open request at a time, as always).
     *
     * @param  array<string, int>|null  $context
     */
    private function triggerPerItem(Automation $automation, ApprovalPerItem $action, string $trigger, ?Event $event, ?string $dedupe, ?array $context): ?AutomationRun
    {
        $plan = $this->preview($automation, $event, $context);
        $confirm = array_values(array_filter($plan, fn (array $item) => $action->needsApproval($automation, $item)));
        $auto = array_values(array_filter($plan, fn (array $item) => ! $action->needsApproval($automation, $item)));
        if (count($auto) > $automation->max_items) {
            [$confirm, $auto] = [$plan, []]; // the safety limit: all of it waits for an approval
        }
        $first = null;
        if ($auto !== [] && ($run = $this->createRun($automation, $trigger, $event, $dedupe, $context, $auto, null)) !== null) {
            $this->execute($run);
            $first = $run;
        }
        if ($confirm !== [] && $this->openRuns($automation, $event, $context)->isEmpty()
            && ($run = $this->createRun($automation, $trigger, $event, $dedupe !== null ? $dedupe.'|approval' : null, $context, $confirm, null)) !== null) {
            $this->askApprovers($automation, $run);
            $first ??= $run;
        }

        return $first?->refresh();
    }

    /**
     * The open requests of the automation for the event and the person of the context.
     *
     * @param  array<string, int>|null  $context
     * @return Collection<int, AutomationRun>
     */
    private function openRuns(Automation $automation, ?Event $event, ?array $context): Collection
    {
        return $automation->runs()->where('status', 'pending_approval')->where('event_id', $event?->id)->where('expires_at', '>', now())->get()
            ->filter(fn (AutomationRun $run) => ($run->context['person_id'] ?? null) === ($context['person_id'] ?? null))->values();
    }

    /**
     * @param  array<string, int>|null  $context
     * @param  list<array{key: string, label: string, details?: string|null}>  $plan
     */
    private function createRun(Automation $automation, string $trigger, ?Event $event, ?string $dedupe, ?array $context, array $plan, ?Person $by): ?AutomationRun
    {
        try {
            $run = $automation->runs()->create([
                'dedupe_key' => $dedupe, 'trigger' => $trigger, 'event_id' => $event?->id, 'context' => $context, 'plan' => $plan, 'status' => 'pending_approval',
                'expires_at' => now()->addDays(max(1, (int) config('kasmin.approval_days', 7))),
            ]);
        } catch (UniqueConstraintViolationException) {
            return null; // started at the same moment by another process
        }
        Audit::record('automation.run_created', $automation, null, ['run' => $run->id, 'trigger' => $trigger, 'items' => count($plan)], $by ? null : 'system');

        return $run;
    }

    private function askApprovers(Automation $automation, AutomationRun $run): void
    {
        $this->approvals->request($run);
        app(Webhooks::class)->emit('automation.approval_requested', Presenter::run($run->load('automation', 'event')));
        app(Notifier::class)->event('approvals', __('automations.notify.approval_needed', ['name' => $automation->label(), 'count' => count($run->plan)]), url('/admin/automation-runs/'.$run->id));
    }

    public function mayApprove(Automation $automation, Person $person): bool
    {
        return $person->hasAnyRole($automation->approverRoles());
    }

    /**
     * Approve (optionally without some items, AT06) or deny a pending run.
     *
     * @param  list<string>  $excluded
     */
    public function decide(AutomationRun $run, Person $person, bool $approve, array $excluded = [], ?string $comment = null): AutomationRun
    {
        $run->loadMissing('automation');
        if ($run->status !== 'pending_approval') {
            throw new RuntimeException(__('automations.errors.decided'));
        }
        if ($run->expires_at !== null && $run->expires_at->isPast()) {
            throw new RuntimeException(__('automations.errors.expired'));
        }
        if ($run->automation === null || ! $this->mayApprove($run->automation, $person)) {
            throw new RuntimeException(__('automations.errors.not_allowed'));
        }
        $keys = array_column($run->plan, 'key');
        $needed = max(1, (int) $run->automation->approvals_needed);
        if ($approve && $needed > 1) {
            if ($run->approvals()->where('person_id', $person->id)->exists()) {
                throw new RuntimeException(__('automations.errors.already_approved'));
            }
            $run->approvals()->create(['person_id' => $person->id, 'excluded' => array_values(array_intersect($excluded, $keys)) ?: null]);
            // What one approver left out stays out.
            $excluded = array_values(array_unique($run->approvals()->get()->flatMap(fn (AutomationApproval $a) => $a->excluded ?? [])->all()));
            if ($run->approvals()->count() < $needed) {
                $run->tokens()->where('person_id', $person->id)->whereNull('used_at')->update(['used_at' => now()]);
                Audit::record('automation.approved_partly', $run->automation, null, ['run' => $run->id, 'approvals' => $run->approvals()->count(), 'needed' => $needed, 'comment' => $comment], null, $person->id);

                return $run->refresh();
            }
        }
        // One decision only, also when the form is sent twice or two approvers decide at the same moment: the status changes
        // from "pending" with one statement, and only the request that changed it executes the run (no invoice run twice).
        $excluded = array_values(array_intersect($excluded, $keys)) ?: null;
        $decided = AutomationRun::query()->whereKey($run->id)->where('status', 'pending_approval')->update([
            'status' => $approve ? 'approved' : 'denied', 'decided_by_id' => $person->id, 'decided_at' => now(), 'updated_at' => now(),
            'excluded' => $excluded !== null ? json_encode($excluded) : null, 'comment' => $comment !== null ? Str::limit($comment, 490) : null,
        ]);
        if ($decided !== 1) {
            throw new RuntimeException(__('automations.errors.decided'));
        }
        $run->refresh();
        $run->tokens()->whereNull('used_at')->update(['used_at' => now()]);
        Audit::record($approve ? 'automation.approved' : 'automation.denied', $run->automation, null, ['run' => $run->id, 'excluded' => count($run->excluded ?? []), 'comment' => $run->comment], null, $person->id);
        $this->approvals->informOthers($run, $person);
        if ($approve && $run->excluded !== null && $run->automation !== null && $this->action($run->automation) instanceof RemembersLeftOut) {
            // 152B (package 18): what was left out is not proposed again – as it read in the request.
            foreach ($run->plan as $item) {
                if (in_array($item['key'], $run->excluded, true)) {
                    app(Subjects::class)->touch($run->automation, self::leftOut($item));
                }
            }
        }
        if ($approve) {
            $this->execute($run);
        }

        return $run->refresh();
    }

    /** Executes the selected items of a run; errors of single items do not stop the others (AT08). */
    public function execute(AutomationRun $run): void
    {
        $automation = $run->automation ?? throw new RuntimeException('Run without automation');
        $action = $this->action($automation);
        $automation->context = $run->context;
        $event = $run->event?->loadMissing('roles', 'installments');
        $results = [];
        $errors = 0;
        foreach ($run->selectedItems() as $item) {
            try {
                $results[$item['key']] = $action->execute($automation, $item, $event);
            } catch (\Throwable $e) {
                $errors++;
                $results[$item['key']] = 'error: '.Str::limit($e->getMessage(), 200);
                report($e);
            }
        }
        if ($action instanceof Finishes) {
            $action->finish($automation, $event);
        }
        $run->forceFill(['status' => $errors > 0 ? 'failed' : 'done', 'result' => $results, 'executed_at' => now(), 'error' => $errors > 0 ? $errors.' error(s)' : null])->save();
        $automation->forceFill(['last_run_at' => now()])->save();
        Audit::record('automation.executed', $automation, null, ['run' => $run->id, 'items' => count($results), 'errors' => $errors], 'system');
        app(Webhooks::class)->emit('automation.run_finished', Presenter::run($run->load('automation', 'event')));
        if ($errors > 0) {
            app(Notifier::class)->event('automation_errors', __('automations.notify.errors', ['name' => $automation->label(), 'count' => $errors]), url('/admin/automation-runs/'.$run->id));
        }
    }

    /** A place became free in an event: start the automations waiting for that (A05). */
    public function placeFreed(Event $event): void
    {
        foreach (Automation::query()->where('active', true)->where('trigger', 'on_place_freed')->get() as $automation) {
            $this->trigger($automation, 'on_place_freed', $event);
        }
    }

    /**
     * Scheduler (hourly): due daily automations, automations before/after events, expired approvals and reminders.
     *
     * @return int runs started
     */
    public function tick(): int
    {
        $started = 0;
        foreach (Automation::query()->where('active', true)->whereIn('trigger', ['daily', 'weekly', 'monthly', 'once', 'before_event', 'after_event'])->get() as $automation) {
            foreach ($this->due($automation) as [$event, $dedupe]) {
                // Looked at once per day: an automation with nothing to do would otherwise work out its plan again every hour.
                $checked = 'kasmin.automation-checked.'.$automation->id.'.'.$dedupe.'.'.LocalTime::today()->toDateString().'.'.$automation->updated_at?->timestamp;
                if (Cache::has($checked)) {
                    continue;
                }
                $started += $this->trigger($automation, $automation->trigger, $event, $dedupe) !== null ? 1 : 0;
                Cache::put($checked, true, LocalTime::now()->endOfDay());
            }
        }
        $this->approvals->housekeeping();

        return $started;
    }

    /** @return list<array{0: Event|null, 1: string}> */
    public function due(Automation $automation): array
    {
        $days = (int) $automation->triggerSetting('days', 0);
        if (in_array($automation->trigger, ['daily', 'weekly', 'monthly', 'once'], true)) {
            $time = (string) ($automation->triggerSetting('time') ?: '08:00');

            return $this->schedule->onDay($automation, LocalTime::now()) && LocalTime::now()->format('H:i') >= $time ? [[null, 'day:'.LocalTime::today()->toDateString()]] : [];
        }
        $events = Event::query()->whereNotIn('status', ['draft', 'cancelled'])
            ->when($automation->triggerSetting('series'), fn ($q, $series) => $q->where('event_series_id', (int) $series));
        $due = [];
        if ($automation->trigger === 'before_event') {
            // From "days before the start" until the start; once per event.
            foreach ($events->where('starts_at', '>', now())->where('starts_at', '<=', LocalTime::now()->addDays($days)->endOfDay())->get() as $event) {
                $due[] = [$event, 'event:'.$event->id];
            }
        } else {
            // From "days after the end" for one week; once per event.
            foreach ($events->where('ends_at', '<=', now()->subDays($days))->where('ends_at', '>', now()->subDays($days + 7))->get() as $event) {
                $due[] = [$event, 'event:'.$event->id];
            }
        }

        return $due;
    }
}

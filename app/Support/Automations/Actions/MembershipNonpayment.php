<?php

namespace App\Support\Automations\Actions;

use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\Membership;
use App\Models\Person;
use App\Support\Automations\Action;
use App\Support\Automations\Finishes;
use App\Support\Automations\RemembersLeftOut;
use App\Support\Finance\NonPayment;
use App\Support\Mail\Composer;
use App\Support\Mail\Notifier;
use Illuminate\Support\Carbon;

/**
 * Package 18: ends the memberships whose fee is not paid some days after the last reminder (NonPayment) – always after the
 * approval of the approvers (Engine::CONFIRM_ONLY), like the payment reminders: the list names every membership with its last day
 * and what is cancelled; one click ends them all, single ones can be left out. The member, or its legal guardians, get the mail
 * "Membership ended on non-payment"; the administrators a summary of the run (notification "Memberships ended").
 */
class MembershipNonpayment implements Action, Finishes, RemembersLeftOut
{
    /** @var list<int> invoices cancelled in this run: a second child on the same invoice still ends */
    private array $cancelledNow = [];

    /** @var list<string> what this run ended, for the summary */
    private array $ended = [];

    public function __construct(private readonly NonPayment $nonPayment, private readonly Composer $composer) {}

    public function plan(Automation $automation, ?Event $event): array
    {
        return array_map(fn (array $c) => [
            'key' => 'membership:'.$c['membership']->id.':'.$c['ends_on'],
            'label' => (string) __('memberships.nonpayment.item', ['name' => $c['membership']->person?->fullName(), 'type' => $c['membership']->type?->label()]),
            'details' => $this->details($c),
        ], $this->nonPayment->pending());
    }

    /** @param  array{invoice: Invoice, ends_on: string, since: string, cancelled: list<string>, others: list<string>, paid_joining: list<string>}  $c */
    private function details(array $c): string
    {
        $text = (string) __('memberships.nonpayment.details', ['date' => Carbon::parse($c['ends_on'])->isoFormat('L'), 'invoice' => $c['invoice']->number,
            'open' => Invoice::money($c['invoice']->openCents(), $c['invoice']->currency), 'since' => Carbon::parse($c['since'])->isoFormat('L')]);
        if ($c['cancelled'] !== []) {
            $text .= ' · '.__('memberships.nonpayment.cancels', ['numbers' => implode(', ', $c['cancelled'])]);
        }
        if ($c['others'] !== []) {
            $text .= ' · '.__('memberships.nonpayment.others', ['names' => implode(', ', $c['others'])]);
        }
        if ($c['paid_joining'] !== []) {
            $text .= ' · '.__('memberships.nonpayment.paid_joining', ['numbers' => implode(', ', $c['paid_joining'])]); // N1 (164B)
        }

        return $text;
    }

    public function execute(Automation $automation, array $item, ?Event $event): string
    {
        if (preg_match('/^membership:(\d+):(\d{4}-\d{2}-\d{2})$/', $item['key'], $m) !== 1) {
            return 'skipped: unknown item';
        }
        $done = $this->nonPayment->end((int) $m[1], $m[2], $this->cancelledNow);
        if ($done === null) {
            return 'skipped: changed meanwhile';
        }
        array_push($this->cancelledNow, ...array_map(fn (Invoice $i) => $i->id, $done['cancel']));
        $membership = $done['membership'];
        $this->ended[] = (string) __('memberships.nonpayment.summary_line', ['name' => $membership->person?->fullName(), 'type' => $membership->type?->label(),
            'date' => Carbon::parse($done['ends_on'])->isoFormat('L'), 'numbers' => $done['cancelled'] !== [] ? implode(', ', $done['cancelled']) : '–']);
        $mails = $this->notify($membership, $done['invoice'], $done['cancelled']);

        return 'ended on '.$done['ends_on'].($done['cancelled'] !== [] ? ', cancelled '.implode(', ', $done['cancelled']) : '').', '.$mails.' mail(s)';
    }

    /**
     * The mail to the member, or to its legal guardians (P38) – by post for people who get letters.
     *
     * @param  list<string>  $cancelled
     */
    private function notify(Membership $membership, Invoice $invoice, array $cancelled): int
    {
        $member = $membership->person;
        if (! $member instanceof Person) {
            return 0;
        }
        $sent = 0;
        $guardians = $member->guardians()->get()->all();
        foreach ($guardians !== [] ? $guardians : [$member] as $recipient) {
            $mail = $this->composer->queue('membership_ended_nonpayment', $recipient, ['children' => [$member], 'membership' => $membership,
                'membership_end' => ['invoice' => (string) $invoice->number, 'cancelled' => $cancelled]]);
            $sent += $mail !== null ? 1 : 0;
        }

        return $sent;
    }

    /** One summary of the run for the administrators (and everybody who subscribed to "Memberships ended"). */
    public function finish(Automation $automation, ?Event $event): void
    {
        if ($this->ended === []) {
            return;
        }
        $run = $automation->runs()->where('status', 'approved')->latest('id')->first();
        app(Notifier::class)->event('membership_ends', trans_choice('memberships.nonpayment.summary', count($this->ended), ['count' => count($this->ended), 'list' => implode('; ', $this->ended)]),
            $run instanceof AutomationRun ? url('/admin/automation-runs/'.$run->id) : url('/admin/automation-runs'));
        $this->ended = [];
        $this->cancelledNow = [];
    }
}

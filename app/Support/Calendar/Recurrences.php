<?php

namespace App\Support\Calendar;

use App\Models\Event;
use App\Models\EventRecurrence;
use App\Models\EventRole;
use App\Models\ExpenseClaim;
use App\Models\Invoice;
use App\Support\Audit\Audit;
use App\Support\Auth\Permissions;
use App\Support\Events\DayShift;
use App\Support\Events\EventCopier;
use App\Support\Events\Organisers;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Recurring dates (V14). A recurrence is made from an event: every further date is a copy of it with everything that is
 * configured (roles, prices, payment plan, questions, registration rounds, documents, flat rates), its dates moved by the
 * same number of days. Each date stays an event of its own: it is moved, cancelled or changed alone, and has its own
 * registrations. What changes for more than one date:
 *
 * - apply(): details of one date (title, place, times, texts …) for the following dates or all dates, and – only for dates
 *   nobody is registered for – its configuration;
 * - change(): a new rule from a day on – extend, end earlier, another pattern. Dates that no longer fit are removed while they
 *   have no registrations, invoices or bookings; otherwise they stay and are named in the answer;
 * - dissolve(): the dates become single events.
 */
class Recurrences
{
    /** Columns of an event that apply() never carries over: identity, the day, state and links of the date itself. */
    private const array OWN = ['id', 'public_id', 'created_at', 'updated_at', 'status', 'status_checked_at', 'reserve_reminded_at', 'deferrals_held', 'is_template', 'recurrence_id', 'recurrence_date', 'starts_at', 'ends_at'];

    /** Date columns that move with the day of each date (as when copying). */
    private const array RELATIVE = ['age_reference_date', 'answers_until', 'reserve_reminder_on', 'announce_at', 'registration_opens_at', 'registration_closes_at'];

    public function __construct(private readonly EventCopier $copier) {}

    /**
     * The days a rule gives for an event, and which of them already have a date of its recurrence.
     *
     * @param  array<string, mixed>  $rule
     * @return list<CarbonImmutable>
     */
    public function preview(Event $event, array $rule): array
    {
        return RecurrenceRule::fromInput($rule, LocalTime::date($event->starts_at))->dates(); // N7 (226B): the local day of the start
    }

    /**
     * Makes the further dates of an event by a rule: one copy per day after the first, at the same time of day.
     *
     * @param  array<string, mixed>  $rule
     *
     * @throws ValidationException
     */
    public function create(Event $event, array $rule): EventRecurrence
    {
        // Whoever repeats an event creates events: the right to create them and to edit this one (V14).
        if (Auth::user() !== null && (! Permissions::currentCreatesEvents() || ! Permissions::currentEvent($event->id, 'edit'))) {
            throw new AuthorizationException(__('calendar.recurrence.errors.rights'));
        }
        if ($event->is_template || $event->getAttribute('recurrence_id') !== null) {
            throw ValidationException::withMessages(['event' => __('calendar.recurrence.errors.already')]);
        }
        $parsed = RecurrenceRule::fromInput($rule, LocalTime::date($event->starts_at));
        $days = $parsed->dates();
        if (count($days) < 2) {
            throw ValidationException::withMessages(['until' => __('calendar.recurrence.errors.no_dates')]);
        }

        return DB::transaction(function () use ($event, $parsed, $days) {
            // Two requests at the same time (e.g. the button pressed twice) would make the dates twice: the event is locked
            // and checked again.
            if (Event::query()->whereKey($event->id)->lockForUpdate()->value('recurrence_id') !== null) {
                throw ValidationException::withMessages(['event' => __('calendar.recurrence.errors.already')]);
            }
            $recurrence = EventRecurrence::query()->create($parsed->columns() + ['source_event_id' => $event->id, 'created_by_id' => Auth::id()]);
            $event->forceFill(['recurrence_id' => $recurrence->id, 'recurrence_date' => $parsed->startsOn->toDateString()])->save();
            foreach (array_slice($days, 1) as $day) {
                $this->copy($event, $recurrence, $day);
            }
            Audit::record('event.recurrence_created', $event, null, ['recurrence' => $recurrence->id, 'rule' => $parsed->describe(), 'dates' => count($days)]);

            return $recurrence;
        });
    }

    /**
     * A new rule from a day on: the dates on or after it that the rule no longer gives are removed while nobody is registered
     * (and no invoice or booking names them) – otherwise they stay; the days the rule gives that have no date yet get one, copied
     * from the last date before the day (or the first one that stays).
     *
     * @param  array<string, mixed>  $rule
     * @return array{added: list<string>, removed: list<string>, kept: list<array{date: string, title: string, reason: string}>}
     *
     * @throws ValidationException
     */
    public function change(EventRecurrence $recurrence, array $rule, Carbon|CarbonImmutable $from, bool $dryRun = false): array
    {
        $this->guard($recurrence);
        $given = RecurrenceRule::fromInput($rule, $from);
        if ($dryRun) {
            return $this->plan($recurrence, $given, $from, false)['result'];
        }

        return DB::transaction(function () use ($recurrence, $given, $from) {
            // Two changes at the same time would add the same days twice: the recurrence is locked, the plan made after it.
            EventRecurrence::query()->whereKey($recurrence->id)->lockForUpdate()->first();
            ['result' => $result, 'parsed' => $parsed, 'remove' => $remove, 'missing' => $missing, 'source' => $source] = $this->plan($recurrence, $given, $from, true);
            foreach ($remove as $event) {
                $event->delete();
            }
            foreach ($missing as $day) {
                /** @var Event $source */
                $this->copy($source, $recurrence, CarbonImmutable::parse($day));
            }
            $recurrence->fill($parsed->columns())->save();
            Audit::record('event.recurrence_changed', $recurrence->source ?? $source, null, ['recurrence' => $recurrence->id, 'rule' => $parsed->describe(),
                'added' => count($result['added']), 'removed' => count($result['removed']), 'kept' => count($result['kept'])]);

            return $result;
        });
    }

    /**
     * What a new rule from a day on does. With $lock (inside the transaction of the change) the roles of every date to remove
     * are locked before it is checked: a registration locks the role it is made for (App\Support\Events\Registrations), so
     * one that comes in at the same time keeps the date instead of being deleted with it.
     *
     * @return array{result: array{added: list<string>, removed: list<string>, kept: list<array{date: string, title: string, reason: string}>}, parsed: RecurrenceRule, remove: list<Event>, missing: list<string>, source: Event|null}
     *
     * @throws ValidationException
     */
    private function plan(EventRecurrence $recurrence, RecurrenceRule $given, Carbon|CarbonImmutable $from, bool $lock): array
    {
        $first = $recurrence->events()->first();
        if ($first !== null && CarbonImmutable::parse($from->toDateString())->lt(CarbonImmutable::parse(LocalTime::date($first->starts_at)->toDateString()))) {
            throw ValidationException::withMessages(['from' => __('calendar.recurrence.errors.from')]);
        }
        // The new rule starts on its first day that fits the pattern, and is kept with it as first day.
        $parsed = $given->anchored() ?? $given;
        $days = $given->anchored()?->dates() ?? [];
        $wanted = array_map(fn (CarbonImmutable $d) => $d->toDateString(), $days);
        $dates = $recurrence->events()->get();
        $fromDay = $from->toDateString();
        $later = $dates->filter(fn (Event $e) => $this->day($e) >= $fromDay);
        $result = ['added' => [], 'removed' => [], 'kept' => []];
        $remove = [];
        foreach ($later as $event) {
            if (in_array($this->day($event), $wanted, true)) {
                continue;
            }
            if ($lock) {
                EventRole::query()->where('event_id', $event->id)->lockForUpdate()->get();
            }
            $reason = $this->blocker($event);
            if ($reason === null) {
                $remove[] = $event;
                $result['removed'][] = $this->day($event);
            } else {
                $result['kept'][] = ['date' => $this->day($event), 'title' => $event->title, 'reason' => $reason];
            }
        }
        $have = $later->map(fn (Event $e) => $this->day($e))->all();
        $missing = array_values(array_diff($wanted, $have));
        $result['added'] = $missing;
        // At most MAX_DATES dates in a recurrence, also when it is extended again and again.
        $total = $dates->count() - count($remove) + count($missing);
        if ($total > RecurrenceRule::MAX_DATES) {
            throw ValidationException::withMessages(['count' => __('calendar.recurrence.errors.too_many', ['count' => $total, 'max' => RecurrenceRule::MAX_DATES])]);
        }
        $source = $dates->filter(fn (Event $e) => $this->day($e) < $fromDay)->last()
            ?? $later->first(fn (Event $e) => ! in_array($e, $remove, true)) ?? $recurrence->source ?? $dates->first();
        if ($source === null && $missing !== []) {
            throw ValidationException::withMessages(['from' => __('calendar.recurrence.errors.no_source')]);
        }

        return ['result' => $result, 'parsed' => $parsed, 'remove' => $remove, 'missing' => $missing, 'source' => $source];
    }

    /**
     * Carries details of a date over to the following dates (scope "following", from its day on) or to all dates ("all"):
     * the columns named (or every detail with ['*']); the time of day and the length; dates such as "registration opens"
     * moved with the day of each date. With $configuration also roles, prices, payment plan, questions, registration
     * rounds, documents and flat rates – but only for dates nobody is registered for and that have no invoices (the others
     * keep theirs: configuration_kept). Cancelled and finished dates are left alone, and so are dates the person may not edit.
     *
     * @param  list<string>  $fields
     * @return array{changed: list<string>, skipped: list<array{date: string, title: string, reason: string}>, configuration_kept: list<array{date: string, title: string, reason: string}>}
     */
    public function apply(Event $from, string $scope, array $fields, bool $configuration = false, bool $dryRun = false): array
    {
        $recurrence = $from->getAttribute('recurrence_id') !== null ? EventRecurrence::query()->find((int) $from->getAttribute('recurrence_id')) : null;
        if ($recurrence === null) {
            throw ValidationException::withMessages(['event' => __('calendar.recurrence.errors.none')]);
        }
        if (Auth::user() !== null && ! Permissions::currentEvent($from->id, 'edit')) {
            throw new AuthorizationException(__('calendar.recurrence.errors.rights'));
        }
        if (! in_array($scope, ['following', 'all'], true)) {
            throw ValidationException::withMessages(['scope' => __('calendar.recurrence.errors.scope')]);
        }
        $columns = $this->columns($from, $fields);
        $targets = $recurrence->events()->whereKeyNot($from->id)->get()
            ->filter(fn (Event $e) => $scope === 'all' || $e->starts_at->gte($from->starts_at));
        $result = ['changed' => [], 'skipped' => [], 'configuration_kept' => []];
        $user = Auth::user();
        $plan = [];
        foreach ($targets as $target) {
            $reason = match (true) {
                in_array($target->status, ['cancelled', 'finished', 'archived'], true) => 'closed',
                $user !== null && ! Permissions::currentEvent($target->id, 'edit') => 'rights',
                default => null,
            };
            if ($reason !== null) {
                $result['skipped'][] = ['date' => $this->day($target), 'title' => $target->title, 'reason' => (string) __('calendar.recurrence.skipped.'.$reason)];

                continue;
            }
            // Registrations keep the configuration they were made with, assigned flat rates stay; the details still change.
            $keeps = $configuration ? $this->keepsConfiguration($target) : null;
            $parts = $configuration && $keeps === null;
            if ($keeps !== null) {
                $result['configuration_kept'][] = ['date' => $this->day($target), 'title' => $target->title, 'reason' => $keeps];
            }
            if ($columns === [] && ! $parts) {
                continue;
            }
            $plan[] = [$target, $parts];
            $result['changed'][] = $this->day($target);
        }
        if ($dryRun || $plan === []) {
            return $result;
        }

        return DB::transaction(function () use ($from, $plan, $columns, $configuration, $result, $recurrence, $scope) {
            foreach ($plan as [$target, $parts]) {
                // A registration locks its role (App\Support\Events\Registrations): one that came in since the check keeps
                // the configuration it was made with.
                if ($parts) {
                    // The flat rates are assigned under a lock of the event (App\Support\Accounting\FlatRates), first the event.
                    Event::query()->whereKey($target->id)->lockForUpdate()->first();
                    EventRole::query()->where('event_id', $target->id)->lockForUpdate()->get();
                    if (($keeps = $this->keepsConfiguration($target)) !== null) {
                        $parts = false;
                        $result['configuration_kept'][] = ['date' => $this->day($target), 'title' => $target->title, 'reason' => $keeps];
                        if ($columns === []) {
                            $result['changed'] = array_values(array_diff($result['changed'], [$this->day($target)]));
                        }
                    }
                }
                if ($columns !== []) {
                    $this->carry($from, $target, $columns);
                }
                if ($parts) {
                    $this->copier->replaceParts($from, $target);
                }
            }
            Audit::record('event.recurrence_applied', $from, null, ['recurrence' => $recurrence->id, 'scope' => $scope, 'fields' => $columns, 'configuration' => $configuration, 'dates' => count($result['changed'])]);

            return $result;
        });
    }

    /**
     * Whether the logged-in person may change the rule or dissolve the recurrence: that creates and removes dates, so it needs
     * the right to create events and to edit every date (a date somebody else organises now is not removed by the organiser).
     * Commands and the scheduler have nobody logged in.
     */
    public function mayChange(EventRecurrence $recurrence): bool
    {
        if (Auth::user() === null) {
            return true;
        }

        return Permissions::currentCreatesEvents() && $recurrence->events()->pluck('id')->every(fn ($id) => Permissions::currentEvent((int) $id, 'edit'));
    }

    /** @throws AuthorizationException */
    private function guard(EventRecurrence $recurrence): void
    {
        if (! $this->mayChange($recurrence)) {
            throw new AuthorizationException(__('calendar.recurrence.errors.rights'));
        }
    }

    /** The dates become single events; nothing else changes. */
    public function dissolve(EventRecurrence $recurrence): int
    {
        $this->guard($recurrence);

        return DB::transaction(function () use ($recurrence) {
            $count = 0;
            foreach ($recurrence->events()->get() as $event) {
                $event->forceFill(['recurrence_id' => null, 'recurrence_date' => null])->save();
                $count++;
            }
            Audit::record('event.recurrence_dissolved', $recurrence->source, null, ['recurrence' => $recurrence->id, 'dates' => $count]);
            $recurrence->delete();

            return $count;
        });
    }

    /**
     * Why a date cannot be removed: registrations, invoices or bookings name it. Null: it can.
     */
    public function blocker(Event $event): ?string
    {
        return match (true) {
            $event->participations()->exists() => (string) __('calendar.recurrence.skipped.registrations'),
            Invoice::query()->where('event_id', $event->id)->exists(), Event::namedByAccounting($event->id) => (string) __('calendar.recurrence.skipped.booked'),
            default => null,
        };
    }

    /** The day of the rule a date stands for (it stays when the date is moved). */
    public function day(Event $event): string
    {
        $date = $event->getAttribute('recurrence_date');

        return $date !== null ? Carbon::parse((string) $date)->toDateString() : LocalTime::date($event->starts_at)->toDateString();
    }

    /**
     * Why the configuration of a date is left as it is: it has registrations or invoices, or a flat rate of it is assigned
     * (a rate somebody has is never removed, R39 – also not for a person who is not registered, e.g. a driver). Null: it
     * can be replaced.
     */
    private function keepsConfiguration(Event $event): ?string
    {
        return match (true) {
            $event->participations()->exists(), Invoice::query()->where('event_id', $event->id)->exists() => (string) __('calendar.recurrence.skipped.registrations'),
            ExpenseClaim::query()->where('event_id', $event->id)->whereNotNull('event_flat_rate_id')->where('status', '!=', 'rejected')->exists() => (string) __('calendar.recurrence.skipped.flat_rates'),
            default => null,
        };
    }

    /**
     * The columns to carry over: the ones named that are details of an event, or all of them.
     *
     * @param  list<string>  $fields
     * @return list<string>
     */
    private function columns(Event $from, array $fields): array
    {
        $details = array_values(array_diff(array_keys($from->getAttributes()), self::OWN));
        // Who may not choose the organiser does not carry it over either (App\Support\Events\Organisers).
        if (! Organisers::currentMayChooseAnyone() && Auth::user() !== null) {
            $details = array_values(array_diff($details, ['organiser_id']));
        }
        // The time of day and the length belong to the details too.
        $details[] = 'time';

        return in_array('*', $fields, true) ? $details : array_values(array_intersect($details, $fields));
    }

    /** @param  list<string>  $columns */
    private function carry(Event $from, Event $target, array $columns): void
    {
        $days = DayShift::days($from->starts_at, $target->starts_at); // N7 (226B): local calendar days
        foreach ($columns as $column) {
            if ($column === 'time') {
                $start = DayShift::atTimeOf($target->starts_at, $from->starts_at); // the local time of day
                $target->setAttribute('ends_at', $start->copy()->addSeconds((int) $from->starts_at->diffInSeconds($from->ends_at)));
                $target->setAttribute('starts_at', $start);
            } elseif (in_array($column, self::RELATIVE, true)) {
                $target->setAttribute($column, DayShift::column($from, $column, $days));
            } else {
                // Raw values: casts must not encode JSON a second time.
                $target->setRawAttributes([$column => $from->getAttributes()[$column] ?? null] + $target->getAttributes());
            }
        }
        $target->save();
    }

    private function copy(Event $source, EventRecurrence $recurrence, CarbonImmutable $day): Event
    {
        $copy = $this->copier->copy($source, $source->title, Carbon::parse($day->toDateString())->setTimeFrom($source->starts_at));
        $copy->forceFill(['recurrence_id' => $recurrence->id, 'recurrence_date' => $day->toDateString(), 'status' => $this->status($source, $copy)])->save();

        return $copy;
    }

    /**
     * The status of a new date: that of the event it is copied from while it is a draft, announced or open – but no earlier
     * than its own dates allow (announced from "announce on", open from "registration opens", which the status by date
     * then sets); a source that is closed, running or over gives "announced".
     */
    private function status(Event $source, Event $copy): string
    {
        $status = in_array($source->status, ['draft', 'announced', 'open'], true) ? $source->status : 'announced';
        if ($status === 'open' && $copy->registration_opens_at?->isFuture()) {
            $status = 'announced';
        }
        if ($status === 'announced' && $copy->announce_at?->isFuture()) {
            $status = 'draft';
        }

        return $status;
    }
}

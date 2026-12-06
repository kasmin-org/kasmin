<?php

namespace App\Support\Accounting;

use App\Models\CostCenter;
use App\Models\Event;
use App\Models\EventFlatRate;
use App\Models\EventRole;
use App\Models\ExpenseClaim;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Auth\Permissions;
use App\Support\Lists\EventLists;
use App\Support\LocalTime;
use App\Support\Mail\Notifier;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Flat rates of an event (Pauschalen, R39): every event has its own list (e.g. mileage 0.42 per km, an extra night 25.00,
 * meals 15.00 per day), each with an expense account and optionally a cost centre. Only the administration – who may
 * edit the event, and the finance roles that may edit – sets them up and assigns a rate to a person, once per rate, with
 * a quantity. That makes an expense claim, paid out or waived as a donation like every other. It is approved at once when
 * the assigning person may approve it (finance – edit, and the four-eyes principle allows it: with the principle on, the
 * one who assigns never approves). The list can be copied from the latest event of the same series.
 */
class FlatRates
{
    public function __construct(private readonly ExpenseClaims $claims) {}

    /** Who may set up and assign the flat rates of an event. */
    public static function mayManage(Person $user, Event $event): bool
    {
        return Permissions::allowsEvent($user, $event->id, 'edit') || Permissions::allows($user, 'finance', 'edit');
    }

    /**
     * Whom a person may assign rates to: anybody when they may see the people (the finance roles see them anyway), else only
     * the team of the event – a leader of one event does not look up everybody of the organisation through this form.
     */
    public static function mayChooseAnybody(Person $user): bool
    {
        return Permissions::allows($user, 'people', 'view') || Permissions::allows($user, 'finance', 'edit');
    }

    /** Names are unique within an event, whatever the upper and lower case and the spaces (compared in PHP: MariaDB and SQLite differ). */
    public static function normalise(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name)));
    }

    /**
     * A rate checked and cleaned: name, amount per unit in cents, unit, expense account and cost centre (null: the
     * standard expense account, the cost centre of the event).
     *
     * @param  array<string, mixed>  $data
     * @return array{name: string, amount_cents: int, unit: string|null, account_id: int|null, cost_center_id: int|null}
     */
    public function clean(Event $event, array $data, ?EventFlatRate $except = null, bool $unique = true): array
    {
        $name = mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) ($data['name'] ?? ''))), 0, 80);
        if ($name === '') {
            throw AccountingException::because('flat_rate_name');
        }
        if ($unique && $event->flatRates()->get()->contains(fn (EventFlatRate $rate) => $rate->id !== $except?->id && self::normalise($rate->name) === self::normalise($name))) {
            throw AccountingException::because('flat_rate_taken', ['name' => $name]);
        }
        $cents = (int) ($data['amount_cents'] ?? 0);
        if ($cents <= 0 || $cents > 10_000_000) {
            throw AccountingException::because('expense_amount');
        }
        // Q18: a standard unit, any unit typed in, or none (a fixed amount).
        $unit = EventFlatRate::normaliseUnit($data['unit'] ?? null);
        if ($unit !== null && mb_strlen($unit) > EventFlatRate::UNIT_LENGTH) {
            throw AccountingException::because('flat_rate_unit_length', ['max' => EventFlatRate::UNIT_LENGTH]);
        }
        $account = $data['account_id'] ?? null;
        if ($account !== null && $account !== '' && ExpenseClaims::expenseAccounts()->firstWhere('id', (int) $account) === null) {
            throw AccountingException::because('expense_account');
        }
        $center = $data['cost_center_id'] ?? null;
        if ($center !== null && $center !== '' && ! CostCenter::query()->whereKey((int) $center)->exists()) {
            throw AccountingException::because('flat_rate_cost_center');
        }

        return ['name' => $name, 'amount_cents' => $cents, 'unit' => $unit, 'account_id' => $account !== null && $account !== '' ? (int) $account : null,
            'cost_center_id' => $center !== null && $center !== '' ? (int) $center : null];
    }

    /** @param  array<string, mixed>  $data */
    public function create(Event $event, array $data): EventFlatRate
    {
        return DB::transaction(function () use ($event, $data) {
            self::lock($event); // two people adding the same name at once: the second one sees the first

            return $event->flatRates()->create($this->clean($event, $data) + ['sort' => (int) $event->flatRates()->max('sort') + 1]);
        });
    }

    /** Inside a transaction: the event locked, so that changes of its list and assignments wait for each other. */
    private static function lock(Event $event): void
    {
        Event::query()->whereKey($event->id)->lockForUpdate()->first();
    }

    /**
     * Changes a rate. Claims made from it keep their amount: a change counts for the next assignments only.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(EventFlatRate $rate, array $data): EventFlatRate
    {
        DB::transaction(function () use ($rate, $data) {
            self::lock($rate->event);
            $rate->update($this->clean($rate->event, $data, $rate));
        });

        return $rate;
    }

    /** Deletes a rate that nobody has (a rejected claim does not count); checked again after the lock. */
    public function delete(EventFlatRate $rate): void
    {
        DB::transaction(function () use ($rate) {
            self::lock($rate->event);
            if (EventFlatRate::query()->whereKey($rate->id)->lockForUpdate()->first() === null) {
                return; // deleted in the meantime
            }
            if ($rate->assignments()->exists()) {
                throw AccountingException::because('flat_rate_in_use', ['name' => $rate->name]);
            }
            $rate->delete();
        });
    }

    /**
     * Replaces the list of an event, in the order given (REST, MCP): a rate with an id is changed, one without is new,
     * one that is not listed is removed – refused while somebody has it.
     *
     * @param  list<array<string, mixed>>  $rates
     */
    public function replace(Event $event, array $rates): void
    {
        $seen = [];
        foreach ($rates as $rate) {
            $name = self::normalise((string) ($rate['name'] ?? ''));
            if (isset($seen[$name])) {
                throw AccountingException::because('flat_rate_taken', ['name' => trim((string) $rate['name'])]);
            }
            $seen[$name] = true;
        }
        $clean = array_map(fn (array $rate) => $this->clean($event, $rate, unique: false), $rates);
        DB::transaction(function () use ($event, $rates, $clean) {
            self::lock($event);
            $known = $event->flatRates()->pluck('id')->map(fn ($id) => (int) $id)->all();
            $keep = array_values(array_filter(array_map(fn (array $rate) => isset($rate['id']) ? (int) $rate['id'] : null, $rates)));
            if (array_diff($keep, $known) !== []) {
                throw AccountingException::because('flat_rate_unknown');
            }
            foreach ($event->flatRates()->whereNotIn('id', $keep)->get() as $gone) {
                $this->delete($gone);
            }
            foreach ($rates as $sort => $rate) {
                $item = isset($rate['id']) ? $event->flatRates()->findOrFail((int) $rate['id']) : new EventFlatRate(['event_id' => $event->id]);
                $item->fill($clean[$sort] + ['sort' => $sort + 1])->save();
            }
        });
    }

    /**
     * The event the list is copied from: the latest earlier event of the same series that has flat rates (else the latest
     * other one of the series); null without a series.
     */
    public static function previous(Event $event): ?Event
    {
        if ($event->getAttribute('event_series_id') === null) {
            return null;
        }
        $others = Event::query()->where('event_series_id', $event->getAttribute('event_series_id'))->whereKeyNot($event->id)->where('is_template', false)->whereHas('flatRates');

        return (clone $others)->where('starts_at', '<', $event->starts_at)->latest('starts_at')->first() ?? $others->latest('starts_at')->first();
    }

    /**
     * Copies the flat rates of the previous event of the series that this event does not have yet (by name); the copies
     * can be changed afterwards.
     *
     * @return array{from: Event, copied: int}
     */
    public function copyFromPrevious(Event $event): array
    {
        $from = self::previous($event) ?? throw AccountingException::because('flat_rate_no_previous');
        $copied = DB::transaction(function () use ($event, $from) {
            self::lock($event);
            $have = $event->flatRates()->get()->map(fn (EventFlatRate $rate) => self::normalise($rate->name))->all();
            $sort = (int) $event->flatRates()->max('sort');
            $copied = 0;
            foreach ($from->flatRates()->get() as $rate) {
                if (in_array(self::normalise($rate->name), $have, true)) {
                    continue;
                }
                $event->flatRates()->create(['name' => $rate->name, 'amount_cents' => $rate->amount_cents, 'unit' => $rate->unit, 'account_id' => $rate->account_id,
                    'cost_center_id' => $rate->cost_center_id, 'sort' => ++$sort]);
                $copied++;
            }

            return $copied;
        });

        return ['from' => $from, 'copied' => $copied];
    }

    /** The day of a claim made from a flat rate, unless another one is given: the last day of the event, not after today. */
    public static function defaultDate(Event $event): Carbon
    {
        $end = $event->ends_at->copy()->startOfDay();

        return $end->isAfter(LocalTime::today()) ? LocalTime::today() : $end;
    }

    /**
     * The team of the event (registered, confirmed or attended in a role of the kind care or team, V4), suggested when assigning.
     *
     * @return array<int, string>
     */
    public static function team(Event $event): array
    {
        return EventRole::whereKind(Participation::query(), EventRole::TEAM_KINDS)->where('event_id', $event->id)->whereIn('status', EventLists::STATUSES)
            ->with('person')->get()->map(fn (Participation $p) => $p->person)->filter(fn (?Person $p) => $p !== null && $p->getAttribute('anonymised_at') === null)
            ->unique('id')->sortBy(fn (Person $p) => mb_strtolower($p->fullName()))->mapWithKeys(fn (Person $p) => [$p->id => $p->fullName()])->all();
    }

    /** Whether the person has this rate already (by the rate, or by its name for the same event); rejected claims do not count. */
    public static function assigned(EventFlatRate $rate, Person $person): bool
    {
        return ExpenseClaim::query()->where('person_id', $person->id)->where('event_id', $rate->event_id)->where('flat', true)->whereNot('status', 'rejected')->get()
            ->contains(fn (ExpenseClaim $claim) => $claim->event_flat_rate_id === $rate->id || self::normalise((string) $claim->flat_rate) === self::normalise($rate->name));
    }

    /**
     * Assigns a flat rate to a person with a quantity (1 for a rate "once"): an expense claim of rate × quantity on the
     * account and cost centre of the rate, without a receipt. Approved at once when $by may approve it (and $approve: an API
     * token without approvals:decide never approves, Q43); otherwise it waits for the approval like a claim from the portal
     * (and the finance roles are notified).
     */
    public function assign(EventFlatRate $rate, Person $person, mixed $quantity, Person $by, ?string $note = null, \DateTimeInterface|string|null $date = null, bool $approve = true): ExpenseClaim
    {
        $event = $rate->event;
        if (! self::mayManage($by, $event)) {
            throw AccountingException::because('flat_rate_not_allowed');
        }
        if (! self::mayChooseAnybody($by) && ! array_key_exists($person->id, self::team($event))) {
            throw AccountingException::because('flat_rate_team');
        }
        if ($person->getAttribute('anonymised_at') !== null) {
            throw AccountingException::because('expense_person');
        }
        $amount = $rate->fixed() ? 1.0 : round((float) str_replace(',', '.', (string) $quantity), 2);
        $cents = (int) round($rate->amount_cents * $amount);
        if ($amount <= 0 || $amount > 100000 || $cents <= 0) {
            throw AccountingException::because('flat_rate_quantity');
        }
        $day = $date !== null && $date !== '' ? Carbon::parse($date)->startOfDay() : self::defaultDate($event);
        if ($day->isAfter(LocalTime::today())) {
            throw AccountingException::because('expense_date');
        }
        // An account of the rate that is no longer active is refused, not replaced silently by the standard one.
        $account = $rate->account_id !== null ? ExpenseClaims::expenseAccounts()->firstWhere('id', $rate->account_id) : ExpenseClaims::defaultAccount();
        if ($account === null) {
            throw AccountingException::because($rate->account_id !== null ? 'flat_rate_account' : 'expense_account', ['name' => $rate->name]);
        }
        $center = $rate->cost_center_id !== null && CostCenter::query()->whereKey($rate->cost_center_id)->exists()
            ? $rate->cost_center_id : $this->claims->costCenterFor($event, null, $account);
        $purpose = self::purpose($rate, $amount, $note);

        $claim = DB::transaction(function () use ($rate, $person, $by, $day, $cents, $purpose, $account, $center, $event, $amount) {
            // Locked and checked again: two people assigning the same rate to the same person at once give one claim, and a
            // change of the list waits (the event first, then the rate – the order of every change of the list).
            self::lock($event);
            EventFlatRate::query()->whereKey($rate->id)->lockForUpdate()->firstOrFail();
            if (self::assigned($rate, $person)) {
                throw AccountingException::because('flat_assigned', ['name' => $rate->name, 'person' => $person->fullName(), 'event' => $event->title]);
            }

            return ExpenseClaim::query()->create([
                'person_id' => $person->id, 'submitted_by_id' => $by->id, 'date' => $day->toDateString(), 'amount_cents' => $cents, 'purpose' => $purpose,
                'account_id' => $account->id, 'cost_center_id' => $center, 'event_id' => $event->id, 'flat' => true, 'flat_rate' => $rate->name,
                'event_flat_rate_id' => $rate->id, 'quantity' => $amount, 'status' => 'submitted',
            ]);
        });
        if ($approve && $this->claims->mayApprove($claim, $by)) {
            try {
                return $this->claims->approve($claim, $by);
            } catch (AccountingException) {
                // Not bookable now (e.g. its period is closed and today has none): the claim waits for the approval,
                // which shows the reason, instead of an error for a claim that exists.
                $claim->refresh();
            }
        }
        app(Notifier::class)->event('expense_claims', ExpenseClaims::text('notify_submitted', ['name' => $person->fullName(), 'amount' => $claim->amount(), 'purpose' => $claim->purpose]), url('/admin/expense-claims'));

        return $claim;
    }

    /** "Mileage: 230 km × 0,42 €", with the note after a dash; a fixed amount is only its name. In the language of the installation. */
    public static function purpose(EventFlatRate $rate, float $quantity, ?string $note = null): string
    {
        $locale = Settings::get('default_locale');
        $locale = in_array($locale, ['de', 'en'], true) ? $locale : app()->getLocale();
        $text = $rate->fixed() ? $rate->name : ExpenseClaims::text('flat_purpose', [
            'name' => $rate->name, 'quantity' => rtrim(rtrim(number_format($quantity, 2, ',', ''), '0'), ','),
            'unit' => EventFlatRate::unitLabel($rate->unit, $quantity, $locale), 'rate' => Money::format($rate->amount_cents),
        ]);
        $note = trim((string) $note);

        return mb_substr($note === '' ? $text : $text.' – '.$note, 0, 250);
    }
}

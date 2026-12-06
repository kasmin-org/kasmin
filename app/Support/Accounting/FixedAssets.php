<?php

namespace App\Support\Accounting;

use App\Models\Account;
use App\Models\FixedAsset;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Period;
use App\Models\Person;
use App\Models\SupplierInvoice;
use App\Support\Audit\Audit;
use App\Support\LocalTime;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Fixed assets and depreciation (Anlagen und Abschreibungen, 0.33).
 *
 * Straight-line, by months: the cost is spread evenly over useful life × 12 months. The month of the acquisition counts
 * in full, the month of a disposal no longer counts. A month belongs to the period that contains its first day – the
 * month of the acquisition to the period of the acquisition date. Amounts are whole cents: what has fallen due by a day
 * is always cost × months / all months, rounded, so the cents add up exactly to the cost at the end.
 *
 * The depreciation of a period is booked at its closing (and shown in the closing preview): depreciation expense on the
 * cost centre of the asset to the asset account. Reopening removes it again with the other bookings of the closing. A
 * disposal books the depreciation of its period up to then and takes what is left of the book value out of the books;
 * proceeds of a sale are income.
 *
 * An asset bought before the accounting started is depreciated from the start on: by its plan (what fell due before
 * belongs to the time before), or – with an opening value – that book value over the months that are left.
 */
class FixedAssets
{
    public function __construct(private readonly Journal $journal) {}

    /** @return Collection<int, Account> asset accounts an asset can be on: no bank or cash account, no system account but "Equipment" */
    public static function assetAccounts(): Collection
    {
        return Account::query()->where('type', 'asset')->whereNull('money')->where('active', true)
            ->where(fn ($query) => $query->whereNull('system_key')->orWhere('system_key', 'fixed_assets'))->orderBy('sort')->orderBy('name')->get();
    }

    /** @return Collection<int, Account> expense accounts for the depreciation: "Depreciation" and the own ones */
    public static function depreciationAccounts(): Collection
    {
        return Account::query()->where('type', 'expense')->where('active', true)
            ->where(fn ($query) => $query->whereNull('system_key')->orWhere('system_key', 'depreciation'))->orderBy('sort')->orderBy('name')->get();
    }

    /**
     * Registers an asset. The acquisition is in the books in one of three ways: "existing" – booked otherwise (a typed
     * booking, the opening booking for an asset bought before the start); "booking" – Kasmin types the booking in now
     * (asset account to the account it was paid from); "invoice" – by a supplier invoice on the asset account (see
     * fromInvoice).
     *
     * @param  array{name?: string|null, acquired_on?: \DateTimeInterface|string|null, cost_cents?: int|null, useful_life_years?: int|string|null, account_id?: int|string|null, depreciation_account_id?: int|string|null, cost_center_id?: int|string|null, acquisition?: string|null, paid_from_account_id?: mixed, opening_value_cents?: int|null, note?: string|null}  $data
     */
    public function register(array $data, ?Person $by = null): FixedAsset
    {
        if (! Accounting::started()) {
            throw AccountingException::because('no_accounting');
        }
        $acquisition = (string) ($data['acquisition'] ?? 'existing');
        if (! in_array($acquisition, ['existing', 'booking'], true)) {
            throw AccountingException::because('asset_acquisition');
        }
        $values = $this->values($data);
        $from = null;
        if ($acquisition === 'booking') {
            $from = Account::query()->whereNotNull('money')->where('active', true)->find((int) ($data['paid_from_account_id'] ?? 0)) ?? throw AccountingException::because('money_account');
            if (! $this->covers($values['acquired_on'])) {
                throw AccountingException::because('asset_booking_before_start');
            }
        }

        $asset = DB::transaction(function () use ($values, $acquisition, $from, $by) {
            $asset = FixedAsset::query()->create($values + ['acquisition' => $acquisition, 'created_by_id' => $by?->id]);
            if ($from !== null) {
                // A typed booking, as if it was entered under Bookings: it can be reversed there.
                $entry = $this->journal->post(['date' => $asset->acquired_on, 'text' => self::text('entry.acquisition', ['name' => $asset->name]), 'kind' => 'manual',
                    'created_by_id' => $by->id ?? null], [
                        ['account' => $asset->account_id, 'debit' => $asset->cost_cents, 'text' => $asset->name],
                        ['account' => $from, 'credit' => $asset->cost_cents],
                    ]);
                $asset->forceFill(['acquisition_entry_id' => $entry->id])->save();
            }

            return $asset;
        });
        Audit::record('fixed_asset.registered', $asset, null, ['acquisition' => $acquisition]);

        return $asset;
    }

    /**
     * The asset a supplier invoice on an asset account buys: acquired on the invoice date at its amount, on its account
     * and cost centre. Called inside the transaction that enters the invoice.
     *
     * @param  array{name?: string|null, useful_life_years?: int|string|null, depreciation_account_id?: int|string|null}  $data
     */
    public function fromInvoice(SupplierInvoice $invoice, array $data, ?Person $by = null): FixedAsset
    {
        $values = $this->values([
            'name' => filled($data['name'] ?? null) ? $data['name'] : $invoice->text, 'acquired_on' => $invoice->issued_on, 'cost_cents' => $invoice->amount_cents,
            'useful_life_years' => $data['useful_life_years'] ?? null, 'account_id' => $invoice->account_id,
            'depreciation_account_id' => $data['depreciation_account_id'] ?? null, 'cost_center_id' => $invoice->cost_center_id,
        ], invoice: true);

        return FixedAsset::query()->create($values + ['acquisition' => 'invoice', 'supplier_invoice_id' => $invoice->id, 'created_by_id' => $by?->id]);
    }

    /**
     * Changes an asset. Name, note, cost centre and depreciation account always (they apply to what is booked from now
     * on). Date, cost and asset account only while Kasmin has booked nothing for the acquisition (not from an invoice,
     * not typed in by Kasmin) and no depreciation; useful life and opening value while no depreciation is booked.
     *
     * @param  array{name?: string|null, acquired_on?: \DateTimeInterface|string|null, cost_cents?: int|null, useful_life_years?: int|string|null, account_id?: int|string|null, depreciation_account_id?: int|string|null, cost_center_id?: int|string|null, opening_value_cents?: int|null, note?: string|null}  $data
     */
    public function update(FixedAsset $asset, array $data): FixedAsset
    {
        return DB::transaction(function () use ($asset, $data) {
            $this->lock($asset);
            $booked = $this->hasBookings($asset);
            $fixed = $booked || $asset->acquisition !== 'existing';
            foreach (['acquired_on', 'cost_cents', 'account_id'] as $field) {
                if ($fixed && array_key_exists($field, $data) && $this->changes($asset, $field, $data[$field])) {
                    throw AccountingException::because($booked ? 'asset_booked' : 'asset_acquisition_booked');
                }
            }
            foreach (['useful_life_years', 'opening_value_cents'] as $field) {
                if ($booked && array_key_exists($field, $data) && $this->changes($asset, $field, $data[$field])) {
                    throw AccountingException::because('asset_booked');
                }
            }
            $merged = array_merge([
                'name' => $asset->name, 'acquired_on' => $asset->acquired_on, 'cost_cents' => $asset->cost_cents, 'useful_life_years' => $asset->useful_life_years,
                'account_id' => $asset->account_id, 'depreciation_account_id' => $asset->depreciation_account_id, 'cost_center_id' => $asset->cost_center_id,
                'opening_value_cents' => $asset->opening_value_cents, 'note' => $asset->note,
            ], $data);
            $asset->forceFill($this->values($merged, invoice: $asset->acquisition === 'invoice'))->save();

            return $asset;
        });
    }

    /**
     * Deletes an asset entered by mistake: only while nothing is booked for it and it does not come from a supplier
     * invoice (cancel the invoice instead). A booking of the acquisition that Kasmin typed in is reversed.
     */
    public function delete(FixedAsset $asset): void
    {
        DB::transaction(function () use ($asset) {
            $this->lock($asset);
            if ($asset->supplier_invoice_id !== null || $this->hasBookings($asset)) {
                throw AccountingException::because($asset->supplier_invoice_id !== null ? 'asset_from_invoice' : 'asset_booked');
            }
            $entry = $asset->acquisition_entry_id !== null ? JournalEntry::query()->with('lines')->find($asset->acquisition_entry_id) : null;
            $asset->delete(); // first: the booking of the purchase is reversed only together with the asset
            if ($entry !== null && Journal::reversible($entry)) {
                $this->journal->reverse($entry, self::text('entry.acquisition_deleted', ['name' => $asset->name]));
            }
        });
    }

    /**
     * Takes the asset out of the books on a day – sold, given away, broken, lost: its depreciation of the period up to
     * the disposal is booked, what is left of the book value goes to "Book value of disposed assets", proceeds of a
     * sale from the money account to "Income from the sale of assets" – both on the cost centre of the asset.
     */
    public function dispose(FixedAsset $asset, \DateTimeInterface|string $on, int $proceeds = 0, ?Account $into = null, ?string $note = null, ?Person $by = null): FixedAsset
    {
        $date = Carbon::parse($on)->startOfDay();
        if ($proceeds < 0 || ($proceeds > 0 && ($into === null || $into->money === null || ! $into->active))) {
            throw AccountingException::because($proceeds < 0 ? 'expense_amount' : 'money_account');
        }
        $into = $proceeds > 0 ? $into : null;
        DB::transaction(function () use ($asset, $date, $proceeds, $into, $note, $by) {
            $this->lock($asset);
            if ($asset->isDisposed()) {
                throw AccountingException::because('asset_disposed');
            }
            if ($date->lt($asset->acquired_on) || $date->isAfter(LocalTime::today())) {
                throw AccountingException::because('asset_disposal_date');
            }
            if (! $this->covers($date)) {
                throw AccountingException::because('asset_disposal_before_start');
            }
            $period = Period::of($date) ?? throw new AccountingException((string) app(Periods::class)->refusal($date)); // after the last period
            $planned = clone $asset;
            $planned->disposed_on = $date; // with the disposal the month of the disposal no longer counts
            // Everything due since the start of the accounting that is not booked yet – also of closed periods before.
            $start = $this->start() ?? $period->starts_on->copy();
            $catchUp = $this->due($planned, $date) - $this->due($planned, $start->copy()->subDay()) - $this->bookedWithin($asset, $start, $period->ends_on);
            $created = $by->id ?? (auth()->id() !== null ? (int) auth()->id() : null);
            if ($catchUp > 0) {
                $this->journal->post(['date' => $date, 'text' => self::text('entry.depreciation_until', ['name' => $asset->name, 'date' => $this->day($date)]), 'kind' => 'depreciation',
                    'source' => $asset, 'once' => false, 'created_by_id' => $created], $this->depreciationLines($asset, $catchUp));
            }
            $bookValue = $asset->cost_cents - $this->due($planned, $date);
            $lines = [];
            if ($bookValue > 0) {
                $lines[] = ['account' => 'asset_disposals', 'debit' => $bookValue, 'cost_center' => $asset->cost_center_id, 'text' => $asset->name];
                $lines[] = ['account' => $asset->account_id, 'credit' => $bookValue, 'text' => $asset->name];
            }
            if ($into instanceof Account) {
                $lines[] = ['account' => $into, 'debit' => $proceeds];
                $lines[] = ['account' => 'asset_sales', 'credit' => $proceeds, 'cost_center' => $asset->cost_center_id, 'text' => $asset->name];
            }
            if ($lines !== []) {
                $this->journal->post(['date' => $date, 'text' => self::text($proceeds > 0 ? 'entry.sale' : 'entry.disposal', ['name' => $asset->name]), 'kind' => 'asset_disposal',
                    'source' => $asset, 'once' => false, 'created_by_id' => $created], $lines);
            }
            $asset->forceFill(['disposed_on' => $date->toDateString(), 'disposal_proceeds_cents' => $proceeds, 'disposal_account_id' => $into instanceof Account ? $into->id : null,
                'disposal_note' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 1000) : null])->save();
        });
        Audit::record('fixed_asset.disposed', $asset, null, ['proceeds' => $proceeds]);

        return $asset;
    }

    /**
     * Undoes a disposal while its period is open: its bookings are reversed (on the day of the disposal), the asset is
     * depreciated again at the closing.
     */
    public function undoDisposal(FixedAsset $asset, ?Person $by = null): FixedAsset
    {
        DB::transaction(function () use ($asset, $by) {
            $this->lock($asset);
            if (! $asset->isDisposed() || $asset->disposed_on === null) {
                throw AccountingException::because('asset_not_disposed');
            }
            $period = Period::of($asset->disposed_on);
            if ($period !== null && $period->isClosed()) {
                throw AccountingException::because('closed', ['period' => $period->name]);
            }
            $entries = JournalEntry::query()->with('lines')->where('source_type', $asset->getMorphClass())->where('source_id', $asset->id)
                ->whereIn('kind', ['depreciation', 'asset_disposal'])->whereNull('period_closing_id')->whereNull('reverses_id')->whereDoesntHave('reversal')
                ->whereDate('date', $asset->disposed_on->toDateString())->get();
            foreach ($entries as $entry) {
                $lines = array_values($entry->lines->map(fn (JournalLine $l) => ['account' => $l->account_id, 'debit' => $l->credit_cents, 'credit' => $l->debit_cents,
                    'cost_center' => $l->cost_center_id, 'text' => $l->text])->all());
                $reversal = $this->journal->post(['date' => $entry->date, 'text' => self::text('entry.disposal_undone', ['name' => $asset->name]), 'kind' => $entry->kind,
                    'source' => $asset, 'once' => false, 'reversal' => true, 'created_by_id' => $by->id ?? null], $lines);
                $reversal->forceFill(['reverses_id' => $entry->id])->save();
            }
            $asset->forceFill(['disposed_on' => null, 'disposal_proceeds_cents' => null, 'disposal_account_id' => null, 'disposal_note' => null])->save();
        });
        Audit::record('fixed_asset.disposal_undone', $asset);

        return $asset;
    }

    /**
     * What the closing of a period books: per asset the depreciation that has fallen due since the start of the accounting
     * and is not booked yet – the months of the period, and those of closed periods before that nothing was booked for (an
     * asset registered after the closing of the year it was bought in). A disposal books its part itself.
     *
     * @return list<array{asset: FixedAsset, cents: int, account_id: int, asset_account_id: int, cost_center_id: int}>
     */
    public function forPeriod(Period $period): array
    {
        $rows = [];
        $start = $this->start() ?? $period->starts_on->copy();
        $before = $start->copy()->subDay();
        $assets = FixedAsset::query()->whereDate('acquired_on', '<=', $period->ends_on->toDateString())
            ->where(fn ($query) => $query->whereNull('disposed_on')->orWhereDate('disposed_on', '>=', $period->starts_on->toDateString()))
            ->oldest('acquired_on')->orderBy('id')->get();
        foreach ($assets as $asset) {
            $cents = $this->due($asset, $period->ends_on) - $this->due($asset, $before) - $this->bookedWithin($asset, $start, $period->ends_on);
            if ($cents > 0) {
                $rows[] = ['asset' => $asset, 'cents' => $cents, 'account_id' => $asset->depreciation_account_id, 'asset_account_id' => $asset->account_id,
                    'cost_center_id' => $asset->cost_center_id ?? $this->costCenterOf($asset)];
            }
        }

        return $rows;
    }

    /**
     * The depreciation that has fallen due by the end of a day, by the plan (whether booked or not): cost × months /
     * all months; with an opening value, what fell due before the start plus that value over the months that are left.
     */
    public function due(FixedAsset $asset, \DateTimeInterface $day): int
    {
        $all = $asset->useful_life_years * 12;
        $months = $this->months($asset, Carbon::parse($day));
        if ($all <= 0) {
            return 0;
        }
        if ($asset->opening_value_cents === null) {
            return self::share($asset->cost_cents, $months, $all);
        }
        $before = $this->monthsBeforeStart($asset);
        $left = max(1, $all - $before);
        if ($months <= $before) {
            return self::share($asset->cost_cents - $asset->opening_value_cents, $months, max(1, $before));
        }

        return $asset->cost_cents - $asset->opening_value_cents + self::share($asset->opening_value_cents, min($months, $all) - $before, $left);
    }

    /** The book value at the end of a day by the plan: cost less what has fallen due; 0 after a disposal. */
    public function bookValue(FixedAsset $asset, \DateTimeInterface $day): int
    {
        if (Carbon::parse($day)->lt($asset->acquired_on)) {
            return 0;
        }
        if ($asset->disposed_on !== null && ! Carbon::parse($day)->lt($asset->disposed_on)) {
            return 0;
        }

        return $asset->cost_cents - $this->due($asset, $day);
    }

    /** The depreciation of a period by the plan (also before it is booked). */
    public function ofPeriod(FixedAsset $asset, Period $period): int
    {
        return $this->due($asset, $period->ends_on) - $this->due($asset, $period->starts_on->copy()->subDay());
    }

    /** The book value on the first day of the accounting, by the plan or as entered – what belongs into the opening booking. */
    public function startValue(FixedAsset $asset): ?int
    {
        $start = Period::query()->min('starts_on');
        if ($start === null || ! $asset->acquired_on->lt(Carbon::parse((string) $start))) {
            return null; // bought within the accounting
        }

        return $asset->cost_cents - $this->due($asset, Carbon::parse((string) $start)->subDay());
    }

    /** Whether Kasmin has booked depreciation or a disposal for the asset. */
    public function hasBookings(FixedAsset $asset): bool
    {
        return JournalEntry::query()->where('source_type', $asset->getMorphClass())->where('source_id', $asset->id)->whereIn('kind', ['depreciation', 'asset_disposal'])->exists();
    }

    /**
     * Texts of bookings are in the language of the installation, whoever triggers them.
     *
     * @param  array<string, string|int|null>  $values
     */
    public static function text(string $key, array $values = []): string
    {
        $locale = Settings::get('default_locale');

        return (string) trans('accounting.assets.'.$key, $values, in_array($locale, ['de', 'en'], true) ? $locale : app()->getLocale());
    }

    /** Rounded share in whole cents, half up: cents × part / whole. */
    private static function share(int $cents, int $part, int $whole): int
    {
        return $whole <= 0 || $part <= 0 ? 0 : intdiv(2 * $cents * min($part, $whole) + $whole, 2 * $whole);
    }

    /**
     * Months of the plan that have begun by the end of a day: from the month of the acquisition (counted in full) on,
     * at most useful life × 12, and none from the month of a disposal on.
     */
    private function months(FixedAsset $asset, Carbon $day): int
    {
        if ($day->lt($asset->acquired_on)) {
            return 0;
        }
        $first = $asset->acquired_on->copy()->startOfMonth();
        $months = ($day->year - $first->year) * 12 + ($day->month - $first->month) + 1;
        if ($asset->disposed_on !== null) {
            $months = min($months, ($asset->disposed_on->year - $first->year) * 12 + ($asset->disposed_on->month - $first->month));
        }

        return max(0, min($asset->useful_life_years * 12, $months));
    }

    /** Months of the plan that began before the first day of the accounting. */
    private function monthsBeforeStart(FixedAsset $asset): int
    {
        $start = Period::query()->min('starts_on');

        return $start === null ? 0 : $this->months($asset, Carbon::parse((string) $start)->subDay());
    }

    /** Depreciation already booked for the asset with a date in the range: what left its asset account by depreciation. */
    private function bookedWithin(FixedAsset $asset, Carbon $from, Carbon $to): int
    {
        $lines = JournalLine::query()->where('account_id', $asset->account_id)->whereHas('entry', fn ($query) => $query->where('kind', 'depreciation')
            ->where('source_type', $asset->getMorphClass())->where('source_id', $asset->id)
            ->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString()));

        return (int) (clone $lines)->sum('credit_cents') - (int) (clone $lines)->sum('debit_cents');
    }

    /** @return list<array{account: int, debit?: int, credit?: int, cost_center?: int, text: string}> */
    private function depreciationLines(FixedAsset $asset, int $cents): array
    {
        return [
            ['account' => $asset->depreciation_account_id, 'debit' => $cents, 'cost_center' => $asset->cost_center_id ?? $this->costCenterOf($asset), 'text' => $asset->name],
            ['account' => $asset->account_id, 'credit' => $cents, 'text' => $asset->name],
        ];
    }

    private function costCenterOf(FixedAsset $asset): int
    {
        return app(ExpenseClaims::class)->costCenterFor(null, null, Account::query()->find($asset->depreciation_account_id));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{name: string, acquired_on: string, cost_cents: int, useful_life_years: int, account_id: int, depreciation_account_id: int, cost_center_id: int, opening_value_cents: int|null, note: string|null}
     */
    private function values(array $data, bool $invoice = false): array
    {
        $name = mb_substr(trim((string) ($data['name'] ?? '')), 0, 120);
        if ($name === '') {
            throw AccountingException::because('asset_name');
        }
        $acquired = Carbon::parse($data['acquired_on'] ?? LocalTime::today())->startOfDay();
        if ($acquired->isAfter(LocalTime::today())) {
            throw AccountingException::because('asset_date');
        }
        $cost = (int) ($data['cost_cents'] ?? 0);
        $years = (int) ($data['useful_life_years'] ?? 0);
        if ($cost <= 0 || $years < 1 || $years > 100) {
            throw AccountingException::because($cost <= 0 ? 'expense_amount' : 'asset_life');
        }
        $accountId = $data['account_id'] ?? null;
        $account = $accountId === null || $accountId === '' ? Account::query()->where('system_key', 'fixed_assets')->first() : self::assetAccounts()->firstWhere('id', (int) $accountId);
        if ($invoice && $account === null && $accountId !== null) {
            $account = Account::query()->where('type', 'asset')->whereNull('money')->find((int) $accountId); // the account of the invoice, also if switched off since
        }
        $account ?? throw AccountingException::because('asset_account');
        $depreciationId = $data['depreciation_account_id'] ?? null;
        $depreciation = $depreciationId === null || $depreciationId === '' ? Account::query()->where('system_key', 'depreciation')->first() : self::depreciationAccounts()->firstWhere('id', (int) $depreciationId);
        $depreciation ?? throw AccountingException::because('asset_depreciation_account');
        $opening = isset($data['opening_value_cents']) && $data['opening_value_cents'] !== '' ? (int) $data['opening_value_cents'] : null;
        if ($opening !== null) {
            $start = Period::query()->min('starts_on');
            if ($start === null || ! $acquired->lt(Carbon::parse((string) $start)) || $opening < 0 || $opening > $cost) {
                throw AccountingException::because('asset_opening');
            }
        }
        $note = trim((string) ($data['note'] ?? ''));

        return [
            'name' => $name, 'acquired_on' => $acquired->toDateString(), 'cost_cents' => $cost, 'useful_life_years' => $years, 'account_id' => $account->id,
            'depreciation_account_id' => $depreciation->id, 'cost_center_id' => app(ExpenseClaims::class)->costCenterFor(null, $data['cost_center_id'] ?? null, $depreciation),
            'opening_value_cents' => $opening, 'note' => $note === '' ? null : mb_substr($note, 0, 2000),
        ];
    }

    private function changes(FixedAsset $asset, string $field, mixed $value): bool
    {
        $current = $asset->getAttribute($field);
        if ($current instanceof Carbon) {
            return $value === null || $current->toDateString() !== Carbon::parse($value)->toDateString();
        }

        return (string) $current !== (string) $value;
    }

    /** Inside a transaction: the asset read again and locked, so that two people cannot change or dispose of it at once. */
    private function lock(FixedAsset $asset): void
    {
        $fresh = FixedAsset::query()->whereKey($asset->id)->lockForUpdate()->firstOrFail();
        $asset->setRawAttributes($fresh->getAttributes(), true);
    }

    /** The first day of the accounting (of the first period), or null before it starts. */
    private function start(): ?Carbon
    {
        $first = Period::query()->min('starts_on');

        return $first === null ? null : Carbon::parse((string) $first)->startOfDay();
    }

    /** The accounting covers the day: there is a period on or before it. */
    private function covers(\DateTimeInterface|string $date): bool
    {
        $first = Period::query()->min('starts_on');

        return $first !== null && Carbon::parse($date)->toDateString() >= Carbon::parse((string) $first)->toDateString();
    }

    /** A day in the language of the installation, English day first (as everywhere in Kasmin). */
    private function day(Carbon $date): string
    {
        $locale = Settings::get('default_locale');
        $locale = in_array($locale, ['de', 'en'], true) ? $locale : app()->getLocale();
        $copy = $date->copy();
        $copy->locale($locale === 'en' ? 'en_GB' : $locale);

        return $copy->isoFormat('L');
    }
}

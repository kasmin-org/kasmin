<?php

namespace App\Support\Accounting;

use App\Models\Account;
use App\Models\Fund;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Period;
use App\Support\Audit\Audit;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The opening balance sheet (package 19, 118): what the organisation had and owed on the first day of the accounting – the
 * balances of bank and cash, fixed assets, debts, the funds – typed in as one form while the first period is open. Every
 * save books only the difference to what the opening holds already, as a booking of the kind "Opening" on the start day (in
 * the journal and the audit log, never a silent change); a difference between assets and liabilities, funds and equity goes to
 * the general fund. The open items that Kasmin finds itself (receivables, credits, unclear payments, expenses to pay back,
 * advances – Opening) are shown, but only read. Once the first period is closed, nothing changes any more.
 *
 * The opening holds every line of a booking of the kind "Opening" on the start day: the automatic opening, the bookings made
 * here and opening bookings typed in by hand before.
 *
 * @phpstan-type Row array{key: string, account: Account, fund: Fund|null, side: string, cents: int, automatic: bool, label: string}
 */
class OpeningBalance
{
    /** Accounts that are never typed in here: Kasmin keeps them per event or per period (deposits, Deferrals). */
    private const array NOT_TYPED = ['prepaid_expenses', 'deferred_income'];

    public function __construct(private readonly Journal $journal, private readonly Opening $opening) {}

    /** The first period, while it is open and the accounting is used; null otherwise. */
    public function period(): ?Period
    {
        if (! Accounting::used()) {
            return null;
        }
        $first = Period::query()->oldest('starts_on')->first();

        return $first !== null && ! $first->isClosed() ? $first : null;
    }

    /**
     * The rows of the form: per side (assets; liabilities, funds and equity) the accounts in the order of the chart, the funds
     * one by one (only the general fund while "Use funds" is off), each with what the opening holds now.
     *
     * @return list<Row>
     */
    public function rows(): array
    {
        $start = $this->opening->start();
        $state = $start !== null ? $this->state($start) : ['accounts' => [], 'funds' => []];
        $rows = [];
        $funds = Account::query()->where('system_key', 'funds')->first();
        foreach (Chart::groups() as $group) {
            if (! in_array($group->type, ['asset', 'liability', 'equity'], true)) {
                continue;
            }
            $sign = $group->type === 'asset' ? 1 : -1;
            foreach ($group->accounts as $account) {
                if ($funds !== null && $account->id === $funds->id) {
                    foreach ($this->funds($state['funds']) as $fund) {
                        $rows[] = ['key' => 'f'.$fund->id, 'account' => $account, 'fund' => $fund, 'side' => 'passive',
                            'cents' => -($state['funds'][$fund->id] ?? 0), 'automatic' => false, 'label' => $fund->name];
                    }

                    continue;
                }
                $cents = $sign * ($state['accounts'][$account->id] ?? 0);
                $automatic = in_array($account->system_key, [...Opening::OPEN_ITEMS, ...self::NOT_TYPED], true);
                if ((! $account->active || in_array($account->system_key, self::NOT_TYPED, true)) && $cents === 0) {
                    continue; // inactive accounts and deposits only when the opening holds something on them
                }
                $rows[] = ['key' => 'a'.$account->id, 'account' => $account, 'fund' => null, 'side' => $group->type === 'asset' ? 'asset' : 'passive',
                    'cents' => $cents, 'automatic' => $automatic, 'label' => $account->label()];
            }
        }

        return $rows;
    }

    /**
     * What the opening would be with these values: the totals of both sides and the difference that goes to the general fund.
     *
     * Review of package 19: what the opening holds on accounts that are no row (an opening booking typed in by hand before, e.g.
     * on an income account, or a line on the funds account without a fund) stays as it is – it is neither a difference nor
     * booked again. Without this, every save of unchanged values booked a pointless entry (the general fund once credited and
     * once debited) and the page showed a general fund the books do not hold.
     *
     * @param  array<string, int>  $values  key of a row => cents; rows that are not given keep what the opening holds
     * @return array{assets: int, liabilities: int, difference: int, general_fund: int}
     */
    public function check(array $values): array
    {
        $assets = 0;
        $passive = 0;
        $general = 0;
        $held = 0; // the rows as they are now: assets minus the other side – 0 unless accounts that are no rows hold something
        $default = Fund::query()->where('is_default', true)->value('id');
        foreach ($this->rows() as $row) {
            $cents = $row['automatic'] ? $row['cents'] : ($values[$row['key']] ?? $row['cents']);
            if ($row['side'] === 'asset') {
                $assets += $cents;
                $held += $row['cents'];
            } else {
                $passive += $cents;
                $held -= $row['cents'];
            }
            if ($row['fund'] !== null && $row['fund']->id === $default) {
                $general = $cents;
            }
        }
        $difference = $assets - $passive - $held;

        return ['assets' => $assets, 'liabilities' => $passive, 'difference' => $difference, 'general_fund' => $general + $difference];
    }

    /**
     * Books the change: per row the difference between the value given and what the opening holds, the difference between the
     * sides on the general fund. Refused once the first period is closed; rows read only (open items) are not changed. Null
     * when nothing changes.
     *
     * @param  array<string, int>  $values  key of a row => cents
     *
     * @throws AccountingException
     */
    public function save(array $values, ?int $by): ?JournalEntry
    {
        // Review of package 19: the row of the marker is made before the transaction. Two saves that both found it missing and
        // inserted it inside their transactions held gap locks against each other on MariaDB/MySQL (a deadlock, one save failed).
        DB::table('system_meta')->insertOrIgnore(['key' => 'accounting_opening_on', 'value' => '', 'created_at' => now(), 'updated_at' => now()]);

        return DB::transaction(function () use ($values, $by) {
            // The order of the locks of the opening (Opening::ensure): the marker, then the period and the numbering (Journal::post).
            $this->lockMarker();
            $period = $this->period();
            $start = $this->opening->start();
            if ($period === null || $start === null) {
                throw AccountingException::because('opening_balance_closed');
            }
            Period::query()->whereKey($period->id)->lockForUpdate()->first(); // a closing waits, and this waits for a closing
            if ($period->refresh()->isClosed()) {
                throw AccountingException::because('opening_balance_closed');
            }
            $rows = $this->rows();
            $known = array_column($rows, 'key');
            foreach (array_keys($values) as $key) {
                if (! in_array($key, $known, true)) {
                    throw AccountingException::because('opening_balance_row', ['key' => $key]);
                }
            }
            $check = $this->check($values);
            $default = Fund::default();
            $lines = [];
            $changes = [];
            $net = 0;
            foreach ($rows as $row) {
                if ($row['automatic']) {
                    if (array_key_exists($row['key'], $values) && $values[$row['key']] !== $row['cents']) {
                        throw AccountingException::because('opening_balance_automatic', ['account' => $row['label']]);
                    }

                    continue;
                }
                $target = $values[$row['key']] ?? $row['cents'];
                if ($row['fund'] !== null && $row['fund']->id === $default->id) {
                    $target = $check['general_fund'];
                }
                $diff = $target - $row['cents'];
                if ($diff === 0) {
                    continue;
                }
                $changes[$row['label']] = ['old' => $row['cents'], 'new' => $target];
                $debit = $row['side'] === 'asset' ? $diff : -$diff; // debit minus credit
                $net += $debit;
                $lines[] = ['account' => $row['account'], 'fund' => $row['fund'], 'text' => $row['fund']?->name] + ($debit > 0 ? ['debit' => $debit] : ['credit' => -$debit]);
            }
            if ($lines === []) {
                return null;
            }
            if ($net !== 0) {
                // A guard only: check() makes the rows add up to 0 (what accounts that are no rows hold stays out of it).
                $lines[] = ['account' => 'funds', 'fund' => $default] + ($net > 0 ? ['credit' => $net] : ['debit' => -$net]);
            }
            $entry = $this->journal->post(['date' => $start, 'text' => (string) trans('chart.opening.booking_text', ['date' => $start->isoFormat('L')], $this->locale()),
                'kind' => 'opening', 'created_by_id' => $by], $lines);
            Audit::record('accounting.opening_balance_changed', $entry, $changes, ['number' => $entry->number, 'difference' => $check['difference']]);

            return $entry;
        });
    }

    /**
     * The opening as it is: debit minus credit per account, and per fund on the funds account, of the opening bookings on the
     * start day.
     *
     * @return array{accounts: array<int, int>, funds: array<int, int>}
     */
    public function state(Carbon $start): array
    {
        $lines = fn () => JournalLine::query()->whereHas('entry', fn ($e) => $e->where('kind', 'opening')->whereDate('date', $start->toDateString()));
        $accounts = $lines()->groupBy('account_id')->selectRaw('account_id, SUM(debit_cents) AS debit, SUM(credit_cents) AS credit')->get()
            ->mapWithKeys(fn (JournalLine $l) => [$l->account_id => Chart::int($l->getAttribute('debit')) - Chart::int($l->getAttribute('credit'))])->all();
        $funds = $lines()->whereNotNull('fund_id')->groupBy('fund_id')->selectRaw('fund_id, SUM(debit_cents) AS debit, SUM(credit_cents) AS credit')->get()
            ->mapWithKeys(fn (JournalLine $l) => [(int) $l->fund_id => Chart::int($l->getAttribute('debit')) - Chart::int($l->getAttribute('credit'))])->all();

        return ['accounts' => $accounts, 'funds' => $funds];
    }

    /**
     * @param  array<int, int>  $held  what the opening holds per fund
     * @return list<Fund> the general fund first; only it while "Use funds" is off – unless others hold something in the opening
     *                    (review of package 19: a fund switched off later stays visible, its amount is not counted twice)
     */
    private function funds(array $held): array
    {
        return array_values(Fund::query()->orderByDesc('is_default')->orderBy('sort')->orderBy('name')->get()
            ->filter(fn (Fund $f) => $f->is_default || Accounting::funds() || ($held[$f->id] ?? 0) !== 0)->all());
    }

    /**
     * The row of the opening in system_meta, locked. save() makes it before its transaction; should it be gone meanwhile (the
     * start moved: Opening::forget deletes it), it is made here as Journal::lockNumbering does.
     */
    private function lockMarker(): void
    {
        $row = fn () => DB::table('system_meta')->where('key', 'accounting_opening_on');
        if ($row()->lockForUpdate()->value('key') === null) {
            DB::table('system_meta')->insertOrIgnore(['key' => 'accounting_opening_on', 'value' => '', 'created_at' => now(), 'updated_at' => now()]);
            $row()->lockForUpdate()->value('key');
        }
    }

    /** Texts of the journal are in the language of the installation, whoever caused the booking. */
    private function locale(): string
    {
        $locale = Settings::get('default_locale');

        return in_array($locale, ['de', 'en'], true) ? $locale : app()->getLocale();
    }
}

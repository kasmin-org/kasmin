<?php

namespace App\Support\Accounting;

use App\Models\Account;
use App\Models\CostCenter;
use App\Models\Fund;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Period;
use App\Support\Lists\ListTable;
use Illuminate\Support\Carbon;

/**
 * The statements of a small organisation and of its audit: the income and expenditure account (cash basis: what came
 * into and went out of the bank and cash accounts, by what it was for – see CashFlows), the statement of assets on a
 * day (money, receivables and other assets, debts, net assets and the funds it belongs to) and the journal of a period.
 * In Austria these two statements are what an association up to 1 million euros of ordinary income or expenses
 * prepares (§ 21 VerG); bigger ones need the balance sheet and the income statement (Reports).
 */
class AnnualReports
{
    public function __construct(private readonly CashFlows $cash, private readonly Balances $balances, private readonly Reports $reports) {}

    /**
     * Income and expenditure of a period by account, the other receipts and payments, and the money at the start and at
     * the end; with a cost centre only its income and expenditure (money is not kept per cost centre).
     */
    public function incomeAndExpenditure(Period $period, ?CostCenter $center = null): ListTable
    {
        $data = $this->cash->between($period->starts_on, $period->ends_on);
        $totals = $this->totals($data['flows'], $center);
        $accounts = Account::query()->orderBy('sort')->orderBy('name')->get()->keyBy('id');
        $rows = [];
        $sums = [];
        foreach (['income' => 1, 'expense' => -1] as $type => $sign) {
            $rows[] = [(string) __('statements.cash.'.$type), ''];
            // Package 19: by the groups of the chart, each with its total.
            $grouped = Reports::grouped($type, fn (Account $account) => [$sign * ($totals['r:'.$account->id] ?? 0)]);
            array_push($rows, ...$grouped['rows']);
            $sums[$type] = $grouped['totals'][0];
            $rows[] = [(string) __('statements.cash.total_'.$type), Money::format($sums[$type])];
        }
        $surplus = $sums['income'] - $sums['expense'];
        $rows[] = [(string) __('statements.cash.surplus'), Money::format($surplus)];
        $title = __('statements.cash.title', ['period' => $period->name]).($center !== null ? ' – '.$center->name : '')
            .($period->isClosed() ? '' : ' ('.__('accounting.reports.provisional').')');
        if ($center !== null) {
            return new ListTable($title, $this->headers(), $rows);
        }

        $other = 0;
        $others = [];
        foreach ($totals as $key => $cents) {
            if (! str_starts_with($key, 'r:') && $cents !== 0) {
                $others[$key] = $cents;
            }
        }
        if ($others !== []) {
            $rows[] = [(string) __('statements.cash.other'), ''];
            $order = $accounts->map(fn (Account $a) => $a->sort)->all();
            uksort($others, fn (string $a, string $b) => [$order[$this->account($a)] ?? 0, $a] <=> [$order[$this->account($b)] ?? 0, $b]);
            foreach ($others as $key => $cents) {
                $rows[] = ['  '.$this->label($key, $accounts->get($this->account($key))), Money::format($cents)];
                $other += $cents;
            }
            $rows[] = [(string) __('statements.cash.total_other'), Money::format($other)];
        }
        $start = $this->money($rows, $accounts->filter(fn (Account $a) => $a->money !== null)->all(), $data['start'], 'start', $period->starts_on);
        $end = $this->money($rows, $accounts->filter(fn (Account $a) => $a->money !== null)->all(), $data['end'], 'end', $period->ends_on);
        $rows[] = [(string) __('statements.cash.check'), Money::format($start + $surplus + $other - $end)];

        return new ListTable($title, $this->headers(), $rows);
    }

    /**
     * The key figures of a period in cents, for the cover of the report pack: income and expenditure (cash basis), the
     * other receipts and payments, the money at the start and at the end, the result of the income statement, net assets
     * and funds and equity at the end, the bookings of the period with their debit and credit.
     *
     * @return array{income: int, expense: int, surplus: int, other: int, money_start: int, money_end: int, result: int, net: int, equity: int, bookings: int, debit: int, credit: int}
     */
    public function figures(Period $period): array
    {
        $data = $this->cash->between($period->starts_on, $period->ends_on);
        $types = Account::query()->pluck('type', 'id')->all();
        $figures = ['income' => 0, 'expense' => 0, 'other' => 0];
        foreach ($this->totals($data['flows']) as $key => $cents) {
            $type = str_starts_with($key, 'r:') ? ($types[$this->account($key)] ?? null) : null;
            match ($type) {
                'income' => $figures['income'] += $cents,
                'expense' => $figures['expense'] -= $cents,
                default => $figures['other'] += $cents,
            };
        }
        $from = $period->starts_on->toDateString();
        $to = $period->ends_on->toDateString();
        $lines = fn () => JournalLine::query()->whereHas('entry', fn ($e) => $e->whereDate('date', '>=', $from)->whereDate('date', '<=', $to));
        $result = $lines()->whereHas('account', fn ($a) => $a->whereIn('type', ['income', 'expense']))->whereHas('entry', fn ($e) => $e->where('kind', '!=', 'closing'));
        $upTo = fn (array $types) => JournalLine::query()->whereHas('entry', fn ($e) => $e->whereDate('date', '<=', $to))->whereHas('account', fn ($a) => $a->whereIn('type', $types));
        $net = $upTo(['asset', 'liability']);
        $equity = $upTo(['equity']);

        return [
            'income' => $figures['income'], 'expense' => $figures['expense'], 'surplus' => $figures['income'] - $figures['expense'], 'other' => $figures['other'],
            'money_start' => array_sum($data['start']), 'money_end' => array_sum($data['end']),
            'result' => (int) $result->sum('credit_cents') - (int) $result->sum('debit_cents'),
            'net' => (int) $net->sum('debit_cents') - (int) $net->sum('credit_cents'),
            'equity' => (int) $equity->sum('credit_cents') - (int) $equity->sum('debit_cents') + $this->reports->openResult($period->ends_on),
            'bookings' => JournalEntry::query()->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->count(),
            'debit' => (int) $lines()->sum('debit_cents'), 'credit' => (int) $lines()->sum('credit_cents'),
        ];
    }

    /**
     * The categories of the flows added up: "r:account" for income and expense accounts (of one cost centre or all),
     * the other categories as they are.
     *
     * @param  list<array{entry: int, number: int, date: string, cents: int, parts: array<string, int>}>  $flows
     * @return array<string, int>
     */
    public function totals(array $flows, ?CostCenter $center = null): array
    {
        $totals = [];
        foreach ($flows as $flow) {
            foreach ($flow['parts'] as $cat => $cents) {
                if (str_starts_with($cat, 'r:')) {
                    [, $account, $costCenter] = explode(':', $cat);
                    if ($center !== null && (int) $costCenter !== $center->id) {
                        continue;
                    }
                    $cat = 'r:'.$account;
                } elseif ($center !== null) {
                    continue;
                }
                $totals[$cat] = ($totals[$cat] ?? 0) + $cents;
            }
        }

        return $totals;
    }

    /**
     * Money, receivables and other assets, debts, net assets, and the funds and equity they belong to – on a day, and
     * optionally on a second day to compare.
     */
    public function assets(Carbon $day, ?Carbon $compare = null): ListTable
    {
        $days = $compare !== null ? [$day, $compare] : [$day];
        $zero = array_fill(0, count($days), 0);
        $rows = [];
        $accounts = Account::query()->orderBy('sort')->orderBy('name')->get();
        // Package 19: the assets and the debts by the groups of the chart, each group with its total.
        $sums = [];
        foreach (['asset' => 'assets', 'liability' => 'debts'] as $type => $section) {
            $rows[] = [(string) __('statements.assets.'.$section), ...array_fill(0, count($days), '')];
            $grouped = Reports::grouped($type, fn (Account $account) => array_map(fn (Carbon $d) => $this->balances->account($account, $d) * ($type === 'asset' ? 1 : -1), $days), count($days));
            array_push($rows, ...$grouped['rows']);
            $sums[$section] = $grouped['totals'];
            $this->add($rows, (string) __('statements.assets.total_'.$section), $sums[$section], $zero, true);
        }
        $net = $this->plus($sums['assets'], array_map(fn (int $c) => -$c, $sums['debts']));
        $this->add($rows, (string) __('statements.assets.net'), $net, $zero, true);

        $rows[] = [(string) __('statements.assets.funds'), ...array_fill(0, count($days), '')];
        $equity = $zero;
        foreach (Fund::query()->orderByDesc('is_default')->orderBy('sort')->orderBy('name')->get() as $fund) {
            $amounts = [];
            foreach ($days as $d) {
                $amounts[] = $this->balances->fund($fund, $d);
            }
            $equity = $this->add($rows, '  '.$fund->name, $amounts, $equity);
        }
        foreach ($accounts->filter(fn (Account $a) => $a->type === 'equity' && $a->system_key !== 'funds') as $account) {
            $amounts = [];
            foreach ($days as $d) {
                $amounts[] = -$this->balances->account($account, $d);
            }
            $equity = $this->add($rows, '  '.$account->label(), $amounts, $equity);
        }
        $open = [];
        foreach ($days as $d) {
            $open[] = $this->reports->openResult($d);
        }
        $equity = $this->add($rows, '  '.__('accounting.reports.open_result'), $open, $equity);
        $this->add($rows, (string) __('statements.assets.total_funds'), $equity, $zero, true);
        $this->add($rows, (string) __('statements.cash.check'), $this->plus($net, array_map(fn (int $c) => -$c, $equity)), $zero, true);

        $title = (string) __('statements.assets.title', ['date' => $day->isoFormat('L')]);

        return new ListTable($compare !== null ? $title.' ('.__('statements.assets.compared', ['date' => $compare->isoFormat('L')]).')' : $title,
            [(string) __('accounting.account'), ...array_map(fn (Carbon $d) => $d->isoFormat('L'), $days)], $rows);
    }

    /** Bookings on one page of the journal on the screen: about 200 rows, and a booking is never split. A property, so that tests can lower it. */
    public static int $bookingsPerPage = 100;

    /**
     * Every booking of a span with its lines, in the order of the date: number, date, receipt and text on the first line.
     * Confidential: lines of open items name the person.
     *
     * $page (from 1, for the screen): only the bookings of this page. It starts with what the pages before brought forward
     * and ends with what it carries forward to the next one – the last page with the total of the span, the same as the
     * journal in one piece (Excel, CSV, PDF). A page that does not exist is the last one.
     */
    public function journal(Carbon $from, Carbon $to, ?string $title = null, ?int $page = null): ListTable
    {
        $rows = [];
        $debit = 0;
        $credit = 0;
        $centers = Accounting::costCenters();
        $entries = JournalEntry::query()->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())
            ->with('lines.account', 'lines.costCenter', 'lines.fund', 'lines.person', 'lines.event')->orderBy('date')->orderBy('number');
        $sum = fn (string $label, int $debit, int $credit): array => [$label, '', '', '', '', Money::format($debit), Money::format($credit), ...($centers ? [''] : [])];
        $last = true;
        if ($page !== null) {
            $pages = $this->journalPages($from, $to);
            $page = max(1, min($page, $pages));
            $before = ($page - 1) * self::$bookingsPerPage;
            if ($before > 0) {
                // The sums of the bookings before this page, in the order of the journal (a number is given once).
                $ids = (clone $entries)->limit($before)->pluck('id');
                foreach ($ids->chunk(1000) as $chunk) {
                    $sums = JournalLine::query()->whereIn('journal_entry_id', $chunk->all())->selectRaw('coalesce(sum(debit_cents), 0) as debit, coalesce(sum(credit_cents), 0) as credit')->toBase()->first();
                    $debit += (int) ($sums->debit ?? 0);
                    $credit += (int) ($sums->credit ?? 0);
                }
                $rows[] = $sum((string) __('statements.journal.pages.brought'), $debit, $credit);
            }
            $entries->offset($before)->limit(self::$bookingsPerPage);
            $last = $page === $pages;
        }
        ($page !== null ? $entries->get() : $entries->lazy(200))->each(function (JournalEntry $entry) use (&$rows, &$debit, &$credit, $centers) {
            foreach ($entry->lines->values() as $i => $line) {
                /** @var JournalLine $line */
                $row = [
                    $i === 0 ? (string) $entry->number : '', $i === 0 ? $entry->date->isoFormat('L') : '', $i === 0 ? (string) $entry->receipt : '',
                    $i === 0 ? $entry->text : (string) $line->text,
                    trim($line->account?->label().($line->person !== null ? ' · '.$line->person->fullName() : '').($line->event !== null ? ' · '.$line->event->title : '')),
                    $line->debit_cents > 0 ? Money::format($line->debit_cents) : '', $line->credit_cents > 0 ? Money::format($line->credit_cents) : '',
                ];
                if ($centers) {
                    $row[] = $line->fund !== null && Accounting::funds() ? $line->fund->name : (string) $line->costCenter?->name;
                }
                $rows[] = $row;
                $debit += $line->debit_cents;
                $credit += $line->credit_cents;
            }
        });
        $headers = array_map(strval(...), [__('accounting.number_short'), __('accounting.date'), __('accounting.receipt'), __('accounting.text'), __('accounting.account'), __('accounting.debit'), __('accounting.credit')]);
        if ($centers) {
            $headers[] = (string) __('statements.journal.where');
        }
        $rows[] = $sum((string) __($last ? 'statements.journal.total' : 'statements.journal.pages.carried'), $debit, $credit);

        return new ListTable($title ?? (string) __('statements.journal.title', ['from' => $from->isoFormat('L'), 'to' => $to->isoFormat('L')]), $headers, $rows, confidential: true);
    }

    /** How many pages the journal of a span has on the screen (at least one). */
    public function journalPages(Carbon $from, Carbon $to): int
    {
        $entries = JournalEntry::query()->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())->count();

        return max(1, (int) ceil($entries / self::$bookingsPerPage));
    }

    /**
     * Adds a row (left out when it is 0 on every day, unless it is a total) and returns the running sum.
     *
     * @param  list<list<string>>  $rows
     * @param  list<int>  $amounts
     * @param  list<int>  $sum
     * @return list<int>
     */
    private function add(array &$rows, string $label, array $amounts, array $sum, bool $always = false): array
    {
        if ($always || array_filter($amounts) !== []) {
            $rows[] = [$label, ...array_map(Money::format(...), $amounts)];
        }

        return $this->plus($sum, $amounts);
    }

    /**
     * @param  list<int>  $a
     * @param  list<int>  $b
     * @return list<int>
     */
    private function plus(array $a, array $b): array
    {
        return array_map(fn (int $x, int $y) => $x + $y, $a, $b);
    }

    /** @return list<string> */
    private function headers(): array
    {
        return [(string) __('accounting.account'), (string) __('accounting.amount')];
    }

    /**
     * The money accounts at the start or the end, with their total.
     *
     * @param  list<list<string>>  $rows
     * @param  array<int, Account>  $accounts
     * @param  array<int, int>  $balances
     */
    private function money(array &$rows, array $accounts, array $balances, string $when, Carbon $day): int
    {
        $rows[] = [(string) __('statements.cash.'.$when, ['date' => $day->isoFormat('L')]), ''];
        $total = 0;
        foreach ($accounts as $account) {
            $cents = $balances[$account->id] ?? 0;
            if ($cents !== 0 || $account->active) {
                $rows[] = ['  '.$account->label(), Money::format($cents)];
                $total += $cents;
            }
        }
        $rows[] = [(string) __('statements.cash.total_'.$when), Money::format($total)];

        return $total;
    }

    /** The account of a category ("e:12:3", "o:12", "b:12" → 12). */
    private function account(string $category): int
    {
        return (int) explode(':', $category)[1];
    }

    private function label(string $category, ?Account $account): string
    {
        $name = $account?->label() ?? '–';
        $parts = explode(':', $category);

        return match ($parts[0]) {
            'o' => (string) __('statements.cash.before_start', ['account' => $name]),
            'e' => $account?->system_key === 'funds' && (int) ($parts[2] ?? 0) > 0 ? (string) (Fund::query()->whereKey((int) $parts[2])->value('name') ?? $name) : $name,
            default => $name,
        };
    }
}

<?php

namespace App\Support\Accounting;

use App\Models\Account;
use App\Models\CostCenter;
use App\Models\ExpenseClaim;
use App\Models\Invoice;
use App\Models\OpeningItem;
use App\Models\Payment;
use App\Models\Period;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What the money moved for (cash basis, for the income and expenditure account): every booking of a period that changes
 * a bank or cash account, with its money split into categories – an income or expense account with its cost centre, an
 * equity account, or a balance-sheet account where the money still is (e.g. an advance that is not settled).
 *
 * Open items are followed back to the bookings that created them. Every balance-sheet account that is no money account
 * is a "pool" per person, kept per document (receipt number): a booking that makes an open item grow puts in what it
 * stands for (an invoice: its income lines and discounts with their cost centres; an approved expense claim: its expense
 * line), a booking that settles it takes that out – of the documents it names (the invoice a payment is for, the invoice
 * a credit note cancels), otherwise of all open items on the other side, in proportion. So the payment of an invoice is
 * income of the accounts and cost centres of the invoice, the payout of an expense claim an expense of its account.
 *
 * Money that goes to an open item first (an advance handed out, a credit paid in advance, money not assigned yet) stays
 * with that account until a later booking without money settles the open item: then it takes the categories of what
 * settled it (the receipts of the advance, the invoice the credit paid). For other balance-sheet accounts (equipment, a
 * loan) only a move to or from an open item does that – a depreciation never turns money into an expense.
 *
 * Open items from before the start (the opening) stand for "before the start" – except the receivables of invoices from
 * before the start (Q9): they stand for the income accounts and cost centres of their invoices, so their payment is income
 * in the year the money comes in (cash basis), as if the invoice had been booked. The same for expense claims from before
 * the start that are paid out afterwards (BH3, package 08): what the opening owes the person stands for the expense account
 * and cost centre of each claim, so its payout is expenditure in the year it is paid. A payment from before the start that is
 * recorded only after the opening was made (an old bank statement imported later) has its own opening booking: it settles
 * the invoice it was assigned to, not all open items of the person in proportion.
 *
 * Deposits for later events (Q37, 0.42) count on their real account: a line on a deferral account with its real income or
 * expense account is that account here, so the deposit is income or expenditure of the year the money moves (cash basis),
 * while the balance sheet, the journal and the statistics per event keep the deferral.
 *
 * Money with an event follows the cost centre of its series (PR5, package 08): a move of the lines of events onto another
 * cost centre (kind "cost_center_move": switching cost centres on, deleting a series, a series that gets a cost centre)
 * takes the money of those events with it – what moved in the period of the move, and what is still open (a receivable that
 * is paid later). So the income and expenditure account per cost centre shows what the income statement shows. Money and
 * open items are kept per event for that (an invoice of an event, an approved claim of an event); the report shows them per
 * account and cost centre.
 *
 * Nothing is stored: the result only depends on the bookings up to the end of the period, so the report of a closed
 * period never changes (moves are booked only in open periods). Bookings of the kind "opening" are the start, not a movement.
 *
 * @phpstan-type Line array{account: int, value: int, cost_center: int, fund: int, person: int, event: int, deferred: bool}
 * @phpstan-type Chunk array{cat: string, cents: int, flow: int|null, tag: string|null}
 * @phpstan-type Flow array{entry: int, number: int, date: string, cents: int, parts: array<string, int>}
 * @phpstan-type Item array{cat: string, cents: int, flow: int|null, tag: string|null, pool: bool, personal: bool}
 */
final class CashFlows
{
    /** The party of the outgoing lines of the statement on "Unclear payments" (Q29): their own open item, never a person. */
    private const int OUTGOING_LINES = -1;

    /** @var array<string, list<Chunk>> pool ("account:person") => what its balance stands for */
    private array $pools = [];

    /** @var array<string, array<string, true>> pool => the receipt numbers it has ever kept */
    private array $known = [];

    /** @var array<int, string> credit note booking => number of the invoice it cancels */
    private array $cancels = [];

    /** @var array<int, list<string>> opening booking of a payment added later => numbers of the invoices it was assigned to */
    private array $added = [];

    /** @var list<int> payments from before the start that were added to the opening later (their own opening booking) */
    private array $addedPayments = [];

    /** @var list<Flow> the bookings with money in the period */
    private array $flows = [];

    /** @var array<int, array{type: string, money: string|null, personal: bool}> */
    private array $accounts = [];

    /** @var array<int, true> people whose receivables of the opening are split into their invoices already */
    private array $opened = [];

    /** @var array<int, true> people whose expenses to pay back of the opening are split into their claims already (BH3) */
    private array $openedClaims = [];

    private ?int $openExpenses = null;

    /** @var array<string, int> "account:cost centre:event:period" => what the lines of an event put on a result account (PR5) */
    private array $nets = [];

    /** @var list<string> the first days of the periods, in order (PR5: a move takes the money of its own period) */
    private array $periodStarts = [];

    private ?int $receivables = null;

    /**
     * The movements of the money accounts from $from to $to (inclusive) and their balances at the start and the end.
     * The start includes the opening bookings dated in the period. $depositsCashBasis: deposits count on their real account
     * (Q37, 0.42) – false for a period closed before 0.42, whose report stays as it was presented.
     *
     * @return array{flows: list<Flow>, start: array<int, int>, end: array<int, int>}
     */
    public function between(Carbon $from, Carbon $to, bool $depositsCashBasis = true): array
    {
        $this->pools = [];
        $this->known = [];
        $this->flows = [];
        $this->accounts = [];
        $this->opened = [];
        $this->openedClaims = [];
        $this->nets = [];
        $this->periodStarts = array_values(Period::query()->oldest('starts_on')->get(['starts_on'])->map(fn (Period $p) => $p->starts_on->toDateString())->all());
        $this->receivables = Account::query()->where('system_key', 'receivables')->value('id');
        $this->openExpenses = Account::query()->where('system_key', 'open_expenses')->first()?->id;
        $this->cancels = $this->cancels($to);
        $this->added($to);
        foreach (Account::query()->get(['id', 'type', 'money', 'system_key']) as $account) {
            $this->accounts[$account->id] = ['type' => $account->type, 'money' => $account->money, 'personal' => in_array($account->system_key, Journal::PERSONAL, true)];
        }
        $start = [];
        $end = [];
        $first = $from->toDateString();
        $entry = null;
        $lines = [];
        $rows = DB::table('journal_lines')->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->whereDate('journal_entries.date', '<=', $to->toDateString())
            ->orderBy('journal_entries.date')->orderBy('journal_entries.number')->orderBy('journal_lines.id')
            ->select(['journal_entries.id as entry_id', 'journal_entries.number', 'journal_entries.date', 'journal_entries.kind', 'journal_entries.receipt',
                'journal_entries.source_type', 'journal_entries.source_id',
                'journal_lines.account_id', 'journal_lines.debit_cents', 'journal_lines.credit_cents', 'journal_lines.cost_center_id', 'journal_lines.fund_id', 'journal_lines.person_id',
                'journal_lines.deferred_account_id', 'journal_lines.event_id'])
            ->cursor();
        $deferral = $depositsCashBasis ? array_flip(Deferrals::accountIds()) : [];
        $claimType = (new ExpenseClaim)->getMorphClass();
        foreach ($rows as $row) {
            $date = substr((string) $row->date, 0, 10);
            // A deposit (Q37, 0.42): on a cash basis a line on "Prepaid expenses" or "Deferred income" counts on its real account
            // – the account it goes into the result on –, so its money is expenditure or income of the year it is paid. The
            // move into the period of the event later books the real account against the same real account: no movement.
            $account = (int) $row->account_id;
            $deferred = false;
            if ($row->deferred_account_id !== null && isset($deferral[$account])) {
                $account = (int) $row->deferred_account_id;
                $deferred = true;
            }
            $line = [
                'account' => $account, 'value' => (int) $row->debit_cents - (int) $row->credit_cents,
                'cost_center' => $row->cost_center_id !== null ? (int) $row->cost_center_id : 0, 'fund' => $row->fund_id !== null ? (int) $row->fund_id : 0,
                // Outgoing lines of the statement on "Unclear payments" (Q29) wait apart from the incoming money there: settled
                // against each other, a line would take the place of a payment that turns out to be income later.
                'person' => $row->kind === BankReconciliation::UNCLEAR ? self::OUTGOING_LINES : ($row->person_id !== null ? (int) $row->person_id : 0),
                'event' => is_numeric($row->event_id) ? (int) $row->event_id : 0, 'deferred' => $deferred,
            ];
            if (($this->accounts[$line['account']]['money'] ?? null) !== null) {
                $end[$line['account']] = ($end[$line['account']] ?? 0) + $line['value'];
                if ($date < $first || $row->kind === 'opening') {
                    $start[$line['account']] = ($start[$line['account']] ?? 0) + $line['value'];
                }
            }
            if ($entry !== null && $entry['id'] !== (int) $row->entry_id) {
                $this->entry($entry, $lines, $entry['date'] >= $first);
                $lines = [];
            }
            $entry = ['id' => (int) $row->entry_id, 'number' => (int) $row->number, 'date' => $date, 'kind' => (string) $row->kind, 'receipt' => $row->receipt !== null ? (string) $row->receipt : null,
                // A correction of the opening for an expense claim (rejected, paid before the start) names the claim (BH3).
                'claim' => $row->source_type === $claimType && is_numeric($row->source_id) ? (int) $row->source_id : null];
            $lines[] = $line;
        }
        if ($entry !== null) {
            $this->entry($entry, $lines, $entry['date'] >= $first);
        }

        return ['flows' => $this->collapse(), 'start' => $start, 'end' => $end];
    }

    /**
     * @param  array{id: int, number: int, date: string, kind: string, receipt: string|null, claim: int|null}  $entry
     * @param  list<Line>  $lines
     */
    private function entry(array $entry, array $lines, bool $inPeriod): void
    {
        // The documents a booking names: its receipt numbers ("2027-014, 2027-015"); a credit note the invoice it cancels; a
        // correction of the opening the claim it is for.
        $tags = isset($this->cancels[$entry['id']]) ? [$this->cancels[$entry['id']]] : $this->added[$entry['id']]
            ?? ($entry['kind'] === 'opening' && $entry['claim'] !== null ? [self::claimTag($entry['claim'])]
                : array_values(array_filter(array_map(trim(...), explode(',', (string) $entry['receipt'])), fn (string $tag) => $tag !== '')));
        $money = 0;
        $hasMoney = false;
        foreach ($lines as $line) {
            if ($this->kind($line['account']) === 'money') {
                $money += $line['value'];
                $hasMoney = true;
            }
        }
        if ($entry['kind'] === 'opening') {
            $this->opening($lines, $tags, $entry['date']);
        } elseif ($entry['kind'] === CostCenterMoves::KIND && ! $hasMoney && $this->onlyResults($lines)) {
            $this->move($entry['date'], $lines);
        } elseif ($hasMoney) {
            $this->money($entry, $lines, $money, $inPeriod, $tags);
        } else {
            $this->withoutMoney($lines, $tags);
        }
        $this->count($entry['date'], $lines);
    }

    /** @param  list<Line>  $lines */
    private function onlyResults(array $lines): bool
    {
        foreach ($lines as $line) {
            if ($this->kind($line['account']) !== 'result') {
                return false;
            }
        }

        return true;
    }

    /** The first day of the period of a day ('' before the first one). */
    private function periodOf(string $date): string
    {
        $start = '';
        foreach ($this->periodStarts as $first) {
            if ($first > $date) {
                break;
            }
            $start = $first;
        }

        return $start;
    }

    /**
     * What the lines of events put on a result account per cost centre (PR5): per period, for deposits (deferred lines)
     * over the years – as CostCenterMoves adds them up for a move.
     */
    private function netKey(int $account, int $center, int $event, bool $deferred, string $date): string
    {
        return $account.':'.$center.':'.$event.':'.($deferred ? 'd' : $this->periodOf($date));
    }

    /** @param  list<Line>  $lines */
    private function count(string $date, array $lines): void
    {
        foreach ($lines as $line) {
            if ($line['event'] !== 0 && $this->kind($line['account']) === 'result') {
                $key = $this->netKey($line['account'], $line['cost_center'], $line['event'], $line['deferred'], $date);
                $this->nets[$key] = ($this->nets[$key] ?? 0) + $line['value'];
            }
        }
    }

    /**
     * A move of the lines of events onto another cost centre (PR5): for each account and event, the cost centre it leaves is
     * the one whose lines the move brings to 0 (it moves all of them), the other one receives them. The money of the event
     * on that account follows: what moved in the period of the move, and what is still open in a pool (it moves when paid).
     * A move whose direction is not clear changes nothing here.
     *
     * @param  list<Line>  $lines
     */
    private function move(string $date, array $lines): void
    {
        $groups = [];
        foreach ($lines as $line) {
            $groups[$line['account'].':'.$line['event'].':'.($line['deferred'] ? 'd' : '')][] = $line;
        }
        $since = $this->periodOf($date);
        foreach ($groups as $group) {
            if (count($group) !== 2 || $group[0]['cost_center'] === $group[1]['cost_center'] || $group[0]['event'] === 0) {
                continue;
            }
            $from = null;
            foreach ([0, 1] as $i) {
                $net = $this->nets[$this->netKey($group[$i]['account'], $group[$i]['cost_center'], $group[$i]['event'], $group[$i]['deferred'], $date)] ?? 0;
                if ($net !== 0 && $net + $group[$i]['value'] === 0) {
                    $from = $from === null ? $i : -1; // both would fit: not clear
                }
            }
            if ($from === null || $from < 0) {
                continue;
            }
            $old = 'r:'.$group[$from]['account'].':'.$group[$from]['cost_center'].':'.$group[$from]['event'];
            $new = 'r:'.$group[1 - $from]['account'].':'.$group[1 - $from]['cost_center'].':'.$group[1 - $from]['event'];
            foreach ($this->flows as $i => $flow) {
                if ($flow['date'] >= $since && isset($flow['parts'][$old])) {
                    $parts = $flow['parts'];
                    $parts[$new] = ($parts[$new] ?? 0) + $parts[$old];
                    unset($parts[$old]);
                    $this->flows[$i]['parts'] = array_filter($parts, fn (int $cents) => $cents !== 0);
                }
            }
            foreach ($this->pools as $pool => $chunks) {
                $this->pools[$pool] = array_map(fn (array $chunk) => $chunk['cat'] === $old
                    ? ['cat' => $new, 'cents' => $chunk['cents'], 'flow' => $chunk['flow'], 'tag' => $chunk['tag']] : $chunk, $chunks);
            }
        }
    }

    /**
     * The flows as the report shows them: income and expenses per account and cost centre (the events they were kept with for
     * the moves, PR5, added up).
     *
     * @return list<Flow>
     */
    private function collapse(): array
    {
        $flows = [];
        foreach ($this->flows as $flow) {
            $parts = [];
            foreach ($flow['parts'] as $cat => $cents) {
                if (str_starts_with($cat, 'r:')) {
                    $cat = implode(':', array_slice(explode(':', $cat), 0, 3));
                }
                $parts[$cat] = ($parts[$cat] ?? 0) + $cents;
            }
            $flow['parts'] = array_filter($parts, fn (int $cents) => $cents !== 0);
            $flows[] = $flow;
        }

        return $flows;
    }

    /**
     * Credit notes and the number of the invoice they cancel (a credit note has its own number).
     *
     * @return array<int, string>
     */
    private function cancels(Carbon $to): array
    {
        return DB::table('journal_entries')->join('invoices as credit', 'credit.id', '=', 'journal_entries.source_id')
            ->join('invoices as original', 'original.id', '=', 'credit.corrects_id')
            ->where('journal_entries.kind', 'credit_note')->where('journal_entries.source_type', (new Invoice)->getMorphClass())
            ->whereDate('journal_entries.date', '<=', $to->toDateString())->whereNotNull('original.number')
            ->pluck('original.number', 'journal_entries.id')->map(fn ($number) => (string) $number)->all();
    }

    /**
     * Payments from before the start that were added to the opening after it was made (Opening::include): their opening
     * booking and the numbers of the invoices they (or their parts) are assigned to, so that it settles those invoices.
     */
    private function added(Carbon $to): void
    {
        $this->added = [];
        $type = (new Payment)->getMorphClass();
        $entries = DB::table('journal_entries')->where('kind', 'opening')->where('source_type', $type)->get(['id', 'source_id', 'date']);
        $this->addedPayments = array_values(array_unique($entries->map(fn ($e) => (int) $e->source_id)->all()));
        foreach ($entries as $e) {
            if (substr((string) $e->date, 0, 10) > $to->toDateString()) {
                continue;
            }
            $numbers = array_values(Invoice::query()->whereNotNull('number')->whereIn('id', Payment::query()->whereNotNull('invoice_id')
                ->where(fn ($q) => $q->whereKey((int) $e->source_id)->orWhere('parent_id', (int) $e->source_id))->select('invoice_id'))
                ->orderBy('id')->pluck('number')->map(fn ($n) => (string) $n)->all());
            if ($numbers !== []) {
                $this->added[(int) $e->id] = $numbers;
            }
        }
    }

    /** money, result, equity or pool */
    private function kind(int $account): string
    {
        $a = $this->accounts[$account] ?? ['type' => 'asset', 'money' => null, 'personal' => false];

        return match (true) {
            $a['money'] !== null => 'money',
            in_array($a['type'], ['income', 'expense'], true) => 'result',
            $a['type'] === 'equity' => 'equity',
            default => 'pool',
        };
    }

    /** @param  Line  $line */
    private function category(array $line): string
    {
        // Income and expenses with the event they belong to (PR5: their money follows a move of its lines).
        return $this->kind($line['account']) === 'result' ? 'r:'.$line['account'].':'.$line['cost_center'].':'.$line['event'] : 'e:'.$line['account'].':'.$line['fund'];
    }

    /** @param  Line  $line */
    private function pool(array $line): string
    {
        return $line['account'].':'.$line['person'];
    }

    /**
     * What open items an opening booking brings: they stand for "before the start".
     *
     * @param  list<Line>  $lines
     * @param  list<string>  $tags
     */
    private function opening(array $lines, array $tags, string $date): void
    {
        foreach ($lines as $line) {
            if ($this->kind($line['account']) === 'pool') {
                [, $rest, $tag] = $this->settle($this->pool($line), $line['value'], $tags);
                if ($rest > 0 && $line['account'] === $this->receivables && $line['person'] !== 0 && ! isset($this->opened[$line['person']])) {
                    $this->opened[$line['person']] = true;
                    $rest = $this->invoicesBeforeStart($this->pool($line), $line['person'], $rest, $date);
                }
                if ($rest < 0 && $line['account'] === $this->openExpenses && $line['person'] !== 0 && ! isset($this->openedClaims[$line['person']])) {
                    $this->openedClaims[$line['person']] = true;
                    $rest = $this->claimsBeforeStart($this->pool($line), $line['person'], $rest);
                }
                if ($rest !== 0) {
                    $this->put($this->pool($line), ['cat' => 'o:'.$line['account'], 'cents' => $rest, 'flow' => null, 'tag' => $tag]);
                }
            }
        }
    }

    /**
     * The receivables of a payer in the opening (Q9): what is open of each invoice from before the start stands for the
     * income accounts and cost centres of the invoice, under its number – so its payment is income. Open on the start day
     * is the invoice minus the payments assigned to it from before the start and its credit notes from before the start –
     * as the opening saw them: a payment added to the opening later settles the invoice with its own opening booking. If
     * the opening holds less (it is made from the documents as they were then), every invoice gets its share.
     *
     * @return int what is left of $cents (other open items of the opening)
     */
    private function invoicesBeforeStart(string $pool, int $person, int $cents, string $start): int
    {
        $invoices = Invoice::query()->where('payer_id', $person)->where('type', '!=', 'credit_note')->where('status', '!=', 'draft')
            ->whereNotNull('issued_on')->whereDate('issued_on', '<', $start)->whereNotNull('number')->where('total_cents', '>', 0)->orderBy('id')->get();
        $open = [];
        foreach ($invoices as $invoice) {
            $paid = (int) Payment::query()->where('invoice_id', $invoice->id)->whereDate('paid_on', '<', $start)
                ->whereNotIn('id', $this->addedPayments)->where(fn ($q) => $q->whereNull('parent_id')->orWhereNotIn('parent_id', $this->addedPayments))->sum('amount_cents');
            $credited = (int) Invoice::query()->where('type', 'credit_note')->where('corrects_id', $invoice->id)->where('status', '!=', 'draft')
                ->whereDate('issued_on', '<', $start)->sum('total_cents');
            $left = max(0, min((int) $invoice->total_cents, (int) $invoice->total_cents - $paid + $credited));
            if ($left > 0) {
                $open[$invoice->id] = $left;
            }
        }
        if ($open === []) {
            return $cents;
        }
        $used = min($cents, array_sum($open));
        $bookings = app(DocumentBookings::class);
        foreach ($this->scale($open, $used) as $id => $share) {
            $invoice = $invoices->firstWhere('id', $id);
            $revenue = $invoice !== null ? $bookings->revenueOf($invoice) : [];
            if ($share === 0 || $invoice === null || array_sum($revenue) === 0) {
                $used -= $share;

                continue;
            }
            foreach ($this->scale($revenue, $share) as $key => $part) {
                if ($part !== 0) {
                    $this->put($pool, ['cat' => 'r:'.$key.':0', 'cents' => $part, 'flow' => null, 'tag' => (string) $invoice->number]);
                }
            }
        }

        return $cents - $used;
    }

    /**
     * What the opening owes a person for expense claims from before the start (BH3): each claim of the opening stands for its
     * expense account and cost centre, under its receipt number – so its payout is expenditure of the year it is paid (cash
     * basis), as a paid invoice from before the start is income (Q9). The start states of the opening say which claims and how
     * much; if the opening holds less, every claim gets its share.
     *
     * @return int what is left of $cents (other open items of the opening; negative, as $cents)
     */
    private function claimsBeforeStart(string $pool, int $person, int $cents): int
    {
        $claims = [];
        $items = OpeningItem::query()->where('source_type', (new ExpenseClaim)->getMorphClass())->where('person_id', $person)->where('account_id', $this->openExpenses)
            ->where('cents', '<', 0)->orderBy('id')->get();
        foreach ($items as $item) {
            $claims[$item->source_id] = ($claims[$item->source_id] ?? 0) + $item->cents;
        }
        if ($claims === []) {
            return $cents;
        }
        $used = max($cents, array_sum($claims)); // both negative: at most what the opening holds
        $default = ExpenseClaims::defaultAccount()?->id;
        $standard = CostCenter::default()->id;
        $models = ExpenseClaim::query()->whereKey(array_keys($claims))->get()->keyBy('id');
        foreach ($this->scale($claims, $used) as $id => $share) {
            $claim = $models->get($id);
            $account = $claim->account_id ?? $default;
            if ($share === 0 || $claim === null || $account === null) {
                $used -= $share;

                continue;
            }
            $this->put($pool, ['cat' => 'r:'.$account.':'.($claim->cost_center_id ?? $standard).':'.($claim->event_id ?? 0), 'cents' => $share, 'flow' => null, 'tag' => self::claimTag($claim->id)]);
        }

        return $cents - $used;
    }

    /** The receipt number of an expense claim: its bookings (approval, payout, donation) carry it. */
    private static function claimTag(int $claim): string
    {
        return ExpenseClaims::text('receipt_number', ['id' => $claim]);
    }

    /**
     * A booking that moves money: the other lines say what for. Money that goes into an open item waits there for what
     * settles it.
     *
     * @param  array{id: int, number: int, date: string, kind: string, receipt: string|null, claim: int|null}  $entry
     * @param  list<Line>  $lines
     * @param  list<string>  $tags
     */
    private function money(array $entry, array $lines, int $money, bool $inPeriod, array $tags): void
    {
        $flow = $inPeriod ? count($this->flows) : null;
        $parts = [];
        foreach ($lines as $line) {
            $kind = $this->kind($line['account']);
            if ($kind === 'money') {
                continue; // a transfer between own money accounts cancels out
            }
            if ($kind !== 'pool') {
                $parts[$this->category($line)] = ($parts[$this->category($line)] ?? 0) - $line['value'];

                continue;
            }
            [$taken, $rest, $tag] = $this->settle($this->pool($line), $line['value'], $tags);
            foreach ($taken as $chunk) {
                $parts[$chunk['cat']] = ($parts[$chunk['cat']] ?? 0) + $chunk['cents'];
            }
            if ($rest !== 0) {
                $parts['b:'.$line['account']] = ($parts['b:'.$line['account']] ?? 0) - $rest;
                $this->put($this->pool($line), ['cat' => 'b:'.$line['account'], 'cents' => $rest, 'flow' => $flow, 'tag' => $tag]);
            }
        }
        if ($flow !== null) {
            // Also a transfer between own accounts (nothing to show): waiting money may name this flow.
            $this->flows[] = ['entry' => $entry['id'], 'number' => $entry['number'], 'date' => $entry['date'], 'cents' => $money, 'parts' => array_filter($parts, fn (int $cents) => $cents !== 0)];
        }
    }

    /**
     * A booking without money moves what open items stand for: a growing open item gets what the other lines stand for
     * (an invoice, a move between receivables and credits); money waiting in an open item takes the categories of what
     * settles it.
     *
     * @param  list<Line>  $lines
     * @param  list<string>  $tags
     */
    private function withoutMoney(array $lines, array $tags): void
    {
        /** @var list<Item> $items */
        $items = [];
        $sinks = [];
        foreach ($lines as $line) {
            if ($this->kind($line['account']) !== 'pool') {
                $items[] = ['cat' => $this->category($line), 'cents' => $line['value'], 'flow' => null, 'tag' => null, 'pool' => false, 'personal' => false];

                continue;
            }
            [$taken, $rest, $tag] = $this->settle($this->pool($line), $line['value'], $tags);
            foreach ($taken as $chunk) {
                $items[] = ['cat' => $chunk['cat'], 'cents' => -$chunk['cents'], 'flow' => $chunk['flow'], 'tag' => $chunk['tag'], 'pool' => true,
                    'personal' => $this->accounts[$line['account']]['personal'] ?? false];
            }
            if ($rest !== 0) {
                $sinks[] = ['pool' => $this->pool($line), 'account' => $line['account'], 'cents' => $rest, 'tag' => $tag];
            }
        }
        if ($sinks !== []) {
            $this->fill($sinks, $items);

            return;
        }
        $this->explain($items);
    }

    /**
     * Growing open items get what the other lines stand for, in proportion to their amounts; if that is not clear (open
     * items growing on both sides), each stands for itself.
     *
     * @param  list<array{pool: string, account: int, cents: int, tag: string|null}>  $sinks
     * @param  list<Item>  $items
     */
    private function fill(array $sinks, array $items): void
    {
        $total = array_sum(array_column($sinks, 'cents'));
        $positive = array_filter($sinks, fn (array $s) => $s['cents'] > 0);
        $vector = [];
        $chunks = [];
        foreach ($items as $item) {
            $key = $item['cat'].'|'.$item['flow'].'|'.$item['tag'];
            $vector[$key] = ($vector[$key] ?? 0) - $item['cents'];
            $chunks[$key] = ['cat' => $item['cat'], 'flow' => $item['flow'], 'tag' => $item['tag']];
        }
        $vector = array_filter($vector, fn (int $cents) => $cents !== 0);
        $oneSide = count($positive) === 0 || count($positive) === count($sinks);
        if (! $oneSide || $vector === [] || array_sum($vector) !== $total) {
            foreach ($sinks as $sink) {
                $this->put($sink['pool'], ['cat' => 'b:'.$sink['account'], 'cents' => $sink['cents'], 'flow' => null, 'tag' => $sink['tag']]);
            }

            return;
        }
        $left = $vector;
        foreach ($sinks as $i => $sink) {
            $share = $i === count($sinks) - 1 ? $left : $this->scale($vector, $sink['cents']);
            foreach ($share as $key => $cents) {
                $left[$key] -= $cents;
                if ($cents !== 0) {
                    // What comes from a document keeps its number; what a booking brings gets the document of the line.
                    $this->put($sink['pool'], ['cat' => $chunks[$key]['cat'], 'cents' => $cents, 'flow' => $chunks[$key]['flow'], 'tag' => $chunks[$key]['tag'] ?? $sink['tag']]);
                }
            }
        }
    }

    /**
     * Money that waited in an open item and is settled by this booking takes the categories of what settles it: the
     * receipts of an advance, the invoice a credit pays. Only when the booking is clear – all of it settles open items
     * of one kind, and for accounts not kept per person (equipment, a loan) only other open items, never an income or
     * expense line (a depreciation is no expenditure).
     *
     * @param  list<Item>  $items
     */
    private function explain(array $items): void
    {
        $waiting = array_values(array_filter($items, fn (array $i) => $i['flow'] !== null && isset($this->flows[$i['flow']])));
        if ($waiting === []) {
            return;
        }
        $others = array_values(array_filter($items, fn (array $i) => $i['flow'] === null));
        $personal = array_unique(array_column($waiting, 'personal'));
        $signs = array_unique(array_map(fn (array $i) => $i['cents'] > 0, $waiting));
        if (count($personal) !== 1 || count($signs) !== 1 || $others === []) {
            return;
        }
        if ($personal === [false] && in_array(false, array_column($others, 'pool'), true)) {
            return; // equipment, loans: money stays where it went
        }
        $by = [];
        foreach ($others as $other) {
            $by[$other['cat']] = ($by[$other['cat']] ?? 0) - $other['cents'];
        }
        $by = array_filter($by, fn (int $cents) => $cents !== 0);
        $sum = array_sum(array_column($waiting, 'cents'));
        if ($by === [] || array_sum($by) !== $sum) {
            return;
        }
        $left = $by;
        foreach ($waiting as $i => $item) {
            $share = $i === count($waiting) - 1 ? $left : $this->scale($by, $item['cents']);
            $flow = (int) $item['flow'];
            $parts = $this->flows[$flow]['parts'];
            $parts[$item['cat']] = ($parts[$item['cat']] ?? 0) - $item['cents'];
            foreach ($share as $cat => $cents) {
                $left[$cat] -= $cents;
                $parts[$cat] = ($parts[$cat] ?? 0) + $cents;
            }
            $this->flows[$flow]['parts'] = array_filter($parts, fn (int $cents) => $cents !== 0);
        }
    }

    /**
     * A line on a pool settles open items on the other side – of the documents the booking names if the pool knows one of
     * them, otherwise of all its documents in proportion – and the rest makes an open item grow (of the named document,
     * else of the receipt of the booking).
     *
     * @param  list<string>  $tags
     * @return array{0: list<Chunk>, 1: int, 2: string|null} what was taken out (in the sign of the pool), the rest, and the document of the rest
     */
    private function settle(string $pool, int $value, array $tags): array
    {
        $named = array_values(array_filter($tags, fn (string $tag) => isset($this->known[$pool][$tag])));
        $chunks = $this->pools[$pool] ?? [];
        $groups = [];
        foreach ($chunks as $chunk) {
            if ($named === [] || in_array($chunk['tag'], $named, true)) {
                $groups[(string) $chunk['tag']] = ($groups[(string) $chunk['tag']] ?? 0) + $chunk['cents'];
            }
        }
        // Only open items on the other side: a discount inside an invoice is never settled on its own.
        $groups = array_filter($groups, fn (int $sum) => $sum !== 0 && ($sum > 0) !== ($value > 0));
        $available = array_sum($groups);
        $release = $value === 0 || $available === 0 ? 0 : ($value > 0 ? min($value, -$available) : max($value, -$available));
        $taken = [];
        if ($release !== 0) {
            foreach ($this->scale($groups, -$release) as $group => $amount) {
                $keys = array_keys(array_filter($chunks, fn (array $c) => (string) $c['tag'] === (string) $group));
                $taken = [...$taken, ...$this->takeFrom($chunks, $keys, $amount)];
            }
            $chunks = array_values(array_filter($chunks, fn (array $c) => $c['cents'] !== 0));
        }
        $this->pools[$pool] = $chunks;
        $tag = $named[0] ?? ($tags[0] ?? null);

        return [$taken, $value - $release, $tag];
    }

    /**
     * @param  list<Chunk>  $chunks
     * @param  list<int>  $keys
     * @return list<Chunk>
     */
    private function takeFrom(array &$chunks, array $keys, int $amount): array
    {
        $vector = [];
        foreach ($keys as $key) {
            $vector[$key] = $chunks[$key]['cents'];
        }
        $taken = [];
        foreach ($this->scale($vector, $amount) as $key => $cents) {
            if ($cents !== 0) {
                $chunk = $chunks[$key];
                $chunks[$key] = ['cat' => $chunk['cat'], 'cents' => $chunk['cents'] - $cents, 'flow' => $chunk['flow'], 'tag' => $chunk['tag']];
                $taken[] = ['cat' => $chunk['cat'], 'cents' => $cents, 'flow' => $chunk['flow'], 'tag' => $chunk['tag']];
            }
        }

        return $taken;
    }

    /**
     * A vector of cents scaled to the sum $target, in proportion; the cents left by rounding go to the largest remainders.
     *
     * @template K of array-key
     *
     * @param  array<K, int>  $vector
     * @return array<K, int>
     */
    private function scale(array $vector, int $target): array
    {
        $total = array_sum($vector);
        if ($total === 0) {
            return array_map(fn () => 0, $vector);
        }
        $shares = [];
        $remainders = [];
        foreach ($vector as $key => $cents) {
            $shares[$key] = intdiv($cents * $target, $total);
            $remainders[$key] = ($cents * $target - $shares[$key] * $total) * ($total > 0 ? 1 : -1);
        }
        $missing = $target - array_sum($shares);
        if ($missing !== 0) {
            arsort($remainders);
            $order = array_keys($remainders);
            if ($missing < 0) {
                $order = array_reverse($order);
            }
            foreach (array_slice($order, 0, abs($missing)) as $key) {
                $shares[$key] += $missing > 0 ? 1 : -1;
            }
        }

        return $shares;
    }

    /** @param  Chunk  $chunk */
    private function put(string $pool, array $chunk): void
    {
        if ($chunk['tag'] !== null) {
            $this->known[$pool][$chunk['tag']] = true;
        }
        $chunks = $this->pools[$pool] ?? [];
        foreach ($chunks as $i => $existing) {
            if ($existing['cat'] === $chunk['cat'] && $existing['flow'] === $chunk['flow'] && $existing['tag'] === $chunk['tag']) {
                $chunks[$i] = ['cat' => $existing['cat'], 'cents' => $existing['cents'] + $chunk['cents'], 'flow' => $existing['flow'], 'tag' => $existing['tag']];
                $this->pools[$pool] = array_values(array_filter($chunks, fn (array $c) => $c['cents'] !== 0));

                return;
            }
        }
        $chunks[] = $chunk;
        $this->pools[$pool] = $chunks;
    }
}

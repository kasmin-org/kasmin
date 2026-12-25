<?php

namespace App\Support\Accounting;

use App\Models\Account;
use App\Models\BankImport;
use App\Models\CostCenter;
use App\Models\EventInstallment;
use App\Models\ExpenseClaim;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\MembershipType;
use App\Models\OpeningItem;
use App\Models\Payment;
use App\Models\Period;
use App\Models\Refund;
use App\Support\LocalTime;
use App\Support\Settings;
use App\Support\System\DatabaseErrors;
use App\Support\System\SystemNotifications;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Bookings from the documents of the finance part:
 * - an issued invoice: the payer owes the total (receivables), each line is income with its gross amount, a discount
 *   is booked on "Discounts given" – on the cost centre of the line;
 * - a credit note: the mirror of the invoice it cancels;
 * - a payment: the money goes where it now belongs – the receivables of the payer of its invoice, the credits of the
 *   family, the account it was booked on instead of an invoice, or – not assigned yet – the account "Unclear payments",
 * so the bank always matches the statement; when it moves later (assigned, credit used, invoice cancelled), the
 *   move is booked as its own entry on the day it happens;
 * - a refund: the credit is paid back.
 * A document is booked once and from the first period on; bookings are never changed. A document from before the start
 * of the accounting is part of the opening (Opening): its start state counts as booked, and a later change of it is
 * booked from there. A failure of the accounting never stops the finance part: it is logged and shown to the
 * administrators, and the backfill books what is missing.
 *
 * The receivables and credits of an invoice to an organisation of the address book are kept per organisation as they
 * are per person: in the keys of a payment the organisation is "o" and its number.
 *
 * @phpstan-type Line array{account: Account|int, debit?: int, credit?: int, cost_center?: int|null, fund?: int|null, supplier_id?: int|null, person_id?: int|null, organisation_id?: int|null, text?: string|null, event?: int|null, defer_until?: string|null}
 */
class DocumentBookings
{
    public const string NOTIFICATION = 'accounting_booking';

    /** The row of system_meta that counts the bookings that failed (failuresNoted()). */
    private const string FAILURES = 'accounting_booking_failures';

    /** @var list<string> documents that could not be booked by the last backfill, with the reason */
    public array $failures = [];

    public function __construct(private readonly Journal $journal) {}

    /** An invoice or credit note was issued; it is booked once the change is saved. */
    public function invoiceIssued(Invoice $invoice): void
    {
        if (! Accounting::used()) {
            return; // only invoicing: the documents are booked when the accounting is switched on and its first period created
        }
        DB::afterCommit(fn () => $this->safely($this->describe($invoice), fn () => $this->bookInvoice($invoice)));
    }

    /**
     * An open invoice was taken over from the system used before: it books no income – its open amount is added to the
     * opening (Opening::includeInvoice()), once the change is saved. Before the opening is made it comes along with it.
     */
    public function invoiceTakenOver(Invoice $invoice): void
    {
        if (! Accounting::used()) {
            return; // only invoicing: part of the opening once the accounting is switched on and its first period created
        }
        DB::afterCommit(fn () => $this->safely($this->describe($invoice), function () use ($invoice) {
            $opening = app(Opening::class);

            return $opening->ensure() ? $opening->includeInvoice($invoice) : null;
        }));
    }

    /** A payment was assigned, became a credit or moved; booked once the change is saved. */
    public function paymentChanged(Payment $payment): void
    {
        if (! Accounting::used()) {
            return;
        }
        // The day of the change: a move that has to wait for its period is booked with this day once the period exists.
        $day = LocalTime::today();
        DB::afterCommit(fn () => $this->safely($this->describe($payment), fn () => $this->bookPayment($payment, $day)));
    }

    /** A refund was paid out; booked once the change is saved. */
    public function refundPaid(Refund $refund): void
    {
        if (! Accounting::used()) {
            return;
        }
        DB::afterCommit(fn () => $this->safely($this->describe($refund), fn () => $this->bookRefund($refund)));
    }

    /**
     * Books every document from the first period (or from $from) on that has no booking yet – after the start of the
     * accounting, or after a booking failed. Safe to run again.
     *
     * Without a walk everything at once. Many documents take longer than a request may (about 0.1 s each), so the pages,
     * REST, MCP and the cron job book in blocks (Backfill): each block gets the walk that says where the run stands and
     * stops when the time of the block is used up. The steps below keep their order, so the bookings get their numbers
     * in the order of one run.
     *
     * @return int number of bookings made (by this block)
     */
    public function backfill(?Carbon $from = null, ?BackfillWalk $walk = null): int
    {
        $this->failures = [];
        $first = Period::query()->min('starts_on');
        if ($first === null || ! Accounting::used()) {
            return 0;
        }
        $walk ??= new BackfillWalk;
        $noted = $walk->failuresNoted ?? self::failuresNoted();
        $begin = Carbon::parse((string) $first)->startOfDay();
        $start = $begin->copy();
        if ($from !== null && $from->copy()->startOfDay()->gt($start)) {
            $start = $from->copy()->startOfDay();
        }
        $made = 0;
        $count = function (?JournalEntry $entry) use (&$made): void {
            $made += $entry !== null && $entry->wasRecentlyCreated ? 1 : 0;
        };
        // The opening of the open items first: once the start day has come.
        $opening = app(Opening::class);
        $walk->once(function () use ($opening, &$made, $walk): void {
            $before = JournalEntry::query()->count();
            $this->safely(['opening', [], 'opening'], function () use ($opening) {
                $opening->ensure();

                return null;
            }, $walk);
            $made += JournalEntry::query()->count() - $before;
        });
        // Invoices before payments, and an invoice before the credit note that cancels it.
        $walk->each(Invoice::query()->where('status', '!=', 'draft')->whereDate('issued_on', '>=', $start->toDateString()), 'issued_on',
            fn (Invoice $i) => $count($this->safely($this->describe($i), fn () => $this->bookInvoice($i), $walk)));
        $walk->each(Payment::query()->whereNull('parent_id')->whereDate('paid_on', '>=', $start->toDateString()), 'paid_on',
            fn (Payment $p) => $count($this->safely($this->describe($p), fn () => $this->bookPayment($p), $walk)));
        $walk->each(Refund::query()->where('status', 'done')->whereDate('done_on', '>=', $start->toDateString()), 'done_on',
            fn (Refund $r) => $count($this->safely($this->describe($r), fn () => $this->bookRefund($r), $walk)));
        // Payments and refunds from before the start that were recorded after the opening was made: added to it.
        $opened = $opening->made();
        $items = fn (string $type) => OpeningItem::query()->where('source_type', $type)->select('source_id');
        $walk->each($opened ? Payment::query()->whereNull('parent_id')->whereDate('paid_on', '<', $begin->toDateString())->whereNotIn('id', $items((new Payment)->getMorphClass())) : null, null,
            fn (Payment $p) => $count($this->safely($this->describe($p), fn () => $this->bookPayment($p), $walk)));
        $walk->each($opened ? Refund::query()->where('status', 'done')->whereDate('done_on', '<', $begin->toDateString())->whereNotIn('id', $items((new Refund)->getMorphClass())) : null, null,
            fn (Refund $r) => $count($this->safely($this->describe($r), fn () => $this->bookRefund($r), $walk)));
        // Open invoices taken over from the system used before after the opening was made, whose booking is missing: added to
        // it (a credit note of one adds it first itself).
        $walk->each($opened ? Invoice::query()->where('opening', true)->where('type', 'invoice')->where('status', '!=', 'draft')
            ->whereNotIn('id', $items((new Invoice)->getMorphClass())) : null, null,
            fn (Invoice $i) => $count($this->safely($this->describe($i), fn () => $opening->includeInvoice($i), $walk)));
        // Expense claims are booked when they are approved and paid; this books what is missing after the start moved
        // earlier: of claims that were part of the opening, the expense, payout or donation that now lies inside a period.
        $walk->each(ExpenseClaim::query()->whereIn('status', ['approved', 'paid', 'donated'])
            ->where(fn ($query) => $query->whereDate('date', '>=', $start->toDateString())->orWhereDate('paid_on', '>=', $start->toDateString())), null,
            function (ExpenseClaim $c) use (&$made, $walk): void {
                $this->safely($this->describe($c), function () use ($c, &$made) {
                    $made += app(ExpenseClaims::class)->bookMissing($c);

                    return null;
                }, $walk);
            });
        // Supplier invoices, their payments and cancellations (0.33) – e.g. those entered before the first period started earlier.
        $suppliers = app(SupplierInvoices::class);
        $made += $suppliers->backfill($start, $walk);
        $this->failures = [...$this->failures, ...$suppliers->failures];
        // Outgoing lines of the bank statement that are not matched yet wait on "Unclear payments" – also those
        // imported before 0.41 or before their period was created.
        $reconciliation = app(BankReconciliation::class);
        $made += $reconciliation->backfill($walk);
        $this->failures = [...$this->failures, ...$reconciliation->failures];
        // Deposits for later events whose period has begun are moved into it (0.33).
        $deferrals = app(Deferrals::class);
        $walk->once(function () use ($deferrals, &$made, $walk): void {
            $made += $deferrals->run();
            if ($deferrals->busy !== null) {
                $walk->unlessBusy($deferrals->busy); // in blocks: the whole unit again, it moves what is left
            }
            $this->failures = [...$this->failures, ...$deferrals->failures];
        });
        // Everything is booked: the notification of a failed booking is done with – unless a booking failed since the run
        // began that the run did not see (a document recorded or changed behind the place where the run stood). That
        // one waits for the next run.
        if ($walk->finished() && ! $walk->failedBefore && ! $this->hasFailures() && self::failuresNoted() === $noted) {
            app(SystemNotifications::class)->resolve(self::NOTIFICATION);
        }

        return $made;
    }

    /** Books an issued invoice or credit note; null if there is nothing to book (draft, before the first period, 0). */
    public function bookInvoice(Invoice $invoice): ?JournalEntry
    {
        $invoice = Invoice::query()->with('lines', 'event.series', 'event.installments')->find($invoice->id);
        $kind = $invoice?->type === 'credit_note' ? 'credit_note' : 'invoice';
        // An invoice taken over from the system used before books no income: it is part of the opening (Opening::includeInvoice()).
        if ($invoice === null || $invoice->status === 'draft' || $invoice->issued_on === null || $invoice->opening || ! $this->started($invoice->issued_on)) {
            return null;
        }
        if (($booked = $this->booked($invoice, $kind)) !== null) {
            return $booked;
        }
        $text = $kind === 'credit_note'
            ? $this->text('credit_note', ['number' => $invoice->number, 'invoice' => Invoice::query()->whereKey((int) $invoice->corrects_id)->value('number') ?? '–', 'payer' => $invoice->payer_name ?? '–'])
            : $this->text('invoice', ['number' => $invoice->number, 'payer' => $invoice->payer_name ?? '–']);

        // A credit note mirrors the booking of its invoice as its lines are now: worked out and booked in one transaction.
        return DB::transaction(function () use ($invoice, $kind, $text) {
            // The document first (as post() and a payment assigned to it lock it), then the numbering – never the numbering
            // before the document.
            Invoice::query()->whereKey($invoice->id)->lockForUpdate()->first();
            $lines = $kind === 'credit_note' ? $this->creditNoteLines($invoice) : $this->invoiceLines($invoice);
            if (! $this->hasAmounts($lines)) {
                return null; // only lines of 0, e.g. a free place
            }

            return $this->journal->post(['date' => $invoice->issued_on, 'text' => $text, 'receipt' => $invoice->number, 'kind' => $kind, 'source' => $invoice], $lines);
        });
    }

    /**
     * Books where the money of a payment – and of the parts split off it – belongs now: to the receivables of the payer
     * of its invoice, to the credits of the family, to the account it was booked on instead, or to "Unclear payments"
     * while it is not assigned. The first booking takes in the money on the day it was paid; later moves are booked
     * on the day they happen (a booking elsewhere on the day chosen for it). Null if nothing changed.
     *
     * $changedOn is the day the payment was changed (assigned, split, became a credit …), given when the change books it. A
     * move whose day has no open period yet is refused like every booking, but keeps that day (payments.move_due_on):
     * once the period exists, the backfill books the move with it – not with the day it is finally booked.
     */
    public function bookPayment(Payment $payment, ?Carbon $changedOn = null): ?JournalEntry
    {
        $rootId = $payment->parent_id ?? $payment->id;
        $waiting = null;
        try {
            return $this->bookPaymentNow($rootId, $changedOn, $waiting);
        } catch (AccountingException $e) {
            if ($waiting !== null) {
                // Outside the transaction that was rolled back: the day stays with the payment until the move is booked.
                Payment::query()->whereKey($rootId)->update(['move_due_on' => $waiting]);
            }
            throw $e;
        }
    }

    /** @param  string|null  $waiting  set to the day of a move before it is posted (kept if the posting is refused) */
    private function bookPaymentNow(int $rootId, ?Carbon $changedOn, ?string &$waiting): ?JournalEntry
    {
        // One booking at a time per payment: what is missing is worked out from what is booked.
        return DB::transaction(function () use ($rootId, $changedOn, &$waiting) {
            Payment::query()->whereKey($rootId)->lockForUpdate()->value('id');
            $rows = Payment::query()->where(fn ($q) => $q->whereKey($rootId)->orWhere('parent_id', $rootId))->with('invoice')->get();
            $root = $rows->firstWhere('id', $rootId);
            if (! $root instanceof Payment) {
                return null;
            }
            $startState = collect();
            if (! $this->started($root->paid_on)) {
                // From before the start: part of the opening once it is made; its start state counts as booked.
                $opening = app(Opening::class);
                if (! $opening->ensure()) {
                    return null;
                }
                $opening->lock();
                $startState = $opening->lines($root, true);
                if ($startState->isEmpty()) {
                    return $opening->include($root); // recorded after the opening was made
                }
            }
            $booked = $this->paymentLines($root)->concat($startState);
            $money = $this->bookedMoney($booked) ?? $this->moneyAccount($root);
            $delta = $this->subtract($this->wanted($rows, $money), $this->balances($booked));
            if ($delta === []) {
                if ($root->move_due_on !== null) {
                    Payment::query()->whereKey($root->id)->update(['move_due_on' => null]); // the changes cancelled out
                }

                return null;
            }

            return $this->postPayment($root, $rows, $delta, $money, $this->creditParty($booked, $rows), $changedOn, $waiting);
        });
    }

    /**
     * The entry for what is missing: money that comes in is booked on the day it was paid, a move between the unclear
     * payments, the receivables and the credits on the day it happens, a booking elsewhere on the day chosen for it.
     *
     * @param  Collection<int, Payment>  $rows
     * @param  array<string, int>  $delta
     */
    private function postPayment(Payment $root, Collection $rows, array $delta, Account $money, string $creditParty, ?Carbon $changedOn, ?string &$waiting): JournalEntry
    {
        $lines = [];
        // The event of the invoices it pays, when they are of one event (0.33) – on the money and the open items only: a part
        // booked elsewhere (e.g. a donation) is not for the event, and on an income account it would be deferred.
        $events = $rows->map(fn (Payment $p) => $p->invoice?->event_id)->filter()->unique();
        $event = $events->count() === 1 ? (int) $events->first() : null;
        $results = $this->resultAccounts();
        // Debit before credit, as an entry is read ("bank to receivables").
        foreach ([...array_filter($delta, fn (int $c) => $c > 0), ...array_filter($delta, fn (int $c) => $c < 0)] as $key => $cents) {
            [$account, $party, $center] = array_pad(explode(':', $key, 3), 3, '');
            $lines[] = $this->side((int) $account, $cents) + ['cost_center' => $center !== '' ? (int) $center : null]
                + self::partyFields($party === 'c' ? $creditParty : $party) + ['event' => in_array((int) $account, $results, true) ? null : $event];
        }
        $receipt = array_key_exists(self::key($money->id), $delta);
        $payer = $root->payer_name ?? $rows->first(fn (Payment $p) => $p->invoice !== null)->invoice->payer_name ?? '–';
        $what = $this->what($rows);
        $paidOn = $root->paid_on->copy();
        $paidOn->locale($this->locale());
        $text = $receipt ? $this->text('payment', ['payer' => $payer, 'what' => $what]) : $this->text('moved', ['date' => $paidOn->isoFormat('L'), 'payer' => $payer, 'what' => $what]);
        $numbers = $rows->map(fn (Payment $p) => $p->invoice?->number)->filter()->unique()->implode(', ');
        if ($receipt) {
            $day = $root->paid_on->copy();
        } elseif (($chosen = $this->chosenDay($rows, $delta)) !== null) {
            $day = $chosen->max($root->paid_on);
        } else {
            $day = $this->intendedDay($root, $changedOn)->max($root->paid_on);
            // Kept with the payment if the day has no open period yet – only the day of a change: a run without one (the
            // nightly run, "Book missing documents") leaves the day kept, or none for a move that waited before 0.42.
            $waiting = $changedOn !== null ? $day->toDateString() : null;
        }
        $entry = $this->journal->post([
            'date' => $day, 'text' => $text, 'receipt' => $numbers !== '' ? mb_substr($numbers, 0, 120) : null,
            'kind' => $receipt ? 'payment' : 'credit', 'source' => $root, 'once' => false,
        ], $lines);
        if ($root->move_due_on !== null) {
            Payment::query()->whereKey($root->id)->update(['move_due_on' => null]); // booked: nothing waits any more
        }

        return $entry;
    }

    /**
     * The day chosen for a booking elsewhere that the move books, or null.
     *
     * @param  Collection<int, Payment>  $rows
     * @param  array<string, int>  $delta
     */
    private function chosenDay(Collection $rows, array $delta): ?Carbon
    {
        $days = $rows->filter(fn (Payment $p) => $p->match === 'other' && $p->booked_on !== null && $p->booked_account_id !== null
            && array_key_exists($this->otherKey($p), $delta))->map(fn (Payment $p) => $p->booked_on?->copy());

        return $days->filter()->max();
    }

    /**
     * The day of a move: the day of the change that books it; when the backfill books a move that waited for its period,
     * the day kept with the payment – today if that day lies in a closed period now (Kasmin never books into a closed one).
     */
    private function intendedDay(Payment $root, ?Carbon $changedOn): Carbon
    {
        if ($changedOn !== null) {
            return $changedOn->copy()->startOfDay();
        }
        $kept = $root->move_due_on?->copy()->startOfDay();

        return $kept !== null && Period::of($kept)?->isClosed() !== true ? $kept : LocalTime::today();
    }

    /**
     * Takes a payment that is not assigned out of the books before it is deleted ("Ignore": it is no payment of this
     * account, e.g. a row of the wrong statement): its booking is booked back, on its day while that period is open, else
     * today. Refused (nothing changes) when that day has no open period. $why names it in the text: "removed", or
     * "returned" for the money of a payout that came back, which stays in the books through the booking back.
     */
    public function removePayment(Payment $payment, string $why = 'removed'): void
    {
        if (! Accounting::used()) {
            return; // nothing was booked
        }
        $opening = app(Opening::class);
        if (! $this->started($payment->paid_on) && $opening->has($payment)) {
            // Part of the opening: what it left on the open items goes back against the general fund.
            $opening->remove($payment, $this->linesOf($payment));

            return;
        }
        $lines = $this->paymentLines($payment);
        $net = [];
        foreach ($lines as $line) {
            $key = ($line->deferred_account_id ?? $line->account_id).':'.self::party($line->person_id, $line->organisation_id).':'.($line->cost_center_id ?? '');
            $net[$key] = ($net[$key] ?? 0) + $line->debit_cents - $line->credit_cents;
        }
        $net = array_filter($net);
        if ($net === []) {
            return;
        }
        $rows = [];
        $events = $lines->pluck('event_id')->filter()->unique();
        $results = $this->resultAccounts();
        foreach ([...array_filter($net, fn (int $c) => $c < 0), ...array_filter($net, fn (int $c) => $c > 0)] as $key => $cents) {
            [$account, $party, $center] = array_pad(explode(':', $key, 3), 3, '');
            $rows[] = $this->side((int) $account, -$cents) + self::partyFields($party) + ['cost_center' => $center !== '' ? (int) $center : null,
                'event' => $events->count() === 1 && ! in_array((int) $account, $results, true) ? (int) $events->first() : null];
        }
        $paidOn = $payment->paid_on->copy();
        $day = Period::of($paidOn)?->isClosed() === false ? $paidOn : LocalTime::today();
        $paidOn->locale($this->locale());
        $this->journal->post(['date' => $day, 'text' => $this->text($why, ['date' => $paidOn->isoFormat('L'), 'payer' => $payment->payer_name ?? '–']),
            'kind' => 'payment', 'source' => $payment, 'once' => false], $rows);
    }

    /** A refund pays a credit back: from the credits to the bank account the money came in on (or the standard bank). */
    public function bookRefund(Refund $refund): ?JournalEntry
    {
        $refund = Refund::query()->with('payment')->find($refund->id);
        if ($refund === null || $refund->status !== 'done' || $refund->done_on === null || $refund->amount_cents <= 0) {
            return null;
        }
        if (! $this->started($refund->done_on)) {
            // Paid back before the start: part of the opening; recorded after it was made, it is added to it.
            $opening = app(Opening::class);

            return $opening->ensure() && ! $opening->has($refund) ? $opening->include($refund) : null;
        }
        if (($booked = $this->booked($refund, 'refund')) !== null) {
            return $booked;
        }
        $lines = collect();
        $payment = $refund->payment;
        if ($payment !== null) {
            $this->bookPayment($payment); // the credit is booked before it is paid back
            $root = Payment::query()->find($payment->parent_id ?? $payment->id);
            $lines = $root !== null ? $this->linesOf($root) : collect();
        }
        // Refunds are bank transfers: from the bank account of the payment, else the standard bank.
        $money = $this->bookedMoney($lines);
        $money = $money !== null && $money->money === 'bank' ? $money : Account::system('bank');
        $creditLine = $lines->firstWhere('account_id', Account::system('credits')->id);
        $person = $creditLine?->organisation_id !== null ? null : ($creditLine->person_id ?? $refund->payer_id);
        $events = $lines->pluck('event_id')->filter()->unique(); // the event of the payment it pays back, if it has one
        $event = $events->count() === 1 ? (int) $events->first() : null;

        return $this->journal->post([
            'date' => $refund->done_on, 'text' => $this->text('refund', ['payer' => $refund->payer_name ?? '–']), 'kind' => 'refund', 'source' => $refund,
        ], [
            ['account' => Account::system('credits'), 'debit' => $refund->amount_cents, 'person_id' => $person, 'organisation_id' => $creditLine?->organisation_id, 'text' => mb_substr($refund->reason, 0, 250), 'event' => $event],
            ['account' => $money, 'credit' => $refund->amount_cents, 'event' => $event],
        ]);
    }

    /**
     * The payer owes the total; every line is income with its gross amount and the discount is booked on its own
     * account, both on the cost centre of the line.
     *
     * @return list<Line>
     */
    private function invoiceLines(Invoice $invoice): array
    {
        $installment = $invoice->event !== null ? $invoice->installmentAmong($invoice->event->installments) : null;
        $types = MembershipType::query()->whereIn('id', $invoice->lines->pluck('membership_type_id')->filter()->unique()->all())->get()->keyBy('id');
        $discounts = Account::system('discounts');
        // Every line names the event of the invoice, 0.33.
        $event = $invoice->event_id;
        $rows = [$this->side(Account::system('receivables'), $invoice->total_cents) + ['person_id' => $invoice->payer_id, 'organisation_id' => $invoice->organisation_id, 'text' => $invoice->payer_name, 'event' => $event]];
        foreach ($invoice->lines as $line) {
            [$account, $center] = $this->revenue($invoice, $line, $installment, $types->get((int) $line->membership_type_id));
            // A membership fee belongs to its period – one for a period in a later accounting period waits on
            // Deferred income until that accounting period begins (Deferrals, like a deposit for a later event).
            $defer = $line->kind === null && $line->membership_type_id !== null && $event === null ? $line->period_starts_on?->toDateString() : null;
            $rows[] = $this->side($account, -$line->grossCents()) + ['cost_center' => $center, 'text' => $line->description, 'event' => $event, 'defer_until' => $defer];
            if ($line->discount_cents !== 0) {
                $rows[] = $this->side($discounts, $line->discount_cents) + ['cost_center' => $center, 'text' => $line->discount_label ?? $line->description, 'event' => $event];
            }
            if ((int) $line->member_discount_cents !== 0) { // On the account of the discounts, like the others
                $rows[] = $this->side($discounts, (int) $line->member_discount_cents) + ['cost_center' => $center, 'text' => $line->member_discount_label ?? $line->description, 'event' => $event];
            }
        }

        return $rows;
    }

    /**
     * What an invoice stands for in the income statement, as its booking would book it (for the income and expenditure
     * account of an invoice from before the start): per income account and cost centre ("account:cost centre") its income,
     * discounts negative. The cost centre is resolved as the journal does it (line, event series, standard).
     *
     * @return array<string, int>
     */
    public function revenueOf(Invoice $invoice): array
    {
        $invoice->loadMissing('lines', 'event.series', 'event.installments');
        $result = [];
        $default = CostCenter::default()->id;
        foreach ($this->invoiceLines($invoice) as $row) {
            $account = $row['account'];
            $account = $account instanceof Account ? $account : Account::query()->find((int) $account);
            if ($account === null || ! $account->isResult()) {
                continue;
            }
            $center = isset($row['cost_center']) ? (int) $row['cost_center'] : null;
            $center ??= $invoice->event?->costCenterId() ?? $default;
            $key = $account->id.':'.$center;
            $result[$key] = ($result[$key] ?? 0) + (int) ($row['credit'] ?? 0) - (int) ($row['debit'] ?? 0);
        }

        return array_filter($result, fn (int $cents) => $cents !== 0);
    }

    /**
     * Income account and cost centre of an invoice line: a line of a single invoice names both itself. The cost
     * centre may be null: then the account's own or the standard cost centre.
     *
     * @return array{0: Account, 1: int|null}
     */
    private function revenue(Invoice $invoice, InvoiceLine $line, ?EventInstallment $installment, ?MembershipType $type): array
    {
        $event = $invoice->event;
        // The fee of a membership for the duration of an event: on the account and cost centre of its type, not of the instalment.
        $member = $line->kind === 'event_membership';
        // Membership fees can belong to a project, e.g. as a fixed part of the costs of the camp.
        $center = $line->cost_center_id ?? $type->cost_center_id ?? $event?->costCenterId();
        $configured = $line->revenue_account_id ?? ($member ? null : $installment?->revenue_account_id) ?? $type?->revenue_account_id;
        $configured = $configured !== null ? Account::query()->find($configured) : null; // an account deleted since: by the rules below
        $account = match (true) {
            $line->kind === 'cancellation_fee' => Account::system('cancellation_fees'),
            $configured !== null => $configured,
            $line->membership_type_id !== null => Account::system('membership_fees'),
            $invoice->event_id !== null => Account::system('event_income'),
            default => Account::system('other_income'),
        };

        return [$account, $center];
    }

    /**
     * The mirror of the cancelled invoice: of its booking, if it has one (so the accounts return exactly to where they
     * were), else of its lines. Every line of the booking on the cost centre it is on now: a series of the
     * event that changed its cost centre since the invoice moved its income – the credit note takes it back there, so
     * the old cost centre is not left below zero and the new one keeps nothing of the cancelled invoice.
     *
     * @return list<Line>
     */
    private function creditNoteLines(Invoice $credit): array
    {
        $original = $credit->corrects_id !== null ? Invoice::query()->with('lines', 'event.series', 'event.installments')->find($credit->corrects_id) : null;
        if ($original?->opening === true) {
            return $this->takenOverMirror($original);
        }
        $entry = $original !== null ? $this->booked($original, 'invoice') : null;
        if ($entry !== null) {
            // A deferred line (an invoice for a later event) is mirrored on its real account: the credit note is deferred
            // again if the event is still in a later period, else it takes the income back where it is now.
            return array_map(fn (array $l) => ['account' => $l['account'], 'debit' => $l['debit'], 'credit' => $l['credit'], 'cost_center' => $l['cost_center'],
                'person_id' => $l['person_id'], 'organisation_id' => $l['organisation_id'], 'text' => $l['text'], 'event' => $l['event'], 'defer_until' => $l['defer_until']], Journal::mirror($entry));
        }
        if ($original === null) {
            return $this->invoiceLines($credit); // its lines are negative: already the mirror
        }

        return array_map(fn (array $l) => ['debit' => $l['credit'] ?? 0, 'credit' => $l['debit'] ?? 0] + $l, $this->invoiceLines($original));
    }

    /**
     * The credit note of an invoice taken over from the system used before takes back what the opening holds for it – its
     * open amount on the receivables of the payer, against the general fund – and books no income: the invoice never did.
     * Nothing when the opening holds nothing of it (cancelled before the start). What was paid of it in the system used
     * before stays paid (it is no credit in Kasmin).
     *
     * @return list<Line>
     */
    private function takenOverMirror(Invoice $original): array
    {
        $opening = app(Opening::class);
        if ($opening->ensure()) {
            $opening->includeInvoice($original); // the booking of the invoice first, if it is missing
        }
        $entries = JournalEntry::query()->with('lines')->where('kind', 'opening')->where('source_type', $original->getMorphClass())->where('source_id', $original->id)
            ->whereDoesntHave('reversal')->orderBy('id')->get();
        $lines = [];
        foreach ($entries as $entry) {
            array_push($lines, ...Journal::mirror($entry)); // with the general fund of the opening
        }

        return $lines;
    }

    /**
     * What the family of payments should have booked: per key "account:person:cost centre" (person only for the
     * receivables, "c" for the credits, which belong to the family; the cost centre only for an income or expense account
     * a payment is booked on instead of an invoice) debit minus credit. What is not assigned yet is an unclear payment
     * The money is in the bank, but whose it is, is open.
     *
     * @param  Collection<int, Payment>  $rows
     * @return array<string, int>
     */
    private function wanted(Collection $rows, Account $money): array
    {
        $receivables = Account::system('receivables')->id;
        $wanted = [];
        foreach ($rows as $row) {
            if ($row->match === Payment::RETURNED) {
                continue; // a payout that came back: in the books through the reversal of the payout
            }
            $key = match (true) {
                $row->invoice_id !== null => self::key($receivables, self::party($row->invoice->payer_id ?? null, $row->invoice->organisation_id ?? null)),
                in_array($row->match, ['credit', 'refunded'], true) => self::key(Account::system('credits')->id, 'c'), // a refunded credit leaves with the refund
                $row->match === 'other' && $row->booked_account_id !== null => $this->otherKey($row),
                default => self::key(Account::system('suspense')->id),
            };
            $wanted[$key] = ($wanted[$key] ?? 0) - $row->amount_cents;
            $wanted[self::key($money->id)] = ($wanted[self::key($money->id)] ?? 0) + $row->amount_cents;
        }

        return $wanted;
    }

    /** The key of an account in the bookings of a payment: "account:person:cost centre". */
    private static function key(int $account, int|string|null $person = null, ?int $center = null): string
    {
        return $account.':'.($person ?? '').':'.($center ?? '');
    }

    /** Whose open item a line is in a key: the number of a person, "o" and the number of an organisation, or "". */
    public static function party(?int $person, ?int $organisation): string
    {
        return $organisation !== null ? 'o'.$organisation : ($person !== null ? (string) $person : '');
    }

    /**
     * The person or the organisation of a party in a key, as fields of a journal line.
     *
     * @return array{person_id: int|null, organisation_id: int|null}
     */
    public static function partyFields(string $party): array
    {
        return match (true) {
            str_starts_with($party, 'o') => ['person_id' => null, 'organisation_id' => (int) substr($party, 1)],
            $party !== '' => ['person_id' => (int) $party, 'organisation_id' => null],
            default => ['person_id' => null, 'organisation_id' => null],
        };
    }

    /** Where a payment booked elsewhere belongs: its account, for income and expenses with the cost centre that is booked. */
    private function otherKey(Payment $row): string
    {
        $account = Account::query()->find($row->booked_account_id);
        if ($account === null) {
            return self::key(Account::system('suspense')->id);
        }
        $center = $account->isResult() ? ($row->booked_cost_center_id ?? CostCenter::default()->id) : null;

        return self::key($account->id, null, $center);
    }

    /**
     * @param  Collection<int, JournalLine>  $lines
     * @return array<string, int>
     */
    private function balances(Collection $lines): array
    {
        $receivables = Account::system('receivables')->id;
        $credits = Account::system('credits')->id;
        $balances = [];
        foreach ($lines as $line) {
            // A line deferred by Kasmin counts on its real account: that is the account the payment wants it on.
            $account = $line->deferred_account_id ?? $line->account_id;
            $key = self::key($account, match ($account) {
                $receivables => self::party($line->person_id, $line->organisation_id), $credits => 'c', default => null,
            }, $line->cost_center_id);
            $balances[$key] = ($balances[$key] ?? 0) + $line->debit_cents - $line->credit_cents;
        }

        return $balances;
    }

    /**
     * @param  array<string, int>  $wanted
     * @param  array<string, int>  $have
     * @return array<string, int> what is missing, without zeros
     */
    private function subtract(array $wanted, array $have): array
    {
        $delta = [];
        foreach (array_unique([...array_keys($wanted), ...array_keys($have)]) as $key) {
            $cents = ($wanted[$key] ?? 0) - ($have[$key] ?? 0);
            if ($cents !== 0) {
                $delta[(string) $key] = $cents;
            }
        }

        return $delta;
    }

    /** @return Collection<int, JournalLine> the lines booked so far for a payment and its parts (reversed ones left out) */
    private function paymentLines(Payment $root): Collection
    {
        return JournalLine::query()->whereHas('entry', fn ($q) => $q->where('source_type', $root->getMorphClass())->where('source_id', $root->id)
            ->whereIn('kind', ['payment', 'credit'])->whereDoesntHave('reversal'))->get();
    }

    /**
     * The bank or cash account the money came in on: the money account with what came in (a payment booked elsewhere on
     * another own account takes it out there).
     *
     * @param  Collection<int, JournalLine>  $lines
     */
    private function bookedMoney(Collection $lines): ?Account
    {
        $ids = $lines->pluck('account_id')->unique()->all();
        $money = $ids === [] ? [] : Account::query()->whereIn('id', $ids)->whereNotNull('money')->pluck('id')->all();
        $in = [];
        foreach ($lines as $line) {
            if (in_array($line->account_id, $money, true)) {
                $in[$line->account_id] = ($in[$line->account_id] ?? 0) + $line->debit_cents - $line->credit_cents;
            }
        }
        arsort($in);
        $id = array_key_first(array_filter($in, fn (int $c) => $c > 0));

        return $id !== null ? Account::query()->find($id) : null;
    }

    /** The bank or cash account a payment came in on: where it is booked, else where it will be booked. */
    public function moneyAccountOf(Payment $payment): Account
    {
        $root = $payment->parent_id !== null ? (Payment::query()->find($payment->parent_id) ?? $payment) : $payment;

        return $this->bookedMoney($this->linesOf($root)) ?? $this->moneyAccount($root);
    }

    /**
     * How a payment with its parts would be booked as it is now – the start state of a payment from before the start of
     * the accounting (Opening): the money on its account and where it belongs.
     *
     * @return list<array{account_id: int, person_id: int|null, organisation_id: int|null, cost_center_id: int|null, cents: int}>
     */
    public function wouldBe(Payment $root): array
    {
        $rows = Payment::query()->where(fn ($q) => $q->whereKey($root->id)->orWhere('parent_id', $root->id))->with('invoice')->get();
        $credit = $this->creditParty(collect(), $rows);
        $lines = [];
        foreach ($this->wanted($rows, $this->moneyAccount($root)) as $key => $cents) {
            if ($cents === 0) {
                continue;
            }
            [$account, $who, $center] = array_pad(explode(':', $key, 3), 3, '');
            $lines[] = ['account_id' => (int) $account] + self::partyFields($who === 'c' ? $credit : $who) + ['cost_center_id' => $center !== '' ? (int) $center : null, 'cents' => $cents];
        }

        return $lines;
    }

    /**
     * What is booked for a payment: its bookings, and for a payment from before the start its start state.
     *
     * @return Collection<int, JournalLine>
     */
    private function linesOf(Payment $root): Collection
    {
        $lines = $this->paymentLines($root);

        return $this->started($root->paid_on) ? $lines : $lines->concat(app(Opening::class)->lines($root));
    }

    /**
     * Cash goes to the cash account, everything else to the bank: the bank account of the import if one has its IBAN
     * or name, else the standard bank.
     */
    private function moneyAccount(Payment $payment): Account
    {
        if ($payment->method === 'cash') {
            return Account::system('cash');
        }
        $name = trim((string) ($payment->bank_import_id !== null ? BankImport::query()->whereKey($payment->bank_import_id)->value('account') : ''));
        if ($name !== '') {
            $iban = strtoupper(str_replace(' ', '', $name));
            $match = Account::query()->where('money', 'bank')->where('active', true)->orderBy('sort')->get()
                ->first(fn (Account $a) => ($a->iban !== null && strtoupper(str_replace(' ', '', $a->iban)) === $iban) || $a->name === $name);
            if ($match !== null) {
                return $match;
            }
        }

        return Account::system('bank');
    }

    /**
     * Whose credit it is, as a party of the keys: who it was booked for, else the payer whose receivables it leaves, else the
     * payer stored with the payment, else the payer of the refund proposal or of an invoice of the payment. An
     * organisation the same way.
     *
     * @param  Collection<int, JournalLine>  $booked
     * @param  Collection<int, Payment>  $rows
     */
    private function creditParty(Collection $booked, Collection $rows): string
    {
        $of = fn (?JournalLine $l) => $l !== null ? self::party($l->person_id, $l->organisation_id) : '';
        $has = fn (JournalLine $l) => $l->person_id !== null || $l->organisation_id !== null;
        $credit = $of($booked->first(fn (JournalLine $l) => $l->account_id === Account::system('credits')->id && $has($l)));
        $receivable = $of($booked->first(fn (JournalLine $l) => $l->account_id === Account::system('receivables')->id && $has($l)));
        $stored = $rows->first(fn (Payment $p) => $p->payer_id !== null || $p->organisation_id !== null); // whose credit it is
        $invoice = $rows->first(fn (Payment $p) => $p->invoice !== null && ($p->invoice->payer_id !== null || $p->invoice->organisation_id !== null))?->invoice;

        return match (true) {
            $credit !== '' => $credit,
            $receivable !== '' => $receivable,
            $stored !== null => self::party($stored->payer_id, $stored->organisation_id),
            default => (string) (Refund::query()->whereIn('payment_id', $rows->pluck('id')->all())->whereNotNull('payer_id')->orderByDesc('id')->value('payer_id')
                ?? ($invoice !== null ? self::party($invoice->payer_id, $invoice->organisation_id) : '')),
        };
    }

    /** @param  Collection<int, Payment>  $rows */
    private function what(Collection $rows): string
    {
        $numbers = $rows->map(fn (Payment $p) => $p->invoice?->number)->filter()->unique()->implode(', ');
        $elsewhere = Account::query()->whereIn('id', $rows->filter(fn (Payment $p) => $p->invoice_id === null && $p->match === 'other')->pluck('booked_account_id')->filter()->all())->pluck('name')->implode(', ');
        $parts = array_filter([
            $numbers !== '' ? $this->text('what_invoices', ['numbers' => $numbers]) : null,
            $rows->contains(fn (Payment $p) => $p->invoice_id === null && in_array($p->match, ['credit', 'refunded'], true)) ? $this->text('what_credit') : null,
            $elsewhere !== '' ? $this->text('what_other', ['account' => $elsewhere]) : null,
            $rows->contains(fn (Payment $p) => $p->invoice_id === null && ! in_array($p->match, ['credit', 'refunded', 'other'], true)) ? $this->text('what_nothing') : null,
        ]);

        return $parts === [] ? $this->text('what_nothing') : implode(', ', $parts);
    }

    /**
     * Texts of the journal are in the language of the installation, whoever caused the booking.
     *
     * @param  array<string, string|int|null>  $values
     */
    private function text(string $key, array $values = []): string
    {
        return (string) trans('accounting.bookings.'.$key, $values, $this->locale());
    }

    private function locale(): string
    {
        $locale = Settings::get('default_locale');

        return in_array($locale, ['de', 'en'], true) ? $locale : app()->getLocale();
    }

    /** @return list<int> the income and expense accounts */
    private function resultAccounts(): array
    {
        return array_values(Account::query()->whereIn('type', ['income', 'expense'])->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    /** @return array{account: Account|int, debit?: int, credit?: int} a positive amount on the debit side, a negative one on the credit side */
    private function side(Account|int $account, int $cents): array
    {
        return $cents >= 0 ? ['account' => $account, 'debit' => $cents] : ['account' => $account, 'credit' => -$cents];
    }

    /** @param  list<Line>  $lines */
    private function hasAmounts(array $lines): bool
    {
        foreach ($lines as $line) {
            if (($line['debit'] ?? 0) > 0 || ($line['credit'] ?? 0) > 0) {
                return true;
            }
        }

        return false;
    }

    /** The accounting has started: there is a period on or before the day. Earlier documents belong to the opening. */
    private function started(\DateTimeInterface $date): bool
    {
        $first = Period::query()->min('starts_on');

        return $first !== null && Carbon::parse($date)->toDateString() >= Carbon::parse((string) $first)->toDateString();
    }

    private function hasFailures(): bool
    {
        return $this->failures !== [];
    }

    private function booked(Model $source, string $kind): ?JournalEntry
    {
        return JournalEntry::query()->with('lines')->where('kind', $kind)->where('source_type', $source->getMorphClass())->where('source_id', $source->getKey())
            ->whereDoesntHave('reversal')->first();
    }

    /**
     * Runs a booking; a failure is logged and shown to the administrators instead of stopping the finance part.
     *
     * $document: the text key of accounting.bookings.document, its values, and a reference without personal data.
     *
     * @param  array{0: string, 1: array<string, string>, 2: string}  $document
     * @param  Closure(): ?JournalEntry  $book
     */
    private function safely(array $document, Closure $book, ?BackfillWalk $walk = null): ?JournalEntry
    {
        try {
            return $book();
        } catch (Throwable $e) {
            $walk?->unlessBusy($e); // in a block of the backfill a locked database is no failure: the next block books it
            $this->failed($document, $e);

            return null;
        }
    }

    /**
     * How many bookings failed so far, a number that only grows: a run of the backfill that books everything resolves the
     * notification only if this is what it was when the run began.
     */
    public static function failuresNoted(): int
    {
        $noted = DB::table('system_meta')->where('key', self::FAILURES)->value('value');

        return is_numeric($noted) ? (int) $noted : 0;
    }

    /** @param  array{0: string, 1: array<string, string>, 2: string}  $document */
    private function failed(array $document, Throwable $e): void
    {
        try {
            DB::transaction(function (): void {
                // A row to lock, added only while it is missing (as the numbering of the bookings, Journal::lockNumbering()).
                if (DB::table('system_meta')->where('key', self::FAILURES)->lockForUpdate()->value('key') === null) {
                    DB::table('system_meta')->insertOrIgnore(['key' => self::FAILURES, 'value' => '0', 'created_at' => now(), 'updated_at' => now()]);
                }
                $noted = DB::table('system_meta')->where('key', self::FAILURES)->lockForUpdate()->value('value');
                DB::table('system_meta')->where('key', self::FAILURES)->update(['value' => (string) ((is_numeric($noted) ? (int) $noted : 0) + 1), 'updated_at' => now()]);
            });
        } catch (Throwable $count) {
            report($count);
        }
        $name = fn (string $locale) => (string) trans('accounting.bookings.document.'.$document[0], $document[1], $locale);
        $this->failures[] = $name(app()->getLocale()).': '.DatabaseErrors::describe($e);
        // The log names the document by its kind and number only (no payer, no name) and the error without the values
        // of a query.
        Log::warning('Accounting: '.$document[2].' could not be booked: '.DatabaseErrors::describe($e));
        if (! $e instanceof AccountingException) {
            report($e); // not a rule of the accounting: a bug, with its trace
        }
        // The notification is also sent by mail (digest): a rule of the accounting says what is wrong in Kasmin's own words;
        // any other error (a database error repeats the values of its query) only says that it is technical (after 0.46.2).
        $reason = fn (string $locale) => $e instanceof AccountingException ? $e->getMessage() : (string) trans('accounting.bookings.technical_error', [], $locale);
        // 0.47.1: the notification and its mail name the document by its kind and number or date only –
        // never the payer or the person of an expense claim; the name is shown only in Kasmin (page Periods, failures).
        $short = fn (string $locale) => (string) trans('accounting.bookings.document_short.'.$document[0], $document[1], $locale);
        try {
            // One notification until the backfill has booked everything; it names the last failure and says what to do
            // when the period of the date is missing or closed, with a link to the periods.
            app(SystemNotifications::class)->raise(self::NOTIFICATION, 'warning',
                ['de' => (string) trans('accounting.bookings.failed_title', [], 'de'), 'en' => (string) trans('accounting.bookings.failed_title', [], 'en')],
                ['de' => trans('accounting.bookings.not_booked', ['document' => $short('de'), 'error' => $reason('de')], 'de').' '.trans('accounting.bookings.not_booked_name', [], 'de'),
                    'en' => trans('accounting.bookings.not_booked', ['document' => $short('en'), 'error' => $reason('en')], 'en').' '.trans('accounting.bookings.not_booked_name', [], 'en')]);
        } catch (Throwable $notify) {
            report($notify);
        }
    }

    /** @return array{0: string, 1: array<string, string>, 2: string} */
    private function describe(Invoice|Payment|Refund|ExpenseClaim $document): array
    {
        return match (true) {
            $document instanceof Invoice => [$document->type === 'credit_note' ? 'credit_note' : 'invoice', ['number' => (string) ($document->number ?? $document->id)], ($document->type === 'credit_note' ? 'credit note' : 'invoice').' id '.$document->id],
            $document instanceof Payment => ['payment', ['date' => $document->paid_on->isoFormat('L'), 'payer' => (string) ($document->payer_name ?? '–')], 'payment id '.$document->id],
            $document instanceof ExpenseClaim => ['expense_claim', ['purpose' => $document->purpose, 'name' => $document->person->fullName(), 'number' => (string) $document->id, 'date' => $document->date->isoFormat('L')], 'expense claim id '.$document->id],
            default => ['refund', ['date' => $document->done_on?->isoFormat('L') ?? '', 'payer' => (string) ($document->payer_name ?? '–')], 'refund id '.$document->id],
        };
    }
}

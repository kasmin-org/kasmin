<?php

namespace App\Support\Accounting;

use App\Models\Account;
use App\Models\ExpenseClaim;
use App\Models\Fund;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\OpeningItem;
use App\Models\Payment;
use App\Models\Period;
use App\Models\Refund;
use App\Support\LocalTime;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The opening of the open items. Documents from before the start of the accounting – the first day of the
 * first period – are not booked one by one; what is open of them on the start day is one opening booking against the
 * general fund (equity): the open amounts of invoices (receivables per payer), unused credits (per person), payments that
 * are not assigned yet (unclear payments) and expense claims that are still owed (expenses to pay back per person).
 *
 * How: when the start day has come, Kasmin records for every document from before the start how it would have been booked
 * as it is then (its start state, OpeningItem). The lines on the open items are the opening booking; all lines of a
 * document are what counts as "already booked" for it, so a later change is booked from there on the day it happens –
 * a payment that becomes a credit after a cancellation books receivables to credits, the refund credits to bank, a claim
 * paid out only the payment. A document from before the start that is recorded only after the opening was made (e.g. an
 * old bank statement imported later) is added to the opening with its own booking against the general fund.
 *
 * An open invoice taken over from the system used before (an opening invoice, OpeningInvoices) belongs to the opening
 * whatever its date: its open amount (the total minus what was paid in that system) is a receivable of the payer against the
 * general fund, in a booking of the kind "Opening" of its own – on the start day while the first period is open, else on the
 * day it is taken over. It never books income; its payment books bank to receivables, its credit note the opening back.
 *
 * Moving the start of the first period (only while nothing is closed) makes the opening again: the opening and the
 * bookings made from the start states are removed and made anew for the new start, as if the first period had been created
 * with it today (Periods).
 */
class Opening
{
    private const string MARKER = 'accounting_opening_on';

    /** Accounts whose start states are in the opening booking: the open items. */
    public const OPEN_ITEMS = ['receivables', 'credits', 'suspense', 'open_expenses'];

    public function __construct(private readonly Journal $journal) {}

    /** The start of the accounting: the first day of the first period. */
    public function start(): ?Carbon
    {
        $first = Period::query()->min('starts_on');

        return $first !== null ? Carbon::parse((string) $first)->startOfDay() : null;
    }

    /** Whether the day is before the start of the accounting (false while there is no period). */
    public function before(\DateTimeInterface|string $day): bool
    {
        $start = $this->start();

        return $start !== null && Carbon::parse($day)->startOfDay()->lt($start);
    }

    /** Whether the opening for the start of the accounting has been made. */
    public function made(): bool
    {
        $start = $this->start();

        return $start !== null && DB::table('system_meta')->where('key', self::MARKER)->value('value') === $start->toDateString();
    }

    /**
     * made(), read past what a transaction saw before (locking reads, as has() with $fresh): what is committed in this
     * moment.
     */
    private function madeNow(): bool
    {
        $first = Period::query()->oldest('starts_on')->sharedLock()->first();
        $marker = DB::table('system_meta')->where('key', self::MARKER)->sharedLock()->value('value');

        return $first !== null && $marker === $first->starts_on->toDateString();
    }

    /**
     * Whether the opening is still to come: the start is known, the opening not made yet, and it can be made – its day has
     * not come yet, or the first period is open. (An accounting that started before 0.33 and closed its first period
     * keeps going without it: the documents from before its start stay unbooked.)
     */
    public function pending(): bool
    {
        $start = $this->start();

        return $start !== null && ! $this->made() && (LocalTime::today()->lt($start) || Period::query()->oldest('starts_on')->value('status') !== 'closed');
    }

    /**
     * Makes the opening once the start day has come (a first period that starts in the future gets it on that day, by the
     * nightly run or the next booking). Safe to call again; returns whether it is made.
     */
    public function ensure(): bool
    {
        $start = $this->start();
        if ($start === null || LocalTime::today()->lt($start)) {
            return false;
        }
        if ($this->made()) {
            return true;
        }
        if (! $this->pending()) {
            return false; // the first period is closed: it is not booked into any more
        }
        DB::transaction(function () use ($start) {
            // One at a time: the marker row is locked while the start states are recorded.
            DB::table('system_meta')->insertOrIgnore(['key' => self::MARKER, 'value' => '', 'created_at' => now(), 'updated_at' => now()]);
            if (DB::table('system_meta')->where('key', self::MARKER)->lockForUpdate()->value('value') === $start->toDateString()) {
                return;
            }
            $this->record($start);
            $this->book($start);
            // Every open invoice taken over from the system used before with a booking of its own, on the start day.
            Invoice::query()->where('opening', true)->where('type', 'invoice')->where('status', '!=', 'draft')->orderBy('id')->lazy(500)
                ->each(fn (Invoice $i) => $this->takenOver($i, $start, $start));
            DB::table('system_meta')->where('key', self::MARKER)->update(['value' => $start->toDateString(), 'updated_at' => now()]);
        });

        return true;
    }

    /** Waits while the opening is being made (the bookings of documents from before the start build on it). */
    public function lock(): void
    {
        DB::table('system_meta')->where('key', self::MARKER)->lockForUpdate()->value('value');
    }

    /**
     * Whether the document has a start state (it is part of the opening). $fresh: a locking read, which sees what was
     * committed last also inside a transaction that started before (MariaDB/MySQL read from a snapshot otherwise).
     */
    public function has(Model $document, bool $fresh = false): bool
    {
        return OpeningItem::query()->where('source_type', $document->getMorphClass())->where('source_id', $document->getKey())
            ->when($fresh, fn ($q) => $q->sharedLock())->exists();
    }

    /**
     * The start state of a document as journal lines (not saved): what counts as already booked for it. $fresh as in has().
     *
     * @return Collection<int, JournalLine>
     */
    public function lines(Model $document, bool $fresh = false): Collection
    {
        return OpeningItem::query()->where('source_type', $document->getMorphClass())->where('source_id', $document->getKey())
            ->when($fresh, fn ($q) => $q->sharedLock())->orderBy('id')->get()
            ->map(fn (OpeningItem $i) => new JournalLine(['account_id' => $i->account_id, 'person_id' => $i->person_id, 'organisation_id' => $i->organisation_id, 'cost_center_id' => $i->cost_center_id,
                'debit_cents' => max(0, $i->cents), 'credit_cents' => max(0, -$i->cents), 'text' => $i->text]))->values()->toBase();
    }

    /**
     * Adds a payment or refund from before the start that was recorded after the opening was made: its start state, and a
     * booking of its open items against the general fund – on the start day while the first period is open, else today.
     */
    public function include(Payment|Refund $document): ?JournalEntry
    {
        return DB::transaction(function () use ($document) {
            // Every change of the start states holds the marker: one at a time, and the check below sees the latest.
            $this->lock();
            $document->newQuery()->whereKey($document->getKey())->lockForUpdate()->first();
            // While this request waited for the lock, the start of the accounting may have moved (an earlier period): the
            // opening it wanted to add to is gone then, and the document may lie inside the accounting now. Nothing is
            // added to an opening that is not there: the run the new period asks for books the document.
            if (! $this->madeNow() || $this->has($document, true)) {
                return null;
            }
            $items = $document instanceof Payment ? $this->paymentItems($document) : $this->refundItems($document);
            $this->store($document, $items);
            $start = $this->start() ?? LocalTime::today();
            $day = Period::of($start)?->isClosed() === false ? $start : LocalTime::today();

            return $this->correct($document, $this->openItems($items), 'added', $day);
        });
    }

    /**
     * Adds an open invoice taken over from the system used before to the opening made already: its open amount as a
     * receivable of the payer against the general fund – on the start day while the first period is open, else today. Null
     * when it is part of the opening already, or the opening is not made (it brings the invoice along when it is made).
     */
    public function includeInvoice(Invoice $invoice): ?JournalEntry
    {
        if (! $invoice->opening || $invoice->type !== 'invoice') {
            return null;
        }

        return DB::transaction(function () use ($invoice) {
            $this->lock();
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->first();
            if ($locked === null || $locked->status === 'draft' || ! $this->madeNow() || $this->has($locked, true)) {
                return null;
            }
            $start = $this->start() ?? LocalTime::today();

            return $this->takenOver($locked, $start, Period::of($start)?->isClosed() === false ? $start : LocalTime::today());
        });
    }

    /**
     * What is open of an invoice taken over on the start day of the accounting: its total minus what was paid of it in the
     * system used before – nothing when a credit note from before the start cancelled it (its own payments in Kasmin have
     * start states of their own).
     */
    public static function openOfTakenOver(Invoice $invoice, Carbon $start): int
    {
        $cancelled = Invoice::query()->where('type', 'credit_note')->where('corrects_id', $invoice->id)->where('status', '!=', 'draft')
            ->whereNotNull('issued_on')->whereDate('issued_on', '<', $start->toDateString())->exists();

        return $cancelled ? 0 : max(0, $invoice->total_cents - $invoice->opening_paid_cents);
    }

    /** The start state and the booking of an invoice taken over: receivables of the payer against the general fund on $day. */
    private function takenOver(Invoice $invoice, Carbon $start, Carbon $day): ?JournalEntry
    {
        if ($this->has($invoice, true)) {
            return null;
        }
        $cents = self::openOfTakenOver($invoice, $start);
        $item = $this->item('receivables', $invoice->payer_id, $cents, $this->label($invoice), $invoice->organisation_id);
        $this->store($invoice, [$item]);
        if ($cents === 0) {
            return null;
        }

        return $this->journal->post(['date' => $day, 'text' => $this->text('taken_over', ['document' => $this->label($invoice), 'open' => Money::format($cents)]),
            'receipt' => $invoice->number, 'kind' => 'opening', 'source' => $invoice, 'once' => false, 'created_by_id' => null], [
                ['account' => $item['account_id'], 'person_id' => $item['person_id'], 'organisation_id' => $item['organisation_id'], 'text' => $item['text'], 'debit' => $cents],
                ['account' => 'funds', 'fund' => Fund::default()->id, 'credit' => $cents],
            ]);
    }

    /**
     * Takes a document out of the opening (a payment from before the start that is ignored): what its start state and the
     * bookings after it left on the open items is booked back against the general fund, today.
     *
     * @param  Collection<int, JournalLine>  $lines  the start state and the bookings since
     */
    public function remove(Model $document, Collection $lines): ?JournalEntry
    {
        $this->lock();
        $net = [];
        foreach ($lines as $line) {
            $key = $line->account_id.':'.DocumentBookings::party($line->person_id, $line->organisation_id);
            $net[$key] = ($net[$key] ?? 0) + $line->debit_cents - $line->credit_cents;
        }
        $items = [];
        foreach (array_filter($net) as $key => $cents) {
            [$account, $party] = explode(':', (string) $key, 2);
            $items[] = ['account_id' => (int) $account] + DocumentBookings::partyFields($party) + ['cost_center_id' => null, 'cents' => -$cents, 'text' => null];
        }
        $entry = $this->correct($document, $this->openItems($items), 'removed', LocalTime::today());
        OpeningItem::query()->where('source_type', $document->getMorphClass())->where('source_id', $document->getKey())->delete();

        return $entry;
    }

    /**
     * An expense claim of the opening is rejected: it is no longer owed. Expenses to pay back of the person back against
     * the general fund, today (the expense was never booked in the accounting: it belongs to the time before the start).
     */
    public function rejected(ExpenseClaim $claim): ?JournalEntry
    {
        return $this->correct($claim, [['account_id' => Account::system('open_expenses')->id, 'person_id' => $claim->person_id, 'organisation_id' => null, 'cost_center_id' => null, 'cents' => $claim->amount_cents, 'text' => $claim->purpose]],
            'claim_rejected', LocalTime::today(), ['name' => $claim->person->fullName(), 'purpose' => $claim->purpose]);
    }

    /**
     * A claim of the opening is paid out (or waived) with a day before the start, after the opening was made: it was not
     * owed on the start day after all. Expenses to pay back of the person back against the general fund, on the start day
     * while the first period is open, else today.
     */
    public function paidBefore(ExpenseClaim $claim): ?JournalEntry
    {
        $start = $this->start() ?? LocalTime::today();

        return $this->correct($claim, [['account_id' => Account::system('open_expenses')->id, 'person_id' => $claim->person_id, 'organisation_id' => null, 'cost_center_id' => null, 'cents' => $claim->amount_cents, 'text' => $claim->purpose]],
            'claim_paid_before', Period::of($start)?->isClosed() === false ? $start : LocalTime::today(), ['name' => $claim->person->fullName(), 'purpose' => $claim->purpose]);
    }

    /**
     * Removes the opening, the bookings Kasmin made from the start states and the start states themselves – when the start
     * of the accounting moves (only while no period is closed). ensure() makes it anew for the new start.
     */
    public function forget(): void
    {
        if (Period::query()->where('status', 'closed')->exists()) {
            throw AccountingException::because('opening_closed');
        }
        $this->lock(); // not while an opening is being made or something is added to it
        JournalEntry::query()->where(fn (Builder $q) => $this->derived($q))->lockForUpdate()->get()->each(function (JournalEntry $e) {
            $e->lines()->delete();
            $e->delete();
        });
        OpeningItem::query()->delete();
        DB::table('system_meta')->where('key', self::MARKER)->delete();
    }

    /**
     * Bookings Kasmin made from the start states: the opening, the bookings added to it or taken out of it, and the moves of
     * payments from before the start.
     *
     * @param  Builder<JournalEntry>  $query
     * @return Builder<JournalEntry>
     */
    public function derived(Builder $query): Builder
    {
        $payment = (new Payment)->getMorphClass();

        return $query->where(fn (Builder $q) => $q->where('kind', 'opening')->whereNotNull('source_type'))
            ->orWhere(fn (Builder $q) => $q->where('kind', 'credit')->where('source_type', $payment)
                ->whereIn('source_id', OpeningItem::query()->where('source_type', $payment)->select('source_id')));
    }

    /** Records the start state of every document from before the start, as it is now. */
    private function record(Carbon $start): void
    {
        $day = $start->toDateString();
        // Invoices taken over from the system used before, and their credit notes, have bookings of their own (takenOver()).
        $takenOver = Invoice::query()->where('opening', true)->select('id');
        Invoice::query()->where('status', '!=', 'draft')->whereNotNull('issued_on')->whereDate('issued_on', '<', $day)->where('total_cents', '!=', 0)
            ->where('opening', false)->where(fn (Builder $q) => $q->whereNull('corrects_id')->orWhereNotIn('corrects_id', $takenOver))
            ->orderBy('id')->lazy(500)->each(fn (Invoice $i) => $this->store($i, [$this->item('receivables', $i->payer_id, $i->total_cents, $this->label($i), $i->organisation_id)]));
        Payment::query()->whereNull('parent_id')->whereDate('paid_on', '<', $day)->orderBy('id')->lazy(500)->each(fn (Payment $p) => $this->store($p, $this->paymentItems($p)));
        Refund::query()->where('status', 'done')->whereNotNull('done_on')->whereDate('done_on', '<', $day)->orderBy('id')->lazy(500)->each(fn (Refund $r) => $this->store($r, $this->refundItems($r)));
        // A claim whose expense is booked already (approved after an earlier opening, or before 0.33) is in the books, not in
        // the opening.
        $booked = JournalEntry::query()->where('kind', 'expense')->where('source_type', (new ExpenseClaim)->getMorphClass())->whereDoesntHave('reversal')
            ->pluck('source_id')->flip();
        ExpenseClaim::query()->whereDate('date', '<', $day)->orderBy('id')->lazy(500)->each(function (ExpenseClaim $c) use ($start, $booked) {
            // Still owed on the start day: submitted or approved, or paid out (or waived) only from the start on.
            $owed = in_array($c->status, ['submitted', 'approved'], true) || (in_array($c->status, ['paid', 'donated'], true) && $c->paid_on !== null && $c->paid_on->gte($start));
            if ($owed && ! $booked->has($c->id)) {
                $this->store($c, [$this->item('open_expenses', $c->person_id, -$c->amount_cents, $this->label($c))]);
            }
        });
    }

    /** Books the opening: the open items of all start states per account and person, against the general fund. */
    private function book(Carbon $start): void
    {
        $accounts = Account::query()->whereIn('system_key', self::OPEN_ITEMS)->orderBy('sort')->get();
        $lines = [];
        foreach ($accounts as $account) {
            $sums = OpeningItem::query()->where('account_id', $account->id)->selectRaw('person_id, organisation_id, SUM(cents) AS total')
                ->groupBy('person_id', 'organisation_id')->orderBy('person_id')->orderBy('organisation_id')->get();
            foreach ($sums as $sum) {
                $cents = (int) $sum->getAttribute('total');
                if ($cents === 0) {
                    continue;
                }
                $person = $sum->getAttribute('person_id');
                $organisation = $sum->getAttribute('organisation_id'); // an organisation of the address book
                $texts = OpeningItem::query()->where('account_id', $account->id)->where('person_id', $person)->where('organisation_id', $organisation)
                    ->where('cents', '!=', 0)->orderBy('id')->pluck('text')->filter()->unique()->implode(', ');
                $lines[] = ['account' => $account, 'person_id' => $person !== null ? (int) $person : null, 'organisation_id' => $organisation !== null ? (int) $organisation : null,
                    'text' => mb_substr($texts, 0, 250)] + $this->side($cents);
            }
        }
        if ($lines === []) {
            return; // nothing was open on the start day
        }
        $net = array_sum(array_map(fn (array $l) => ($l['debit'] ?? 0) - ($l['credit'] ?? 0), $lines));
        if ($net !== 0) {
            $lines[] = ['account' => 'funds', 'fund' => Fund::default()->id] + $this->side(-$net);
        }
        $first = Period::query()->oldest('starts_on')->firstOrFail();
        $this->journal->post(['date' => $start, 'text' => $this->text('text', ['date' => $this->day($start)]), 'kind' => 'opening', 'source' => $first, 'created_by_id' => null], $lines);
    }

    /**
     * A booking against the opening: the open items given against the general fund.
     *
     * @param  list<array{account_id: int, person_id: int|null, organisation_id?: int|null, cost_center_id: int|null, cents: int, text: string|null}>  $items
     * @param  array<string, string>  $values
     */
    private function correct(Model $document, array $items, string $text, Carbon $day, array $values = []): ?JournalEntry
    {
        $lines = [];
        $net = 0;
        foreach ($items as $item) {
            if ($item['cents'] !== 0) {
                $lines[] = ['account' => $item['account_id'], 'person_id' => $item['person_id'], 'organisation_id' => $item['organisation_id'] ?? null, 'text' => $item['text']] + $this->side($item['cents']);
                $net += $item['cents'];
            }
        }
        if ($lines === []) {
            return null;
        }
        if ($net !== 0) {
            $lines[] = ['account' => 'funds', 'fund' => Fund::default()->id] + $this->side(-$net);
        }

        return $this->journal->post(['date' => $day, 'text' => $this->text($text, $values + ['document' => $this->label($document)]), 'kind' => 'opening', 'source' => $document,
            'once' => false, 'created_by_id' => null], $lines);
    }

    /**
     * @param  list<array{account_id: int, person_id: int|null, organisation_id?: int|null, cost_center_id: int|null, cents: int, text: string|null}>  $items
     * @return list<array{account_id: int, person_id: int|null, organisation_id?: int|null, cost_center_id: int|null, cents: int, text: string|null}>
     */
    private function openItems(array $items): array
    {
        $open = Account::query()->whereIn('system_key', self::OPEN_ITEMS)->pluck('id')->all();

        return array_values(array_filter($items, fn (array $i) => in_array($i['account_id'], $open, true)));
    }

    /** @return list<array{account_id: int, person_id: int|null, organisation_id?: int|null, cost_center_id: int|null, cents: int, text: string|null}> */
    private function paymentItems(Payment $payment): array
    {
        $label = $this->label($payment);

        return array_map(fn (array $l) => $l + ['text' => $label], app(DocumentBookings::class)->wouldBe($payment));
    }

    /**
     * The credit paid back, of the person whose credit it was.
     *
     * @return list<array{account_id: int, person_id: int|null, organisation_id?: int|null, cost_center_id: int|null, cents: int, text: string|null}>
     */
    private function refundItems(Refund $refund): array
    {
        $credits = Account::system('credits')->id;
        $payment = $refund->payment_id !== null ? Payment::query()->find($refund->payment_id) : null;
        $root = $payment !== null && $payment->parent_id !== null ? Payment::query()->find($payment->parent_id) : $payment;
        $item = $root !== null ? OpeningItem::query()->where('source_type', $root->getMorphClass())->where('source_id', $root->id)->where('account_id', $credits)->first() : null;
        if ($item?->organisation_id !== null) {
            return [$this->item('credits', null, $refund->amount_cents, $this->label($refund), $item->organisation_id)];
        }

        return [$this->item('credits', $item->person_id ?? $refund->payer_id, $refund->amount_cents, $this->label($refund))];
    }

    /**
     * @param  list<array{account_id: int, person_id: int|null, organisation_id?: int|null, cost_center_id: int|null, cents: int, text: string|null}>  $items
     */
    private function store(Model $document, array $items): void
    {
        $rows = [];
        foreach ($items as $item) {
            if ($item['cents'] !== 0) {
                $rows[] = $item + ['organisation_id' => null, 'source_type' => $document->getMorphClass(), 'source_id' => $document->getKey(), 'created_at' => now()];
            }
        }
        if ($rows !== []) {
            OpeningItem::query()->insert($rows);
        }
    }

    /** @return array{account_id: int, person_id: int|null, organisation_id: int|null, cost_center_id: null, cents: int, text: string} */
    private function item(string $account, ?int $person, int $cents, string $text, ?int $organisation = null): array
    {
        return ['account_id' => Account::system($account)->id, 'person_id' => $organisation !== null ? null : $person, 'organisation_id' => $organisation, 'cost_center_id' => null, 'cents' => $cents, 'text' => $text];
    }

    /** @return array{debit: int}|array{credit: int} */
    private function side(int $cents): array
    {
        return $cents >= 0 ? ['debit' => $cents] : ['credit' => -$cents];
    }

    /** The document as it is named in the texts of the opening, e.g. "Invoice R12", "Payment 03.09.2026". */
    private function label(Model $document): string
    {
        return match (true) {
            $document instanceof Invoice => $this->text('label.'.($document->type === 'credit_note' ? 'credit_note' : 'invoice'), ['number' => (string) ($document->number ?? $document->id)]),
            $document instanceof Payment => $this->text('label.payment', ['date' => $this->day($document->paid_on), 'payer' => (string) ($document->payer_name ?? '–')]),
            $document instanceof Refund => $this->text('label.refund', ['date' => $document->done_on !== null ? $this->day($document->done_on) : '–', 'payer' => (string) ($document->payer_name ?? '–')]),
            $document instanceof ExpenseClaim => $this->text('label.expense_claim', ['id' => (string) $document->id, 'purpose' => $document->purpose]),
            default => $this->text('label.period'),
        };
    }

    private function day(\DateTimeInterface $date): string
    {
        $day = Carbon::parse($date);
        $day->locale($this->locale());

        return $day->isoFormat('L');
    }

    /**
     * Texts of the journal are in the language of the installation, whoever caused the booking.
     *
     * @param  array<string, string>  $values
     */
    private function text(string $key, array $values = []): string
    {
        return (string) trans('accounting.opening.'.$key, $values, $this->locale());
    }

    private function locale(): string
    {
        $locale = Settings::get('default_locale');

        return in_array($locale, ['de', 'en'], true) ? $locale : app()->getLocale();
    }
}

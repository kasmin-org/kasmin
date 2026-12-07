<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\JournalReceiptController;
use App\Models\Account;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\Fund;
use App\Models\JournalEntry;
use App\Models\Organisation;
use App\Models\Period;
use App\Models\Person;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Origins;
use App\Support\Api\AccountingPresenter;
use App\Support\Api\Amount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The journal (E1): every booking with its lines. Scopes: finance:read, finance:write. Bookings are typed in with any
 * number of lines and are never changed or deleted, only reversed. Numbers run over all years.
 */
class BookingsController extends AccountingController
{
    /**
     * Bookings, newest first, with their lines, their origin, the document behind them and the accounts on each side (package
     * 19b). Filter by date (from, to), period, account (bookings with a line on it), cost_center, event (public id: bookings with
     * a line for it), kind, origin (manual, invoice, payment, refund, expense, advance, supplier_invoice, bank, asset, deferral,
     * opening, closing) and search (in the text and the receipt number). In pages.
     */
    public function index(Request $request): JsonResponse
    {
        $this->scope('finance:read');
        $data = $request->validate([
            'from' => ['sometimes', 'nullable', 'date'], 'to' => ['sometimes', 'nullable', 'date'], 'period' => ['sometimes', 'nullable'], 'account' => ['sometimes', 'nullable'],
            'cost_center' => ['sometimes', 'nullable'], 'kind' => ['sometimes', 'nullable', Rule::in(JournalEntry::KINDS)],
            'origin' => ['sometimes', 'nullable', Rule::in(array_keys(Origins::KINDS))], 'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'event' => ['sometimes', 'nullable', 'string', 'max:40'],
        ]);
        $event = filled($data['event'] ?? null) ? $this->lineEvent($data['event'], 'event') : null;
        $period = $this->findOptional(Period::class, $data['period'] ?? null, 'period');
        $account = $this->findOptional(Account::class, $data['account'] ?? null, 'account');
        $center = $this->findOptional(CostCenter::class, $data['cost_center'] ?? null, 'cost_center');
        $page = JournalEntry::query()->with(AccountingPresenter::BOOKING_WITH)
            ->when($data['from'] ?? null, fn (Builder $q, $from) => $q->whereDate('date', '>=', $from))
            ->when($data['to'] ?? null, fn (Builder $q, $to) => $q->whereDate('date', '<=', $to))
            ->when($period, fn (Builder $q, Period $p) => $q->whereBetween('date', [$p->starts_on->toDateString(), $p->ends_on->toDateString()]))
            ->when($account, fn (Builder $q, Account $a) => $q->whereHas('lines', fn ($l) => $l->where('account_id', $a->id)))
            ->when($center, fn (Builder $q, CostCenter $c) => $q->whereHas('lines', fn ($l) => $l->where('cost_center_id', $c->id)))
            ->when($event, fn (Builder $q, Event $e) => $q->whereHas('lines', fn ($l) => $l->where('event_id', $e->id)))
            ->when($data['kind'] ?? null, fn (Builder $q, $kind) => $q->where('kind', $kind))
            ->when(is_string($origin = $request->input('origin')) ? $origin : null, fn (Builder $q, string $origin) => Origins::filter($q, $origin))
            ->when(is_string($data['search'] ?? null) ? $data['search'] : null, fn (Builder $q, string $search) => $q->where(fn (Builder $s) => $s->where('text', 'like', '%'.$search.'%')->orWhere('receipt', 'like', '%'.$search.'%')))
            ->orderByDesc('number')->paginate($this->perPage());

        return response()->json(['data' => $page->getCollection()->map(fn (JournalEntry $e) => AccountingPresenter::booking($e))->values(), 'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    /** One booking with its lines, the period of its date and the booking it reverses or that reverses it. */
    public function show(int $booking): JsonResponse
    {
        $this->scope('finance:read');

        return response()->json(['data' => AccountingPresenter::booking(JournalEntry::query()->with(AccountingPresenter::BOOKING_WITH)->findOrFail($booking), true)]);
    }

    /** The receipt file of a booking (photo or PDF; logged). 404 without one or after its retention period. */
    public function receipt(int $booking): StreamedResponse
    {
        $this->scope('finance:read');

        return JournalReceiptController::download(JournalEntry::query()->findOrFail($booking));
    }

    /**
     * Books a typed-in booking: date (in an open period), text, receipt number and at least two lines with account
     * and debit or credit (amounts as decimals). Debit and credit must add up to the same amount. Lines on income
     * and expenses get a cost centre (else the standard one of the account, else the standard cost centre; it must
     * be active in the period), lines on the equity of the funds a fund (else the general fund); lines on accounts kept per
     * person a person (public id) – on receivables and credits instead an organisation of the address book (id or exact
     * name) –, lines on the payables to suppliers a supplier (id or exact name). A line of income or
     * expenses can name its event (public id): only an event of the cost centre of the line; without a cost centre the one
     * of the event is taken.
     */
    public function store(Request $request): JsonResponse
    {
        $this->scope('finance:write');
        $data = $request->validate([
            'date' => ['required', 'date'], 'text' => ['required', 'string', 'max:250'], 'receipt' => ['sometimes', 'nullable', 'string', 'max:120'],
            'lines' => ['required', 'array', 'min:2', 'max:200'], 'lines.*.account' => ['required'],
            'lines.*.debit' => ['nullable', 'numeric', Amount::rule(), 'min:0', 'max:100000000'], 'lines.*.credit' => ['nullable', 'numeric', Amount::rule(), 'min:0', 'max:100000000'],
            'lines.*.cost_center' => ['nullable'], 'lines.*.fund' => ['nullable'], 'lines.*.text' => ['nullable', 'string', 'max:250'],
            'lines.*.person' => ['nullable', 'string', 'max:40'], 'lines.*.supplier' => ['nullable'], 'lines.*.organisation' => ['nullable'], 'lines.*.event' => ['nullable', 'string', 'max:40'],
        ]);
        $lines = [];
        foreach (array_values($data['lines']) as $i => $line) {
            $lines[] = [
                'account' => $this->find(Account::class, $line['account'], "lines.{$i}.account"),
                'debit' => $this->cents($line['debit'] ?? 0), 'credit' => $this->cents($line['credit'] ?? 0),
                'cost_center' => $this->findOptional(CostCenter::class, $line['cost_center'] ?? null, "lines.{$i}.cost_center"),
                'fund' => $this->findOptional(Fund::class, $line['fund'] ?? null, "lines.{$i}.fund"),
                'person_id' => $this->linePerson($line['person'] ?? null, $line['account'], $i),
                'supplier_id' => $this->lineSupplier($line['supplier'] ?? null, $line['account'], $i),
                'organisation_id' => $this->lineOrganisation($line['organisation'] ?? null, $line['account'], $i),
                'text' => $line['text'] ?? null,
                'event' => filled($line['event'] ?? null) ? $this->lineEvent($line['event'], "lines.{$i}.event") : null,
            ];
        }
        $entry = app(Journal::class)->post(['date' => $data['date'], 'text' => $data['text'], 'receipt' => $data['receipt'] ?? null], $lines);

        return response()->json(['data' => AccountingPresenter::booking($entry->load(AccountingPresenter::BOOKING_WITH), true)], 201);
    }

    /** The person of a line (its public id), only on accounts kept per person; a 422 on the field when it does not fit. */
    private function linePerson(mixed $ref, mixed $account, int $i): ?int
    {
        if (blank($ref)) {
            return null;
        }
        $personal = in_array($this->find(Account::class, $account, "lines.{$i}.account")->system_key, Journal::PERSONAL, true);
        $person = $personal ? Person::query()->where('public_id', (string) $ref)->whereNull('anonymised_at')->first() : null;
        if ($person === null) {
            throw ValidationException::withMessages(["lines.{$i}.person" => [$personal
                ? 'No person with this id.'
                : 'A person goes only on receivables, credits, expenses to pay back and advances.']]);
        }

        return $person->id;
    }

    /** An event by its public id; a 422 on the field for an unknown one. */
    private function lineEvent(mixed $ref, string $field): Event
    {
        return Event::query()->where('public_id', (string) $ref)->first() ?? throw ValidationException::withMessages([$field => ['No event with this id.']]);
    }

    /** The supplier of a line (id or exact name), only on the payables to suppliers; a 422 on the field when it does not fit. */
    private function lineSupplier(mixed $ref, mixed $account, int $i): ?int
    {
        if (blank($ref)) {
            return null;
        }
        if (! in_array($this->find(Account::class, $account, "lines.{$i}.account")->system_key, Journal::PER_SUPPLIER, true)) {
            throw ValidationException::withMessages(["lines.{$i}.supplier" => ['A supplier goes only on the payables to suppliers.']]);
        }

        return $this->find(Organisation::class, $ref, "lines.{$i}.supplier")->id;
    }

    /** The organisation of a line (id or exact name), only on receivables and credits (V11); a 422 on the field when it does not fit. */
    private function lineOrganisation(mixed $ref, mixed $account, int $i): ?int
    {
        if (blank($ref)) {
            return null;
        }
        if (! in_array($this->find(Account::class, $account, "lines.{$i}.account")->system_key, Journal::PER_ORGANISATION, true)) {
            throw ValidationException::withMessages(["lines.{$i}.organisation" => ['An organisation goes only on receivables and credits.']]);
        }

        return $this->find(Organisation::class, $ref, "lines.{$i}.organisation")->id;
    }

    /**
     * Reverses a booking: a counter-booking with the same amounts on the opposite sides, dated on the original date
     * while its period is open, else today (or date, which must lie in an open period). Only typed-in bookings, fund transfers and typed-in opening bookings are
     * reversed; a booking of a document is corrected through the document, allocations and closings by reopening the
     * period. The answer is the reversal.
     */
    public function reverse(Request $request, int $booking): JsonResponse
    {
        $this->scope('finance:write');
        $entry = JournalEntry::query()->with('lines')->findOrFail($booking);
        $data = $request->validate(['text' => ['sometimes', 'nullable', 'string', 'max:250'], 'date' => ['sometimes', 'nullable', 'date']]);
        $reversal = app(Journal::class)->reverse($entry, $data['text'] ?? null, $data['date'] ?? null);

        return response()->json(['data' => AccountingPresenter::booking($reversal->load(AccountingPresenter::BOOKING_WITH), true)], 201);
    }
}

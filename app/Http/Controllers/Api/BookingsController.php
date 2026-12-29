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
use App\Support\Accounting\LineChanges;
use App\Support\Accounting\Origins;
use App\Support\Accounting\SimpleBooking;
use App\Support\Api\AccountingPresenter;
use App\Support\Api\Amount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The journal: every booking with its lines. Scopes: finance:read, finance:write. Bookings are typed in with any
 * number of lines, or simply as income, an expense or money between own money accounts. They are never deleted, only
 * reversed; afterwards only the cost centre or an account of their income and expense lines changes (with a reason that stays
 * at the booking). Numbers run over all years.
 */
class BookingsController extends AccountingController
{
    /**
     * Bookings, newest first, with their lines, their origin, the document behind them and the accounts on each side (package
     * 19b). Filter by date (from, to), period, account (bookings with a line on it), cost_center, event (public id: bookings with
     * a line for it), kind, origin (manual, invoice, payment, refund, expense, supplier_invoice, bank, asset, deferral,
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
     * and expenses get a cost centre (else the one of their event, else the standard cost centre; only an active
     * one), lines on the equity of the funds a fund (else the general fund); lines on accounts kept per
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

    /**
     * Books income, an expense or money between own money accounts without debit and credit, as Record a booking → Income or
     * expense in the admin interface; Kasmin makes the two lines. kind: income, expense or transfer. amount (decimal).
     * account: what it was for – an active income account (income) or expense account (expense), not one Kasmin keeps itself
     * (discounts, depreciation, allocations …); for a transfer the bank or cash account the money goes to (id, exact name or
     * account number). money_account: the bank or cash account the money came in on or went out of, for a transfer the one it
     * comes from (id, exact name, account number, or "bank" / "cash"). cost_center: income and expenses only, while cost
     * centres are used (409 else; default the standard cost centre). date (in an open period), text, receipt (its number).
     */
    public function simple(Request $request): JsonResponse
    {
        $this->scope('finance:write');
        $data = $request->validate([
            'kind' => ['required', Rule::in(SimpleBooking::KINDS)], 'amount' => ['required', 'numeric', Amount::rule(), 'min:0.01', 'max:100000000'],
            'account' => ['required'], 'money_account' => ['required'], 'cost_center' => ['sometimes', 'nullable'],
            'date' => ['required', 'date'], 'text' => ['required', 'string', 'max:250'], 'receipt' => ['sometimes', 'nullable', 'string', 'max:120'],
        ]);
        $kind = $request->string('kind')->toString();
        $account = $this->find(Account::class, $data['account'], 'account');
        if (! array_key_exists($account->id, SimpleBooking::accounts($kind))) {
            throw ValidationException::withMessages(['account' => [match ($kind) {
                'transfer' => 'For money between own money accounts: the active bank or cash account the money goes to.',
                'income' => 'An active income account that Kasmin does not keep itself (not discounts, fees or allocations).',
                default => 'An active expense account that Kasmin does not keep itself (not depreciation or allocations).',
            }]]);
        }
        $money = $this->moneyAccount($data['money_account'], 'money_account');
        if ($money->is($account)) {
            throw ValidationException::withMessages(['money_account' => ['The money cannot go from an account to the same account.']]);
        }
        $center = null;
        if (filled($data['cost_center'] ?? null)) {
            if ($kind === 'transfer') {
                throw ValidationException::withMessages(['cost_center' => ['Money between own money accounts has no cost centre.']]);
            }
            $this->requireSwitch('cost_centers');
            $center = $this->find(CostCenter::class, $data['cost_center'], 'cost_center')->id;
        }
        $entry = app(SimpleBooking::class)->book([
            'kind' => $kind, 'amount' => $this->cents($data['amount']), 'account' => $account->id, 'money' => $money->id, 'cost_center' => $center,
            'date' => $request->string('date')->toString(), 'text' => $request->string('text')->toString(), 'receipt' => $data['receipt'] ?? null,
        ]);

        return response()->json(['data' => AccountingPresenter::booking($entry->load(AccountingPresenter::BOOKING_WITH), true)], 201);
    }

    /**
     * Changes the cost centre or an account of booked income and expense lines of many bookings at once, as Change several in
     * the journal of the admin interface (at most 500): bookings (their ids), cost_center (id or exact name; only while cost
     * centres are used, 409 else) and/or account_from with account_to (an income or expense account replaced by another active
     * one of the same type; id, exact name or account number), reason (required, kept at every booking for good). dry_run true:
     * only what would happen. Amount, date, text and the money side never change; all bookings of the same document change
     * together. A booking in a closed period, reversed, a counter-booking or one Kasmin makes by its rules stays as it is, and
     * so does a line of an event (it keeps the cost centre of the series of the event). The answer: changed (with dry_run what
     * would change), refused (per reason the numbers of the bookings left as they are), dry_run.
     */
    public function change(Request $request): JsonResponse
    {
        $this->scope('finance:write');
        $data = $request->validate([
            'bookings' => ['required', 'array', 'min:1', 'max:'.LineChanges::MAX], 'bookings.*' => ['integer'],
            'cost_center' => ['sometimes', 'nullable'], 'account_from' => ['nullable', 'required_with:account_to'], 'account_to' => ['nullable', 'required_with:account_from'],
            'reason' => ['required', 'string', 'max:250'], 'dry_run' => ['sometimes', 'boolean'],
        ]);
        if (filled($data['cost_center'] ?? null)) {
            $this->requireSwitch('cost_centers');
        }
        $change = [
            'cost_center' => $this->findOptional(CostCenter::class, $data['cost_center'] ?? null, 'cost_center')?->id,
            'account_from' => $this->findOptional(Account::class, $data['account_from'] ?? null, 'account_from')?->id,
            'account_to' => $this->findOptional(Account::class, $data['account_to'] ?? null, 'account_to')?->id,
        ];
        $ids = $this->uniqueIds($data['bookings']);
        $entries = JournalEntry::query()->whereKey($ids)->orderBy('id')->get();
        abort_unless($entries->count() === count($ids), 404, 'Unknown booking.');
        $changes = app(LineChanges::class);
        $changes->check($change); // a change that is not possible at all: 422 with the reason
        $dryRun = $request->boolean('dry_run');
        if ($dryRun) {
            $preview = $changes->preview($entries, $change);
            $result = ['changed' => count($preview['ok']), 'refused' => $preview['refused']];
        } else {
            $result = $changes->apply($ids, $change, $request->string('reason')->toString(), $this->user());
        }

        return response()->json(['changed' => $result['changed'], 'refused' => (object) $result['refused'], 'dry_run' => $dryRun]);
    }

    private function user(): Person
    {
        $person = auth()->user();

        return $person instanceof Person ? $person : abort(401);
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
                : 'A person goes only on receivables, credits and expenses to pay back.']]);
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

    /** The organisation of a line (id or exact name), only on receivables and credits; a 422 on the field when it does not fit. */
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

<?php

namespace App\Http\Controllers\Api;

use App\Models\Account;
use App\Models\CostCenter;
use App\Models\JournalEntry;
use App\Models\OutgoingPayment;
use App\Models\Person;
use App\Support\Accounting\BankReconciliation;
use App\Support\Api\AccountingPresenter;
use App\Support\Api\ApiContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Outgoing payments of the bank statement (0.33): the outgoing lines of the statements imported in the admin interface,
 * matched with the bookings that already paid the money out. A payout counts as paid when it is triggered; a matched
 * line only confirms its booking. Bookings by their id; amounts as decimals; IBANs only masked. Scopes: finance:read,
 * finance:write.
 */
class OutgoingPaymentsController extends AccountingController
{
    /** The lines, the newest first; filter status (unmatched, suggested, matched, ignored or open), account (a bank account), from, to. In pages. */
    public function index(Request $request): JsonResponse
    {
        $this->scope('finance:read');
        $data = $request->validate([
            'status' => ['sometimes', 'nullable', Rule::in([...OutgoingPayment::STATUSES, 'open'])], 'account' => ['sometimes', 'nullable'],
            'from' => ['sometimes', 'nullable', 'date'], 'to' => ['sometimes', 'nullable', 'date'],
        ]);
        $account = $this->bank($data['account'] ?? null);
        $page = OutgoingPayment::query()->with('account', 'entries.lines')
            ->when($data['status'] ?? null, fn ($q, string $status) => $q->whereIn('status', $status === 'open' ? OutgoingPayment::OPEN : [$status]))
            ->when($account, fn ($q, Account $a) => $q->where('account_id', $a->id))
            ->when($data['from'] ?? null, fn ($q, string $from) => $q->whereDate('booked_on', '>=', $from))
            ->when($data['to'] ?? null, fn ($q, string $to) => $q->whereDate('booked_on', '<=', $to))
            ->latest('booked_on')->orderByDesc('id')->paginate($this->perPage());

        return response()->json(['data' => $page->getCollection()->map(fn (OutgoingPayment $l) => self::line($l))->values(),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    /**
     * The bookings a line can be matched with: money out of its bank account (not more than the line, which they make up
     * together), not confirmed by another line, from a year before to a month after it, the nearest first.
     */
    public function candidates(int $line): JsonResponse
    {
        $this->scope('finance:read');
        $model = OutgoingPayment::query()->findOrFail($line);
        $candidates = app(BankReconciliation::class)->candidates($model, wide: true)->filter(fn (array $c) => $c['cents'] <= $model->amount_cents);

        return response()->json(['data' => $candidates->map(fn (array $c) => self::booking($c['entry'], $model->account_id))->values(),
            'suggestion' => array_map(intval(...), (array) $model->suggestion)]);
    }

    /** Matches a line: bookings (ids) that together take exactly its amount out of its bank account; without them, its suggestion is confirmed. Nothing is booked. */
    public function match(Request $request, int $line): JsonResponse
    {
        $this->scope('finance:write');
        $model = OutgoingPayment::query()->findOrFail($line);
        $data = $request->validate(['bookings' => ['sometimes', 'nullable', 'array', 'max:100'], 'bookings.*' => ['integer']]);

        return response()->json(['data' => self::line(app(BankReconciliation::class)->match($model, array_values(array_map(intval(...), (array) ($data['bookings'] ?? []))), $this->user()))]);
    }

    /**
     * Books a line Kasmin has no booking for, on its day and from its bank account: kind account (account, cost_center,
     * text), supplier_invoice (the id of an open supplier invoice, e.g. a direct debit), expense_claims (ids of approved
     * claims transferred in online banking, together the amount; no SEPA file), refund (the id of a proposed refund) or
     * overpaid (Q15: more went to a person than booked – bookings: ids of the bookings that are part of the line, e.g. the
     * payout, may be empty; person: public id; the difference becomes an advance to the person, text its purpose).
     * supplier_invoice and expense_claims mark money as paid out like the payments of supplier invoices and the payout of
     * expense claims: they also need approvals:decide (Q43), for every token; refund and overpaid as well (PA2).
     */
    public function book(Request $request, int $line): JsonResponse
    {
        $this->scope('finance:write');
        // Q43: marking claims as paid out or a supplier invoice as paid releases money, on this way as on the others.
        match ($request->string('kind')->toString()) {
            'expense_claims' => ApiContext::requireMoneyRelease('booking an outgoing line as the payout of expense claims'),
            'supplier_invoice' => ApiContext::requireMoneyRelease('booking an outgoing line as the payment of a supplier invoice'),
            // PA2: a refund marked as paid back, money paid too much handed out as an advance.
            'refund' => ApiContext::requireMoneyRelease('booking an outgoing line as a refund'),
            'overpaid' => ApiContext::requireMoneyRelease('booking an outgoing line as money paid too much (an advance)'),
            default => null,
        };
        $model = OutgoingPayment::query()->findOrFail($line);
        $data = $request->validate([
            'kind' => ['required', Rule::in(BankReconciliation::BOOK_KINDS)], 'account' => ['required_if:kind,account', 'nullable'], 'cost_center' => ['sometimes', 'nullable'],
            'text' => ['sometimes', 'nullable', 'string', 'max:250'], 'supplier_invoice' => ['required_if:kind,supplier_invoice', 'nullable', 'integer'],
            'expense_claims' => ['required_if:kind,expense_claims', 'nullable', 'array', 'max:200'], 'expense_claims.*' => ['integer'],
            'refund' => ['required_if:kind,refund', 'nullable', 'integer'],
            // Q15: paid too much – the bookings that are part of the line and the person who got the difference as an advance.
            'person' => ['required_if:kind,overpaid', 'nullable', 'string'], 'bookings' => ['sometimes', 'nullable', 'array', 'max:50'], 'bookings.*' => ['integer'],
        ]);
        $kind = (string) $data['kind'];

        return response()->json(['data' => self::line(app(BankReconciliation::class)->book($model, [
            'kind' => $kind,
            'account_id' => $kind === 'account' ? $this->find(Account::class, $data['account'], 'account')->id : null,
            'cost_center_id' => $kind === 'account' ? $this->findOptional(CostCenter::class, $data['cost_center'] ?? null, 'cost_center')?->id : null,
            'text' => isset($data['text']) ? (string) $data['text'] : null,
            'supplier_invoice_id' => $data['supplier_invoice'] ?? null,
            'expense_claim_ids' => array_values(array_map(intval(...), (array) ($data['expense_claims'] ?? []))),
            'refund_id' => $data['refund'] ?? null,
            'person_id' => $kind === 'overpaid' ? $this->person((string) $data['person'])->id : null,
            'entry_ids' => array_values(array_map(intval(...), (array) ($data['bookings'] ?? []))),
        ], $this->user()))]);
    }

    /** A line that needs no booking in Kasmin (e.g. from before the accounting): reason. */
    public function ignore(Request $request, int $line): JsonResponse
    {
        $this->scope('finance:write');
        $model = OutgoingPayment::query()->findOrFail($line);
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'max:250']])['reason'];

        return response()->json(['data' => self::line(app(BankReconciliation::class)->ignore($model, $reason, $this->user()))]);
    }

    /** Makes a matched or ignored line open again; its bookings stay. From then on it is only suggested, never matched by itself. */
    public function reset(int $line): JsonResponse
    {
        $this->scope('finance:write');
        $model = OutgoingPayment::query()->findOrFail($line);

        return response()->json(['data' => self::line(app(BankReconciliation::class)->reset($model, $this->user()))]);
    }

    /** Matches every open line again (optionally of one bank account), e.g. after a payout was recorded after the import. */
    public function rematch(Request $request): JsonResponse
    {
        $this->scope('finance:write');
        $data = $request->validate(['account' => ['sometimes', 'nullable']]);

        return response()->json(['matched' => app(BankReconciliation::class)->matchOpen($this->bank($data['account'] ?? null))]);
    }

    /** Payouts and typed bookings that took money out of a bank account up to the last imported line, but that no line confirms. */
    public function unconfirmed(Request $request): JsonResponse
    {
        $this->scope('finance:read');
        $data = $request->validate(['account' => ['sometimes', 'nullable']]);
        $rows = app(BankReconciliation::class)->unconfirmed($this->bank($data['account'] ?? null));

        return response()->json(['data' => $rows->map(fn (array $r) => [
            'booking' => self::booking($r['entry'], $r['account']->id), 'account' => AccountingPresenter::ref($r['account']), 'amount' => $r['cents'] / 100,
            'days_before_last_line' => $r['days'],
        ])->values()]);
    }

    /** @return array<string, mixed> */
    public static function line(OutgoingPayment $l): array
    {
        $suggested = $l->status === 'suggested' ? JournalEntry::query()->with('lines')->whereIn('id', array_map(intval(...), (array) $l->suggestion))->orderBy('number')->get() : collect();

        return [
            'id' => $l->id, 'date' => $l->booked_on->toDateString(), 'amount' => $l->amount_cents / 100, 'name' => $l->name, 'iban' => $l->maskedIban(),
            'reference' => $l->reference, 'account' => AccountingPresenter::ref($l->account), 'status' => $l->status, 'match' => $l->match, 'note' => $l->note,
            'auto_match' => $l->auto_match,
            'bookings' => ($l->relationLoaded('entries') ? $l->entries : $l->entries()->with('lines')->get())->sortBy('number')
                ->map(fn (JournalEntry $e) => self::booking($e, $l->account_id))->values()->all(),
            'suggestion' => $suggested->map(fn (JournalEntry $e) => self::booking($e, $l->account_id))->values()->all(),
            'matched_at' => $l->matched_at?->toIso8601String(), 'import' => $l->bank_import_id,
        ];
    }

    /** @return array{id: int, number: int, date: string, text: string, kind: string, amount: float|int} what the booking takes out of the bank account */
    private static function booking(JournalEntry $e, int $accountId): array
    {
        return ['id' => $e->id, 'number' => $e->number, 'date' => $e->date->toDateString(), 'text' => $e->text, 'kind' => $e->kind,
            'amount' => AccountingPresenter::amount(BankReconciliation::out($e, $accountId))];
    }

    /** A bank account by id, exact name or number; null for none. */
    private function bank(mixed $reference): ?Account
    {
        $account = $this->findOptional(Account::class, $reference, 'account');
        if ($account !== null && $account->money !== 'bank') {
            throw ValidationException::withMessages(['account' => ['Choose a bank account (id or exact name).']]);
        }

        return $account;
    }

    private function user(): Person
    {
        $person = auth()->user();

        return $person instanceof Person ? $person : abort(401);
    }
}

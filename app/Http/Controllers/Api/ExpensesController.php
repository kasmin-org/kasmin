<?php

namespace App\Http\Controllers\Api;

use App\Models\Account;
use App\Models\Advance;
use App\Models\ExpenseClaim;
use App\Models\JournalEntry;
use App\Models\Person;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Advances;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Api\Amount;
use App\Support\Api\ApiContext;
use App\Support\Finance\Iban;
use App\Support\LocalTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Expense claims and advances (E1d.3). Scopes: finance:read, finance:write. IBANs are shown masked; the SEPA file of a
 * payout comes back only to a token with the scope finance:sepa (on REST as on MCP).
 */
class ExpensesController extends ApiController
{
    /** Expense claims, newest first; filter by status and person. In pages. */
    public function index(Request $request): JsonResponse
    {
        $this->scope('finance:read');
        $data = $request->validate(['status' => ['sometimes', 'nullable', Rule::in(ExpenseClaim::STATUSES)], 'person' => ['sometimes', 'nullable', 'string', 'max:40']]);
        $page = ExpenseClaim::query()->with('person', 'account', 'costCenter', 'event')
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($data['person'] ?? null, fn ($q, $p) => $q->whereHas('person', fn ($q) => $q->where('public_id', $p)))
            ->orderByDesc('date')->orderByDesc('id')->paginate($this->perPage());

        return response()->json(['data' => $page->getCollection()->map(fn (ExpenseClaim $c) => self::claim($c))->values(), 'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    /**
     * Enters a claim for a person, as the treasurer does in the admin interface: amount and purpose. Without a receipt
     * file. An IBAN given is stored for the refunds of the person. Flat rates are assigned at the event instead
     * (POST /flat-rates/{rate}/assign, R39).
     */
    public function store(Request $request): JsonResponse
    {
        $this->scope('finance:write');
        $data = $request->validate([
            'person' => ['required', 'string', 'max:40'], 'date' => ['required', 'date', 'before_or_equal:'.LocalTime::today()->toDateString()],
            'amount' => ['required', 'numeric', Amount::rule(), 'min:0.01', 'max:100000'], 'purpose' => ['required', 'string', 'max:250'],
            'flat_rate' => ['prohibited'], 'quantity' => ['prohibited'],
            'account' => ['nullable', 'integer'], 'cost_center' => ['nullable', 'integer'], 'event' => ['nullable', 'string', 'max:40'], 'advance' => ['nullable', 'integer'],
            'waived' => ['sometimes', 'boolean'], 'iban' => ['nullable', 'string', 'max:42'],
        ], ['flat_rate.prohibited' => 'Flat rates belong to the event: assign them with POST /flat-rates/{rate}/assign (see GET /events/{event}/flat-rates).',
            'quantity.prohibited' => 'Flat rates belong to the event: assign them with POST /flat-rates/{rate}/assign.']);
        $person = $this->person((string) $data['person']);
        $event = isset($data['event']) ? $this->event((string) $data['event']) : null;
        $claims = app(ExpenseClaims::class);
        // A token for AI assistants without approvals:decide gives a person no IBAN and no other one, on REST as on MCP: a
        // prompt injection must not send the next payout elsewhere (as for suppliers); the same IBAN again is fine.
        if (filled($data['iban'] ?? null) && Iban::normalise((string) $data['iban']) !== Iban::normalise((string) $person->payout_iban)) {
            ApiContext::requireApprovalRightForAi('give a person an IBAN for refunds or another one');
        }
        try {
            if (filled($data['iban'] ?? null)) {
                $claims->setIban($person, (string) $data['iban']);
            }
            $claim = $claims->submit($person, [
                'date' => (string) $data['date'], 'amount_cents' => Amount::cents($data['amount']), 'purpose' => (string) $data['purpose'],
                'account_id' => $data['account'] ?? null, 'cost_center_id' => $data['cost_center'] ?? null, 'event_id' => $event?->id,
                'advance_id' => $data['advance'] ?? null, 'waived' => (bool) ($data['waived'] ?? false),
            ], $this->user());
        } catch (AccountingException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => self::claim($claim->refresh())], 201);
    }

    /**
     * Approves a submitted claim; account and cost centre (ids) can be corrected. Without cost_center the claim of an event
     * books on the cost centre of its series as it is at the moment of the booking (read under a lock of the series, 95A), a
     * flat rate with its own cost centre on that one, else on the one it was entered on. With the four-eyes setting not by the one
     * who entered it. date: the day of the booking, by default the date of the receipt (today when its period is closed);
     * it must lie in an open period (else 422 with the period and its dates). Releases money: also needs approvals:decide (Q43).
     */
    public function approve(Request $request, int $claim): JsonResponse
    {
        $this->scope('finance:write');
        ApiContext::requireMoneyRelease('approving an expense claim');
        $model = ExpenseClaim::query()->findOrFail($claim);
        $data = $request->validate(['account' => ['nullable', 'integer'], 'cost_center' => ['nullable', 'integer'], 'date' => ['sometimes', 'nullable', 'date']]);

        return $this->attempt(fn () => app(ExpenseClaims::class)->approve($model, $this->user(), $data['account'] ?? null, $data['cost_center'] ?? null, $data['date'] ?? null));
    }

    /**
     * Takes back the approval of a claim that is not paid out yet (BH4): the expense is booked the other way round today
     * (in an open period, else 422) and the claim is submitted again. With the four-eyes principle on, not by the one who
     * entered it or whose it is (422), as for approving. reason (optional) goes into the audit log. Not for the rest of an
     * advance (422). As approving, it needs approvals:decide in addition to finance:write.
     */
    public function cancelApproval(Request $request, int $claim): JsonResponse
    {
        $this->scope('finance:write');
        ApiContext::requireMoneyRelease('cancelling the approval of an expense claim');
        $model = ExpenseClaim::query()->findOrFail($claim);
        $request->validate(['reason' => ['sometimes', 'nullable', 'string', 'max:250']]);

        return $this->attempt(fn () => app(ExpenseClaims::class)->cancelApproval($model, $this->user(), $request->string('reason')->toString()));
    }

    /** Rejects a submitted claim; the reason is mailed to the person. */
    public function reject(Request $request, int $claim): JsonResponse
    {
        $this->scope('finance:write');
        $model = ExpenseClaim::query()->findOrFail($claim);
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'max:1000']])['reason'];

        return $this->attempt(fn () => app(ExpenseClaims::class)->reject($model, $this->user(), $reason));
    }

    /** The person waives the refund of an approved claim: booked as a donation. */
    public function donate(int $claim): JsonResponse
    {
        $this->scope('finance:write');
        $model = ExpenseClaim::query()->findOrFail($claim);

        return $this->attempt(fn () => app(ExpenseClaims::class)->donate($model, $this->user()));
    }

    /**
     * Pays approved claims out of a bank or cash account (id, or "bank"/"cash" for the standard ones) on a day. way (Q34):
     * sepa (from a bank account; the answer has the SEPA file, pain.001, as text in sepa_xml), transferred (from a bank
     * account, already transferred in online banking: no file, a day up to today) or cash (from a cash account, a day up
     * to today); without it, it follows from the account. No money is moved here; the file is uploaded in online banking
     * by a human. The SEPA file needs the scope finance:sepa (Q41): way sepa without it is refused (403); without a way, a
     * payout from a bank account is then only recorded as already transferred (a day up to today) – on REST as on MCP.
     * Releases money: also needs approvals:decide (Q43).
     */
    public function pay(Request $request): JsonResponse
    {
        $this->scope('finance:write');
        ApiContext::requireMoneyRelease('paying out expense claims');
        $data = $request->validate([
            'claims' => ['required', 'array', 'min:1', 'max:500'], 'claims.*' => ['integer'], 'account' => ['required'],
            'date' => ['required', 'date'], 'per_person' => ['sometimes', 'boolean'], 'way' => ['sometimes', 'nullable', Rule::in(ExpenseClaims::WAYS)],
        ]);
        $account = $this->moneyAccount($data['account']);
        $claims = ExpenseClaim::query()->whereIn('id', $data['claims'])->get();
        abort_unless($claims->count() === count(array_unique($data['claims'])), 404, 'Unknown expense claim.');
        $way = $data['way'] ?? null;
        if ($way === 'sepa') {
            ApiContext::require('finance:sepa'); // the SEPA file only for a token a human gave finance:sepa (Q41)
        } elseif ($way === null && $account->money !== 'cash' && ! ApiContext::allows('finance:sepa')) {
            $way = 'transferred'; // no file without finance:sepa: only recorded, with the rules of "already transferred" (Q34)
        }
        try {
            $result = app(ExpenseClaims::class)->payOut($claims, $account, (string) $data['date'], $way, (bool) ($data['per_person'] ?? false), $this->user());
        } catch (AccountingException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $answer = ['data' => array_map(self::claim(...), $result['claims'])];
        if ($result['sepa'] !== null) {
            $answer['sepa_xml'] = $result['sepa'];
        }

        return response()->json($answer);
    }

    /**
     * A payout that came back (Q33): the bank did not carry it out or sent the money back. reason (required); payment: the
     * id of the incoming payment with which the money came back (not assigned yet, the same amount, on the bank account
     * of the payout) – needed when the statement shows the payout, it is then taken off Unclear payments. The payout is
     * booked back, the claim is approved again and can be paid out anew (also to a corrected IBAN). 422 otherwise (with claims,
     * the ids of the claims of the transfer). Logged. One transfer for several claims (BK6): all claims of the line come back
     * together, payment is their sum; the answer lists them in returned.
     */
    public function returnPayout(Request $request, int $claim): JsonResponse
    {
        $this->scope('finance:write');
        $model = ExpenseClaim::query()->findOrFail($claim);
        $data = $request->validate(['reason' => ['required', 'string', 'max:250'], 'payment' => ['sometimes', 'nullable', 'integer']]);
        $claims = app(ExpenseClaims::class);
        $transfer = array_map(fn (ExpenseClaim $c) => $c->id, $claims->transfer($model));
        try {
            $claims->returnPayout($model, (string) $data['reason'], $this->user(), isset($data['payment']) ? (int) $data['payment'] : null);
        } catch (AccountingException $e) {
            return response()->json(['message' => $e->getMessage(), 'claims' => $transfer], 422);
        }

        // BK6: the claims of the same transfer came back with it.
        return response()->json(['data' => self::claim($model->refresh()), 'returned' => ExpenseClaim::query()->whereKey($transfer)->orderBy('id')->get()->map(fn (ExpenseClaim $c) => self::claim($c))->values()]);
    }

    /**
     * A payout in cash recorded by mistake (BK8): booked the other way round today, the claim is approved again (open). Only
     * for a payout from a cash account (one from a bank account: POST /expense-claims/{id}/return). With the four-eyes
     * principle on, not by the person the claim is for or who recorded the payout (422). reason (optional) goes into the audit
     * log. As paying out, it needs approvals:decide in addition to finance:write.
     */
    public function cancelCashPayout(Request $request, int $claim): JsonResponse
    {
        $this->scope('finance:write');
        ApiContext::requireMoneyRelease('cancelling a cash payout of an expense claim');
        $model = ExpenseClaim::query()->findOrFail($claim);
        $request->validate(['reason' => ['sometimes', 'nullable', 'string', 'max:250']]);

        return $this->attempt(fn () => app(ExpenseClaims::class)->cancelCashPayout($model, $this->user(), $request->string('reason')->toString()));
    }

    /** Advances, newest first; settled true/false and person. In pages. */
    public function advances(Request $request): JsonResponse
    {
        $this->scope('finance:read');
        $data = $request->validate(['settled' => ['sometimes', 'boolean'], 'person' => ['sometimes', 'nullable', 'string', 'max:40']]);
        $page = Advance::query()->with('person', 'account')
            ->when(array_key_exists('settled', $data), fn ($q) => $data['settled'] ? $q->whereNotNull('settled_on') : $q->whereNull('settled_on'))
            ->when($data['person'] ?? null, fn ($q, $p) => $q->whereHas('person', fn ($q) => $q->where('public_id', $p)))
            ->latest('paid_on')->orderByDesc('id')->paginate($this->perPage());

        return response()->json(['data' => $page->getCollection()->map(fn (Advance $a) => self::advance($a))->values(), 'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    /** Hands out an advance from a bank or cash account (booked at once). Money leaves: also needs approvals:decide (PA2). */
    public function storeAdvance(Request $request): JsonResponse
    {
        $this->scope('finance:write');
        ApiContext::requireMoneyRelease('handing out an advance');
        $data = $request->validate([
            'person' => ['required', 'string', 'max:40'], 'amount' => ['required', 'numeric', Amount::rule(), 'min:0.01', 'max:100000'], 'account' => ['required'],
            'date' => ['required', 'date'], 'purpose' => ['nullable', 'string', 'max:250'],
        ]);
        $person = $this->person((string) $data['person']);
        $account = $this->moneyAccount($data['account']);
        try {
            $advance = app(Advances::class)->handOut($person, Amount::cents($data['amount']), $account, (string) $data['date'], $data['purpose'] ?? null, $this->user());
        } catch (AccountingException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => self::advance($advance)], 201);
    }

    /**
     * The person gives back a part of what is still open (or all of it), into a bank or cash account; the advance stays
     * open with the rest until it is settled (R37). Several returns are possible, never more than is open. reference
     * (optional, e.g. the number of the cash receipt) is unique per advance: sent again, the return is booked once.
     */
    public function giveBack(Request $request, int $advance): JsonResponse
    {
        $this->scope('finance:write');
        $model = Advance::query()->findOrFail($advance);
        $data = $request->validate(['amount' => ['required', 'numeric', Amount::rule(), 'min:0.01', 'max:100000'], 'account' => ['required'], 'date' => ['required', 'date'],
            'reference' => ['nullable', 'string', 'max:80']]);
        $into = $this->moneyAccount($data['account']);
        try {
            app(Advances::class)->giveBack($model, Amount::cents($data['amount']), $into, (string) $data['date'], $this->user(), $data['reference'] ?? null);
        } catch (AccountingException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => self::advance($model->refresh())], 201);
    }

    /**
     * Settles an advance once its receipts are decided (R37): returned is what comes back now (0 if nothing), account where
     * it goes. A rest after that is written off as an expense: write_off_reason (needed then), write_off_account (id or
     * exact name of an expense account; default other expenses) and write_off_cost_center (id or exact name; default the
     * cost centre of the receipts). Receipts above the advance become an approved expense claim. Writing off decides about
     * money (PA2): with write_off_reason it also needs approvals:decide.
     */
    public function settleAdvance(Request $request, int $advance): JsonResponse
    {
        $this->scope('finance:write');
        $model = Advance::query()->findOrFail($advance);
        $data = $request->validate([
            'returned' => ['required', 'numeric', Amount::rule(), 'min:0', 'max:100000'], 'account' => ['nullable'], 'date' => ['required', 'date'],
            'write_off_reason' => ['nullable', 'string', 'max:1000'], 'write_off_account' => ['nullable'], 'write_off_cost_center' => ['nullable'],
        ]);
        if ($request->filled('write_off_reason')) {
            ApiContext::requireMoneyRelease('writing off the rest of an advance');
        }
        $into = isset($data['account']) ? $this->moneyAccount($data['account']) : null;
        $writeOff = filled($data['write_off_reason'] ?? null) ? ['reason' => (string) $data['write_off_reason'],
            'account_id' => $this->expenseAccountRef($data['write_off_account'] ?? null, 'write_off_account'),
            'cost_center_id' => $this->costCenterRef($data['write_off_cost_center'] ?? null, 'write_off_cost_center')] : null;
        try {
            app(Advances::class)->settle($model, Amount::cents($data['returned']), $into, (string) $data['date'], $this->user(), $writeOff);
        } catch (AccountingException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => self::advance($model->refresh())]);
    }

    /**
     * Cancels a return of an advance that was recorded by mistake (Q15): entry is the id of the booking in returns. Kasmin
     * books it the other way round today (in an open period, else 422); the advance is open again by the amount – a settled
     * one is open again. Logged. The answer is the advance. With the four-eyes principle on, not by the person who has the
     * advance or who recorded the return (422). While the person has an open rest claim of the advance, only with confirm
     * true (otherwise 422 with the amount).
     */
    public function cancelAdvanceReturn(Request $request, int $advance, int $entry): JsonResponse
    {
        $this->scope('finance:write');
        $model = Advance::query()->findOrFail($advance);
        $data = $request->validate(['confirm' => ['sometimes', 'boolean']]);
        try {
            app(Advances::class)->cancelReturn($model, $entry, $this->user(), (bool) ($data['confirm'] ?? false));
        } catch (AccountingException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => self::advance($model->refresh())]);
    }

    /**
     * Cancels the write-off of a settled advance (Q15): booked the other way round today, the advance open again by the
     * amount. With the four-eyes principle on, not by the person who has the advance or who handed it out (422).
     */
    public function cancelAdvanceWriteOff(int $advance): JsonResponse
    {
        $this->scope('finance:write');
        $model = Advance::query()->findOrFail($advance);
        try {
            app(Advances::class)->cancelWriteOff($model, $this->user());
        } catch (AccountingException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => self::advance($model->refresh())]);
    }

    /**
     * Cancels an advance handed out by mistake (e.g. "paid too much" for the wrong person) while it has no receipts,
     * returns or write-off: booked the other way round today, a line of the bank statement it confirmed is open again, the
     * advance is closed (cancelled_on). 422 otherwise. Logged.
     */
    public function cancelAdvance(int $advance): JsonResponse
    {
        $this->scope('finance:write');
        $model = Advance::query()->findOrFail($advance);
        try {
            app(Advances::class)->cancel($model, $this->user());
        } catch (AccountingException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => self::advance($model->refresh())]);
    }

    private function attempt(callable $change): JsonResponse
    {
        try {
            $claim = $change();
        } catch (AccountingException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => self::claim($claim->refresh())]);
    }

    private function moneyAccount(mixed $value): Account
    {
        $account = is_numeric($value) ? Account::query()->find((int) $value) : Account::query()->where('system_key', (string) $value)->first();
        abort_if($account === null || $account->money === null, 422, 'Choose a bank or cash account (id, or "bank" or "cash").');

        return $account;
    }

    private function user(): Person
    {
        $user = auth()->user();

        return $user instanceof Person ? $user : abort(401);
    }

    /** @return array<string, mixed> */
    public static function claim(ExpenseClaim $c): array
    {
        return [
            'id' => $c->id, 'person' => $c->person->public_id, 'name' => $c->person->fullName(), 'date' => $c->date->toDateString(), 'amount' => $c->amount_cents / 100,
            'purpose' => $c->purpose, 'status' => $c->status, 'flat_rate' => $c->flat_rate, 'flat_rate_id' => $c->event_flat_rate_id,
            'quantity' => $c->quantity !== null ? (float) $c->quantity : null, 'account' => $c->account_id, 'account_name' => $c->account?->name,
            'cost_center' => $c->cost_center_id, 'cost_center_name' => $c->costCenter?->name, 'event' => $c->event?->public_id, 'advance' => $c->advance_id,
            'waived' => $c->waived, 'receipt' => $c->receipt_path !== null, 'receipt_deleted_at' => $c->receipt_deleted_at?->toIso8601String(),
            'entered_centrally' => $c->enteredCentrally(), 'reason' => $c->reason,
            'decided_at' => $c->decided_at?->toIso8601String(), 'paid_on' => $c->paid_on?->toDateString(), 'paid_from' => $c->paid_from_account_id,
            // A paid claim shows the IBAN it was paid to (none in cash, none once the copy is deleted after the retention period).
            'iban' => Iban::mask($c->status === 'paid' ? $c->iban : $c->person->payout_iban),
        ];
    }

    /** @return array<string, mixed> */
    public static function advance(Advance $a): array
    {
        return [
            'id' => $a->id, 'person' => $a->person->public_id, 'name' => $a->person->fullName(), 'amount' => $a->amount_cents / 100, 'paid_on' => $a->paid_on->toDateString(),
            'account' => $a->account_id, 'kind' => $a->account?->money, 'purpose' => $a->purpose, 'receipts' => $a->receiptsCents() / 100,
            'returned' => $a->returned_cents / 100, 'returns' => $a->returns()->map(fn (JournalEntry $e) => ['id' => $e->id, 'date' => $e->date->toDateString(), 'amount' => $e->totalCents() / 100,
                'account' => $e->lines->firstWhere('debit_cents', '>', 0)?->account_id, 'reference' => $e->receipt])->values()->all(),
            'written_off' => $a->written_off_cents / 100, 'write_off_reason' => $a->write_off_reason, 'open' => $a->openCents() / 100,
            'settled_on' => $a->settled_on?->toDateString(), 'cancelled_on' => $a->cancelled_on?->toDateString(),
        ];
    }
}

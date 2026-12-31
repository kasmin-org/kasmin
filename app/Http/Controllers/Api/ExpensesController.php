<?php

namespace App\Http\Controllers\Api;

use App\Models\Account;
use App\Models\ExpenseClaim;
use App\Models\Person;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\RowChanges;
use App\Support\Api\Amount;
use App\Support\Api\ApiContext;
use App\Support\Finance\Iban;
use App\Support\LocalTime;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Expense claims. Scopes: finance:read, finance:write. IBANs are shown masked; the SEPA file of a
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
     * file. An IBAN given is stored for the refunds of the person.
     */
    #[BodyParameter('iban', 'IBAN for the refunds of the person; stored for the person when it differs from the one saved.', type: 'string')]
    public function store(Request $request): JsonResponse
    {
        $this->scope('finance:write');
        $data = $request->validate([
            'person' => ['required', 'string', 'max:40'], 'date' => ['required', 'date', 'before_or_equal:'.LocalTime::today()->toDateString()],
            'amount' => ['required', 'numeric', Amount::rule(), 'min:0.01', 'max:100000'], 'purpose' => ['required', 'string', 'max:250'],
            'account' => ['nullable', 'integer'], 'cost_center' => ['nullable', 'integer'], 'event' => ['nullable', 'string', 'max:40'],
            'waived' => ['sometimes', 'boolean'], 'iban' => ['nullable', 'string', 'max:'.Iban::LONGEST_TEXT],
        ]);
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
                'waived' => (bool) ($data['waived'] ?? false),
            ], $this->user());
        } catch (AccountingException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => self::claim($claim->refresh())], 201);
    }

    /**
     * Approves a submitted claim; account and cost centre (ids) can be corrected. Without cost_center the claim of an event
     * books on the cost centre of its series as it is at the moment of the booking (read under a lock of the series), else
     * on the one it was entered on. With the four-eyes setting not by the one who entered it. date: the day of the booking, by default the date of the receipt (today when its period is closed);
     * it must lie in an open period (else 422 with the period and its dates). Releases money: also needs approvals:decide.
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
     * entered it or whose it is (422), as for approving. reason (optional) goes into the audit log. As approving, it needs
     * approvals:decide in addition to finance:write.
     */
    public function cancelApproval(Request $request, int $claim): JsonResponse
    {
        $this->scope('finance:write');
        ApiContext::requireMoneyRelease('cancelling the approval of an expense claim');
        $model = ExpenseClaim::query()->findOrFail($claim);
        $request->validate(['reason' => ['sometimes', 'nullable', 'string', 'max:250']]);

        return $this->attempt(fn () => app(ExpenseClaims::class)->cancelApproval($model, $this->user(), $request->string('reason')->toString()));
    }

    /**
     * Changes account, cost centre or event of a claim that is submitted and not decided yet (422 else), as Change several in the
     * admin interface: account (id of an expense account), cost_center (id; only while cost centres are used, 409 else), event
     * (public id; null: no event). Only what is given changes. The cost centre of an event is the one of its series. Nothing is
     * booked yet: the approval reads the values.
     */
    public function update(Request $request, int $claim): JsonResponse
    {
        $this->scope('finance:write');
        $model = ExpenseClaim::query()->findOrFail($claim);

        return $this->attempt(fn () => app(ExpenseClaims::class)->change($model, $this->changes($request), $this->user()));
    }

    /**
     * Account, cost centre or event of many claims at once, as Change several in the admin interface (at most 500): claims
     * (ids), account, cost_center, event as in PATCH /expense-claims/{id} (only what is given changes), dry_run (true: only
     * what would happen). A claim that is decided already stays as it is. The answer: changed (with dry_run what would
     * change), refused (per reason the ids of the claims left as they are), dry_run.
     */
    public function change(Request $request): JsonResponse
    {
        $this->scope('finance:write');
        $data = $request->validate([
            'claims' => ['required', 'array', 'min:1', 'max:'.RowChanges::MAX], 'claims.*' => ['integer'], 'dry_run' => ['sometimes', 'boolean'],
        ]);
        $ids = $this->uniqueIds($data['claims']);
        abort_unless(ExpenseClaim::query()->whereKey($ids)->count() === count($ids), 404, 'Unknown expense claim.');
        $dryRun = $request->boolean('dry_run');
        try {
            $result = app(ExpenseClaims::class)->changeMany($ids, $this->changes($request), $this->user(), $dryRun);
        } catch (AccountingException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['changed' => $result['changed'], 'refused' => (object) $result['refused'], 'dry_run' => $dryRun]);
    }

    /**
     * What a change of claims sets: only the fields given, as ids.
     *
     * @return array<string, int|null>
     */
    private function changes(Request $request): array
    {
        $data = $request->validate([
            'account' => ['sometimes', 'integer'], 'cost_center' => ['sometimes', 'integer'], 'event' => ['sometimes', 'nullable', 'string', 'max:40'],
        ]);
        if ($data === []) {
            throw ValidationException::withMessages(['account' => ['Give what changes: account, cost_center or event.']]);
        }
        if (array_key_exists('cost_center', $data)) {
            $this->requireSwitch('cost_centers');
        }
        $changes = [];
        if (array_key_exists('account', $data)) {
            $changes['account_id'] = $request->integer('account');
        }
        if (array_key_exists('cost_center', $data)) {
            $changes['cost_center_id'] = $request->integer('cost_center');
        }
        if (array_key_exists('event', $data)) {
            $changes['event_id'] = filled($data['event']) ? $this->event($request->string('event')->toString())->id : null;
        }

        return $changes;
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
     * Pays approved claims out of a bank or cash account (id, or "bank"/"cash" for the standard ones) on a day. way:
     * sepa (from a bank account; the answer has the SEPA file, pain.001, as text in sepa_xml), transferred (from a bank
     * account, already transferred in online banking: no file, a day up to today) or cash (from a cash account, a day up
     * to today); without it, it follows from the account. No money is moved here; the file is uploaded in online banking
     * by a human. The SEPA file needs the scope finance:sepa: way sepa without it is refused (403); without a way, a
     * payout from a bank account is then only recorded as already transferred (a day up to today) – on REST as on MCP.
     * Releases money: also needs approvals:decide.
     */
    public function pay(Request $request): JsonResponse
    {
        $this->scope('finance:write');
        ApiContext::requireMoneyRelease('paying out expense claims');
        $data = $request->validate([
            'claims' => ['required', 'array', 'min:1', 'max:500'], 'claims.*' => ['integer'], 'account' => ['required'],
            'date' => ['required', 'date'], 'way' => ['sometimes', 'nullable', Rule::in(ExpenseClaims::WAYS)],
        ]);
        $account = $this->moneyAccount($data['account']);
        $claims = ExpenseClaim::query()->whereIn('id', $data['claims'])->get();
        abort_unless($claims->count() === count(array_unique($data['claims'])), 404, 'Unknown expense claim.');
        $way = $data['way'] ?? null;
        if ($way === 'sepa') {
            ApiContext::require('finance:sepa'); // the SEPA file only for a token a human gave finance:sepa
        } elseif ($way === null && $account->money !== 'cash' && ! ApiContext::allows('finance:sepa')) {
            $way = 'transferred'; // no file without finance:sepa: only recorded, with the rules of "already transferred"
        }
        try {
            $result = app(ExpenseClaims::class)->payOut($claims, $account, (string) $data['date'], $way, $this->user());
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
     * A payout that came back: the bank did not carry it out or sent the money back. reason (required); payment: the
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
            'purpose' => $c->purpose, 'status' => $c->status, 'account' => $c->account_id, 'account_name' => $c->account?->name,
            'cost_center' => $c->cost_center_id, 'cost_center_name' => $c->costCenter?->name, 'event' => $c->event?->public_id,
            'waived' => $c->waived, 'receipt' => $c->receipt_path !== null, 'receipt_deleted_at' => $c->receipt_deleted_at?->toIso8601String(),
            'entered_centrally' => $c->enteredCentrally(), 'reason' => $c->reason,
            'decided_at' => $c->decided_at?->toIso8601String(), 'paid_on' => $c->paid_on?->toDateString(), 'paid_from' => $c->paid_from_account_id,
            // A paid claim shows the IBAN it was paid to (none in cash, none once the copy is deleted after the retention period).
            'iban' => Iban::mask($c->status === 'paid' ? $c->iban : $c->person->payout_iban),
        ];
    }
}

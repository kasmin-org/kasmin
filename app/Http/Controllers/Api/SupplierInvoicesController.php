<?php

namespace App\Http\Controllers\Api;

use App\Models\Account;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\Organisation;
use App\Models\Person;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Support\Accounting\RowChanges;
use App\Support\Accounting\SupplierInvoices;
use App\Support\Api\AccountingPresenter;
use App\Support\Api\Amount;
use App\Support\Api\ApiContext;
use App\Support\Finance\Iban;
use App\Support\LocalTime;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Supplier invoices (0.33): entered and booked on the invoice date, paid in parts or several at once with a SEPA file,
 * a payment that did not happen reversed, the rest cancelled. Amounts as decimals. The SEPA file comes back via REST
 * only, never to an AI assistant; IBANs are only shown masked. Scopes: finance:read, finance:write.
 */
class SupplierInvoicesController extends AccountingController
{
    /** Supplier invoices, the earliest due first; filter status, supplier (id or name), overdue. In pages, with the payments. */
    public function index(Request $request): JsonResponse
    {
        $this->scope('finance:read');
        $data = $request->validate([
            'status' => ['sometimes', 'nullable', Rule::in(SupplierInvoice::STATUSES)], 'supplier' => ['sometimes', 'nullable'], 'overdue' => ['sometimes', 'boolean'],
        ]);
        $supplier = $this->findOptional(Organisation::class, $data['supplier'] ?? null, 'supplier');
        $page = SupplierInvoice::query()->with('supplier', 'account', 'costCenter', 'payments.account')
            ->when($data['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($supplier, fn ($q, Organisation $s) => $q->where('supplier_id', $s->id))
            ->when((bool) ($data['overdue'] ?? false), fn ($q) => $q->whereIn('status', SupplierInvoice::OPEN)->whereDate('due_on', '<', LocalTime::today()->toDateString()))
            ->oldest('due_on')->orderBy('id')->paginate($this->perPage());

        return response()->json(['data' => $page->getCollection()->map(fn (SupplierInvoice $i) => self::invoice($i))->values(), 'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    /**
     * Enters an invoice of a supplier, as the admin interface does, without the file: supplier, number (of the supplier),
     * issued_on, due_on (empty: at once), amount, account (an expense account, default other expenses – or an asset
     * account: then asset with useful_life_years, name and depreciation_account registers the fixed asset it buys),
     * cost_center, event (the public id of the event it is for: its lines name it, the expense books on the cost centre
     * of the event and is deferred when the event lies in a later period), text. Booked at once on the invoice date (an
     * invoice dated before the first period is not booked).
     */
    public function store(Request $request): JsonResponse
    {
        $this->scope('finance:write');
        $data = $request->validate([
            'supplier' => ['required'], 'number' => ['required', 'string', 'max:60'], 'issued_on' => ['required', 'date'], 'due_on' => ['sometimes', 'nullable', 'date'],
            'amount' => ['required', 'numeric', Amount::rule(), 'min:0.01', 'max:100000000'], 'account' => ['sometimes', 'nullable'], 'cost_center' => ['sometimes', 'nullable'],
            'event' => ['sometimes', 'nullable', 'string', 'max:40'], 'text' => ['required', 'string', 'max:250'], 'asset' => ['sometimes', 'nullable', 'array'], 'asset.name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'asset.useful_life_years' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100'], 'asset.depreciation_account' => ['sometimes', 'nullable'],
        ]);
        $supplier = $this->find(Organisation::class, $data['supplier'], 'supplier');
        $asset = (array) ($data['asset'] ?? []);
        $event = filled($data['event'] ?? null) ? Event::query()->where('public_id', (string) $data['event'])->first() : null;
        if (filled($data['event'] ?? null) && $event === null) {
            throw ValidationException::withMessages(['event' => ['No event with this id.']]);
        }
        $invoice = app(SupplierInvoices::class)->enter($supplier, [
            'number' => (string) $data['number'], 'issued_on' => (string) $data['issued_on'], 'due_on' => $data['due_on'] ?? null, 'amount_cents' => $this->cents($data['amount']),
            'account_id' => $this->findOptional(Account::class, $data['account'] ?? null, 'account')?->id,
            'cost_center_id' => $this->findOptional(CostCenter::class, $data['cost_center'] ?? null, 'cost_center')?->id, 'event_id' => $event?->id, 'text' => (string) $data['text'],
            'asset' => ['name' => isset($asset['name']) ? (string) $asset['name'] : null, 'useful_life_years' => $asset['useful_life_years'] ?? null,
                'depreciation_account_id' => $this->findOptional(Account::class, $asset['depreciation_account'] ?? null, 'asset.depreciation_account')?->id],
        ], $this->user());

        return response()->json(['data' => self::invoice($invoice->refresh())], 201);
    }

    /**
     * Changes what books nothing, as Edit in the admin interface: due_on (not before the invoice date). The receipt file is
     * given in the admin interface only.
     */
    public function update(Request $request, int $invoice): JsonResponse
    {
        $this->scope('finance:write');
        $model = SupplierInvoice::query()->findOrFail($invoice);
        $request->validate(['due_on' => ['required', 'date']]);
        app(SupplierInvoices::class)->update($model, ['due_on' => $request->string('due_on')->toString()]);

        return response()->json(['data' => self::invoice($model->refresh())]);
    }

    /**
     * The due date of many open invoices at once, as Change several in the admin interface (at most 500): invoices (ids),
     * due_on, dry_run (true: only what would happen). An invoice that is paid or cancelled, or whose invoice date is after
     * due_on, stays as it is. The answer: changed (with dry_run what would change), refused (per reason the ids of the
     * invoices left as they are), dry_run.
     */
    public function change(Request $request): JsonResponse
    {
        $this->scope('finance:write');
        $data = $request->validate([
            'invoices' => ['required', 'array', 'min:1', 'max:'.RowChanges::MAX], 'invoices.*' => ['integer'], 'due_on' => ['required', 'date'], 'dry_run' => ['sometimes', 'boolean'],
        ]);
        $ids = $this->uniqueIds($data['invoices']);
        abort_unless(SupplierInvoice::query()->whereKey($ids)->count() === count($ids), 404, 'Unknown supplier invoice.');
        $dryRun = $request->boolean('dry_run');
        $result = app(SupplierInvoices::class)->changeDueDates($ids, $request->string('due_on')->toString(), $dryRun);

        return response()->json(['changed' => $result['changed'], 'refused' => (object) $result['refused'], 'dry_run' => $dryRun]);
    }

    /**
     * Pays one invoice: amount (default what is open; a part is possible), account (a bank or cash account: id, name, or
     * "bank" / "cash"), date, sepa (from a bank account: answer with the SEPA file in sepa_xml; false: the money was
     * transferred elsewhere, e.g. by direct debit). No money is moved here. sepa needs the scope finance:sepa (403 without it,
     * on REST as on MCP): only a token a human gave this scope gets a SEPA file. Releases money: also needs approvals:decide.
     */
    public function pay(Request $request, int $invoice): JsonResponse
    {
        $this->scope('finance:write');
        $model = SupplierInvoice::query()->findOrFail($invoice);
        $data = $request->validate([
            'amount' => ['sometimes', 'nullable', 'numeric', Amount::rule(), 'min:0.01', 'max:100000000'], 'account' => ['required'], 'date' => ['required', 'date'], 'sepa' => ['sometimes', 'boolean'],
        ]);
        ApiContext::requireMoneyRelease('paying supplier invoices');
        self::sepaNeedsScope($data);

        return $this->answer(app(SupplierInvoices::class)->pay([$model], $this->moneyAccount($data['account']), (string) $data['date'], (bool) ($data['sepa'] ?? false),
            $this->user(), isset($data['amount']) ? $this->cents($data['amount']) : null));
    }

    /** Pays several invoices with what is open of each: invoices (ids), account, date, sepa (needs finance:sepa; one transfer per invoice). */
    public function payMany(Request $request): JsonResponse
    {
        $this->scope('finance:write');
        $data = $request->validate([
            'invoices' => ['required', 'array', 'min:1', 'max:500'], 'invoices.*' => ['integer'], 'account' => ['required'], 'date' => ['required', 'date'],
            'sepa' => ['sometimes', 'boolean'],
        ]);
        ApiContext::requireMoneyRelease('paying supplier invoices');
        self::sepaNeedsScope($data);
        $invoices = SupplierInvoice::query()->whereIn('id', $data['invoices'])->get();
        abort_unless($invoices->count() === count(array_unique($data['invoices'])), 404, 'Unknown supplier invoice.');

        return $this->answer(app(SupplierInvoices::class)->pay($invoices, $this->moneyAccount($data['account']), (string) $data['date'], (bool) ($data['sepa'] ?? false), $this->user()));
    }

    /** Cancels what is still open (credit note, cash discount): date (default today), reason. Final. */
    public function cancel(Request $request, int $invoice): JsonResponse
    {
        $this->scope('finance:write');
        $model = SupplierInvoice::query()->findOrFail($invoice);
        $data = $request->validate(['date' => ['sometimes', 'nullable', 'date'], 'reason' => ['required', 'string', 'max:1000']]);
        app(SupplierInvoices::class)->cancel($model, (string) ($data['date'] ?? LocalTime::today()->toDateString()), (string) $data['reason'], $this->user());

        return response()->json(['data' => self::invoice($model->refresh())]);
    }

    /** Reverses a payment that did not happen (reason); the amount is open again. Not after the rest was cancelled. */
    public function reverse(Request $request, int $payment): JsonResponse
    {
        $this->scope('finance:write');
        $model = SupplierPayment::query()->findOrFail($payment);
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'max:1000']])['reason'];
        app(SupplierInvoices::class)->reversePayment($model, $reason, $this->user());

        return response()->json(['data' => self::invoice($model->invoice()->firstOrFail())]);
    }

    /**
     * A SEPA file only with the scope finance:sepa, which a human gives a token in the admin interface; without it a
     * token only records a payment a human made (sepa false), on REST as on MCP.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     */
    private static function sepaNeedsScope(array $data): void
    {
        if ((bool) ($data['sepa'] ?? false)) {
            ApiContext::require('finance:sepa');
        }
    }

    /** @param  array{payments: list<SupplierPayment>, sepa: string|null}  $result */
    private function answer(array $result): JsonResponse
    {
        $ids = array_values(array_unique(array_map(fn (SupplierPayment $p) => $p->supplier_invoice_id, $result['payments'])));
        $answer = ['data' => SupplierInvoice::query()->whereIn('id', $ids)->orderBy('id')->get()->map(fn (SupplierInvoice $i) => self::invoice($i))->values()];
        if ($result['sepa'] !== null) {
            $answer['sepa_xml'] = $result['sepa'];
        }

        return response()->json($answer);
    }

    private function user(): Person
    {
        $person = auth()->user();

        return $person instanceof Person ? $person : abort(401);
    }

    /** @return array<string, mixed> */
    public static function invoice(SupplierInvoice $i): array
    {
        return [
            'id' => $i->id, 'supplier' => ['id' => $i->supplier->id, 'name' => $i->supplier->name], 'number' => $i->number,
            'issued_on' => $i->issued_on->toDateString(), 'due_on' => $i->due_on?->toDateString(), 'amount' => $i->amount_cents / 100, 'paid' => $i->paid_cents / 100,
            'cancelled' => $i->cancelled_cents / 100, 'open' => $i->openCents() / 100, 'status' => $i->status, 'overdue' => $i->isOverdue(),
            'account' => AccountingPresenter::ref($i->account), 'cost_center' => AccountingPresenter::ref($i->costCenter),
            'event' => $i->event !== null ? ['id' => $i->event->public_id, 'title' => $i->event->title] : null, 'text' => $i->text, 'receipt' => $i->receipt_path !== null,
            'cancelled_on' => $i->cancelled_on?->toDateString(), 'cancel_reason' => $i->cancel_reason,
            'payments' => $i->payments->sortBy('id')->map(fn (SupplierPayment $p) => [
                'id' => $p->id, 'date' => $p->paid_on->toDateString(), 'amount' => $p->amount_cents / 100, 'account' => AccountingPresenter::ref($p->account), 'method' => $p->method,
                'iban' => Iban::mask($p->iban), 'reversed_on' => $p->reversed_on?->toDateString(), 'reversal_reason' => $p->reversal_reason,
            ])->values()->all(),
        ];
    }
}

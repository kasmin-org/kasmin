<?php

namespace App\Http\Controllers\Api;

use App\Models\Account;
use App\Models\ArchivedInvoice;
use App\Models\Invoice;
use App\Models\MembershipType;
use App\Models\Organisation;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Refund;
use App\Support\Api\Amount;
use App\Support\Api\ApiContext;
use App\Support\Api\Presenter;
use App\Support\Audit\Audit;
use App\Support\Finance\Credits;
use App\Support\Finance\InvoicePdf;
use App\Support\Finance\Invoices;
use App\Support\Finance\NoDraft;
use App\Support\Finance\OpeningInvoices;
use App\Support\Finance\Payments;
use App\Support\LocalTime;
use App\Support\Records\Records;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Invoices, payments, refunds and the invoice archive. Scopes: finance:read, finance:write.
 */
class FinanceController extends ApiController
{
    /**
     * Invoices, newest first; filter by status (issued, partially_paid, paid, overdue …), event, organisation (id), payer (public
     * id of the person) and search (in the number and the name of the payer, as the search of the list in the admin interface).
     */
    public function index(Request $request): JsonResponse
    {
        $this->scope('finance:read');
        $data = $request->validate(['payer' => ['sometimes', 'nullable', 'string', 'max:40'], 'search' => ['sometimes', 'nullable', 'string', 'max:100']]);
        $search = is_string($data['search'] ?? null) ? trim($data['search']) : '';
        $page = Invoice::query()->with('event')
            ->when($request->query('status'), fn ($q, $s) => $s === 'overdue'
                ? $q->whereIn('status', ['issued', 'partially_paid'])->whereDate('due_on', '<', LocalTime::today()->toDateString())
                : $q->where('status', $s))
            ->when($request->query('event'), fn ($q, $e) => $q->whereHas('event', fn ($q) => $q->where('public_id', $e)))
            ->when($request->query('organisation'), fn ($q, $o) => $q->where('organisation_id', is_numeric($o) ? (int) $o : 0))
            ->when($data['payer'] ?? null, fn ($q, $p) => $q->whereHas('payer', fn ($q) => $q->where('public_id', $p)))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('number', 'like', '%'.$search.'%')->orWhere('payer_name', 'like', '%'.$search.'%')))
            ->orderByDesc('id')->paginate($this->perPage());

        return response()->json(['data' => $page->getCollection()->map(fn (Invoice $i) => Presenter::invoice($i))->values(), 'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    /** One invoice with its lines, payments and state. */
    public function show(int $invoice): JsonResponse
    {
        $this->scope('finance:read');

        return response()->json(['data' => Presenter::invoice(Invoice::query()->with('event', 'lines', 'payments')->findOrFail($invoice), true)]);
    }

    /**
     * A single invoice, as "Single invoice" in the admin interface: a draft for one person (payer = public
     * id) or for one organisation of the address book (organisation = id or exact name; it becomes a customer),
     * independent of events – exactly one of the two. Every line has a description, an amount and what it is booked on:
     * revenue_account (id or exact name of an income account; default "Other income") and cost_center (id or exact name;
     * default the standard cost centre). Check it, then
     * POST /invoices/{id}/issue.
     */
    public function store(Request $request): JsonResponse
    {
        $this->scope('finance:write');
        $data = $request->validate([
            'payer' => ['required_without:organisation', 'prohibits:organisation', 'nullable', 'string', 'max:40'], 'organisation' => ['required_without:payer', 'nullable'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.description' => ['required', 'string', 'max:250'], 'lines.*.amount' => ['required', 'numeric', Amount::rule(), 'min:0.01', 'max:1000000'],
            'lines.*.revenue_account' => ['sometimes', 'nullable'], 'lines.*.cost_center' => ['sometimes', 'nullable'],
        ]);
        $payer = filled($data['payer'] ?? null) ? $this->person((string) $data['payer']) : $this->organisation($data['organisation'] ?? null);
        $lines = [];
        foreach (array_values($data['lines']) as $i => $line) {
            $account = $this->revenueAccountRef($line['revenue_account'] ?? null, "lines.{$i}.revenue_account");
            if ($account !== null && ! Account::query()->whereKey($account)->value('active')) {
                // As in the form: an account that is switched off is not offered for new documents.
                throw ValidationException::withMessages(["lines.{$i}.revenue_account" => 'This income account is switched off.']);
            }
            $lines[] = [
                'description' => (string) $line['description'], 'amount_cents' => Amount::cents($line['amount']),
                'revenue_account_id' => $account, 'cost_center_id' => $this->costCenterRef($line['cost_center'] ?? null, "lines.{$i}.cost_center"),
            ];
        }
        try {
            $invoice = app(Invoices::class)->single($payer, $lines);
        } catch (QueryException $e) {
            throw $e;
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => Presenter::invoice($invoice->refresh()->load('event', 'lines', 'payments'), true)], 201);
    }

    /**
     * Takes over an open invoice of the system used before (an opening invoice), as "Take over open invoice" in the admin
     * interface: it keeps its old number (refused when an invoice has it; one of the invoice archive is replaced, its PDF kept), its date and due date, is not
     * sent and books no income – its open amount (total minus `paid`, what was paid in the old system) belongs to the
     * receivables of the opening. Afterwards it is like any invoice: open in the list and the portal, matched by the bank import
     * by its number, reminded and dunned by its due date, paid with POST /invoices/{id}/payments. The payer is a person (payer:
     * public id, or source and source_id of the people import) or an organisation of the address book. A line can name the
     * membership fee of a year (membership_type and year): the fee run does not invoice that year again. The PDF of the old
     * invoice can come along as `pdf` (multipart file or base64 in JSON).
     */
    #[BodyParameter('pdf', 'The PDF of the old invoice, optional: a multipart file, or base64 in JSON; at most 20 MB.', type: 'string')]
    public function takeOver(Request $request): JsonResponse
    {
        $this->scope('finance:write');
        $data = $request->validate([
            'payer' => ['nullable', 'string', 'max:40'], 'organisation' => ['nullable'],
            'source' => ['nullable', 'string', 'max:60', 'required_with:source_id'], 'source_id' => ['nullable', 'string', 'max:191', 'required_with:source'],
            'number' => ['required', 'string', 'max:60'], 'issued_on' => ['required', 'date'], 'due_on' => ['nullable', 'date', 'after_or_equal:issued_on'],
            'paid' => ['sometimes', 'nullable', 'numeric', Amount::rule(), 'min:0', 'max:1000000'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.description' => ['required', 'string', 'max:250'], 'lines.*.amount' => ['required', 'numeric', Amount::rule(), 'min:0.01', 'max:1000000'],
            'lines.*.person' => ['sometimes', 'nullable', 'string', 'max:40'], 'lines.*.membership_type' => ['sometimes', 'nullable'],
            'lines.*.year' => ['sometimes', 'nullable', 'integer', 'min:1900', 'max:'.(LocalTime::today()->year + 1)],
            'lines.*.revenue_account' => ['sometimes', 'nullable'], 'lines.*.cost_center' => ['sometimes', 'nullable'],
        ]);
        $text = fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '';
        $given = array_filter([$text($data['payer'] ?? null), $text($data['organisation'] ?? null), $text($data['source_id'] ?? null)], fn (string $v) => $v !== '');
        if (count($given) !== 1) {
            throw ValidationException::withMessages(['payer' => 'Give exactly one of payer, organisation, or source with source_id.']);
        }
        $payer = match (true) {
            $text($data['payer'] ?? null) !== '' => $this->person($text($data['payer'])),
            $text($data['organisation'] ?? null) !== '' => $this->organisation($data['organisation']),
            default => $this->imported($text($data['source'] ?? null), $text($data['source_id'] ?? null)),
        };
        $lines = [];
        foreach (is_array($data['lines']) ? array_values($data['lines']) : [] as $i => $line) {
            $line = is_array($line) ? $line : [];
            $type = filled($line['membership_type'] ?? null) ? Records::require(MembershipType::query(), $line['membership_type'], "lines.{$i}.membership_type")->id : null;
            $lines[] = [
                'description' => $text($line['description'] ?? null), 'amount_cents' => Amount::cents($line['amount'] ?? 0),
                'person_id' => $text($line['person'] ?? null) !== '' ? $this->person($text($line['person']))->id : null,
                'membership_type_id' => $type, 'year' => is_numeric($line['year'] ?? null) ? (int) $line['year'] : null,
                'revenue_account_id' => $this->revenueAccountRef($line['revenue_account'] ?? null, "lines.{$i}.revenue_account"),
                'cost_center_id' => $this->costCenterRef($line['cost_center'] ?? null, "lines.{$i}.cost_center"),
            ];
        }
        $upload = $request->file('pdf');
        $content = $request->input('pdf');
        $pdf = $upload instanceof UploadedFile ? (string) $upload->get() : (is_string($content) && $content !== '' ? base64_decode($content, true) : null);
        if ($pdf === false) {
            throw ValidationException::withMessages(['pdf' => 'A PDF file of at most 20 MB, in JSON as base64.']);
        }
        $due = $text($data['due_on'] ?? null);
        $invoice = app(OpeningInvoices::class)->takeOver($payer, [
            'number' => $text($data['number']), 'issued_on' => $text($data['issued_on']), 'due_on' => $due !== '' ? $due : null,
            'paid_cents' => is_numeric($data['paid'] ?? null) ? Amount::cents($data['paid']) : 0, 'lines' => $lines,
        ], $pdf);

        return response()->json(['data' => Presenter::invoice($invoice->load('event', 'lines', 'payments'), true)], 201);
    }

    /** The person of the people import with this source and source_id; 422 on the field "source_id" when there is none. */
    private function imported(string $source, string $sourceId): Person
    {
        $id = DB::table('external_ids')->where('source', $source)->where('source_id', $sourceId)->where('model_type', (new Person)->getMorphClass())->value('model_id');
        $person = is_numeric($id) ? Person::query()->whereNull('anonymised_at')->find((int) $id) : null;

        return $person ?? throw ValidationException::withMessages(['source_id' => ['No person of the import has this source and source_id.']]);
    }

    /** An organisation of the address book by its id or exact name; 422 on the field "organisation" when there is none. */
    private function organisation(mixed $reference): Organisation
    {
        $text = is_scalar($reference) ? trim((string) $reference) : '';
        $found = $text === '' ? collect() : Organisation::query()->where(fn ($q) => $q->where('name', $text)->when(ctype_digit($text), fn ($q) => $q->orWhere('id', (int) $text)))->limit(2)->get();
        if ($found->count() !== 1) {
            throw ValidationException::withMessages(['organisation' => [$found->isEmpty() ? 'Unknown organisation.' : 'This name is ambiguous: use the id.']]);
        }

        return $found->first();
    }

    /** The invoice as PDF. */
    public function pdf(int $invoice): Response
    {
        $this->scope('finance:read');
        $model = Invoice::query()->findOrFail($invoice);
        $service = app(InvoicePdf::class);
        $pdf = $service->render($model);
        // Every download over REST and MCP is in the audit log – over MCP the file goes to the AI provider.
        Audit::record('invoice.pdf_downloaded', $model, null, ['number' => $model->number, 'channel' => ApiContext::viaMcp() ? 'mcp' : 'api']);

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$service->fileName($model).'"']);
    }

    /**
     * Record a payment; a fully paid invoice sends the payment confirmation – not with quiet true (a payment of the past, e.g. taken
     * over from another system).
     */
    public function pay(Request $request, int $invoice): JsonResponse
    {
        $this->scope('finance:write');
        $model = Invoice::query()->whereIn('status', ['issued', 'partially_paid'])->findOrFail($invoice);
        $data = $request->validate([
            'amount' => ['required', 'numeric', Amount::rule(), 'min:0.01'], 'paid_on' => ['required', 'date'],
            'method' => ['nullable', Rule::in(['bank', 'cash', 'other'])], 'note' => ['nullable', 'string', 'max:250'], 'quiet' => ['sometimes', 'boolean'],
        ]);
        app(Payments::class)->record($model, Amount::cents($data['amount']), Carbon::parse($data['paid_on']), $data['method'] ?? 'bank', $data['note'] ?? null, quiet: $request->boolean('quiet'));

        return response()->json(['data' => Presenter::invoice($model->refresh()->load('event', 'lines', 'payments'), true)], 201);
    }

    /**
     * Issues a draft: it gets its number, reference and due date. As "Issue and send" in the admin interface, the
     * invoice is then sent to the payer by mail; with send false it is only issued. Only drafts can be issued (422).
     */
    public function issue(Request $request, int $invoice): JsonResponse
    {
        $this->scope('finance:write');
        $model = Invoice::query()->findOrFail($invoice);
        $send = (bool) ($request->validate(['send' => ['sometimes', 'boolean']])['send'] ?? true);
        $service = app(Invoices::class);
        try {
            $service->issue($model);
        } catch (NoDraft $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $sent = $send && $service->send($model);

        return response()->json(['data' => Presenter::invoice($model->refresh()->load('event', 'lines', 'payments'), true), 'sent' => $sent]);
    }

    /** Sends an issued invoice (again) to the payer by mail, with the PDF. Not for drafts (422). */
    public function send(int $invoice): JsonResponse
    {
        $this->scope('finance:write');
        $model = Invoice::query()->findOrFail($invoice);
        abort_if($model->status === 'draft', 422, 'A draft cannot be sent. Issue it first.');
        abort_unless(app(Invoices::class)->send($model), 422, 'The invoice has no payer or organisation with an e-mail address.');

        return response()->json(['data' => Presenter::invoice($model->load('event')), 'sent' => true], 202);
    }

    /**
     * Cancels an issued invoice with a credit note; the reason is required and printed on the credit note. Payments
     * of the invoice become a credit of its payer with a refund proposal. The answer is the credit note. An
     * invoice of membership fees can waive the fee with `waive` true – its periods count as paid and are not invoiced again;
     * without it they are owed again and invoiced again. `waive` on another invoice answers 422.
     */
    public function cancel(Request $request, int $invoice): JsonResponse
    {
        $this->scope('finance:write');
        $model = Invoice::query()->findOrFail($invoice);
        $data = $request->validate(['reason' => ['required', 'string', 'max:120'], 'waive' => ['sometimes', 'boolean']]);
        try {
            $credit = app(Invoices::class)->cancel($model, $data['reason'], waive: $request->boolean('waive'));
        } catch (QueryException $e) {
            throw $e; // a failure of the database is not a refusal, and its message is not for the client
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => Presenter::invoice($credit->refresh()->load('event', 'lines', 'payments'), true), 'cancelled' => Presenter::invoice($model->refresh()->load('event'))], 201);
    }

    /**
     * Payments, newest first; filter by match (auto, manual, suggested, unmatched, credit, refunded, other = booked on
     * another account). suggested and unmatched are unclear payments: booked on "Unclear payments" until they are assigned.
     * In pages.
     */
    public function payments(Request $request): JsonResponse
    {
        $this->scope('finance:read');
        $data = $request->validate(['match' => ['sometimes', 'nullable', 'string', 'max:20']]);
        $page = Payment::query()->with('invoice', 'suggestedInvoice', 'payer', 'bookedAccount')->when($data['match'] ?? null, fn ($q, $m) => $q->where('match', $m))
            ->latest('paid_on')->orderByDesc('id')->paginate($this->perPage());

        return response()->json(['data' => $page->getCollection()->map(fn (Payment $p) => self::payment($p))->values(), 'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    /**
     * Assigns a payment that is not assigned yet (match suggested or unmatched) to an open invoice. Without
     * "invoice" the suggested invoice is confirmed. More than the open amount becomes a credit of the payer with
     * a refund proposal; a fully paid invoice sends the payment confirmation.
     */
    public function assignPayment(Request $request, int $payment): JsonResponse
    {
        $this->scope('finance:write');
        $model = Payment::query()->with('suggestedInvoice')->findOrFail($payment);
        $data = $request->validate(['invoice' => ['sometimes', 'nullable', 'integer']]);
        abort_unless($model->invoice_id === null && in_array($model->match, [...Payment::UNCLEAR, 'other'], true), 422, 'This payment is already assigned.');
        $invoice = isset($data['invoice']) ? Invoice::query()->find((int) $data['invoice']) : ($model->match === 'suggested' ? $model->suggestedInvoice : null);
        abort_if($invoice === null, 422, isset($data['invoice']) ? 'Unknown invoice.' : 'The payment has no suggested invoice; send "invoice".');
        try {
            app(Payments::class)->assign($model, $invoice);
        } catch (QueryException $e) {
            throw $e; // a failure of the database is not a refusal, and its message is not for the client
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => self::payment($model->refresh()->load('invoice', 'suggestedInvoice', 'payer', 'bookedAccount'))]);
    }

    /** Refund proposals, newest first; filter by status (proposed, done, declined). In pages. */
    public function refunds(Request $request): JsonResponse
    {
        $this->scope('finance:read');
        $data = $request->validate(['status' => ['sometimes', 'nullable', Rule::in(['proposed', 'done', 'declined'])]]);
        $page = Refund::query()->with('payer')->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))->orderByDesc('id')->paginate($this->perPage());

        return response()->json(['data' => $page->getCollection()->map(fn (Refund $r) => $this->presentRefund($r))->values(), 'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    /**
     * The bank transfer of a proposed refund was made on the given day (date, not in the future): the credit is used up.
     * Marks money as paid out: also needs approvals:decide (PA2).
     */
    public function refundDone(Request $request, int $refund): JsonResponse
    {
        $this->scope('finance:write');
        ApiContext::requireMoneyRelease('marking a refund as done');
        $model = Refund::query()->findOrFail($refund);
        $data = $request->validate(['date' => ['required', 'date', 'before_or_equal:'.LocalTime::today()->toDateString()]]);
        abort_unless($model->status === 'proposed', 422, 'Only a proposed refund can be marked as done.');
        try {
            app(Credits::class)->markRefunded($model, Carbon::parse((string) $data['date']));
        } catch (QueryException $e) {
            throw $e; // a failure of the database is not a refusal, and its message is not for the client
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $this->presentRefund($model->refresh()->load('payer'))]);
    }

    /** The payer keeps the credit: the proposed refund is declined. */
    public function refundKeep(int $refund): JsonResponse
    {
        $this->scope('finance:write');
        $model = Refund::query()->findOrFail($refund);
        abort_unless($model->status === 'proposed', 422, 'Only a proposed refund can be declined.');
        app(Credits::class)->decline($model);

        return response()->json(['data' => $this->presentRefund($model->refresh()->load('payer'))]);
    }

    /** Invoices from the system used before, newest first; search looks in number and payer. Read-only. In pages. */
    public function archive(Request $request): JsonResponse
    {
        $this->scope('finance:read');
        $data = $request->validate(['search' => ['sometimes', 'nullable', 'string', 'max:100'], 'status' => ['sometimes', 'nullable', Rule::in(ArchivedInvoice::STATUSES)]]);
        $page = ArchivedInvoice::query()->with('person')
            ->when($data['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->where('number', 'like', "%{$s}%")->orWhere('payer_name', 'like', "%{$s}%")))
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->latest('issued_on')->orderByDesc('id')->paginate($this->perPage());

        return response()->json(['data' => $page->getCollection()->map(fn (ArchivedInvoice $i) => [
            'id' => $i->id, 'number' => $i->number, 'issued_on' => $i->issued_on?->toDateString(), 'payer' => $i->payer_name, 'person' => $i->person?->public_id,
            'total' => $i->total_cents / 100, 'currency' => $i->currency, 'status' => $i->status, 'paid_on' => $i->paid_on?->toDateString(), 'note' => $i->note, 'has_pdf' => $i->pdf_path !== null,
        ])->values(), 'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    /** @return array<string, mixed> */
    public static function payment(Payment $p): array
    {
        return [
            'id' => $p->id, 'amount' => $p->amount_cents / 100, 'paid_on' => $p->paid_on->toDateString(), 'method' => $p->method, 'payer' => $p->payer_name,
            'reference' => $p->reference, 'note' => $p->note, 'match' => $p->match, 'unclear' => $p->invoice_id === null && in_array($p->match, Payment::UNCLEAR, true),
            'invoice' => $p->invoice_id, 'invoice_number' => $p->invoice?->number,
            'suggested_invoice' => $p->suggested_invoice_id, 'suggested_invoice_number' => $p->suggestedInvoice?->number, 'credit_of' => $p->payer?->public_id,
            'credit_of_organisation' => $p->organisation_id, // the organisation of the address book whose credit it is
            'booked_elsewhere' => $p->match === 'other' && $p->bookedAccount !== null ? [
                'account' => ['id' => $p->bookedAccount->id, 'name' => $p->bookedAccount->name], 'cost_center' => $p->booked_cost_center_id,
                'date' => $p->booked_on?->toDateString(), 'text' => $p->booked_text,
            ] : null,
            // 0.42: a move of its money that waits for its period is booked with this day once the period exists.
            'move_due_on' => $p->move_due_on?->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    private function presentRefund(Refund $r): array
    {
        return [
            'id' => $r->id, 'amount' => $r->amount_cents / 100, 'currency' => $r->currency, 'status' => $r->status, 'reason' => $r->reason, 'payer' => $r->payer_name,
            'iban' => $r->iban, 'credit_of' => $r->payer?->public_id, 'payment' => $r->payment_id, 'proposed_on' => $r->getAttribute('created_at')?->toDateString(), 'done_on' => $r->done_on?->toDateString(),
        ];
    }
}

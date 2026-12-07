<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\DocumentTemplateController;
use App\Models\DocumentTemplate;
use App\Models\Invoice;
use App\Support\Api\ApiContext;
use App\Support\Audit\Audit;
use App\Support\Documents\Data;
use App\Support\Documents\DocumentContext;
use App\Support\Documents\DocumentRenderer;
use App\Support\Documents\DocumentTemplates;
use App\Support\Finance\InvoicePdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Package 20: the templates of invoices and letters – read them and get a preview PDF (scope finance:read), as in the editor.
 * Changing a template is done in the editor of the admin interface.
 */
class DocumentTemplatesController extends ApiController
{
    /** All templates with what they are used for. */
    public function index(): JsonResponse
    {
        $this->scope('finance:read');

        return response()->json(['data' => DocumentTemplate::query()->orderBy('name')->get()->map(fn (DocumentTemplate $t) => $this->present($t))->values()]);
    }

    /** One template with its page settings, its blocks and what it still needs (missing IBAN …). */
    public function show(int $id): JsonResponse
    {
        $this->scope('finance:read');
        $model = DocumentTemplate::query()->findOrFail($id);

        return response()->json(['data' => $this->present($model) + [
            'page' => $model->pageSettings(), 'blocks' => $model->blockList(), 'problems' => DocumentTemplates::problems($model),
        ]]);
    }

    /**
     * The PDF of a template: with made-up sample data (variant open, paid or credit_note; currency EUR or CHF), or with a real
     * invoice (invoice = its id; only for templates of invoices; logged as a download of the invoice).
     */
    public function preview(Request $request, int $id): Response
    {
        $this->scope('finance:read');
        $model = DocumentTemplate::query()->findOrFail($id);
        $data = $request->validate([
            'variant' => ['nullable', Rule::in(['open', 'paid', 'credit_note'])],
            'currency' => ['nullable', Rule::in(['EUR', 'CHF'])],
            'invoice' => ['nullable', 'integer', Rule::prohibitedIf($model->kind !== 'invoice')],
        ]);
        $data = is_array($data) ? $data : [];
        if (is_numeric($data['invoice'] ?? null)) {
            $invoice = Invoice::query()->with('lines', 'event', 'corrects', 'payer')->findOrFail((int) $data['invoice']);
            Audit::record('invoice.pdf_downloaded', $invoice, null, ['number' => $invoice->number, 'channel' => ApiContext::viaMcp() ? 'mcp' : 'api', 'template' => $model->id]);
            $locale = $invoice->payer->locale ?? app()->getLocale();
            $context = DocumentContext::invoice($invoice, Data::str($data, 'variant') === 'paid', $locale);
            $title = app(InvoicePdf::class)->title($invoice);
        } else {
            $context = DocumentContext::sample($model->kind, Data::str($data, 'variant') !== '' ? Data::str($data, 'variant') : 'open', null, Data::str($data, 'currency') !== '' ? Data::str($data, 'currency') : null);
            $title = $model->name;
        }

        return DocumentTemplateController::inline(app(DocumentRenderer::class)->one($model, $context, $title), 'template-'.$model->id.'.pdf');
    }

    /** @return array<string, mixed> */
    private function present(DocumentTemplate $template): array
    {
        return [
            'id' => $template->id, 'name' => $template->name, 'kind' => $template->kind, 'design' => $template->design,
            'used_for' => DocumentTemplates::usedFor($template), 'standard' => $template->edited_at === null,
            'updated_at' => $template->updated_at?->toIso8601String(),
        ];
    }
}

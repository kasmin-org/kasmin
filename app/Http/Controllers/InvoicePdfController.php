<?php

namespace App\Http\Controllers;

use App\Models\ArchivedInvoice;
use App\Models\Invoice;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Auth\PortalPerson;
use App\Support\Files\StoredFiles;
use App\Support\Finance\InvoicePdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Invoice PDFs: for finance roles in the admin interface and for the paying family in the portal.
 */
class InvoicePdfController extends Controller
{
    public function admin(Request $request, Invoice $invoice): Response
    {
        $user = $request->user();
        abort_unless($user instanceof Person && $user->canViewFinance(), 403);
        // In the admin interface as over REST and MCP – the number only, no name, address or amount.
        Audit::record('invoice.pdf_downloaded', $invoice, null, ['number' => $invoice->number, 'channel' => 'admin']);

        return $this->pdf($invoice);
    }

    public function portal(Request $request, Invoice $invoice): Response
    {
        /** @var Person $user */
        $user = $request->user();
        abort_unless($invoice->status !== 'draft' && self::visibleTo($invoice, $user, PortalPerson::for($request)), 404);
        Audit::record('invoice.downloaded', $invoice);

        return $this->pdf($invoice);
    }

    /** The PDF of the system used before of an invoice taken over with it, for finance roles. */
    public function original(Request $request, Invoice $invoice): Response
    {
        $user = $request->user();
        abort_unless($user instanceof Person && $user->canViewFinance(), 403);
        abort_unless(StoredFiles::usable($invoice->original_pdf_path, ArchivedInvoice::DIRECTORY), 404);
        Audit::record('invoice.original_pdf_downloaded', $invoice, null, ['number' => $invoice->number, 'channel' => 'admin']);

        return response((string) Storage::disk('local')->get((string) $invoice->original_pdf_path), 200, [
            'Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'inline; filename="'.preg_replace('/[^A-Za-z0-9_.-]+/', '-', (string) $invoice->number).'.pdf"',
        ]);
    }

    /** PDF of an invoice from the archive, for finance roles. */
    public function archived(Request $request, ArchivedInvoice $archived): Response
    {
        $user = $request->user();
        abort_unless($user instanceof Person && $user->canViewFinance(), 403);
        abort_unless(StoredFiles::usable($archived->pdf_path, ArchivedInvoice::DIRECTORY), 404);
        Audit::record('invoice_archive.downloaded', null, null, ['number' => $archived->number, 'channel' => 'admin']);

        return response((string) Storage::disk('local')->get((string) $archived->pdf_path), 200, [
            'Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'inline; filename="'.preg_replace('/[^A-Za-z0-9_.-]+/', '-', $archived->number).'.pdf"',
        ]);
    }

    /**
     * Only the payer: another legal guardian of the child does not see the invoice – it carries the payer's name and
     * address.
     */
    public static function visibleTo(Invoice $invoice, Person $viewer, ?Person $person = null): bool
    {
        $person ??= $viewer;

        return $invoice->payer_id === $person->id;
    }

    private function pdf(Invoice $invoice): Response
    {
        $service = app(InvoicePdf::class);
        $paid = $invoice->status === 'paid';

        return response($service->render($invoice, $paid), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$service->fileName($invoice, $paid).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}

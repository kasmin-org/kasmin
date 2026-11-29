<?php

namespace App\Http\Controllers;

use App\Models\Person;
use App\Models\SupplierInvoice;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\Journal;
use App\Support\Accounting\SupplierInvoices;
use App\Support\Audit\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The receipt of a supplier invoice for the finance roles of the admin interface (0.33); never cached. */
class SupplierInvoiceReceiptController extends Controller
{
    public function show(Request $request, int $invoice): StreamedResponse
    {
        $person = $request->user();
        abort_unless($person instanceof Person && $person->canViewFinance(), 403);
        abort_unless(Accounting::used(), 404); // switched off, nothing of the accounting is reachable (0.33)
        $model = SupplierInvoice::query()->findOrFail($invoice);
        $path = (string) $model->receipt_path;
        abort_unless(Journal::isReceiptFile($path, [SupplierInvoices::RECEIPTS]) && Storage::disk('local')->exists($path), 404);
        Audit::record('supplier_invoice.receipt_viewed', $model);

        return Storage::disk('local')->download($path, 'supplier-invoice-'.$model->id.'.'.pathinfo($path, PATHINFO_EXTENSION), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\JournalEntry;
use App\Models\Person;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\Journal;
use App\Support\Audit\Audit;
use App\Support\Files\StoredFiles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The receipt file (photo or PDF) of a booking for everyone who may read the accounting – also auditors. Every view is
 * logged; a file deleted after its retention period answers 404.
 */
class JournalReceiptController extends Controller
{
    public function show(Request $request, int $entry): StreamedResponse
    {
        $person = $request->user();
        abort_unless($person instanceof Person && $person->canViewFinance(), 403);
        abort_unless(Accounting::used(), 404); // switched off, nothing of the accounting is reachable (0.33)

        return self::download(JournalEntry::query()->findOrFail($entry));
    }

    /** The file, never cached and never shown as a page of the site; the view is logged. */
    public static function download(JournalEntry $entry): StreamedResponse
    {
        $path = (string) $entry->receipt_path;
        // Only a file of the receipt folders – never another private file of the installation (backups, imports).
        abort_unless(StoredFiles::usable($path, Journal::RECEIPT_FOLDERS), 404, (string) __('statements.receipt.gone'));
        Audit::record('journal.receipt_viewed', $entry, null, ['number' => $entry->number]);

        return Storage::disk('local')->download($path, 'receipt-'.$entry->number.'.'.pathinfo($path, PATHINFO_EXTENSION), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}

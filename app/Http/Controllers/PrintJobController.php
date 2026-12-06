<?php

namespace App\Http\Controllers;

use App\Filament\Resources\Letters\LetterResource;
use App\Models\Person;
use App\Models\PrintJob;
use App\Support\Audit\Audit;
use App\Support\Mail\Notifier;
use App\Support\Mail\PrintJobs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * The download of a letters PDF made in the background (0.46): the file lies in the private storage and is only given to
 * who may see every letter in it (as on the page "To print"). It marks nothing (0.46.1): a GET link can be opened by a
 * foreign page or mail in the browser of a logged-in person; the letters are marked with the button "Mark as printed".
 */
class PrintJobController extends Controller
{
    public function download(Request $request, PrintJob $job): Response
    {
        $person = $request->user();
        abort_unless($person instanceof Person && LetterResource::canViewAny() && PrintJobs::maySee($job, LetterResource::seesAll()), 403);
        abort_if($job->status === 'expired' || ($job->status === 'done' && $job->expires_at?->isPast()), 410, (string) __('letters.jobs.expired'));
        abort_unless($job->status === 'done' && $job->file !== null && Storage::disk('local')->exists($job->file), 404);
        Notifier::unread($person)->where('url', route('admin.print-jobs.download', $job))->update(['read_at' => now()]); // the bell: seen
        // 91B: in the admin interface as over REST and MCP (15B) – the file and its pages, no address.
        Audit::record($job->kind === 'labels' ? 'labels.pdf_downloaded' : 'letters.pdf_downloaded', null, null, ['job' => $job->id,
            'pages' => $job->stats['pages'] ?? null, 'channel' => 'admin']);

        return Storage::disk('local')->download($job->file, PrintJobs::fileName($job), ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store']);
    }
}

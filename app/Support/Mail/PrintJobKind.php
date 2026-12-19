<?php

namespace App\Support\Mail;

use App\Models\PrintJob;

/**
 * A kind of PDF in the background besides the letters and their labels (0.49: the event folder). PrintJobs is the engine
 * they share – the lock, the blocks within the time budget, three starts without progress, the rights of the starter per
 * block, the parts in the private storage, joining them (PdfJoin), the file kept for a day, the bell, the clean-up; a
 * kind says only what is its own.
 */
interface PrintJobKind
{
    /**
     * Why the starter, acting now (PrintJobs has set the person of the page or the token of REST/MCP), may not go on with
     * the job, or null. Asked before the blocks of every request.
     */
    public function refused(PrintJob $job): ?string;

    /**
     * The PDF of block $n (null when it has no page) and the counts it adds to the stats of the job.
     *
     * @return array{pdf: string|null, stats: array<string, int>}
     */
    public function block(PrintJob $job, int $n): array;

    /** Why a job without a single page fails. */
    public function nothing(PrintJob $job): string;

    /** The name of the finished file in the folder of the job, e.g. "event-folder.pdf". */
    public function file(PrintJob $job): string;

    /** The name of the file for the download. */
    public function downloadName(PrintJob $job): string;

    /**
     * The notification at the bell (never confidential values): its text and its link.
     *
     * @return array{string, string}
     */
    public function notification(PrintJob $job): array;

    /**
     * The job is done, its file written (feedback round 02e): e.g. the file of an earlier event folder of the same event is
     * deleted at once.
     */
    public function finished(PrintJob $job): void;
}

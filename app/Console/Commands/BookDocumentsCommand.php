<?php

namespace App\Console\Commands;

use App\Support\Accounting\Backfill;
use App\Support\System\TimeBudget;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Books invoices, credit notes, payments and refunds that have no booking yet (E1): after the accounting has started
 * with its first period, or after a booking failed. Safe to run again: documents are booked once.
 *
 * On the command line to the end. In a call of the cron job (every night) within the time of the call: it asks for the
 * run and books a first block; the rest follows with the next calls (kasmin:continue), as for a run asked for on a page.
 */
class BookDocumentsCommand extends Command
{
    protected $signature = 'kasmin:book-documents {--from= : only documents from this day on (default: the start of the first period)}';

    protected $description = 'Books the invoices and payments that have no booking yet';

    public function handle(Backfill $backfill): int
    {
        $from = $this->option('from');
        try {
            $day = is_string($from) && $from !== '' ? Carbon::parse($from) : null;
        } catch (\Throwable) {
            $this->error('The date after --from is not valid.');

            return self::FAILURE;
        }
        $backfill->request(from: $day);
        $status = $backfill->work(TimeBudget::deadline() !== null ? new TimeBudget : null);
        if ($status['pending']) {
            $this->info($status['done'].' of '.$status['total'].' documents booked so far; the next calls of the cron job go on.');

            return self::SUCCESS;
        }
        $this->info($status['made'].' bookings made.');
        foreach ($status['failures'] as $failure) {
            $this->warn($failure);
        }

        return $status['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}

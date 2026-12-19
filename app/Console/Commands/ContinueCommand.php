<?php

namespace App\Console\Commands;

use App\Support\Accounting\Backfill;
use App\Support\Import\PeopleImporter;
use App\Support\Mail\PrintJobs;
use App\Support\People\PersonFields;
use App\Support\System\TimeBudget;
use Illuminate\Console\Command;

/**
 * Goes on with long tasks that work in blocks (0.45, limits of a web hosting): imports of people that did not finish in
 * their request, numbers of automatic fields still to give and PDFs in the background – letters (0.46) and event folders
 * (0.49); their old files are deleted here too –, and documents of the accounting still to book (Backfill). Runs in every
 * call of the cron job (command line or web cron) within what is left of the shared time budget of the call (0.48,
 * TimeBudget/CronBudget), so that the call stays within the limits of the hoster.
 */
class ContinueCommand extends Command
{
    protected $signature = 'kasmin:continue';

    protected $description = 'Continue imports of people, numbers of automatic fields, PDFs (letters, event folders) and the booking of documents that work in blocks';

    public function handle(PeopleImporter $importer, PersonFields $fields, PrintJobs $prints, Backfill $backfill): int
    {
        $budget = new TimeBudget;
        $rows = $importer->continueRunning($budget);
        $numbers = $fields->continuePending($budget); // at least one block, also when the imports used the time
        $blocks = $prints->continueRunning($budget); // the same: at least one block of the oldest job
        $booked = $backfill->pending() ? $backfill->work($budget) : null; // the same: one document at least
        $this->info("imported rows {$rows}, numbers {$numbers}, PDF blocks {$blocks}".($booked !== null ? ", documents booked {$booked['done']} of {$booked['total']}" : ''));

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Support\Import\PeopleImporter;
use App\Support\People\PersonFields;
use App\Support\System\TimeBudget;
use Illuminate\Console\Command;

/**
 * Goes on with long tasks that work in blocks (0.45, limits of a web hosting): imports of people that did not finish in
 * their request and numbers of automatic fields still to give. Runs every minute from the scheduler (cron job or web cron)
 * within one time budget (TimeBudget: 20 s at 30 s), so that the web cron stays within the limits of the hoster.
 */
class ContinueCommand extends Command
{
    protected $signature = 'kasmin:continue';

    protected $description = 'Continue imports of people and numbers of automatic fields that work in blocks';

    public function handle(PeopleImporter $importer, PersonFields $fields): int
    {
        $budget = new TimeBudget;
        $rows = $importer->continueRunning($budget);
        $numbers = $fields->continuePending($budget); // at least one block, also when the imports used the time
        $this->info("imported rows {$rows}, numbers {$numbers}");

        return self::SUCCESS;
    }
}

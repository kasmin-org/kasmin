<?php

namespace App\Console\Commands;

use App\Support\People\PersonFields;
use Illuminate\Console\Command;

class PersonFieldRemindersCommand extends Command
{
    protected $signature = 'kasmin:person-fields:remind';

    protected $description = 'Reminds of dates of custom fields that expire soon (runs daily from the scheduler)';

    public function handle(PersonFields $fields): int
    {
        $this->info($fields->remind().' reminder(s) sent.');

        return self::SUCCESS;
    }
}

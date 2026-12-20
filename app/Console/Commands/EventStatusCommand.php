<?php

namespace App\Console\Commands;

use App\Support\Events\EventStatus;
use App\Support\Events\Registrations;
use App\Support\People\GroupWaitlist;
use Illuminate\Console\Command;

class EventStatusCommand extends Command
{
    protected $signature = 'kasmin:events:status';

    protected $description = 'Changes the status of events whose date is reached and ends offers nobody answered in time (runs with the cron job)';

    public function handle(EventStatus $status): int
    {
        $this->info('Changed: '.$status->tick());
        $this->info('Expired offers: '.app(Registrations::class)->expireOffers());
        $this->info('Expired group offers: '.app(GroupWaitlist::class)->expire());

        return self::SUCCESS;
    }
}

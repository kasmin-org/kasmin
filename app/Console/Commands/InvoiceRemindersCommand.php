<?php

namespace App\Console\Commands;

use App\Support\Finance\Reminders;
use Illuminate\Console\Command;

class InvoiceRemindersCommand extends Command
{
    protected $signature = 'kasmin:invoices:remind';

    protected $description = 'Queues every payment reminder that is due at once, without an approval. For the command line only: the cron job never calls it, there the automation "Payment reminders" sends them after its approval';

    public function handle(Reminders $reminders): int
    {
        $this->info('Reminders queued: '.$reminders->run());

        return self::SUCCESS;
    }
}

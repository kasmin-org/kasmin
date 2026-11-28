<?php

namespace App\Console\Commands;

use App\Support\Accounting\Retention;
use Illuminate\Console\Command;

/**
 * Deletes receipt files and IBAN copies after the periods of the accounting settings (R38); runs every night from the
 * scheduler. Bookings, amounts and texts stay.
 */
class AccountingRetentionCommand extends Command
{
    protected $signature = 'kasmin:accounting:retention {--dry-run : only show what would be deleted}';

    protected $description = 'Deletes receipt files and IBAN copies of the accounting after their retention period';

    public function handle(Retention $retention): int
    {
        if ($this->option('dry-run')) {
            $due = $retention->due(Retention::receiptYears(), Retention::ibanDays());
            $this->info('Due: '.$due['receipts'].' receipt file(s), '.$due['ibans'].' IBAN copy(ies)');

            return self::SUCCESS;
        }
        $done = $retention->run();
        $this->info('Deleted: '.$done['receipts'].' receipt file(s), '.$done['ibans'].' IBAN copy(ies)');

        return self::SUCCESS;
    }
}

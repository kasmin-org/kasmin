<?php

namespace App\Console\Commands;

use App\Models\MailAccount;
use App\Support\Mail\Direct\DirectMonitor;
use App\Support\System\DueOnce;
use App\Support\System\SystemNotifications;
use App\Support\System\TimeBudget;
use Illuminate\Console\Command;

/** Once a day everything direct delivery depends on; the DKIM record every hour while Kasmin waits for it. */
class MailCheckCommand extends Command
{
    /** What a whole check may need when some servers do not answer. */
    private const int SECONDS = 15;

    protected $signature = 'kasmin:mail:check {--all : check everything now}';

    protected $description = 'Check port 25 and the DNS records for direct delivery of mails; sign with DKIM as soon as the record is right';

    public function handle(DirectMonitor $monitor, SystemNotifications $notifications): int
    {
        $account = MailAccount::main();
        if ($account === null || ! $account->isDirect()) {
            $notifications->resolve(DirectMonitor::NOTIFICATION);

            return self::SUCCESS;
        }
        // In a short call of the cron job without enough time only the DKIM record is looked up; the rest waits for the next hour.
        $deadline = TimeBudget::deadline();
        $time = $deadline === null || $deadline - microtime(true) >= self::SECONDS;
        $daily = $time && DueOnce::day('kasmin:mail:check:all', '04:20');
        $all = $daily || $this->option('all') === true || ($time && $account->directReport() === null);
        if ($all || (($account->dkim_state === 'waiting' || $account->dkim_next_key !== null) && $account->directReport() !== null)) {
            $report = $monitor->refresh($account, $all ? null : ['dkim']);
            foreach ($report->results() as $result) {
                $this->line(str_pad($result->status, 8).$result->title().': '.$result->sentence());
            }
        }

        return self::SUCCESS;
    }
}

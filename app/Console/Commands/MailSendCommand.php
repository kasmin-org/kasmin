<?php

namespace App\Console\Commands;

use App\Models\Mailing;
use App\Support\Mail\PersonalMails;
use App\Support\Mail\Sender;
use App\Support\System\TimeBudget;
use Illuminate\Console\Command;

class MailSendCommand extends Command
{
    protected $signature = 'kasmin:mail:send {--limit=100}';

    protected $description = 'Send waiting login mails and the mail queue (respecting the rate limits of the mail accounts)';

    public function handle(Sender $sender): int
    {
        PersonalMails::retry(new TimeBudget);
        $result = $sender->process((int) $this->option('limit'));
        Mailing::query()->where('status', 'sending')->whereDoesntHave('mails', fn ($q) => $q->whereIn('status', ['queued', 'paused', 'sending']))->update(['status' => 'sent']);
        $this->info("sent {$result['sent']}, failed {$result['failed']}, deferred {$result['deferred']}");

        return self::SUCCESS;
    }
}

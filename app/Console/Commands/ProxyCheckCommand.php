<?php

namespace App\Console\Commands;

use App\Support\Proxy\CloudflareIps;
use App\Support\Proxy\Proxy;
use App\Support\Proxy\ProxyMonitor;
use App\Support\System\DueOnce;
use Illuminate\Console\Command;

/**
 * 02g, every hour from the cron job: fetches the address list of Cloudflare when it is due (once a day; after a failure again an
 * hour later), writes the compiled proxy settings again (a restored backup brings other settings), and once a night at 04:20
 * compares the addresses of the last day with the setting (ProxyMonitor).
 */
class ProxyCheckCommand extends Command
{
    protected $signature = 'kasmin:proxy:check {--now : compare the addresses now, not only once a night}';

    protected $description = 'Fetch the address list of Cloudflare and check whether the proxy setting fits the requests';

    public function handle(ProxyMonitor $monitor, Proxy $proxy): int
    {
        $fetched = CloudflareIps::refreshIfDue();
        if ($fetched !== null) {
            $this->line($fetched ? 'Cloudflare: '.count(CloudflareIps::ranges()).' ranges' : 'Cloudflare: '.(CloudflareIps::error() ?? 'failed'));
        }
        $proxy->refresh();
        if ($this->option('now') || DueOnce::day('kasmin:proxy:detect', '04:20')) {
            $monitor->nightly();
        } else {
            $monitor->checkList(); // the warning about an old list also when Cloudflare was chosen during the day
        }

        return self::SUCCESS;
    }
}

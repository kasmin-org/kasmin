<?php

namespace App\Console\Commands;

use App\Support\Install\Requirements;
use App\Support\System\DatabaseServer;
use Illuminate\Console\Command;

/**
 * Prints the requirements of this version as JSON – requirements.json with the version (N2: one source; published and signed
 * with every release for the set-up script and the self-updater). Fails (0.46.2) when the connected database server is older
 * than what requirements.json names.
 */
class RequirementsCommand extends Command
{
    protected $signature = 'kasmin:requirements';

    protected $description = 'Print the server requirements of this Kasmin version as JSON';

    public function handle(): int
    {
        $this->line((string) json_encode(['version' => config('kasmin.version'), ...Requirements::spec()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $server = app(DatabaseServer::class)->detect();
        if ($server !== null && ! DatabaseServer::isSupported($server)) {
            $this->components->error($server['kind'].' '.$server['version'].' is not supported: Kasmin needs MariaDB '.DatabaseServer::minimum('MariaDB').' or MySQL '.DatabaseServer::minimum('MySQL').' or newer.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}

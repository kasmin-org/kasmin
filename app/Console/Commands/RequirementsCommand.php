<?php

namespace App\Console\Commands;

use App\Support\Install\Requirements;
use App\Support\System\DatabaseServer;
use Illuminate\Console\Command;

/**
 * Prints the requirements of this version as JSON (published with every release for the self-updater). Fails (0.46.2)
 * when the connected database server is older than MariaDB 10.11 / MySQL 8.4.
 */
class RequirementsCommand extends Command
{
    protected $signature = 'kasmin:requirements';

    protected $description = 'Print the server requirements of this Kasmin version as JSON';

    public function handle(): int
    {
        $this->line((string) json_encode(['version' => config('kasmin.version'), 'php' => Requirements::MIN_PHP, 'extensions' => Requirements::EXTENSIONS,
            // 0.45: memory_limit in MB – below "memory_mb" the system status warns, "recommended_memory_mb" is recommended.
            'memory_mb' => Requirements::MEMORY_MB, 'recommended_memory_mb' => Requirements::RECOMMENDED_MEMORY_MB,
            // 0.46.2: the oldest database servers this version supports.
            'database' => ['mariadb' => DatabaseServer::MIN_MARIADB, 'mysql' => DatabaseServer::MIN_MYSQL]], JSON_PRETTY_PRINT));
        $server = app(DatabaseServer::class)->detect();
        if ($server !== null && ! DatabaseServer::isSupported($server)) {
            $this->components->error($server['kind'].' '.$server['version'].' is not supported: Kasmin needs MariaDB '.DatabaseServer::MIN_MARIADB.' or MySQL '.DatabaseServer::MIN_MYSQL.' or newer.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}

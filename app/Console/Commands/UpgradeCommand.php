<?php

namespace App\Console\Commands;

use App\Support\Backup\DatabaseBackup;
use App\Support\Install\ConfiguredMarker;
use App\Support\Schema\SchemaGuard;
use App\Support\Schema\SchemaStatus;
use App\Support\System\EnvUpgrade;
use App\Support\System\UpgradeReport;
use Illuminate\Console\Command;

/**
 * Upgrades the database to the installed code version: backup, lock, migrations, version record – and the few changes an
 * update makes in .env by itself (EnvUpgrade).
 */
class UpgradeCommand extends Command
{
    protected $signature = 'kasmin:upgrade {--no-backup : Skip the automatic database backup}';

    protected $description = 'Upgrade the database to the installed Kasmin version (with automatic backup)';

    public function handle(SchemaGuard $guard, DatabaseBackup $backup): int
    {
        $status = $guard->status(fresh: true);

        if ($status === SchemaStatus::DatabaseNewer) {
            $this->error(__('system.schema.text.database_newer'));

            return self::FAILURE;
        }
        if ($status === SchemaStatus::NotInstalled || $status === SchemaStatus::Unreachable) {
            $this->error(__('system.schema.text.'.$status->value)); // 26B: a database that does not answer is no empty one

            return self::FAILURE;
        }

        $lock = fopen(storage_path('framework/kasmin-upgrade.lock'), 'c');
        if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
            $this->error('Another upgrade is running.');

            return self::FAILURE;
        }

        try {
            if ($status === SchemaStatus::UpgradeRequired && ! $this->option('no-backup')) {
                $file = $backup->create('before-'.$guard->codeVersion());
                $this->info("Backup written: {$file}");
            }

            $this->call('migrate', ['--force' => true]);
            $guard->recordCodeVersion();
            ConfiguredMarker::ensure('update'); // N7 (211B): also an installation of before N2 or without the set-up script
            $this->info('Database is at version '.$guard->codeVersion().'.');
            // Package 07: what the migrations changed in the data (e.g. how many values were trimmed).
            $changed = UpgradeReport::pull();
            foreach ($changed as $line) {
                $this->info($line);
            }
            UpgradeReport::printed($changed);
            // 0.47.1: what the update changes in .env by itself (old log defaults, the token of /install), in its report.
            foreach (app(EnvUpgrade::class)->apply() as $line) {
                $this->info($line);
            }

            return self::SUCCESS;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

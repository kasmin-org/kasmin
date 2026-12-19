<?php

namespace App\Console\Commands;

use App\Support\Backup\DatabaseBackup;
use App\Support\Install\ConfiguredMarker;
use App\Support\Schema\SchemaGuard;
use App\Support\Schema\SchemaStatus;
use App\Support\System\EnvUpgrade;
use App\Support\System\UpdateHistory;
use App\Support\System\UpgradeReport;
use Illuminate\Console\Command;
use Throwable;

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
        // N7 (238): the version before the update – read first, the check of the status writes the new one when nothing migrates.
        $from = $guard->databaseVersion();
        UpdateHistory::$upgrading = true;
        try {
            return $this->upgrade($guard, $backup, $from);
        } finally {
            UpdateHistory::$upgrading = false;
        }
    }

    private function upgrade(SchemaGuard $guard, DatabaseBackup $backup, ?string $from): int
    {
        $status = $guard->status(fresh: true);

        if ($status === SchemaStatus::DatabaseNewer || $status === SchemaStatus::DatabaseTooOld) {
            $this->error(__('system.schema.text.'.$status->value));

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

        // N7 (238): the entry of the update in the history – from which version, the lines of its report, done or failed.
        $migrated = $guard->pendingMigrations() !== [];
        $report = [];
        $say = function (string $line) use (&$report): void {
            $this->info($line);
            $report[] = $line;
        };
        try {
            if ($status === SchemaStatus::UpgradeRequired && ! $this->option('no-backup')) {
                $file = $backup->create('before-'.$guard->codeVersion());
                $this->info("Backup written: {$file}");
                $report[] = 'Backup written: '.basename($file); // the name only: the path of the server is no business of the report
            }

            $this->call('migrate', ['--force' => true]);
            $guard->recordCodeVersion();
            ConfiguredMarker::ensure('update'); // N7 (211B): also an installation of before N2 or without the set-up script
            $say('Database is at version '.$guard->codeVersion().'.');
            // Package 07: what the migrations changed in the data (e.g. how many values were trimmed).
            $changed = UpgradeReport::pull();
            foreach ($changed as $line) {
                $say($line);
            }
            UpgradeReport::printed($changed);
            // 0.47.1: what the update changes in .env by itself (old log defaults, the token of /install), in its report.
            foreach (app(EnvUpgrade::class)->apply() as $line) {
                $say($line);
            }
            UpdateHistory::record($from, $guard->codeVersion(), true, $report, $migrated);

            return self::SUCCESS;
        } catch (Throwable $e) {
            // Without the message: an error of the database can quote values (guidelines 6); the log has it.
            UpdateHistory::record($from, $guard->codeVersion(), false, [...$report, 'The update stopped with an error ('.class_basename($e).'); details in the log of Kasmin.'], $migrated);

            throw $e;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

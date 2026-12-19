<?php

namespace App\Support\Schema;

use App\Support\Install\StagedInstallation;
use App\Support\System\UpdateHistory;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Compares the database schema with the code.
 *
 * Kasmin only supports upgrades. If the database was migrated by a newer Kasmin version (it contains migrations
 * this code does not know, or its recorded schema version is higher than the code version), the application
 * refuses to run, to prevent malfunction after an accidental downgrade.
 *
 * N11 (51): version 0.66 begins the migrations anew (BASELINE). A database built by a version before it is recognised by the
 * first migration those had; the application refuses to run on it as well.
 */
class SchemaGuard
{
    public const VERSION_KEY = 'schema_version';

    /** The version whose migrations create the whole database; nothing older can be upgraded (requirements.json: minimum_from). */
    public const string BASELINE = '0.66.0';

    /** The first migration of every version before BASELINE. */
    public const string FIRST_MIGRATION_BEFORE = '0001_01_01_000000_create_users_table';

    private ?SchemaStatus $cached = null;

    public function __construct(private readonly Migrator $migrator) {}

    public function status(bool $fresh = false): SchemaStatus
    {
        if ($this->cached !== null && ! $fresh) {
            return $this->cached;
        }

        return $this->cached = $this->determine();
    }

    public function codeVersion(): string
    {
        return (string) config('kasmin.version');
    }

    public function databaseVersion(): ?string
    {
        try {
            if (! Schema::hasTable('system_meta')) {
                return null;
            }
            $value = DB::table('system_meta')->where('key', self::VERSION_KEY)->value('value');

            return is_string($value) ? $value : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Migrations recorded in the database that do not exist in the code.
     *
     * @return list<string>
     */
    public function unknownMigrations(): array
    {
        return array_values(array_diff($this->ranMigrations(), $this->codeMigrations()));
    }

    /**
     * Migrations in the code that have not run yet.
     *
     * @return list<string>
     */
    public function pendingMigrations(): array
    {
        return array_values(array_diff($this->codeMigrations(), $this->ranMigrations()));
    }

    public function recordCodeVersion(): void
    {
        DB::table('system_meta')->updateOrInsert(
            ['key' => self::VERSION_KEY],
            ['value' => $this->codeVersion(), 'updated_at' => now(), 'created_at' => now()],
        );
        $this->cached = null;
    }

    private function determine(): SchemaStatus
    {
        // 26B: only a database that answers and has no table of the migrations is empty (the installer); one that does not
        // answer at all (connection refused, wrong password, unknown database server) is Unreachable – before, every error
        // here sent the visitors to /install.
        try {
            if (! $this->migrator->repositoryExists()) {
                return SchemaStatus::NotInstalled;
            }
            // N10 (22): the web installer is creating the database in stages – not installed until its last stage (installed_at).
            if (StagedInstallation::running() && (! Schema::hasTable('system_meta') || ! DB::table('system_meta')->where('key', 'installed_at')->exists())) {
                return SchemaStatus::NotInstalled;
            }
        } catch (Throwable $e) {
            UnreachableLog::report($e); // 85B: the reason in the error log, at most every 10 minutes, without host or user

            return SchemaStatus::Unreachable;
        }

        if (in_array(self::FIRST_MIGRATION_BEFORE, $this->ranMigrations(), true)) {
            return SchemaStatus::DatabaseTooOld;
        }

        $dbVersion = $this->databaseVersion();
        if ($this->unknownMigrations() !== []
            || ($dbVersion !== null && version_compare($dbVersion, $this->codeVersion(), '>'))) {
            return SchemaStatus::DatabaseNewer;
        }

        if ($this->pendingMigrations() !== []) {
            return SchemaStatus::UpgradeRequired;
        }
        // A version without changes to the database needs no upgrade; only the number is written down.
        if ($dbVersion !== null && version_compare($dbVersion, $this->codeVersion(), '<')) {
            rescue(fn () => $this->recordCodeVersion(), report: false);
            // N7 (238): an update without migrations is noticed here – no kasmin:upgrade may follow (files replaced by hand).
            if (! UpdateHistory::$upgrading) {
                rescue(fn () => UpdateHistory::record($dbVersion, $this->codeVersion(), true, [], false), report: false);
            }
        }

        return SchemaStatus::Ok;
    }

    /** @return list<string> */
    private function ranMigrations(): array
    {
        /** @var list<string> $ran */
        $ran = $this->migrator->getRepository()->getRan();

        return $ran;
    }

    /** @return list<string> */
    private function codeMigrations(): array
    {
        $paths = array_merge([database_path('migrations')], $this->migrator->paths());
        $files = $this->migrator->getMigrationFiles($paths);

        return array_values(array_map($this->migrator->getMigrationName(...), $files));
    }
}

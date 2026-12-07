<?php

namespace Tests\Support;

use App\Support\Schema\Tables;
use Illuminate\Database\Console\Migrations\MigrateCommand;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * `migrate` in the tests (136A): on a database that holds none of Kasmin's tables – what the installers, the demo hook and
 * the setup tests migrate – it replays the snapshot of the schema this process built (SchemaSnapshot) instead of running
 * every migration again. The first such build of a process runs the migrations and keeps the snapshot, exactly as the
 * first `migrate:fresh` does; both share it, because a migrate on an empty database builds what `migrate:fresh` builds.
 *
 * Runs the real migrations whenever it is anything else: a database with tables of Kasmin (an upgrade, a migration test
 * on an older schema), any option besides --force (--path, --step, --pretend, --seed, another connection …), a call from
 * within `migrate:fresh` (SnapshotFreshCommand keeps its own snapshot), or a test class that switches it off
 * (TestCase::installFromSchemaSnapshot – the tests of the installer and of the migrations themselves). Tables of other
 * applications in the same database stay as they are: nothing is dropped.
 */
final class SnapshotMigrateCommand extends MigrateCommand
{
    public function handle()
    {
        if (SchemaSnapshot::$inFresh || ! $this->onlyForced() || ! $this->confirmToProceed() || ! $this->empty()) {
            return parent::handle();
        }
        $connection = DB::connection();
        $key = SchemaSnapshot::key($connection, array_values($this->migrator->paths()), []);
        if (! SchemaSnapshot::has($key)) {
            $result = parent::handle();
            if ($result === self::SUCCESS) {
                SchemaSnapshot::capture($connection, $key);
            }

            return $result;
        }
        SchemaSnapshot::restore($connection, $key, dropViews: false, drop: false);

        return self::SUCCESS;
    }

    /** Whether the database answers and holds none of Kasmin's tables (one that does not answer: the real command says so). */
    private function empty(): bool
    {
        try {
            return Tables::own() === [];
        } catch (Throwable) {
            return false;
        }
    }

    /** Whether the command was called as the installers call it: `migrate --force` on the default connection. */
    private function onlyForced(): bool
    {
        foreach (['realpath', 'schema-only', 'pretend', 'seed', 'step'] as $flag) {
            if ($this->option($flag) === true) {
                return false;
            }
        }
        foreach (['database', 'schema-path', 'seeder'] as $value) {
            $given = $this->option($value);
            if ($given !== null && $given !== '') {
                return false;
            }
        }

        return $this->input->getOption('path') === [];
    }
}

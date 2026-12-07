<?php

namespace Tests\Support;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Console\Migrations\FreshCommand;
use Illuminate\Database\Events\DatabaseRefreshed;
use Illuminate\Support\Facades\DB;

/**
 * `migrate:fresh` in the tests (0.51): the first build of a test process runs the migrations and keeps a snapshot of the
 * result (SchemaSnapshot), every later build with the same options replays it. With a seeder the command works as
 * usual. TestCase binds it instead of Laravel's command unless the test class switches it off.
 */
final class SnapshotFreshCommand extends FreshCommand
{
    public function handle()
    {
        // 136A: the `migrate` this command calls runs the migrations (SnapshotMigrateCommand) – the snapshot is kept here
        SchemaSnapshot::$inFresh = true;
        try {
            return $this->build();
        } finally {
            SchemaSnapshot::$inFresh = false;
        }
    }

    private function build(): int
    {
        if ($this->needsSeeding() || $this->isProhibited() || ! $this->confirmToProceed()) {
            return parent::handle();
        }
        $name = $this->input->getOption('database');
        $connection = DB::connection(is_string($name) && $name !== '' ? $name : null);
        $options = array_filter([
            'drop-views' => $this->option('drop-views'),
            'drop-types' => $this->option('drop-types'),
            'path' => $this->input->getOption('path'),
            'realpath' => $this->option('realpath'),
            'schema-path' => $this->option('schema-path'),
            'schema-only' => $this->option('schema-only'),
            'step' => $this->option('step'),
        ]);
        $key = SchemaSnapshot::key($connection, array_values($this->migrator->paths()), $options);
        if (! SchemaSnapshot::has($key)) {
            $result = parent::handle();
            if ($result === self::SUCCESS) {
                SchemaSnapshot::capture($connection, $key);
            }

            return $result;
        }
        SchemaSnapshot::restore($connection, $key, (bool) $this->option('drop-views'));
        if ($this->laravel->bound(Dispatcher::class)) {
            $this->laravel->make(Dispatcher::class)->dispatch(new DatabaseRefreshed($name, false));
        }

        return self::SUCCESS;
    }
}

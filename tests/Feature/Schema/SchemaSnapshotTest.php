<?php

namespace Tests\Feature\Schema;

use App\Support\Schema\Tables;
use Illuminate\Database\Console\Migrations\FreshCommand;
use Illuminate\Database\Console\Migrations\MigrateCommand;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\SchemaSnapshot;
use Tests\Support\SnapshotFreshCommand;
use Tests\Support\SnapshotMigrateCommand;
use Tests\TestCase;

/**
 * The snapshot of the schema in the tests (0.51): a replayed build is exactly a real one – the same tables, columns,
 * indexes, foreign keys, rows and next ids – on SQLite, MariaDB and MySQL.
 */
class SchemaSnapshotTest extends TestCase
{
    protected function tearDown(): void
    {
        // the next class with RefreshDatabase builds its schema again, as after the installer tests
        Schema::dropAllTables();
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    public function test_a_replayed_build_is_the_real_build(): void
    {
        $this->assertInstanceOf(SnapshotFreshCommand::class, app(FreshCommand::class));
        // --step gives this test a snapshot of its own (it numbers the batches one by one), so the one of the process stays
        $migrated = SchemaSnapshot::$migrated;
        $restored = SchemaSnapshot::$restored;
        $this->assertSame(0, Artisan::call('migrate:fresh', ['--force' => true, '--step' => true]));
        $this->assertSame($migrated + 1, SchemaSnapshot::$migrated, 'the first build runs the migrations');
        $real = $this->schema();

        // whatever a test changes is gone after the next build
        DB::table('system_meta')->insert(['key' => 'snapshot_test', 'value' => json_encode('x')]);
        Schema::withoutForeignKeyConstraints(fn () => Schema::drop('roles'));

        $this->assertSame(0, Artisan::call('migrate:fresh', ['--force' => true, '--step' => true]));
        $this->assertSame($restored + 1, SchemaSnapshot::$restored, 'the second build replays the snapshot');
        $this->assertEquals($real, $this->schema());
        $this->assertGreaterThan(50, count($real['tables']));
        $this->assertNotEmpty($real['rows'][DB::getTablePrefix().'migrations']);
    }

    /**
     * 136A: `migrate` on a database without Kasmin's tables – what the installers and the demo hook run – builds the real
     * schema once and replays it afterwards, exactly; tables of other applications in the database stay with their rows.
     * On a database with Kasmin's tables (an upgrade) it replays nothing.
     */
    public function test_136a_an_installation_replays_the_real_build_and_leaves_other_tables_alone(): void
    {
        $this->assertInstanceOf(SnapshotMigrateCommand::class, app(MigrateCommand::class));
        Schema::dropAllTables();
        // The first installation below runs the migrations and keeps the snapshot of the process anew; the others stay.
        SchemaSnapshot::forget(SchemaSnapshot::key(DB::connection(), array_values(app('migrator')->paths()), []));
        $other = DB::getQueryGrammar()->wrap('other_app_items');
        DB::statement('CREATE TABLE '.$other.' (id INTEGER PRIMARY KEY)');
        DB::statement('INSERT INTO '.$other.' VALUES (7)');
        [$migrated, $restored] = [SchemaSnapshot::$migrated, SchemaSnapshot::$restored];

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertSame($migrated + 1, SchemaSnapshot::$migrated, 'the first installation runs the migrations');
        $this->assertSame($restored, SchemaSnapshot::$restored);
        $real = $this->schema();

        Tables::dropOwn();
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertSame($restored + 1, SchemaSnapshot::$restored, 'the next installation replays the snapshot');
        $this->assertSame($migrated + 1, SchemaSnapshot::$migrated);
        $this->assertEquals($real, $this->schema());
        $this->assertCount(1, DB::select('SELECT id FROM '.$other.' WHERE id = 7'), 'the table of the other application stays');

        // an upgrade: Kasmin's tables are there, nothing is replayed or kept
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertSame([$migrated + 1, $restored + 1], [SchemaSnapshot::$migrated, SchemaSnapshot::$restored]);
        $this->assertEquals($real, $this->schema());
    }

    /** Review before 0.66: the snapshot holds only Kasmin's tables – never those of another prefix or application. */
    public function test_review_066_the_snapshot_leaves_out_tables_that_are_not_kasmins(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('The test database of SQLite is a file of Kasmin alone.');
        }
        $this->assertSame(0, Artisan::call('migrate:fresh', ['--force' => true, '--step' => true]));
        $foreign = DB::getTablePrefix() === '' ? 'kasmin_people' : 'people'; // the tables of a run with the other prefix
        DB::statement('CREATE TABLE '.DB::getQueryGrammar()->wrap($foreign).' (id INT PRIMARY KEY) ENGINE=InnoDB');
        DB::statement('INSERT INTO '.DB::getQueryGrammar()->wrap($foreign).' VALUES (1)');
        SchemaSnapshot::capture(DB::connection(), 'review-066');
        SchemaSnapshot::restore(DB::connection(), 'review-066', false);
        $this->assertFalse(in_array($foreign, array_column(Schema::getTables(Schema::getCurrentSchemaName()), 'name'), true));
        $this->assertTrue(Schema::hasTable('people'));
    }

    /** Other migrations or other options build anew: a new, changed or removed migration file changes the key. */
    public function test_the_key_changes_with_the_migrations_and_the_options(): void
    {
        $dir = sys_get_temp_dir().'/kasmin-snapshot-key-'.getmypid();
        @mkdir($dir);
        try {
            $connection = DB::connection();
            $key = fn (array $options = []) => SchemaSnapshot::key($connection, [$dir], $options);
            $before = $key();
            $this->assertSame($before, $key(), 'the same migrations: the same key');
            file_put_contents($dir.'/2099_01_01_000000_x.php', '<?php // a');
            $added = $key();
            $this->assertNotSame($before, $added);
            file_put_contents($dir.'/2099_01_01_000000_x.php', '<?php // ab');
            $this->assertNotSame($added, $key(), 'a changed migration');
            unlink($dir.'/2099_01_01_000000_x.php');
            $this->assertSame($before, $key());
            $this->assertNotSame($before, $key(['step' => true]));
            // 136A: another prefix of the tables or another language of the application builds something else too
            $prefix = $connection->getTablePrefix();
            $connection->setTablePrefix($prefix.'x_');
            $this->assertNotSame($before, $key(), 'another prefix');
            $connection->setTablePrefix($prefix);
            $locale = config('app.locale');
            config(['app.locale' => $locale === 'de' ? 'en' : 'de']);
            $this->assertNotSame($before, $key(), 'another language');
            config(['app.locale' => $locale]);
            $this->assertSame($before, $key());
        } finally {
            @unlink($dir.'/2099_01_01_000000_x.php');
            @rmdir($dir);
        }
    }

    /**
     * Everything a build leaves: the statement of every table and index as the database itself writes it (with the next
     * AUTO_INCREMENT value on MySQL/MariaDB) and every row, sqlite_sequence included.
     *
     * @return array{tables: array<string, string>, rows: array<string, array<int, array<string, mixed>>>}
     */
    private function schema(): array
    {
        $connection = DB::connection();
        $tables = [];
        if ($connection->getDriverName() === 'sqlite') {
            foreach ($connection->select('SELECT name, sql FROM sqlite_master WHERE sql IS NOT NULL ORDER BY name') as $entry) {
                $tables[(string) $entry->name] = (string) $entry->sql;
            }
            $names = array_keys(array_filter($tables, fn (string $sql) => str_starts_with($sql, 'CREATE TABLE')));
            $names[] = 'sqlite_sequence';
        } else {
            // 96A: the names in the database, with the prefix of the tables – read raw and quoted without adding it again.
            $names = [];
            foreach ($connection->select('SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME') as $row) {
                $name = (string) (((array) $row)['name'] ?? '');
                if (Tables::isOwn($name, $connection->getTablePrefix())) { // as the snapshot (review before 0.66)
                    $names[] = $name;
                }
            }
            foreach ($names as $name) {
                $row = array_values((array) $connection->selectOne('SHOW CREATE TABLE '.$connection->getQueryGrammar()->wrap($name)));
                // MySQL writes "COLLATE x" for a column created without a character set and "CHARACTER SET utf8mb4 COLLATE x"
                // when the statement it wrote itself is run again: the same column, only the text differs.
                $tables[$name] = (string) preg_replace('/ CHARACTER SET \w+ (?=COLLATE )/', ' ', (string) $row[1]);
            }
        }
        $rows = [];
        $prefix = $connection->getTablePrefix(); // 96A: the builder adds it itself
        foreach ($names as $name) {
            $rows[$name] = array_map(fn (object $row) => (array) $row, $connection->table($prefix !== '' && str_starts_with($name, $prefix) ? substr($name, strlen($prefix)) : $name)->get()->sortBy(fn (object $row) => json_encode($row))->values()->all());
        }

        return ['tables' => $tables, 'rows' => $rows];
    }
}

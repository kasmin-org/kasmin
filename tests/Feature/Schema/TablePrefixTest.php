<?php

namespace Tests\Feature\Schema;

use App\Support\Schema\ShortIndexNames;
use App\Support\Schema\Tables;
use App\Support\System\DatabaseEngine;
use App\Support\System\EnvFile;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 96A: the prefix of the tables. The whole suite also runs with DB_PREFIX=kasmin_ on MariaDB (CI); these tests check the
 * rules themselves on every database.
 */
class TablePrefixTest extends TestCase
{
    // Tables are created and dropped (no transaction around these tests): a fresh database before and after, which also
    // drops the tables of "other applications" again.
    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate:fresh', ['--force' => true]);
    }

    protected function tearDown(): void
    {
        Artisan::call('migrate:fresh', ['--force' => true]);
        parent::tearDown();
    }

    /** The value of a column of the first row of a raw query, as text ('' without one). */
    private static function cell(string $sql, string $column): string
    {
        $row = (array) (DB::selectOne($sql) ?? []);
        $value = $row[$column] ?? null;

        return is_scalar($value) ? (string) $value : '';
    }

    private static function mysql(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }

    public function test_every_table_the_migrations_create_is_known_and_has_the_prefix(): void
    {
        $prefix = Tables::prefix();
        $this->assertSame([], Tables::foreign(), 'after the migrations the test database holds only tables of Kasmin');
        $this->assertSame(count(Tables::inDatabase()), count(Tables::own()));
        $this->assertContains('people', Tables::own());
        $this->assertContains('migrations', Tables::own());
        foreach (Tables::inDatabase() as $physical) {
            $this->assertSame($prefix, substr($physical, 0, strlen($prefix)));
            $this->assertTrue(Tables::isOwn($physical));
        }
        // Renamed and dropped tables stay known: a backup of an older version is still recognised.
        foreach (['suppliers', 'organisations', 'system_notification_user', 'system_notification_person', 'users'] as $name) {
            $this->assertContains($name, Tables::known());
        }
        $this->assertSame([], Tables::conflicting($prefix.'x_'), 'a new prefix finds nothing in the way');
        $this->assertNotSame([], Tables::conflicting(), 'the tables of this installation are in the way of a second one with the same prefix');
    }

    public function test_the_prefix_is_read_for_mariadb_and_mysql_only(): void
    {
        foreach (['mysql', 'mariadb'] as $connection) {
            $this->assertSame((string) getenv('DB_PREFIX'), config('database.connections.'.$connection.'.prefix'));
        }
        $this->assertSame('', config('database.connections.sqlite.prefix'), 'SQLite never: its file belongs to Kasmin alone');
        if (! self::mysql()) {
            $this->assertSame('', Tables::prefix());
        }
    }

    public function test_which_prefixes_are_valid(): void
    {
        foreach (['', 'kasmin_', 'k2_', '_k', 'camp', str_repeat('a', 20)] as $prefix) {
            $this->assertTrue(Tables::validPrefix($prefix), $prefix);
        }
        foreach (['Kasmin_', '2k_', 'kas-min_', 'kas min', "k'_", 'k`_', str_repeat('a', 21), 'k.'] as $prefix) {
            $this->assertFalse(Tables::validPrefix($prefix), $prefix);
        }
    }

    /** Review before 0.66: "$" also matched before a line break at the end – "kasmin_\n" passed and went into .env. */
    public function test_review_066_a_prefix_or_env_value_with_a_line_break_at_the_end_is_refused(): void
    {
        foreach (["kasmin_\n", "k_\r\n", "\n"] as $prefix) {
            $this->assertFalse(Tables::validPrefix($prefix), var_export($prefix, true));
        }
        $file = (string) tempnam(sys_get_temp_dir(), 'kasmin-env');
        file_put_contents($file, "APP_KEY=x\n");
        $env = new EnvFile($file);
        $this->assertFalse($env->set('DB_PREFIX', "kasmin_\n"));
        $this->assertSame("APP_KEY=x\n", file_get_contents($file), 'nothing written');
        @unlink($file);
    }

    public function test_a_table_is_own_by_prefix_and_name(): void
    {
        $this->assertTrue(Tables::isOwn('kasmin_people', 'kasmin_'));
        $this->assertTrue(Tables::isOwn('people', ''));
        $this->assertFalse(Tables::isOwn('kasmin_two_people', 'kasmin_'), 'the table of a second installation with the prefix kasmin_two_');
        $this->assertFalse(Tables::isOwn('kasmin_people', ''), 'another installation, seen from one without a prefix');
        $this->assertFalse(Tables::isOwn('people', 'kasmin_'));
        $this->assertFalse(Tables::isOwn('wp_posts', ''));
        $this->assertFalse(Tables::isOwn('kasmin_wp_posts', 'kasmin_'));
        $this->assertFalse(Tables::isOwn('kasmin_', 'kasmin_'));
    }

    public function test_foreign_tables_are_listed_and_left_alone(): void
    {
        DB::statement('CREATE TABLE '.DB::getQueryGrammar()->wrap('wp_posts').' (id INTEGER PRIMARY KEY, title VARCHAR(100))');
        DB::statement('CREATE TABLE '.DB::getQueryGrammar()->wrap('kasmin_two_people').' (id INTEGER PRIMARY KEY)');
        DB::statement('INSERT INTO '.DB::getQueryGrammar()->wrap('wp_posts')." (id, title) VALUES (1, 'Hello world')");
        $foreign = Tables::foreign();
        $this->assertContains('wp_posts', $foreign);
        $this->assertContains('kasmin_two_people', $foreign);
        $this->assertNotContains('people', Tables::foreign());
        $this->assertNotContains('wp_posts', Tables::own());

        $before = Tables::beforeInstallation(Tables::prefix().'new_');
        $this->assertContains('wp_posts', $before['foreign']);
        $this->assertSame([], $before['conflicting']);
        $this->assertSame([Tables::prefix()], $before['installations'], 'this installation, seen from a new prefix');

        // The system status counts only the tables of Kasmin.
        $this->assertSame(count(Tables::own()), count(Tables::inDatabase()) - 2);
        // dropOwn() drops every table of Kasmin and nothing else.
        Tables::dropOwn();
        $this->assertSame([], Tables::own());
        $this->assertSame(['kasmin_two_people', 'wp_posts'], Tables::inDatabase());
        $this->assertSame('Hello world', self::cell('SELECT title FROM '.DB::getQueryGrammar()->wrap('wp_posts'), 'title'));
        $this->artisan('migrate', ['--force' => true]);
    }

    public function test_the_conversion_to_innodb_looks_only_at_the_tables_of_kasmin(): void
    {
        if (! self::mysql()) {
            $this->markTestSkipped('Storage engines are a matter of MariaDB and MySQL.');
        }
        DB::statement('CREATE TABLE `shared_notes` (id INT PRIMARY KEY) ENGINE=MyISAM');
        $this->assertArrayNotHasKey('shared_notes', app(DatabaseEngine::class)->tablesNotInnoDb() ?? []);
        $this->assertNotContains('shared_notes', app(DatabaseEngine::class)->convert());
        $engine = self::cell("SELECT ENGINE AS e FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'shared_notes'", 'e');
        $this->assertSame('MyISAM', $engine, 'a table of another application keeps its engine');
    }

    public function test_long_index_names_are_shortened_and_short_ones_stay(): void
    {
        $short = 'people_family_id_foreign';
        $this->assertSame($short, ShortIndexNames::shorten($short));
        $sixtyFour = str_repeat('a', 64);
        $this->assertSame($sixtyFour, ShortIndexNames::shorten($sixtyFour));
        $long = 'kasmin_system_notification_user_system_notification_id_user_id_unique';
        $shortened = ShortIndexNames::shorten($long);
        $this->assertSame(64, strlen($shortened));
        $this->assertStringStartsWith(substr($long, 0, 55).'_', $shortened);
        $this->assertSame($shortened, ShortIndexNames::shorten($long), 'the same name every time: dropping by columns finds it');
        $this->assertInstanceOf(ShortIndexNames::class, app(Blueprint::class, ['connection' => DB::connection(), 'table' => 'people']));

        if (self::mysql()) {
            // Every name of an index or foreign key in the database fits into 64 characters, with or without prefix.
            $names = DB::select('SELECT DISTINCT INDEX_NAME AS n FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()');
            foreach ($names as $name) {
                $value = ((array) $name)['n'] ?? '';
                $this->assertLessThanOrEqual(64, strlen(is_string($value) ? $value : ''));
            }
        }
    }

    public function test_an_index_with_a_long_name_can_be_created_and_dropped_by_its_columns(): void
    {
        Schema::create('shared_notes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('a_rather_long_column_name_for_an_index');
            $table->unsignedBigInteger('another_rather_long_column_name');
            $table->unique(['a_rather_long_column_name_for_an_index', 'another_rather_long_column_name']);
        });
        $indexes = array_column(Schema::getIndexes('shared_notes'), 'name');
        $long = array_values(array_filter($indexes, fn (string $name) => str_contains($name, 'a_rather')));
        $this->assertCount(1, $long);
        $this->assertLessThanOrEqual(64, strlen($long[0]));
        Schema::table('shared_notes', fn (Blueprint $table) => $table->dropUnique(['a_rather_long_column_name_for_an_index', 'another_rather_long_column_name']));
        $this->assertSame([], array_values(array_filter(array_column(Schema::getIndexes('shared_notes'), 'name'), fn (string $name) => str_contains($name, 'a_rather'))));
        Schema::drop('shared_notes');
    }

    public function test_the_env_file_takes_a_new_variable_or_replaces_it(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'kasmin-env');
        file_put_contents($file, "APP_KEY=x\r\nDB_DATABASE=kasmin\r\n# DB_PREFIX=old\r\n");
        $env = new EnvFile($file);
        $this->assertTrue($env->set('DB_PREFIX', 'kasmin_'));
        $this->assertSame("APP_KEY=x\r\nDB_DATABASE=kasmin\r\n# DB_PREFIX=old\r\nDB_PREFIX=kasmin_\n", file_get_contents($file), 'a comment is no line of the variable');
        $this->assertTrue($env->set('DB_PREFIX', ''));
        $this->assertSame("APP_KEY=x\r\nDB_DATABASE=kasmin\r\n# DB_PREFIX=old\r\nDB_PREFIX=\n", file_get_contents($file));
        file_put_contents($file, "DB_PREFIX=a_\r\nX=1\r\nDB_PREFIX=b_\r\n");
        $this->assertTrue($env->set('DB_PREFIX', 'c_'));
        $this->assertSame("DB_PREFIX=c_\r\nX=1\r\n", file_get_contents($file), 'the first line is replaced, a second one removed');
        $this->assertFalse($env->set('DB_PREFIX', 'a b'), 'only plain values');
        @unlink($file);
    }
}

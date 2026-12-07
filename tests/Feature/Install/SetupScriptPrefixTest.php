<?php

namespace Tests\Feature\Install;

use App\Support\Schema\Tables;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * 96A / 83A in the set-up script installer/kasmin-setup.php: the prefix of the tables (form, --db-prefix, .env) and the note
 * on tables that are in the database already.
 */
class SetupScriptPrefixTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        if (! defined('KASMIN_SETUP_FUNCTIONS_ONLY')) {
            define('KASMIN_SETUP_FUNCTIONS_ONLY', true);
        }
        require_once base_path('installer/kasmin-setup.php');
        $this->dir = sys_get_temp_dir().'/kasmin-setup-prefix-'.Str::random(8);
        File::ensureDirectoryExists($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    /**
     * @param  array<string, string>  $more
     * @return array<string, string>
     */
    private static function db(array $more = []): array
    {
        return $more + ['driver' => 'mariadb', 'host' => 'localhost', 'port' => '3306', 'name' => 'web123_db1', 'user' => 'web123', 'password' => 'pw'];
    }

    public function test_the_script_accepts_the_same_prefixes_as_kasmin(): void
    {
        $this->assertSame('kasmin_', \KASMIN_DEFAULT_PREFIX);
        $this->assertSame(Tables::PROPOSED_PREFIX, \KASMIN_DEFAULT_PREFIX);
        $this->assertSame(Tables::MAX_PREFIX, \KASMIN_MAX_PREFIX);
        foreach (['', 'kasmin_', 'k2_', '_k', str_repeat('a', 20), 'Kasmin_', '2k_', 'k-_', "k'", 'a b', str_repeat('a', 21), "k_\n", "kasmin_\r\n"] as $prefix) {
            $this->assertSame(Tables::validPrefix($prefix), \ks_valid_prefix($prefix), var_export($prefix, true));
        }
        // Review before 0.66: a line break at the end passed both ("$" without D) and was written to .env in quotes.
        $this->assertFalse(\ks_valid_prefix("kasmin_\n"));
    }

    public function test_the_prefix_is_written_to_env_also_when_it_is_empty(): void
    {
        \ks_write_env($this->dir, self::db(['prefix' => 'kasmin_']), 'https://camp.example.org');
        $this->assertMatchesRegularExpression('/^DB_PREFIX=kasmin_$/m', (string) file_get_contents($this->dir.'/.env'));

        \ks_write_env($this->dir, self::db(['prefix' => '']), 'https://camp.example.org');
        $this->assertMatchesRegularExpression('/^DB_PREFIX=$/m', (string) file_get_contents($this->dir.'/.env'), 'given, so /install does not propose one');

        // The commented line of .env.example is replaced, not doubled.
        file_put_contents($this->dir.'/.env.example', "APP_KEY=\n# DB_PREFIX=\n");
        \ks_write_env($this->dir, self::db(['prefix' => 'camp_']), 'https://camp.example.org');
        $this->assertSame(1, preg_match_all('/DB_PREFIX=/', (string) file_get_contents($this->dir.'/.env')));
        $this->assertStringContainsString("\nDB_PREFIX=camp_\n", (string) file_get_contents($this->dir.'/.env'));

        try {
            \ks_write_env($this->dir, self::db(['prefix' => 'camp_; DROP']), 'https://camp.example.org');
            $this->fail('an invalid prefix must be refused');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('prefix of the tables', $e->getMessage());
        }
    }

    public function test_an_invalid_prefix_is_refused_before_anything_is_downloaded(): void
    {
        try {
            \ks_install('https://github.com/kasmin-org/kasmin/releases/download/v1.0.0/kasmin-v1.0.0.zip', null, $this->dir.'/target', self::db(['prefix' => 'Kasmin-']), 'https://camp.example.org');
            $this->fail('refused');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Der Präfix der Tabellen darf nur a–z', $e->getMessage());
        }
        $this->assertDirectoryDoesNotExist($this->dir.'/target');
    }

    public function test_the_note_on_tables_that_are_there_already(): void
    {
        $this->assertNull(\ks_tables_notice([], 'kasmin_', 'en'), 'an empty database needs no note');

        $note = (string) \ks_tables_notice(['wp_comments', 'wp_posts'], 'kasmin_', 'en');
        $this->assertStringContainsString('The database already contains 2 tables of other applications: wp_comments, wp_posts.', $note);
        $this->assertStringContainsString('Kasmin creates its own tables with the prefix kasmin_ and leaves these alone', $note);

        $note = (string) \ks_tables_notice(['wp_posts'], '', 'de');
        $this->assertStringContainsString('Die Datenbank enthält schon 1 Tabellen anderer Anwendungen: wp_posts.', $note);
        $this->assertStringContainsString('Empfohlen: der Präfix kasmin_', $note);

        $note = (string) \ks_tables_notice(['kasmin_people', 'wp_posts'], 'kasmin_', 'en');
        $this->assertStringContainsString('There are already 1 tables with the prefix kasmin_: kasmin_people', $note);
        $this->assertStringContainsString('choose another prefix', $note);

        $note = (string) \ks_tables_notice(['kasmin_migrations', 'kasmin_people'], 'kasmin_', 'en');
        $this->assertStringContainsString('There is an installation of Kasmin with the prefix kasmin_ in this database already', $note);
        $this->assertStringNotContainsString('other applications', $note);

        $note = (string) \ks_tables_notice(['migrations', 'people', 'system_meta'], '', 'en');
        $this->assertStringContainsString('There is an installation of Kasmin without a prefix in this database already', $note);
        $note = (string) \ks_tables_notice(['migrations', 'people', 'system_meta'], 'kasmin_', 'de');
        $this->assertStringContainsString('Die Datenbank enthält auch eine andere Installation von Kasmin (Präfix: kein Präfix). Sie bleibt unberührt.', $note);
        // Review before 0.66: the way back when that installation is the one meant.
        $this->assertStringContainsString('Wenn Sie diese Installation verwenden wollen, tragen Sie stattdessen ihren Präfix ein (leer für keinen).', $note);

        $many = array_map(fn (int $i) => 'wp_t'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), range(1, 20));
        $this->assertStringContainsString('wp_t15, …', (string) \ks_tables_notice($many, 'kasmin_', 'en'), 'at most 15 names');
    }

    public function test_the_tables_of_the_database_are_read_without_a_semicolon_trick(): void
    {
        try {
            \ks_database_tables(self::db(['host' => '127.0.0.1', 'name' => 'kasmin;host=203.0.113.66']), '127.0.0.1');
            $this->fail('refused');
        } catch (\PDOException $e) {
            $this->fail('a connection was tried: '.$e->getMessage());
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('semicolon', $e->getMessage());
        }
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        $config = (array) DB::connection()->getConfig();
        $value = fn (string $key): string => is_scalar($config[$key] ?? null) ? (string) $config[$key] : '';
        $db = ['driver' => 'mariadb', 'host' => $value('host'), 'port' => $value('port'), 'name' => $value('database'), 'user' => $value('username'), 'password' => $value('password')];
        DB::statement('CREATE TABLE IF NOT EXISTS `wp_setup_test` (id INT PRIMARY KEY)');
        try {
            $tables = \ks_database_tables($db);
            $this->assertContains('wp_setup_test', $tables);
            $this->assertSame($tables, array_values(array_unique($tables)));
        } finally {
            DB::statement('DROP TABLE IF EXISTS `wp_setup_test`');
        }
    }

    public function test_the_web_page_asks_for_the_prefix_and_shows_the_note_before_it_installs(): void
    {
        $script = (string) file_get_contents(base_path('installer/kasmin-setup.php'));
        $web = substr($script, (int) strpos($script, '// Web'));
        $this->assertStringContainsString('<input id="db_prefix" name="db_prefix" value="<?= $h($db[\'prefix\']) ?>"', $web);
        $this->assertStringContainsString('data-tables-notice', $web);
        $this->assertStringContainsString('name="tables_ack"', $web);
        // N2: the note is part of step 2 ("Check and continue"): nothing is downloaded or unpacked until it was seen (the second click).
        $notice = (int) strpos($web, 'throw new KasminTablesNotice($notice, $ack);');
        $this->assertGreaterThan(0, $notice);
        $this->assertLessThan((int) strpos($web, "header('Location: ?step=3', true, 303);"), $notice);
        $this->assertLessThan((int) strpos($web, '$job = ks_job_new('), $notice);
        $this->assertStringContainsString("'prefix' => trim((string) (\$post['db_prefix'] ?? KASMIN_DEFAULT_PREFIX))", $script);
        // The command line: --db-prefix, kasmin_ when it is left out, and the note.
        $cli = substr($script, (int) strpos($script, '// Command line'), (int) strpos($script, '// Web') - (int) strpos($script, '// Command line'));
        $this->assertStringContainsString("'db-prefix:'", $cli);
        $this->assertStringContainsString("'prefix' => (string) (\$o['db-prefix'] ?? KASMIN_DEFAULT_PREFIX)", $cli);
        $this->assertStringContainsString('ks_tables_notice(ks_database_tables($db), $db[\'prefix\'], \'en\')', $cli);
    }
}

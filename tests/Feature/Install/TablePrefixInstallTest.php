<?php

namespace Tests\Feature\Install;

use App\Support\Install\TablePrefix;
use App\Support\Schema\Tables;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/**
 * 96A: the prefix of the tables in /install and kasmin:install; 83A: the note on tables that are in the database already.
 */
class TablePrefixInstallTest extends TestCase
{
    use OpensWizardSteps;

    private string $connection;

    private string $prefix;

    private ?string $dir = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $connection = config('database.default');
        $this->connection = is_string($connection) ? $connection : '';
        $this->prefix = Tables::prefix();
        Schema::dropAllTables();
    }

    protected function tearDown(): void
    {
        TablePrefix::$environmentUsing = null;
        config(['database.connections.'.$this->connection.'.prefix' => $this->prefix]);
        DB::purge($this->connection);
        Schema::dropAllTables();
        RefreshDatabaseState::$migrated = false; // other tests use RefreshDatabase: make it migrate again
        if ($this->dir !== null) {
            @unlink($this->dir.'/.env');
            @rmdir($this->dir);
        }
        parent::tearDown();
    }

    /**
     * @param  array<string, string>  $more
     * @return array<string, string>
     */
    private function form(array $more = []): array
    {
        return ['token' => self::INSTALL_TOKEN, 'organisation' => 'Example Camp Association', 'locale' => 'en', 'defaults' => 'en',
            'admin_name' => 'Alex Example', 'admin_email' => 'admin@example.org', 'disclaimer' => '1'] + $more;
    }

    private function install(): PendingCommand
    {
        $command = $this->artisan('kasmin:install', ['--organisation' => 'Example', '--admin-name' => 'Alex Example', '--admin-email' => 'admin@example.org',
            '--template' => 'camp', '--locale' => 'en', '--defaults' => 'en', '--no-mail' => true, '--accept-disclaimer' => true, '--no-interaction' => true]);
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command;
    }

    private function foreignTable(string $name): void
    {
        DB::statement('CREATE TABLE '.DB::getQueryGrammar()->wrap($name).' (id INTEGER PRIMARY KEY)');
    }

    private static function mysql(): bool
    {
        return TablePrefix::usesPrefix();
    }

    public function test_tables_of_other_applications_are_named_before_the_installation_and_left_alone(): void
    {
        $this->foreignTable('wp_posts');
        $this->foreignTable('wp_users');
        $page = $this->wizardStep(7)->assertOk()
            ->assertSeeHtml('data-tables-foreign')
            ->assertSee('The database already contains 2 tables of other applications: wp_posts, wp_users.');
        if (! self::mysql()) {
            $page->assertDontSee('recommended: the prefix')->assertDontSee('with the prefix'); // SQLite takes none
        } else {
            $page->assertSee($this->prefix === '' && ! TablePrefix::choosable() ? 'recommended: the prefix kasmin_' : 'Kasmin creates its own tables with the prefix');
        }

        $this->post('/install', $this->form())->assertOk()->assertSee('Kasmin is installed');
        $this->assertContains('wp_posts', Tables::foreign());
        $this->assertContains('wp_users', Tables::foreign());
        $this->assertContains('people', Tables::own());
    }

    public function test_a_table_that_kasmin_is_about_to_create_stops_the_installation_before_anything_happens(): void
    {
        $this->foreignTable($this->prefix.'people'); // left over from an installation that stopped half way
        $this->wizardStep(7)->assertOk()->assertSeeHtml('data-tables-conflicting');
        $this->post('/install', $this->form())->assertSessionHasErrors('database');
        $this->assertFalse(Schema::hasTable('migrations'), 'nothing was installed');
        $this->assertSame([$this->prefix.'people'], Tables::inDatabase());

        $this->install()->expectsOutputToContain('The installation would stop at the first of them')
            ->assertFailed();
        $this->assertFalse(Schema::hasTable('migrations'));
    }

    public function test_kasmin_install_names_the_tables_of_other_applications(): void
    {
        $this->foreignTable('wp_posts');
        $this->install()->expectsOutputToContain('The database already contains 1 tables of other applications: wp_posts.')
            ->assertSuccessful();
        $this->assertContains('wp_posts', Tables::foreign());
    }

    public function test_a_prefix_that_is_set_is_shown_and_cannot_be_changed(): void
    {
        if (! self::mysql()) {
            $this->get('/install?lang=en&token='.self::INSTALL_TOKEN)->assertOk()->assertDontSeeHtml('data-db-prefix');
            $this->assertFalse(TablePrefix::choosable(), 'SQLite never takes a prefix');

            return;
        }
        TablePrefix::$environmentUsing = fn () => $this->prefix; // DB_PREFIX in .env (the set-up script wrote it)
        $this->wizardStep(7)->assertOk() // N2: the prefix is in the last step
            ->assertSeeHtml('data-db-prefix-given')->assertDontSeeHtml('name="db_prefix"')
            ->assertSee($this->prefix === '' ? 'no prefix' : $this->prefix);
        // N10 (20): a prefix the set-up script wrote is not shown again (it was chosen in its step 2).
        $_ENV['KASMIN_SETUP'] = 'script';
        try {
            $this->get('/install?step=7&lang=en')->assertOk()->assertDontSeeHtml('data-db-prefix-given')->assertDontSeeHtml('name="db_prefix"');
        } finally {
            unset($_ENV['KASMIN_SETUP']);
        }
        // A prefix sent anyway (a changed form) does not count.
        $this->post('/install', $this->form(['db_prefix' => 'other_']))->assertOk();
        $this->assertContains('people', Tables::own());
        $this->assertNotContains('other_people', Tables::inDatabase());
    }

    public function test_where_nobody_set_the_prefix_install_proposes_kasmin_and_writes_the_chosen_one_to_env(): void
    {
        if (! self::mysql()) {
            $this->markTestSkipped('The prefix is for MariaDB and MySQL.');
        }
        $this->dir = sys_get_temp_dir().'/kasmin-prefix-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
        file_put_contents($this->dir.'/.env', "APP_KEY=base64:x\nDB_CONNECTION=mariadb\n");
        $this->app->useEnvironmentPath($this->dir);
        TablePrefix::$environmentUsing = fn () => null; // no DB_PREFIX anywhere: a .env written by hand

        $this->assertTrue(TablePrefix::choosable());
        $this->wizardStep(7)->assertOk() // N2: the prefix is in the last step
            ->assertSeeHtml('name="db_prefix"')->assertSeeHtml('value="kasmin_"');

        $this->post('/install', $this->form(['db_prefix' => 'Bad-Prefix']))->assertSessionHasErrors('db_prefix');
        $this->assertSame([], Tables::inDatabase());

        $this->post('/install', $this->form(['db_prefix' => 'camp_']))->assertOk()->assertSee('Kasmin is installed');
        $this->assertStringContainsString("\nDB_PREFIX=camp_\n", (string) file_get_contents($this->dir.'/.env'));
        $this->assertContains('camp_people', Tables::inDatabase());
        $this->assertContains('camp_migrations', Tables::inDatabase());
        $this->assertSame('camp_', Tables::prefix());
    }

    /**
     * Review before 0.66: the container installs by itself only into a database without another installation of Kasmin
     * and without tables in the way – otherwise an installation from before 0.66 (no prefix) that got DB_PREFIX with a newer
     * compose.yaml would start empty next to its data.
     */
    public function test_review_066_the_container_does_not_install_by_itself_next_to_another_installation(): void
    {
        putenv('KASMIN_ORGANISATION=Example Camp');
        putenv('KASMIN_ADMIN_EMAIL=admin@example.org');
        try {
            // The installation of before: its table of the migrations and system_meta with another prefix in front.
            $this->foreignTable('old_migrations');
            $this->foreignTable('old_system_meta');
            $command = $this->artisan('kasmin:container:setup');
            $this->assertInstanceOf(PendingCommand::class, $command);
            $command->expectsOutputToContain('This database also holds another installation of Kasmin (prefix: old_)')
                ->expectsOutputToContain('Not installed by itself')->assertSuccessful()->run();
            $this->assertFalse(Schema::hasTable('migrations'), 'nothing was installed');
            $this->assertFalse(Schema::hasTable('people'));

            // A table in the way: named, nothing installed (before, the installation stopped half way and the container with it).
            Schema::dropAllTables();
            $this->foreignTable($this->prefix.'people');
            $command = $this->artisan('kasmin:container:setup');
            $this->assertInstanceOf(PendingCommand::class, $command);
            $command->expectsOutputToContain('The installation would stop at the first of them')->assertSuccessful()->run();
            $this->assertFalse(Schema::hasTable('migrations'));
        } finally {
            putenv('KASMIN_ORGANISATION');
            putenv('KASMIN_ADMIN_EMAIL');
        }
    }
}

<?php

namespace Tests\Feature\Schema;

use App\Models\Person;
use App\Models\Role;
use App\Support\Backup\BackupCrypt;
use App\Support\Backup\Backups;
use App\Support\Backup\DatabaseBackup;
use App\Support\Backup\DatabaseRestore;
use App\Support\Install\Defaults;
use App\Support\Schema\Tables;
use Illuminate\Http\UploadedFile;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * A backup is brought back in the browser, without phpMyAdmin or a shell (no-shell rule, N07).
 */
class DatabaseRestoreTest extends TestCase
{
    private bool $touched = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (! DatabaseRestore::available()) {
            $this->markTestSkipped('Restoring in the browser is for MySQL and MariaDB.');
        }
        // Restoring drops all tables, so there is no transaction around these tests: a fresh database before and after.
        Artisan::call('migrate:fresh', ['--force' => true]);
        $this->touched = true;
        Storage::fake('local');
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
    }

    protected function tearDown(): void
    {
        if ($this->touched) {
            Artisan::call('migrate:fresh', ['--force' => true]);
        }
        parent::tearDown();
    }

    private function admin(): Person
    {
        $person = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);

        return self::loginAddress($person->id, 'admin@example.org');
    }

    public function test_statements_with_line_breaks_quotes_and_semicolons_are_split_correctly(): void
    {
        $name = "Nüß'\"; DROP TABLE people; -- \\ \n zweite Zeile;\n😀";
        $person = Person::factory()->create(['first_name' => $name]);
        $file = app(DatabaseBackup::class)->create('test');
        $restore = app(DatabaseRestore::class);
        $info = $restore->inspect($file);
        $this->assertGreaterThan(50, $info['statements']);
        $inserts = array_filter(iterator_to_array($restore->statements($file), false), fn (string $s) => str_starts_with($s, 'INSERT INTO `'.Tables::prefix().'people`'));
        $this->assertCount(Person::query()->count(), $inserts);

        Person::query()->whereKey($person->id)->update(['first_name' => 'changed']);
        Schema::create('left_over', fn ($table) => $table->id());
        $before = $restore->restore($file);
        $this->assertSame($name, Person::query()->findOrFail($person->id)->first_name);
        // 96A: a table that is not one of Kasmin's stays (it belongs to another application of a shared database).
        $this->assertTrue(Schema::hasTable('left_over'), 'a table that is not one of Kasmin\'s is never dropped');
        Schema::drop('left_over');
        $this->assertStringContainsString('before-restore', $before);
        $this->assertSame(1, (int) DB::selectOne('SELECT @@FOREIGN_KEY_CHECKS AS c')->c);
    }

    public function test_files_that_are_no_complete_backup_change_nothing(): void
    {
        Person::factory()->create(['first_name' => 'Stays']);
        $restore = app(DatabaseRestore::class);
        $bad = (string) tempnam(sys_get_temp_dir(), 'bad');
        foreach (["-- something else\nDROP TABLE people;\n", "-- Kasmin database backup (mariadb), 2027-01-01T00:00:00+00:00\nDROP TABLE IF EXISTS `people`;\n", "-- Kasmin database backup (sqlite), 2027-01-01\n".DatabaseBackup::END."\n"] as $content) {
            file_put_contents($bad, gzencode($content));
            try {
                $restore->restore($bad);
                $this->fail('must be refused');
            } catch (RuntimeException) {
            }
            $this->assertTrue(Person::query()->where('first_name', 'Stays')->exists());
        }
        unlink($bad);
    }

    public function test_a_backup_with_a_statement_kasmin_does_not_write_changes_nothing(): void
    {
        Person::factory()->create(['first_name' => 'Stays']);
        $restore = app(DatabaseRestore::class);
        $file = app(DatabaseBackup::class)->create('test');
        $restore->check($file); // a real backup of this server passes
        $lines = explode("\n", (string) gzdecode((string) file_get_contents($file)));
        $bad = (string) tempnam(sys_get_temp_dir(), 'bad');
        foreach (["GRANT ALL PRIVILEGES ON *.* TO 'kasmin'@'%';", 'CREATE TRIGGER `t` BEFORE INSERT ON `people` FOR EACH ROW SET NEW.first_name = 1;',
            "SELECT 'x' INTO OUTFILE '/tmp/kasmin-restore-test.txt';", "INSERT INTO `people` (`first_name`) VALUES (LOAD_FILE('/etc/passwd'));"] as $statement) {
            // Hidden in the middle of a complete backup: after the first table.
            $prepared = $lines;
            array_splice($prepared, 6, 0, [$statement]);
            file_put_contents($bad, gzencode(implode("\n", $prepared)));
            try {
                $restore->restore($bad);
                $this->fail('must be refused: '.$statement);
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('is not one Kasmin writes. Nothing was changed.', $e->getMessage());
            }
            $this->assertTrue(Person::query()->where('first_name', 'Stays')->exists());
        }
        unlink($bad);
        $this->assertFalse(collect(app(Backups::class)->all())->contains(fn (array $b) => str_contains($b['name'], 'before-restore')), 'refused before anything was done');
    }

    public function test_an_administrator_restores_in_the_browser_and_has_to_log_in_again(): void
    {
        $admin = $this->admin();
        $session = ['two_factor_passed' => true];
        $this->actingAs($admin)->withSession($session)->post(route('admin.backups.create'))->assertRedirect();
        $name = app(Backups::class)->all()[0]['name'];
        Person::factory()->create(['first_name' => 'Later']);

        $this->actingAs($admin)->withSession($session)->get('/admin/backups')->assertOk()->assertSee('Restore a backup')->assertSeeHtml('data-restore');
        $this->actingAs($admin)->withSession($session)->post(route('admin.backups.restore'), ['name' => $name, 'confirm' => 'yes'])->assertSessionHasErrors('confirm');
        $this->assertTrue(Person::query()->where('first_name', 'Later')->exists());

        $this->actingAs($admin)->withSession($session)->post(route('admin.backups.restore'), ['name' => $name, 'confirm' => 'restore'])->assertRedirect(route('login'));
        $this->assertFalse(Person::query()->where('first_name', 'Later')->exists());
        $this->assertGuest();
        $this->assertTrue(collect(app(Backups::class)->all())->contains(fn (array $b) => str_contains($b['name'], 'before-restore')), 'the state before is kept');
        $this->assertDatabaseHas('audit_events', ['action' => 'backup.restored']);
    }

    public function test_an_encrypted_upload_is_restored_and_other_roles_are_refused(): void
    {
        $admin = $this->admin();
        $marker = Person::factory()->create(['first_name' => 'Marker']);
        $file = app(DatabaseBackup::class)->create('test');
        $encrypted = BackupCrypt::encrypt((string) file_get_contents($file), 'correct horse battery');
        $marker->update(['first_name' => 'changed']);
        $session = ['two_factor_passed' => true];

        $board = Person::factory()->create();
        $board->roleAssignments()->create(['role_id' => Role::query()->where('key', 'board')->value('id')]);
        $other = self::loginAddress($board->id, 'board@example.org');
        $upload = fn () => UploadedFile::fake()->createWithContent('backup.sql.gz.enc', $encrypted);
        $this->actingAs($other)->withSession($session)->post(route('admin.backups.restore'), ['file' => $upload(), 'passphrase' => 'correct horse battery', 'confirm' => 'restore'])->assertForbidden();

        $this->actingAs($admin)->withSession($session)->post(route('admin.backups.restore'), ['file' => $upload(), 'passphrase' => 'wrong', 'confirm' => 'restore'])->assertRedirect();
        $this->assertSame('changed', $marker->refresh()->first_name);
        $this->actingAs($admin)->withSession($session)->post(route('admin.backups.restore'), ['file' => $upload(), 'passphrase' => 'correct horse battery', 'confirm' => 'restore'])->assertRedirect(route('login'));
        $this->assertSame('Marker', Person::query()->findOrFail($marker->id)->first_name);
    }

    /** A login link in a TIMESTAMP column, as before package 11, written by a session in $zone; returns its id. */
    private function legacyToken(string $zone, string $expires): int
    {
        DB::statement('alter table '.DB::getQueryGrammar()->wrapTable('login_tokens').' modify `expires_at` timestamp not null');
        DB::statement('set time_zone = '.DB::getPdo()->quote($zone));
        try {
            return DB::table('login_tokens')->insertGetId(['person_id' => Person::factory()->create()->id, 'token_hash' => hash('sha256', $expires), 'purpose' => 'login', 'expires_at' => $expires]);
        } finally {
            DB::statement("set time_zone = '+00:00'");
        }
    }

    /**
     * The value of the column as a session in $zone reads it (the update to UTC reads TIMESTAMP in the zone of the server).
     *
     * @phpstan-impure
     */
    private function readIn(string $zone, int $id): string
    {
        DB::statement('set time_zone = '.DB::getPdo()->quote($zone));
        try {
            $value = DB::table('login_tokens')->where('id', $id)->value('expires_at');

            return is_scalar($value) ? substr((string) $value, 0, 19) : '';
        } finally {
            DB::statement("set time_zone = '+00:00'");
        }
    }

    /** A restore on a server whose connections get the time zone +03:00 when they set none. */
    private function restoreOnServerIn(string $zone): DatabaseRestore
    {
        return new class(app(DatabaseBackup::class), $zone) extends DatabaseRestore
        {
            public function __construct(DatabaseBackup $backup, private readonly string $zone)
            {
                parent::__construct($backup);
            }

            protected function serverTimeZone(): string
            {
                return $this->zone;
            }
        };
    }

    public function test_a_backup_of_a_version_before_0_64_keeps_its_times_on_a_server_in_another_time_zone(): void
    {
        // Kasmin 0.63 on a server in +03:00: its connections wrote and read the local time 12:00 of the settings in that zone,
        // its backup has 12:00 in the TIMESTAMP column and the local time of the settings (+02:00) in its first line.
        $id = $this->legacyToken('+03:00', '2027-08-01 12:00:00');
        DB::statement("set time_zone = '+03:00'");
        $file = app(DatabaseBackup::class)->create('old');
        DB::statement("set time_zone = '+00:00'");
        $text = str_replace("SET time_zone='+00:00';\n", '', (string) gzdecode((string) file_get_contents($file)));
        $text = (string) preg_replace('/^(-- Kasmin database backup \(\w+\), \S+)\+00:00/', '$1+02:00', $text);
        file_put_contents($file, gzencode($text));
        $this->assertStringContainsString("'2027-08-01 12:00:00'", $text);
        DB::table('login_tokens')->where('id', $id)->update(['expires_at' => '2030-01-01 00:00:00']);

        $this->restoreOnServerIn('+03:00')->restore($file);

        $this->assertSame('2027-08-01 12:00:00', $this->readIn('+03:00', $id), 'the update to UTC reads the local time of before, not 15:00');
        $this->assertSame(['z' => '+00:00'], (array) DB::selectOne('select @@session.time_zone as z'), 'the connection works in UTC again');
    }

    public function test_a_backup_with_timestamp_columns_keeps_its_times_in_any_session(): void
    {
        // Made by 0.64 or later before the change to UTC ran (the backup of kasmin:upgrade): read in UTC.
        $id = $this->legacyToken('+00:00', '2027-08-01 10:00:00');
        $file = app(DatabaseBackup::class)->create('before-upgrade');
        $restore = $this->restoreOnServerIn('+03:00');
        $this->assertTrue(DatabaseRestore::writtenInUtc($restore->inspect($file)['made_at']));
        $statements = iterator_to_array($restore->statements($file), false);
        $this->assertContains("SET time_zone='+00:00';", $statements);

        // Restored with mysql or phpMyAdmin on a server in +03:00 (the backup says in which zone it was read) …
        DB::table('login_tokens')->where('id', $id)->update(['expires_at' => '2030-01-01 00:00:00']);
        DB::statement("set time_zone = '+03:00'");
        foreach ($statements as $statement) {
            DB::getPdo()->exec($statement);
        }
        DB::statement("set time_zone = '+00:00'");
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        $this->assertSame('2027-08-01 10:00:00', $this->readIn('+00:00', $id));

        // … and in the browser.
        DB::table('login_tokens')->where('id', $id)->update(['expires_at' => '2030-01-01 00:00:00']);
        $restore->restore($file);
        $this->assertSame('2027-08-01 10:00:00', $this->readIn('+00:00', $id));

        // After the change to UTC there is no TIMESTAMP column, and nothing to say.
        DB::statement('alter table '.DB::getQueryGrammar()->wrapTable('login_tokens').' modify `expires_at` datetime not null');
        $this->assertNotContains("SET time_zone='+00:00';", iterator_to_array($restore->statements(app(DatabaseBackup::class)->create('after')), false));
    }
}

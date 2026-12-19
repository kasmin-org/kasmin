<?php

namespace Tests\Feature\Schema;

use App\Models\Person;
use App\Models\Role;
use App\Support\Backup\BackupCrypt;
use App\Support\Backup\Backups;
use App\Support\Backup\DatabaseBackup;
use App\Support\Backup\DatabaseRestore;
use App\Support\Install\Defaults;
use App\Support\Schema\SchemaGuard;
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

    public function test_a_backup_of_a_version_before_0_66_is_refused_and_changes_nothing(): void
    {
        $admin = $this->admin();
        $file = app(DatabaseBackup::class)->create('old');
        // What tells such a backup: the first migration of those versions among the rows of its table of the migrations.
        $lines = explode("\n", (string) gzdecode((string) file_get_contents($file)));
        $row = 'INSERT INTO `'.Tables::prefix()."migrations` (`id`,`migration`,`batch`) VALUES ('999','".SchemaGuard::FIRST_MIGRATION_BEFORE."','1');";
        array_splice($lines, (int) array_search(DatabaseBackup::END, $lines, true), 0, [$row]);
        Person::factory()->create(['first_name' => 'Stays']);
        // Also without the line of the prefix, which versions before 0.66 did not write.
        foreach ([$lines, array_values(array_filter($lines, fn (string $l) => ! str_starts_with($l, '-- Table prefix:')))] as $old) {
            file_put_contents($file, gzencode(implode("\n", $old)));
            try {
                app(DatabaseRestore::class)->restore($file);
                $this->fail('a backup of a version before 0.66 must be refused');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('made by a version of Kasmin before 0.66.0', $e->getMessage());
                $this->assertStringContainsString('Nothing was changed.', $e->getMessage());
            }
        }
        $name = basename($file);
        $this->actingAs($admin)->withSession(['two_factor_passed' => true])->post(route('admin.backups.restore'), ['name' => $name, 'confirm' => 'restore'])->assertRedirect();
        $this->assertAuthenticatedAs($admin);
        $this->assertTrue(Person::query()->where('first_name', 'Stays')->exists());
        $this->assertFalse(collect(app(Backups::class)->all())->contains(fn (array $b) => str_contains($b['name'], 'before-restore')), 'refused before anything was done');
    }
}

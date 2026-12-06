<?php

namespace Tests\Feature\Schema;

use App\Models\Person;
use App\Models\Role;
use App\Support\Backup\Backups;
use App\Support\Backup\DatabaseBackup;
use App\Support\Backup\DatabaseRestore;
use App\Support\Install\Defaults;
use App\Support\Schema\Tables;
use App\Support\System\SystemStatus;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * 96A: backups and restores in a database shared with other applications touch only the tables of Kasmin – with the prefix
 * of the tables (the CI runs the suite with DB_PREFIX=kasmin_ as well) and without one (only the tables Kasmin knows).
 * MariaDB and MySQL: restoring in the browser is for them.
 */
class SharedDatabaseBackupTest extends TestCase
{
    private bool $touched = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (! DatabaseRestore::available()) {
            $this->markTestSkipped('Restoring in the browser is for MySQL and MariaDB.');
        }
        Artisan::call('migrate:fresh', ['--force' => true]);
        $this->touched = true;
        Storage::fake('local');
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        // Another application in the same database: WordPress-like tables, one with a name close to Kasmin's.
        DB::statement('CREATE TABLE `wp_posts` (id INT PRIMARY KEY, title VARCHAR(100)) ENGINE=InnoDB');
        DB::statement('CREATE TABLE `wp_users` (id INT PRIMARY KEY, user_pass VARCHAR(100)) ENGINE=InnoDB');
        DB::statement("INSERT INTO `wp_posts` VALUES (1, 'Summer is coming')");
        DB::statement("INSERT INTO `wp_users` VALUES (1, 'secret-hash-of-the-website')");
    }

    protected function tearDown(): void
    {
        if ($this->touched) {
            Artisan::call('migrate:fresh', ['--force' => true]); // drops the tables of the other application too
        }
        parent::tearDown();
    }

    /** The value of a column of the first row of a raw query, as text ('' without one). */
    private static function cell(string $sql, string $column): string
    {
        $row = (array) (DB::selectOne($sql) ?? []);
        $value = $row[$column] ?? null;

        return is_scalar($value) ? (string) $value : '';
    }

    private function foreignTitle(): ?string
    {
        $title = self::cell('SELECT title FROM `wp_posts` WHERE id = 1', 'title');

        return $title === '' ? null : $title;
    }

    public function test_a_backup_holds_only_the_tables_of_kasmin(): void
    {
        $file = app(DatabaseBackup::class)->create('test');
        $sql = (string) gzdecode((string) file_get_contents($file));
        $this->assertStringNotContainsString('wp_posts', $sql);
        $this->assertStringNotContainsString('secret-hash-of-the-website', $sql, 'the passwords of the other application never land in a backup of Kasmin');
        $this->assertStringContainsString('-- Table prefix: '.(Tables::prefix() === '' ? '(none)' : Tables::prefix())."\n", $sql);
        foreach (Tables::own() as $table) {
            $this->assertStringContainsString('CREATE TABLE `'.Tables::prefix().$table.'`', $sql);
        }
        $info = app(DatabaseRestore::class)->inspect($file);
        $this->assertSame([], $info['skipped']);
        $this->assertContains(Tables::prefix().'people', $info['tables']);
    }

    public function test_a_restore_replaces_the_tables_of_kasmin_and_leaves_the_others_alone(): void
    {
        $person = Person::factory()->create(['first_name' => 'Before']);
        $file = app(DatabaseBackup::class)->create('test');
        // Later: Kasmin and the other application both change.
        $person->update(['first_name' => 'After']);
        DB::statement("UPDATE `wp_posts` SET title = 'Published on Tuesday' WHERE id = 1");
        DB::statement('CREATE TABLE `wp_comments` (id INT PRIMARY KEY) ENGINE=InnoDB');

        $restore = app(DatabaseRestore::class);
        $restore->restore($file);

        $this->assertSame('Before', Person::query()->findOrFail($person->id)->first_name, 'Kasmin is back as in the backup');
        $this->assertSame('Published on Tuesday', $this->foreignTitle(), 'the other application keeps its state');
        $this->assertContains('wp_comments', Tables::foreign(), 'a table of the other application the backup does not know stays');
        $this->assertContains('wp_users', Tables::foreign());
        $this->assertSame([], $restore->skipped);
        $this->assertSame(1, (int) self::cell('SELECT @@FOREIGN_KEY_CHECKS AS c', 'c'));
    }

    public function test_tables_of_other_applications_in_an_old_backup_are_left_out_and_named(): void
    {
        $file = app(DatabaseBackup::class)->create('test');
        // A backup of a version before 0.66 (SHOW TABLES): it holds the tables of the other application as well.
        $lines = explode("\n", (string) gzdecode((string) file_get_contents($file)));
        array_splice($lines, 6, 0, [
            'DROP TABLE IF EXISTS `wp_posts`;',
            'CREATE TABLE `wp_posts` (`id` int(11) NOT NULL, `title` varchar(100) DEFAULT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;',
            "INSERT INTO `wp_posts` (`id`,`title`) VALUES ('1','Old post of the backup');",
        ]);
        $old = (string) tempnam(sys_get_temp_dir(), 'old');
        file_put_contents($old, gzencode(implode("\n", $lines)));
        DB::statement("UPDATE `wp_posts` SET title = 'Current post' WHERE id = 1");

        $restore = app(DatabaseRestore::class);
        $this->assertSame(['wp_posts'], $restore->inspect($old)['skipped']);
        $restore->restore($old);
        unlink($old);
        $this->assertSame('Current post', $this->foreignTitle(), 'never replaced by the backup');
        $this->assertSame(['wp_posts'], $restore->skipped);
    }

    public function test_the_administrator_is_told_which_tables_were_left_out(): void
    {
        $admin = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $admin = self::loginAddress($admin->id, 'admin@example.org');
        $session = ['two_factor_passed' => true];
        $this->actingAs($admin)->withSession($session)->get('/admin/backups')->assertOk()
            ->assertSee('Only the tables of Kasmin are replaced: tables of other applications in the same database stay as they are.');

        $file = app(DatabaseBackup::class)->create('daily');
        $lines = explode("\n", (string) gzdecode((string) file_get_contents($file)));
        array_splice($lines, 6, 0, ['DROP TABLE IF EXISTS `wp_users`;', 'CREATE TABLE `wp_users` (`id` int(11) NOT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB;']);
        file_put_contents($file, gzencode(implode("\n", $lines)));
        $backup = collect(app(Backups::class)->all())->first(fn (array $b) => str_contains($b['name'], 'daily'));
        $this->assertNotNull($backup);
        $name = $backup['name'];

        $this->actingAs($admin)->withSession($session)->post(route('admin.backups.restore'), ['name' => $name, 'confirm' => 'restore'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', fn (string $status) => str_contains($status, 'they were left out and not changed: wp_users.'));
        $this->assertSame('secret-hash-of-the-website', self::cell('SELECT user_pass FROM `wp_users`', 'user_pass'));
    }

    public function test_a_backup_with_another_prefix_is_refused_and_changes_nothing(): void
    {
        Person::factory()->create(['first_name' => 'Stays']);
        $file = app(DatabaseBackup::class)->create('test');
        $prefix = Tables::prefix();
        $other = $prefix === '' ? 'camp_' : 'camp_'.$prefix;
        // The same backup, but every table of Kasmin with another prefix in front.
        $sql = (string) preg_replace_callback('/`('.preg_quote($prefix, '/').'([a-z0-9_]+))`/', fn (array $m) => Tables::isOwn($m[1]) ? '`'.$other.$m[2].'`' : $m[0], (string) gzdecode((string) file_get_contents($file)));
        $sql = str_replace('-- Table prefix: '.($prefix === '' ? '(none)' : $prefix), '-- Table prefix: '.$other, $sql);
        $foreign = (string) tempnam(sys_get_temp_dir(), 'other');
        file_put_contents($foreign, gzencode($sql));
        try {
            app(DatabaseRestore::class)->restore($foreign);
            $this->fail('a backup of another prefix must be refused');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('another prefix of the tables ('.$other.')', $e->getMessage());
            $this->assertStringContainsString('Nothing was changed.', $e->getMessage());
        } finally {
            unlink($foreign);
        }
        $this->assertTrue(Person::query()->where('first_name', 'Stays')->exists());
        $this->assertSame('Summer is coming', $this->foreignTitle());
        $this->assertNotContains($other.'people', Tables::inDatabase());
    }

    /**
     * Review before 0.66: a prepared backup whose table of Kasmin has a foreign key to a table of the other application (or
     * of another database) is refused before anything changes – Kasmin never writes one.
     */
    public function test_review_066_a_foreign_key_to_a_table_of_another_application_is_refused(): void
    {
        Person::factory()->create(['first_name' => 'Stays']);
        $file = app(DatabaseBackup::class)->create('test');
        $sql = (string) gzdecode((string) file_get_contents($file));
        $people = 'CREATE TABLE `'.Tables::prefix().'people` (';
        $start = strpos($sql, $people);
        $this->assertNotFalse($start);
        $end = strpos($sql, ') ENGINE=', $start);
        $this->assertNotFalse($end);
        foreach (['`wp_users`' => 'wp_users', '`mysql`.`user`' => 'mysql`.`user'] as $target => $named) {
            $prepared = substr($sql, 0, $end).",\n  CONSTRAINT `evil_fk` FOREIGN KEY (`id`) REFERENCES {$target} (`id`) ON DELETE CASCADE\n".substr($sql, $end);
            $path = (string) tempnam(sys_get_temp_dir(), 'fk');
            file_put_contents($path, gzencode($prepared));
            try {
                app(DatabaseRestore::class)->restore($path);
                $this->fail('a foreign key to '.$target.' must be refused');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('refers to the table '.$named.', which is not one of Kasmin', $e->getMessage());
                $this->assertStringContainsString('Nothing was changed.', $e->getMessage());
            } finally {
                unlink($path);
            }
        }
        $this->assertTrue(Person::query()->where('first_name', 'Stays')->exists());
        $this->assertSame([], array_values(array_filter(app(Backups::class)->all(), fn (array $b) => str_contains($b['name'], 'before-restore'))), 'checked before the backup of the state before');

        // Foreign keys between the tables of Kasmin are fine, and a text that only mentions REFERENCES does not count.
        $this->assertSame(['`'.Tables::prefix().'people`'], DatabaseRestore::references("CREATE TABLE `x` (`a` int COMMENT 'REFERENCES `wp_users`', CONSTRAINT `f` FOREIGN KEY (`a`) REFERENCES `".Tables::prefix().'people` (`id`)) ENGINE=InnoDB;'));
        $this->assertSame(['`db`.`t`'], DatabaseRestore::references('CREATE TABLE `x` (`a` int, FOREIGN KEY (`a`) REFERENCES `db` . `t` (`id`)) ENGINE=InnoDB;'));
    }

    public function test_the_system_status_counts_only_the_tables_of_kasmin(): void
    {
        $engine = collect(app(SystemStatus::class)->checks())->firstWhere('key', 'engine');
        if (! is_array($engine) || ! is_string($engine['detail'] ?? null)) {
            $this->markTestSkipped('No check of the storage engine on this database.');
        }
        $this->assertSame(count(Tables::own()) + 2, count(Tables::inDatabase()));
        $this->assertStringContainsString('all '.count(Tables::own()).' tables use InnoDB', $engine['detail']);
    }
}

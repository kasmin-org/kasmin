<?php

namespace Tests\Feature\System;

use App\Models\AuditEvent;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\Install\InstallToken;
use App\Support\Settings;
use App\Support\System\AutoUpdate;
use App\Support\System\EnvFile;
use App\Support\System\EnvUpgrade;
use App\Support\System\Opcache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 0.47.1 (review 0.46.2 / 1B and 3B): an update changes the file .env itself – the old defaults of the log in production
 * (LOG_STACK=single → daily, LOG_LEVEL=debug → warning, never another value) and the one-time token of /install, which
 * also goes right after the installation. Without a shell; idempotent; every other byte of the file stays.
 */
class EnvUpgradeTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        $this->dir = sys_get_temp_dir().'/kasmin-env-test-'.Str::random(8);
        File::ensureDirectoryExists($this->dir);
        $this->app->useEnvironmentPath($this->dir);
        $this->app['env'] = 'production';
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        Opcache::$resetUsing = null;
        parent::tearDown();
    }

    private function env(): string
    {
        return (string) file_get_contents($this->dir.'/.env');
    }

    /** A .env of an installation from before 0.46.2, with things around the lines that must not change. */
    private const string OLD = "APP_NAME=Kasmin\nAPP_ENV=production\r\n# LOG_LEVEL=debug was the default\nLOG_CHANNEL=stack\nLOG_STACK=\"single\"\n"
        ."LOG_DEPRECATIONS_CHANNEL=null\nLOG_LEVEL=debug\r\nDB_PASSWORD=\"p#ss w=rd\"\n\nKASMIN_INSTALL_TOKEN=0123456789abcdef0123456789abcdef\nMAIL_FROM_NAME=\"\${APP_NAME}\"";

    public function test_the_update_changes_exactly_the_old_log_defaults_and_keeps_every_other_byte(): void
    {
        file_put_contents($this->dir.'/.env', self::OLD);
        chmod($this->dir.'/.env', 0640);
        $token = Str::random(48);
        File::put(storage_path('framework/kasmin-update.json'), (string) json_encode(['token' => hash('sha256', $token), 'expires' => now()->addMinutes(5)->timestamp, 'version' => '9.9.9']));
        Opcache::$resetUsing = fn () => true;

        // The finish step of the self-update, in a new request with the new code.
        $page = $this->get('/system/update/finish?token='.$token)->assertOk();
        $expected = "APP_NAME=Kasmin\nAPP_ENV=production\r\n# LOG_LEVEL=debug was the default\nLOG_CHANNEL=stack\nLOG_STACK=\"daily\"\n"
            ."LOG_DEPRECATIONS_CHANNEL=null\nLOG_LEVEL=warning\r\nDB_PASSWORD=\"p#ss w=rd\"\n\nMAIL_FROM_NAME=\"\${APP_NAME}\"";
        $this->assertSame($expected, $this->env(), 'only the two values and the line of the token; comments, quotes, line ends and the rest stay');
        $this->assertSame('0640', substr(sprintf('%o', fileperms($this->dir.'/.env')), -4), 'the permissions stay');
        $this->assertSame([], glob($this->dir.'/.env.kasmin-*'), 'no temporary file left');
        // The report of the update names it.
        $page->assertSee('File .env: LOG_STACK changed from single to daily')->assertSee('LOG_LEVEL changed from debug to warning')
            ->assertSee('KASMIN_INSTALL_TOKEN removed');
        $audit = AuditEvent::query()->where('action', 'system.env_updated')->sole();
        $this->assertEquals(['changed' => ['LOG_STACK: single → daily', 'LOG_LEVEL: debug → warning'], 'removed' => ['KASMIN_INSTALL_TOKEN']], $audit->meta);

        // Idempotent: a second run (kasmin:upgrade after the finish step, the next update) changes nothing.
        $this->assertSame([], app(EnvUpgrade::class)->apply());
        $this->artisan('kasmin:upgrade', ['--no-backup' => true])->doesntExpectOutputToContain('File .env')->assertSuccessful(); // @phpstan-ignore method.nonObject
        $this->assertSame($expected, $this->env());
        $this->assertSame(1, AuditEvent::query()->where('action', 'system.env_updated')->count());
    }

    public function test_other_values_stay_and_only_production_is_changed(): void
    {
        $chosen = "LOG_STACK=single,slack\nLOG_LEVEL=Debug\nLOG_LEVEL_EXTRA=debug\n#LOG_STACK=single\n LOG_LEVEL=debug\nLOG_LEVEL=info\n";
        file_put_contents($this->dir.'/.env', $chosen);
        $this->assertSame([], app(EnvUpgrade::class)->apply(), 'values somebody chose stay, also "Debug" and a line that does not start with the name');
        $this->assertSame($chosen, $this->env());

        // A local installation (development) keeps its debug log; the token of /install goes anyway once it is installed.
        $this->app['env'] = 'local';
        file_put_contents($this->dir.'/.env', "LOG_STACK=single\nLOG_LEVEL=debug\nKASMIN_INSTALL_TOKEN=abc\n");
        $this->artisan('kasmin:upgrade', ['--no-backup' => true])->expectsOutputToContain('KASMIN_INSTALL_TOKEN removed')->assertSuccessful(); // @phpstan-ignore method.nonObject
        $this->assertSame("LOG_STACK=single\nLOG_LEVEL=debug\n", $this->env());

        // Without a file (Docker: the variables of the container) nothing happens.
        unlink($this->dir.'/.env');
        $this->app['env'] = 'production';
        $this->assertSame([], app(EnvUpgrade::class)->apply());
        $this->assertFileDoesNotExist($this->dir.'/.env');
    }

    public function test_the_upgrade_in_the_browser_and_the_automatic_update_report_it(): void
    {
        file_put_contents($this->dir.'/.env', "LOG_STACK=single\nLOG_LEVEL=debug\n");
        $this->artisan('kasmin:upgrade', ['--no-backup' => true])->expectsOutputToContain('File .env: LOG_STACK changed from single to daily')->expectsOutputToContain('LOG_LEVEL changed from debug to warning')->assertSuccessful(); // @phpstan-ignore method.nonObject
        $this->assertSame("LOG_STACK=daily\nLOG_LEVEL=warning\n", $this->env());

        // The automatic update finishes in the next run of the cron job and mails the administrators what it did.
        app(Defaults::class)->install('en');
        $admin = Person::factory()->create(['locale' => 'en']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        self::loginAddress($admin->id, 'admin@example.org');
        file_put_contents($this->dir.'/.env', "LOG_STACK=single\nLOG_LEVEL=debug\n");
        Settings::set(AutoUpdate::STATE, (string) json_encode(['installing' => (string) config('kasmin.version'), 'from' => '0.0.1']));
        $this->assertSame('done', app(AutoUpdate::class)->tick());
        $this->assertSame("LOG_STACK=daily\nLOG_LEVEL=warning\n", $this->env());
        $mail = OutgoingMail::query()->latest('id')->firstOrFail();
        $this->assertStringContainsString('File .env: LOG_STACK changed from single to daily', (string) $mail->text);
    }

    public function test_the_mail_of_the_automatic_update_names_what_its_finish_step_changed(): void
    {
        // Review after 0.47.1: the automatic update calls the finish step itself (a request nobody sees), which changes .env;
        // the next run of the cron job found nothing more to change, so the mail never said what was changed.
        app(Defaults::class)->install('en');
        $admin = Person::factory()->create(['locale' => 'en']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        self::loginAddress($admin->id, 'admin@example.org');
        file_put_contents($this->dir.'/.env', "LOG_STACK=single\nLOG_LEVEL=debug\nKASMIN_INSTALL_TOKEN=abc\n");
        Settings::set(AutoUpdate::STATE, (string) json_encode(['installing' => (string) config('kasmin.version'), 'from' => '0.0.1']));
        $token = Str::random(48);
        File::put(storage_path('framework/kasmin-update.json'), (string) json_encode(['token' => hash('sha256', $token), 'expires' => now()->addMinutes(5)->timestamp, 'version' => '9.9.9']));
        Opcache::$resetUsing = fn () => true;
        $this->get('/system/update/finish?token='.$token)->assertOk()->assertSee('LOG_STACK changed from single to daily');
        $this->assertSame("LOG_STACK=daily\nLOG_LEVEL=warning\n", $this->env());

        $this->assertSame('done', app(AutoUpdate::class)->tick());
        $mail = OutgoingMail::query()->latest('id')->firstOrFail();
        foreach (['File .env: LOG_STACK changed from single to daily', 'LOG_LEVEL changed from debug to warning', 'KASMIN_INSTALL_TOKEN removed'] as $line) {
            $this->assertStringContainsString($line, (string) $mail->text);
        }
        $this->assertSame([], app(AutoUpdate::class)->state(), 'the report goes with the state');

        // An update by hand (no automatic update being installed) keeps nothing for a later mail.
        file_put_contents($this->dir.'/.env', "LOG_STACK=single\n");
        File::put(storage_path('framework/kasmin-update.json'), (string) json_encode(['token' => hash('sha256', $token), 'expires' => now()->addMinutes(5)->timestamp, 'version' => '9.9.9']));
        $this->get('/system/update/finish?token='.$token)->assertOk();
        $this->assertSame([], app(AutoUpdate::class)->state());
    }

    public function test_a_file_that_cannot_be_written_is_reported_and_left_alone(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root may write any file');
        }
        file_put_contents($this->dir.'/.env', "LOG_STACK=single\nLOG_LEVEL=debug\n");
        chmod($this->dir.'/.env', 0440);
        chmod($this->dir, 0550);
        try {
            $this->assertSame([(string) __('system.env_upgrade.not_writable')], app(EnvUpgrade::class)->apply());
            $this->assertSame("LOG_STACK=single\nLOG_LEVEL=debug\n", $this->env());
        } finally {
            chmod($this->dir, 0750);
            chmod($this->dir.'/.env', 0640);
        }
    }

    public function test_the_installation_removes_its_token_from_the_env_file(): void
    {
        $env = "APP_KEY=base64:abc\nKASMIN_INSTALL_TOKEN=0123456789abcdef0123456789abcdef\r\nDB_DATABASE=kasmin\n";
        file_put_contents($this->dir.'/.env', $env);
        @unlink(InstallToken::file());
        $token = app(InstallToken::class);
        $token->forget();
        $this->assertSame("APP_KEY=base64:abc\nDB_DATABASE=kasmin\n", $this->env());
        $this->assertFalse((new EnvFile($this->dir.'/.env'))->has('KASMIN_INSTALL_TOKEN'));
        $token->forget(); // nothing left to remove
        $this->assertSame("APP_KEY=base64:abc\nDB_DATABASE=kasmin\n", $this->env());
    }
}

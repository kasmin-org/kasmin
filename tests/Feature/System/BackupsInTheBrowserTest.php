<?php

namespace Tests\Feature\System;

use App\Models\Person;
use App\Models\Role;
use App\Support\Backup\BackupCrypt;
use App\Support\Backup\Backups;
use App\Support\Backup\RemoteBackup;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Backups without a shell (AD83, N07): made, downloaded and opened in the browser; an encrypted copy leaves the server.
 */
class BackupsInTheBrowserTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
    }

    private function user(string $role): Person
    {
        auth()->forgetUser();
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return self::loginAddress($person->id, $role.'@example.org');
    }

    public function test_the_format_can_be_opened_again_and_a_wrong_passphrase_is_noticed(): void
    {
        $gzip = (string) gzencode('-- backup');
        $encrypted = BackupCrypt::encrypt($gzip, 'correct horse battery');
        $this->assertStringStartsWith(BackupCrypt::MAGIC, $encrypted);
        $this->assertStringNotContainsString('-- backup', $encrypted);
        $this->assertSame($gzip, BackupCrypt::decrypt($encrypted, 'correct horse battery'));
        $this->assertNull(BackupCrypt::decrypt($encrypted, 'wrong'));
        $this->assertNull(BackupCrypt::decrypt('something else', 'correct horse battery'));
    }

    public function test_a_changed_backup_is_refused_and_backups_of_older_versions_are_still_opened(): void
    {
        $gzip = (string) gzencode(str_repeat("INSERT INTO `people` VALUES ('x');\n", 50));
        $encrypted = BackupCrypt::encrypt($gzip, 'correct horse battery');
        // P10 (0.46.2): 600,000 rounds (OWASP for PBKDF2-SHA256) and an HMAC over the file.
        $this->assertSame(600000, BackupCrypt::ROUNDS);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', substr($encrypted, strlen(BackupCrypt::MAGIC), 64));
        foreach ([strlen($encrypted) - 1, strlen($encrypted) - 20, 120, strlen(BackupCrypt::MAGIC) + 3] as $position) {
            $changed = $encrypted;
            $changed[$position] = chr(ord($changed[$position]) ^ 1);
            $this->assertNull(BackupCrypt::decrypt($changed, 'correct horse battery'), 'one bit changed at '.$position);
        }
        $this->assertNull(BackupCrypt::decrypt(substr($encrypted, 0, -16), 'correct horse battery'), 'cut off');

        // The format before 0.46.2: only the OpenSSL part, 100,000 rounds.
        $salt = random_bytes(8);
        $bytes = hash_pbkdf2('sha256', 'correct horse battery', $salt, 100000, 48, true);
        $legacy = 'Salted__'.$salt.openssl_encrypt($gzip, 'aes-256-cbc', substr($bytes, 0, 32), OPENSSL_RAW_DATA, substr($bytes, 32, 16));
        $this->assertSame($gzip, BackupCrypt::decrypt($legacy, 'correct horse battery'));
        $this->assertNull(BackupCrypt::decrypt($legacy, 'wrong'));
    }

    /**
     * Review after 0.46.2: the MAC was computed over a copy of the file, and the encrypted part was copied once more –
     * three times the size of the backup on top of it, on servers with 128 MB for PHP. Now twice (the result and the
     * encrypted or decrypted data), as before 0.46.2; a file made by 0.46.2 opens unchanged.
     */
    public function test_encrypting_and_opening_need_no_extra_copies_and_files_of_0_46_2_still_open(): void
    {
        $made0462 = base64_decode('S0FTTUlOLUJBQ0tVUC0yCmVkMjljYjdiNDE0MjI4NmNkNDhlNTRkMjFmMTJiMzU5ZDBhNzI1MWJhMDdhZmNmZDhkZjZmMjdjZmNjMTA1NWIKU2FsdGVkX19Plm7dgs+Xqr+NmfTF1bSg4XIh7/JfuI7Q7dxCWdybm+Y0lSWFA0wwYMQzzR4UbNyp7XFBtA+1PqPEeOD/HITWe25S6EsWxbQ=');
        $this->assertSame("-- Kasmin database backup made by 0.46.2\n", gzdecode((string) BackupCrypt::decrypt($made0462, 'correct horse battery')));

        $size = 8 * 1024 * 1024;
        $gzip = "\x1f\x8b".random_bytes($size);
        gc_collect_cycles();
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $encrypted = BackupCrypt::encrypt($gzip, 'correct horse battery');
        $this->assertLessThan(2.3 * $size, memory_get_peak_usage() - $before, 'encrypt: the result and the encrypted data');

        unset($gzip);
        gc_collect_cycles();
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $plain = BackupCrypt::decrypt($encrypted, 'correct horse battery');
        $this->assertLessThan(2.3 * $size, memory_get_peak_usage() - $before, 'decrypt: the encrypted part and the result');
        $this->assertSame($size + 2, strlen((string) $plain));
    }

    public function test_the_encrypted_part_can_be_opened_with_openssl(): void
    {
        $openssl = trim((string) shell_exec('command -v openssl'));
        if ($openssl === '') {
            $this->markTestSkipped('no openssl command');
        }
        $gzip = (string) gzencode('-- Kasmin database backup');
        $file = tempnam(sys_get_temp_dir(), 'enc');
        file_put_contents($file, BackupCrypt::encrypt($gzip, 'correct horse battery'));
        $out = (string) shell_exec('tail -c +82 '.escapeshellarg($file).' | '.escapeshellarg($openssl).' enc -d -aes-256-cbc -pbkdf2 -iter 600000 -md sha256 -pass pass:'.escapeshellarg('correct horse battery').' 2>/dev/null');
        unlink($file);
        $this->assertSame($gzip, $out, 'as the documentation says');
    }

    public function test_administrators_make_download_and_open_backups_in_the_browser(): void
    {
        $admin = $this->user('administrator');
        $session = ['two_factor_passed' => true];
        $this->actingAs($this->user('board'))->withSession($session)->post(route('admin.backups.create'))->assertForbidden();

        $this->actingAs($admin)->withSession($session)->post(route('admin.backups.create'))->assertRedirect();
        $backup = app(Backups::class)->all()[0];
        $this->actingAs($admin)->withSession($session)->get('/admin/backups')->assertOk()->assertSee($backup['name'])->assertSee('Back up now');
        $plain = $this->actingAs($admin)->withSession($session)->get(route('admin.backups.download', $backup['name']))->assertOk()->getContent();
        $this->assertStringStartsWith("\x1f\x8b", (string) $plain);
        $this->actingAs($admin)->withSession($session)->get(route('admin.backups.download', 'nothing.sql.gz'))->assertNotFound();

        RemoteBackup::storeSecret('backup_passphrase', 'correct horse battery');
        $encrypted = (string) $this->actingAs($admin)->withSession($session)->get(route('admin.backups.download', [$backup['name'], 'encrypted' => 1]))->assertOk()->getContent();
        $this->assertStringStartsWith(BackupCrypt::MAGIC, $encrypted);
        $opened = $this->actingAs($admin)->withSession($session)->post(route('admin.backups.decrypt'), ['file' => UploadedFile::fake()->createWithContent($backup['name'].'.enc', $encrypted)])->assertOk();
        $this->assertSame($plain, $opened->getContent());
        $this->actingAs($admin)->withSession($session)->post(route('admin.backups.decrypt'), ['file' => UploadedFile::fake()->createWithContent('x.enc', $encrypted), 'passphrase' => 'wrong passphrase'])->assertRedirect();
        $this->assertDatabaseHas('audit_events', ['action' => 'backup.downloaded']);
    }

    public function test_an_encrypted_copy_goes_to_the_storage_and_failures_are_shown(): void
    {
        Settings::set('backup_remote_url', 'https://storage.example.org/dav/backups/');
        Settings::set('backup_remote_user', 'camp');
        RemoteBackup::storeSecret('backup_remote_password', 'app-password');
        $this->assertFalse(RemoteBackup::configured(), 'not without a passphrase');
        RemoteBackup::storeSecret('backup_passphrase', 'correct horse battery');
        $this->assertNotSame('correct horse battery', Settings::get('backup_passphrase'), 'secrets are stored encrypted');
        Settings::set('backup_keep', '2');

        $status = 201;
        Http::fake(['storage.example.org/*' => function () use (&$status) {
            return Http::response('', $status);
        }]);
        foreach (['2027-05-01', '2027-05-02', '2027-05-03'] as $day) {
            $this->travelTo($day.' 02:30');
            $this->assertSame(0, Artisan::call('kasmin:backup'));
        }
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_starts_with($r->url(), 'https://storage.example.org/dav/backups/kasmin-daily-') && str_ends_with($r->url(), '.sql.gz.enc')
            && str_starts_with($r->body(), BackupCrypt::MAGIC) && $r->hasHeader('Authorization'));
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE');
        $state = RemoteBackup::state();
        $this->assertTrue($state['ok']);
        $this->assertCount(2, $state['files']);

        $status = 507;
        $this->travelTo('2027-05-04 02:30');
        $this->assertSame(0, Artisan::call('kasmin:backup'));
        $this->assertFalse(RemoteBackup::state()['ok']);
        $this->assertStringContainsString('507', (string) RemoteBackup::state()['error']);

        Settings::set('backup_remote_url', 'http://storage.example.org/dav');
        $this->assertFalse(app(RemoteBackup::class)->upload(app(Backups::class)->all()[0]['path']), 'never without https');
    }
}

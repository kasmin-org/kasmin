<?php

namespace Tests\Feature\System;

use App\Mail\ConfirmationCodeMail;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Person;
use App\Models\Role;
use App\Models\SystemNotification;
use App\Support\Auth\Reconfirm;
use App\Support\Install\Defaults;
use App\Support\System\KeyBackup;
use App\Support\System\SystemNotifications;
use App\Support\System\SystemStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use PragmaRX\Google2FAQRCode\Google2FA;
use Tests\TestCase;

/**
 * S1: saving the key of the installation on the system page – administrators only, after confirming again, shown once
 * or as a file encrypted with an own password; remembered, reminded while never saved, in the audit log, never via the
 * API.
 */
class KeyBackupTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'correct horse battery';

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        Http::fake(['*' => Http::response([], 404)]);
        Mail::fake();
    }

    private function user(string $role, string $email): Person
    {
        $person = Person::factory()->create(['first_name' => ucfirst($role), 'last_name' => 'Example']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return self::loginAddress($person->id, $email);
    }

    private function as(Person $user): self
    {
        return $this->actingAs($user)->withSession(['two_factor_passed' => true]);
    }

    /** Asks for a code by mail and returns it, as the administrator reads it in the mail. */
    private function mailedCode(Person $admin): string
    {
        $this->as($admin)->post('/admin/system/backups/key/code')->assertRedirect();
        $code = '';
        Mail::assertSent(ConfirmationCodeMail::class, function (ConfirmationCodeMail $mail) use (&$code, $admin) {
            $code = $mail->code;

            return $mail->hasTo((string) $admin->loginEmail());
        });

        return $code;
    }

    public function test_only_administrators_save_the_key(): void
    {
        $board = $this->user('board', 'board@example.org');
        $this->as($board)->get('/admin/backups')->assertForbidden();
        $this->as($board)->post('/admin/system/backups/key/code')->assertForbidden();
        $this->as($board)->post('/admin/system/backups/key', ['how' => 'shown', 'code' => 'x'])->assertForbidden();
        Mail::assertNothingSent();
        $this->assertFalse(app(KeyBackup::class)->isSaved());
    }

    public function test_the_key_is_shown_once_after_a_code_by_mail_and_the_reminder_ends(): void
    {
        $admin = $this->user('administrator', 'admin@example.org');
        app(SystemStatus::class)->notify(app(SystemNotifications::class));
        $this->assertTrue(SystemNotification::query()->where('key', 'app_key_not_saved')->whereNull('resolved_at')->exists());
        $this->assertSame('warning', collect(app(SystemStatus::class)->checks())->firstWhere('key', 'app_key')['status'] ?? null);

        $this->as($admin)->get('/admin/backups')->assertOk()->assertSee('data-key-never', false)->assertSee('data-key-code', false)
            ->assertSee('Code from the mail')->assertSee('deliberately not available through the REST API or MCP');

        $code = $this->mailedCode($admin);
        $this->assertMatchesRegularExpression('/^[0-9A-Z]{3}-[0-9A-Z]{3}$/', $code);
        $response = $this->as($admin)->post('/admin/system/backups/key', ['how' => 'shown', 'code' => strtolower($code)])->assertOk()
            ->assertSee('APP_KEY='.config('app.key'))->assertSee(KeyBackup::fingerprint());
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $saved = app(KeyBackup::class)->lastSaved();
        $this->assertNotNull($saved);
        $this->assertSame('shown', $saved['how']);
        $this->assertSame('Administrator Example', $saved['name']);
        $this->assertTrue(SystemNotification::query()->where('key', 'app_key_not_saved')->whereNotNull('resolved_at')->exists());
        app(SystemStatus::class)->notify(app(SystemNotifications::class));
        $this->assertFalse(SystemNotification::query()->where('key', 'app_key_not_saved')->whereNull('resolved_at')->exists(), 'no reminder once saved');
        $this->assertSame('ok', collect(app(SystemStatus::class)->checks())->firstWhere('key', 'app_key')['status'] ?? null);

        $audit = AuditEvent::query()->where('action', 'system.key_shown')->sole();
        $this->assertSame(KeyBackup::fingerprint(), $audit->meta['fingerprint'] ?? null);
        $this->assertStringNotContainsString((string) config('app.key'), (string) json_encode(AuditEvent::query()->get()->toArray()), 'the key is never in the audit log');
        $this->as($admin)->get('/admin/backups')->assertOk()->assertSee('data-key-saved', false)->assertDontSee('APP_KEY=', false);

        // The code is used up.
        $this->as($admin)->post('/admin/system/backups/key', ['how' => 'shown', 'code' => $code])->assertSessionHasErrors('code');
    }

    public function test_wrong_codes_are_refused_logged_and_close_the_confirmation(): void
    {
        $admin = $this->user('administrator', 'admin@example.org');
        $code = $this->mailedCode($admin);
        for ($i = 0; $i < Reconfirm::MAX_FAILURES; $i++) {
            $this->as($admin)->post('/admin/system/backups/key', ['how' => 'shown', 'code' => 'AAA-AAA'])->assertSessionHasErrors(['code' => 'The code is wrong or no longer valid.']);
        }
        $this->assertSame(Reconfirm::MAX_FAILURES, AuditEvent::query()->where('action', 'reconfirm.failed')->count());
        $this->as($admin)->post('/admin/system/backups/key', ['how' => 'shown', 'code' => $code])->assertSessionHasErrors(['code' => 'Too many wrong codes. Please try again in 15 minutes.']);
        $this->assertFalse(app(KeyBackup::class)->isSaved());
        $this->as($admin)->from('/admin/backups')->followingRedirects()->post('/admin/system/backups/key', ['how' => 'shown', 'code' => $code])->assertOk()
            ->assertSee('data-key-errors', false)->assertSee('Too many wrong codes.');

        // Another administrator is not affected.
        $other = $this->user('administrator', 'second@example.org');
        $this->as($other)->post('/admin/system/backups/key', ['how' => 'shown', 'code' => $this->mailedCode($other)])->assertOk();
    }

    public function test_the_file_is_encrypted_with_the_own_password_and_opens_without_kasmin(): void
    {
        $admin = $this->user('administrator', 'admin@example.org');
        $this->as($admin)->post('/admin/system/backups/key', ['how' => 'file', 'password' => 'too short', 'password_confirmation' => 'too short', 'code' => $this->mailedCode($admin)])->assertSessionHasErrors('password');
        $this->as($admin)->post('/admin/system/backups/key', ['how' => 'file', 'password' => self::PASSWORD, 'password_confirmation' => 'something else', 'code' => 'x'])->assertSessionHasErrors('password');

        $response = $this->as($admin)->post('/admin/system/backups/key', ['how' => 'file', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD, 'code' => $this->mailedCode($admin)])->assertOk();
        $this->assertStringContainsString('attachment; filename="kasmin-key-', (string) $response->headers->get('Content-Disposition'));
        $file = (string) $response->getContent();
        $this->assertStringNotContainsString((string) config('app.key'), $file);
        $this->assertStringNotContainsString(substr((string) config('app.key'), 7), $file);
        $data = json_decode($file, true);
        $this->assertEquals(['format' => 'kasmin-app-key', 'version' => 1, 'kdf' => 'argon2id13', 'cipher' => 'xchacha20poly1305-ietf', 'fingerprint' => KeyBackup::fingerprint()],
            array_intersect_key($data, array_flip(['format', 'version', 'kdf', 'cipher', 'fingerprint'])));

        // As the documentation describes it, with nothing but libsodium.
        $key = sodium_crypto_pwhash(32, self::PASSWORD, base64_decode($data['salt']), $data['opslimit'], $data['memlimit'], SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
        $plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(base64_decode($data['ciphertext']), '', base64_decode($data['nonce']), $key);
        $this->assertSame('APP_KEY='.config('app.key')."\n", $plain);
        $this->assertSame($plain, KeyBackup::decrypt($file, self::PASSWORD));

        $this->assertNull(KeyBackup::decrypt($file, 'wrong password!'), 'a wrong password is noticed');
        $data['ciphertext'] = base64_encode(strrev((string) base64_decode($data['ciphertext'])));
        $this->assertNull(KeyBackup::decrypt((string) json_encode($data), self::PASSWORD), 'a changed file is noticed');
        $this->assertNull(KeyBackup::decrypt('{"format":"something else"}', self::PASSWORD));

        $this->assertSame('file', app(KeyBackup::class)->lastSaved()['how'] ?? null);
        $this->assertTrue(AuditEvent::query()->where('action', 'system.key_downloaded')->exists());
        $this->assertStringNotContainsString(self::PASSWORD, (string) json_encode(AuditEvent::query()->get()->toArray()), 'the password is never stored');
    }

    public function test_the_key_counts_as_saved_only_once_the_file_was_made(): void
    {
        $admin = $this->user('administrator', 'admin@example.org');
        $this->app->instance(KeyBackup::class, new class extends KeyBackup
        {
            public function encrypt(#[\SensitiveParameter] string $password): string
            {
                throw new \RuntimeException('no memory for Argon2id');
            }
        });
        $this->withoutExceptionHandling();
        try {
            $this->as($admin)->post('/admin/system/backups/key', ['how' => 'file', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD, 'code' => $this->mailedCode($admin)]);
        } catch (\RuntimeException $e) {
            $this->assertSame('no memory for Argon2id', $e->getMessage());
        }
        $this->assertFalse(app(KeyBackup::class)->isSaved(), 'nothing was delivered: the reminder stays');
    }

    public function test_earlier_keys_are_part_of_the_lines(): void
    {
        config(['app.previous_keys' => ['base64:'.base64_encode(str_repeat('a', 32))]]);
        $this->assertSame('APP_KEY='.config('app.key')."\nAPP_PREVIOUS_KEYS=base64:".base64_encode(str_repeat('a', 32))."\n", KeyBackup::envLines());
    }

    public function test_with_a_second_factor_the_code_of_the_app_confirms(): void
    {
        $admin = $this->user('administrator', 'admin@example.org');
        $google = new Google2FA;
        $secret = $google->generateSecretKey(32);
        $admin->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();
        $this->assertSame('totp', app(Reconfirm::class)->method($admin));

        $this->as($admin)->get('/admin/backups')->assertOk()->assertSee('Code of your authenticator app')->assertDontSee('data-key-code', false);
        $this->as($admin)->post('/admin/system/backups/key', ['how' => 'shown', 'code' => '000000'])->assertSessionHasErrors('code');
        $this->as($admin)->post('/admin/system/backups/key', ['how' => 'shown', 'code' => $google->getCurrentOtp($secret)])->assertOk()->assertSee('APP_KEY=');
    }

    /** 02e: saving the key is on the backups page; the system status and the reminder keep the check and link there. */
    public function test_the_key_is_saved_on_the_backups_page_and_the_system_status_links_there(): void
    {
        $admin = $this->user('administrator', 'admin@example.org');
        $this->as($admin)->get('/admin/backups')->assertOk()->assertSee('id="key-backup"', false)->assertSee('data-key-form', false)
            ->assertSee(route('admin.backups.key'), false)->assertSee(route('admin.backups.key.code'), false);
        $this->as($admin)->get('/admin/system')->assertOk()->assertDontSee('data-key-form', false)->assertDontSee('data-key-code', false)
            ->assertSee('data-check-page="app_key"', false)->assertSee(url('/admin/backups').'#key-backup', false)->assertSee('Save it on the Backups page');

        $check = collect(app(SystemStatus::class)->checks())->firstWhere('key', 'app_key');
        $this->assertSame(url('/admin/backups').'#key-backup', $check['page']['url'] ?? null);
        app(SystemStatus::class)->notify(app(SystemNotifications::class));
        $reminder = SystemNotification::query()->where('key', 'app_key_not_saved')->sole();
        $this->assertSame(url('/admin/backups').'#key-backup', $reminder->url);
        $this->assertStringContainsString('on the Backups page', $reminder->message['en']);
        $this->assertStringContainsString('auf der Seite Datensicherungen', $reminder->message['de']);

        // After the code by mail the way back leads to the backups page, and the key shown links back there too.
        $this->as($admin)->post('/admin/system/backups/key/code')->assertRedirect(url('/admin/backups').'#key-backup');
        $code = '';
        Mail::assertSent(ConfirmationCodeMail::class, function (ConfirmationCodeMail $mail) use (&$code) {
            $code = $mail->code;

            return true;
        });
        $this->as($admin)->post('/admin/system/backups/key', ['how' => 'shown', 'code' => $code])->assertOk()
            ->assertSee('href="'.url('/admin/backups').'#key-backup"', false)->assertSee('back to the backups');
    }

    public function test_a_new_key_has_to_be_saved_again(): void
    {
        $admin = $this->user('administrator', 'admin@example.org');
        app(KeyBackup::class)->markSaved($admin, 'file');
        $this->assertTrue(app(KeyBackup::class)->isSaved());

        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->assertFalse(app(KeyBackup::class)->isSaved());
        app(SystemStatus::class)->notify(app(SystemNotifications::class));
        $this->assertTrue(SystemNotification::query()->where('key', 'app_key_not_saved')->whereNull('resolved_at')->exists());
    }

    public function test_the_key_is_not_in_the_api(): void
    {
        $admin = $this->user('administrator', 'admin@example.org');
        $token = ApiToken::issue($admin, 'all', ApiToken::SCOPES)['plain'];
        $this->withToken($token)->getJson('/api/v1/settings')->assertOk()->assertDontSee((string) config('app.key'));
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/') || str_starts_with($route->uri(), 'mcp')) {
                $this->assertDoesNotMatchRegularExpression('/app[-_]?key|key[-_]?backup|encryption|secret-key/i', $route->uri());
            }
        }
    }
}

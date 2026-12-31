<?php

namespace Tests\Feature\System;

use App\Http\Controllers\Auth\LoginController;
use App\Mail\ConfirmationCodeMail;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Person;
use App\Models\Role;
use App\Models\SystemNotification;
use App\Support\Auth\FreshLogin;
use App\Support\Auth\LoginLinks;
use App\Support\Auth\PersonGuard;
use App\Support\Auth\Reconfirm;
use App\Support\Backup\DatabaseRestore;
use App\Support\Install\Defaults;
use App\Support\Settings;
use App\Support\System\KeyBackup;
use App\Support\System\SystemNotifications;
use App\Support\System\SystemStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

/**
 * Saving the key of the installation on the backups page – administrators only, after a fresh login or a code by mail, shown once
 * or as a file, encrypted with an own password or not; remembered, reminded while never saved, in the audit log, never via the
 * API.
 */
class KeyBackupTest extends TestCase
{
    use RefreshDatabase;

    private const string PASSWORD = 'correct horse battery';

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
        return $this->actingAs($user);
    }

    /**
     * What the script of the page sends.
     *
     * @param  array<string, string>  $fields
     * @return TestResponse<Response>
     */
    private function save(Person $user, array $fields): TestResponse
    {
        return $this->as($user)->postJson('/admin/system/backups/key', $fields);
    }

    private static function key(): string
    {
        return config()->string('app.key');
    }

    /** @param  TestResponse<Response>  $response */
    private static function text(TestResponse $response, string $path): string
    {
        $text = $response->json($path);

        return is_string($text) ? $text : '';
    }

    /** Logs in with the link of a login mail (or another link of the purpose). */
    private function logIn(Person $user, string $purpose = 'login', string $scope = 'full'): void
    {
        $this->app->make('auth')->forgetGuards();
        $this->post('/login/link/'.app(LoginLinks::class)->issue($user, $purpose, $scope, sentTo: $purpose === 'login' ? $user->loginEmail() : null)['token'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    /** Asks for a code by mail and returns it, as the administrator reads it in the mail. */
    private function mailedCode(Person $admin): string
    {
        $this->as($admin)->postJson('/admin/system/backups/key/code')->assertExactJson(['to' => $admin->loginEmail()]);
        $code = '';
        Mail::assertSent(ConfirmationCodeMail::class, function (ConfirmationCodeMail $mail) use (&$code, $admin) {
            $code = $mail->code;

            return $mail->hasTo((string) $admin->loginEmail());
        });

        return $code;
    }

    /** The other tests fake the mailer, which never writes the mail. */
    public function test_the_mail_with_the_code_can_be_written(): void
    {
        foreach (['en' => 'Enter it on the page Backups.', 'de' => 'Geben Sie ihn auf der Seite Datensicherungen ein.'] as $locale => $where) {
            $mail = (new ConfirmationCodeMail('Alex', 'K7M-4Q2', 10))->locale($locale);
            $mail->assertSeeInOrderInHtml(['Alex', 'K7M-4Q2', $where]);
            $mail->assertSeeInOrderInText(['Alex', 'K7M-4Q2', $where]);
        }
    }

    public function test_only_administrators_save_the_key(): void
    {
        $board = $this->user('board', 'board@example.org');
        $this->as($board)->get('/admin/backups')->assertForbidden();
        $this->logIn($board); // a fresh login does not help
        $this->postJson('/admin/system/backups/key/code')->assertForbidden();
        $this->postJson('/admin/system/backups/key', ['how' => 'shown', 'code' => 'x'])->assertForbidden();
        Mail::assertNotSent(ConfirmationCodeMail::class);
        $this->assertFalse(app(KeyBackup::class)->isSaved());
    }

    public function test_the_key_is_shown_once_after_a_code_by_mail_and_the_reminder_ends(): void
    {
        $admin = $this->user('administrator', 'admin@example.org');
        app(SystemStatus::class)->notify(app(SystemNotifications::class));
        $this->assertTrue(SystemNotification::query()->where('key', 'app_key_not_saved')->whereNull('resolved_at')->exists());
        $this->assertSame('warning', collect(app(SystemStatus::class)->checks())->firstWhere('key', 'app_key')['status'] ?? null);

        $this->as($admin)->get('/admin/backups')->assertOk()->assertSeeHtml('data-key-never')->assertSeeHtml('data-step="mail"')
            ->assertSee('Send a code to save the key')->assertSee('deliberately not available through the REST API or MCP');

        $code = $this->mailedCode($admin);
        $this->assertMatchesRegularExpression('/^[0-9A-Z]{3}-[0-9A-Z]{3}$/', $code);
        $this->as($admin)->get('/admin/backups')->assertSeeHtml('data-step="code"'); // loaded again, e.g. on a phone after looking for the mail
        $response = $this->save($admin, ['how' => 'shown', 'code' => strtolower($code)])->assertOk()->assertJson(['lines' => 'APP_KEY='.self::key()."\n"]);
        $this->assertStringStartsWith('Saved last on ', self::text($response, 'saved'));
        $this->assertStringNotContainsString(self::key(), (string) json_encode(session()->all()));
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
        $this->assertEquals(['fingerprint' => KeyBackup::fingerprint(), 'confirmed' => 'code'], $audit->meta);
        $this->assertStringNotContainsString(self::key(), (string) json_encode(AuditEvent::query()->get()->toArray()), 'the key is never in the audit log');
        $this->as($admin)->get('/admin/backups')->assertOk()->assertSeeHtml('data-key-saved')->assertSeeHtml('data-step="mail"')->assertDontSeeHtml('APP_KEY=')->assertDontSee(self::key());

        // The code is used up.
        $this->save($admin, ['how' => 'shown', 'code' => $code])->assertJsonValidationErrors('code');
    }

    public function test_wrong_codes_are_refused_logged_and_close_the_confirmation(): void
    {
        $admin = $this->user('administrator', 'admin@example.org');
        $code = $this->mailedCode($admin);
        for ($i = 0; $i < Reconfirm::MAX_FAILURES; $i++) {
            $this->save($admin, ['how' => 'shown', 'code' => 'AAA-AAA'])->assertJsonValidationErrors(['code' => 'The code is wrong or no longer valid.']);
            $this->save($admin, ['how' => 'shown', 'code' => 'AAA-A'])->assertJsonValidationErrors(['code' => $i < Reconfirm::MAX_FAILURES - 1 ? 'The code has six characters' : 'Too many wrong codes.']); // no guess
            $this->travel(1)->minutes(); // the limit of requests per minute is another one
        }
        $this->assertSame(Reconfirm::MAX_FAILURES, AuditEvent::query()->where('action', 'reconfirm.failed')->count());
        $this->save($admin, ['how' => 'shown', 'code' => $code])->assertJsonValidationErrors(['code' => 'Too many wrong codes. Please try again in 15 minutes.']);
        $this->assertFalse(app(KeyBackup::class)->isSaved());

        // Another administrator is not affected.
        $other = $this->user('administrator', 'second@example.org');
        $this->save($other, ['how' => 'shown', 'code' => $this->mailedCode($other)])->assertOk();
    }

    public function test_the_file_is_encrypted_with_the_own_password_and_opens_without_kasmin(): void
    {
        $admin = $this->user('administrator', 'admin@example.org');
        $code = $this->mailedCode($admin);
        $this->save($admin, ['how' => 'file', 'password' => 'too short', 'password_confirmation' => 'too short', 'code' => $code])->assertJsonValidationErrors('password');
        $this->save($admin, ['how' => 'file', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD.' ', 'code' => $code])->assertJsonValidationErrors(['password' => 'The two passwords are not the same.']);

        $response = $this->save($admin, ['how' => 'file', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD, 'code' => $code])->assertOk(); // the mistakes did not use up the code
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertMatchesRegularExpression('/^kasmin-key-[a-z0-9.-]+-[0-9]{4}(-[0-9]{2}){2}\.json$/', self::text($response, 'file.name'));
        $file = self::text($response, 'file.text');
        $this->assertStringNotContainsString(self::key(), $file);
        $this->assertStringNotContainsString(substr(self::key(), 7), $file);
        $data = json_decode($file, true);
        $this->assertEquals(['format' => 'kasmin-app-key', 'version' => 1, 'kdf' => 'argon2id13', 'cipher' => 'xchacha20poly1305-ietf', 'fingerprint' => KeyBackup::fingerprint()],
            array_intersect_key($data, array_flip(['format', 'version', 'kdf', 'cipher', 'fingerprint'])));

        // As the documentation describes it, with nothing but libsodium.
        $key = sodium_crypto_pwhash(32, self::PASSWORD, base64_decode($data['salt']), $data['opslimit'], $data['memlimit'], SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
        $plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(base64_decode($data['ciphertext']), '', base64_decode($data['nonce']), $key);
        $this->assertSame('APP_KEY='.self::key()."\n", $plain);
        $this->assertSame($plain, KeyBackup::decrypt($file, self::PASSWORD));

        $this->assertNull(KeyBackup::decrypt($file, 'wrong password!'), 'a wrong password is noticed');
        $data['ciphertext'] = base64_encode(strrev((string) base64_decode($data['ciphertext'])));
        $this->assertNull(KeyBackup::decrypt((string) json_encode($data), self::PASSWORD), 'a changed file is noticed');
        $this->assertNull(KeyBackup::decrypt('{"format":"something else"}', self::PASSWORD));

        $this->assertSame('file', app(KeyBackup::class)->lastSaved()['how'] ?? null);
        $this->assertEquals(['fingerprint' => KeyBackup::fingerprint(), 'confirmed' => 'code', 'encrypted' => true], AuditEvent::query()->where('action', 'system.key_downloaded')->sole()->meta);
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
        $code = $this->mailedCode($admin);
        $this->withoutExceptionHandling();
        try {
            $this->save($admin, ['how' => 'file', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD, 'code' => $code]);
        } catch (\RuntimeException $e) {
            $this->assertSame('no memory for Argon2id', $e->getMessage());
        }
        $this->assertFalse(app(KeyBackup::class)->isSaved(), 'nothing was delivered: the reminder stays');
    }

    public function test_after_a_fresh_login_no_code_is_needed_for_ten_minutes(): void
    {
        $this->freezeSecond();
        $admin = $this->user('administrator', 'admin@example.org');
        $this->logIn($admin);
        $this->get('/admin/backups')->assertOk()->assertSeeHtml('data-step="fresh"')->assertSeeHtml('data-fresh="600"')->assertSee('You have just logged in, so no code is needed.');
        $this->travel(FreshLogin::MINUTES * 60 - 1)->seconds();
        $this->postJson('/admin/system/backups/key', ['how' => 'shown'])->assertOk()->assertJsonPath('lines', 'APP_KEY='.self::key()."\n");
        $this->assertSame('login', AuditEvent::query()->where('action', 'system.key_shown')->sole()->meta['confirmed'] ?? null);
        Mail::assertNotSent(ConfirmationCodeMail::class);

        // One second later the server asks for the code, whatever the open page shows.
        $this->travel(1)->seconds();
        $this->postJson('/admin/system/backups/key', ['how' => 'shown'])->assertJsonValidationErrors(['confirm' => 'Your login was more than 10 minutes ago.'])->assertDontSee('APP_KEY=');
        $this->get('/admin/backups')->assertSeeHtml('data-step="mail"');
        $code = $this->mailedCode($admin);
        $this->postJson('/admin/system/backups/key', ['how' => 'shown', 'code' => $code])->assertOk();
        $this->assertSame(['login', 'code'], AuditEvent::query()->where('action', 'system.key_shown')->orderBy('id')->get()->map(fn (AuditEvent $e) => $e->meta['confirmed'] ?? null)->all());
    }

    public function test_only_a_login_with_a_login_mail_is_fresh(): void
    {
        $admin = $this->user('administrator', 'admin@example.org');
        $refused = fn () => $this->postJson('/admin/system/backups/key', ['how' => 'shown'])->assertJsonValidationErrors('confirm')->assertDontSee('APP_KEY=');

        $this->logIn($admin);
        $this->post('/logout');
        // A link made on the server and the last page of the installer: nobody opened a mail for this login.
        foreach (['cli' => '/login/link/', LoginController::INSTALLATION => '/install/open/'] as $purpose => $path) {
            $this->app->make('auth')->forgetGuards();
            $this->post('/logout');
            $token = app(LoginLinks::class)->issue($admin, $purpose)['token'];
            ($path === '/install/open/' ? $this->get($path.$token) : $this->post($path.$token))->assertRedirect();
            $this->assertAuthenticatedAs($admin);
            $refused();
        }
        // A link of another mail gives a limited login, which does not reach the page at all.
        $this->app->make('auth')->forgetGuards();
        $this->post('/logout');
        $this->logIn($admin, 'mail_link', 'limited');
        $this->postJson('/admin/system/backups/key', ['how' => 'shown'])->assertForbidden();
    }

    public function test_the_proof_belongs_to_one_person_and_one_login(): void
    {
        $this->freezeSecond();
        $admin = $this->user('administrator', 'admin@example.org');
        $other = $this->user('administrator', 'second@example.org');
        $session = app('session.store');
        FreshLogin::note($session, $admin);
        $this->assertSame(600, FreshLogin::secondsLeft($session, $admin));
        $this->assertSame(0, FreshLogin::secondsLeft($session, $other));
        $this->travel(-5)->minutes();
        $this->assertSame(0, FreshLogin::secondsLeft($session, $admin), 'a time in the future counts for nothing');
        $this->travelBack();

        // Every other login of the guard in the same session ends it, also the one of a remembered device.
        $guard = auth()->guard('web');
        $this->assertInstanceOf(PersonGuard::class, $guard);
        FreshLogin::note($guard->getSession(), $admin);
        $guard->login($admin);
        $this->assertSame(0, FreshLogin::secondsLeft($guard->getSession(), $admin));
    }

    public function test_a_file_without_a_password_is_readable_and_only_made_on_purpose(): void
    {
        $admin = $this->user('administrator', 'admin@example.org');
        Settings::set('organisation_name', "Example\nAPP_KEY=evil");
        $this->logIn($admin);
        $this->postJson('/admin/system/backups/key', ['how' => 'file', 'password' => '', 'password_confirmation' => self::PASSWORD])->assertJsonValidationErrors('password');
        $this->assertFalse(app(KeyBackup::class)->isSaved());

        $response = $this->postJson('/admin/system/backups/key', ['how' => 'file', 'password' => '', 'password_confirmation' => ''])->assertOk();
        $this->assertStringEndsWith('.txt', self::text($response, 'file.name'));
        $lines = explode("\n", trim(self::text($response, 'file.text')));
        $this->assertSame(['', 'APP_KEY='.self::key()], array_values(array_filter($lines, fn (string $line) => ! str_starts_with($line, '#'))), 'everything else is a comment');
        $this->assertStringContainsString(KeyBackup::fingerprint(), self::text($response, 'file.text'));
        $this->assertStringContainsString('(file without a password)', self::text($response, 'saved'));
        $this->assertSame('plain', app(KeyBackup::class)->lastSaved()['how'] ?? null);
        $this->assertEquals(['fingerprint' => KeyBackup::fingerprint(), 'confirmed' => 'login', 'encrypted' => false], AuditEvent::query()->where('action', 'system.key_downloaded')->sole()->meta);
    }

    public function test_a_form_of_a_page_from_before_an_update_gives_nothing_out(): void
    {
        $admin = $this->user('administrator', 'admin@example.org');
        $this->logIn($admin);
        $this->post('/admin/system/backups/key/code')->assertRedirect(url('/admin/backups').'#key-backup');
        $this->post('/admin/system/backups/key', ['how' => 'shown', 'code' => 'AAA-AAA'])->assertRedirect(url('/admin/backups').'#key-backup');
        $this->assertFalse(app(KeyBackup::class)->isSaved());
    }

    public function test_a_mail_that_cannot_be_sent_is_said(): void
    {
        $admin = $this->user('administrator', 'admin@example.org');
        $this->partialMock(Reconfirm::class, fn (MockInterface $mock) => $mock->shouldReceive('sendCode')->andThrow(new TransportException('Connection refused')));
        $this->as($admin)->postJson('/admin/system/backups/key/code')->assertJsonValidationErrors(['mail' => 'The mail to admin@example.org could not be sent.']);
    }

    public function test_mistakes_in_the_forms_for_backups_are_said_in_words_of_the_page(): void
    {
        $admin = $this->user('administrator', 'admin@example.org');
        foreach (['de' => ['Wählen Sie eine Sicherung dieses Servers aus, oder laden Sie eine Datei hoch.', 'Bitte tippen Sie zur Bestätigung das Wort wiederherstellen.', 'Wählen Sie die Datei aus, die Sie öffnen wollen.'],
            'en' => ['Choose a backup of this server, or upload a file.', 'Please type the word restore to confirm.', 'Choose the file you want to open.']] as $locale => [$choose, $word, $file]) {
            Settings::set('default_locale', $locale);
            $page = (string) $this->as($admin)->from('/admin/backups')->followingRedirects()->post('/admin/system/backups/decrypt')->assertOk()->assertSee($file)->getContent();
            $this->assertMatchesRegularExpression('/data-decrypt\s+open/', $page);
            if (DatabaseRestore::available()) { // MySQL and MariaDB
                $page = (string) $this->from('/admin/backups')->followingRedirects()->post('/admin/system/backups/restore')->assertOk()->assertSee($word)->getContent();
                $this->assertSame(1, substr_count($page, $choose), 'said once, although it is about two fields');
                $this->assertMatchesRegularExpression('/data-restore\s+open/', $page);
            }
        }
    }

    public function test_earlier_keys_are_part_of_the_lines(): void
    {
        config(['app.previous_keys' => ['base64:'.base64_encode(str_repeat('a', 32))]]);
        $this->assertSame('APP_KEY='.self::key()."\nAPP_PREVIOUS_KEYS=base64:".base64_encode(str_repeat('a', 32))."\n", KeyBackup::envLines());
    }

    /** Saving the key is on the backups page; the system status and the reminder keep the check and link there. */
    public function test_the_key_is_saved_on_the_backups_page_and_the_system_status_links_there(): void
    {
        $admin = $this->user('administrator', 'admin@example.org');
        $this->as($admin)->get('/admin/backups')->assertOk()->assertSeeHtml('id="key-backup"')->assertSeeHtml('data-key-form')->assertSeeHtml(route('admin.backups.key'))->assertSeeHtml(route('admin.backups.key.code'));
        $this->as($admin)->get('/admin/system')->assertOk()->assertDontSeeHtml('data-key-form')->assertSeeHtml('data-check-page="app_key"')->assertSeeHtml(url('/admin/backups').'#key-backup')->assertSee('Save it on the Backups page');

        $check = collect(app(SystemStatus::class)->checks())->firstWhere('key', 'app_key');
        $this->assertSame(url('/admin/backups').'#key-backup', $check['page']['url'] ?? null);
        app(SystemStatus::class)->notify(app(SystemNotifications::class));
        $reminder = SystemNotification::query()->where('key', 'app_key_not_saved')->sole();
        $this->assertSame(url('/admin/backups').'#key-backup', $reminder->url);
        $this->assertStringContainsString('on the Backups page', $reminder->message['en']);
        $this->assertStringContainsString('auf der Seite Datensicherungen', $reminder->message['de']);
    }

    public function test_a_new_key_has_to_be_saved_again(): void
    {
        $admin = $this->user('administrator', 'admin@example.org');
        app(KeyBackup::class)->markSaved($admin, 'file', 'login');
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
        $this->withToken($token)->getJson('/api/v1/settings')->assertOk()->assertDontSee(self::key());
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/') || str_starts_with($route->uri(), 'mcp')) {
                $this->assertDoesNotMatchRegularExpression('/app[-_]?key|key[-_]?backup|encryption|secret-key/i', $route->uri());
            }
        }
    }
}

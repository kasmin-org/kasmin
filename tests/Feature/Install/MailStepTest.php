<?php

namespace Tests\Feature\Install;

use App\Models\MailAccount;
use App\Models\Person;
use App\Support\Auth\Logins;
use App\Support\Dns\DnsResolver;
use App\Support\Install\InstallDkimKey;
use App\Support\Install\InstallMail;
use App\Support\Install\StagedInstallation;
use App\Support\Mail\Direct\DkimKey;
use App\Support\Mail\Direct\SmtpConnector;
use App\Support\Mail\SmtpCheckFailed;
use Closure;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakeDns;
use Tests\Support\FakeMailServers;
use Tests\TestCase;

/**
 * Step 6 of the web installer: how Kasmin sends its mails, proved with a code to the first administrator – through a mail server, or directly
 * once the checks allow it.
 */
class MailStepTest extends TestCase
{
    use OpensWizardSteps;

    private const array GIVEN = ['KASMIN_MAIL_HOST=mail.example.org', 'KASMIN_MAIL_ENCRYPTION=ssl', 'KASMIN_MAIL_FROM_ADDRESS=camp@example.org', 'KASMIN_MAIL_PASSWORD=from-setup'];

    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropAllTables();
    }

    protected function tearDown(): void
    {
        Schema::dropAllTables();
        RefreshDatabaseState::$migrated = false;
        foreach (self::GIVEN as $variable) {
            putenv(explode('=', $variable)[0]);
        }
        parent::tearDown();
    }

    /**
     * What a button of the step sends with the script of the page.
     *
     * @param  array<string, string|null>  $fields
     * @return TestResponse<Response>
     */
    private function press(string $action, array $fields = []): TestResponse
    {
        return $this->postJson('/install', ['step' => 6, ...self::smtpFields(), ...(str_starts_with($action, 'check:') ? ['check' => substr($action, 6)] : ['action' => $action]), ...$fields]);
    }

    /** @param  TestResponse<Response>  $answer */
    private static function part(TestResponse $answer, string $part): string
    {
        $html = $answer->json('parts.'.$part);

        return is_string($html) ? $html : '';
    }

    private static function sessionText(): string
    {
        return (string) json_encode(session()->all());
    }

    public function test_the_step_asks_for_the_way_and_offers_no_way_around(): void
    {
        $page = $this->wizardStep(6)->assertOk()->assertSee('6 · Sending e-mails')->assertSee('Through a mail server')->assertSee('recommended')->assertSee('Directly from this server')
            ->assertSee('STARTTLS, usually port 587 (also 25)')->assertSee('no encryption')->assertSeeHtml('<option value="tls" selected>')
            ->assertSeeHtml('<strong style="overflow-wrap:anywhere" data-code-to>admin@example.org</strong>')
            ->assertDontSeeHtml('name="mail_test_to"')->assertDontSeeHtml('value="next_unchecked"')->assertDontSeeHtml('id="code"')->assertDontSeeHtml('class="ki-btn" data-next');
        $this->assertMatchesRegularExpression('/name="delivery" value="smtp"\s+checked/', (string) $page->getContent());
        $this->assertMatchesRegularExpression('/name="action" value="send" data-enter/', (string) $page->getContent(), 'the Enter key sends the code');
        $this->wizardStep(6, 'de')->assertSee('6 · E-Mail-Versand')->assertSeeHtml('data-send  >Code senden</button>');

        // Nothing leads on without the code: no choice of "no mail server", no continuing without a check.
        foreach ([['mail' => 'later'], ['action' => 'next_unchecked'], ['mail' => 'given'], ['code' => '123456']] as $try) {
            $this->post('/install', $try + ['step' => 6, 'action' => 'next'] + self::smtpFields())->assertRedirect('/install?step=6#mail-result');
        }
        $this->get('/install?step=7')->assertSeeHtml('data-install-step="6"');
        $this->post('/install', ['step' => 7, 'template' => 'none', 'accounting' => 'no', 'disclaimer' => '1'])->assertRedirect('/install?step=6');
        $this->assertFalse(StagedInstallation::running());
        $this->assertSame([], $this->mailServer->sent);
    }

    public function test_the_code_arrives_in_a_mail_and_leads_on(): void
    {
        $this->wizardStep(6);
        $answer = $this->press('send')->assertOk()->assertJson(['kind' => 'ok', 'text' => 'The mail server works. The code is on its way to admin@example.org.', 'again' => false]);
        $result = self::part($answer, 'mail-result');
        foreach (['autocomplete="one-time-code"', 'data-code-field', 'data-code-state="open"', 'data-wait="60"'] as $html) {
            $this->assertStringContainsString($html, $result);
        }
        $mail = $this->mailServer->sent[0]['mail'];
        $code = $this->mailServer->code();
        $this->assertMatchesRegularExpression('/^[0-9A-HJ-NP-RTV-Z]{3}-[0-9A-HJ-NP-RTV-Z]{3}$/', $code);
        $this->assertSame($code.' is your code for the installation of Kasmin', $mail->getSubject());
        foreach ([(string) $mail->getHtmlBody(), (string) $mail->getTextBody()] as $body) {
            $this->assertStringContainsString($code, $body);
            $this->assertStringContainsString('valid for 30 minutes', $body);
        }
        // Neither the code nor the password is in the session or the answer.
        $digits = str_replace('-', '', $code);
        foreach ([self::sessionText(), (string) $answer->getContent()] as $where) {
            $this->assertStringNotContainsString('secret-Pass#1', $where);
            $this->assertStringNotContainsString($code, $where);
            $this->assertStringNotContainsString('"'.$digits, $where);
            $this->assertStringNotContainsString(hash('sha256', $digits), $where);
        }
        // Loaded again, the page still waits for the code; the password is there without being shown.
        $this->get('/install?step=6')->assertSeeHtml('data-code-state="open"')->assertSee('The code is on its way to admin@example.org.')->assertSee('Entered already.')->assertDontSee('secret-Pass#1');

        // Typed as it stands in the mail or a little different; the password field is empty after loading the page again.
        $this->press('next', ['code' => ' '.strtr(strtolower(str_replace('-', ' ', $code)), ['0' => 'o', '1' => 'i', '5' => 's', 'v' => 'u']).' ', 'smtp_password' => ''])->assertExactJson(['redirect' => url('/install?step=7')]);
        $this->get('/install?step=7')->assertSeeHtml('data-install-step="7"');
        $this->get('/install?step=6')->assertSee('Sending works, and the address admin@example.org is confirmed.')->assertSeeHtml('class="ki-btn" data-next')->assertDontSeeHtml('id="code"');
        $this->press('next', ['smtp_password' => '', 'code' => ''])->assertExactJson(['redirect' => url('/install?step=7')]); // no second code
    }

    public function test_it_works_without_javascript(): void
    {
        $this->wizardStep(6);
        $this->mailServer->failure = new SmtpCheckFailed('login', '535 5.7.8 Authentication failed');
        $send = fn () => $this->post('/install', ['step' => 6, 'action' => 'send'] + self::smtpFields())->assertRedirect('/install?step=6#mail-result');
        $send();
        $page = (string) $this->get('/install?step=6')->assertSee('User name or password is wrong.')->assertSee('535 5.7.8 Authentication failed')->assertSeeHtml('value="smtp.example.org"')->getContent();
        $this->assertSame(1, substr_count($page, 'User name or password is wrong.'));
        $this->assertStringNotContainsString('secret-Pass#1', $page);
        $this->get('/install?step=6')->assertDontSee('User name or password is wrong.'); // said once
        $this->mailServer->failure = null;
        $send();
        $next = fn (string $code) => $this->post('/install', ['step' => 6, 'action' => 'next', 'code' => $code, 'smtp_password' => ''] + self::smtpFields());
        $next('12')->assertRedirect('/install?step=6#mail-result');
        $this->get('/install?step=6')->assertSee('The code has six characters, e.g. K7M-2QX.');
        $next($this->mailServer->code())->assertRedirect('/install?step=7');
    }

    public function test_an_error_of_the_mail_server_is_said_in_plain_words_and_nothing_is_lost(): void
    {
        $this->wizardStep(6);
        $said = 'Failed to authenticate on SMTP server with username "camp@example.org": 535 5.7.8 Authentication failed';
        $this->mailServer->failure = new SmtpCheckFailed('login', $said);
        $answer = $this->press('send')->assertJson(['kind' => 'problem', 'text' => 'User name or password is wrong. The user name is often the whole e-mail address.']);
        $this->assertStringContainsString(e($said), self::part($answer, 'mail-result'));
        $this->assertStringNotContainsString('id="code"', self::part($answer, 'mail-result'));
        $this->mailServer->failure = new SmtpCheckFailed('send', '550 5.7.1 Sender address rejected', ['from_address' => 'camp@example.org'], 'admin@example.org');
        $this->press('send')->assertJson(['text' => 'The server sends no mails from “camp@example.org”. Take the address of the mailbox.']);
        // Failures are no mails: they do not count for the limit.
        for ($i = 0; $i < 6; $i++) {
            $this->press('send')->assertJson(['text' => 'The server sends no mails from “camp@example.org”. Take the address of the mailbox.']);
        }
        $this->mailServer->failure = null;
        $this->press('send', ['smtp_password' => ''])->assertJson(['kind' => 'ok']);
        $this->assertSame('secret-Pass#1', $this->mailServer->sent[0]['smtp']['password'], 'the password of the first try');
    }

    public function test_wrong_fields_are_said_at_the_fields(): void
    {
        $this->wizardStep(6);
        $answer = $this->press('send', ['smtp_host' => 'https://smtp.example.org:465', 'smtp_encryption' => 'plain', 'smtp_port' => '99999', 'mail_from_address' => 'no'])
            ->assertJson(['kind' => 'problem', 'text' => 'Please check the marked fields.']);
        $fields = $answer->json('fields');
        $this->assertIsArray($fields);
        $this->assertEqualsCanonicalizing(['smtp_host', 'smtp_encryption', 'smtp_port', 'mail_from_address'], array_keys($fields));
        $this->assertSame('The server is a host name such as smtp.example.org (without https:// and without a port).', $fields['smtp_host']);
        $this->press('send', ['smtp_host' => '', 'mail_from_address' => ''])->assertJsonStructure(['fields' => ['smtp_host', 'mail_from_address']]);
        $this->assertSame([], $this->mailServer->sent);
        $this->post('/install', ['step' => 6, 'action' => 'send', 'smtp_host' => 'https://wrong'] + self::smtpFields());
        $this->get('/install?step=6')->assertSeeHtml('value="https://wrong"')->assertSeeHtml('id="smtp_host-error" data-field-error="smtp_host" >');
    }

    public function test_a_wrong_code_can_be_corrected_a_few_times(): void
    {
        $this->wizardStep(6);
        $this->press('send');
        $right = $this->mailServer->code();
        $wrong = $right === '111-111' ? '222222' : '111111';
        $this->press('next', ['code' => '12345'])->assertJson(['fields' => ['code' => 'The code has six characters, e.g. K7M-2QX.']]);
        foreach (['You have 4 more tries.', 'You have 3 more tries.', 'You have 2 more tries.', 'You have one more try.'] as $left) {
            $this->press('next', ['code' => $wrong])->assertJson(['kind' => 'problem', 'fields' => ['code' => 'The code is not right. '.$left]]);
        }
        $this->press('next', ['code' => $wrong])->assertJson(['text' => 'The code was wrong too often and is no longer valid. Please have a new one sent.']);
        $this->press('next', ['code' => $right])->assertJson(['text' => 'Please have a code sent first.']);
        $this->press('send')->assertJson(['kind' => 'ok']); // at once: there is no code any more
        $this->press('next', ['code' => $this->mailServer->code()])->assertJsonPath('redirect', url('/install?step=7'));
    }

    public function test_a_code_is_valid_for_half_an_hour(): void
    {
        $this->wizardStep(6);
        $this->press('send');
        $code = $this->mailServer->code();
        $this->travel(31)->minutes();
        $this->get('/install?step=6')->assertDontSeeHtml('id="code"')->assertSeeHtml('data-code-state="none"');
        $this->press('next', ['code' => $code])->assertJson(['kind' => 'problem', 'text' => 'The code has expired, it was valid for 30 minutes. Please have a new one sent.']);
    }

    public function test_a_code_proves_only_the_data_it_was_sent_with(): void
    {
        $this->wizardStep(6);
        $this->press('send');
        $code = $this->mailServer->code();
        foreach ([['smtp_host' => 'other.example.org'], ['smtp_port' => '25'], ['smtp_encryption' => 'ssl'], ['smtp_username' => 'x'], ['smtp_password' => 'other'], ['mail_from_address' => 'x@example.org'], ['mail_from_name' => 'X']] as $change) {
            $answer = $this->press('next', ['code' => $code] + $change)->assertJson(['text' => 'The data have changed. Please have a new code sent.']);
            $this->assertStringContainsString('data-code-state="none"', self::part($answer, 'mail-result'));
        }
        $this->press('next', ['code' => $code])->assertJsonPath('redirect', url('/install?step=7')); // changed back

        // Another address in step 5, or another server afterwards: the proof is gone, and step 7 closed.
        $this->press('back', ['smtp_port' => '25'])->assertRedirect('/install?step=5');
        $this->get('/install?step=7')->assertSeeHtml('data-install-step="6"')->assertSeeHtml('value="25"');
        $this->press('back')->assertRedirect('/install?step=5');
        $this->get('/install?step=7')->assertSeeHtml('data-install-step="7"');
        $this->post('/install', ['step' => 5, 'admin_first_name' => 'Alex', 'admin_last_name' => 'Example', 'admin_email' => 'other@example.org'])->assertRedirect('/install?step=6');
        $this->get('/install?step=7')->assertSeeHtml('data-install-step="6"')->assertSee('other@example.org')->assertSeeHtml('value="smtp.example.org"');
        $this->press('next', ['code' => $code])->assertJson(['text' => 'Please have a code sent first.']);
        $this->press('send');
        $this->assertSame('other@example.org', $this->mailServer->sent[1]['to']);
    }

    public function test_a_second_code_waits_a_minute_and_the_first_one_stays_valid(): void
    {
        $this->wizardStep(6);
        $this->press('send');
        $first = $this->mailServer->code();
        // A double click, or somebody impatient.
        $answer = $this->press('send')->assertJson(['kind' => 'notice']);
        $text = $answer->json('text');
        $this->assertMatchesRegularExpression('/^A code has just gone to admin@example\.org\. In \d+ seconds you can send a new one\.$/', is_string($text) ? $text : '');
        $this->assertCount(1, $this->mailServer->sent);
        $this->travel(61)->seconds();
        $this->press('send')->assertJson(['kind' => 'ok']);
        $this->assertCount(2, $this->mailServer->sent);
        // The first mail was held back by a server that lets strangers wait: its code counts as well.
        $this->press('next', ['code' => $first])->assertJsonPath('redirect', url('/install?step=7'));
    }

    public function test_nobody_can_flood_an_address_through_an_open_installer(): void
    {
        $this->wizardStep(6);
        $again = function (string $to): TestResponse {
            $this->flushSession(); // another browser each time
            $this->get('/install?lang=en&token='.self::INSTALL_TOKEN);
            $this->post('/install', ['step' => 4, 'locale' => 'en', 'organisation' => 'X', 'public_url' => 'https://club.example.org']);
            $this->post('/install', ['step' => 5, 'admin_first_name' => 'A', 'admin_last_name' => 'B', 'admin_email' => $to])->assertRedirect('/install?step=6');

            return $this->press('send');
        };
        for ($i = 0; $i < 5; $i++) {
            $again($i % 2 === 0 ? 'victim@example.org' : 'Victim@Example.org')->assertJson(['kind' => 'ok']);
        }
        $again('victim@example.org')->assertJson(['kind' => 'problem', 'text' => 'Several codes have gone to victim@example.org already. Look in the spam folder, and try again in 15 minutes.']);
        $this->assertCount(5, $this->mailServer->sent);
        for ($i = 0; $i < 15; $i++) {
            $again('person'.$i.'@example.org')->assertJson(['kind' => 'ok']);
        }
        $again('last@example.org')->assertJson(['kind' => 'problem', 'text' => 'Very many codes have gone out already. Try again in 60 minutes.']);
        $this->travel(61)->minutes();
        $again('victim@example.org')->assertJson(['kind' => 'ok']);
    }

    /** Another request of this browser is at work for a second. */
    private function whileAnotherRequestRuns(): void
    {
        $this->withCredentials()->withCookie(config()->string('session.cookie'), session()->getId());
        $store = Cache::store('file')->getStore();
        $this->assertInstanceOf(LockProvider::class, $store);
        $this->assertTrue($store->lock('install-mail|'.session()->getId(), 1)->get());
    }

    public function test_a_second_click_waits_and_sees_what_the_first_one_did(): void
    {
        $this->wizardStep(6);
        $this->press('send')->assertJson(['kind' => 'ok']);
        session()->put('install_mail.sent_at', time() - 61); // alone, it would send another one (time that stands still would hold the lock for good)
        session()->save();
        $this->whileAnotherRequestRuns();
        $answer = $this->press('send')->assertJson(['kind' => '']);
        $this->assertStringContainsString('data-code-state="open"', self::part($answer, 'mail-result'));
        $this->assertCount(1, $this->mailServer->sent);
    }

    public function test_a_click_that_waited_for_something_else_does_its_own_work(): void
    {
        $this->wizardStep(6);
        $this->press('send');
        $this->whileAnotherRequestRuns(); // the sending
        $this->press('next', ['code' => $this->mailServer->code()])->assertJsonPath('redirect', url('/install?step=7'));
        $this->whileAnotherRequestRuns();
        $this->press('send', ['smtp_host' => 'other.example.org'])->assertJson(['kind' => 'ok']);

        // Too late for a mail within this request: the page sends the click once more, and without a script it says so.
        $this->whileAnotherRequestRuns();
        $this->withServerVariables(['REQUEST_TIME_FLOAT' => microtime(true) - 12]);
        $this->press('send', ['smtp_host' => 'third.example.org'])->assertJson(['kind' => 'notice', 'again' => true, 'text' => 'Kasmin was still busy with the request before. Please click once more.']);
        $this->assertCount(2, $this->mailServer->sent);
    }

    /**
     * What the file of the session holds, and what another request writes into it.
     *
     * @param  (Closure(array<array-key, mixed>): array<array-key, mixed>)|null  $change
     */
    private static function stored(?Closure $change = null): string
    {
        $file = config()->string('session.files').'/'.session()->getId();
        if ($change !== null) {
            $session = json_decode((string) file_get_contents($file), true);
            self::assertIsArray($session);
            file_put_contents($file, json_encode($change($session)));
        }

        return (string) file_get_contents($file);
    }

    public function test_a_server_that_does_not_confirm_in_time_leaves_the_code_valid(): void
    {
        $this->wizardStep(6);
        $this->mailServer->failure = new SmtpCheckFailed('send', 'Connection to "smtp.example.org:587" timed out.', to: 'admin@example.org', unsure: true);
        $answer = $this->press('send')->assertJson(['kind' => 'unsure', 'text' => 'The server did not confirm that it got the mail. If the code arrives, enter it here.']);
        $result = self::part($answer, 'mail-result');
        $this->assertStringContainsString('id="code"', $result);
        $this->assertStringNotContainsString('data-code-on-its-way', $result, 'one message, and not that it is on its way');
        $this->press('next', ['code' => $this->mailServer->code()])->assertJsonPath('redirect', url('/install?step=7'));
        // Such mails count: they may all have arrived.
        for ($i = 0; $i < 4; $i++) {
            $this->travel(61)->seconds();
            $this->press('send', ['smtp_port' => (string) (1000 + $i)])->assertJson(['kind' => 'unsure']);
        }
        $this->press('send', ['smtp_port' => '2000'])->assertJson(['kind' => 'problem']);
        $this->assertCount(5, $this->mailServer->sent);
    }

    public function test_a_request_that_is_ended_while_the_mail_goes_out_leaves_the_code_valid(): void
    {
        $this->wizardStep(6);
        $stored = '';
        $this->mailServer->meanwhile = function () use (&$stored): void {
            $stored = self::stored();
        };
        $this->press('send');
        $session = json_decode($stored, true);
        $this->assertCount(1, (array) data_get($session, 'install_mail.codes'), 'written before the mail server is asked');
        $this->assertSame('The server did not confirm that it got the mail. If the code arrives, enter it here.', data_get($session, 'install_mail.said.text'));
        $this->assertStringNotContainsString(str_replace(' ', '', $this->mailServer->code()), $stored);
    }

    public function test_a_certain_failure_takes_only_its_own_code_back(): void
    {
        $this->wizardStep(6);
        $this->press('send');
        $code = $this->mailServer->code();
        $this->travel(61)->seconds();
        $this->mailServer->failure = new SmtpCheckFailed('send', '554 5.7.1 Message contains a virus');
        $this->press('send')->assertJson(['kind' => 'problem', 'text' => 'The login worked, but the server refused the mail.']);
        $this->press('next', ['code' => $code])->assertJsonPath('redirect', url('/install?step=7'));
    }

    public function test_the_address_changed_while_a_request_works_stays_changed(): void
    {
        $this->wizardStep(6);
        $this->mailServer->meanwhile = fn (): string => self::stored(fn (array $session): array => array_replace_recursive($session, // step 5 in the same browser
            ['install_wizard' => ['data' => ['admin_email' => 'right@example.org', 'admin_last_name' => 'Corrected']]]));
        $this->press('send')->assertExactJson(['redirect' => url('/install')]);
        $session = json_decode(self::stored(), true);
        $this->assertSame(['right@example.org', 'Corrected'], [data_get($session, 'install_wizard.data.admin_email'), data_get($session, 'install_wizard.data.admin_last_name')]);
        $this->assertEmpty(data_get($session, 'install_mail.codes'), 'the code went to somebody else');
        $this->assertNull(data_get($session, 'install_mail.said'));
        $this->assertSame('smtp.example.org', data_get($session, 'install_mail.typed.smtp_host'), 'what was typed stays');
    }

    public function test_an_address_or_a_sender_no_mail_server_takes_is_said_at_the_field(): void
    {
        $this->network();
        $this->wizardStep(6);
        $said = ['kind' => 'problem', 'fields' => ['mail_from_address' => 'Umlauts and special letters such as “ü” are not possible before the @. Please use another address.']];
        $this->press('send', ['mail_from_address' => 'büro@example.org'])->assertOk()->assertJson($said);
        $this->directly('send', ['mail_from_address' => 'büro@verein.example'])->assertOk()->assertJson($said);
        $this->press('send', ['mail_from_address' => 'office@büro.example'])->assertJson(['kind' => 'ok']); // the domain may have them
        $this->post('/install', ['step' => 5, 'admin_first_name' => 'A', 'admin_last_name' => 'B', 'admin_email' => 'jürgen@example.org'])->assertSessionHasErrors('admin_email');
    }

    public function test_an_unexpected_failure_is_a_message_and_costs_nothing(): void
    {
        $this->wizardStep(6);
        $this->mailServer->meanwhile = fn () => throw new RuntimeException('Something nobody thought of');
        for ($i = 0; $i < 7; $i++) {
            $this->press('send')->assertOk()->assertJson(['kind' => 'problem', 'text' => 'The code could not be sent. Please check the data and try again.']);
        }
        $this->mailServer->meanwhile = null;
        $this->press('send')->assertJson(['kind' => 'ok']);
    }

    public function test_a_password_goes_only_to_the_server_and_the_user_it_was_typed_for(): void
    {
        $this->wizardStep(6);
        $this->press('send')->assertJson(['kind' => 'ok']);
        foreach ([['smtp_host' => 'elsewhere.example'], ['smtp_username' => 'other@example.org']] as $change) {
            $answer = $this->press('send', ['smtp_password' => ''] + $change)->assertJson(['kind' => 'problem', 'fields' => ['smtp_password' => 'No password is known for this server and user name. Please enter it.']]);
            $this->assertStringNotContainsString('Entered already.', (string) $this->get('/install?step=6')->getContent());
        }
        $this->assertCount(1, $this->mailServer->sent);
        $this->press('next', ['smtp_password' => '', 'smtp_host' => 'SMTP.example.org.', 'code' => $this->mailServer->code()])->assertJson(['text' => 'The data have changed. Please have a new code sent.']);
        $this->press('next', ['smtp_password' => '', 'code' => $this->mailServer->code()])->assertJsonPath('redirect', url('/install?step=7'));
        $this->press('send', ['smtp_password' => '', 'smtp_host' => 'elsewhere.example', 'smtp_username' => ''])->assertJson(['kind' => 'ok']); // a server without a login gets none
        $this->assertSame([false, true], array_map(fn (array $mail): bool => $mail['smtp']['password'] === null, $this->mailServer->sent));
    }

    public function test_the_password_of_the_environment_goes_only_to_its_server(): void
    {
        foreach (self::GIVEN as $variable) {
            putenv($variable);
        }
        $this->wizardStep(6);
        $this->press('send', ['smtp_host' => 'elsewhere.example', 'smtp_password' => ''])->assertJsonStructure(['fields' => ['smtp_password']]);
        $this->assertSame([], $this->mailServer->sent);
        $this->press('send', ['smtp_host' => 'mail.example.org', 'smtp_password' => ''])->assertJson(['kind' => 'ok']);
        $this->assertSame('from-setup', data_get($this->mailServer->sent, '0.smtp.password'));
        putenv('KASMIN_MAIL_USERNAME=camp@example.org');
        try {
            $this->assertNull(InstallMail::givenPassword('mail.example.org', 'other@example.org'));
            $this->assertSame('from-setup', InstallMail::givenPassword('MAIL.example.org', 'camp@example.org'));
        } finally {
            putenv('KASMIN_MAIL_USERNAME');
        }
        // On the command line whoever types the server owns the environment as well.
        $this->assertSame('from-setup', InstallMail::settings(['smtp_host' => 'elsewhere.example'], environment: true)['password']);
    }

    public function test_only_the_code_is_missing_is_said_only_when_it_is_true(): void
    {
        foreach (['KASMIN_MAIL_HOST=mail.example.org', 'KASMIN_MAIL_USERNAME=camp@example.org'] as $variable) {
            putenv($variable);
        }
        try {
            $this->wizardStep(6)->assertSeeHtml('value="mail.example.org"')->assertDontSeeHtml('data-mail-given');
            putenv('KASMIN_MAIL_FROM_ADDRESS=camp@example.org');
            $this->get('/install?step=6')->assertDontSeeHtml('data-mail-given');
            putenv('KASMIN_MAIL_PASSWORD=from-setup');
            $this->get('/install?step=6')->assertSeeHtml('data-mail-given');
        } finally {
            putenv('KASMIN_MAIL_USERNAME');
        }
        // Without a domain there are no proposals for the sender, and no word that announces them.
        $this->wizardStep(6, data: ['public_url' => 'https://192.0.2.7'])->assertSeeHtml('data-sender-suggestions  hidden');
    }

    public function test_the_data_of_the_set_up_script_or_a_container_fill_the_step(): void
    {
        foreach (self::GIVEN as $variable) {
            putenv($variable);
        }
        $this->wizardStep(6)->assertSeeHtml('data-mail-given')->assertSee('Only the code is missing')->assertSeeHtml('value="mail.example.org"')->assertSeeHtml('value="465"')
            ->assertSeeHtml('<option value="ssl" selected>')->assertSeeHtml('value="camp@example.org"')->assertSee('Has been given already.')->assertDontSee('from-setup');
        $given = ['smtp_host' => 'mail.example.org', 'smtp_port' => '465', 'smtp_encryption' => 'ssl', 'smtp_password' => ''];
        $this->press('next', $given)->assertJson(['text' => 'Please have a code sent first.']); // given is not proved
        $this->press('send', $given)->assertJson(['kind' => 'ok']);
        $this->assertSame(['mail.example.org', 465, 'from-setup'], [$this->mailServer->sent[0]['smtp']['host'], $this->mailServer->sent[0]['smtp']['port'], $this->mailServer->sent[0]['smtp']['password']]);
        $this->press('next', $given + ['code' => $this->mailServer->code()])->assertJsonPath('redirect', url('/install?step=7'));
    }

    private FakeMailServers $servers;

    // --- Directly ---------------------------------------------------------------------------------------------------------------

    /** @param  array<string, string>  $servers  as FakeMailServers::$says */
    private function network(array $servers = ['mx.example.org' => 'fine']): FakeDns
    {
        $dns = new FakeDns([
            'verein.example' => ['TXT' => ['v=spf1 mx -all'], 'MX' => ['10 server.verein.example']],
            'server.verein.example' => ['A' => ['203.0.113.25']],
            '25.113.0.203.in-addr.arpa' => ['PTR' => ['server.verein.example']],
            'example.org' => ['MX' => ['10 mx.example.org'], 'TXT' => []], 'mx.example.org' => ['A' => ['192.0.2.10']],
            'gmail.com' => ['MX' => ['5 mx.google.example']], 'mx.google.example' => ['A' => ['192.0.2.20']],
        ]);
        $this->app->instance(DnsResolver::class, $dns);
        $this->app->instance(SmtpConnector::class, $this->servers = new FakeMailServers($servers));

        return $dns;
    }

    /**
     * @param  array<string, string>  $fields
     * @return TestResponse<Response>
     */
    private function directly(string $action, array $fields = []): TestResponse
    {
        return $this->press($action, $fields + ['delivery' => 'direct', 'smtp_host' => '', 'smtp_password' => '', 'mail_from_address' => 'office@verein.example', 'mail_from_name' => 'Club']);
    }

    public function test_direct_delivery_is_checked_first_and_sends_no_code_as_long_as_it_does_not_work(): void
    {
        $dns = $this->network();
        $dns->set('verein.example', 'TXT', ['v=spf1 include:spf.newsletter.example -all']);
        $dns->records['spf.newsletter.example'] = ['TXT' => ['v=spf1 ip4:198.51.100.1 -all']];
        $this->wizardStep(6);
        $answer = $this->directly('check:all')->assertJson(['kind' => '']);
        $checks = self::part($answer, 'mail-direct');
        foreach (['data-mail-check="port" data-status="ok"', 'data-mail-check="spf" data-status="error"', 'v=spf1 include:spf.newsletter.example -all', '<mark>mx</mark>', 'name="check" value="spf"', 'v=DMARC1; p=none', 'data-dns-later'] as $html) {
            $this->assertStringContainsString($html, $checks);
        }
        $this->assertMatchesRegularExpression('/name="dkim" value="1"\s+id="dkim"/', $checks, 'recommended, but not ticked');
        $this->assertFileDoesNotExist(InstallDkimKey::file());

        $this->directly('send')->assertJson(['kind' => 'problem', 'text' => 'No code has gone out yet. '.__('mail_check.summary.none', [], 'en')]);
        $this->assertStringContainsString('data-code-state="none"', self::part($this->directly('next', ['code' => '123456']), 'mail-result'));

        // The person changes the record: "Send code" looks again by itself.
        $dns->set('verein.example', 'TXT', ['v=spf1 mx include:spf.newsletter.example -all']);
        $servers = $this->servers;
        $this->directly('send')->assertJson(['kind' => 'ok', 'text' => 'The mail server of your address took the mail. The code is on its way to admin@example.org.']);
        $this->assertSame([], $this->mailServer->sent, 'no mail server in between');
        $this->directly('next', ['code' => $servers->code()])->assertJsonPath('redirect', url('/install?step=7'));
        $this->finish();

        $account = MailAccount::main();
        $this->assertSame(['direct', 'office@verein.example', 'Club', 'off', null], [$account?->delivery, $account?->from_address, $account?->from_name, $account?->dkim_state, $account?->dkim_private_key]);
        $this->assertTrue($account?->directReport()?->canSend());
        $this->assertNull(Logins::unconfirmed(Person::query()->sole()));
    }

    public function test_with_port_25_closed_the_way_out_is_the_mail_server(): void
    {
        $this->network([]);
        $this->wizardStep(6);
        $answer = $this->directly('check:all');
        $checks = self::part($answer, 'mail-direct');
        $this->assertStringContainsString('data-use-mail-server', $checks);
        $this->assertStringContainsString('Blocked. Your hosting does not allow sending directly.', $checks);
        $this->assertStringNotContainsString('data-mail-check="spf"', $checks, 'nothing else matters then');
        // "Send code" hides only while "directly" is chosen, by CSS: without JavaScript it is there as soon as the mail server is.
        $this->assertMatchesRegularExpression('/data-send\s+data-blocked\s*>/', self::part($answer, 'mail-result'));
        $this->get('/install?step=6')->assertSeeHtml('form:has([name=delivery][value=direct]:checked) [data-blocked] { display: none; }');
        $this->directly('send')->assertJson(['kind' => 'problem', 'text' => 'No code has gone out yet. '.__('mail_check.summary.port', [], 'en')]);
        // Without JavaScript the button brings the step back with the mail server chosen.
        $this->post('/install', ['step' => 6, 'action' => 'use_server', 'delivery' => 'direct', 'mail_from_address' => 'office@verein.example'])->assertRedirect('/install?step=6#mail-result');
        $this->assertMatchesRegularExpression('/value="smtp"\s+checked/', (string) $this->get('/install?step=6')->getContent());
    }

    public function test_without_a_sender_the_checks_take_the_proposal(): void
    {
        $this->network();
        $this->wizardStep(6);
        $this->post('/install', ['step' => 6, 'check' => 'all', 'delivery' => 'direct', 'mail_from_address' => ''])->assertRedirect('/install?step=6#mail-direct');
        $this->get('/install?step=6')->assertSeeHtml('value="kasmin@example.org"')->assertSee('There is no SPF record for example.org.');
        $this->directly('check:all', ['mail_from_address' => 'kasmin@intranet'])->assertJsonStructure(['fields' => ['mail_from_address']]);
        $this->directly('check:dkim', ['dkim' => '1', 'dkim_selector' => 'not valid'])->assertJson(['fields' => ['dkim_selector' => 'The selector may only contain letters, digits and hyphens.']]);
    }

    public function test_kasmin_makes_the_dkim_key_and_keeps_it_for_whoever_comes_back(): void
    {
        $dns = $this->network();
        $dns->set('verein.example', 'TXT', ['v=spf1 -all']);
        $this->wizardStep(6);
        $answer = $this->directly('check:dkim', ['dkim' => '1'])->assertJson(['kind' => '', 'fields' => []]);
        $key = (new InstallDkimKey)->for('verein.example');
        $checks = self::part($answer, 'mail-direct');
        $this->assertSame(DkimKey::proposedSelector(), $key->selector);
        $this->assertStringContainsString($key->record(), $checks);
        $this->assertStringContainsString('It stays the same, even if you go on later.', $checks);
        $this->assertStringContainsString('data-mail-check="dkim" data-status="error" data-code="missing"', $checks);

        // The private key is nowhere in clear text: not in the answer, the session or its file.
        $secret = substr((string) preg_replace('/-----[^-]+-----|\s/', '', $key->private), 40, 60);
        $file = (string) file_get_contents(InstallDkimKey::file());
        foreach ([(string) $answer->getContent(), self::sessionText(), $file] as $where) {
            $this->assertStringNotContainsString($secret, stripslashes($where));
            $this->assertStringNotContainsString('PRIVATE KEY', $where);
        }
        $this->assertSame('0600', substr(sprintf('%o', fileperms(InstallDkimKey::file())), -4));

        // Another name of the key; unticked and ticked again; another browser, days later: always the same key.
        $this->directly('check:dkim', ['dkim' => '1', 'dkim_selector' => 'club1']);
        $this->directly('check:all');
        $this->flushSession();
        $this->travel(3)->days();
        $this->wizardStep(6);
        $checks = self::part($this->directly('check:dkim', ['dkim' => '1']), 'mail-direct');
        $this->assertStringContainsString($key->record(), $checks);
        $this->assertStringContainsString('club1._domainkey', $checks);
        $this->assertStringContainsString('value="club1"', $checks);

        // The record is there: DKIM alone is enough, and Kasmin signs from the first mail on.
        $dns->set('club1._domainkey.verein.example', 'TXT', [$key->record()]);
        $servers = $this->servers;
        $dkim = ['dkim' => '1', 'dkim_selector' => 'club1'];
        $this->directly('send', $dkim)->assertJson(['kind' => 'ok']);
        $this->assertStringContainsString('DKIM-Signature:', $servers->mails[0]);
        $this->assertStringContainsString('s=club1', $servers->mails[0]);
        // Without the signature it is another way of sending.
        $this->directly('next', ['code' => $servers->code()])->assertJson(['text' => 'The data have changed. Please have a new code sent.']);
        $this->directly('next', $dkim + ['code' => $servers->code()])->assertJsonPath('redirect', url('/install?step=7'));
        $this->finish();
        $account = MailAccount::main();
        $this->assertSame(['active', 'club1', $key->private], [$account?->dkim_state, $account?->dkim_selector, $account?->dkim_private_key]);
        $this->assertStringNotContainsString($secret, (string) json_encode(DB::table('mail_accounts')->get()));
        $this->assertFileDoesNotExist(InstallDkimKey::file());
    }

    public function test_a_key_that_cannot_be_read_any_more_is_replaced_and_said(): void
    {
        $this->network();
        $this->wizardStep(6);
        @mkdir(dirname(InstallDkimKey::file()), 0700, true);
        file_put_contents(InstallDkimKey::file(), json_encode(['private' => 'of another APP_KEY', 'selector' => 'old', 'at' => time()]));
        $this->assertStringContainsString('The earlier key could no longer be read.', self::part($this->directly('check:dkim', ['dkim' => '1']), 'mail-direct'));
        $this->assertStringContainsString('The earlier key could no longer be read.', self::part($this->directly('check:dkim', ['dkim' => '1']), 'mail-direct'));
    }

    public function test_a_waiting_dkim_record_does_not_stop_who_has_spf(): void
    {
        $this->network();
        $this->wizardStep(6);
        $servers = $this->servers;
        $dkim = ['dkim' => '1', 'dkim_selector' => 'club1'];
        $this->directly('send', $dkim)->assertJson(['kind' => 'ok']);
        $this->assertStringNotContainsString('DKIM-Signature:', $servers->mails[0], 'unsigned until the DNS has the key');
        $this->directly('next', $dkim + ['code' => $servers->code()])->assertJsonPath('redirect', url('/install?step=7'));
        $this->finish();
        $this->assertSame(['waiting', 'club1'], [MailAccount::main()?->dkim_state, MailAccount::main()?->dkim_selector]);
    }

    public function test_a_mail_server_that_refuses_the_mail_is_said(): void
    {
        $this->network();
        $this->wizardStep(6);
        $this->servers->refusal = '451 4.7.1 Greylisted, please try again later';
        $this->directly('send')->assertJson(['kind' => 'problem', 'text' => __('mail.direct_problem.later', ['domain' => 'example.org'], 'en')]);
        $this->servers->refusal = '550 5.7.1 Service unavailable, client host blocked using a block list';
        $this->directly('send')->assertJson(['text' => 'The mail server of your address does not trust this server. Check the server name, SPF and DKIM, or send through a mail server. If you have just changed something in the DNS, other mail servers may see it only after an hour.']);
    }

    public function test_a_recipient_server_that_does_not_confirm_leaves_the_code_valid(): void
    {
        $this->network();
        $this->wizardStep(6);
        $this->servers->silentAfterTheMail = true;
        $this->directly('send')->assertJson(['kind' => 'unsure']);
        $this->directly('next', ['code' => $this->servers->code()])->assertJsonPath('redirect', url('/install?step=7'));
    }

    private function finish(): void
    {
        $this->post('/install', ['step' => 7, 'action' => 'next', 'template' => 'none', 'accounting' => 'no', 'disclaimer' => '1'])->assertRedirect('/install');
        $this->assertStringNotContainsString('PRIVATE KEY', (string) file_get_contents(StagedInstallation::file()));
        $this->assertInstalled($this->runInstallation());
    }
}

<?php

namespace Tests\Feature\Install;

use App\Support\Install\InstallDkimKey;
use App\Support\Install\NetworkLookup;
use App\Support\Install\StagedInstallation;
use App\Support\Mail\SmtpCheck;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakeSmtpCheck;

/**
 * The web installer shows one step at a time (4 organisation, 5 administrator, 6 sending e-mails, 7 content); a test opens a
 * later step as if the steps before were done. The mails go to a mail server of the tests, which knows the code.
 */
trait OpensWizardSteps
{
    protected FakeSmtpCheck $mailServer;

    protected function setUpOpensWizardSteps(): void
    {
        $this->app->instance(SmtpCheck::class, $this->mailServer = new FakeSmtpCheck);
        InstallDkimKey::forget();
    }

    /** @return array<string, string> a mail server as somebody types it in */
    protected static function smtpFields(): array
    {
        return ['delivery' => 'smtp', 'smtp_host' => 'smtp.example.org', 'smtp_port' => '587', 'smtp_encryption' => 'tls', 'smtp_username' => 'camp@example.org', 'smtp_password' => 'secret-Pass#1',
            'mail_from_address' => 'camp@example.org', 'mail_from_name' => ''];
    }

    /**
     * Before the installation the session is kept in files (EnsureSchemaIsCompatible), so the steps before are sent as a person
     * would: organisation, the administrator, the mail server with the code from the mail.
     *
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    protected function wizardStep(int $step, string $lang = 'en', array $data = [], ?string $token = null): TestResponse
    {
        $token ??= self::INSTALL_TOKEN;
        $this->withoutMiddleware(ThrottleRequests::class); // the installer allows some requests a minute per address
        Cache::store('file')->flush(); // and some codes per address
        if (! app()->bound(NetworkLookup::class)) {
            app()->instance(NetworkLookup::class, new FakeNetwork); // The proposals of step 6 without the DNS
        }
        $answers = [
            4 => ['locale' => $lang, 'organisation' => 'Example Camp', 'public_url' => 'https://club.example.org'],
            5 => ['admin_first_name' => 'Alex', 'admin_last_name' => 'Example', 'admin_email' => 'admin@example.org'],
            6 => self::smtpFields(),
        ];
        $this->get('/install?lang='.$lang.'&token='.$token);
        foreach ($answers as $done => $fields) {
            if ($done >= $step) {
                break;
            }
            $fields = ['token' => $token, 'step' => $done, ...$fields, ...$data];
            if ($done === 6) {
                $this->post('/install', ['action' => 'send'] + $fields)->assertRedirect('/install?step=6#mail-result');
                $fields['code'] = $this->mailServer->code();
            }
            $this->post('/install', ['action' => 'next'] + $fields)->assertRedirect('/install?step='.($done + 1));
        }

        return $this->get('/install?step='.$step.'&lang='.$lang);
    }

    /**
     * The whole installation in the browser: every step is sent with these answers (those left out as usual), then the stages run.
     * Returns the last answer of the stages, see assertInstalled() – or the answer of the step that was refused.
     *
     * @param  array<string, mixed>  $answers
     * @return TestResponse<Response>
     */
    protected function installInSteps(array $answers = [], ?string $token = null): TestResponse
    {
        $this->wizardStep(7, 'en', $answers, $token)->assertOk();
        $response = $this->post('/install', ['step' => 7, 'action' => 'next', ...$answers] + ['template' => 'none', 'accounting' => 'no', 'disclaimer' => '1']);

        return StagedInstallation::running() ? $this->runInstallation() : $response;
    }

    /**
     * The installation is done, and its last page says all this.
     *
     * @param  TestResponse<Response>  $response
     */
    protected function assertInstalled(TestResponse $response, string ...$texts): void
    {
        $this->assertSame('done', $response->json('phase'), (string) $response->getContent());
        $html = $response->json('html');
        foreach (['Kasmin is installed', ...$texts] as $text) {
            $this->assertStringContainsString($text, is_string($html) ? $html : '');
        }
    }

    /**
     * Runs the stages of the installation as the page does (POST /install/run) until it is done; the last answer holds
     * the last page.
     *
     * @return TestResponse<Response>
     */
    protected function runInstallation(int $limit = 500): TestResponse
    {
        for ($i = 0; $i < $limit; $i++) {
            $response = $this->postJson('/install/run');
            $phase = $response->json('phase');
            if (in_array($phase, ['done', 'error', 'none'], true)) {
                return $response;
            }
        }
        $this->fail('The installation did not end after '.$limit.' stages.');
    }
}

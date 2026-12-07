<?php

namespace Tests\Feature\Install;

use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * N2: the web installer shows one step at a time (4 organisation, 5 mail server, 6 administrator, 7 content); a test opens a
 * later step as if the steps before were done.
 */
trait OpensWizardSteps
{
    /**
     * Before the installation the session is kept in files (EnsureSchemaIsCompatible), so the steps before are sent as a person
     * would: organisation, no mail server for now, the administrator.
     *
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    protected function wizardStep(int $step, string $lang = 'en', array $data = [], ?string $token = null): TestResponse
    {
        $token ??= self::INSTALL_TOKEN;
        $this->withoutMiddleware(ThrottleRequests::class); // the installer allows 10 requests a minute per address
        $answers = [
            4 => ['locale' => $lang, 'organisation' => 'Example Camp', 'public_url' => 'https://camp.example.org'],
            5 => ['mail' => 'later'],
            6 => ['admin_name' => 'Alex Example', 'admin_email' => 'admin@example.org'],
        ];
        $this->get('/install?lang='.$lang.'&token='.$token);
        foreach ($answers as $done => $fields) {
            if ($done < $step) {
                $this->post('/install', ['token' => $token, 'step' => $done, 'action' => 'next', ...$fields, ...$data])->assertRedirect('/install?step='.($done + 1));
            }
        }

        return $this->get('/install?step='.$step.'&lang='.$lang);
    }
}

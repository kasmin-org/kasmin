<?php

namespace Tests\Feature\System;

use Tests\TestCase;

/**
 * The tests never send real mails, also where the environment names a mail server (e.g. the development container of
 * compose.dev.yaml, which sets MAIL_MAILER=smtp): phpunit.xml forces the array mailer.
 */
class TestEnvironmentTest extends TestCase
{
    public function test_mails_are_never_sent_for_real_in_tests(): void
    {
        $this->assertSame('array', config('mail.default'));
    }
}

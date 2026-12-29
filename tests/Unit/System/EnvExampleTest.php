<?php

namespace Tests\Unit\System;

use PHPUnit\Framework\TestCase;

/**
 * The set-up script writes the .env of a club from .env.example. So the file holds only lines Kasmin reads: a board member who
 * opens .env should not wonder what Redis or AWS have to do with the club.
 */
class EnvExampleTest extends TestCase
{
    public function test_env_example_has_no_lines_for_services_kasmin_does_not_use(): void
    {
        preg_match_all('/^#?\s*([A-Z][A-Z0-9_]*)=/m', (string) file_get_contents(dirname(__DIR__, 3).'/.env.example'), $found);
        $names = $found[1];
        $unused = array_values(array_filter($names, fn (string $name): bool => preg_match('/^(AWS|REDIS|MEMCACHED|BROADCAST|VITE|PHP_CLI_SERVER)_/', $name) === 1));
        $this->assertSame([], $unused);
        // What the set-up script and the documentation fill in has its line.
        foreach (['APP_KEY', 'APP_URL', 'DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'DB_PREFIX', 'LOG_STACK', 'LOG_LEVEL', 'MAIL_MAILER', 'KASMIN_INSTALL_TOKEN', 'KASMIN_CRON_TOKEN'] as $name) {
            $this->assertContains($name, $names);
        }
    }
}

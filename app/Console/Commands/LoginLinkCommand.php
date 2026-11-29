<?php

namespace App\Console\Commands;

use App\Support\Auth\LoginLinks;
use App\Support\Auth\Logins;
use Illuminate\Console\Command;

/**
 * Prints a one-time login link for a user (e.g. when mail delivery does not work yet, or for support). Only
 * people with shell access to the server can run it; every link is recorded in the audit log.
 */
class LoginLinkCommand extends Command
{
    protected $signature = 'kasmin:login-link {email : login address of the person} {--minutes=30 : validity in minutes (max. 1440)}';

    protected $description = 'Prints a one-time login link for a person';

    public function handle(LoginLinks $links): int
    {
        $person = Logins::find((string) $this->argument('email'));
        if ($person === null || ! $person->mayLogIn()) {
            $this->error('Nobody may log in with this e-mail address (none, locked, anonymised or too young).');

            return self::FAILURE;
        }
        $minutes = max(1, min(1440, (int) $this->option('minutes')));
        ['token' => $token] = $links->issue($person, 'cli', 'full', $minutes);
        $this->line(route('login.link', $token));

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Http\Controllers\InstallController;
use App\Support\Countries;
use App\Support\Finance\Currency;
use App\Support\Install\Defaults;
use App\Support\Install\InstallationRefused;
use App\Support\Install\InstallationRequest;
use App\Support\Install\Installer;
use App\Support\Install\InstallMail;
use App\Support\Install\Requirements;
use App\Support\Install\TablePrefix;
use App\Support\Mail\MailEncryption;
use App\Support\Mail\SmtpCheckFailed;
use App\Support\Schema\Tables;
use App\Support\System\Disclaimer;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class InstallCommand extends Command
{
    protected $signature = 'kasmin:install
        {--organisation= : Name of the organisation}
        {--locale=de : Default language (de, en)}
        {--defaults=de : Default content to install: de, en or none (not recommended)}
        {--template= : Template of the default content: camp (children\'s and youth camp) or club (club without children); asked if not given}
        {--country= : Country of the organisation, e.g. AT, DE or CH; proposed for new people and says which currency is used}
        {--currency= : Currency of every amount: EUR or CHF (default: the one of the country)}
        {--admin-name= : Name of the first administrator}
        {--admin-email= : E-mail address of the first administrator}
        {--accept-disclaimer : Confirm the disclaimer (shown before installing) without being asked}
        {--accounting= : Use the accounting: yes or no; asked if not given, yes without a terminal}
        {--budgets= : With the accounting, use budgets: yes or no; asked if not given, no without a terminal}
        {--cost-centers= : With the accounting, use cost centres: yes or no; asked if not given, no without a terminal}
        {--funds= : With the accounting, use funds (needs cost centres): yes or no; asked if not given, no without a terminal}
        {--smtp-host= : Mail server (SMTP) for the mails with login links; asked if not given (none without a terminal)}
        {--smtp-port= : Port of the mail server (default 465 with ssl, 25 with tls or none)}
        {--smtp-encryption= : ssl (TLS from the start, usually port 465), tls (STARTTLS, usually 25 or 587) or none (only a mail server of this machine or of the internal network)}
        {--smtp-username= : User name at the mail server}
        {--smtp-password= : Password at the mail server (better: asked, or KASMIN_MAIL_PASSWORD)}
        {--mail-from= : Sender address of the mails}
        {--mail-from-name= : Sender name (default: the name of the organisation)}
        {--skip-mail-test : Store the mail server without the login and the test mail to the first administrator}
        {--no-mail : Install without a mail server (the first administrator gets no login mail on web hosting)}';

    protected $description = 'Install Kasmin into an empty database';

    public function handle(Installer $installer, Requirements $requirements): int
    {
        foreach ($requirements->check() as $check) {
            $this->line(($check['ok'] ? '<info>✓</info> ' : '<error>✗</error> ').$check['label']);
        }
        if (! $requirements->passes()) {
            $this->error('Requirements are not met.');

            return self::FAILURE;
        }
        if (! $installer->databaseAnswers()) {
            $this->error((string) __('system.schema.text.unreachable')); // 26B: no empty database – it does not answer

            return self::FAILURE;
        }
        if ($installer->isInstalled()) {
            $this->error('Kasmin is already installed. Use kasmin:upgrade for upgrades.');

            return self::FAILURE;
        }
        $country = Countries::normalise($this->option('country'));
        $currency = is_string($this->option('currency')) ? Str::upper(trim($this->option('currency'))) : null;
        if (($country !== null && ! Countries::valid($country)) || ($currency !== null && ! in_array($currency, Currency::CODES, true))) {
            $this->error('--country must be the code of a country such as AT, --currency must be EUR or CHF.');

            return self::FAILURE;
        }
        // 96A/83A: the prefix comes from .env (DB_PREFIX); tables of other applications are left alone, a table Kasmin is about to
        // create stops the installation before anything happens.
        $tables = Tables::beforeInstallation();
        $prefix = $tables['prefix'] === '' ? (string) __('install.prefix.none') : $tables['prefix'];
        if ($tables['conflicting'] !== []) {
            $this->error((string) __('install.tables.conflicting', ['count' => count($tables['conflicting']), 'tables' => InstallController::names($tables['conflicting']), 'prefix' => $prefix]));

            return self::FAILURE;
        }
        if ($tables['foreign'] !== []) {
            $advice = match (true) {
                ! TablePrefix::usesPrefix() => '',
                $tables['prefix'] === '' => ' '.__('install.tables.recommend', ['prefix' => Tables::PROPOSED_PREFIX]).' (DB_PREFIX in .env)',
                default => ' '.__('install.tables.left_alone', ['prefix' => $tables['prefix']]),
            };
            $this->warn(__('install.tables.foreign', ['count' => count($tables['foreign']), 'tables' => InstallController::names($tables['foreign'])]).$advice);
        }

        $organisation = (string) ($this->option('organisation') ?: $this->ask('Name of the organisation'));
        $adminName = (string) ($this->option('admin-name') ?: $this->ask('Name of the first administrator'));
        $adminEmail = (string) ($this->option('admin-email') ?: $this->ask('E-mail address of the first administrator'));
        $locale = (string) $this->option('locale');
        $defaults = (string) $this->option('defaults');
        // V8: the installation template; a script without a terminal gets the camp, as before.
        $chosen = $this->option('template') ?: ($this->input->isInteractive()
            ? $this->choice('Template (camp: children\'s and youth camp; club: club without children)', Defaults::TEMPLATES, 0) : 'camp');
        $template = is_string($chosen) ? $chosen : 'camp';
        if (! in_array($template, Defaults::TEMPLATES, true)) {
            $this->error('The template is camp or club.');

            return self::FAILURE;
        }

        if (! filter_var($adminEmail, FILTER_VALIDATE_EMAIL) || $organisation === '' || $adminName === '') {
            $this->error('Organisation, administrator name and a valid e-mail address are required.');

            return self::FAILURE;
        }

        // 0.39 (Q3b): the accounting and, with it, budgets, cost centres and funds; all can be changed later in the settings.
        $accounting = $this->accounting();
        if (is_string($accounting)) {
            $this->error($accounting);

            return self::FAILURE;
        }

        // 02b: the mail server for the mails with login links, tested like in the web installer (messages in the language chosen).
        app()->setLocale(in_array($locale, ['de', 'en'], true) ? $locale : 'en');
        $mail = $this->mail($organisation, mb_strtolower($adminEmail), in_array($locale, ['de', 'en'], true) ? $locale : 'en');
        if (is_string($mail)) {
            $this->error($mail);

            return self::FAILURE;
        }

        // N4: the disclaimer is shown before installing. Confirmed with the option or on the question; without either
        // (a script without a terminal) Kasmin is installed and an administrator confirms it on the system page.
        $this->newLine();
        $this->line('<comment>'.__('system.disclaimer.title').'</comment>');
        $this->line(Disclaimer::text());
        $this->newLine();
        $accepted = (bool) $this->option('accept-disclaimer');
        if (! $accepted && $this->input->isInteractive()) {
            if (! $this->confirm((string) __('system.disclaimer.accept'))) {
                $this->error('Not installed: the disclaimer was not accepted.');

                return self::FAILURE;
            }
            $accepted = true;
        }

        // N2 (B): the same service as the web installer and the start of a container.
        try {
            $installer->complete(new InstallationRequest($organisation, $locale, $defaults, $adminName, $adminEmail, $template, $accounting, $mail === false ? null : $mail,
                disclaimer: $accepted ? 'cli' : null, country: $country, currency: $currency));
        } catch (InstallationRefused $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        if (! $accepted) {
            $this->warn('The disclaimer is not confirmed yet: an administrator confirms it on the system page (Administration → System status).');
        }
        if ($mail === false) {
            $this->warn('No mail server is set up: on web hosting the first administrator gets no login mail. Set it up in the file .env (see the documentation on installation, section "Mail server").');
        }
        $this->info('Kasmin '.config('kasmin.version').' is installed.');

        return self::SUCCESS;
    }

    /**
     * The mail server (02b): from the options (or KASMIN_MAIL_* of the set-up script), else asked in a terminal; tested with a
     * login and a test mail to the first administrator. In a terminal a failed test offers to correct the data, to store
     * them without the test or to go on without a mail server. False: no mail server; a text is the error.
     *
     * @return array{host: string, port: int, encryption: string, username: ?string, password: ?string, from_address: string, from_name: ?string}|false|string
     */
    private function mail(string $organisation, string $adminEmail, string $locale): array|false|string
    {
        $given = InstallMail::given();
        if ($this->option('no-mail')) {
            return false;
        }
        $input = [
            'smtp_host' => $this->option('smtp-host') ?? $given['smtp_host'] ?? null, 'smtp_port' => $this->option('smtp-port') ?? $given['smtp_port'] ?? null,
            'smtp_encryption' => $this->option('smtp-encryption') ?? $given['smtp_encryption'] ?? 'ssl', 'smtp_username' => $this->option('smtp-username') ?? $given['smtp_username'] ?? null,
            'smtp_password' => $this->option('smtp-password'), 'mail_from_address' => $this->option('mail-from') ?? $given['mail_from_address'] ?? null,
            'mail_from_name' => $this->option('mail-from-name') ?? $given['mail_from_name'] ?? null,
        ];
        $interactive = $this->input->isInteractive();
        if (($input['smtp_host'] ?? '') === '') {
            if (! $interactive || ! $this->confirm('Set up the mail server (SMTP) for the login mails now? Without it the first administrator gets no login mail on web hosting', true)) {
                return false;
            }
        }
        $skip = (bool) $this->option('skip-mail-test');
        while (true) {
            if ($interactive) {
                $input = $this->askMail($input, $adminEmail);
            }
            if (! in_array($input['smtp_encryption'], MailEncryption::VALUES, true)) {
                return '--smtp-encryption is ssl (TLS, port 465), tls (STARTTLS, port 25 or 587) or none (a mail server of this machine or of the internal network).';
            }
            if (($input['smtp_host'] ?? '') === '' || ! filter_var($input['mail_from_address'] ?? '', FILTER_VALIDATE_EMAIL)) {
                return 'The mail server needs --smtp-host and a valid --mail-from (or --no-mail).';
            }
            $smtp = InstallMail::settings($input, $organisation);
            if ($skip) {
                $this->warn('The mail server is stored without the test: the login mail to '.$adminEmail.' may not arrive.');

                return $smtp;
            }
            try {
                app(InstallMail::class)->test($smtp, $adminEmail, $locale);
                $this->info('Test mail sent to '.$adminEmail.'.');

                return $smtp;
            } catch (SmtpCheckFailed $e) {
                $message = $e->sentence().' ('.__('mail.technical_details').': '.$e->getMessage().')';
                if (! $interactive) {
                    return $message.' (--skip-mail-test stores it without the test, --no-mail installs without a mail server.)';
                }
                $this->error($message);
                $next = $this->choice('What now?', ['correct' => 'Correct the data', 'skip' => 'Store them without the test (the login mail may not arrive)', 'none' => 'Install without a mail server'], 'correct');
                if ($next === 'none') {
                    return false;
                }
                $skip = $next === 'skip';
                if ($skip) {
                    $interactive = false; // store what was entered
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function askMail(array $input, string $adminEmail): array
    {
        $this->line('A login at the mail server and a test mail to '.$adminEmail.' check the data.');
        $input['smtp_host'] = $this->ask('Mail server (host), e.g. smtp.example.org', $input['smtp_host'] ?? null);
        $encryption = $this->choice('Encryption', ['ssl' => 'TLS from the start, usually port 465', 'tls' => 'STARTTLS, usually port 25 or 587', 'none' => 'none – only a mail server of this machine or of the internal network'], $input['smtp_encryption'] ?? 'ssl');
        $input['smtp_encryption'] = MailEncryption::normal($encryption);
        $input['smtp_port'] = $this->ask('Port', (string) ($input['smtp_port'] ?? InstallMail::PORTS[$input['smtp_encryption']]));
        $input['smtp_username'] = $this->ask('User name (often the mail address; empty: none)', $input['smtp_username'] ?? null);
        $password = $this->secret('Password'.(isset(InstallMail::given()['smtp_password_given']) ? ' (empty: the one of the set-up script)' : ''));
        $input['smtp_password'] = is_string($password) && $password !== '' ? $password : $input['smtp_password'] ?? null;
        $input['mail_from_address'] = $this->ask('Sender address', $input['mail_from_address'] ?? $input['smtp_username'] ?? null);
        $input['mail_from_name'] = $this->ask('Sender name (empty: the name of the organisation)', $input['mail_from_name'] ?? null);

        return $input;
    }

    /**
     * The answers about the accounting: from the options, else asked; a script without a terminal gets the defaults
     * (accounting on as before, budgets, cost centres and funds off). A text is the error.
     *
     * @return array<string, bool>|string
     */
    private function accounting(): array|string
    {
        $questions = [
            'accounting' => 'Use the accounting (periods, bookings, expense claims, reports)? No: Kasmin only invoices',
            'budgets' => 'Use budgets (a plan per period and cost centre, compared with what was booked)?',
            'cost_centers' => 'Use cost centres (what a booking was for, e.g. per event)?',
            'funds' => 'Use funds (results of projects kept over the years; needs cost centres)?',
        ];
        $answers = Installer::ACCOUNTING;
        foreach ($questions as $key => $question) {
            if ($key !== 'accounting' && ! $answers['accounting']) {
                break; // only with the accounting
            }
            $name = str_replace('_', '-', $key);
            $option = $this->option($name);
            if ($option === null && $key === 'funds' && ! $answers['cost_centers']) {
                break; // funds need cost centres: not asked without them
            }
            if ($option === null) {
                $answers[$key] = $this->input->isInteractive() ? (bool) $this->confirm($question, Installer::ACCOUNTING[$key]) : Installer::ACCOUNTING[$key];

                continue;
            }
            $value = filter_var($option, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($value === null) {
                return "--{$name} is yes or no.";
            }
            $answers[$key] = $value;
        }
        if ($answers['accounting'] && $answers['funds'] && ! $answers['cost_centers']) {
            return 'Funds need cost centres: use --cost-centers=yes with --funds=yes.';
        }

        return $answers;
    }
}

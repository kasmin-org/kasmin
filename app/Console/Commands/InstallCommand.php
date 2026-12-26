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
        {--template= : What to begin with: club, children (a club with children), camp (children\'s and youth camp) or none (no standard content); asked if not given, camp without a terminal}
        {--country= : Country of the organisation, e.g. AT, DE or CH; proposed for new people and says which currency is used}
        {--currency= : Currency of every amount: EUR or CHF (default: the one of the country)}
        {--place-directory=yes : Suggest the town for a postal code and the other way round wherever an address is typed (Austria, Germany, Switzerland, Liechtenstein): yes or no}
        {--admin-first-name= : First name of the first administrator}
        {--admin-last-name= : Last name of the first administrator}
        {--admin-email= : E-mail address of the first administrator}
        {--accept-disclaimer : Confirm the disclaimer (shown before installing) without being asked}
        {--accounting= : Use the accounting: yes or no; asked if not given, yes without a terminal}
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
            $this->error((string) __('system.schema.text.unreachable')); // No empty database – it does not answer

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
        $places = filter_var($this->option('place-directory'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($places === null) {
            $this->error('--place-directory is yes or no.');

            return self::FAILURE;
        }
        // The prefix comes from .env (DB_PREFIX); tables of other applications are left alone, a table Kasmin is about to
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
        $adminFirstName = $this->answer('admin-first-name', 'First name of the first administrator');
        $adminLastName = $this->answer('admin-last-name', 'Last name of the first administrator');
        $adminEmail = (string) ($this->option('admin-email') ?: $this->ask('E-mail address of the first administrator'));
        $locale = (string) $this->option('locale');
        // What the installation begins with; a script without a terminal gets the camp, as before.
        $chosen = $this->option('template') ?: ($this->input->isInteractive()
            ? $this->choice('What to begin with (club; children: a club with children; camp: children\'s and youth camp; none: no standard content)', Defaults::TEMPLATES, 'camp') : 'camp');
        $template = is_string($chosen) ? $chosen : 'camp';
        if (! in_array($template, Defaults::TEMPLATES, true)) {
            $this->error('The template is club, children, camp or none.');

            return self::FAILURE;
        }

        if (! filter_var($adminEmail, FILTER_VALIDATE_EMAIL) || $organisation === '' || $adminFirstName === '' || $adminLastName === '') {
            $this->error('Organisation, first and last name of the administrator and a valid e-mail address are required.');

            return self::FAILURE;
        }

        // Only whether the accounting is used; budgets, cost centres and funds are switched on later in the settings.
        $accounting = $this->accounting();
        if (is_string($accounting)) {
            $this->error($accounting);

            return self::FAILURE;
        }

        // The mail server for the mails with login links, tested like in the web installer (messages in the language chosen).
        app()->setLocale(in_array($locale, ['de', 'en'], true) ? $locale : 'en');
        $mail = $this->mail($organisation, mb_strtolower($adminEmail), in_array($locale, ['de', 'en'], true) ? $locale : 'en');
        if (is_string($mail)) {
            $this->error($mail);

            return self::FAILURE;
        }

        // The disclaimer is shown before installing. Confirmed with the option or on the question; without either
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

        // The same service as the web installer and the start of a container.
        try {
            $installer->complete(new InstallationRequest($organisation, $locale, $adminFirstName, $adminLastName, $adminEmail, $template, $accounting, $mail === false ? null : $mail,
                disclaimer: $accepted ? 'cli' : null, country: $country, currency: $currency, placeDirectory: $places));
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

    /** The value of an option, else asked in the terminal. */
    private function answer(string $option, string $question): string
    {
        $value = $this->option($option);
        if (! is_string($value) || $value === '') {
            $value = $this->ask($question);
        }

        return is_string($value) ? trim($value) : '';
    }

    /**
     * The mail server: from the options (or KASMIN_MAIL_* of the set-up script), else asked in a terminal; tested with a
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
     * The answer about the accounting: from the option, else asked; a script without a terminal gets the default (on).
     * A text is the error.
     *
     * @return array<string, bool>|string
     */
    private function accounting(): array|string
    {
        $option = $this->option('accounting');
        if ($option === null) {
            $default = Installer::ACCOUNTING['accounting'];

            return ['accounting' => $this->input->isInteractive() ? (bool) $this->confirm('Use the accounting (periods, bookings, expense claims, reports)? No: Kasmin only invoices', $default) : $default];
        }
        $value = filter_var($option, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $value === null ? '--accounting is yes or no.' : ['accounting' => $value];
    }
}

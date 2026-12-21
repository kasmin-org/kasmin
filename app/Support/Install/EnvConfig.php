<?php

namespace App\Support\Install;

use App\Models\MailAccount;
use App\Models\SenderProfile;
use App\Support\Audit\Audit;
use App\Support\Countries;
use App\Support\Input\EmailAddress;
use App\Support\Mail\MailEncryption;
use App\Support\Settings;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Configuration of a container by environment variables: only what must be fixed before the first login – the public
 * address, the answers of the unattended set-up and the mail server that sends the first login link. The values are
 * written to the database once, when Kasmin is set up. Afterwards only the database counts; a variable that differs is
 * reported in the log, never applied. Everything else (payment terms, reminders, retention, time zone …) is set in the
 * interface, so that there is one place for it. Every variable also exists as NAME_FILE (path of a file with the value,
 * e.g. a Docker secret).
 */
class EnvConfig
{
    /** Variable => setting in the database. */
    public const SETTINGS = [
        'KASMIN_PUBLIC_URL' => 'public_url',
        'KASMIN_ORGANISATION' => 'organisation_name',
        // The standard content depends on the country (e.g. the format of insurance numbers), so it is fixed before the set-up.
        'KASMIN_ORGANISATION_COUNTRY' => 'organisation_country',
        'KASMIN_LOCALE' => 'default_locale',
        'KASMIN_TEMPLATE' => 'installed_template',
        'KASMIN_ADMIN_EMAIL' => 'initial_admin_email',
    ];

    /** Variable => column of the mail account created at the set-up: without it the first login link goes nowhere. */
    public const MAIL = [
        'KASMIN_MAIL_HOST' => 'smtp_host',
        'KASMIN_MAIL_PORT' => 'smtp_port',
        'KASMIN_MAIL_ENCRYPTION' => 'smtp_encryption',
        'KASMIN_MAIL_USERNAME' => 'smtp_username',
        'KASMIN_MAIL_PASSWORD' => 'smtp_password',
    ];

    /** Variable => column of the sender profile created at the set-up. */
    public const SENDER = [
        'KASMIN_MAIL_FROM_ADDRESS' => 'from_address',
        'KASMIN_MAIL_FROM_NAME' => 'from_name',
    ];

    public const SECRETS = ['KASMIN_MAIL_PASSWORD'];

    /**
     * Variables of earlier images that are no longer read: their settings are made in the interface after the first
     * login. A container that still sets one says so in its log instead of ignoring it silently.
     */
    public const REMOVED = [
        'KASMIN_CURRENCY', 'KASMIN_ACCOUNTING', 'KASMIN_BUDGETS', 'KASMIN_COST_CENTERS', 'KASMIN_FUNDS',
        'KASMIN_ORGANISATION_ADDRESS', 'KASMIN_ORGANISATION_EMAIL', 'KASMIN_ORGANISATION_WEBSITE', 'KASMIN_ORGANISATION_IBAN',
        'KASMIN_ORGANISATION_BIC', 'KASMIN_ORGANISATION_BANK', 'KASMIN_ORGANISATION_FOOTER',
        'KASMIN_INVOICE_NUMBER_FORMAT', 'KASMIN_INVOICE_DUE_DAYS', 'KASMIN_INVOICE_ATTACH_PAID', 'KASMIN_INVOICE_REMINDER_DAYS_BEFORE',
        'KASMIN_INVOICE_OVERDUE_DAYS', 'KASMIN_RETENTION_HEALTH_YEARS', 'KASMIN_RETENTION_INVOICE_YEARS', 'KASMIN_AI_PROCESSING',
        'KASMIN_TIMEZONE', 'KASMIN_DIGEST_TIME', 'KASMIN_APPROVAL_DAYS', 'KASMIN_MAIL_TEST_ADDRESS', 'KASMIN_MAIL_REPLY_TO',
        'KASMIN_MAIL_RATE_PER_MINUTE', 'KASMIN_MAIL_RATE_PER_HOUR', 'KASMIN_MAIL_RATE_PER_DAY',
        'KASMIN_IMAP_HOST', 'KASMIN_IMAP_PORT', 'KASMIN_IMAP_USERNAME', 'KASMIN_IMAP_PASSWORD', 'KASMIN_IMAP_SENT_FOLDER',
    ];

    private const string MAIL_ACCOUNT = 'env_mail_account';

    private const string SENDER_PROFILE = 'env_sender_profile';

    /** The value of a variable (or of the file in NAME_FILE); null if it is not set or empty. */
    public static function value(string $name): ?string
    {
        $value = self::raw($name);
        if ($value === null) {
            return null;
        }

        return match ($name) {
            'KASMIN_PUBLIC_URL' => rtrim($value, '/'),
            'KASMIN_ADMIN_EMAIL' => Str::lower($value),
            'KASMIN_ORGANISATION_COUNTRY' => (string) Countries::normalise($value),
            default => $value,
        };
    }

    /**
     * The value of a variable (or of the file in NAME_FILE) as given, trimmed; null if it is not set or empty.
     *
     * Also where the hoster turned off putenv() (e.g. all-inkl) – the values of .env are then only in $_ENV and
     * $_SERVER; before, KASMIN_DISCLAIMER_ACCEPTED of the set-up script went unseen there and /install asked for the disclaimer again.
     */
    private static function raw(string $name): ?string
    {
        $file = getenv($name.'_FILE');
        $value = is_string($file) && $file !== '' ? @file_get_contents($file) : getenv($name);
        if ($value === false) {
            $value = $_ENV[$name] ?? $_SERVER[$name] ?? false;
            $value = is_scalar($value) ? (string) $value : false;
        }

        return $value === false || trim($value) === '' ? null : trim($value);
    }

    /**
     * Problems that would make the set-up fail or store nonsense.
     *
     * @return list<string>
     */
    public static function problems(): array
    {
        $problems = [];
        $check = function (string $name, callable $valid, string $message) use (&$problems): void {
            $value = self::value($name);
            if ($value !== null && ! $valid($value)) {
                $problems[] = $name.': '.$message;
            }
        };
        $check('KASMIN_PUBLIC_URL', fn (string $v) => preg_match('#^https?://[A-Za-z0-9.-]+(:\d+)?$#', $v) === 1, 'must be like https://club.example.org');
        $check('KASMIN_LOCALE', fn (string $v) => in_array($v, ['de', 'en'], true), 'must be de or en');
        $check('KASMIN_ORGANISATION_COUNTRY', fn (string $v) => Countries::valid($v), 'must be the code of a country such as AT');
        $check('KASMIN_TEMPLATE', fn (string $v) => in_array($v, Defaults::TEMPLATES, true), 'must be none, club, children or camp');
        $check('KASMIN_MAIL_ENCRYPTION', fn (string $v) => in_array($v, MailEncryption::VALUES, true), 'must be ssl, tls or none (none only for a mail server of this machine or of the internal network)');
        foreach (['KASMIN_ADMIN_EMAIL', 'KASMIN_MAIL_FROM_ADDRESS'] as $name) {
            $check($name, fn (string $v) => filter_var($v, FILTER_VALIDATE_EMAIL) !== false, 'is not an e-mail address');
        }
        $check('KASMIN_MAIL_PORT', fn (string $v) => ctype_digit($v), 'must be a number');
        // Somebody who set a test address wants no mail to reach real people; ignoring it would do just that.
        if (self::raw('KASMIN_MAIL_TEST_ADDRESS') !== null) {
            $problems[] = 'KASMIN_MAIL_TEST_ADDRESS: is no longer read, so mails would reach the real recipients. Remove it and switch on the mail test mode in the interface after the first login (Administration → E-mail sending → Mail test mode).';
        }
        foreach ([...array_keys(self::SETTINGS), ...array_keys(self::MAIL), ...array_keys(self::SENDER)] as $name) {
            $file = getenv($name.'_FILE');
            if (is_string($file) && $file !== '' && ! is_readable($file)) {
                $problems[] = $name.'_FILE: '.$file.' cannot be read';
            }
        }

        return $problems;
    }

    /**
     * One line for each variable of REMOVED that is still set (also as NAME_FILE).
     *
     * @return list<string>
     */
    public static function removed(): array
    {
        $lines = [];
        foreach (self::REMOVED as $name) {
            $file = getenv($name.'_FILE');
            if (self::raw($name) !== null || (is_string($file) && $file !== '')) {
                $lines[] = $name.' is no longer read: set it in the interface after the first login, and remove the variable.';
            }
        }

        return $lines;
    }

    /**
     * What the variables answer in the web installer: the fields of the form are filled with them, everything can still
     * be changed there.
     *
     * @return array<string, string>
     */
    public static function form(): array
    {
        $fields = ['organisation' => self::value('KASMIN_ORGANISATION'), 'country' => self::value('KASMIN_ORGANISATION_COUNTRY'), 'locale' => self::value('KASMIN_LOCALE'), 'template' => self::value('KASMIN_TEMPLATE'),
            'admin_name' => self::value('KASMIN_ADMIN_NAME'), 'admin_email' => self::value('KASMIN_ADMIN_EMAIL')];

        return array_filter($fields, fn (?string $value) => $value !== null);
    }

    /** Writes the variables to the database; only called once by the installer. */
    public function store(string $adminEmail): void
    {
        if (($problems = self::problems()) !== []) {
            throw new RuntimeException(implode('; ', $problems));
        }
        if (($url = self::value('KASMIN_PUBLIC_URL')) !== null) {
            Settings::set('public_url', $url); // the other settings of SETTINGS are answers of the installer
        }
        Settings::set('initial_admin_email', EmailAddress::normalise($adminEmail));
        $installed = MailAccount::main();
        if ($installed !== null) {
            // The installer stored the mail server it tested (its form was filled with these variables); from now on it is
            // compared with them (differences()).
            Settings::set(self::MAIL_ACCOUNT, (string) $installed->id);
            if (($profile = SenderProfile::main()) !== null) {
                Settings::set(self::SENDER_PROFILE, (string) $profile->id);
            }
        } elseif (isset(($mail = $this->columns(self::MAIL))['smtp_host'])) {
            $account = MailAccount::query()->create($mail + [
                'name' => 'SMTP', 'delivery' => 'smtp', 'smtp_port' => MailEncryption::PORTS[MailEncryption::normal($mail['smtp_encryption'] ?? 'ssl')], 'smtp_encryption' => 'ssl',
            ]);
            Settings::set(self::MAIL_ACCOUNT, (string) $account->id);
            $sender = $this->columns(self::SENDER);
            if (isset($sender['from_address'])) {
                $profile = SenderProfile::query()->create($sender + ['name' => 'Standard', 'from_name' => (string) Settings::get('organisation_name'), 'mail_account_id' => $account->id]);
                Settings::set(self::SENDER_PROFILE, (string) $profile->id);
            }
        }
        Audit::record('settings.environment_stored', null, null, null, 'system');
    }

    /**
     * Variables that differ from the database. Secrets are named without their values.
     *
     * @return list<string>
     */
    public function differences(): array
    {
        $result = [];
        $compare = function (string $name, mixed $stored) use (&$result): void {
            $value = self::value($name);
            $stored = $stored === null ? '' : (is_scalar($stored) ? (string) $stored : '');
            if ($value === null || $value === $stored) {
                return;
            }
            $result[] = in_array($name, self::SECRETS, true)
                ? "{$name} differs from the value in the database."
                : "{$name} is \"{$value}\", but the database contains \"{$stored}\".";
        };
        foreach (self::SETTINGS as $name => $key) {
            $compare($name, Settings::get($key));
        }
        $account = MailAccount::query()->find((int) Settings::get(self::MAIL_ACCOUNT));
        foreach (self::MAIL as $name => $column) {
            $compare($name, $account?->getAttribute($column));
        }
        $profile = SenderProfile::query()->find((int) Settings::get(self::SENDER_PROFILE));
        foreach (self::SENDER as $name => $column) {
            $compare($name, $profile?->getAttribute($column));
        }

        return $result;
    }

    /**
     * @param  array<string, string>  $map
     * @return array<string, string>
     */
    private function columns(array $map): array
    {
        $values = [];
        foreach ($map as $name => $column) {
            $value = self::value($name);
            if ($value !== null) {
                $values[$column] = $value;
            }
        }

        return $values;
    }
}

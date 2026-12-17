<?php

namespace App\Support\Install;

use App\Models\MailAccount;
use App\Models\SenderProfile;
use App\Support\Input\EmailAddress;
use App\Support\Mail\MailEncryption;
use App\Support\Mail\SmtpCheck;
use App\Support\Mail\SmtpCheckFailed;
use App\Support\Settings;
use App\Support\System\EnvFile;

/**
 * The mail server of a new installation (02b, review 0.50 / 1A). The installers ask for the SMTP data, test them (login and a
 * test mail to the first administrator) and store them as the one mail account of the installation with its sender – the same
 * records as *Settings → Mail* (MailAccount::main(), SenderProfile::main()), the password encrypted with the key of the
 * installation. Without it the mail with the login link of the first administrator goes nowhere on web hosting.
 *
 * The set-up script kasmin-setup.php may have asked already: it writes the data as KASMIN_MAIL_* to .env, the web installer
 * shows them (the password only as "given") and removes the lines after the installation. A container sets the same
 * variables (EnvConfig::MAIL).
 */
final readonly class InstallMail
{
    /** Variables (.env of the set-up script, or of a container) => key of the SMTP data. */
    public const array ENV = [
        'KASMIN_MAIL_HOST' => 'host', 'KASMIN_MAIL_PORT' => 'port', 'KASMIN_MAIL_ENCRYPTION' => 'encryption',
        'KASMIN_MAIL_USERNAME' => 'username', 'KASMIN_MAIL_PASSWORD' => 'password',
        'KASMIN_MAIL_FROM_ADDRESS' => 'from_address', 'KASMIN_MAIL_FROM_NAME' => 'from_name',
    ];

    /** Encryption => usual port (N2: MailEncryption – "ssl" 465, "tls" STARTTLS 25 or 587, "none" 25). */
    public const array PORTS = MailEncryption::PORTS;

    public function __construct(private SmtpCheck $check) {}

    /**
     * The fields of the web installer. "mail" is smtp (enter, test, store) or later (no mail server now); left out it is
     * later, as before 02b.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'mail' => ['sometimes', 'in:smtp,later'],
            'smtp_host' => ['exclude_unless:mail,smtp', 'required', 'string', 'max:255', 'regex:/^(?:[A-Za-z0-9.-]+|\[[0-9A-Fa-f:.]+\])$/'],
            'smtp_port' => ['exclude_unless:mail,smtp', 'nullable', 'integer', 'between:1,65535'],
            'smtp_encryption' => ['exclude_unless:mail,smtp', 'required', 'in:'.implode(',', MailEncryption::VALUES)],
            'smtp_username' => ['exclude_unless:mail,smtp', 'nullable', 'string', 'max:255'],
            'smtp_password' => ['exclude_unless:mail,smtp', 'nullable', 'string', 'max:255'],
            'mail_from_address' => ['exclude_unless:mail,smtp', 'required', 'email', 'max:254'],
            'mail_from_name' => ['exclude_unless:mail,smtp', 'nullable', 'string', 'max:120'],
            'mail_skip_test' => ['sometimes', 'boolean'],
            // N2: the test mail of the mail step goes to this address (empty: only the login at the server).
            'mail_test_to' => ['exclude_unless:mail,smtp', 'nullable', 'email', 'max:254'],
        ];
    }

    /**
     * The SMTP data from the fields of the form (or the options of the command line): the port defaults to the one of the
     * encryption, an empty password to the one the set-up script wrote to .env, an empty sender name to "<organisation> via Kasmin" (N2).
     *
     * @param  array<string, mixed>  $input  smtp_host, smtp_port, smtp_encryption, smtp_username, smtp_password, mail_from_address, mail_from_name
     * @return array{host: string, port: int, encryption: string, username: ?string, password: ?string, from_address: string, from_name: ?string}
     */
    public static function settings(array $input, string $organisation = ''): array
    {
        $text = fn (string $key): ?string => is_scalar($input[$key] ?? null) && trim((string) $input[$key]) !== '' ? trim((string) $input[$key]) : null;
        $encryption = MailEncryption::normal($text('smtp_encryption'));
        $password = is_scalar($input['smtp_password'] ?? null) && (string) $input['smtp_password'] !== '' ? (string) $input['smtp_password'] : self::env('KASMIN_MAIL_PASSWORD');

        return [
            'host' => (string) $text('smtp_host'),
            'port' => (int) ($text('smtp_port') ?? self::PORTS[$encryption]),
            'encryption' => $encryption,
            'username' => $text('smtp_username'),
            'password' => $password,
            'from_address' => EmailAddress::normalise((string) $text('mail_from_address')),
            'from_name' => $text('mail_from_name') ?? ($organisation !== '' ? MailSuggestions::senderName($organisation) : null), // N2: "<organisation> via Kasmin"
        ];
    }

    /**
     * What the set-up script (or a container) gave: the fields of the web installer are filled with it. The password is
     * never shown, only that there is one ("smtp_password_given").
     *
     * @return array<string, string>
     */
    public static function given(): array
    {
        $fields = ['smtp_host' => 'KASMIN_MAIL_HOST', 'smtp_port' => 'KASMIN_MAIL_PORT', 'smtp_encryption' => 'KASMIN_MAIL_ENCRYPTION', 'smtp_username' => 'KASMIN_MAIL_USERNAME',
            'mail_from_address' => 'KASMIN_MAIL_FROM_ADDRESS', 'mail_from_name' => 'KASMIN_MAIL_FROM_NAME'];
        $given = array_filter(array_map(self::env(...), $fields), fn (?string $value) => $value !== null);
        if ($given !== []) {
            $given['mail'] = isset($given['smtp_host']) ? 'smtp' : 'later';
        }
        if (self::env('KASMIN_MAIL_PASSWORD') !== null) {
            $given['smtp_password_given'] = '1';
        }

        return $given;
    }

    /**
     * Logs in to the mail server and sends a test mail to $to (the first administrator), in the language of the installation.
     *
     * @param  array{host: string, port: int, encryption: string, username: ?string, password: ?string, from_address: string, from_name: ?string}  $smtp
     *
     * @throws SmtpCheckFailed
     */
    public function test(array $smtp, string $to, string $locale): void
    {
        $this->check->check($smtp, $to, (string) __('install.mail.test_subject', [], $locale), (string) __('install.mail.test_text', ['host' => $smtp['host']], $locale));
    }

    /**
     * N2: only the login at the mail server (the mail step of the web installer without a test address).
     *
     * @param  array{host: string, port: int, encryption: string, username: ?string, password: ?string, from_address: string, from_name: ?string}  $smtp
     *
     * @throws SmtpCheckFailed
     */
    public function login(array $smtp): void
    {
        $this->check->login($smtp);
    }

    /** The message for the person installing when the test failed: what failed, the answer of the server, and what to do. */
    public static function failure(SmtpCheckFailed $e, string $to): string
    {
        return (string) __('install.mail.failed_'.($e->step === 'send' ? 'send' : 'login'), ['error' => $e->getMessage(), 'to' => $to]);
    }

    /**
     * Stores the data as the mail account of the installation and its sender (Settings → Mail): the one that exists is
     * changed, otherwise it is created. The password is encrypted by the model.
     *
     * @param  array{host: string, port: int, encryption: string, username: ?string, password: ?string, from_address: string, from_name: ?string}  $smtp
     */
    public function store(array $smtp): MailAccount
    {
        $account = MailAccount::main() ?? new MailAccount(['name' => 'Standard']);
        $account->fill([
            'delivery' => 'smtp', 'smtp_host' => $smtp['host'], 'smtp_port' => $smtp['port'], 'smtp_encryption' => $smtp['encryption'],
            'smtp_username' => $smtp['username'], 'smtp_password' => $smtp['password'], 'is_default' => true,
        ])->save();
        $sender = SenderProfile::main() ?? new SenderProfile(['name' => 'Standard']);
        $sender->fill([
            'from_name' => $smtp['from_name'] ?? (string) Settings::get('organisation_name'), 'from_address' => $smtp['from_address'], 'mail_account_id' => $account->id,
        ])->save();

        return $account;
    }

    /**
     * After the installation the lines of the set-up script are no longer needed: the data are in the database. Only on web
     * hosting – the variables of a container stay (EnvConfig compares them with the database).
     */
    public static function forgetEnv(?EnvFile $env = null): void
    {
        if (config('kasmin.runtime') === 'docker') {
            return;
        }
        $env ??= EnvFile::ofInstallation();
        foreach ([...array_keys(self::ENV), 'KASMIN_ADMIN_EMAIL', 'KASMIN_DISCLAIMER_ACCEPTED', 'KASMIN_SETUP'] as $name) { // N2: also the disclaimer of the set-up script; N10: its mark
            $env->remove($name);
        }
    }

    /**
     * A variable of the container or of .env – also where the hoster turned off putenv(): the values of .env are in $_ENV and
     * $_SERVER as well.
     */
    private static function env(string $name): ?string
    {
        $value = EnvConfig::value($name);
        if ($value === null) {
            $raw = $_ENV[$name] ?? $_SERVER[$name] ?? null;
            $value = is_scalar($raw) && trim((string) $raw) !== '' ? trim((string) $raw) : null;
        }

        return $value;
    }
}

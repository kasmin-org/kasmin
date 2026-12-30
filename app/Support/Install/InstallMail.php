<?php

namespace App\Support\Install;

use App\Models\MailAccount;
use App\Support\Input\EmailAddress;
use App\Support\Input\EmailWithDomain;
use App\Support\Input\PlainMailbox;
use App\Support\Mail\Direct\DirectDeliveryFailed;
use App\Support\Mail\Direct\DirectMonitor;
use App\Support\Mail\Direct\DkimKey;
use App\Support\Mail\MailEncryption;
use App\Support\Mail\SmtpCheck;
use App\Support\Mail\SmtpCheckFailed;
use App\Support\Settings;
use App\Support\System\EnvFile;
use Closure;
use SensitiveParameter;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * How a new installation sends its mails: through a mail server, or directly (DirectMail). The web installer sends a code to the first
 * administrator with it (MailStep), kasmin:install a test mail; then it is stored as the one mail account of the installation with its
 * sender – the same record as *Administration → E-mail sending* (MailAccount::main()), the password encrypted with the key of the installation.
 *
 * The set-up script kasmin-setup.php may have asked already: it writes the data as KASMIN_MAIL_* to .env, the web installer
 * fills its fields with them (the password only as "given") and removes the lines after the installation. A container sets the same
 * variables (EnvConfig::MAIL and EnvConfig::SENDER).
 *
 * @phpstan-type Smtp array{host: string, port: int, encryption: string, username: ?string, password: ?string, from_address: string, from_name: ?string}
 */
final readonly class InstallMail
{
    /** Variables (.env of the set-up script, or of a container) => key of the SMTP data. */
    public const array ENV = [
        'KASMIN_MAIL_HOST' => 'host', 'KASMIN_MAIL_PORT' => 'port', 'KASMIN_MAIL_ENCRYPTION' => 'encryption',
        'KASMIN_MAIL_USERNAME' => 'username', 'KASMIN_MAIL_PASSWORD' => 'password',
        'KASMIN_MAIL_FROM_ADDRESS' => 'from_address', 'KASMIN_MAIL_FROM_NAME' => 'from_name',
    ];

    /** Encryption => usual port (MailEncryption – "ssl" 465, "tls" STARTTLS 25 or 587, "none" 25). */
    public const array PORTS = MailEncryption::PORTS;

    public function __construct(private SmtpCheck $check) {}

    /**
     * The fields of the web installer for a way of sending, "smtp" (a mail server) or "direct".
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(string $delivery): array
    {
        $sender = ['mail_from_address' => ['required', 'email', new PlainMailbox, 'max:254'], 'mail_from_name' => ['nullable', 'string', 'max:120']];
        if ($delivery === 'direct') {
            $sender['mail_from_address'][] = new EmailWithDomain; // the records in the DNS are those of its domain

            return $sender + ['dkim_selector' => ['exclude_unless:dkim,1', 'required', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || ! DkimKey::validSelector($value)) {
                    $fail(__('install.mail.selector_invalid'));
                }
            }]];
        }

        return [
            'smtp_host' => ['required', 'string', 'max:255', 'regex:/^(?:[A-Za-z0-9.-]+|\[[0-9A-Fa-f:.]+\])$/'],
            'smtp_port' => ['nullable', 'integer', 'between:1,65535'],
            'smtp_encryption' => ['required', 'in:'.implode(',', MailEncryption::VALUES)],
            'smtp_username' => ['nullable', 'string', 'max:255'],
            'smtp_password' => ['nullable', 'string', 'max:255'],
        ] + $sender;
    }

    /**
     * The SMTP data from the fields of the form (or the options of the command line): the port defaults to the one of the
     * encryption, an empty sender name to "<organisation> via Kasmin".
     *
     * @param  bool  $environment  an empty password is the one of KASMIN_MAIL_PASSWORD, whatever the server: only for the command line, where
     *                             whoever types the server also owns the environment
     * @param  array<string, mixed>  $input  smtp_host, smtp_port, smtp_encryption, smtp_username, smtp_password, mail_from_address, mail_from_name
     * @return Smtp
     */
    public static function settings(array $input, string $organisation = '', bool $environment = false): array
    {
        $text = fn (string $key): ?string => is_scalar($input[$key] ?? null) && trim((string) $input[$key]) !== '' ? trim((string) $input[$key]) : null;
        $encryption = MailEncryption::normal($text('smtp_encryption'));
        $password = is_scalar($input['smtp_password'] ?? null) && (string) $input['smtp_password'] !== '' ? (string) $input['smtp_password'] : ($environment ? self::env('KASMIN_MAIL_PASSWORD') : null);

        return [
            'host' => (string) $text('smtp_host'),
            'port' => (int) ($text('smtp_port') ?? self::PORTS[$encryption]),
            'encryption' => $encryption,
            'username' => $text('smtp_username'),
            'password' => $password,
            'from_address' => EmailAddress::normalise((string) $text('mail_from_address')),
            'from_name' => $text('mail_from_name') ?? ($organisation !== '' ? MailSuggestions::senderName($organisation) : null), // "<organisation> via Kasmin"
        ];
    }

    /**
     * What the set-up script (or a container) gave: the fields of the web installer are filled with it. The password is
     * never shown, only that there is one (givenPassword()).
     *
     * @return array<string, string>
     */
    public static function given(): array
    {
        $fields = ['smtp_host' => 'KASMIN_MAIL_HOST', 'smtp_port' => 'KASMIN_MAIL_PORT', 'smtp_encryption' => 'KASMIN_MAIL_ENCRYPTION', 'smtp_username' => 'KASMIN_MAIL_USERNAME',
            'mail_from_address' => 'KASMIN_MAIL_FROM_ADDRESS', 'mail_from_name' => 'KASMIN_MAIL_FROM_NAME'];
        $given = array_filter(array_map(self::env(...), $fields), fn (?string $value) => $value !== null);

        return $given;
    }

    /**
     * The password of .env or of a container for the server and the user name it was given for, null for any other: the web installer lets
     * people type a server, and the password must not go to a stranger's.
     */
    public static function givenPassword(string $host, string $username): ?string
    {
        $server = self::env('KASMIN_MAIL_HOST');
        $user = self::env('KASMIN_MAIL_USERNAME');

        return $server !== null && self::sameHost($server) === self::sameHost($host) && ($user === null || $user === $username) ? self::env('KASMIN_MAIL_PASSWORD') : null;
    }

    public static function hasGivenPassword(): bool
    {
        return self::env('KASMIN_MAIL_PASSWORD') !== null;
    }

    /** One spelling of the name of a server, to compare it. */
    public static function sameHost(string $host): string
    {
        return strtolower(rtrim(trim($host), '.'));
    }

    /**
     * Logs in to the mail server and sends a test mail to $to (the first administrator), in the language of the installation.
     *
     * @param  Smtp  $smtp
     *
     * @throws SmtpCheckFailed
     */
    public function test(array $smtp, string $to, string $locale): void
    {
        $this->check->check($smtp, $to, (string) __('install.mail.test_subject', [], $locale), (string) __('install.mail.test_text', ['host' => $smtp['host']], $locale));
    }

    /**
     * Sends the code of the web installer to the first administrator: when it is typed in, the way of sending works and the address is right.
     * It stands in the subject, so that it shows in the notification on a phone.
     *
     * @param  Smtp|DirectMail  $way
     *
     * @throws SmtpCheckFailed|DirectDeliveryFailed
     */
    public function sendCode(array|DirectMail $way, string $to, #[SensitiveParameter] string $code): void
    {
        $code = substr($code, 0, 3).' '.substr($code, 3);
        $host = request()->getHost();
        $parts = ['text' => [(string) __('install.code_mail.text', ['host' => $host])], 'url' => null, 'code' => $code, 'codeLabel' => __('install.code_mail.label'),
            'codeWhere' => __('install.code_mail.where', ['minutes' => MailStep::CODE_MINUTES]), 'note' => __('install.code_mail.note')];
        $mail = (new Email)->subject((string) __('install.code_mail.subject', ['code' => $code]))
            ->html(view('mail.simple', $parts)->render())->text(view('mail.simple-text', $parts)->render());
        if ($way instanceof DirectMail) {
            $way->transport()->send($mail->from(new Address($way->fromAddress, (string) $way->fromName))->to($to));
        } else {
            $this->check->send($way, $to, $mail);
        }
    }

    /**
     * Stores the data as the mail account of the installation and its sender (Administration → E-mail sending): the one that exists is
     * changed, otherwise it is created. The password and the DKIM key are encrypted by the model.
     *
     * @param  Smtp|DirectMail  $way
     */
    public function store(array|DirectMail $way): MailAccount
    {
        $account = MailAccount::main() ?? new MailAccount(['name' => 'Standard']);
        if ($way instanceof DirectMail) {
            $account->fill(['delivery' => 'direct', 'from_name' => $way->fromName ?? (string) Settings::get('organisation_name'), 'from_address' => $way->fromAddress,
                'dkim_selector' => $way->dkim?->selector, 'dkim_private_key' => $way->dkim?->private, 'dkim_state' => $way->dkim === null ? 'off' : 'waiting'])->save();
            if ($way->report !== null) {
                app(DirectMonitor::class)->keep($account, $way->report); // signs at once when the DNS has the key
            }

            return $account;
        }
        $account->fill([
            'delivery' => 'smtp', 'smtp_host' => $way['host'], 'smtp_port' => $way['port'], 'smtp_encryption' => $way['encryption'],
            'smtp_username' => $way['username'], 'smtp_password' => $way['password'],
            'from_name' => $way['from_name'] ?? (string) Settings::get('organisation_name'), 'from_address' => $way['from_address'],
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
        foreach ([...array_keys(self::ENV), 'KASMIN_ADMIN_EMAIL', 'KASMIN_DISCLAIMER_ACCEPTED', 'KASMIN_SETUP'] as $name) { // Also the disclaimer of the set-up script; Its mark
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

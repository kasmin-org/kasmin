<?php

namespace App\Support\Install;

use App\Support\Auth\Base32H;
use App\Support\Input\EmailAddress;
use App\Support\Mail\Direct\DirectChecks;
use App\Support\Mail\Direct\DirectDeliveryFailed;
use App\Support\Mail\Direct\DirectReport;
use App\Support\Mail\Direct\DirectSetup;
use App\Support\Mail\Direct\DkimKey;
use App\Support\Mail\SmtpCheckFailed;
use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Session\Session;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use SensitiveParameter;
use Throwable;

/**
 * Step 6 of the web installer: how Kasmin sends its mails, proved with a code. "Send code" sends a code of six characters to the first administrator –
 * through the mail server, or directly once the checks allow it –, and whoever types them in has shown both: that mails go out, and that the
 * address the person will log in with is right.
 *
 * Everything is in the session (the password and the key encrypted, of a code only its hash), so nothing that was typed is lost between the
 * steps or after an error. The proof belongs to the address and to all data of the way of sending: with a change it no longer counts, and
 * counts again when the change is taken back.
 *
 * @phpstan-import-type Smtp from InstallMail
 *
 * @phpstan-type Said array{kind: string, text: string, details: string|null, fields: array<string, string>}
 */
final class MailStep
{
    public const int CODE_MINUTES = 30;

    /** Before another code goes to the same address. */
    public const int RESEND_SECONDS = 60;

    /** Wrong codes before all of them end. */
    private const int TRIES = 5;

    /** Codes that are open at once: a mail server may hold back the first mail and deliver it after the second. */
    private const int OPEN_CODES = 3;

    /** Codes to one address in a quarter of an hour, and to all addresses in an hour – whatever the session. */
    private const array LIMITS = ['address' => [5, 900], 'all' => [20, 3600]];

    /** The checks decide about sending when they are not older than this. */
    private const int FRESH_SECONDS = 600;

    /** With less time than this left of a request, a mail waits for the next one. */
    private const float CHECKED_IN_TIME = 8.0;

    private const string SESSION = 'install_mail';

    /** What belongs to the codes that were sent. */
    private const array CODE_STATE = ['binding', 'tries', 'sent_at', 'proof', 'codes'];

    private const array FIELDS = ['delivery', 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_username', 'mail_from_address', 'mail_from_name', 'dkim', 'dkim_selector'];

    private readonly InstallDkimKey $key;

    /** Whether the same request is to be sent once more: the checks took the time the mail needs. */
    public bool $again = false;

    /** Whether the address was changed in another step while this request worked: what it found was dropped. */
    public bool $superseded = false;

    /**
     * @param  string  $to  the address of the first administrator
     * @param  string  $organisation  for the name of the sender when none was typed
     */
    public function __construct(private readonly Store $session, public readonly string $to, private readonly string $organisation)
    {
        $this->key = new InstallDkimKey;
    }

    /** Ends with the wizard. */
    public static function forget(Session $session): void
    {
        $session->forget(self::SESSION);
    }

    /**
     * Keeps the fields as they were sent, right or wrong. An empty password means the one that was typed before: it is never shown again.
     *
     * @param  array<array-key, mixed>  $input
     */
    public function take(array $input): void
    {
        $typed = [];
        foreach (self::FIELDS as $field) {
            $value = $input[$field] ?? null;
            $typed[$field] = is_scalar($value) ? mb_substr(mb_scrub(trim((string) $value)), 0, 255) : '';
        }
        $typed['delivery'] = $typed['delivery'] === 'direct' ? 'direct' : 'smtp';
        if ($typed['dkim'] === '1' && $typed['dkim_selector'] === '') {
            $typed['dkim_selector'] = $this->key->selector(); // just ticked, the field comes with the answer
        }
        $password = $input['smtp_password'] ?? null;
        $this->put(['typed' => $typed] + (is_string($password) && $password !== ''
            ? ['password' => Crypt::encryptString(mb_substr($password, 0, 255)), 'password_for' => self::login($typed['smtp_host'], $typed['smtp_username'])] : []));
    }

    /** What was typed into a field; null: nobody has sent this step yet. */
    public function typed(string $field): ?string
    {
        $typed = $this->state('typed');
        $value = is_array($typed) ? $typed[$field] ?? null : null;

        return is_string($value) ? $value : null;
    }

    /** Whether the password was typed before, for the server and the user name that stand in the fields now: it goes to no other server. */
    public function hasPassword(): bool
    {
        return is_string($this->state('password')) && $this->state('password_for') === self::login((string) $this->typed('smtp_host'), (string) $this->typed('smtp_username'));
    }

    public function direct(): bool
    {
        return $this->typed('delivery') === 'direct';
    }

    public function choose(string $delivery): void
    {
        $typed = $this->state('typed');
        $this->put(['typed' => ['delivery' => $delivery] + (is_array($typed) ? $typed : [])]);
    }

    /**
     * Does one piece of work, never two of one browser at once. Whoever clicks twice waits for the first click and sees its result; another request
     * waits as well and then does its own work, or asks for one more click when the waiting has used up its time.
     *
     * The session is not held meanwhile: what was typed is written at once, and at the end only what the work has found (InstallSessionHandler) –
     * unless the address was changed in the meantime, then it is about somebody else.
     *
     * @param  string  $action  check:<what>, send, next, use_server
     * @param  array<array-key, mixed>  $input
     * @param  Closure(self): void  $work
     * @param  Closure(array<array-key, mixed>): string  $address  the address of the first administrator in a session
     */
    public function exclusively(string $action, array $input, Closure $work, Closure $address): void
    {
        $store = Cache::store('file')->getStore();
        assert($store instanceof LockProvider);
        $lock = $store->lock('install-mail|'.$this->session->getId(), 45);
        $first = $lock->get() === true;
        if (! $first) {
            try {
                $lock->block(20);
            } catch (LockTimeoutException) {
                $this->say('notice', (string) __('install.mail.busy'));

                return;
            }
            $this->session->start(); // what the request before has written
        }
        try {
            $this->take($input);
            $request = self::keyed((string) json_encode([$action, $this->state('typed'), $this->values()['smtp_password'], $action === 'next' ? $input['code'] ?? '' : '']));
            if (! $first && $this->state('request') === $request) {
                return; // the second click
            }
            $this->put(['request' => $request, 'said' => null]);
            if (! $first && ! in_array($action, ['next', 'use_server'], true) && self::elapsed() > self::CHECKED_IN_TIME) {
                $this->again = $action === 'send';
                $this->say('notice', (string) __('install.mail.other_window'));

                return;
            }
            $this->session->save();
            $before = $this->session->get(self::SESSION);
            $work($this);
            if (! in_array($address($this->stored()), ['', $this->to], true)) {
                $this->session->put(self::SESSION, $before);
                $this->superseded = true;
            }
            $this->session->save();
        } finally {
            $lock->release();
        }
    }

    /**
     * Looks whether direct delivery works here.
     *
     * @param  string  $what  one of DirectChecks::ALL, else everything
     */
    public function check(string $what = 'all'): void
    {
        if (! $this->direct()) {
            return;
        }
        $fields = $this->errors();
        if (isset($fields['mail_from_address']) && $this->typed('mail_from_address') !== '') {
            $this->say('problem', (string) __('install.mail.fields'), fields: $fields);

            return;
        }
        if (isset($fields['dkim_selector'])) {
            $this->say('problem', (string) __('install.mail.fields'), fields: ['dkim_selector' => $fields['dkim_selector']]);
        }
        $this->makeReport(in_array($what, DirectChecks::ALL, true) ? [$what] : null);
    }

    /** Sends a code, when everything it needs is right. */
    public function send(): void
    {
        $way = $this->way();
        if ($way === null) {
            $this->say('problem', (string) __('install.mail.fields'), fields: $this->errors());

            return;
        }
        if ($this->codeOpen() && ($wait = $this->wait()) > 0) {
            $this->say('notice', trans_choice('install.mail.wait', $wait, ['to' => $this->to]));

            return;
        }
        if ($way instanceof DirectMail) {
            $report = $way->report;
            if ($report === null || ! $report->canSend() || $report->at < time() - self::FRESH_SECONDS || $report->fingerprint !== $this->setup()->fingerprint()) {
                $report = $this->makeReport(null);
                $way = new DirectMail($way->fromAddress, $way->fromName, $way->dkim, $report);
                if ($report->canSend() && self::elapsed() > self::CHECKED_IN_TIME) {
                    $this->again = true;
                    $this->say('notice', (string) __('install.mail.checked_again'));

                    return;
                }
            }
            if (! $report->canSend()) {
                $this->say('problem', (string) __('install.mail.not_ready', ['why' => __('mail_check.summary.'.$report->summary())]));

                return;
            }
        }
        $limits = app(RateLimiter::class);
        foreach (self::LIMITS as $name => [$most, $seconds]) {
            if ($limits->tooManyAttempts(self::limit($name, $this->to), $most)) {
                $minutes = max(1, (int) ceil($limits->availableIn(self::limit($name, $this->to)) / 60));
                $this->say('problem', trans_choice('install.mail.too_many_'.$name, $minutes, ['to' => $this->to]));

                return;
            }
        }
        foreach (self::LIMITS as $name => [, $seconds]) {
            $limits->hit(self::limit($name, $this->to), $seconds);
        }
        $this->deliver($way, function () use ($limits): void {
            foreach (self::LIMITS as $name => [, $seconds]) {
                $limits->decrement(self::limit($name, $this->to), $seconds); // nothing went out
            }
        });
    }

    /**
     * The code counts before the mail goes out, and goes again only when it is certain that no mail did: a server may answer too late, and the
     * hoster may end the request while it waits. Then the person has the code, and must be able to use it.
     *
     * @param  Smtp|DirectMail  $way
     * @param  Closure(): void  $nothingSent
     */
    private function deliver(array|DirectMail $way, Closure $nothingSent): void
    {
        $code = Base32H::random();
        $binding = $this->binding($way);
        $before = array_combine(self::CODE_STATE, array_map($this->state(...), self::CODE_STATE));
        $codes = $this->state('binding') === $binding ? $this->openCodes() : [];
        $this->put(['binding' => $binding, 'tries' => 0, 'sent_at' => now()->getTimestamp(), 'proof' => null,
            'codes' => array_slice([['hash' => self::hash($code, $binding), 'until' => now()->getTimestamp() + self::CODE_MINUTES * 60], ...$codes], 0, self::OPEN_CODES)]);
        $this->say('unsure', (string) __('install.mail.unsure'));
        $this->session->save();
        try {
            app(InstallMail::class)->sendCode($way, $this->to, $code);
        } catch (Throwable $e) {
            if ($e instanceof SmtpCheckFailed ? $e->unsure : $e instanceof DirectDeliveryFailed && $e->kind === 'unsure') {
                $this->say('unsure', (string) __('install.mail.unsure'), $e->getMessage());

                return;
            }
            $this->put($before);
            $nothingSent();
            if ($e instanceof DirectDeliveryFailed && in_array($e->kind, ['not_trusted', 'not_trusted_yet'], true)) {
                $this->say('problem', (string) __('install.mail.not_trusted'), $e->getMessage()); // the page its own sentence names is not there yet
            } elseif ($e instanceof SmtpCheckFailed || $e instanceof DirectDeliveryFailed) {
                $this->say('problem', $e->sentence(), $e->getMessage());
            } else {
                report($e);
                $this->say('problem', (string) __('install.mail.not_sent'));
            }

            return;
        }
        $this->say('ok', (string) __($way instanceof DirectMail ? 'install.mail.sent_direct' : 'install.mail.sent', ['to' => $this->to]));
    }

    /** The code from the mail, read as leniently as at the login (Base32H). */
    public function enter(#[SensitiveParameter] string $code): void
    {
        if ($this->proved()) {
            return;
        }
        $way = $this->way();
        if ($way === null) {
            $this->say('problem', (string) __('install.mail.fields'), fields: $this->errors());

            return;
        }
        $binding = $this->binding($way);
        $sent = $this->state('codes');
        if (! is_array($sent) || $sent === []) {
            $this->say('notice', (string) __('install.mail.no_code'));

            return;
        }
        if ($this->state('binding') !== $binding) {
            $this->say('notice', (string) __('install.mail.changed'));

            return;
        }
        $open = $this->openCodes();
        if ($open === []) {
            $this->say('problem', (string) __('install.mail.code_expired', ['minutes' => self::CODE_MINUTES]));

            return;
        }
        $digits = Base32H::code($code);
        if ($digits === null) {
            $this->say('problem', '', fields: ['code' => (string) __('check.code.incomplete')]);

            return;
        }
        $hash = self::hash($digits, $binding);
        foreach ($open as $one) {
            if (hash_equals($one['hash'], $hash)) {
                $this->put(['proof' => $binding, 'codes' => [], 'tries' => 0]);

                return;
            }
        }
        $tries = $this->state('tries');
        $left = self::TRIES - (is_int($tries) ? $tries : 0) - 1;
        if ($left <= 0) {
            $this->put(['codes' => [], 'tries' => 0]);
            $this->say('problem', (string) __('install.mail.code_too_often'));

            return;
        }
        $this->put(['tries' => self::TRIES - $left]);
        $this->say('problem', '', fields: ['code' => trans_choice('install.mail.code_wrong', $left)]);
    }

    /** Whether a code was typed in for just this address and this way of sending. */
    public function proved(): bool
    {
        $proof = $this->state('proof');
        $way = is_string($proof) ? $this->way() : null;

        return $way !== null && hash_equals($proof, $this->binding($way));
    }

    /** Whether a code that is still valid waits to be typed in, for the data as they are. */
    public function codeOpen(): bool
    {
        $way = $this->openCodes() === [] ? null : $this->way();

        return $way !== null && $this->state('binding') === $this->binding($way);
    }

    /** Seconds until another code can be sent. */
    public function wait(): int
    {
        $sent = $this->state('sent_at');

        return is_int($sent) ? max(0, $sent + self::RESEND_SECONDS - now()->getTimestamp()) : 0;
    }

    /**
     * The way of sending as it was typed, null while something in it is missing or wrong.
     *
     * @return Smtp|DirectMail|null
     */
    public function way(): array|DirectMail|null
    {
        if ($this->typed('delivery') === null || $this->errors() !== []) {
            return null;
        }
        $settings = InstallMail::settings($this->values(), $this->organisation);
        if (! $this->direct()) {
            return $settings['username'] === null ? ['password' => null] + $settings : $settings; // without a login no password is needed
        }

        return new DirectMail($settings['from_address'], $settings['from_name'], $this->setup()->dkim, $this->report());
    }

    /** What the checks found, null when there is nothing yet for this sender. */
    public function report(): ?DirectReport
    {
        $report = $this->state('report_for') === $this->to ? DirectReport::fromArray($this->state('report')) : null;

        return $report !== null && $report->domain === (string) $this->setup()->domain ? $report : null;
    }

    /** Whether the page looks by itself: never checked for this sender and key, or an hour ago. */
    public function reportIsOld(): bool
    {
        $report = $this->report();

        return $report === null || $report->isOld(3600) || $report->fingerprint !== $this->setup()->fingerprint();
    }

    public function key(): InstallDkimKey
    {
        return $this->key;
    }

    /**
     * The message of the last action, once.
     *
     * @return Said|null
     */
    public function said(): ?array
    {
        $said = $this->state('said');
        if (! is_array($said) || ! is_string($said['text'] ?? null)) {
            return null;
        }
        $this->put(['said' => null]);

        return ['kind' => is_string($said['kind'] ?? null) ? $said['kind'] : 'notice', 'text' => $said['text'], 'details' => is_string($said['details'] ?? null) ? $said['details'] : null,
            'fields' => array_filter(is_array($said['fields'] ?? null) ? $said['fields'] : [], fn (mixed $text, mixed $field): bool => is_string($text) && is_string($field), ARRAY_FILTER_USE_BOTH)];
    }

    /** @return array<string, string> field => what is wrong with it */
    private function errors(): array
    {
        $delivery = $this->direct() ? 'direct' : 'smtp';
        $names = [];
        foreach (['smtp_host' => 'host', 'smtp_port' => 'port', 'smtp_encryption' => 'encryption', 'smtp_username' => 'username', 'smtp_password' => 'password',
            'mail_from_address' => 'from_address', 'mail_from_name' => 'from_name', 'dkim_selector' => 'selector'] as $field => $text) {
            $names[$field] = (string) __('install.mail.'.$text);
        }
        $errors = [];
        if ($delivery === 'smtp' && $this->typed('smtp_username') !== '' && $this->values()['smtp_password'] === '' && (is_string($this->state('password')) || InstallMail::hasGivenPassword())) {
            $errors['smtp_password'] = (string) __('install.mail.password_other');
        }
        foreach (Validator::make($this->values(), InstallMail::rules($delivery), ['smtp_host.regex' => __('install.mail.host_invalid'), 'mail_from_address.email' => __('public.email_invalid'),
            'smtp_port.integer' => __('check.port'), 'smtp_port.between' => __('check.port')], $names)->errors()->toArray() as $field => $messages) {
            $errors[$field] = $messages[0] ?? '';
        }

        return $errors;
    }

    /** @return array<string, string> the fields with the password */
    private function values(): array
    {
        $values = [];
        foreach (self::FIELDS as $field) {
            $values[$field] = (string) $this->typed($field);
        }
        $kept = $this->state('password');
        $password = $this->hasPassword() && is_string($kept) ? rescue(fn (): string => Crypt::decryptString($kept), '', false) : '';

        return $values + ['smtp_password' => $password !== '' ? $password : (string) InstallMail::givenPassword($values['smtp_host'], $values['smtp_username'])];
    }

    private function setup(): DirectSetup
    {
        $sender = (string) $this->typed('mail_from_address');
        $selector = (string) $this->typed('dkim_selector');
        $plain = new DirectSetup($sender, null, $this->to);
        if ($this->typed('dkim') !== '1' || $plain->domain === null || ! DkimKey::supported()) {
            return $plain;
        }

        return DkimKey::validSelector($selector) ? new DirectSetup($sender, $this->key->for($plain->domain, $selector), $this->to) : $plain;
    }

    /** @param  list<string>|null  $only */
    private function makeReport(?array $only): DirectReport
    {
        $setup = $this->setup();
        if ($setup->dkim !== null) {
            $this->key->rename($setup->dkim->selector);
        }
        $report = app()->makeWith(DirectChecks::class, ['seconds' => 18.0])->run($setup, $this->report(), $only);
        $this->put(['report' => $report->toArray(), 'report_for' => $this->to]);

        return $report;
    }

    /**
     * What a code proves: the address and all data of the way of sending – keyed with the key of the installation, so that the session holds
     * no plain hash of the password.
     *
     * @param  Smtp|DirectMail  $way
     */
    private function binding(array|DirectMail $way): string
    {
        $data = $way instanceof DirectMail ? ['direct', $way->fromAddress, $way->fromName, $way->dkim?->recordName(), $way->dkim?->record()]
            : ['smtp', $way['host'], $way['port'], $way['encryption'], $way['username'], $way['password'], $way['from_address'], $way['from_name']];

        return self::keyed((string) json_encode([EmailAddress::normalise($this->to), $data]));
    }

    private static function hash(#[SensitiveParameter] string $code, string $binding): string
    {
        return self::keyed('code|'.$binding.'|'.$code);
    }

    private static function keyed(#[SensitiveParameter] string $text): string
    {
        return hash_hmac('sha256', 'install-mail|'.$text, config()->string('app.key'));
    }

    /** Where a password belongs to: the server and the user name. */
    private static function login(string $host, string $username): string
    {
        return self::keyed((string) json_encode(['login', InstallMail::sameHost($host), $username]));
    }

    /** @return array<array-key, mixed> the session as it is stored now, also with what other requests have changed */
    private function stored(): array
    {
        $handler = $this->session->getHandler();

        return $handler instanceof InstallSessionHandler ? $handler->current($this->session->getId()) : $this->session->all();
    }

    private static function limit(string $name, string $to): string
    {
        return 'install-code-'.$name.($name === 'address' ? '|'.hash('sha256', EmailAddress::normalise($to)) : '');
    }

    /** Seconds since the request began. */
    private static function elapsed(): float
    {
        $began = request()->server('REQUEST_TIME_FLOAT');

        return is_numeric($began) ? microtime(true) - (float) $began : 0.0;
    }

    /** @return list<array{hash: string, until: int}> */
    private function openCodes(): array
    {
        $open = [];
        foreach (is_array($codes = $this->state('codes')) ? $codes : [] as $code) {
            if (is_array($code) && is_string($code['hash'] ?? null) && is_int($code['until'] ?? null) && $code['until'] > now()->getTimestamp()) {
                $open[] = ['hash' => $code['hash'], 'until' => $code['until']];
            }
        }

        return $open;
    }

    /** @param  array<string, string>  $fields */
    private function say(string $kind, string $text, ?string $details = null, array $fields = []): void
    {
        $this->put(['said' => ['kind' => $kind, 'text' => $text, 'details' => $details === null ? null : mb_scrub($details), 'fields' => $fields]]);
    }

    private function state(string $name): mixed
    {
        $state = $this->session->get(self::SESSION);

        return is_array($state) ? $state[$name] ?? null : null;
    }

    /** @param  array<string, mixed>  $values */
    private function put(array $values): void
    {
        $state = $this->session->get(self::SESSION);
        $this->session->put(self::SESSION, $values + (is_array($state) ? $state : []));
    }
}

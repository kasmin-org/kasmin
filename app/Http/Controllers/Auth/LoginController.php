<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\LoginLinkMail;
use App\Models\LoginToken;
use App\Models\MailAccount;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Auth\AdminLoginNotice;
use App\Support\Auth\LoginLinks;
use App\Support\Auth\Logins;
use App\Support\Input\EmailAddress;
use App\Support\Language;
use App\Support\Mail\MailLinks;
use App\Support\Mail\SmtpCheckFailed;
use App\Support\People\SignUps;
use App\Support\Proxy\ProxyMonitor;
use App\Support\Schema\SchemaGuard;
use App\Support\Schema\SchemaStatus;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

use function Illuminate\Support\defer;

/**
 * Passwordless login: e-mail → link and code. Opening a link never logs in by itself (mail scanners open links);
 * the page shows a button that has to be pressed. Who may log in decides Logins (0.34: every person with a login
 * address who is not locked, not anonymised and old enough); the answer never shows whether an address is known.
 *
 * 02b: the code of a login mail only works in the browser that asked for it (LoginLinks). A link opened in a browser
 * where somebody else is logged in shows whose link it is, its code for the browser that asked, and – only when the link was
 * asked for in this very browser (19B, LoginLinks::requestedHere()) – a button to log in here instead (POST); otherwise the
 * hint to log out first. Showing the page uses nothing. The same person already logged in simply goes on.
 */
class LoginController extends Controller
{
    /** The purpose of the one login that the web installer hands to the first administrator. */
    public const string INSTALLATION = 'installation';

    public function __construct(private readonly LoginLinks $links, private readonly SchemaGuard $schema, private readonly SignUps $signUps) {}

    /** While an upgrade of the database is pending, only administrators log in (they run it). */
    private function upgradePending(): bool
    {
        return $this->schema->status() === SchemaStatus::UpgradeRequired;
    }

    public function show(): View
    {
        // On the way to the admin interface (it sent here): without JavaScript the page says that the administration needs
        // it, before the person logs in (0.45). The portal works without; its people only get a hint.
        $intended = (string) session('url.intended', '');
        $admin = url('/admin');

        return view('auth.login', ['forAdmin' => $intended === $admin || str_starts_with($intended, $admin.'/') || str_starts_with($intended, $admin.'?')]);
    }

    public function send(Request $request): RedirectResponse
    {
        $email = EmailAddress::normalise((string) $request->validate(['email' => ['required', 'email', 'max:254']])['email']);

        return $this->sendTo($email);
    }

    public function sendTo(string $email): RedirectResponse
    {
        $person = Logins::find($email);

        if ($person !== null && $person->mayLogIn() && (! $this->upgradePending() || $person->isAdministrator()) && $this->links->mayMail($email)) {
            // The code only for this browser (02b): the mail may show it on a locked phone.
            ['token' => $token, 'code' => $code] = $this->links->issue($person, sentTo: $email, browser: LoginLinks::browser(request()->session()));
            Mail::to($email)->locale(Language::current())
                ->send(new LoginLinkMail($person->first_name, MailLinks::route('login.link', $token), $code, LoginLinks::LINK_MINUTES));
        }

        // Same answer whether or not the address exists (no account enumeration).
        return to_route('login.code')->with('email', $email)->with('status', __('auth_link.sent'));
    }

    public function showLink(Request $request, string $token): View|RedirectResponse
    {
        $model = $this->links->findByToken($token);
        if ($model === null) {
            Audit::record('login.failed', null, null, ['method' => 'link', 'reason' => 'invalid_or_expired'], 'system');

            return view('auth.link', ['valid' => false, 'token' => $token]);
        }
        $current = $request->user();
        $owner = $model->person;
        if ($current instanceof Person && $owner !== null) {
            if ($current->is($owner)) {
                if ($this->enough($request, $model)) {
                    // Already logged in as the person of the link: only that the mail arrived is new (after an installation, N11).
                    if ($model->purpose === 'login') {
                        Logins::confirmAddress($owner, $model->sent_to, 'magic_link');
                    }

                    return $this->home($request, $current);
                }
            } else {
                Audit::record('login.link_other_person_shown', $owner, null, ['token_id' => $model->id, 'purpose' => $model->purpose, 'logged_in' => $current->id], 'system');

                return view('auth.link-other', [
                    'token' => $token, 'owner' => $owner->fullName(), 'current' => $current->fullName(),
                    'code' => $this->links->shownCode($model, $token), 'switch' => LoginLinks::requestedHere($model, $request->session()),
                    'mailLink' => $model->purpose === 'mail_link',
                ]);
            }
        }

        return view('auth.link', ['valid' => true, 'token' => $token]);
    }

    public function consumeLink(Request $request, string $token): RedirectResponse
    {
        $model = $this->links->findByToken($token);
        $current = $request->user();
        // Somebody is logged in: the same person goes on; another person decides on the page of the link (switchLink).
        if ($model !== null && $current instanceof Person) {
            if (! $current->is($model->person)) {
                return to_route('login.link', $token);
            }
            if ($this->enough($request, $model)) {
                return $this->home($request, $current);
            }
        }
        $used = $model !== null ? $this->links->consume($model) : null; // null: used meanwhile by another request
        if ($used === null) {
            Audit::record('login.failed', null, null, ['method' => 'link', 'reason' => 'invalid_or_expired'], 'system');

            return to_route('login')->withErrors(['email' => __('auth_link.invalid')]);
        }

        return $this->login($request, $used, $this->method($used));
    }

    /**
     * "Log in here in this browser instead": logs out the person of this browser (session and remembered device end) and
     * logs in the person of the link. Only by POST with the form token, and only for a link asked for in this browser (19B).
     */
    public function switchLink(Request $request, string $token): RedirectResponse
    {
        $current = $request->user();
        if (! $current instanceof Person) {
            return $this->consumeLink($request, $token);
        }
        $model = $this->links->findByToken($token);
        if ($model !== null && ! $current->is($model->person) && ! LoginLinks::requestedHere($model, $request->session())) {
            Audit::record('login.switch_refused', $model->person, null, ['token_id' => $model->id, 'purpose' => $model->purpose, 'logged_in' => $current->id], 'system');

            return to_route('login.link', $token); // asked for in another browser, or a link of a mail: the page asks to log out first
        }
        $used = $model !== null && ! $current->is($model->person) ? $this->links->consume($model) : null;
        if ($used === null) {
            return to_route('login.link', $token); // used meanwhile, expired, or the own link: the page says which
        }
        $owner = $used->person;
        Audit::record('login.switched', $owner, null, ['token_id' => $used->id, 'purpose' => $used->purpose, 'logged_out' => $current->id]);
        Audit::record('logout', $current, null, ['reason' => 'switched', 'to' => $owner?->id]);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->login($request, $used, $this->method($used))
            ->with('status', __('auth_link.switched', ['current' => $current->fullName(), 'owner' => $owner?->fullName() ?? '']));
    }

    /**
     * After a sign-up was confirmed (link or code, 02b): the new person is logged in and goes to the portal. Where somebody
     * else is logged in in this browser, the address stays confirmed and the page of a link elsewhere offers the code for the
     * browser that signed up and "log in here instead".
     *
     * @param  array{token: string, code: string|null, model: LoginToken}  $issued
     */
    public function confirmed(Request $request, array $issued, string $method): View|RedirectResponse
    {
        $model = $issued['model'];
        $owner = $model->person;
        $current = $request->user();
        if ($current instanceof Person && $owner !== null) {
            if ($current->is($owner)) {
                return $this->home($request, $current); // signed up again while logged in: nothing to do
            }
            Audit::record('login.link_other_person_shown', $owner, null, ['token_id' => $model->id, 'purpose' => 'sign_up', 'logged_in' => $current->id], 'system');

            return view('auth.link-other', [
                'token' => $issued['token'], 'owner' => $owner->fullName(), 'current' => $current->fullName(),
                'code' => $issued['code'], 'intro' => 'auth_link.other_intro_sign_up', 'switch' => LoginLinks::requestedHere($model, $request->session()), 'mailLink' => false,
            ]);
        }
        $used = $this->links->consume($model);

        return $used !== null ? $this->login($request, $used, $method) : to_route('login')->withErrors(['email' => __('auth_link.invalid')]);
    }

    /**
     * The button of the last page of the web installer (N11, 29): whoever installed Kasmin goes on as the first administrator, once and
     * within an hour. It named the address of this person itself, so the login gives it nothing it did not have. The address is not
     * confirmed by that: a login mail goes to it, and Kasmin reminds of it until it was opened (sendConfirmation()).
     */
    public function afterInstallation(Request $request, string $token): RedirectResponse
    {
        $model = $this->links->findByToken($token);
        $used = $model?->purpose === self::INSTALLATION ? $this->links->consume($model) : null;
        if ($used === null) {
            return $request->user() instanceof Person ? $this->home($request, $request->user()) : to_route('login')->withErrors(['email' => __('auth_link.invalid')]);
        }

        return $this->login($request, $used, 'installation');
    }

    /**
     * Sends the person that is logged in a login mail to its own address, which is not confirmed yet – and says what is wrong when the mail server
     * does not take it: that is what the reminder is there for.
     */
    public function sendConfirmation(Request $request): RedirectResponse
    {
        $person = $request->user();
        $address = $person instanceof Person ? Logins::unconfirmed($person) : null;
        if ($person instanceof Person && $address !== null) {
            try {
                $sent = $this->askForConfirmation($person, $address);
                Notification::make()->title(__($sent ? 'auth_link.unconfirmed_sent' : 'auth_link.unconfirmed_wait', ['address' => $address]))->status($sent ? 'success' : 'warning')->send();
            } catch (TransportExceptionInterface $e) {
                $account = MailAccount::main();
                $why = new SmtpCheckFailed('login', $e->getMessage(), ['host' => (string) $account?->smtp_host, 'port' => (int) $account?->smtp_port, 'encryption' => (string) $account?->smtp_encryption, 'username' => $account?->smtp_username], $address);
                Notification::make()->title(__('auth_link.unconfirmed_failed', ['address' => $address]))->body($why->sentence())->danger()->persistent()->send();
            }
        }

        return back();
    }

    /** Whether a mail went out: not more than a few to one address within a quarter of an hour. */
    private function askForConfirmation(Person $person, string $address): bool
    {
        if (! $this->links->mayMail($address)) {
            return false;
        }
        ['token' => $token] = $this->links->issue($person, sentTo: $address);
        Mail::to($address)->locale(Language::current())
            ->send(new LoginLinkMail($person->first_name, MailLinks::route('login.link', $token), null, LoginLinks::LINK_MINUTES, __('auth_link.unconfirmed_mail')));

        return true;
    }

    private function method(LoginToken $token): string
    {
        return match ($token->purpose) {
            'mail_link' => 'mail_link', 'cli' => 'cli_link', default => 'magic_link',
        };
    }

    /** The login of this session is at least what the link gives: a full login, or a limited link. */
    private function enough(Request $request, LoginToken $token): bool
    {
        return $request->session()->get('login_scope') !== 'limited' || $token->scope === 'limited';
    }

    private function home(Request $request, Person $person): RedirectResponse
    {
        $limited = $request->session()->get('login_scope') === 'limited';

        return redirect()->intended($person->isAdministrative() && ! $limited ? '/admin' : route('portal'));
    }

    public function showCode(): View
    {
        return view('auth.code', ['email' => session('email'), 'signUp' => is_array(session(SignUps::SESSION_KEY))]);
    }

    public function consumeCode(Request $request): RedirectResponse|View
    {
        $data = $request->validate(['email' => ['required', 'email'], 'code' => ['required', 'string', 'max:20']]);
        $browser = $request->session()->get(LoginLinks::BROWSER_KEY);
        $browser = is_string($browser) ? $browser : null;
        // The code of a confirmation mail of a sign-up in this browser (02b); once confirmed, codes are login codes again.
        $pending = $request->session()->get(SignUps::SESSION_KEY);
        $signUp = is_array($pending) && is_int($pending['id'] ?? null) && ($pending['email'] ?? null) === EmailAddress::normalise((string) $data['email'])
            ? $this->signUps->pending($pending['id']) : null;
        if ($signUp !== null) {
            if (! $this->signUps->redeemCode($signUp, (string) $data['code'], $browser)) {
                $other = $this->signUps->refusal === 'other_browser';
                Audit::record('login.failed', null, null, ['method' => 'sign_up_code', 'reason' => $other ? 'other_browser' : 'wrong_code'], 'system');

                return back()->withInput()->withErrors(['code' => __($other ? 'auth_link.code_other_browser' : 'auth_link.code_refused')]);
            }
            $issued = $this->signUps->confirm($signUp);
            $request->session()->forget(SignUps::SESSION_KEY);

            return $issued !== null ? $this->confirmed($request, $issued, 'sign_up_code') : to_route('login')->withErrors(['email' => __('auth_link.invalid')]);
        }
        $person = Logins::find((string) $data['email']);
        $model = $person !== null ? $this->links->redeemCode($person, $data['code'], $browser) : null;

        if ($model === null) {
            $other = $this->links->refusal === 'other_browser';
            Audit::record('login.failed', $person, null, ['method' => 'code', 'reason' => $other ? 'other_browser' : 'wrong_code'], 'system');

            return back()->withInput()->withErrors(['code' => __($other ? 'auth_link.code_other_browser' : 'auth_link.code_refused')]);
        }

        return $this->login($request, $model, 'code');
    }

    public function logout(Request $request): RedirectResponse
    {
        Audit::record('logout', $request->user());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login');
    }

    private function login(Request $request, LoginToken $token, string $method): RedirectResponse
    {
        $person = $token->person;
        // Locked, anonymised, too young or without a login address since the mail was sent: no login (V17).
        if ($person === null || ! $person->mayLogIn()) {
            Audit::record('login.failed', $person, null, ['method' => $method, 'reason' => 'not_allowed'], 'system');

            return to_route('login')->withErrors(['email' => __('auth_link.invalid')]);
        }
        // Remembered devices only for full logins without administrative role: every administrator login is reported (LG02).
        $limited = $token->scope === 'limited';
        $pending = $this->upgradePending();
        if ($pending && ($limited || ! $person->isAdministrator())) {
            return to_route('login')->withErrors(['email' => __('system.upgrade.only_administrators')]);
        }
        Auth::login($person, remember: ! $limited && ! $person->isAdministrative());
        $request->session()->regenerate();
        $request->session()->put('login_scope', $token->scope);
        $request->session()->forget(SignUps::SESSION_KEY); // the page of the code asks for a sign-up no longer
        $this->remember($person, ['last_login_at' => now()]);
        // A code or the link of a login mail proves the address it went to (Logins); links in other mails do not.
        if ($token->purpose === 'login') {
            Logins::confirmAddress($person, $token->sent_to, $method);
        }

        Audit::record('login.succeeded', $person, null, [
            'method' => $method, 'token_id' => $token->id, 'purpose' => $token->purpose, 'scope' => $token->scope,
        ], 'person', $person->id);

        if ($token->purpose === self::INSTALLATION) {
            // Nobody needs to be told about this login. The mail goes out after the answer: a mail server that does not work or says nothing must
            // neither stop nor hold it.
            defer(fn () => rescue(fn () => ($address = Logins::unconfirmed($person)) !== null && $this->askForConfirmation($person, $address)));

            return $person->requiresSecondFactor() ? to_route('two-factor') : redirect('/admin');
        }
        // The notice uses tables that may still be upgraded.
        $pending ? rescue(fn () => app(AdminLoginNotice::class)->send($person, $request, $method), report: false) : app(AdminLoginNotice::class)->send($person, $request, $method);
        // 02g: the login of an administrator checks whether its request came through Cloudflare (ProxyMonitor); never stops the login.
        rescue(fn () => app(ProxyMonitor::class)->atAdminLogin($person, $request), report: ! $pending);
        // The second factor also before the upgrade.
        $secondFactor = $person->requiresSecondFactor();
        if ($pending && ! $secondFactor) {
            return to_route('system.upgrade');
        }

        if ($secondFactor) {
            if ($pending) {
                $request->session()->put('url.intended', route('system.upgrade'));
            }

            return to_route('two-factor');
        }

        return redirect()->intended($person->isAdministrative() && ! $limited ? '/admin' : route('portal'));
    }

    /**
     * Writes fields of the login without an entry "person changed" and without changing "updated" of the person.
     *
     * @param  array<string, mixed>  $values
     */
    private function remember(Person $person, array $values): void
    {
        $person->forceFill($values);
        $person->timestamps = false;
        $person->saveQuietly();
        $person->timestamps = true;
    }
}

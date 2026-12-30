<?php

namespace App\Support\People;

use App\Mail\ConfirmSignUpMail;
use App\Mail\LoginLinkMail;
use App\Models\Group;
use App\Models\LoginToken;
use App\Models\Person;
use App\Models\PublicForm;
use App\Models\SignUp;
use App\Support\Audit\Audit;
use App\Support\Auth\Base32H;
use App\Support\Auth\LoginLinks;
use App\Support\Auth\Logins;
use App\Support\Auth\ProofOfWork;
use App\Support\Events\PublicForms;
use App\Support\Input\EmailAddress;
use App\Support\Input\EmailWithDomain;
use App\Support\Mail\MailLinks;
use App\Support\Mail\Newsletter;
use App\Support\Mail\Notifier;
use App\Support\Mail\PersonalMails;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Sign-up of legal guardians: nothing is created before the address is confirmed; unconfirmed sign-ups expire.
 *
 * The confirmation mail carries a link and – for a sign-up made in a browser – a code, like the login mail: the code is
 * in the subject and only works in the browser that signed up (its hash is kept in the encrypted data of the sign-up); the
 * link works anywhere. Confirming with either logs the person in (LoginController::confirmed). The page after the form
 * notes the sign-up in the session (SESSION_KEY) – the same page and text whether or not the address was known.
 */
class SignUps
{
    public const DAYS = 3;

    /** Key in the session: the sign-up of this browser waiting for its code (id null: the address was known, or no mail). */
    public const SESSION_KEY = 'sign_up';

    /** Wrong codes for the sign-ups of one address before the code entry closes for 30 minutes (the links keep working). */
    public const CODE_FAILURES = 5;

    /** Why the last code was refused, if it was right but typed in another browser: "other_browser". */
    public ?string $refusal = null;

    public function __construct(private readonly LoginLinks $links) {}

    /**
     * The sign-up form: name, address, consent; then a link to confirm. The answer is the
     * same whether or not the address is known.
     */
    public function fromRequest(PublicForm $form, Request $request): RedirectResponse
    {
        abort_unless($form->kind === 'signup' && $form->active, 404);
        // Honeypot: bots fill every field.
        if ((string) $request->input('website') !== '') {
            $request->session()->put(self::SESSION_KEY, ['id' => null, 'email' => '']);

            return to_route('login.code');
        }
        abort_unless($form->state() === 'open', 403);
        // The minimum age of the form: the form has no date of birth, so a tick confirms it.
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:120'],
            'last_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', new EmailWithDomain, 'max:254'],
            'privacy' => ['accepted'],
        ] + (PublicForms::asksAgeConfirmation($form) ? ['age_confirmed' => ['accepted']] : []), PublicForms::messages($form), PublicForms::attributes());
        if (! ProofOfWork::valid($request->input('pow'))) {
            return back()->withInput()->withErrors(['pow' => __('public.check_failed')]);
        }
        $id = $this->request([
            'first_name' => (string) $data['first_name'], 'last_name' => (string) $data['last_name'], 'email' => (string) $data['email'],
            'newsletter' => Newsletter::asks($form) && $request->boolean('newsletter') ? (string) __('public.newsletter_consent') : null,
            'public_form_id' => $form->id,
        ]);
        // The page of the code asks to confirm the address – also when it was known and a login mail went out instead.
        $request->session()->put(self::SESSION_KEY, ['id' => $id, 'email' => EmailAddress::normalise((string) $data['email'])]);

        return to_route('login.code')->with('email', $data['email']);
    }

    /**
     * Sends the confirmation mail (or a login mail to a known address). Returns the sign-up, if one was made.
     *
     * @param  array{first_name: string, last_name: string, email: string, newsletter?: string|null, public_form_id?: int}  $data
     */
    public function request(array $data): ?int
    {
        $email = EmailAddress::normalise($data['email']);
        PersonalMails::refuseUndeliverable($email);
        PersonalMails::answerFirst(null); // the same answer also where no mail goes out
        if (! $this->links->mayMail($email)) {
            return null; // Same answer as always; the address gets no further mail for a while.
        }
        // A code only for the browser that filled in the form; through the API only the link.
        $browser = request()->hasSession() && ! request()->is('api/*') ? LoginLinks::browser(request()->session()) : null;
        // Somebody who already logs in with the address gets a login mail instead (0.34: the person is the login).
        $known = Logins::find($email);
        if ($known !== null) {
            if ($known->mayLogIn()) {
                ['token' => $token, 'code' => $code] = $this->links->issue($known, sentTo: $email, browser: $browser);
                PersonalMails::afterAnswer(new LoginLinkMail($data['first_name'], MailLinks::route('login.link', $token), $code, LoginLinks::LINK_MINUTES), $email, now()->addMinutes(LoginLinks::LINK_MINUTES));
            }

            return null;
        }
        $token = Str::random(48);
        $code = $browser !== null ? LoginLinks::codeOf($token, 'sign_up') : null;
        $binding = $code !== null ? ['code_hash' => hash('sha256', $code), 'browser_hash' => LoginLinks::browserHash($browser)] : [];
        $signUp = SignUp::query()->create(['token_hash' => hash('sha256', $token), 'data' => ['email' => $email] + $data + $binding, 'expires_at' => now()->addDays(self::DAYS)]);
        PersonalMails::afterAnswer(new ConfirmSignUpMail(trim($data['first_name'].' '.$data['last_name']), MailLinks::route('register.confirm', $token), self::DAYS, $code !== null ? Base32H::format($code) : null), $email, now()->addDays(self::DAYS));

        return $signUp->id;
    }

    /**
     * The code of the confirmation mail, typed in this browser ($browser: its secret). Five wrong codes for an address close
     * the code entry of all its sign-ups for 30 minutes – counted per address like the login codes per person, so that more
     * sign-ups (each with a code of its own) give no more guesses; the right code in another browser is
     * refused without counting ($refusal).
     */
    public function redeemCode(SignUp $signUp, string $code, #[\SensitiveParameter] ?string $browser): bool
    {
        $this->refusal = null;
        $key = 'sign-up-code-failures|'.hash('sha256', EmailAddress::normalise((string) ($signUp->data['email'] ?? '')));
        $hash = $signUp->data['code_hash'] ?? null;
        if (! is_string($hash) || RateLimiter::tooManyAttempts($key, self::CODE_FAILURES)) {
            return false;
        }
        $code = Base32H::normalize($code);
        if (strlen($code) === LoginLinks::CODE_LENGTH && hash_equals($hash, hash('sha256', $code))) {
            if (! hash_equals((string) ($signUp->data['browser_hash'] ?? ''), LoginLinks::browserHash((string) $browser))) {
                $this->refusal = 'other_browser';

                return false;
            }
            RateLimiter::clear($key);

            return true;
        }
        RateLimiter::hit($key, LoginLinks::CODE_LOCK_SECONDS);

        return false;
    }

    /** An open sign-up by its number (the one this browser made, SESSION_KEY). */
    public function pending(int $id): ?SignUp
    {
        $signUp = SignUp::query()->whereKey($id)->where('expires_at', '>', now())->first();

        return $signUp !== null && $this->stillOpen($signUp) ? $signUp : null;
    }

    public function find(string $token): ?SignUp
    {
        return SignUp::query()->where('token_hash', hash('sha256', $token))->where('expires_at', '>', now())->first();
    }

    /**
     * Whether the sign-up may still be confirmed: its form (or, for sign-ups requested before there were sign-up forms,
     * any sign-up form) is switched on. Switching the form off stops pending confirmations too.
     */
    public function stillOpen(SignUp $signUp): bool
    {
        $formId = $signUp->data['public_form_id'] ?? null;

        return $formId !== null
            ? PublicForm::query()->whereKey($formId)->where('kind', 'signup')->where('active', true)->exists()
            : PublicForm::signUp() !== null;
    }

    /**
     * Whether the person may add children in the portal: a legal guardian of children already, or anybody with a sign-up
     * form switched on; never without children and legal guardians.
     */
    public static function mayAddChildren(?Person $guardian): bool
    {
        return $guardian !== null && Children::used() && ($guardian->wards()->exists() || PublicForm::signUp() !== null);
    }

    /**
     * Creates the person with the confirmed address as its login address; returns a login token, because the link or code has
     * proved the address. Null if the person may not log in (e.g. the address was taken and locked meanwhile). The
     * token has a code for the browser that signed up, should the confirmation happen in another one.
     *
     * @return array{token: string, code: string|null, model: LoginToken}|null
     */
    public function confirm(SignUp $signUp): ?array
    {
        $browserHash = $signUp->data['browser_hash'] ?? null;
        $person = DB::transaction(function () use ($signUp) {
            $signUp = SignUp::query()->whereKey($signUp->id)->lockForUpdate()->firstOrFail();
            $data = $signUp->data;
            SignUp::query()->whereKey($signUp->id)->delete();
            $existing = Logins::find((string) $data['email']);
            if ($existing !== null) {
                return $existing; // signed up twice before confirming
            }
            $person = Person::query()->create(['first_name' => $data['first_name'], 'last_name' => $data['last_name']]);
            $person->contactPoints()->create(['type' => 'email', 'value' => $data['email'], 'verified_at' => now()]);
            if (($data['newsletter'] ?? null) !== null && Newsletter::enabled()) {
                Newsletter::set($person, true, 'sign_up', $data['newsletter']);
            }
            // The group of the sign-up form, if it has one.
            $groupId = isset($data['public_form_id']) ? PublicForm::query()->whereKey($data['public_form_id'])->value('group_id') : null;
            $group = $groupId !== null ? Group::query()->whereKey($groupId)->where('kind', 'manual')->first() : null;
            if ($group !== null) {
                GroupMembers::join($group, $person->id, 'public_form', trigger: false);
            }
            Audit::record('registration.guardian', $person, null, ['source' => 'public_form'], 'system');
            app(Notifier::class)->event('registrations', __('portal.notify_signup', ['name' => $person->fullName()]), url('/admin/people/'.$person->id));
            if (app(Duplicates::class)->of($person) !== []) {
                app(Notifier::class)->event('registrations', __('portal.notify_duplicate', ['name' => $person->fullName()]), url('/admin/duplicates'));
            }

            return $person;
        });

        return $person->mayLogIn() ? $this->links->issue($person, browserHash: is_string($browserHash) ? $browserHash : null) : null;
    }

    public function expire(): int
    {
        return SignUp::query()->where('expires_at', '<', now())->delete();
    }
}

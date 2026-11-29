<?php

namespace App\Support\Auth;

use App\Mail\ConfirmationCodeMail;
use App\Models\User;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use PragmaRX\Google2FAQRCode\Google2FA;

/**
 * Confirming once more before something that gives away a secret (S1: the key of the installation). Kasmin has no
 * passwords, so the confirmation is the second factor where the person has set it up – a fresh code of the
 * authenticator app – and otherwise a one-time code sent to the address of the login. A mailed code is valid for ten
 * minutes and once; it is sent directly (not stored in the mail log). Five wrong codes within 15 minutes close the
 * confirmation for that person for a while; every failure is in the audit log.
 */
class Reconfirm
{
    public const CODE_MINUTES = 10;

    public const MAX_FAILURES = 5;

    public const LOCK_SECONDS = 15 * 60;

    /** "totp" for a confirmed second factor, else "mail". */
    public function method(User $user): string
    {
        return $user->two_factor_confirmed_at !== null && filled($user->two_factor_secret) ? 'totp' : 'mail';
    }

    /** Sends a new code (the one sent before stops working). */
    public function sendCode(User $user, string $purpose): void
    {
        $code = Base32H::random(LoginLinks::CODE_LENGTH);
        Cache::put($this->cacheKey($user, $purpose), hash('sha256', $user->id.'|'.$purpose.'|'.$code), now()->addMinutes(self::CODE_MINUTES));
        Mail::to($user->email)->send(new ConfirmationCodeMail($user->name, Base32H::format($code), self::CODE_MINUTES));
        Audit::record('reconfirm.code_sent', $user, null, ['purpose' => $purpose]);
    }

    public function lockedOut(User $user, string $purpose): bool
    {
        return RateLimiter::tooManyAttempts($this->limiterKey($user, $purpose), self::MAX_FAILURES);
    }

    /** Whether the code confirms the person now. A mailed code is used up by a correct entry. */
    public function verify(User $user, string $purpose, string $code): bool
    {
        if ($this->lockedOut($user, $purpose)) {
            return false;
        }
        $ok = $this->method($user) === 'totp' ? $this->totp($user, $code) : $this->mailed($user, $purpose, $code);
        if (! $ok) {
            RateLimiter::hit($this->limiterKey($user, $purpose), self::LOCK_SECONDS);
            Audit::record('reconfirm.failed', $user, null, ['purpose' => $purpose, 'method' => $this->method($user)]);

            return false;
        }
        RateLimiter::clear($this->limiterKey($user, $purpose));
        Audit::record('reconfirm.passed', $user, null, ['purpose' => $purpose, 'method' => $this->method($user)]);

        return true;
    }

    private function totp(User $user, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';

        return preg_match('/^\d{6}$/', $code) === 1 && (new Google2FA)->verifyKey((string) $user->two_factor_secret, $code, 1);
    }

    private function mailed(User $user, string $purpose, string $code): bool
    {
        $stored = Cache::get($this->cacheKey($user, $purpose));
        $normalised = Base32H::normalize($code);
        if (! is_string($stored) || strlen($normalised) !== LoginLinks::CODE_LENGTH || ! hash_equals($stored, hash('sha256', $user->id.'|'.$purpose.'|'.$normalised))) {
            return false;
        }
        Cache::forget($this->cacheKey($user, $purpose)); // once

        return true;
    }

    private function cacheKey(User $user, string $purpose): string
    {
        return 'reconfirm|'.$purpose.'|'.$user->id;
    }

    private function limiterKey(User $user, string $purpose): string
    {
        return 'reconfirm-failures|'.$purpose.'|'.$user->id;
    }
}

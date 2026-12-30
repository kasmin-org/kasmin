<?php

namespace App\Support\Auth;

use App\Mail\ConfirmationCodeMail;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Mail\PersonalMails;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Confirming once more before something that gives away a secret (the key of the installation). Kasmin has no
 * passwords, so the confirmation is a one-time code sent to the login address of the person. It is valid for ten
 * minutes and once; it is sent directly (not stored in the mail log). Five wrong codes within 15 minutes close the
 * confirmation for that person for a while; every failure is in the audit log.
 */
class Reconfirm
{
    public const CODE_MINUTES = 10;

    public const MAX_FAILURES = 5;

    public const LOCK_SECONDS = 15 * 60;

    /**
     * Sends a new code (the one sent before stops working).
     *
     * @throws TransportExceptionInterface when the mail server does not take it
     */
    public function sendCode(Person $person, string $purpose): void
    {
        $code = Base32H::random(LoginLinks::CODE_LENGTH);
        Cache::put($this->cacheKey($person, $purpose), hash('sha256', $person->id.'|'.$purpose.'|'.$code), now()->addMinutes(self::CODE_MINUTES));
        PersonalMails::now(new ConfirmationCodeMail($person->fullName(), Base32H::format($code), self::CODE_MINUTES), (string) $person->loginEmail(), now()->addMinutes(self::CODE_MINUTES));
        Audit::record('reconfirm.code_sent', $person, null, ['purpose' => $purpose]);
    }

    public function lockedOut(Person $person, string $purpose): bool
    {
        return RateLimiter::tooManyAttempts($this->limiterKey($person, $purpose), self::MAX_FAILURES);
    }

    /** Whether the code confirms the person now. It is used up by a correct entry. */
    public function verify(Person $person, string $purpose, #[\SensitiveParameter] string $code): bool
    {
        if ($this->lockedOut($person, $purpose)) {
            return false;
        }
        if (! $this->mailed($person, $purpose, $code)) {
            RateLimiter::hit($this->limiterKey($person, $purpose), self::LOCK_SECONDS);
            Audit::record('reconfirm.failed', $person, null, ['purpose' => $purpose]);

            return false;
        }
        RateLimiter::clear($this->limiterKey($person, $purpose));
        Audit::record('reconfirm.passed', $person, null, ['purpose' => $purpose]);

        return true;
    }

    private function mailed(Person $person, string $purpose, string $code): bool
    {
        $stored = Cache::get($this->cacheKey($person, $purpose));
        $normalised = Base32H::normalize($code);
        if (! is_string($stored) || strlen($normalised) !== LoginLinks::CODE_LENGTH || ! hash_equals($stored, hash('sha256', $person->id.'|'.$purpose.'|'.$normalised))) {
            return false;
        }
        Cache::forget($this->cacheKey($person, $purpose)); // once

        return true;
    }

    private function cacheKey(Person $person, string $purpose): string
    {
        return 'reconfirm|'.$purpose.'|'.$person->id;
    }

    private function limiterKey(Person $person, string $purpose): string
    {
        return 'reconfirm-failures|'.$purpose.'|'.$person->id;
    }
}

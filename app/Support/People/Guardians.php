<?php

namespace App\Support\People;

use App\Mail\LoginLinkMail;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Auth\LoginLinks;
use App\Support\Auth\Logins;
use App\Support\Input\EmailAddress;
use App\Support\LocalTime;
use App\Support\Mail\Composer;
use App\Support\Mail\MailLinks;
use App\Support\Mail\PersonalMails;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * The legal guardian and its child: own login address of a child, end at the legal age. Since 0.44
 * a child has exactly one legal guardian; further legal guardians are neither invited in the portal nor named by minors on
 * public forms – the other legal guardian is an emergency contact of the child.
 */
class Guardians
{
    /**
     * May this child get an own login address now? From the minimum age, if it has none yet and may log in
     * otherwise (not locked, not anonymised).
     */
    public function mayHaveLogin(Person $child): bool
    {
        return Children::used() && $child->getAttribute('anonymised_at') === null && $child->login_locked_at === null
            && Logins::addresses($child)->isEmpty() && ($child->ageAt() ?? 0) >= Logins::minimumAge();
    }

    /**
     * The legal guardian gives the child an own login address; the first login with it confirms it.
     *
     * @throws RuntimeException when this address is not possible
     * @throws TransportExceptionInterface when the mail cannot be delivered: then nothing is changed
     */
    public function createLogin(Person $child, Person $by, string $email): void
    {
        $email = EmailAddress::normalise($email);
        if (! $this->mayHaveLogin($child) || Logins::takenByOther($email, $child->id)) {
            throw new RuntimeException(__('portal.login_not_possible'));
        }
        $point = $child->contactPoints()->create(['type' => 'email', 'value' => $email]);
        if (! $child->mayLogIn()) {
            Audit::record('child_login.created', $child, null, ['by' => $by->id]);

            return;
        }
        ['token' => $token, 'code' => $code, 'model' => $model] = app(LoginLinks::class)->issue($child, sentTo: $email);
        try {
            PersonalMails::now(new LoginLinkMail($child->first_name, MailLinks::route('login.link', $token), $code, LoginLinks::LINK_MINUTES), $email, now()->addMinutes(LoginLinks::LINK_MINUTES), retry: true);
        } catch (TransportExceptionInterface $e) {
            // Without the mail there is no login: the address goes again, so that the legal guardian can correct it.
            $model->delete();
            $point->delete();

            throw $e;
        }
        Audit::record('child_login.created', $child, null, ['by' => $by->id]);
    }

    /** Guardianships end at 18 (Children::ADULT_AGE); both sides are told. */
    public function endAtAge(): int
    {
        if (! Children::used()) {
            return 0;
        }
        $limit = LocalTime::today()->subYears(Children::ADULT_AGE)->toDateString();
        $ended = 0;
        foreach (Person::query()->whereNull('anonymised_at')->whereDate('birth_date', '<=', $limit)->whereHas('guardians')->with('guardians')->get() as $person) {
            $guardians = $person->guardians;
            DB::transaction(function () use ($person) {
                DB::table('guardianships')->where('child_id', $person->id)->whereNull('ends_on')->update(['ends_on' => LocalTime::today()->subDay()->toDateString(), 'updated_at' => now()]);
                Audit::record('guardianship.ended', $person, null, ['reason' => 'age'], 'system');
            });
            foreach ([$person, ...$guardians->all()] as $recipient) {
                app(Composer::class)->queue('guardianship_ended', $recipient, ['children' => [$person]]);
            }
            $ended++;
        }

        return $ended;
    }
}

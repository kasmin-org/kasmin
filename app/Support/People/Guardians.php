<?php

namespace App\Support\People;

use App\Mail\LoginLinkMail;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Auth\LoginLinks;
use App\Support\Auth\Logins;
use App\Support\LocalTime;
use App\Support\Mail\Composer;
use App\Support\Mail\MailLinks;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The legal guardian and its child: own login address of a child (GP22, PE04), end at the legal age (PE05). Since 0.44 (P38)
 * a child has exactly one legal guardian; further legal guardians are neither invited in the portal nor named by minors on
 * public forms (B1) – the other legal guardian is an emergency contact of the child.
 */
class Guardians
{
    /**
     * May this child get an own login address now (PE04)? From the minimum age, if it has none yet and may log in
     * otherwise (not locked, not anonymised). Only the administration can allow a login before that age (R26).
     */
    public function mayHaveLogin(Person $child): bool
    {
        return Children::used() && $child->getAttribute('anonymised_at') === null && $child->login_locked_at === null
            && Logins::addresses($child)->isEmpty() && ($child->ageAt() ?? 0) >= Logins::minimumAge();
    }

    /** The legal guardian gives the child an own login address; the first login with it confirms it. */
    public function createLogin(Person $child, Person $by, string $email): void
    {
        $email = Str::lower(trim($email));
        if (! $this->mayHaveLogin($child) || Logins::takenByOther($email, $child->id)) {
            throw new RuntimeException(__('portal.login_not_possible'));
        }
        DB::transaction(function () use ($child, $email) {
            $point = $child->contactPoints()->where('type', 'email')->where('value', $email)->first();
            $point?->forceFill(['purposes' => array_values(array_unique([...($point->purposes ?? []), 'login']))])->save() ?? $child->contactPoints()->create(['type' => 'email', 'value' => $email, 'purposes' => ['login'], 'is_primary' => $child->primaryEmail() === null]);
        });
        Audit::record('child_login.created', $child, null, ['by' => $by->id]);
        if (! $child->mayLogIn()) {
            return;
        }
        ['token' => $token, 'code' => $code] = app(LoginLinks::class)->issue($child, sentTo: $email);
        Mail::to($email)->locale($child->locale)->send(new LoginLinkMail($child->first_name, MailLinks::route('login.link', $token), $code, LoginLinks::LINK_MINUTES));
    }

    /** Guardianships end at the configured age; both sides are told (PE05). */
    public function endAtAge(): int
    {
        if (! Children::used()) {
            return 0;
        }
        $limit = LocalTime::today()->subYears(Settings::int('guardian_until_age'))->toDateString();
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

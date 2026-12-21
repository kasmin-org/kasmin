<?php

namespace App\Support\Mail;

use App\Models\MailTemplate;
use App\Models\Participation;
use App\Models\Person;

/**
 * Who gets a mail about a person: as set in the template. Minors' mails go to the legal guardians by default; what
 * somebody of legal age registered itself goes only to that person, what a minor registered itself to it and its legal
 * guardians.
 */
class Routing
{
    /** @return list<Person> */
    public static function recipients(string $templateKey, Person $person, ?Participation $participation = null): array
    {
        $guardians = array_values($person->guardians()->get()->all());
        if ($participation?->isOwn() === true) {
            return $participation->ownRecipients($guardians);
        }
        $audience = MailTemplate::query()->where('key', $templateKey)->value('audience') ?? 'guardians';

        return array_values(match ($audience) {
            // By post: a person without legal guardians gets a letter instead.
            'person' => $person->primaryEmail() !== null || (Letters::used() && $person->postal_mail && $guardians === []) ? [$person] : $guardians,
            'both' => $guardians === [] ? [$person] : ($person->primaryEmail() !== null ? [...$guardians, $person] : $guardians),
            default => $guardians === [] ? [$person] : $guardians,
        });
    }
}

<?php

namespace App\Support\Calendar;

use App\Models\CalendarLink;
use App\Models\Person;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The secret link of the personal calendar feed (V14). Like a password it is shown once when it is made and only its hash
 * is stored; a new link ends the old one. The person revokes it in the portal, administrators on the person page or via
 * REST/MCP; the emergency lock of the login and anonymising end it. Every change is in the audit log (category Login and
 * security), never the link itself.
 */
final class CalendarLinks
{
    /** Makes a new link for the person (the old one stops working) and returns its address, shown once. */
    public function create(Person $person): string
    {
        $plain = Str::random(40);
        DB::transaction(function () use ($person, $plain) {
            $renewed = CalendarLink::query()->where('person_id', $person->id)->delete() > 0;
            CalendarLink::query()->create(['person_id' => $person->id, 'token_hash' => hash('sha256', $plain), 'prefix' => substr($plain, 0, 6)]);
            Audit::record('calendar.link_created', $person, null, ['renewed' => $renewed]);
        });

        return route('calendar.personal', ['token' => $plain]);
    }

    /** Ends the link of the person; false when it had none. */
    public function revoke(Person $person, string $by = 'person'): bool
    {
        $gone = CalendarLink::query()->where('person_id', $person->id)->delete() > 0;
        if ($gone) {
            Audit::record('calendar.link_revoked', $person, null, ['by' => $by]);
        }

        return $gone;
    }

    public function of(Person $person): ?CalendarLink
    {
        return CalendarLink::query()->where('person_id', $person->id)->first();
    }

    /** The link of an address, while its person may use it: not anonymised, the login not locked. */
    public function find(string $plain): ?CalendarLink
    {
        if (preg_match('/^[A-Za-z0-9]{40}$/', $plain) !== 1) {
            return null;
        }
        $link = CalendarLink::query()->with('person')->where('token_hash', hash('sha256', $plain))->first();
        $person = $link?->person;
        if ($link === null || $person === null || $person->getAttribute('anonymised_at') !== null || $person->getAttribute('login_locked_at') !== null) {
            return null;
        }
        if ($link->last_used_at === null || $link->last_used_at->lt(now()->subHour())) {
            $link->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        return $link;
    }
}

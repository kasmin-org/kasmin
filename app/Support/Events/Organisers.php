<?php

namespace App\Support\Events;

use App\Models\Event;
use App\Models\Person;
use App\Support\Auth\Permissions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;

/**
 * The organiser of an event (V14). Administrators and whoever may edit all events (Events: edit, counting for everything)
 * enter any person. Everybody else who saves an event – with the right "create own events", or a role for the own events –
 * enters only itself: a new event gets the person as organiser, and an existing one may get it as organiser, but its
 * organiser is never given to somebody else or taken away. The rule holds wherever an event is saved by a person: the admin
 * interface, the REST API and MCP (a token acts for its person). Commands and the scheduler have nobody logged in.
 */
final class Organisers
{
    /** Whether the person may enter any person as organiser. */
    public static function mayChooseAnyone(Person $person): bool
    {
        return Permissions::allows($person, 'events', 'edit');
    }

    /** Whether the logged-in person may enter any person as organiser (the field is then a free choice). */
    public static function currentMayChooseAnyone(): bool
    {
        $person = Auth::user();

        return $person instanceof Person && self::mayChooseAnyone($person);
    }

    /**
     * Before an event (not a template) is saved: a new event of a person who may not choose gets the person as organiser;
     * an existing event without organiser may get the person itself, and an organiser once entered stays.
     *
     * @throws AuthorizationException
     */
    public static function guard(Event $event): void
    {
        $user = Auth::user();
        if (! $user instanceof Person || $event->is_template || self::mayChooseAnyone($user)) {
            return;
        }
        if (! $event->exists) {
            $event->setAttribute('organiser_id', $user->id);

            return;
        }
        $before = $event->getOriginal('organiser_id');
        if ($event->isDirty('organiser_id') && ($before !== null || (int) $event->getAttribute('organiser_id') !== $user->id)) {
            throw new AuthorizationException(__('calendar.organiser.only_self'));
        }
    }

    /** The name of the organiser for lists, the feed and the public list of dates; null without one. */
    public static function name(Event $event): ?string
    {
        $organiser = $event->organiser;

        return $organiser !== null && $organiser->getAttribute('anonymised_at') === null ? $organiser->fullName() : null;
    }
}

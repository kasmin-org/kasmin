<?php

namespace App\Support\Events;

use App\Models\EventRole;
use App\Support\Audit\Audit;
use App\Support\Automations\Engine;
use Illuminate\Support\Facades\DB;

/**
 * Reserve places that are not needed go to the waitlist (WL06), released by the team with a reason.
 */
class ReservePlaces
{
    /** Gives free reserve places to the waitlist; returns how many. */
    public function release(EventRole $role, int $count, string $reason): int
    {
        if (trim($reason) === '') {
            throw RegistrationException::because('reason');
        }
        $event = $role->event ?? throw RegistrationException::because('no_role');
        $released = DB::transaction(function () use ($event, $role, $count) {
            $locked = Registrations::lock($event)->firstWhere('id', $role->id) ?? throw RegistrationException::because('no_role');
            $released = max(0, min($count, $locked->reserveLeft()));
            if ($released > 0) {
                $locked->update(['reserve_places' => $locked->reserve_places - $released]);
            }

            return $released;
        });
        if ($released > 0) {
            Audit::record('event.reserve_released', $event, null, ['role' => $role->role_key, 'places' => $released, 'reason' => $reason]);
            app(Engine::class)->placeFreed($event->load('roles'));
        }

        return $released;
    }
}

<?php

namespace App\Support\Auth;

use App\Models\Person;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * The session guard of Kasmin. Since 0.34 the person is the login (there is no table of accounts any more), so the
 * session and the cookie of remembered devices have names of their own: sessions and cookies of the versions before,
 * which held the number of an account, are never read as the number of a person – they are simply not logged in.
 *
 * The session also notes when the login began. A lock (LoginLock) sets logins_valid_from on the person: every session
 * that began before is no longer logged in – also in a session store Kasmin cannot empty (files, Redis) and also after
 * the lock is lifted.
 */
class PersonGuard extends SessionGuard
{
    public function getName(): string
    {
        return 'login_person_'.$this->name.'_'.sha1(static::class);
    }

    public function getRecallerName(): string
    {
        return 'remember_person_'.$this->name.'_'.sha1(static::class);
    }

    /** When the login of this session began (seconds). */
    public function sinceName(): string
    {
        return $this->getName().'_since';
    }

    public function user(): ?Authenticatable
    {
        if ($this->loggedOut) {
            return null;
        }
        if ($this->user !== null) {
            return $this->user;
        }
        $id = $this->session->get($this->getName());
        if ($id !== null) {
            $person = $this->provider->retrieveById($id);
            if ($person instanceof Person && $this->beganBefore($person)) {
                $this->session->forget([$this->getName(), $this->sinceName()]); // a session from before the lock
            } elseif ($person !== null) {
                $this->user = $person;
                $this->fireAuthenticatedEvent($person);

                return $person;
            }
        }

        return parent::user(); // a remembered device
    }

    /**
     * Remembered devices are only for people without a role for the admin interface: every login of an administrative person
     * is reported to the administrators (LG02). Somebody who got such a role (also through a group) after the device was
     * remembered logs in again with a link or code.
     *
     * @param  mixed  $recaller
     */
    protected function userFromRecaller($recaller): ?Authenticatable
    {
        $person = parent::userFromRecaller($recaller);
        if ($person instanceof Person && $person->isAdministrative()) {
            $this->viaRemember = false;

            return null;
        }

        return $person;
    }

    /** @param  mixed  $id */
    protected function updateSession($id): void
    {
        parent::updateSession($id);
        $this->session->put($this->sinceName(), now()->getTimestamp());
    }

    private function beganBefore(Person $person): bool
    {
        $from = $person->logins_valid_from;
        if ($from === null) {
            return false;
        }
        $since = $this->session->get($this->sinceName());

        return ! is_int($since) || $since <= $from->getTimestamp();
    }
}

<?php

namespace App\Support\Auth;

use App\Models\Person;
use App\Models\RememberedDevice;
use Illuminate\Auth\Recaller;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * The session guard of Kasmin: the person is the login (there is no table of accounts).
 *
 * The session also notes when the login began. A lock (LoginLock) sets logins_valid_from on the person: every session
 * that began before is no longer logged in – also in a session store Kasmin cannot empty (files, Redis) and also after
 * the lock is lifted.
 *
 * Remembered devices: 30 days from the last use, every device with a row and a secret of its own
 * (RememberedDevices). The session notes the device (DEVICE), so a device in use is renewed once a day without a query
 * on every request.
 */
class PersonGuard extends SessionGuard
{
    /** Key in the session: the remembered device of this browser, when it was last renewed or checked, for which session. */
    public const DEVICE = 'remembered_device';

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
                if ($person instanceof Person) {
                    $this->keepDevice($person);
                }

                return $person;
            }
        }

        return parent::user(); // a remembered device
    }

    /**
     * Remembered devices are only for people without a role for the admin interface: every login of an administrative person
     * is reported to the administrators. Somebody who got such a role after the device was
     * remembered logs in again with a link or code.
     *
     * @param  Recaller  $recaller
     */
    protected function userFromRecaller($recaller): ?Authenticatable
    {
        if (! $recaller->valid() || $this->recallAttempted) {
            return null;
        }
        $this->recallAttempted = true;
        $this->viaRemember = false;
        if (! ctype_digit($recaller->id())) {
            return null;
        }
        $device = RememberedDevices::recall((int) $recaller->id(), $recaller->token(), $this->request);
        $person = $device !== null ? $this->provider->retrieveById($device->person_id) : null;
        if ($device === null || ! $person instanceof Person) {
            return null;
        }
        if ($person->isAdministrative()) {
            RememberedDevices::forget($device->id);

            return null;
        }
        $this->viaRemember = true;
        $renewed = RememberedDevices::renew($device);
        if ($renewed !== null) {
            $this->queueDevice($person, $renewed);
        }
        $this->noteDevice($device);

        return $person;
    }

    /** The remember cookie lives as long as the device is remembered; every renewal sends it again. */
    protected function getRememberDuration(): int
    {
        return RememberedDevices::DAYS * 24 * 60;
    }

    /** Per device instead of one token per person: nothing to prepare on the person. */
    protected function ensureRememberTokenIsSet(Authenticatable $user): void {}

    /** A login that is remembered: a new device of its own. */
    protected function queueRecallerCookie(Authenticatable $user): void
    {
        if (! $user instanceof Person) {
            return;
        }
        [$device, $token] = RememberedDevices::create($user, $this->request);
        $this->queueDevice($user, $token);
        $this->noteDevice($device);
    }

    /** Logging out ends the remembered device of this browser only; the other devices stay logged in. */
    public function logout(): void
    {
        $device = $this->session->get(self::DEVICE);
        if (is_array($device) && is_int($device['id'] ?? null)) {
            RememberedDevices::forget($device['id']);
        }
        $recaller = $this->recaller();
        if ($recaller !== null && $recaller->valid() && ctype_digit($recaller->id())) {
            $found = RememberedDevices::recall((int) $recaller->id(), $recaller->token(), null);
            if ($found !== null) {
                RememberedDevices::forget($found->id);
            }
        }
        $this->session->forget(self::DEVICE);
        parent::logout();
    }

    private function queueDevice(Person $person, #[\SensitiveParameter] string $token): void
    {
        $this->getCookieJar()->queue($this->createRecaller($person->getAuthIdentifier().'|'.$token.'|'.$this->hashPasswordForCookie($person->getAuthPassword())));
    }

    private function noteDevice(RememberedDevice $device, ?string $session = null): void
    {
        // "checked" is the last renewal of the device: the next check is due when the renewal is.
        $this->session->put(self::DEVICE, ['id' => $device->id, 'checked' => $device->renewed_at?->getTimestamp() ?? 0, 'session' => $session]);
    }

    /**
     * A remembered device in use: once a day the 30 days start again (with a new secret), and the device notes the session
     * it belongs to (for the list of devices). Otherwise no query.
     */
    private function keepDevice(Person $person): void
    {
        $noted = $this->session->get(self::DEVICE);
        if (! is_array($noted) || ! is_int($noted['id'] ?? null)) {
            return;
        }
        $due = ! is_int($noted['checked'] ?? null) || $noted['checked'] <= now()->getTimestamp() - RememberedDevices::RENEW_AFTER_SECONDS;
        $session = $this->session->getId();
        if (! $due && ($noted['session'] ?? null) === $session) {
            return;
        }
        $device = RememberedDevices::find($noted['id'], $person->id);
        if ($device === null) {
            $this->session->forget(self::DEVICE); // ended elsewhere or expired; the session itself goes on

            return;
        }
        if ($device->session_id !== $session) {
            $device->forceFill(['session_id' => $session])->save();
        }
        $renewed = $due ? RememberedDevices::renew($device) : null;
        if ($renewed !== null) {
            $this->queueDevice($person, $renewed);
        }
        $this->noteDevice($device, $session);
    }

    /** @param  mixed  $id */
    protected function updateSession($id): void
    {
        parent::updateSession($id);
        $this->session->put($this->sinceName(), now()->getTimestamp());
        FreshLogin::forget($this->session); // only a login with a mail notes it, afterwards (LoginController)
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

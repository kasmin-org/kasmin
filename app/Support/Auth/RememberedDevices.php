<?php

namespace App\Support\Auth;

use App\Models\Person;
use App\Models\RememberedDevice;
use App\Support\Audit\AuditRetention;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Request;

/**
 * How long a full portal login is remembered (02b): 30 days from the last use of the device, not Laravel's 400 days.
 *
 *   day 0   login with link or code  → device remembered until day 30
 *   day 12  portal opened            → renewed: until day 42 (new secret in the cookie)
 *   day 12  opened again             → no write (renewed at most once a day)
 *   day 42  not used since day 12    → no longer logged in; a new link or code is needed
 *
 * Every device has its own row and its own secret: the cookie holds "<person>|<device>.<secret>|…", the database only the
 * SHA-256 hash of the secret. When the device is used and its last renewal is at least a day old, the secret is replaced
 * (rotation) and the 30 days start again; one write per device and day, not per request. The secret before the renewal is
 * accepted for two more minutes, for requests that were already on their way. Because of the daily step, a device stays
 * logged in between 29 and 30 days after its last use.
 *
 * Never remembered, as before: administrative people (every login of theirs is reported, LG02) and limited logins with a
 * link from a mail (LoginController).
 */
final class RememberedDevices
{
    public const int DAYS = 30;

    /** A device is renewed at its first use at least this long after the last renewal. */
    public const RENEW_AFTER_SECONDS = 24 * 60 * 60;

    /** The secret before a renewal still counts this long. */
    public const int GRACE_SECONDS = 120;

    private static bool $available = false;

    /** The table exists (it is added by an upgrade; until then nobody new is remembered). */
    public static function available(): bool
    {
        return self::$available = self::$available || Schema::hasTable('remembered_devices');
    }

    /**
     * Remembers the device of the request for the person; returns the device and the value for the cookie.
     *
     * @return array{0: RememberedDevice, 1: string}
     */
    public static function create(Person $person, ?Request $request): array
    {
        // Expired devices of everybody are no longer needed: the cookie is gone or worthless.
        RememberedDevice::query()->where('expires_at', '<=', now())->delete();
        $secret = Str::random(40);
        $device = RememberedDevice::query()->create([
            'person_id' => $person->id,
            'token_hash' => hash('sha256', $secret),
            'device' => Str::limit((string) AuditRetention::shortAgent($request?->headers->get('User-Agent')), 97),
            'ip_address' => $request?->getClientIp(),
            'renewed_at' => now(),
            'last_used_at' => now(),
            'expires_at' => now()->addDays(self::DAYS),
        ]);

        return [$device, $device->id.'.'.$secret];
    }

    /** The device of a cookie value "<device>.<secret>" of this person, if it is still remembered; notes the use. */
    public static function recall(int $personId, #[\SensitiveParameter] string $token, ?Request $request): ?RememberedDevice
    {
        [$id, $secret] = array_pad(explode('.', $token, 2), 2, '');
        if (! ctype_digit($id) || $secret === '') {
            return null;
        }
        $device = self::find((int) $id, $personId);
        if ($device === null) {
            return null;
        }
        $hash = hash('sha256', $secret);
        $current = hash_equals($device->token_hash, $hash);
        $previous = ! $current && $device->previous_hash !== null && hash_equals($device->previous_hash, $hash)
            && $device->renewed_at !== null && $device->renewed_at->gt(now()->subSeconds(self::GRACE_SECONDS));
        if (! $current && ! $previous) {
            return null;
        }
        $device->forceFill(['last_used_at' => now(), 'ip_address' => $request?->getClientIp() ?? $device->ip_address])->save();

        return $device;
    }

    /** A device that is still remembered. */
    public static function find(int $id, int $personId): ?RememberedDevice
    {
        return RememberedDevice::query()->whereKey($id)->where('person_id', $personId)->where('expires_at', '>', now())->first();
    }

    /**
     * Starts the 30 days again if the last renewal is at least a day old, with a new secret. Returns the new cookie value,
     * or null if nothing was due (or another request renewed it at the same moment).
     */
    public static function renew(RememberedDevice $device): ?string
    {
        if ($device->renewed_at !== null && $device->renewed_at->gt(now()->subSeconds(self::RENEW_AFTER_SECONDS))) {
            return null;
        }
        $secret = Str::random(40);
        $values = ['token_hash' => hash('sha256', $secret), 'previous_hash' => $device->token_hash, 'renewed_at' => now(),
            'last_used_at' => now(), 'expires_at' => now()->addDays(self::DAYS), 'updated_at' => now()];
        // Conditional: of two requests at the same moment only one renews; the other keeps the cookie it has.
        if (RememberedDevice::query()->whereKey($device->id)->where('token_hash', $device->token_hash)->update($values) !== 1) {
            return null;
        }
        $device->forceFill($values)->syncOriginal();

        return $device->id.'.'.$secret;
    }

    /** Ends one remembered device. */
    public static function forget(int $id): void
    {
        if (self::available()) {
            RememberedDevice::query()->whereKey($id)->delete();
        }
    }

    /** Ends all remembered devices of the person, except one (the current device). Returns how many were ended. */
    public static function forgetAll(Person $person, ?int $except = null): int
    {
        if (! self::available()) {
            return 0;
        }

        return RememberedDevice::query()->where('person_id', $person->id)->when($except !== null, fn ($q) => $q->whereKeyNot($except))->delete();
    }

    /**
     * The devices of the person that are still remembered, newest use first.
     *
     * @return list<RememberedDevice>
     */
    public static function of(Person $person): array
    {
        if (! self::available()) {
            return [];
        }

        return array_values(RememberedDevice::query()->where('person_id', $person->id)->where('expires_at', '>', now())
            ->latest('last_used_at')->orderByDesc('id')->get()->all());
    }
}

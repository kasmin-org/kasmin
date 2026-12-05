<?php

namespace App\Support\Auth;

use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Audit\AuditRetention;
use App\Support\LocalTime;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The devices a person is logged in on, and "log out everywhere else" (AD84). Needs sessions in the database,
 * which is the default. Laravel's column sessions.user_id holds the person (0.34: the person is the login).
 *
 * 02b: every entry says until when the device stays logged in – a remembered device 30 days after its last use
 * (RememberedDevices), any other session after SESSION_LIFETIME minutes without a request (120 by default). A remembered
 * device whose session has ended (browser closed) is listed too: its cookie logs it in again until then.
 */
class Sessions
{
    public static function available(): bool
    {
        return config('session.driver') === 'database';
    }

    /** @return list<array{current: bool, device: string, ip: string, last: Carbon, until: Carbon, remembered: bool, device_id: int|null}> */
    public static function of(Person $person, Request $request): array
    {
        if (! self::available()) {
            return [];
        }
        $current = $request->session()->getId();
        $devices = collect(RememberedDevices::of($person))->keyBy('session_id');
        $own = self::currentDevice($request);
        $lifetime = (int) config('session.lifetime', 120);
        $list = DB::table('sessions')->where('user_id', $person->id)->orderByDesc('last_activity')->get()->map(function (object $row) use ($current, $devices, $lifetime) {
            $last = Carbon::createFromTimestamp((int) $row->last_activity)->setTimezone(LocalTime::timezone());
            $device = $devices->get($row->id);

            return [
                'current' => $row->id === $current,
                'device' => (string) (AuditRetention::shortAgent($row->user_agent) ?? '–'),
                'ip' => (string) ($row->ip_address ?? '–'),
                'last' => $last,
                'until' => $device?->expires_at?->copy()->setTimezone(LocalTime::timezone()) ?? $last->copy()->addMinutes($lifetime),
                'remembered' => $device !== null,
                'device_id' => $device?->id,
            ];
        })->all();
        // Remembered devices without a session at the moment (or whose session is not noted yet, like the current one).
        $listed = array_filter(array_column($list, 'device_id'));
        foreach (RememberedDevices::of($person) as $device) {
            if (in_array($device->id, $listed, true)) {
                continue;
            }
            if ($device->id === $own) {
                foreach ($list as $i => $entry) {
                    if ($entry['current']) {
                        $list[$i]['until'] = $device->expires_at?->copy()->setTimezone(LocalTime::timezone()) ?? $entry['until'];
                        $list[$i]['remembered'] = true;

                        continue 2;
                    }
                }
            }
            $list[] = [
                'current' => $device->id === $own,
                'device' => $device->device ?? '–',
                'ip' => $device->ip_address ?? '–',
                'last' => ($device->last_used_at ?? $device->created_at ?? now())->copy()->setTimezone(LocalTime::timezone()),
                'until' => ($device->expires_at ?? now())->copy()->setTimezone(LocalTime::timezone()),
                'remembered' => true,
                'device_id' => $device->id,
            ];
        }

        return array_values($list);
    }

    /** The remembered device of this browser, if any. */
    public static function currentDevice(Request $request): ?int
    {
        $noted = $request->session()->get(PersonGuard::DEVICE);

        return is_array($noted) && is_int($noted['id'] ?? null) ? $noted['id'] : null;
    }

    /** Ends all other logins of the person, also remembered ones. Returns how many were ended. */
    public static function logoutOthers(Person $person, Request $request): int
    {
        if (! self::available()) {
            return 0;
        }
        $sessions = DB::table('sessions')->where('user_id', $person->id)->where('id', '!=', $request->session()->getId())->pluck('id')->map(fn ($id) => (string) $id)->all();
        $ended = DB::table('sessions')->whereIn('id', $sessions)->delete();
        // Remembered devices end too; one whose session had already ended (browser closed) counts as a device of its own.
        $except = self::currentDevice($request);
        $ended += count(array_filter(RememberedDevices::of($person), fn ($device) => $device->id !== $except && ! in_array($device->session_id, $sessions, true)));
        RememberedDevices::forgetAll($person, except: $except);
        $person->setRememberToken(Str::random(60));
        $person->timestamps = false;
        $person->saveQuietly();
        $person->timestamps = true;
        Audit::record('login.others_ended', $person, meta: ['sessions' => $ended]);

        return $ended;
    }
}

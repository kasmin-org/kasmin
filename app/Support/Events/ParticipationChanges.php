<?php

namespace App\Support\Events;

use App\Models\Participation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * "Change several" for the registrations of an event: the status (only those set by hand, see Registrations::BY_HAND) and the seat on
 * the bus. The admin interface and REST/MCP use this one class: the same rules, the same reasons, one change per registration in a
 * transaction of its own. What is not set stays as it is. Automations start as for a single change of the status.
 *
 * Cancelling, the waitlist and offers are not part of it: they keep the places, the deadlines and the mails right.
 */
class ParticipationChanges
{
    /** At most this many registrations in one go. */
    public const int MAX = 500;

    public const array PROPERTIES = ['status', 'bus'];

    /**
     * What would happen: how many change, and which do not, with the reason (reason => names).
     *
     * @param  Collection<int, Participation>  $records
     * @param  array<mixed>  $keys  the properties to set (PROPERTIES)
     * @param  array<mixed>  $data  status, bus
     * @return array{ok: int, refused: array<string, list<string>>}
     */
    public function preview(Collection $records, array $keys, array $data): array
    {
        [$keys, $data] = [self::keys($keys), self::data($data)];
        $ok = 0;
        $refused = [];
        foreach ($records as $record) {
            $why = $this->why($record, $keys, $data);
            if ($why === null) {
                $ok++;
            } else {
                $refused[$why][] = self::name($record);
            }
        }

        return ['ok' => $ok, 'refused' => $refused];
    }

    /**
     * Sets the properties for every registration that can have them, one by one, each in a transaction of its own and checked again
     * on the fresh row. The others are named with the reason.
     *
     * @param  Collection<int, Participation>  $records
     * @param  array<mixed>  $keys
     * @param  array<mixed>  $data
     * @return array{changed: int, refused: array<string, list<string>>}
     */
    public function apply(Collection $records, array $keys, array $data): array
    {
        [$keys, $data] = [self::keys($keys), self::data($data)];
        $changed = 0;
        $refused = [];
        foreach ($records as $record) {
            try {
                $why = DB::transaction(function () use ($record, $keys, $data): ?string {
                    $fresh = $record->fresh(['event', 'person']) ?? $record; // read again: somebody may have changed it meanwhile
                    $why = $this->why($fresh, $keys, $data);
                    if ($why !== null) {
                        return $why;
                    }
                    if (in_array('status', $keys, true)) {
                        app(Registrations::class)->setStatus($fresh, self::status($data));
                    }
                    if (in_array('bus', $keys, true)) {
                        $fresh->update(['bus' => (bool) ($data['bus'] ?? false)]);
                    }

                    return null;
                });
            } catch (Throwable $e) {
                report($e);
                $why = (string) __('admin.bulk_edit.failed');
            }
            if ($why === null) {
                $changed++;
            } else {
                $refused[$why][] = self::name($record);
            }
        }

        return ['changed' => $changed, 'refused' => $refused];
    }

    /**
     * Why a registration cannot get the properties, in plain words; null: it can.
     *
     * @param  list<string>  $keys
     * @param  array<string, mixed>  $data
     */
    public function why(Participation $record, array $keys, array $data): ?string
    {
        $status = $record->status;
        if (in_array('status', $keys, true) && ! in_array($status, Registrations::BY_HAND, true)) {
            return (string) __('admin.bulk_edit.own_action', ['status' => __('events.status.'.$status)]);
        }
        if (in_array('bus', $keys, true) && ! in_array($status, Bus::STATUSES, true)) {
            return (string) __('admin.bulk_edit.no_place', ['status' => __('events.status.'.$status)]);
        }

        return null;
    }

    /**
     * @param  array<mixed>  $keys
     * @return list<string>
     */
    private static function keys(array $keys): array
    {
        return array_values(array_filter($keys, is_string(...)));
    }

    /**
     * @param  array<mixed>  $data
     * @return array<string, mixed>
     */
    private static function data(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            $out[(string) $key] = $value;
        }

        return $out;
    }

    /** @param  array<string, mixed>  $data */
    private static function status(array $data): string
    {
        return is_string($data['status'] ?? null) ? $data['status'] : '';
    }

    private static function name(Participation $record): string
    {
        return $record->person?->fullName() ?? '#'.$record->id;
    }
}

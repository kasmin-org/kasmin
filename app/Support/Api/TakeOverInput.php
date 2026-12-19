<?php

namespace App\Support\Api;

use App\Models\Event;
use App\Models\EventRole;
use App\Support\Events\TakeOver;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * The people who come along into the copy of an event, for POST /events with copy_of (N11, S12) – the second step of "Copy" in the admin
 * interface:
 *
 *   take_over       roles of the copied event (id or exact name): everybody in them whose age fits comes along
 *   take_over_also  ids of people in these roles who come along although the age does not fit
 *   take_over_not   ids of people in these roles who do not
 *
 * Somebody who is not in these roles, or may never come along, is refused and not passed over.
 *
 * @phpstan-import-type Part from TakeOver
 * @phpstan-import-type Entry from TakeOver
 */
final readonly class TakeOverInput
{
    /**
     * @param  list<string>  $roles  keys of the roles
     * @param  list<int>  $chosen  ids of the registrations that come along
     */
    private function __construct(private array $roles, public array $chosen) {}

    /** What the request wants; null when it takes nobody over. The fields have passed the rules of the endpoint. */
    public static function of(Request $request, Event $source, Carbon $startsOn): ?self
    {
        if (blank($request->input('take_over'))) {
            return null;
        }
        $roles = [];
        foreach (array_values((array) $request->input('take_over')) as $i => $role) {
            $roles[] = EventRole::requireIn($source, $role, 'take_over.'.$i)->role_key;
        }
        $entries = self::entries(array_filter(app(TakeOver::class)->plan($source, $startsOn), fn (array $part): bool => in_array($part['role']->role_key, $roles, true)));
        $people = fn (string $field): array => array_values(array_filter((array) $request->input($field), is_string(...)));
        [$also, $not] = [$people('take_over_also'), $people('take_over_not')];
        $errors = [];
        foreach (['take_over_also' => $also, 'take_over_not' => $not] as $field => $ids) {
            foreach ($ids as $i => $id) {
                $of = array_values(array_filter($entries, fn (array $e): bool => $e['person']->public_id === $id));
                $never = array_filter($of, fn (array $e): bool => $e['reason'] !== null && ! in_array($e['reason'], TakeOver::BY_CHOICE, true));
                if ($of === []) {
                    $errors["{$field}.{$i}"][] = 'Nobody with this id has a place or waits in these roles of the event.';
                } elseif ($field === 'take_over_also' && $never !== []) {
                    $errors["{$field}.{$i}"][] = 'This person cannot come along: '.$of[0]['reason'].'.';
                } elseif ($field === 'take_over_not' && in_array($id, $also, true)) {
                    $errors["{$field}.{$i}"][] = 'This person is in take_over_also as well.';
                }
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $chosen = array_filter($entries, fn (array $e): bool => $e['result'] !== null ? ! in_array($e['person']->public_id, $not, true) : in_array($e['person']->public_id, $also, true));

        return new self($roles, array_values(array_map(fn (array $e): int => $e['participation']->id, $chosen)));
    }

    /**
     * For every role and every person what becomes of them: place, waitlist or left_out, and why.
     *
     * @param  list<Part>  $parts
     * @return list<array<string, mixed>>
     */
    public function shown(array $parts): array
    {
        return array_values(array_map(fn (array $part): array => [
            'role' => $part['role']->label(), 'places' => $part['places'],
            'people' => array_map(fn (array $e): array => [
                'person' => $e['person']->public_id, 'name' => $e['person']->fullName(), 'age' => $e['age'], 'was' => $e['participation']->status,
                'registered_at' => $e['participation']->registered_at->toIso8601String(), 'result' => $e['result'] ?? 'left_out', 'reason' => $e['reason'] ?? ($e['result'] === null ? 'not_chosen' : null),
            ], $part['entries']),
        ], array_filter($parts, fn (array $part): bool => in_array($part['role']->role_key, $this->roles, true))));
    }

    /**
     * @param  array<int, Part>  $parts
     * @return list<Entry>
     */
    private static function entries(array $parts): array
    {
        return array_merge(...array_column($parts, 'entries'));
    }
}

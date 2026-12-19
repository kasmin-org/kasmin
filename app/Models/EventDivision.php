<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A way to divide the people of an event: groups, rooms or a duty (EC04).
 *
 * @property int $id
 * @property int $event_id
 * @property string $name
 * @property string $kind
 * @property array<string, mixed>|null $options
 * @property int $sort
 */
class EventDivision extends BaseModel
{
    public const KINDS = ['groups', 'rooms', 'duty'];

    /** What the proposal looks at, by kind; who is divided by default: defaultRoles(). */
    public const DEFAULTS = [
        'groups' => ['balance_age' => true, 'balance_gender' => true, 'separate_gender' => false, 'siblings' => 'apart', 'roles' => null],
        'rooms' => ['balance_age' => false, 'balance_gender' => false, 'separate_gender' => true, 'siblings' => 'together', 'roles' => null],
        'duty' => ['balance_age' => true, 'balance_gender' => true, 'separate_gender' => false, 'siblings' => 'any', 'roles' => null],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['options' => 'array'];
    }

    /**
     * The roles of the event a new division is for by default: those that legal guardians register for (children and e.g. junior
     * counsellors), else – an event for adults – the participants.
     *
     * @return list<string> keys
     */
    public static function defaultRoles(Event $event): array
    {
        $roles = $event->roles()->get();
        $byGuardians = $roles->where('registered_by', 'guardian');

        return array_values(($byGuardians->isNotEmpty() ? $byGuardians : $roles->where('kind', 'participant'))->map(fn (EventRole $role) => $role->role_key)->all());
    }

    public function option(string $key): mixed
    {
        return $this->options[$key] ?? self::DEFAULTS[$this->kind][$key] ?? null;
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return HasMany<EventUnit, $this> */
    public function units(): HasMany
    {
        return $this->hasMany(EventUnit::class)->orderBy('sort')->orderBy('id');
    }
}

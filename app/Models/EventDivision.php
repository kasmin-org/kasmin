<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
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
class EventDivision extends Model
{
    public const KINDS = ['groups', 'rooms', 'duty'];

    /** What the proposal looks at, by kind; the roles by default are those of ROLE_KINDS (V4), see defaultRoles(). */
    public const DEFAULTS = [
        'groups' => ['balance_age' => true, 'balance_gender' => true, 'separate_gender' => false, 'siblings' => 'apart', 'roles' => null],
        'rooms' => ['balance_age' => false, 'balance_gender' => false, 'separate_gender' => true, 'siblings' => 'together', 'roles' => null],
        'duty' => ['balance_age' => true, 'balance_gender' => true, 'separate_gender' => false, 'siblings' => 'any', 'roles' => null],
    ];

    /** Who is divided by default (V4): groups take participants and care, rooms and duties participants. */
    public const ROLE_KINDS = ['groups' => ['participant', 'care'], 'rooms' => ['participant'], 'duty' => ['participant']];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['options' => 'array'];
    }

    /**
     * The roles of the event a new division of this kind is for by default.
     *
     * @return list<string> keys
     */
    public static function defaultRoles(Event $event, string $kind): array
    {
        return array_values($event->roles()->get()->whereIn('kind', self::ROLE_KINDS[$kind] ?? ['participant'])->pluck('role_key')->map(fn ($k) => (string) $k)->all());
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

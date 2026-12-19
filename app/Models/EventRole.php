<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\People\Children;
use App\Support\People\EventMemberships;
use App\Support\Records\Records;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * One participant role of an event (V4): a free name, its kind, price, places, reserve places and age rule (EE03, EE04,
 * WL04). The internal key is never shown: participations and prices refer to it, and copies and templates keep it,
 * so the same role is recognised across the events of a series (returning participants, selection, statistics). A new
 * role takes the key of a role of the same name elsewhere, else one made from its name.
 *
 * @property int $id
 * @property int $event_id
 * @property string $role_key
 * @property string $name
 * @property string $kind participant or team
 * @property int $sort
 * @property int $member_discount_cents member discount as an amount (V5), 0 = none
 * @property int $member_discount_percent member discount as a percentage of the price (V5), 0 = none
 * @property int|null $event_membership_type_id who is no member at the start becomes a member of this type for the duration (V3)
 * @property int $event_membership_fee_cents what that membership costs, a line of its own on the first invoice; 0 = nothing
 * @property int|null $capacity
 * @property int $reserve_places
 * @property bool $waitlist_first new registrations go to the waitlist, also while places are free; the team gives the places
 * @property int|null $min_age
 * @property int|null $max_age
 * @property string $registered_by
 * @property int $price_cents
 * @property int|null $registration_form_id
 */
class EventRole extends BaseModel
{
    use Auditable;

    /**
     * Participants and the team of the event (also e.g. junior counsellors): access to the event with "own events only", spread
     * first in divisions.
     */
    public const KINDS = ['participant', 'team'];

    /**
     * Templates for a new role (V4); their names are texts of the language (events.roles).
     *
     * @var array<string, array{kind: string, registered_by: string}>
     */
    public const TEMPLATES = [
        'child' => ['kind' => 'participant', 'registered_by' => 'guardian'],
        'junior_counsellor' => ['kind' => 'team', 'registered_by' => 'guardian'],
        'staff' => ['kind' => 'team', 'registered_by' => 'admin'],
        'guest' => ['kind' => 'participant', 'registered_by' => 'self'],
    ];

    /** Statuses that take a place. */
    public const OCCUPYING = ['requested', 'registered', 'confirmed', 'offered', 'attended'];

    protected $guarded = ['id'];

    protected $attributes = ['kind' => 'participant', 'reserve_places' => 0, 'waitlist_first' => false, 'price_cents' => 0, 'sort' => 0, 'member_discount_cents' => 0, 'member_discount_percent' => 0, 'event_membership_fee_cents' => 0];

    protected static function booted(): void
    {
        static::saving(function (EventRole $role) {
            $role->name = trim((string) preg_replace('/\s+/u', ' ', (string) $role->getAttribute('name')));
            // No fee without the membership it is for: it could not be seen in the form and would come back with the next type.
            if ($role->event_membership_type_id === null) {
                $role->event_membership_fee_cents = 0;
            }
        });
        // Registrations and prices refer to the key: a role with registrations is never removed and keeps its key (V4),
        // whatever the form or request sends.
        static::deleting(function (EventRole $role) {
            if ($role->hasRegistrations((string) $role->getOriginal('role_key'))) {
                throw ValidationException::withMessages(['roles' => ["The role {$role->label()} has registrations and cannot be removed."]]);
            }
        });
        static::updating(function (EventRole $role) {
            if ($role->isDirty('role_key') && $role->hasRegistrations((string) $role->getOriginal('role_key'))) {
                $role->role_key = (string) $role->getOriginal('role_key');
            }
        });
        // A new membership type for the duration of the event: the registrations of the role follow (V3).
        static::saved(function (EventRole $role) {
            if (! $role->wasRecentlyCreated && $role->wasChanged('event_membership_type_id')) {
                app(EventMemberships::class)->syncRole($role);
            }
        });
        static::creating(function (EventRole $role) {
            if (($role->getAttributes()['registered_by'] ?? null) === null) {
                $role->registered_by = self::usuallyRegisteredBy($role->kind);
            }
            // The internal key comes from the name, unless a copy of a role brings its own.
            if ((string) $role->getAttribute('role_key') === '') {
                $role->role_key = self::keyFor($role->name, (int) $role->event_id);
            }
        });
    }

    protected function casts(): array
    {
        return ['waitlist_first' => 'boolean', 'member_discount_cents' => 'integer', 'member_discount_percent' => 'integer', 'event_membership_fee_cents' => 'integer'];
    }

    /**
     * Who registers for a role of this kind when nothing else is chosen, the same in the form, REST, MCP and templates: people of
     * the team are entered by the administration; for participants the legal guardians register, without children and legal
     * guardians (V6) the person itself.
     */
    public static function usuallyRegisteredBy(string $kind): string
    {
        return $kind !== 'participant' ? 'admin' : (Children::used() ? 'guardian' : 'self');
    }

    /** The name of a template in the language of the installation, or null for a key that is no template. */
    public static function templateName(string $key): ?string
    {
        return isset(self::TEMPLATES[$key]) ? (string) __('events.roles.'.$key) : null;
    }

    /**
     * The values of a new role made from a template.
     *
     * @return array{role_key: string, name: string, kind: string, registered_by: string}
     */
    public static function template(string $key): array
    {
        return ['role_key' => $key, 'name' => (string) self::templateName($key)] + self::TEMPLATES[$key];
    }

    /** @return array<string, string> key => name of the templates */
    public static function templates(): array
    {
        return array_map(fn (string $key) => (string) self::templateName($key), array_combine(array_keys(self::TEMPLATES), array_keys(self::TEMPLATES)));
    }

    /**
     * The templates offered for a new role (P42): without children and legal guardians (V6) not those a legal guardian
     * registers ("Child", "Junior counsellor").
     *
     * @return array<string, string> key => name
     */
    public static function offeredTemplates(): array
    {
        return Children::used() ? self::templates() : array_diff_key(self::templates(), array_filter(self::TEMPLATES, fn (array $t) => $t['registered_by'] === 'guardian'));
    }

    /**
     * The key for a new role of this name: the key of a role of the same name in another event or template (or of a
     * template), so that the role is recognised across events; else one made from the name. Never one the event uses.
     *
     * @param  list<string>  $taken  keys already given in the same form or request
     */
    public static function keyFor(string $name, ?int $eventId = null, array $taken = []): string
    {
        $taken = [...$taken, ...($eventId ? self::query()->where('event_id', $eventId)->pluck('role_key')->map(fn ($k) => (string) $k)->all() : [])];
        $wanted = Records::normalise($name);
        $known = null;
        if ($wanted !== '') {
            $known = array_search($wanted, array_map(Records::normalise(...), self::catalogue()), true);
        }
        $base = is_string($known) && $known !== '' ? $known : (Str::limit(Str::slug($name, '_'), 28, '') ?: 'role');
        for ($i = 2, $key = $base; in_array($key, $taken, true); $i++) {
            $key = Str::limit($base, 28, '').'_'.$i;
        }

        return $key;
    }

    /**
     * Every role Kasmin knows, for choices that are not about one event (automations, groups, statistics over several
     * events): the templates and the roles of all events and event templates, each key once with its newest name.
     *
     * @return array<string, string> key => name
     */
    public static function catalogue(): array
    {
        $names = self::templates();
        foreach (DB::table('event_roles')->orderBy('id')->get(['role_key', 'name']) as $row) {
            $names[(string) $row->role_key] = (string) $row->name;
        }
        // Two keys with one name: the later one is told apart by a number.
        $seen = [];
        foreach ($names as $key => $name) {
            $norm = Records::normalise($name);
            $seen[$norm] = ($seen[$norm] ?? 0) + 1;
            if ($seen[$norm] > 1) {
                $names[$key] = $name.' ('.$seen[$norm].')';
            }
        }

        return $names;
    }

    /** The key of the role of the catalogue with this exact name (V4), or null. */
    public static function catalogueKey(mixed $ref): ?string
    {
        if (! is_string($ref) || trim($ref) === '') {
            return null;
        }
        $key = array_search(Records::normalise($ref), array_map(Records::normalise(...), self::catalogue()), true);

        return is_string($key) ? $key : null;
    }

    /**
     * For the REST API and MCP: the role of the event by its id or exact name; a validation error on the field when the
     * event has none.
     *
     * @throws ValidationException
     */
    public static function requireIn(Event $event, mixed $ref, string $field = 'role'): self
    {
        $role = is_scalar($ref) ? self::findIn($event, $ref, $field) : null;
        if ($role === null) {
            $given = is_scalar($ref) ? (string) $ref : '';
            throw ValidationException::withMessages([$field => ["The event has no role with the id or name \"{$given}\"."]]);
        }

        return $role;
    }

    /** The name of a role of the event by its key; for a key the event does not have the name of the catalogue or the key. */
    public static function nameIn(?Event $event, string $key): string
    {
        $role = $event?->roles->firstWhere('role_key', $key);

        return $role !== null ? $role->label() : (self::catalogue()[$key] ?? $key);
    }

    /**
     * The roles of an event for a choice: key => name, in their order.
     *
     * @return array<string, string>
     */
    public static function optionsOf(?int $eventId): array
    {
        if ($eventId === null) {
            return [];
        }

        return self::query()->where('event_id', $eventId)->orderBy('sort')->orderBy('id')->get()->mapWithKeys(fn (EventRole $r) => [$r->role_key => $r->label()])->all();
    }

    /** The name as it is shown. */
    public function label(): string
    {
        return $this->name;
    }

    /** The kind of a role of the event by its key. */
    public static function kindIn(?Event $event, string $key): string
    {
        return $event?->roles->firstWhere('role_key', $key)->kind ?? 'participant';
    }

    /** Whether registrations of the event refer to the role (by its key as saved). */
    public function hasRegistrations(?string $key = null): bool
    {
        return Participation::query()->where('event_id', $this->event_id)->where('role_key', $key ?? $this->role_key)->exists();
    }

    /**
     * Limits participations to those in roles of this kind.
     *
     * @param  Builder<Participation>  $query
     * @return Builder<Participation>
     */
    public static function whereKind(Builder $query, string $kind): Builder
    {
        return $query->whereExists(fn (QueryBuilder $role) => $role->from('event_roles')->whereColumn('event_roles.event_id', 'participations.event_id')
            ->whereColumn('event_roles.role_key', 'participations.role_key')->where('event_roles.kind', $kind));
    }

    /**
     * The role of the event a reference means: its id or exact name.
     *
     * @throws ValidationException when a name fits several roles
     */
    public static function findIn(Event $event, mixed $ref, string $field = 'role'): ?self
    {
        return Records::find(self::query()->where('event_id', $event->id), $ref, $field);
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return array{regular: int, reserve: int, waiting: int} people with a place, with a reserve place and on the waitlist */
    private function counts(): array
    {
        $counts = ['regular' => 0, 'reserve' => 0, 'waiting' => 0];
        $rows = Participation::query()->where('event_id', $this->event_id)->where('role_key', $this->role_key)->whereIn('status', [...self::OCCUPYING, 'waitlist'])
            ->toBase()->select('status', 'reserve_place')->selectRaw('count(*) as people')->groupBy('status', 'reserve_place')->get();
        foreach ($rows as $row) {
            $counts[$row->status === 'waitlist' ? 'waiting' : ((bool) $row->reserve_place ? 'reserve' : 'regular')] += is_numeric($row->people) ? (int) $row->people : 0;
        }

        return $counts;
    }

    /**
     * The same of many roles (of one event or of several) with one query, by the id of the role – for pages that show them
     * all. Only for showing: before a place is given, the role is asked itself, at that moment.
     *
     * @param  iterable<self>  $roles
     * @return array<int, array{regular: int, reserve: int, waiting: int}>
     */
    public static function countsOf(iterable $roles): array
    {
        $ids = $counts = $events = [];
        foreach ($roles as $role) {
            $events[$role->event_id] = $role->event_id;
            $ids[$role->event_id.'|'.$role->role_key] = $role->id;
            $counts[$role->id] = ['regular' => 0, 'reserve' => 0, 'waiting' => 0];
        }
        if ($ids === []) {
            return [];
        }
        $rows = Participation::query()->whereIn('event_id', array_values($events))->whereIn('status', [...self::OCCUPYING, 'waitlist'])
            ->toBase()->select('event_id', 'role_key', 'status', 'reserve_place')->selectRaw('count(*) as people')->groupBy('event_id', 'role_key', 'status', 'reserve_place')->get();
        foreach ($rows as $row) {
            $id = $ids[(is_scalar($row->event_id) ? $row->event_id : '').'|'.(is_scalar($row->role_key) ? $row->role_key : '')] ?? null;
            if ($id !== null) {
                $people = is_numeric($row->people) ? (int) $row->people : 0;
                $counts[$id] = match (true) {
                    $row->status === 'waitlist' => ['waiting' => $counts[$id]['waiting'] + $people] + $counts[$id],
                    (bool) $row->reserve_place => ['reserve' => $counts[$id]['reserve'] + $people] + $counts[$id],
                    default => ['regular' => $counts[$id]['regular'] + $people] + $counts[$id],
                };
            }
        }

        return $counts;
    }

    /** @param  array{regular: int, reserve: int, waiting: int}|null  $counts  from countsOf(), for a page that shows many roles */
    public function occupied(?array $counts = null): int
    {
        $counts ??= $this->counts();

        return $counts['regular'] + $counts['reserve'];
    }

    /**
     * Regular places that nobody has (places − reserve places − people with a regular place), null = unlimited.
     *
     * @param  array{regular: int, reserve: int, waiting: int}|null  $counts
     */
    public function bookableLeft(?array $counts = null): ?int
    {
        return $this->capacity === null ? null : max(0, $this->capacity - $this->reserve_places - ($counts ?? $this->counts())['regular']);
    }

    /**
     * Places a new registration takes directly, null = unlimited – the one rule for the registration, the public page, the portal,
     * public forms, the calendar and the API: none where new registrations go to the waitlist (waitlist_first), and none while
     * somebody waits for the role: free places go to who waits first. Only the team gives a place past the waitlist.
     */
    public function directLeft(): ?int
    {
        return $this->waitlist_first || $this->waitlistLength() > 0 ? 0 : $this->bookableLeft();
    }

    /** @param  array{regular: int, reserve: int, waiting: int}|null  $counts */
    public function reserveLeft(?array $counts = null): int
    {
        return max(0, $this->reserve_places - ($counts ?? $this->counts())['reserve']);
    }

    /** @param  array{regular: int, reserve: int, waiting: int}|null  $counts */
    public function waitlistLength(?array $counts = null): int
    {
        return ($counts ?? $this->counts())['waiting'];
    }

    public function allowsAge(?int $age): bool
    {
        if ($age === null) {
            return $this->min_age === null && $this->max_age === null;
        }

        return ($this->min_age === null || $age >= $this->min_age) && ($this->max_age === null || $age <= $this->max_age);
    }
}

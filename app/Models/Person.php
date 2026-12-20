<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Accounting\FourEyes;
use App\Support\Auth\GroupRoles;
use App\Support\Auth\Logins;
use App\Support\Auth\Permissions;
use App\Support\LocalTime;
use App\Support\RequestMemo;
use App\Support\People\ContactDetails;
use App\Support\People\Guardianships;
use Database\Factories\PersonFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Access\Authorizable as AuthorizableContract;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\Access\Authorizable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Every human being in Kasmin: child, legal guardian, staff member, alumnus, guest. The person is also the login
 * (0.34): there are no accounts of their own. Who may log in decides App\Support\Auth\Logins (a login address, not
 * locked, not anonymised, children from the minimum age); there are no passwords, login works with one-time e-mail
 * links and codes, administrative roles additionally need a second factor (TOTP) where it is switched on.
 *
 * @property int $id
 * @property string $public_id
 * @property string $first_name
 * @property string $last_name
 * @property Carbon|null $birth_date
 * @property string $locale
 * @property string|null $payout_iban encrypted; where refunds of expenses go (E1d.3)
 * @property string|null $street
 * @property string|null $postal_code
 * @property string|null $city
 * @property string|null $country two letters (ISO 3166)
 * @property string|null $two_factor_secret encrypted secret of the authenticator app
 * @property Carbon|null $two_factor_confirmed_at
 * @property Carbon|null $last_login_at
 * @property Carbon|null $login_locked_at emergency lock of the login (V17), set by an administrator
 * @property string|null $login_locked_reason
 * @property int|null $login_locked_by_id
 * @property Carbon|null $early_login_allowed_at a child may log in before the minimum age (R26)
 * @property int|null $early_login_allowed_by_id
 * @property Carbon|null $logins_valid_from sessions that began before (a lock) are no longer logged in (PersonGuard)
 * @property bool $postal_mail letters instead of mails: what Kasmin would mail goes to the print queue (V10)
 * @property string|null $notes notes of the administration (N3: also what the update to one address and number removed)
 * @property string|null $email the one e-mail address (N3): login, information, invoices; stored as a ContactPoint
 * @property string|null $mobile the one mobile number (N3); stored as a ContactPoint of the type "phone"
 */
class Person extends BaseModel implements AuthenticatableContract, AuthorizableContract, FilamentUser, HasName
{
    /** @use HasFactory<PersonFactory> */
    use Auditable, Authenticatable, Authorizable, HasFactory, HasUlids;

    protected $table = 'people';

    /** The fields of the login are never filled from input: only the login, the second factor and the lock write them. */
    public const LOGIN_FIELDS = [
        'two_factor_secret', 'two_factor_confirmed_at', 'last_login_at',
        'login_locked_at', 'login_locked_reason', 'login_locked_by_id', 'early_login_allowed_at', 'early_login_allowed_by_id', 'logins_valid_from',
    ];

    protected $guarded = ['id', 'public_id', ...self::LOGIN_FIELDS];

    /** The IBAN for refunds and the secrets of the login are confidential: never in arrays, JSON, the audit log or exports. */
    protected $hidden = ['payout_iban', 'two_factor_secret'];

    /**
     * Changes of the login are in the audit log with their own entries (login, second factor, lock), not as a change of
     * the person.
     *
     * @var list<string>
     */
    public array $auditIgnored = self::LOGIN_FIELDS;

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    protected static function booted(): void
    {
        static::deleting(fn (Person $person) => Permissions::guardPerson($person));
        // Who may log in can change who approves expense claims (R34).
        static::updated(fn (Person $person) => $person->wasChanged(['login_locked_at', 'anonymised_at']) ? FourEyes::checkAfterCommit() : null);
        static::deleted(fn () => FourEyes::checkAfterCommit());
        // N3: the e-mail address and the mobile number given with fill() / create() are written once the person is saved.
        static::saved(fn (Person $person) => $person->savePendingContacts());
    }

    /** @var array<string, string|null> e-mail address and mobile number set but not saved yet (by field: email, mobile) */
    private array $pendingContacts = [];

    /**
     * The one e-mail address (N3). Read from the loaded contact points or the database; set like a column, saved with the
     * person (App\Support\People\ContactDetails checks it: one person per address, confirmed addresses, tokens).
     *
     * @return Attribute<string|null, string|null>
     */
    protected function email(): Attribute
    {
        return Attribute::make(get: fn () => $this->contactValue('email'), set: fn (mixed $value) => $this->pendContact('email', $value));
    }

    /** @return Attribute<string|null, string|null> */
    protected function mobile(): Attribute
    {
        return Attribute::make(get: fn () => $this->contactValue('mobile'), set: fn (mixed $value) => $this->pendContact('mobile', $value));
    }

    private function contactValue(string $field): ?string
    {
        if (array_key_exists($field, $this->pendingContacts)) {
            return $this->pendingContacts[$field];
        }
        if (! $this->exists) {
            return null;
        }
        $type = ContactDetails::TYPES[$field];
        $value = $this->relationLoaded('contactPoints')
            ? $this->contactPoints->firstWhere('type', $type)?->value
            : $this->contactPoints()->where('type', $type)->value('value');

        return is_string($value) ? $value : null;
    }

    /** @return array<string, mixed> nothing for the table: the value is kept until the person is saved */
    private function pendContact(string $field, mixed $value): array
    {
        $this->pendingContacts[$field] = is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;

        return [];
    }

    /**
     * With an e-mail address or a mobile number to write, the person and its contact data are saved together: a refused
     * address (another person's, a confirmed one, a token for an administrative person) leaves the person as it was – REST,
     * MCP and the forms never change half of a request.
     *
     * @param  array{touch?: bool|null}  $options
     */
    public function save(array $options = []): bool
    {
        if ($this->pendingContacts === []) {
            return parent::save($options);
        }

        return DB::transaction(fn (): bool => parent::save($options));
    }

    private function savePendingContacts(): void
    {
        $pending = $this->pendingContacts;
        $this->pendingContacts = [];
        foreach ($pending as $field => $value) {
            ContactDetails::set($this, $field, $value);
        }
    }

    protected function casts(): array
    {
        return [
            'birth_date' => 'date', 'anonymised_at' => 'datetime', 'payout_iban' => 'encrypted',
            'two_factor_secret' => 'encrypted', 'two_factor_confirmed_at' => 'datetime', 'last_login_at' => 'datetime',
            'login_locked_at' => 'datetime', 'early_login_allowed_at' => 'datetime', 'logins_valid_from' => 'datetime',
            'postal_mail' => 'boolean',
        ];
    }

    /** Kasmin has no passwords. Remembered devices are bound to the remember token, which a lock or "log out everywhere" renews. */
    public function getAuthPassword(): string
    {
        return '';
    }

    public function getFilamentName(): string
    {
        return $this->fullName();
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin' && $this->isAdministrative();
    }

    /**
     * People who may log in now (see Logins).
     *
     * @param  Builder<Person>  $query
     * @return Builder<Person>
     */
    public function scopeMayLogIn(Builder $query): Builder
    {
        return Logins::scope($query);
    }

    /**
     * Limits people to those who are at least $from and at most $to years old on a day (default today); without a date of birth
     * nobody fits.
     *
     * @param  Builder<Person>  $query
     * @return Builder<Person>
     */
    public static function limitToAges(Builder $query, ?int $from, ?int $to, ?Carbon $on = null): Builder
    {
        $on ??= LocalTime::today();

        return $query->when($from !== null, fn (Builder $q) => $q->whereDate('birth_date', '<=', $on->copy()->subYears((int) $from)->toDateString()))
            ->when($to !== null, fn (Builder $q) => $q->whereDate('birth_date', '>', $on->copy()->subYears((int) $to + 1)->toDateString()));
    }

    /** Whether the person may log in now (see Logins). */
    public function mayLogIn(): bool
    {
        return Logins::allows($this);
    }

    /** The address for mails about the login itself (codes, notices): the first login address, confirmed ones first. */
    public function loginEmail(): ?string
    {
        return Logins::addressOf($this);
    }

    /** @return HasMany<LoginToken, $this> */
    public function loginTokens(): HasMany
    {
        return $this->hasMany(LoginToken::class);
    }

    /** A role that opens the admin interface, directly or through a group. */
    public function isAdministrative(): bool
    {
        return Permissions::administrative($this);
    }

    /**
     * The role administrator today. It is never given through a group (V17), so the assignments of the person are enough;
     * this also works while an upgrade of the database is pending (the login of administrators, who run it).
     */
    public function isAdministrator(): bool
    {
        $today = LocalTime::today()->toDateString();

        // A page asks this up to forty times: once per request, and again after anything was written (RequestMemo).
        return $this->exists && RequestMemo::remember('administrator|'.$this->id.'|'.$today, fn (): bool => DB::table('role_assignments')->join('roles', 'roles.id', '=', 'role_assignments.role_id')
            ->where('role_assignments.person_id', $this->id)->where('roles.key', 'administrator')
            ->where(fn ($q) => $q->whereNull('role_assignments.starts_on')->orWhereDate('role_assignments.starts_on', '<=', $today))
            ->where(fn ($q) => $q->whereNull('role_assignments.ends_on')->orWhereDate('role_assignments.ends_on', '>=', $today))
            ->exists());
    }

    public function requiresSecondFactor(): bool
    {
        return (bool) config('kasmin.second_factor')
            && Role::query()->whereIn('key', $this->activeRoleKeys())->where('requires_second_factor', true)->exists();
    }

    /** @param  list<string>  $roles */
    public function hasAnyRole(array $roles): bool
    {
        if ($roles === ['administrator']) {
            return $this->isAdministrator();
        }

        return array_intersect($this->activeRoleKeys(), $roles) !== [];
    }

    /** Finance (invoices, payments, bank import): administrators, board and treasurers; auditors read only. */
    public function canManageFinance(): bool
    {
        return Permissions::allows($this, 'finance', 'edit');
    }

    public function canViewFinance(): bool
    {
        return Permissions::allows($this, 'finance');
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    /**
     * Completed years on the day. PHP's own date_diff gives the same as Carbon's diffInYears rounded down, about a thousand
     * times faster: invoice runs ask it for every participation of an event, once per paying person.
     */
    public function ageAt(?Carbon $date = null): ?int
    {
        // Package 11: a point in time of a model (in the local time zone) counts by its local calendar day – the start of an
        // event at 00:30 in Vienna is the day before in UTC, at 20:00 in New York the day after. A date (UTC) stays.
        $day = $date === null ? LocalTime::today() : (LocalTime::zoneOf($date) !== null ? LocalTime::date($date) : $date);

        return $this->birth_date !== null ? date_diff($this->birth_date, $day)->y : null;
    }

    /** @return HasMany<ContactPoint, $this> */
    public function contactPoints(): HasMany
    {
        return $this->hasMany(ContactPoint::class);
    }

    /**
     * The legal guardian of this person (P38, 0.44: at most one runs; ended guardianships are left out, PE05). A relation
     * of many for the history table and for queries (whereHas, with); Guardianships::guardianOf() gives the one person.
     *
     * @return BelongsToMany<Person, $this>
     */
    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Person::class, 'guardianships', 'child_id', 'guardian_id')->withPivot(['starts_on', 'ends_on'])->withTimestamps()
            ->where(fn ($q) => $q->whereNull('guardianships.ends_on')->orWhereDate('guardianships.ends_on', '>=', LocalTime::today()->toDateString()));
    }

    /**
     * Children this person is a legal guardian of.
     *
     * @return BelongsToMany<Person, $this>
     */
    public function wards(): BelongsToMany
    {
        return $this->belongsToMany(Person::class, 'guardianships', 'guardian_id', 'child_id')->withPivot(['starts_on', 'ends_on'])->withTimestamps()
            ->where(fn ($q) => $q->whereNull('guardianships.ends_on')->orWhereDate('guardianships.ends_on', '>=', LocalTime::today()->toDateString()));
    }

    /**
     * Further emergency contacts this person entered; they apply to the person and to its children (R2).
     *
     * @return HasMany<EmergencyContact, $this>
     */
    public function emergencyContacts(): HasMany
    {
        return $this->hasMany(EmergencyContact::class)->orderBy('sort')->orderBy('id');
    }

    /** Address in lines for invoices and letters: street, postal code and city; empty if none is known. */
    public function addressLines(): string
    {
        return trim(implode("\n", array_filter([trim((string) $this->street), trim($this->postal_code.' '.$this->city)])));
    }

    public function hasAddress(): bool
    {
        return trim((string) $this->street) !== '' && trim((string) $this->city) !== '';
    }

    /**
     * Whether Kasmin suggests "by post" (V10): the person has no e-mail address and nobody else gets its mails – no
     * running legal guardian (a child's mails go to its legal guardians).
     */
    public function suggestsPostalMail(): bool
    {
        return $this->getAttribute('anonymised_at') === null && $this->primaryEmail() === null && ! $this->guardians()->exists();
    }

    /** @return HasMany<Participation, $this> */
    public function participations(): HasMany
    {
        return $this->hasMany(Participation::class);
    }

    /** @return BelongsToMany<Group, $this> */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'group_memberships')->withPivot(['starts_on', 'ends_on', 'source'])->withTimestamps()
            ->where(fn ($q) => $q->whereNull('group_memberships.ends_on')->orWhereDate('group_memberships.ends_on', '>=', LocalTime::today()->toDateString()));
    }

    /** @return HasMany<Membership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** @return HasMany<RoleAssignment, $this> */
    public function roleAssignments(): HasMany
    {
        return $this->hasMany(RoleAssignment::class);
    }

    /** @return list<string> keys of the roles active today: given to the person or to a group it is a member of today (V17), one query */
    public function activeRoleKeys(): array
    {
        $today = LocalTime::today()->toDateString();

        return RequestMemo::remember('role_keys|'.$this->id.'|'.$today, fn (): array => $this->readRoleKeys($today));
    }

    /** @return list<string> */
    private function readRoleKeys(string $today): array
    {
        $direct = DB::table('role_assignments')->join('roles', 'roles.id', '=', 'role_assignments.role_id')->where('role_assignments.person_id', $this->id)
            ->where(fn ($q) => $q->whereNull('role_assignments.starts_on')->orWhereDate('role_assignments.starts_on', '<=', $today))
            ->where(fn ($q) => $q->whereNull('role_assignments.ends_on')->orWhereDate('role_assignments.ends_on', '>=', $today))
            ->select('roles.key');

        /** @var list<string> $keys */
        $keys = array_values(array_unique($direct->union(GroupRoles::keysQuery($this->id))->pluck('key')->map(fn ($key) => (string) $key)->all()));

        return $keys;
    }

    /** No remember token of its own (Laravel then neither reads nor renews one): every remembered device has a secret (RememberedDevices). */
    public function getRememberTokenName(): string
    {
        return '';
    }

    /** The e-mail address (N3: there is one; the name stays for the many callers). */
    public function primaryEmail(): ?string
    {
        return $this->email;
    }
}

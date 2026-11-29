<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Auth\GroupRoles;
use App\Support\Auth\Permissions;
use App\Support\Language;
use Database\Factories\PersonFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Every human being in Kasmin: child, legal guardian, staff member, alumnus, guest.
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
 * @property int|null $payer_id the paying legal guardian of a child (R2); see Guardianships::payerOf()
 */
class Person extends Model
{
    /** @use HasFactory<PersonFactory> */
    use Auditable, HasFactory, HasUlids;

    protected $table = 'people';

    protected $guarded = ['id', 'public_id'];

    /** The IBAN for refunds is confidential: never in arrays, JSON, the audit log or exports. */
    protected $hidden = ['payout_iban'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    protected static function booted(): void
    {
        static::deleting(fn (Person $person) => Permissions::guardPerson($person));
    }

    protected function casts(): array
    {
        return ['birth_date' => 'date', 'anonymised_at' => 'datetime', 'payout_iban' => 'encrypted'];
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function ageAt(?Carbon $date = null): ?int
    {
        return $this->birth_date !== null ? (int) floor($this->birth_date->diffInYears($date ?? now(), absolute: true)) : null;
    }

    /** @return HasMany<ContactPoint, $this> */
    public function contactPoints(): HasMany
    {
        return $this->hasMany(ContactPoint::class);
    }

    /** @return HasOne<User, $this> */
    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    /**
     * Legal guardians of this person (ended guardianships are left out, PE05).
     *
     * @return BelongsToMany<Person, $this>
     */
    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Person::class, 'guardianships', 'child_id', 'guardian_id')->withPivot(['starts_on', 'ends_on', 'emergency_sort'])->withTimestamps()
            ->where(fn ($q) => $q->whereNull('guardianships.ends_on')->orWhereDate('guardianships.ends_on', '>=', now()->toDateString()));
    }

    /**
     * Children this person is a legal guardian of.
     *
     * @return BelongsToMany<Person, $this>
     */
    public function wards(): BelongsToMany
    {
        return $this->belongsToMany(Person::class, 'guardianships', 'guardian_id', 'child_id')->withPivot(['starts_on', 'ends_on'])->withTimestamps()
            ->where(fn ($q) => $q->whereNull('guardianships.ends_on')->orWhereDate('guardianships.ends_on', '>=', now()->toDateString()));
    }

    /**
     * The paying legal guardian as stored; Guardianships::payerOf() checks that it is still a legal guardian.
     *
     * @return BelongsTo<Person, $this>
     */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'payer_id');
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

    /** @return HasMany<Participation, $this> */
    public function participations(): HasMany
    {
        return $this->hasMany(Participation::class);
    }

    /** @return BelongsToMany<Group, $this> */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'group_memberships')->withPivot(['starts_on', 'ends_on', 'source'])->withTimestamps()
            ->where(fn ($q) => $q->whereNull('group_memberships.ends_on')->orWhereDate('group_memberships.ends_on', '>=', now()->toDateString()));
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
        $today = now()->toDateString();
        $direct = DB::table('role_assignments')->join('roles', 'roles.id', '=', 'role_assignments.role_id')->where('role_assignments.person_id', $this->id)
            ->where(fn ($q) => $q->whereNull('role_assignments.starts_on')->orWhereDate('role_assignments.starts_on', '<=', $today))
            ->where(fn ($q) => $q->whereNull('role_assignments.ends_on')->orWhereDate('role_assignments.ends_on', '>=', $today))
            ->select('roles.key');

        /** @var list<string> $keys */
        $keys = array_values(array_unique($direct->union(GroupRoles::keysQuery($this->id))->pluck('key')->map(fn ($key) => (string) $key)->all()));

        return $keys;
    }

    public function primaryEmail(): ?string
    {
        $email = $this->contactPoints()->where('type', 'email')->orderByDesc('is_primary')->value('value');

        return is_string($email) ? $email : null;
    }

    /**
     * People have no language of their own: the installation has one. The column is a leftover of the
     * versions up to 0.27 and is no longer read.
     */
    public function getLocaleAttribute(): string
    {
        return Language::current();
    }
}

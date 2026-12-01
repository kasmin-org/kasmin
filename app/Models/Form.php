<?php

namespace App\Models;

use App\Casts\OneText;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasInternalKey;
use App\Support\Forms\SensitivityGuard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Configurable person form, e.g. the safety sheet or "general information" (SF01, FB06).
 *
 * @property int $id
 * @property string $key
 * @property string|null $name
 * @property string|null $description
 * @property int $version
 * @property string $kind
 * @property int|null $applies_until_age
 * @property string $applies_to all, children (people with a running legal guardian), adults (V7) or groups: only the members of its groups (P8, 0.43)
 * @property int|null $confirm_every_days
 * @property bool $family_emergency_contacts
 */
class Form extends Model
{
    use Auditable;
    use HasInternalKey;

    protected $guarded = ['id'];

    protected $attributes = ['version' => 1, 'active' => true, 'kind' => 'person', 'applies_to' => 'all'];

    protected function casts(): array
    {
        return ['name' => OneText::class, 'description' => OneText::class, 'family_emergency_contacts' => 'boolean', 'active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::updating(fn (Form $form) => SensitivityGuard::form($form));
        static::deleting(fn (Form $form) => SensitivityGuard::form($form, deleting: true));
    }

    /** @return HasMany<FormField, $this> */
    public function fields(): HasMany
    {
        return $this->hasMany(FormField::class)->orderBy('sort');
    }

    /** @return BelongsToMany<Group, $this> the groups whose members the form is for (with applies_to "groups", P8) */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'form_groups');
    }

    /** Own records never take a key that a later version might ship. */
    protected function internalKeyPrefix(): string
    {
        return 'own_';
    }

    public function label(): string
    {
        return $this->name ?: $this->key;
    }

    public function descriptionText(): ?string
    {
        return $this->description ?: null;
    }
}

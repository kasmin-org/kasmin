<?php

namespace App\Models;

use App\Casts\OneText;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasInternalKey;
use App\Support\Accounting\FourEyes;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $key
 * @property string|null $name
 * @property bool $is_admin
 * @property array<string, string>|null $permissions
 * @property string|null $scope
 * @property bool $requires_second_factor
 */
class Role extends Model
{
    use Auditable;
    use HasInternalKey;

    /** Built-in roles; names and permissions are configurable. */
    public const BUILT_IN = ['administrator', 'board', 'treasurer', 'safety_officer', 'camp_leader', 'counsellor', 'auditor'];

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        // Permissions that change can change who approves expense claims (R34).
        static::saved(fn () => FourEyes::checkAfterCommit());
        static::deleted(fn () => FourEyes::checkAfterCommit());
    }

    protected function casts(): array
    {
        return ['name' => OneText::class, 'is_admin' => 'boolean', 'requires_second_factor' => 'boolean', 'permissions' => 'array'];
    }

    /** Counts only for the own events (RO01). Administrators are never restricted. */
    public function ownEventsOnly(): bool
    {
        return $this->scope === 'own' && $this->key !== 'administrator';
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
}

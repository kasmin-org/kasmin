<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasInternalKey;
use App\Support\Accounting\FourEyes;

/**
 * @property string $key
 * @property string|null $name
 * @property bool $is_admin
 * @property array<string, string>|null $permissions
 * @property string|null $scope
 * @property bool $create_own_events may enter events with itself as organiser and edit the ones it organises
 */
class Role extends BaseModel
{
    use Auditable;
    use HasInternalKey;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        // Permissions that change can change who approves expense claims.
        static::saved(fn () => FourEyes::checkAfterCommit());
        static::deleted(fn () => FourEyes::checkAfterCommit());
    }

    protected function casts(): array
    {
        return ['is_admin' => 'boolean', 'create_own_events' => 'boolean', 'permissions' => 'array'];
    }

    /** Counts only for the own events. Administrators are never restricted. */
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

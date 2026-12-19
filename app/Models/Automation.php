<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasInternalKey;
use App\Support\People\RuleInput;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $key
 * @property string|null $name
 * @property string|null $description
 * @property string $action
 * @property array<string, mixed>|null $config
 * @property string $trigger
 * @property array<string, mixed>|null $trigger_config
 * @property string $mode
 * @property list<string>|null $approver_roles
 * @property int $max_items
 * @property int|null $approvals_needed
 * @property bool $active
 * @property bool $is_standard
 * @property Carbon|null $last_run_at
 */
class Automation extends BaseModel
{
    use Auditable;
    use HasInternalKey;

    public const MODES = ['automatic', 'confirm', 'manual'];

    public const TRIGGERS = ['manual', 'daily', 'weekly', 'monthly', 'once', 'before_event', 'after_event', 'on_place_freed', 'on_status', 'on_group_joined', 'on_group_left', 'on_person_created', 'on_person_changed', 'on_membership_added'];

    /**
     * Person and registration of the run that is planned or executed right now; not stored here.
     *
     * @var array<string, int>|null
     */
    public ?array $context = null;

    protected $guarded = ['id'];

    protected $attributes = ['mode' => 'confirm', 'max_items' => 200, 'active' => false, 'is_standard' => false];

    protected function casts(): array
    {
        return [
            'config' => 'array', 'trigger_config' => 'array', 'approver_roles' => 'array',
            'active' => 'boolean', 'is_standard' => 'boolean', 'last_run_at' => 'datetime',
        ];
    }

    /** What the log keeps of the conditions (Auditable). */
    public function auditShown(string $key, mixed $value): mixed
    {
        return $key === 'config' && is_array($value) && is_array($value['conditions'] ?? null) ? array_replace($value, ['conditions' => RuleInput::logged($value['conditions'])]) : $value;
    }

    /** @return HasMany<AutomationRun, $this> */
    public function runs(): HasMany
    {
        return $this->hasMany(AutomationRun::class);
    }

    /** Own records never take a key that a later version might ship. */
    protected function internalKeyPrefix(): string
    {
        return 'own_';
    }

    public function label(?string $locale = null): string
    {
        return $this->name ?: $this->key;
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return $this->config[$key] ?? $default;
    }

    public function triggerSetting(string $key, mixed $default = null): mixed
    {
        return $this->trigger_config[$key] ?? $default;
    }

    /** @return list<string> */
    public function approverRoles(): array
    {
        return $this->approver_roles ?: ['board', 'administrator'];
    }
}

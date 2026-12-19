<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A list an organisation puts together itself (N11, S1), e.g. "Kitchen" with the diet and the allergies: every event has it, with its own participants
 * (App\Support\Lists\OwnLists).
 *
 * @property int $id
 * @property string $name unique
 * @property string $kind who is on it: all, participant or team
 * @property bool $only_filled only people with something to report; who has not answered yet stays on it
 * @property bool $confidential ticked; see isConfidential()
 * @property-read Collection<int, OwnListColumn> $columns
 */
class OwnList extends BaseModel
{
    use Auditable;

    public const array KINDS = ['all', 'participant', 'team'];

    protected $guarded = ['id'];

    protected $attributes = ['kind' => 'all', 'only_filled' => false, 'confidential' => false];

    protected function casts(): array
    {
        return ['only_filled' => 'boolean', 'confidential' => 'boolean'];
    }

    /** @return HasMany<OwnListColumn, $this> in their order */
    public function columns(): HasMany
    {
        return $this->hasMany(OwnListColumn::class)->orderBy('sort')->orderBy('id');
    }

    /**
     * Only for who may see health data, every view and export in the audit log: when it is ticked, and in any case while one of its columns is
     * confidential. Asked each time, never stored: a field that becomes confidential later makes the list confidential at once.
     */
    public function isConfidential(): bool
    {
        return $this->confidential || $this->confidentialColumns() !== [];
    }

    /** @return list<string> the names of the columns that make the list confidential */
    public function confidentialColumns(): array
    {
        return array_values($this->columns->filter(fn (OwnListColumn $column): bool => $column->isConfidential())->map(fn (OwnListColumn $column): string => $column->label())->all());
    }
}

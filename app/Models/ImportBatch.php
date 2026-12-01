<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $source
 * @property string $kind
 * @property string $status
 * @property array<string, mixed>|null $stats
 * @property array<string, mixed>|null $pending rows still to import and the state between the blocks (0.45), encrypted
 * @property Carbon|null $rolled_back_at
 */
class ImportBatch extends Model
{
    protected $guarded = ['id'];

    /** The rows of a running import are personal data: never in an answer of the API or in a log. */
    protected $hidden = ['pending'];

    protected function casts(): array
    {
        return ['stats' => 'array', 'pending' => 'encrypted:array', 'rolled_back_at' => 'datetime'];
    }

    /** @return BelongsTo<Person, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'created_by_id');
    }
}

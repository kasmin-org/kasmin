<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A note at a booking whose account or cost centre was changed afterwards (since 0.66): which line, old and new (with the
 * names as they were), reason, who and when. Only added, never changed or deleted, kept as long as the booking.
 *
 * @property int $id
 * @property int $journal_entry_id
 * @property int $journal_line_id
 * @property string $field account or cost_center
 * @property int|null $old_id
 * @property int $new_id
 * @property string|null $old_name
 * @property string $new_name
 * @property string $reason
 * @property string $batch
 * @property int|null $changed_by_id
 * @property string|null $changed_by_name
 * @property Carbon $changed_at
 */
class JournalLineChange extends BaseModel
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['changed_at' => 'datetime'];
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }
}

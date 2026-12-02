<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A PDF of many letters or of their address labels, made in blocks in the background (0.46, B10): by the page "To print",
 * the API or the cron job, joined into one file at the end. Keeps only the ids of the letters, never addresses or texts.
 * Since 0.49 also the camp folder of an event (kind "folder"): the ids of its people, never names or health data.
 *
 * @property int $id
 * @property string $kind letters, labels or folder (the camp folder, 0.49)
 * @property string $status running, done, failed or expired (done, the file deleted after its time)
 * @property string|null $running_key the selection while the job runs (unique: one job per selection)
 * @property list<int> $mail_ids the letters, in the order of the PDF (empty for the camp folder)
 * @property int|null $event_id the event of a camp folder
 * @property list<int>|null $person_ids the people of a camp folder, in the order of its pages
 * @property array<string, mixed>|null $options mark (letters), layout and start (labels)
 * @property array<string, mixed>|null $stats bounds of the blocks, letters in the file, without address, attempts
 * @property int $blocks
 * @property int $done blocks done
 * @property string|null $file the finished PDF on the local (private) disk
 * @property int|null $size
 * @property string|null $error
 * @property string $channel page, api, mcp or cli: whose rights the blocks use
 * @property int|null $created_by_id
 * @property int|null $api_token_id
 * @property list<int>|null $watchers people who asked for the same selection while the job ran (they are told too)
 * @property Carbon|null $finished_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $created_at
 */
class PrintJob extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['mail_ids' => 'array', 'person_ids' => 'array', 'options' => 'array', 'stats' => 'array', 'watchers' => 'array', 'finished_at' => 'datetime', 'expires_at' => 'datetime',
            'blocks' => 'integer', 'done' => 'integer', 'size' => 'integer', 'event_id' => 'integer'];
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<Person, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'created_by_id');
    }
}

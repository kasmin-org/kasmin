<?php

namespace App\Models;

use Illuminate\Support\Carbon;

/**
 * One update of Kasmin in the history (N7, 238): from which version to which, how, when and its report. Written by
 * kasmin:upgrade, which every way of updating runs (UpdateHistory); never changed afterwards.
 *
 * @property int $id
 * @property string|null $from_version
 * @property string $to_version
 * @property string $kind automatic, self_update or manual
 * @property string $status done or failed
 * @property list<string>|null $report
 * @property Carbon|null $started_at
 * @property Carbon $finished_at
 */
class UpdateRun extends BaseModel
{
    public const array KINDS = ['automatic', 'self_update', 'manual'];

    public $timestamps = false;

    protected $table = 'update_history';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['report' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }
}

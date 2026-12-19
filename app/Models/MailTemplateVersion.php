<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $version
 * @property array<string, mixed> $snapshot
 * @property Carbon $created_at
 */
class MailTemplateVersion extends BaseModel
{
    public $timestamps = false;

    protected $guarded = ['id'];

    /** @return BelongsTo<Person, $this> */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'changed_by_id');
    }

    /** @return array{subject: string, html: string, text: string|null} the text of this version (text: null when it is made from the HTML) */
    public function text(): array
    {
        $value = fn (string $key): ?string => is_string($this->snapshot[$key] ?? null) ? $this->snapshot[$key] : null;

        return ['subject' => $value('subject') ?? '', 'html' => $value('html') ?? '', 'text' => $value('text')];
    }

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'created_at' => 'datetime'];
    }
}

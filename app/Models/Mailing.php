<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property int $mail_template_id
 * @property int|null $sender_profile_id
 * @property array{group_ids?: list<int>, event_id?: int|null, statuses?: list<string>, person_ids?: list<int>} $recipients
 * @property string $routing
 * @property bool $one_per_family
 * @property bool $edit_before_sending
 * @property bool $is_newsletter only to the people subscribed to the newsletter, to themselves (R26)
 * @property string $status
 * @property array<array-key, string>|null $attachments
 * @property array<array-key, int|string>|null $document_ids
 */
class Mailing extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'draft', 'routing' => 'guardians', 'one_per_family' => true, 'edit_before_sending' => false, 'is_newsletter' => false];

    /** What makes the prepared mails: changing it after preparing them makes them out of date. */
    public const CONTENT = ['mail_template_id', 'sender_profile_id', 'recipients', 'routing', 'one_per_family', 'is_newsletter', 'attachments', 'document_ids'];

    protected static function booted(): void
    {
        // A prepared mailing that is changed (e.g. switched to a newsletter, other recipients) is a draft again: the held
        // mails were made for the old version and would go out as they are, also to people who are not subscribed.
        static::updating(function (Mailing $mailing): void {
            if ($mailing->getOriginal('status') === 'prepared' && $mailing->status === 'prepared' && $mailing->isDirty(self::CONTENT)) {
                $mailing->mails()->where('status', 'held')->delete();
                $mailing->forceFill(['status' => 'draft', 'prepared_at' => null]);
            }
        });
    }

    protected function casts(): array
    {
        return ['attachments' => 'array', 'document_ids' => 'array', 'recipients' => 'array', 'one_per_family' => 'boolean', 'edit_before_sending' => 'boolean', 'is_newsletter' => 'boolean', 'scheduled_at' => 'datetime', 'prepared_at' => 'datetime', 'sent_at' => 'datetime'];
    }

    /** @return BelongsTo<MailTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(MailTemplate::class, 'mail_template_id');
    }

    /** @return HasMany<OutgoingMail, $this> */
    public function mails(): HasMany
    {
        return $this->hasMany(OutgoingMail::class);
    }
}

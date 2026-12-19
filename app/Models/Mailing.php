<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Mail\Mailings;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property int $mail_template_id
 * @property int|null $sender_profile_id
 * @property array{group_ids?: list<int>, event_id?: int|null, statuses?: list<string>, person_ids?: list<int>, combine?: 'or'|'and'} $recipients combine: groups and event added up (or, the default) or only the participants who are also in a group (and)
 * @property string $routing
 * @property bool $one_per_family
 * @property bool $edit_before_sending
 * @property bool $by_email the way e-mail (package 21)
 * @property bool $by_post the way post: letters on *To print* (package 21)
 * @property bool $is_newsletter only to the people subscribed to the newsletter, to themselves (R26)
 * @property string $status
 * @property Carbon|null $scheduled_at
 * @property array<array-key, string>|null $attachments
 * @property array<array-key, int|string>|null $document_ids
 */
class Mailing extends BaseModel
{
    use Auditable;

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'draft', 'routing' => 'guardians', 'one_per_family' => true, 'edit_before_sending' => false, 'is_newsletter' => false, 'by_email' => true, 'by_post' => true];

    /** What makes the prepared mails: changing it after preparing them makes them out of date. */
    public const CONTENT = ['mail_template_id', 'sender_profile_id', 'recipients', 'routing', 'one_per_family', 'is_newsletter', 'by_email', 'by_post', 'attachments', 'document_ids'];

    protected static function booted(): void
    {
        // A prepared mailing that is changed (e.g. switched to a newsletter, other recipients) is a draft again: the held
        // mails were made for the old version and would go out as they are, also to people who are not subscribed.
        static::updating(function (Mailing $mailing): void {
            if ($mailing->getOriginal('status') === 'prepared' && $mailing->status === 'prepared' && $mailing->contentChanged(...self::CONTENT)) {
                $mailing->mails()->where('status', 'held')->delete();
                $mailing->forceFill(['status' => 'draft', 'prepared_at' => null]);
            }
        });
        static::updated(function (Mailing $mailing): void {
            if ($mailing->wasChanged('attachments')) {
                $before = array_filter((array) $mailing->getOriginal('attachments'), is_string(...));
                Mailings::dropFiles($mailing, array_diff($before, $mailing->attachments ?? []));
            }
        });
        static::deleting(fn (Mailing $mailing) => Mailings::dropFiles($mailing, $mailing->attachments ?? []));
    }

    protected function casts(): array
    {
        return ['attachments' => 'array', 'document_ids' => 'array', 'recipients' => 'array', 'one_per_family' => 'boolean', 'edit_before_sending' => 'boolean', 'is_newsletter' => 'boolean', 'by_email' => 'boolean', 'by_post' => 'boolean', 'scheduled_at' => 'datetime', 'prepared_at' => 'datetime', 'sent_at' => 'datetime'];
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

<?php

namespace App\Models;

use App\Support\Mail\HeldMails;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Queue entry and mail log at the same time (MS01, ML01). Content is stored as sent.
 *
 * @property int $id
 * @property string $uuid
 * @property int|null $sender_profile_id
 * @property int|null $person_id
 * @property int|null $mailing_id
 * @property int|null $event_id
 * @property string $to_address
 * @property string|null $to_name
 * @property list<array<string, mixed>>|null $attachments
 * @property string $subject
 * @property string $html
 * @property string $text
 * @property string $kind
 * @property string $status
 * @property Carbon|null $created_at
 * @property int|null $held_by_token_id waits for an approval: the token whose request set it off (HeldMails)
 * @property int $attempts
 * @property bool $edited
 * @property Carbon|null $send_after
 * @property Carbon|null $sent_at
 * @property string|null $message_id
 * @property int|null $organisation_id a mail to an organisation of the address book (V11)
 * @property string $channel "mail", or "post": a letter of the print queue (V10), never sent by the queue
 * @property Carbon|null $printed_at
 * @property int|null $printed_by_id
 */
class OutgoingMail extends BaseModel
{
    use HasUuids;

    public const STATUSES = ['held', 'queued', 'paused', 'sending', 'sent', 'failed', 'bounced', 'cancelled', 'print', 'printed'];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'queued', 'kind' => 'transactional', 'attempts' => 0, 'edited' => false, 'channel' => 'mail'];

    protected static function booted(): void
    {
        static::creating(HeldMails::hold(...)); // every mail and letter, whoever makes it (N11, F43)
        static::created(HeldMails::announce(...));
    }

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    protected function casts(): array
    {
        return ['attachments' => 'array', 'edited' => 'boolean', 'send_after' => 'datetime', 'sent_at' => 'datetime', 'imap_copied_at' => 'datetime', 'printed_at' => 'datetime'];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return BelongsTo<ApiToken, $this> the token whose request set it off, when it waits for an approval */
    public function heldBy(): BelongsTo
    {
        return $this->belongsTo(ApiToken::class, 'held_by_token_id');
    }

    /** A letter of the print queue (V10). */
    public function isLetter(): bool
    {
        return $this->channel === 'post';
    }

    /** @return BelongsTo<Mailing, $this> */
    public function mailing(): BelongsTo
    {
        return $this->belongsTo(Mailing::class);
    }

    /**
     * The mails that could not be delivered (bounced or failed) in the last 30 days: the row "Mail log: undeliverable (30 days)"
     * of the dashboard counts them, and its link opens the mail log with the same filter (G19, B4).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public static function undeliverableRecently(Builder $query): Builder
    {
        return $query->whereIn('status', ['bounced', 'failed'])->where('created_at', '>=', now()->subDays(30));
    }
}

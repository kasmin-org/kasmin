<?php

namespace App\Models;

use App\Support\Accounting\Accounting;
use App\Support\Auth\Permissions;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $person_id
 * @property string $topic
 * @property string $frequency
 * @property Carbon|null $last_sent_at
 */
class NotificationSubscription extends BaseModel
{
    public const TOPICS = ['registrations', 'profile_updates', 'health_updates', 'waitlist', 'payments', 'bounces', 'approvals', 'deletion_requests', 'automation_errors', 'tasks', 'expense_claims', 'field_reminders', 'membership_ends', 'held_mails'];

    public const FREQUENCIES = ['immediate', 'daily', 'weekly', 'off'];

    /** Right somebody needs to get a topic; checked again whenever something is sent. */
    public const AREAS = [
        'registrations' => 'events', 'profile_updates' => 'people', 'health_updates' => 'health', 'waitlist' => 'events', 'payments' => 'finance',
        'bounces' => 'mailings', 'approvals' => 'automations', 'deletion_requests' => 'privacy', 'automation_errors' => 'automations', 'tasks' => 'automations', 'expense_claims' => 'finance',
        'field_reminders' => 'people', // V8: a date of an own field expires; also needs the right to see the field
        'membership_ends' => 'people', // package 18: memberships ended on non-payment
        'held_mails' => 'mailings', // N11: mails of a token wait for an approval
    ];

    /**
     * For administrators who have not chosen anything: nobody should miss a deletion request or a failed automation; package 18:
     * the summary of memberships ended on non-payment comes at once.
     */
    public const ADMINISTRATOR_DEFAULTS = ['deletion_requests' => 'immediate', 'automation_errors' => 'daily', 'membership_ends' => 'immediate', 'held_mails' => 'immediate'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_sent_at' => 'datetime'];
    }

    /** @return list<string> topics the person may get */
    public static function topicsFor(Person $person): array
    {
        return array_values(array_filter(self::TOPICS, fn (string $topic) => Permissions::allows($person, self::AREAS[$topic]) && ($topic !== 'expense_claims' || Accounting::expenses())));
    }

    /** Administrators get the most important topics until they choose something else. */
    public static function ensureDefaults(): void
    {
        foreach (Permissions::administrators() as $id) {
            foreach (self::ADMINISTRATOR_DEFAULTS as $topic => $frequency) {
                self::query()->firstOrCreate(['person_id' => $id, 'topic' => $topic], ['frequency' => $frequency, 'last_sent_at' => now()]);
            }
        }
    }

    public function mayReceive(): bool
    {
        return $this->person instanceof Person && $this->person->mayLogIn() && Permissions::allows($this->person, self::AREAS[$this->topic] ?? '');
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}

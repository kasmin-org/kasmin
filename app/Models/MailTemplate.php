<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasInternalKey;
use App\Support\Language;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $key
 * @property string|null $name
 * @property int|null $sender_profile_id
 * @property string $audience
 * @property string|null $locale the language of the installation when the text was written
 * @property string $subject
 * @property string $html
 * @property string|null $text made from the HTML when empty
 * @property bool $is_standard
 * @property int|null $standard_version
 * @property string|null $standard_hash
 * @property int $version
 * @property array<array-key, string>|null $attachments
 */
class MailTemplate extends BaseModel
{
    use Auditable;
    use HasInternalKey;

    /**
     * What a mail is about. The group decides which placeholders exist in the template: a mail to everybody knows no
     * invoice number. Recipient, salutation, family, children, organisation and links exist in every group. A mailing with a
     * template of the group "newsletter" is proposed as a newsletter (R26).
     */
    public const GROUPS = ['general', 'newsletter', 'event', 'form', 'registration', 'invoice', 'membership'];

    /** Placeholders a group has in addition to the general ones. */
    public const GROUP_FIELDS = ['general' => [], 'newsletter' => [], 'event' => ['event', 'registration'], 'form' => ['event', 'form'], 'registration' => ['event', 'registration'], 'invoice' => ['invoice', 'event'], 'membership' => ['group', 'membership']];

    /** The group of the standard templates; it is fixed for them. */
    public const STANDARD_GROUPS = [
        'registration_confirmation' => 'registration', 'application_welcome' => 'registration', 'place_offer' => 'registration', 'own_registration_notice' => 'registration',
        'waitlist_position' => 'registration', 'waitlist_offer' => 'registration', 'cancellation_confirmation' => 'registration', 'offer_expired' => 'registration', 'event_cancelled' => 'registration',
        'safety_sheet_request' => 'form', 'safety_sheet_confirm' => 'form', 'safety_sheet_thanks' => 'form', 'safety_sheet_reminder' => 'form', 'event_information' => 'event',
        'form_request' => 'form', 'form_confirm' => 'form', 'form_reminder' => 'form', 'form_thanks' => 'form',
        'invoice' => 'invoice', 'payment_reminder' => 'invoice', 'payment_overdue' => 'invoice', 'payment_confirmation' => 'invoice',
        'group_place_offer' => 'membership', 'guardianship_ended' => 'general', 'newsletter' => 'newsletter', 'membership_ended_nonpayment' => 'membership',
    ];

    /** Standard templates of the group "general" that only Kasmin itself sends: never offered for a mailing. */
    private const array ONLY_KASMIN = ['guardianship_ended'];

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::saving(function (MailTemplate $template): void {
            $template->locale ??= Language::current();
            $group = $template->is_standard ? (self::STANDARD_GROUPS[$template->key] ?? null) : null;
            $template->setAttribute('group', $group ?? $template->groupKey());
        });
    }

    public function groupKey(): string
    {
        $group = $this->getAttribute('group');

        return in_array($group, self::GROUPS, true) ? $group : 'general';
    }

    /**
     * Templates that can be chosen for a mailing: about nothing (general, newsletter) or, with an event, about the event.
     *
     * @return Builder<MailTemplate>
     */
    public static function forMailings(bool $withEvent): Builder
    {
        return self::query()->where('active', true)->whereIn('group', ['general', 'newsletter', ...($withEvent ? ['event'] : [])])->whereNotIn('key', self::ONLY_KASMIN);
    }

    protected $attributes = ['version' => 1, 'audience' => 'guardians', 'active' => true, 'subject' => '', 'html' => ''];

    /** @var list<string> the versions keep the texts; the audit log only says that they changed */
    protected array $auditRedacted = ['html', 'text'];

    protected function casts(): array
    {
        return ['attachments' => 'array', 'is_standard' => 'boolean', 'active' => 'boolean'];
    }

    /** @return HasMany<MailTemplateVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(MailTemplateVersion::class)->orderByDesc('version');
    }

    /** Writes the text of the template, in the language the installation has now. */
    public function setContent(string $subject, string $html, ?string $text = null): void
    {
        $this->fill(['subject' => $subject, 'html' => $html, 'text' => $text])->save();
    }

    /** Before the first change, so the original text can be restored, too. */
    public function keepFirstVersion(): void
    {
        if ($this->versions()->doesntExist()) {
            $this->versions()->create(['version' => $this->version, 'snapshot' => $this->snapshot(), 'changed_by_id' => null]);
        }
    }

    public function restoreVersion(MailTemplateVersion $version): void
    {
        $this->keepFirstVersion();
        ['subject' => $subject, 'html' => $html, 'text' => $text] = $version->text();
        $this->setContent($subject, $html, $text);
        $this->newVersion();
    }

    /** @return array<string, mixed> */
    private function snapshot(): array
    {
        return $this->only(['name', 'locale', 'subject', 'html', 'text']);
    }

    /** Every change is a new version with a snapshot for restoring (MT07). */
    public function newVersion(): void
    {
        $this->increment('version');
        $this->versions()->create([
            'version' => $this->version,
            'snapshot' => $this->snapshot(),
            'changed_by_id' => auth()->id(),
        ]);
    }

    /** Own records never take a key that a later version might ship. */
    protected function internalKeyPrefix(): string
    {
        return 'own_';
    }

    public function label(): string
    {
        return $this->name ?: $this->key;
    }
}

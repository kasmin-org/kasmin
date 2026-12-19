<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasInternalKey;
use App\Support\Forms\SensitivityGuard;
use App\Support\Lists\OwnLists;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Configurable person form, e.g. the safety sheet or "general information" (SF01, FB06).
 *
 * @property int $id
 * @property string $key
 * @property string|null $name
 * @property string|null $description
 * @property int $version
 * @property string $kind
 * @property int|null $min_age from this age on the form applies (N4); null = from birth
 * @property int|null $max_age up to and including this age the form applies (N4, before "applies until age" minus one)
 * @property string $applies_to all, children (people with a running legal guardian), adults (V7) or groups: only the members of its groups (P8, 0.43)
 * @property int|null $confirm_every_days
 * @property bool $family_emergency_contacts
 * @property bool $health_data contains health data: confidential lists, notification "health data changed" (N4)
 * @property bool $send_reminders reminders by the automation and the list "Still missing" (N4)
 * @property bool $track_missing asked for for events: list "Still missing", dashboard, tasks in the portal (N4)
 * @property int|null $request_template_id
 * @property int|null $confirm_template_id
 * @property int|null $reminder_template_id
 * @property int|null $thanks_template_id
 */
class Form extends BaseModel
{
    use Auditable;
    use HasInternalKey;

    protected $guarded = ['id'];

    protected $attributes = ['version' => 1, 'active' => true, 'kind' => 'person', 'applies_to' => 'all',
        // As the columns (review N4): a new form shows its settings as "off", not as null (REST/MCP).
        'health_data' => false, 'send_reminders' => false, 'track_missing' => false];

    protected function casts(): array
    {
        return ['family_emergency_contacts' => 'boolean', 'active' => 'boolean',
            'health_data' => 'boolean', 'send_reminders' => 'boolean', 'track_missing' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::updating(fn (Form $form) => SensitivityGuard::form($form));
        static::updated(fn (Form $form) => $form->wasChanged('health_data') && $form->health_data ? OwnLists::close($form->fields()->pluck('id')->all()) : null);
        static::deleting(fn (Form $form) => SensitivityGuard::form($form, deleting: true));
    }

    /** @return HasMany<FormField, $this> with their choices, so that showing the answers of many people asks for them once (N11, 47) */
    public function fields(): HasMany
    {
        return $this->hasMany(FormField::class)->orderBy('sort')->with('choices');
    }

    /**
     * Whether anybody has answered the form: filled it in, answered its questions with a registration, or sent them with a public form that is
     * not carried out yet (what is in there is encrypted; any of them counts). Read under a lock: an answer given at the same moment counts too.
     */
    public function hasAnswers(): bool
    {
        $any = fn (Builder $query): bool => $query->lockForUpdate()->value('id') !== null;

        return $any(FormResponse::query()->where('form_id', $this->id))
            || ($this->kind === 'registration' && ($any(RegistrationAnswer::query()->where('form_id', $this->id)) || $any(PublicSubmission::query()->whereNotNull('data'))));
    }

    /** @return BelongsToMany<Group, $this> the groups whose members the form is for (with applies_to "groups", P8) */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'form_groups');
    }

    /** The mail kinds of a form and their general standard templates (N4): used when the form names none. */
    /** N7 (225B): the groups of mail templates a form may use for its mails – the admin interface offers only these, REST and MCP refuse others. */
    public const array MAIL_TEMPLATE_GROUPS = ['form', 'event'];

    public const array MAILS = ['request' => 'form_request', 'confirm' => 'form_confirm', 'reminder' => 'form_reminder', 'thanks' => 'form_thanks'];

    /**
     * The template of a mail of the form: its own, else the general standard template; null when neither is active. A
     * request or a yearly confirmation without an active template becomes a reminder; a thank-you mail is only sent with
     * a template chosen at the form.
     */
    public function mailTemplate(string $kind): ?MailTemplate
    {
        $fallback = fn () => in_array($kind, ['reminder', 'thanks'], true) ? null : $this->mailTemplate('reminder');
        $own = $this->getAttribute($kind.'_template_id');
        if ($own !== null) {
            return MailTemplate::query()->whereKey($own)->where('active', true)->first() ?? $fallback();
        }
        if ($kind === 'thanks') {
            return null;
        }

        return MailTemplate::query()->where('key', self::MAILS[$kind])->where('active', true)->first() ?? $fallback();
    }

    /**
     * Active person forms with a setting (N4), in their order.
     *
     * @param  'health_data'|'send_reminders'|'track_missing'  $setting
     * @return Builder<Form>
     */
    public static function withSetting(string $setting): Builder
    {
        return self::query()->where('kind', 'person')->where('active', true)->where($setting, true)->orderBy('sort');
    }

    /** Own records never take a key that a later version might ship. */
    protected function internalKeyPrefix(): string
    {
        return 'own_';
    }

    /** "6–15", "up to 15", "from 6" or null (N4). */
    public static function agesText(?int $min, ?int $max): ?string
    {
        return match (true) {
            $min !== null && $max !== null => $min.'–'.$max,
            $max !== null => (string) __('admin.form.ages_up_to', ['age' => $max]),
            $min !== null => (string) __('admin.form.ages_from', ['age' => $min]),
            default => null,
        };
    }

    public function label(): string
    {
        return $this->name ?: $this->key;
    }

    public function descriptionText(): ?string
    {
        return $this->description ?: null;
    }
}

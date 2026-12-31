<?php

namespace App\Support\Mail;

use App\Models\Consent;
use App\Models\Person;
use App\Models\PublicForm;
use App\Support\Audit\Audit;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

/**
 * The newsletter (formerly "stay informed"). Switched on and off for the whole installation; switched on, a public form
 * of the kind newsletter is the sign-up for it (double opt-in by the link in the mail, as for every public form). Every
 * person – also members and participants – subscribes and unsubscribes: in the portal profile, on the person page, and by the
 * link in every newsletter mail. Who is subscribed is the latest newsletter consent of the person (granted or not); a mailing
 * marked as newsletter goes only to subscribed people. Every change is a consent with its source and is in the audit log.
 */
final class Newsletter
{
    public const string ENABLED = 'newsletter_enabled';

    public const string FORM = 'newsletter_form_id';

    /** By what limit() narrows people down; a rule of a group knows the first and the last (and "not"). */
    public const array STATES = ['subscribed', 'not', 'only'];

    public static function enabled(): bool
    {
        return Settings::bool(self::ENABLED);
    }

    /** The public form that is the sign-up for the newsletter. */
    public static function form(): ?PublicForm
    {
        $id = Settings::get(self::FORM);

        return is_numeric($id) ? PublicForm::query()->whereKey((int) $id)->where('kind', 'newsletter')->first() : null;
    }

    /** Why the newsletter cannot be on with this form (missing, of another kind, not active), or null. */
    public static function whyNot(?int $formId): ?string
    {
        $form = $formId !== null ? PublicForm::query()->find($formId) : null;

        return match (true) {
            $form === null => (string) __('newsletter.form_needed'),
            $form->kind !== 'newsletter' => (string) __('newsletter.form_kind'),
            ! $form->active => (string) __('newsletter.form_inactive'),
            default => null,
        };
    }

    /**
     * Switches the newsletter on or off and links its sign-up form; on needs an active form of the kind newsletter.
     *
     * @throws ValidationException
     */
    public static function configure(bool $enabled, ?int $formId, string $source): void
    {
        if ($enabled && ($why = self::whyNot($formId)) !== null) {
            throw ValidationException::withMessages([self::FORM => [$why]]);
        }
        $old = ['enabled' => self::enabled(), 'form' => self::form()?->id];
        Settings::set(self::ENABLED, $enabled ? '1' : '0');
        Settings::set(self::FORM, $formId !== null ? (string) $formId : null);
        $new = ['enabled' => $enabled, 'form' => $formId];
        if ($old !== $new) {
            Audit::record('newsletter.settings_changed', null, ['enabled' => ['old' => $old['enabled'], 'new' => $enabled], 'form' => ['old' => $old['form'], 'new' => $formId]], ['source' => $source]);
        }
    }

    /**
     * The sign-up form stays as it is while the newsletter is on: not deactivated, not deleted, not of another kind.
     *
     * @throws ValidationException
     */
    public static function guardForm(PublicForm $form, bool $deleting = false): void
    {
        if (! self::enabled() || ! $form->exists || (string) $form->id !== (string) Settings::get(self::FORM)) {
            return;
        }
        if ($deleting || ! $form->active || $form->kind !== 'newsletter') {
            throw ValidationException::withMessages(['active' => [(string) __('newsletter.form_in_use')]]);
        }
    }

    /** Whether other public forms may ask for the newsletter: it is on, and so is its setting "Ask on other public forms". */
    public static function asksOnForms(): bool
    {
        return self::enabled() && Settings::bool('newsletter_ask');
    }

    /** Whether a public form of another kind asks for the newsletter (setting newsletter_ask and the switch of the form). */
    public static function asks(PublicForm $form): bool
    {
        return $form->kind !== 'newsletter' && $form->ask_newsletter && self::asksOnForms();
    }

    public static function subscribed(Person $person): bool
    {
        return Optouts::latest($person->id, 'newsletter') === true;
    }

    /**
     * Narrows people down by the newsletter: subscribed, not, or "only" – subscribed and nothing else: never a member, never
     * registered for an event, no role and no family. These are people from outside who only want to read the newsletter.
     *
     * @param  Builder<Person>  $people
     * @return Builder<Person>
     */
    public static function limit(Builder $people, string $state): Builder
    {
        $latest = DB::table('consents')->selectRaw('max(id)')->where('kind', 'newsletter')->groupBy('person_id');
        $subscribed = DB::table('consents')->select('person_id')->where('granted', true)->whereIn('id', $latest);

        return match ($state) {
            'subscribed' => $people->whereIn($people->qualifyColumn('id'), $subscribed),
            'not' => $people->whereNotIn($people->qualifyColumn('id'), $subscribed),
            'only' => $people->whereIn($people->qualifyColumn('id'), $subscribed)
                ->whereDoesntHave('memberships')->whereDoesntHave('participations')->whereDoesntHave('guardians')->whereDoesntHave('wards')
                ->whereDoesntHave('roleAssignments'),
            default => $people,
        };
    }

    /**
     * The ids of the people limit() leaves, of everybody or among some.
     *
     * @param  int|list<int>|null  $among
     * @return list<int>
     */
    public static function ids(string $state, int|array|null $among = null): array
    {
        $people = self::limit(Person::query(), $state)->when($among !== null, fn (Builder $query) => $query->whereKey((array) $among));

        return array_values($people->toBase()->pluck('people.id')->map(fn (mixed $id): int => is_numeric($id) ? (int) $id : 0)->all());
    }

    /**
     * Everybody but the people who only get the newsletter.
     *
     * @param  Builder<Person>  $people
     * @return Builder<Person>
     */
    public static function without(Builder $people): Builder
    {
        return $people->whereNot(fn (Builder $query) => self::limit($query, 'only'));
    }

    /**
     * Ids of the people subscribed today (latest newsletter consent granted), not anonymised.
     *
     * @return list<int>
     */
    public static function subscribers(): array
    {
        $latest = DB::table('consents')->selectRaw('max(id) as id')->where('kind', 'newsletter')->groupBy('person_id');

        return array_values(Consent::query()->whereIn('id', $latest)->where('granted', true)
            ->whereHas('person', fn ($q) => $q->whereNull('anonymised_at'))->orderBy('person_id')->pluck('person_id')->map(fn ($id) => (int) $id)->all());
    }

    /**
     * Subscribes or unsubscribes; returns false if nothing changed. $source: portal, admin, api, mail_link, one_click,
     * public_form, sign_up. The text of a subscription is what the person agreed to.
     */
    public static function set(Person $person, bool $subscribed, string $source, ?string $text = null): bool
    {
        if (self::subscribed($person) === $subscribed) {
            return false;
        }
        Consent::query()->create(['person_id' => $person->id, 'kind' => 'newsletter', 'granted' => $subscribed, 'source' => $source,
            'text' => $subscribed ? ($text ?? (string) __('public.newsletter_consent')) : null]);
        Audit::record($subscribed ? 'newsletter.subscribed' : 'newsletter.unsubscribed', $person, null, ['source' => $source]);

        return true;
    }

    /** The link to unsubscribe in every newsletter mail: signed, without login, valid as long as the mail is kept. */
    public static function unsubscribeUrl(Person $person): string
    {
        return URL::signedRoute('newsletter.unsubscribe', ['person' => $person->public_id]);
    }
}

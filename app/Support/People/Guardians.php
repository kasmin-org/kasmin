<?php

namespace App\Support\People;

use App\Mail\GuardianConsentMail;
use App\Mail\GuardianInvitationMail;
use App\Mail\LoginLinkMail;
use App\Models\AuditEvent;
use App\Models\Consent;
use App\Models\GuardianInvitation;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PublicForm;
use App\Support\Audit\Audit;
use App\Support\Auth\LoginLinks;
use App\Support\Auth\Logins;
use App\Support\Auth\Permissions;
use App\Support\Events\PublicForms;
use App\Support\Language;
use App\Support\Mail\Composer;
use App\Support\Mail\Notifier;
use App\Support\Settings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Legal guardians: invite further ones for the own children (RG07), own login address of a child (GP22, PE04), end at the legal age (PE05).
 */
class Guardians
{
    public const INVITATION_DAYS = 14;

    /** Mails to legal guardians named on a public form a day, per recipient and per sending address (F12). */
    public const CONSENT_MAILS_PER_DAY = 3;

    public function __construct(private readonly PublicForms $forms) {}

    /**
     * How many more legal guardians a child can get: max_guardians minus its running legal guardians and the open
     * invitations for it.
     */
    public function leftFor(Person $child): int
    {
        $open = GuardianInvitation::query()->whereNull('used_at')->where('expires_at', '>', now())->get()
            ->filter(fn (GuardianInvitation $i) => in_array($child->id, array_map('intval', (array) ($i->data['child_ids'] ?? [])), true))->count();

        return max(0, Settings::int('max_guardians') - count(Guardianships::guardianIds($child->id)) - $open);
    }

    /**
     * The children of a legal guardian that can still get a further legal guardian.
     *
     * @return Collection<int, Person>
     */
    public function invitable(Person $guardian): Collection
    {
        if (! Children::used()) {
            return new Collection;
        }

        return $guardian->wards()->orderBy('first_name')->get()->filter(fn (Person $child) => $this->leftFor($child) > 0)->values();
    }

    /**
     * Invites a further legal guardian for some of the own children (all of them if none are chosen).
     *
     * @param  array{first_name: string, last_name: string, email: string}  $data
     * @param  list<string>|null  $children  public ids
     */
    public function invite(Person $by, array $data, ?array $children = null): void
    {
        Children::ensureUsed();
        $token = Str::random(48);
        $names = DB::transaction(function () use ($by, $data, $token, $children) {
            $wards = $by->wards()->when($children !== null, fn ($q) => $q->whereIn('people.public_id', $children))->lockForUpdate()->get();
            if ($wards->isEmpty() || $wards->contains(fn (Person $child) => $this->leftFor($child) < 1)) {
                throw new RuntimeException(__('portal.guardians_full', ['max' => Settings::int('max_guardians')]));
            }
            // A legal guardian sees and changes the child's data: over somebody with a role for the admin interface only an
            // administrator links one (Guardianships::add), never an invitation.
            if ($wards->contains(fn (Person $child) => Permissions::administrative($child))) {
                throw new RuntimeException(__('roles.contact_protected'));
            }
            GuardianInvitation::query()->create([
                'invited_by_id' => $by->id, 'token_hash' => hash('sha256', $token),
                'data' => ['email' => Str::lower(trim($data['email'])), 'child_ids' => $wards->pluck('id')->map(fn ($id) => (int) $id)->values()->all()] + $data,
                'expires_at' => now()->addDays(self::INVITATION_DAYS),
            ]);
            Audit::record('guardian.invited', $by, null, ['children' => $wards->count()]);

            return $wards->map(fn (Person $c) => $c->fullName())->implode(', ');
        });
        app(Notifier::class)->event('registrations', __('portal.notify_guardian_invited', ['name' => $by->fullName(), 'children' => $names]), url('/admin/people/'.$by->id));
        Mail::to($data['email'])->locale($by->locale)->send(new GuardianInvitationMail($by->fullName(), route('guardian.invitation', $token), self::INVITATION_DAYS));
    }

    /**
     * A minor named a legal guardian on a public form (V9): the legal guardian is asked by mail to confirm (double opt-in);
     * only then the two are linked (acceptConsent). Nothing is asked when the named person is a legal guardian of the
     * minor already. A minor that has legal guardians gets none from a public form – the administration is told and decides
     * (a stranger must not become the legal guardian of somebody else's child by a form). The same for a person that was
     * known before the form ($new false): the form found it by e-mail address and name, and the link proves the mailbox,
     * not that its reader is that person – whoever reads a shared or an old mailbox must not become its legal guardian.
     *
     * @param  array<string, mixed>  $guardian  first_name, last_name, email, consent (the text the minor agreed to)
     */
    public function requestConsent(Person $child, array $guardian, PublicForm $form, bool $new = true): void
    {
        $email = Str::lower(trim((string) ($guardian['email'] ?? '')));
        $name = trim(($guardian['first_name'] ?? '').' '.($guardian['last_name'] ?? ''));
        if ($email === '' || $name === '') {
            return;
        }
        $running = $child->guardians()->get();
        if ($running->contains(fn (Person $g) => in_array($email, $g->contactPoints()->where('type', 'email')->pluck('value')->map(fn ($v) => Str::lower((string) $v))->all(), true))) {
            return; // linked already
        }
        // The consent the minor gave in the form, with the text it saw (proof, CO05).
        Consent::query()->create(['person_id' => $child->id, 'kind' => 'guardian_consent', 'granted' => true, 'source' => 'public_form', 'text' => mb_substr((string) ($guardian['consent'] ?? ''), 0, 1000)]);
        // At most CONSENT_MAILS_PER_DAY such mails a day to one address and from one address of a form (F12): the form must
        // not become a way to mail strangers in the name of the organisation. Above, nothing is sent; the administration is told.
        $to = hash('sha256', $email);
        $from = hash('sha256', Str::lower(trim((string) $child->primaryEmail())));
        $limit = $this->consentMailsToday($to, $from) >= self::CONSENT_MAILS_PER_DAY;
        if (! $new || $running->isNotEmpty() || Permissions::administrative($child) || $this->leftFor($child) < 1 || $limit) {
            $reason = match (true) {
                $running->isNotEmpty() => 'has_guardians', ! $new => 'existing_person', $limit => 'limit', default => 'not_possible',
            };
            Audit::record('guardian.consent_not_asked', $child, null, ['form' => $form->slug, 'reason' => $reason], 'system');
            app(Notifier::class)->event('registrations', __($limit ? 'public_minors.notify_limit' : 'public_minors.notify_check', ['child' => $child->fullName(), 'guardian' => $name,
                'form' => $form->titleText(), 'max' => self::CONSENT_MAILS_PER_DAY]), url('/admin/people/'.$child->id));

            return;
        }
        $token = Str::random(48);
        GuardianInvitation::query()->create([
            'invited_by_id' => null, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(self::INVITATION_DAYS),
            'data' => ['source' => 'public_form', 'form' => $form->slug, 'first_name' => trim((string) $guardian['first_name']), 'last_name' => trim((string) $guardian['last_name']),
                'email' => $email, 'child_ids' => [$child->id], 'consent' => (string) ($guardian['consent'] ?? '')],
        ]);
        // The addresses only as hashes: they count the mails of a day (F12), the audit log keeps no e-mail address.
        Audit::record('guardian.consent_requested', $child, null, ['form' => $form->slug, 'to' => $to, 'from' => $from], 'system');
        // Only once the confirmation of the minor is saved (F6): a confirmation rolled back sends no link that leads nowhere.
        $mail = new GuardianConsentMail(GuardianConsentMail::defused($child->fullName()), $form->titleText(), route('guardian.invitation', $token), self::INVITATION_DAYS);
        $locale = Language::current();
        DB::afterCommit(fn () => Mail::to($email)->locale($locale)->send($mail));
    }

    /** How many mails to legal guardians named on a form went today to this address or from this address (hashes, F12). */
    private function consentMailsToday(string $to, string $from): int
    {
        return AuditEvent::query()->where('action', 'guardian.consent_requested')->where('occurred_at', '>=', today())->get(['meta'])
            ->filter(fn (AuditEvent $e) => ($e->meta['to'] ?? null) === $to || ($e->meta['from'] ?? null) === $from)->count();
    }

    public function find(string $token): ?GuardianInvitation
    {
        return GuardianInvitation::query()->where('token_hash', hash('sha256', $token))->whereNull('used_at')->where('expires_at', '>', now())->with('invitedBy')->first();
    }

    /**
     * The personal link proves the address. The new legal guardian gets the invited children that the inviting person is
     * still a legal guardian of (rights at this moment), as far as they are not full.
     */
    public function accept(GuardianInvitation $invitation): Person
    {
        if (($invitation->data['source'] ?? null) === 'public_form') {
            return $this->acceptConsent($invitation);
        }

        return DB::transaction(function () use ($invitation) {
            $invitation = GuardianInvitation::query()->whereKey($invitation->id)->whereNull('used_at')->lockForUpdate()->with('invitedBy')->firstOrFail();
            $by = $invitation->invitedBy;
            $data = $invitation->data;
            $children = $by !== null && $data !== null ? $by->wards()->whereIn('people.id', array_map('intval', (array) ($data['child_ids'] ?? [])))->get() : collect();
            if ($by === null || $data === null || $children->isEmpty() || ! Children::used()) {
                throw new RuntimeException(__('public.invalid'));
            }
            $person = $this->forms->person(['first_name' => (string) $data['first_name'], 'last_name' => (string) $data['last_name'], 'email' => (string) $data['email']]);
            if ($children->contains('id', $person->id) || $person->is($by)) {
                throw new RuntimeException(__('public.invalid'));
            }
            // The invitation itself no longer counts against the limit.
            $invitation->forceFill(['used_at' => now(), 'data' => null])->save();
            $added = 0;
            foreach ($children as $child) {
                if (Permissions::administrative($child)) {
                    continue; // got a role for the admin interface since the invitation
                }
                try {
                    $added += app(Guardianships::class)->add($child, $person, 'invitation') ? 1 : 0;
                } catch (RuntimeException) {
                    // full in the meantime: this child keeps its legal guardians
                }
            }
            if ($person->street === null && $person->city === null && $by->hasAddress()) {
                $person->forceFill(['street' => $by->street, 'postal_code' => $by->postal_code, 'city' => $by->city, 'country' => $by->country])->saveQuietly();
            }
            Audit::record('guardian.added', $person, null, ['children' => $added, 'invited_by' => $by->id], 'system');
            app(Notifier::class)->event('registrations', __('portal.notify_guardian_added', ['name' => $person->fullName(), 'children' => $children->map(fn (Person $c) => $c->fullName())->implode(', ')]), url('/admin/people/'.$person->id));

            return $person;
        });
    }

    /**
     * The legal guardian a minor named on a public form confirms (V9): the link proves the mailbox. The legal guardian is
     * found by e-mail address and name or made new (the rules of public forms: never another person's login address, an
     * existing person's data is never overwritten) and linked with the minor – still under the rules of every link (at most
     * max_guardians, not too old, never over a person with a role for the admin interface, never while the minor got another
     * legal guardian meanwhile). It pays for the minor from now on, as the first legal guardian does.
     */
    private function acceptConsent(GuardianInvitation $invitation): Person
    {
        return DB::transaction(function () use ($invitation) {
            $invitation = GuardianInvitation::query()->whereKey($invitation->id)->whereNull('used_at')->lockForUpdate()->firstOrFail();
            $data = $invitation->data;
            $child = Person::query()->whereKey((int) (($data['child_ids'] ?? [])[0] ?? 0))->whereNull('anonymised_at')->lockForUpdate()->first();
            if ($data === null || $child === null || ! Children::used() || Permissions::administrative($child) || $child->guardians()->exists()) {
                throw new RuntimeException(__('public.invalid'));
            }
            $guardian = $this->forms->person(['first_name' => (string) $data['first_name'], 'last_name' => (string) $data['last_name'], 'email' => (string) $data['email']]);
            if ($guardian->is($child)) {
                throw new RuntimeException(__('public.invalid'));
            }
            $invitation->forceFill(['used_at' => now(), 'data' => null])->save();
            app(Guardianships::class)->add($child, $guardian, 'public_form');
            // The legal guardian agreed to the registrations the minor made through the form: from now on they count as made
            // by the legal guardian – who pays for them (invoices made from now on) and sees them in the portal, as the
            // registrations of a child it made itself (0.39.1). Issued invoices stay with the minor.
            $registrations = Participation::query()->where('person_id', $child->id)->where('registered_by_id', $child->id)->update(['registered_by_id' => $guardian->id]);
            if (! $guardian->hasAddress() && $child->hasAddress()) {
                $guardian->forceFill(['street' => $child->street, 'postal_code' => $child->postal_code, 'city' => $child->city, 'country' => $child->country])->saveQuietly();
            }
            Consent::query()->create(['person_id' => $guardian->id, 'kind' => 'guardian_consent', 'granted' => true, 'source' => 'link',
                'text' => mb_substr(trim((string) ($data['consent'] ?? '')).' ('.$child->fullName().')', 0, 1000)]);
            Audit::record('guardian.consent_confirmed', $child, null, ['guardian' => $guardian->id, 'form' => $data['form'] ?? null, 'registrations' => $registrations], 'system');
            app(Notifier::class)->event('registrations', __('portal.notify_guardian_added', ['name' => $guardian->fullName(), 'children' => $child->fullName()]), url('/admin/people/'.$child->id));

            return $guardian;
        });
    }

    /**
     * May this child get an own login address now (PE04)? From the minimum age, if it has none yet and may log in
     * otherwise (not locked, not anonymised). Only the administration can allow a login before that age (R26).
     */
    public function mayHaveLogin(Person $child): bool
    {
        return Children::used() && $child->getAttribute('anonymised_at') === null && $child->login_locked_at === null
            && Logins::addresses($child)->isEmpty() && ($child->ageAt() ?? 0) >= Logins::minimumAge();
    }

    /** The legal guardian gives the child an own login address; the first login with it confirms it. */
    public function createLogin(Person $child, Person $by, string $email): void
    {
        $email = Str::lower(trim($email));
        if (! $this->mayHaveLogin($child) || Logins::takenByOther($email, $child->id)) {
            throw new RuntimeException(__('portal.login_not_possible'));
        }
        DB::transaction(function () use ($child, $email) {
            $point = $child->contactPoints()->where('type', 'email')->where('value', $email)->first();
            $point !== null
                ? $point->forceFill(['purposes' => array_values(array_unique([...($point->purposes ?? []), 'login']))])->save()
                : $child->contactPoints()->create(['type' => 'email', 'value' => $email, 'purposes' => ['login'], 'is_primary' => $child->primaryEmail() === null]);
        });
        Audit::record('child_login.created', $child, null, ['by' => $by->id]);
        if (! $child->mayLogIn()) {
            return;
        }
        ['token' => $token, 'code' => $code] = app(LoginLinks::class)->issue($child, sentTo: $email);
        Mail::to($email)->locale($child->locale)->send(new LoginLinkMail($child->first_name, route('login.link', $token), $code, LoginLinks::LINK_MINUTES));
    }

    /** Guardianships end at the configured age; both sides are told (PE05). */
    public function endAtAge(): int
    {
        if (! Children::used()) {
            return 0;
        }
        $limit = now()->subYears(Settings::int('guardian_until_age'))->toDateString();
        $ended = 0;
        foreach (Person::query()->whereNull('anonymised_at')->whereDate('birth_date', '<=', $limit)->whereHas('guardians')->with('guardians')->get() as $person) {
            $guardians = $person->guardians;
            DB::transaction(function () use ($person) {
                DB::table('guardianships')->where('child_id', $person->id)->whereNull('ends_on')->update(['ends_on' => now()->subDay()->toDateString(), 'updated_at' => now()]);
                Audit::record('guardianship.ended', $person, null, ['reason' => 'age'], 'system');
            });
            foreach ([$person, ...$guardians->all()] as $recipient) {
                app(Composer::class)->queue('guardianship_ended', $recipient, ['children' => [$person]]);
            }
            $ended++;
        }

        return $ended;
    }

    public function expire(): int
    {
        return GuardianInvitation::query()->whereNull('used_at')->whereNotNull('data')->where('expires_at', '<', now())->update(['data' => null]);
    }
}

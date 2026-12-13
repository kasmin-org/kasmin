<?php

namespace App\Support\Privacy;

use App\Models\AutomationRun;
use App\Models\Consent;
use App\Models\ContactPoint;
use App\Models\EmergencyContact;
use App\Models\Form;
use App\Models\FormResponse;
use App\Models\IncomingMail;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\OutgoingMail;
use App\Models\OutgoingPayment;
use App\Models\Participation;
use App\Models\Payment;
use App\Models\Person;
use App\Models\PublicSubmission;
use App\Models\Refund;
use App\Models\RegistrationAnswer;
use App\Models\UpdateRun;
use App\Support\Audit\Audit;
use App\Support\Auth\LoginLock;
use App\Support\Auth\Permissions;
use App\Support\Input\TrimInput;
use App\Support\Lists\CampFolderJobs;
use App\Support\LocalTime;
use App\Support\Mail\Notifier;
use App\Support\Mail\PrintJobs;
use App\Support\People\Families;
use App\Support\People\Guardianships;
use App\Support\People\PersonFields;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data protection (AD71, AD72, CO01, CO04, PE12): what can be deleted for a person and what must be kept, the
 * anonymisation itself, and the retention run for confidential form data (safety sheets, default 7 years after
 * the person's last event).
 */
class Privacy
{
    /**
     * What happens when the person is anonymised (shown before the decision).
     *
     * @return array{delete: array<string, int>, keep: array<string, array{count: int, reason: string}>}
     */
    public function plan(Person $person): array
    {
        $invoiceYears = (int) Settings::get('retention_invoice_years', '7');

        return [
            'delete' => [
                'contact_points' => $person->contactPoints()->count(),
                'login' => $person->mayLogIn() ? 1 : 0,
                'form_responses' => FormResponse::query()->where('person_id', $person->id)->count(),
                'mails' => OutgoingMail::query()->where('person_id', $person->id)->count(),
                'family_links' => $person->guardians()->count() + $person->wards()->count(),
                // Its own contacts and those made from it at children (8B).
                'emergency_contacts' => $person->emergencyContacts()->count() + EmergencyContact::query()->where('from_person_id', $person->id)->count(),
                'groups' => $person->groups()->count(),
                'person_fields' => app(PersonFields::class)->countFor($person),
            ],
            'keep' => [
                'invoices' => [
                    'count' => Invoice::query()->where('payer_id', $person->id)->where('issued_on', '>=', LocalTime::today()->subYears($invoiceYears)->toDateString())->count(),
                    'reason' => __('privacy.reason_invoices', ['years' => $invoiceYears]),
                ],
                'participations' => [
                    'count' => Participation::query()->where('person_id', $person->id)->count(),
                    'reason' => __('privacy.reason_statistics'),
                ],
                // Proof of consents, like the consents to the newsletter: also those to a membership for the duration of an event (V3).
                'consents' => [
                    'count' => Consent::query()->where('person_id', $person->id)->count()
                        + Participation::query()->where('person_id', $person->id)->whereNotNull('membership_consent_at')->count(),
                    'reason' => __('privacy.reason_consents'),
                ],
                'audit' => ['count' => 1, 'reason' => __('privacy.reason_audit')],
            ],
        ];
    }

    /**
     * Anonymises a person: name replaced, birth date reduced to the year (statistics, PE12), contact data, login (fields,
     * sessions, links, tokens),
     * form answers, mails and family/group links deleted. Invoices within the legal retention period are kept.
     */
    public function anonymise(Person $person, string $reason): void
    {
        $reason = TrimInput::text($reason); // the page binds it to a plain Livewire property, which TrimStrings skips (package 07)
        $refused = $this->refusals($person);
        if ($refused !== []) {
            throw new \RuntimeException($refused[0]);
        }
        $letters = [];
        $children = [];
        $orphans = [];
        DB::transaction(function () use ($person, $reason, &$letters, &$children, &$orphans) {
            $plan = $this->plan($person);
            $this->redact($person);
            $person->contactPoints()->delete();
            // The login (0.34): sessions, remembered devices, links and tokens end, its fields are emptied.
            LoginLock::endEverything($person);
            FormResponse::query()->where('person_id', $person->id)->delete();
            app(PersonFields::class)->deleteFor($person); // own fields (V8), the member number too
            $letters = OutgoingMail::query()->where('person_id', $person->id)->where('channel', 'post')->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
            OutgoingMail::query()->where('person_id', $person->id)->delete();
            RegistrationAnswer::query()->whereIn('participation_id', $person->participations()->pluck('id'))->delete();
            $person->participations()->update(['price_reason' => null, 'cancel_reason' => null, 'waitlist_flags' => null, 'waitlist_note' => null, 'skip_reason' => null]);
            DB::table('group_waitlist_entries')->where('person_id', $person->id)->delete();
            PublicSubmission::query()->where('person_id', $person->id)->delete();
            // Also ended ones. Its children have no legal guardian any more (P38) until the administration gives them one.
            $children = DB::table('guardianships')->where('guardian_id', $person->id)->pluck('child_id')->map(fn ($id) => (int) $id)->all();
            DB::table('guardianships')->where('child_id', $person->id)->orWhere('guardian_id', $person->id)->delete();
            $person->emergencyContacts()->delete();
            $orphans = $this->removeAsEmergencyContact($person);
            DB::table('group_memberships')->where('person_id', $person->id)->delete(); // also ended ones
            Permissions::forget();
            DB::table('calendar_links')->where('person_id', $person->id)->delete(); // the personal calendar feed (V14)
            $person->forceFill([
                'first_name' => __('privacy.anonymous'), 'last_name' => '#'.$person->id, 'gender' => null, 'payout_iban' => null,
                'street' => null, 'postal_code' => null, 'city' => null, 'country' => null, 'notes' => null,
                'birth_date' => $person->birth_date?->copy()->startOfYear(), 'anonymised_at' => now(),
                'remember_token' => null, 'two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'last_login_at' => null,
                'login_locked_at' => null, 'login_locked_reason' => null, 'login_locked_by_id' => null, 'early_login_allowed_at' => null, 'early_login_allowed_by_id' => null,
            ])->save();
            Consent::query()->create(['person_id' => $person->id, 'kind' => 'deletion_done', 'granted' => true, 'source' => 'admin']);
            Audit::record('privacy.anonymised', $person, null, ['reason' => $reason, 'deleted' => $plan['delete'], 'kept' => array_map(fn ($k) => $k['count'], $plan['keep'])]);
        });
        // 8B: the administration hears which children lost an emergency contact – without the name of the anonymised person.
        foreach ($orphans as $child) {
            $guardian = Guardianships::guardianOf($child);
            app(Notifier::class)->event('safety_updates', (string) __($guardian !== null ? 'privacy.contact_removed' : 'privacy.contact_removed_alone',
                ['child' => $child->fullName(), 'guardian' => $guardian?->fullName()]), url('/admin/people/'.$child->id));
        }
        // Letters PDFs in the background (0.46, review) with letters of the person: their files go now, not after a day.
        app(PrintJobs::class)->forgetLetters($letters);
        // The same for camp folders in the background with the page of the person (0.49): name and health data – and with the
        // pages of their children, which name the legal guardian with phone and e-mail (review before 0.49).
        app(CampFolderJobs::class)->forgetPeople([(int) $person->id, ...$children]);
    }

    /**
     * Review 0.44, 8B: the emergency contacts made from the person (e.g. as the other legal guardian) go from the children –
     * they would name a person that no longer exists. Returns the children that lost one.
     *
     * @return list<Person>
     */
    private function removeAsEmergencyContact(Person $person): array
    {
        $contacts = EmergencyContact::query()->where('from_person_id', $person->id)->with('person')->get();
        $children = [];
        foreach ($contacts as $contact) {
            if ($contact->person !== null && $contact->person->anonymised_at === null) {
                $children[$contact->person->id] = $contact->person;
            }
            $contact->delete();
        }

        return array_values($children);
    }

    /**
     * Why the person cannot be anonymised now – the same for the admin interface, REST and MCP: an active role, or children it
     * is still the legal guardian of (review 0.44, 4B: they would be left without one; the administration first gives them
     * another legal guardian). The message names the children and the way.
     *
     * @return list<string>
     */
    public function refusals(Person $person): array
    {
        $refused = [];
        if ($person->activeRoleKeys() !== []) {
            $refused[] = (string) __('privacy.has_roles');
        }
        $children = $person->wards()->whereNull('people.anonymised_at')->orderBy('people.first_name')->orderBy('people.id')->get();
        if ($children->isNotEmpty()) {
            $refused[] = trans_choice('privacy.has_children', $children->count(), ['names' => $children->map(fn (Person $c) => $c->fullName())->implode(', ')]);
        }

        return $refused;
    }

    /** Removes the name and other personal data from records that do not belong to the person directly. */
    private function redact(Person $person): void
    {
        $name = $person->fullName();
        $anonymous = __('privacy.anonymous').' #'.$person->id;
        // Answers given once for the family and kept at this person go to another child of the same legal guardian in the
        // event (P38): they are shared by the children of one legal guardian.
        $guardian = Guardianships::guardianId($person->id);
        $family = $guardian !== null ? array_values(array_diff(Families::members($person->id), [$person->id, $guardian])) : [];
        foreach (RegistrationAnswer::query()->whereNull('participation_id')->where('person_id', $person->id)->get() as $answer) {
            $other = Participation::query()->where('event_id', $answer->event_id)->whereIn('person_id', $family)->orderBy('id')->value('person_id');
            $other !== null ? $answer->forceFill(['person_id' => (int) $other])->save() : $answer->delete();
        }

        // Import data: "before" copies and source ids of the person, the contact data and the login.
        $records = fn (string $type, array $ids) => DB::table('import_records')->where('model_type', $type)->whereIn('model_id', $ids)->delete();
        $records(Person::class, [$person->id]);
        $records(ContactPoint::class, $person->contactPoints()->pluck('id')->all());
        DB::table('external_ids')->where('model_type', $person->getMorphClass())->where('model_id', $person->id)->delete();

        // Technical copies: webhook payloads, notifications, automation plans, replies.
        DB::table('webhook_deliveries')->where('payload', 'like', '%'.$person->public_id.'%')->delete();
        foreach (DB::table('notification_events')->where('summary', 'like', '%'.addcslashes($name, '%_').'%')->get(['id', 'summary']) as $row) {
            DB::table('notification_events')->where('id', $row->id)->update(['summary' => str_replace($name, $anonymous, (string) $row->summary)]);
        }
        $replace = fn (mixed $value) => is_string($value) ? str_replace($name, $anonymous, $value) : $value;
        foreach (AutomationRun::query()->lazyById() as $run) {
            $plan = array_map(fn (array $item) => array_map($replace, $item), $run->plan);
            if ($plan !== $run->plan) {
                $run->forceFill(['plan' => $plan])->save();
            }
        }
        IncomingMail::query()->where('person_id', $person->id)->delete();
        $this->redactUpdateReports($person, $anonymous);

        // Invoices after the retention period: no name, address or bank data any more.
        $limit = LocalTime::today()->subYears((int) Settings::get('retention_invoice_years', '7'))->toDateString();
        $old = Invoice::query()->where('issued_on', '<', $limit);
        $paid = (clone $old)->where('payer_id', $person->id)->pluck('id');
        Invoice::query()->whereIn('id', $paid)->update(['payer_name' => $anonymous, 'payer_address' => null]);
        Payment::query()->whereIn('invoice_id', $paid)->update(['payer_name' => null, 'iban' => null, 'reference' => null, 'note' => null]);
        Refund::query()->where('payer_id', $person->id)->where('created_at', '<', $limit)->update(['payer_name' => null, 'iban' => null, 'reason' => $anonymous]);
        Payment::query()->where('payer_id', $person->id)->whereNull('invoice_id')->where('paid_on', '<', $limit)->update(['payer_name' => null, 'iban' => null, 'reference' => null, 'note' => null]);
        // Lines of bank statements that paid the person (expense claims, advances, refunds), after the retention period: no
        // name, IBAN or reference any more; date, amount and the bookings they confirm stay.
        $paidOut = DB::table('journal_lines')->where('person_id', $person->id)->distinct()->select('journal_entry_id');
        OutgoingPayment::query()->whereDate('booked_on', '<', $limit)
            ->whereIn('id', DB::table('outgoing_payment_entries')->whereIn('journal_entry_id', $paidOut)->select('outgoing_payment_id'))
            ->update(['name' => null, 'iban' => null, 'reference' => null]);
        foreach (InvoiceLine::query()->where('person_id', $person->id)->whereIn('invoice_id', $old->pluck('id'))->get() as $line) {
            $line->forceFill(['description' => str_replace($name, $anonymous, $line->description)])->saveQuietly();
        }

    }

    /**
     * N8 (240B): the reports of the update history (N7) name people – "Max Muster (#4)", an e-mail address with its people.
     * Each mention of the person becomes "Anonymous #4": a name in front of its number "(#4)" (also an older spelling of the
     * name), the current full name and its e-mail addresses, in any capitals. Names and addresses of other people stay: a
     * name counts only with the number of the person or as the whole current name (not followed by the number of another
     * person), an address only as a whole address and only when no other person has it in another spelling. The reports name
     * no postal addresses or phone numbers.
     */
    private function redactUpdateReports(Person $person, string $anonymous): void
    {
        if (! Schema::hasTable('update_history')) {
            return;
        }
        $id = $person->id;
        $patterns = [
            // "Max Muster (#4)" in a list after ": ", ", " or "; " (or at the start of a line).
            '/(^|[:;,]\s+)[^:;,()\n]*\(#'.$id.'\)/u' => '$1'.str_replace(['\\', '$'], ['\\\\', '\\$'], $anonymous),
        ];
        $name = $person->fullName();
        if (mb_strlen($name) >= 3) {
            // Not where it is the name of another person with the same name: "Max Muster (#9)".
            $patterns['/(?<![\pL\pN])'.preg_quote($name, '/').'(?![\pL\pN])(?!\s*\(#\d+\))/iu'] = $anonymous;
        }
        $emails = ContactPoint::query()->where('person_id', $id)->where('type', 'email')->pluck('value')->filter(fn ($v) => is_string($v) && $v !== '');
        foreach ($emails as $email) {
            // An address that another person has in another spelling (the report of the small letters lists exactly these)
            // stays: it is also the address of that person.
            if (ContactPoint::query()->where('type', 'email')->where('person_id', '!=', $id)->whereRaw('lower(value) = ?', [mb_strtolower($email)])->exists()) {
                continue;
            }
            $patterns['/(?<![\w.+\-@])'.preg_quote($email, '/').'(?![\w\-]|\.\w)/iu'] = $anonymous;
        }
        $replace = function (string $line) use ($patterns): string {
            foreach ($patterns as $pattern => $replacement) {
                $line = preg_replace($pattern, $replacement, $line) ?? $line;
            }

            return $line;
        };
        foreach (UpdateRun::query()->whereNotNull('report')->lazyById() as $run) {
            $report = array_map($replace, $run->report ?? []);
            if ($report !== $run->report) {
                $run->forceFill(['report' => $report])->save();
            }
        }
    }

    /**
     * Open deletion requests (CO04): requested, not yet done.
     *
     * @return Collection<int, Person>
     */
    public function openRequests()
    {
        $done = Consent::query()->where('kind', 'deletion_done')->pluck('person_id');

        return Person::query()->whereIn('id', Consent::query()->where('kind', 'deletion_request')->where('granted', true)->pluck('person_id'))
            ->whereNotIn('id', $done)->whereNull('anonymised_at')->get();
    }

    /**
     * A person asks for the deletion of its data (CO04): by the link in a mail or in the portal (V17). It is not carried
     * out automatically but becomes a task for the administrators, who see what is deleted and what must be kept.
     */
    public function requestDeletion(Person $person, string $source): void
    {
        Consent::query()->create(['person_id' => $person->id, 'kind' => 'deletion_request', 'granted' => true, 'source' => $source]);
        Audit::record('privacy.deletion_requested', $person, null, ['source' => $source]);
        app(Notifier::class)->event('deletion_requests', __('mail.notify_deletion', ['name' => $person->fullName()]), url('/admin/people/'.$person->id));
    }

    /** When the person asked for the deletion of its data and it is still open, or null. */
    public function requestedOn(Person $person): ?Carbon
    {
        if (Consent::query()->where('person_id', $person->id)->where('kind', 'deletion_done')->exists()) {
            return null;
        }
        $at = Consent::query()->where('person_id', $person->id)->where('kind', 'deletion_request')->where('granted', true)->latest('id')->value('created_at');

        return LocalTime::fromDatabase($at); // package 11: the UTC time of the query builder, shown on its local day
    }

    /**
     * Retention run (AD72, CO01): answers of forms with confidential fields of people whose last event ended more
     * than the configured years ago (default 7), or who never took part and whose answer is that old.
     *
     * @return list<array{person: Person, responses: int, since: string}>
     */
    public function retentionPlan(): array
    {
        $years = (int) Settings::get('retention_safety_years', '7');
        $limit = now()->subYears($years);
        $forms = Form::query()->whereHas('fields', fn ($q) => $q->whereIn('sensitivity', ['health', 'identity']))->pluck('id');
        if ($forms->isEmpty()) {
            return [];
        }
        $result = [];
        $personIds = FormResponse::query()->whereIn('form_id', $forms)->distinct()->pluck('person_id');
        foreach (Person::query()->whereIn('id', $personIds)->get() as $person) {
            $lastEvent = Participation::query()->where('participations.person_id', $person->id)->join('events', 'events.id', '=', 'participations.event_id')->max('events.ends_at');
            $lastAnswer = FormResponse::query()->where('person_id', $person->id)->whereIn('form_id', $forms)->max('updated_at');
            $since = $lastEvent ?? $lastAnswer;
            $active = Participation::query()->where('person_id', $person->id)->whereIn('status', ['registered', 'confirmed', 'offered', 'waitlist', 'requested'])
                ->whereHas('event', fn ($q) => $q->where('ends_at', '>=', now()))->exists();
            if ($since !== null && ! $active && Carbon::parse($since)->lt($limit)) {
                $result[] = ['person' => $person, 'responses' => FormResponse::query()->where('person_id', $person->id)->whereIn('form_id', $forms)->count(), 'since' => (string) $since];
            }
        }

        return $result;
    }

    /** Deletes what the retention plan lists; returns the number of deleted answers. */
    public function runRetention(): int
    {
        $forms = Form::query()->whereHas('fields', fn ($q) => $q->whereIn('sensitivity', ['health', 'identity']))->pluck('id');
        $deleted = 0;
        foreach ($this->retentionPlan() as $entry) {
            $count = FormResponse::query()->where('person_id', $entry['person']->id)->whereIn('form_id', $forms)->delete();
            $deleted += $count;
            Audit::record('privacy.retention_deleted', $entry['person'], null, ['form_responses' => $count, 'since' => $entry['since']], 'system');
        }

        return $deleted;
    }
}

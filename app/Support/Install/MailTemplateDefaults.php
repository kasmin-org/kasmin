<?php

namespace App\Support\Install;

use App\Models\Form;
use App\Models\MailTemplate;
use App\Support\Mail\TemplateStandards;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Default mail templates (German and English) installed with the defaults (H01, MT01). Placeholders: see
 * docs/admin/mail.md. Salutations come from {{ salutation }} (gender-neutral, Sie/du by age, MT05).
 */
class MailTemplateDefaults
{
    public const VERSION = 11;

    /**
     * N10 (17): the mail templates of the form with the safety information of a child – part of the children content
     * (ChildrenDefaults), not of the base for adults.
     */
    public const array CHILDREN = ['safety_sheet_request', 'safety_sheet_confirm', 'safety_sheet_thanks', 'safety_sheet_reminder'];

    /**
     * @param  string|null  $template  the installation template (ClubDefaults::current() when not given): "club" gets the
     *                                 texts of the form "Emergency contact and health" instead of the safety sheet (P20)
     * @param  list<string>|null  $only  only these templates (N10: the children content)
     * @param  list<string>  $except  not these templates (N10: the base for adults without CHILDREN)
     * @return int the number of templates created
     */
    public function install(?string $template = null, ?array $only = null, array $except = []): int
    {
        $created = [];
        foreach ($this->templates($template) as $key => [$category, $audience, $name, $de, $en]) {
            if (($only !== null && ! in_array($key, $only, true)) || in_array($key, $except, true) || MailTemplate::query()->where('key', $key)->exists()) {
                continue;
            }
            $created[$key] = true;
            $template = MailTemplate::query()->create([
                'key' => $key, 'category' => $category, 'audience' => $audience, 'name' => $name,
                'is_standard' => true, 'standard_version' => self::VERSION,
            ]);
            $template->contents()->create(['locale' => 'de', 'subject' => $de[0], 'html' => $de[1]]);
            $template->contents()->create(['locale' => 'en', 'subject' => $en[0], 'html' => $en[1]]);
            if (Schema::hasColumn('mail_templates', 'standard_hash')) { // older migrations install templates, too
                app(TemplateStandards::class)->keep($template);
            }
        }
        $this->linkSafetySheet($created);

        return count($created);
    }

    /**
     * The installed mail templates of the safety sheet by their kind, for a safety sheet installed after them (N4).
     *
     * @return array<string, int> e.g. ['reminder_template_id' => 7]
     */
    public static function safetySheetTemplates(): array
    {
        $result = [];
        foreach (array_keys(Form::MAILS) as $kind) {
            $id = MailTemplate::query()->where('key', 'safety_sheet_'.$kind)->value('id');
            if (is_numeric($id)) {
                $result[$kind.'_template_id'] = (int) $id;
            }
        }

        return $result;
    }

    /**
     * The mails of the safety sheet belong to the safety sheet (or the form "Emergency contact and health") installed
     * with the defaults (N4): a template installed now is chosen there, unless the form names one already.
     *
     * @param  array<string, true>  $created
     */
    private function linkSafetySheet(array $created): void
    {
        if (! Schema::hasColumn('forms', 'reminder_template_id')) {
            return; // older migrations install templates before the column exists; the update of N4 links them
        }
        $forms = DB::table('forms')->whereIn('key', ['safety_sheet', ClubDefaults::FORM])->pluck('id')->all();
        foreach (array_keys(Form::MAILS) as $kind) {
            $key = 'safety_sheet_'.$kind;
            if (isset($created[$key]) && $forms !== []) {
                DB::table('forms')->whereIn('id', $forms)->whereNull($kind.'_template_id')
                    ->update([$kind.'_template_id' => MailTemplate::query()->where('key', $key)->value('id')]);
            }
        }
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys($this->templates());
    }

    /** @return array<string, array{0: string, 1: string}>|null shipped subject and HTML per language */
    public function contents(string $key): ?array
    {
        $template = $this->templates()[$key] ?? null;

        return $template === null ? null : ['de' => $template[3], 'en' => $template[4]];
    }

    /** @return array<string, array{0: string, 1: string, 2: array<string, string>, 3: array{0: string, 1: string}, 4: array{0: string, 1: string}}> */
    private function templates(?string $template = null): array
    {
        $club = ($template ?? ClubDefaults::current()) === 'club';
        $button = fn (string $label) => '<p><a href="{{ links.login }}" style="display:inline-block;background:#1da029;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none;font-weight:600;">'.$label.'</a></p>';

        return [
            'registration_confirmation' => ['registration', 'guardians', ['de' => 'Anmeldebestätigung', 'en' => 'Registration confirmation'], [
                'Anmeldung für {{ event.title }}: {{ registration.child }}',
                '<p>{{ salutation }}</p><p>vielen Dank! {{ registration.child }} ist für <strong>{{ event.title }}</strong> ({{ event.starts_at }} – {{ event.ends_at }}) angemeldet. Status: <strong>{{ registration.status }}</strong>.</p>{% if registration.waitlist_position %}<p>Ihr Kind steht auf der Warteliste auf <strong>Platz {{ registration.waitlist_position }} von {{ registration.waitlist_total }}</strong>. Wir melden uns, sobald ein Platz frei wird.</p>{% endif %}<p>Alle Angaben und den aktuellen Stand sehen Sie im Portal.</p>'.$button('Zum Portal').'<p>Mit freundlichen Grüßen<br>{{ organisation.name }}</p>',
            ], [
                'Registration for {{ event.title }}: {{ registration.child }}',
                '<p>{{ salutation }}</p><p>thank you! {{ registration.child }} is registered for <strong>{{ event.title }}</strong> ({{ event.starts_at }} – {{ event.ends_at }}). Status: <strong>{{ registration.status }}</strong>.</p>{% if registration.waitlist_position %}<p>Your child is on the waitlist at <strong>position {{ registration.waitlist_position }} of {{ registration.waitlist_total }}</strong>. We will contact you as soon as a place becomes free.</p>{% endif %}<p>You can see all details and the current status in the portal.</p>'.$button('Open the portal').'<p>Kind regards<br>{{ organisation.name }}</p>',
            ]],
            'application_welcome' => ['registration', 'both', ['de' => 'Willkommen (Bewerbung angenommen)', 'en' => 'Welcome (application accepted)'], [
                'Willkommen bei {{ organisation.name }}',
                '<p>{{ salutation }}</p><p>Ihre Bewerbung wurde angenommen – herzlich willkommen! Im Portal finden Sie Ihre Daten und Anmeldungen.</p>'.$button('Zum Portal').'<p>Mit freundlichen Grüßen<br>{{ organisation.name }}</p>',
            ], [
                'Welcome to {{ organisation.name }}',
                '<p>{{ salutation }}</p><p>your application was accepted – welcome! You find your data and registrations in the portal.</p>'.$button('Open the portal').'<p>Kind regards<br>{{ organisation.name }}</p>',
            ]],
            'guardianship_ended' => ['system', 'both', ['de' => 'Ende der Erziehungsberechtigung', 'en' => 'End of guardianship'], [
                'Änderung bei {{ children[0].full_name }}',
                '<p>{{ salutation }}</p><p>{{ children[0].full_name }} hat das Alter erreicht, ab dem die eigenen Daten selbst verwaltet werden. Erziehungsberechtigte haben im Portal keinen Zugriff mehr darauf; künftige Rechnungen gehen an {{ children[0].full_name }}.</p><p>Mit freundlichen Grüßen<br>{{ organisation.name }}</p>',
            ], [
                'Change for {{ children[0].full_name }}',
                '<p>{{ salutation }}</p><p>{{ children[0].full_name }} has reached the age from which people manage their own data. Legal guardians no longer have access in the portal; future invoices go to {{ children[0].full_name }}.</p><p>Kind regards<br>{{ organisation.name }}</p>',
            ]],
            // Package 18: a membership ended because its fee was not paid (automation "End memberships on non-payment").
            'membership_ended_nonpayment' => ['system', 'guardians', ['de' => 'Mitgliedschaft wegen Nichtzahlung beendet', 'en' => 'Membership ended on non-payment'], [
                'Mitgliedschaft beendet: {{ membership.member }}',
                '<p>{{ salutation }}</p><p>{% if recipient.about_self %}Ihre Mitgliedschaft{% else %}die Mitgliedschaft von {{ membership.member }}{% endif %} ({{ membership.type }}) haben wir zum <strong>{{ membership.ends_on }}</strong> beendet, weil der Mitgliedsbeitrag trotz Mahnung nicht bezahlt wurde (Rechnung {{ membership.invoice }}).{% if membership.never_paid %} Da nie ein Beitrag bezahlt wurde, ist die Mitgliedschaft damit nicht zustande gekommen.{% endif %}</p>{% if membership.cancelled %}<p>Diese offenen Rechnungen haben wir storniert, Sie müssen sie nicht mehr bezahlen: {{ membership.cancelled }}.</p>{% endif %}<p>Falls sich Ihre Zahlung mit dieser Nachricht überschnitten hat oder Sie Mitglied bleiben möchten, antworten Sie bitte einfach auf diese E-Mail.</p><p>Mit freundlichen Grüßen<br>{{ organisation.name }}</p>',
            ], [
                'Membership ended: {{ membership.member }}',
                '<p>{{ salutation }}</p><p>{% if recipient.about_self %}your membership{% else %}the membership of {{ membership.member }}{% endif %} ({{ membership.type }}) has been ended on <strong>{{ membership.ends_on }}</strong> because the membership fee was not paid despite reminders (invoice {{ membership.invoice }}).{% if membership.never_paid %} As no fee was ever paid, the membership has not come into effect.{% endif %}</p>{% if membership.cancelled %}<p>We have cancelled these open invoices; you no longer need to pay them: {{ membership.cancelled }}.</p>{% endif %}<p>If your payment crossed with this message or you would like to stay a member, simply reply to this e-mail.</p><p>Kind regards<br>{{ organisation.name }}</p>',
            ]],
            'round_offer' => ['registration', 'guardians', ['de' => 'Platzangebot (Anmelderunde)', 'en' => 'Place offered (registration round)'], [
                '{{ event.title }}: Platz für {% for child in children %}{{ child.first_name }}{% if loop.revindex == 2 %} und {% elseif not loop.last %}, {% endif %}{% endfor %}',
                '<p>{{ salutation }}</p><p>für {% for child in children %}<strong>{{ child.first_name }}</strong>{% if not loop.last %}, {% endif %}{% endfor %} ist bei <strong>{{ event.title }}</strong> ({{ event.starts_at }} – {{ event.ends_at }}) ein Platz reserviert, bis <strong>{{ registration.offer_until }}</strong>.</p>{% if registration.by_payment %}<p>Mit der Bezahlung der beiliegenden Rechnung bis zu diesem Termin nehmen Sie den Platz an. Ohne Zahlung wird er weitergegeben.</p>{% else %}<p>Bitte nehmen Sie den Platz im Portal an oder sagen Sie ab. Ohne Antwort wird er weitergegeben.</p>{% endif %}'.$button('Zum Portal').'<p>Mit freundlichen Grüßen<br>{{ organisation.name }}</p>',
            ], [
                '{{ event.title }}: place for {% for child in children %}{{ child.first_name }}{% if loop.revindex == 2 %} and {% elseif not loop.last %}, {% endif %}{% endfor %}',
                '<p>{{ salutation }}</p><p>a place at <strong>{{ event.title }}</strong> ({{ event.starts_at }} – {{ event.ends_at }}) is reserved for {% for child in children %}<strong>{{ child.first_name }}</strong>{% if not loop.last %}, {% endif %}{% endfor %} until <strong>{{ registration.offer_until }}</strong>.</p>{% if registration.by_payment %}<p>By paying the attached invoice until then you accept the place. Without payment it is passed on.</p>{% else %}<p>Please accept or decline the place in the portal. Without an answer it is passed on.</p>{% endif %}'.$button('Open the portal').'<p>Kind regards<br>{{ organisation.name }}</p>',
            ]],
            'own_registration_notice' => ['registration', 'guardians', ['de' => 'Hinweis: eigene Anmeldung', 'en' => 'Notice: own registration'], [
                '{{ children[0].first_name }} hat sich angemeldet',
                '<p>{{ salutation }}</p><p>{{ children[0].full_name }} hat sich mit dem eigenen Zugang zu einer Veranstaltung angemeldet. Einzelheiten sind privat; bitte sprechen Sie direkt miteinander.</p><p>Mit freundlichen Grüßen<br>{{ organisation.name }}</p>',
            ], [
                '{{ children[0].first_name }} has registered',
                '<p>{{ salutation }}</p><p>{{ children[0].full_name }} has registered for an event with the own login. The details are private; please talk to each other.</p><p>Kind regards<br>{{ organisation.name }}</p>',
            ]],
            'waitlist_position' => ['waitlist', 'guardians', ['de' => 'Neuer Platz auf der Warteliste', 'en' => 'New position on the waitlist'], [
                '{{ event.title }}: {{ registration.child }} ist auf Platz {{ registration.waitlist_position }}',
                '<p>{{ salutation }}</p><p>{{ registration.child }} ist auf der Warteliste für <strong>{{ event.title }}</strong> vorgerückt: <strong>Platz {{ registration.waitlist_position }} von {{ registration.waitlist_total }}</strong>.</p><p>Mit freundlichen Grüßen<br>{{ organisation.name }}</p>',
            ], [
                '{{ event.title }}: {{ registration.child }} is at position {{ registration.waitlist_position }}',
                '<p>{{ salutation }}</p><p>{{ registration.child }} has moved up on the waitlist for <strong>{{ event.title }}</strong>: <strong>position {{ registration.waitlist_position }} of {{ registration.waitlist_total }}</strong>.</p><p>Kind regards<br>{{ organisation.name }}</p>',
            ]],
            ...$this->safetySheet($button, $club),
            ...$this->forms($button),
            'event_information' => ['event_information', 'guardians', ['de' => 'Informationen zur Veranstaltung', 'en' => 'Event information'], [
                'Informationen zu {{ event.title }}',
                '<p>{{ salutation }}</p><p>hier die wichtigsten Informationen zu <strong>{{ event.title }}</strong>:</p><ul><li>Beginn: {{ event.starts_at }}</li><li>Ende: {{ event.ends_at }}</li>{% if event.location %}<li>Ort: {{ event.location }}</li>{% endif %}{% if event.meeting_point %}<li>Treffpunkt: {{ event.meeting_point }}</li>{% endif %}</ul><p>Mit freundlichen Grüßen<br>{{ organisation.name }}</p>',
            ], [
                'Information about {{ event.title }}',
                '<p>{{ salutation }}</p><p>here is the most important information about <strong>{{ event.title }}</strong>:</p><ul><li>Start: {{ event.starts_at }}</li><li>End: {{ event.ends_at }}</li>{% if event.location %}<li>Place: {{ event.location }}</li>{% endif %}{% if event.meeting_point %}<li>Meeting point: {{ event.meeting_point }}</li>{% endif %}</ul><p>Kind regards<br>{{ organisation.name }}</p>',
            ]],
            'invoice' => ['invoice', 'guardians', ['de' => 'Rechnung', 'en' => 'Invoice'], [
                'Rechnung {{ invoice.number }}{% if event %} – {{ event.title }}{% endif %}',
                '<p>{{ salutation }}</p><p>anbei erhalten Sie die Rechnung <strong>{{ invoice.number }}</strong>{% if event %} für {{ event.title }}{% endif %}{% if invoice.children %} ({{ invoice.children }}){% endif %} über <strong>{{ invoice.total }}</strong>.</p><p>Bitte überweisen Sie den Betrag bis <strong>{{ invoice.due_on }}</strong>{% if invoice.iban %} auf das Konto {{ invoice.iban }}{% endif %} mit dem Verwendungszweck <strong>{{ invoice.reference }}</strong>. Am einfachsten scannen Sie den QR-Code auf der Rechnung mit Ihrer Banking-App.</p><p>Die Rechnung finden Sie auch im Portal.</p>'.$button('Rechnung im Portal ansehen').'<p>Mit freundlichen Grüßen<br>{{ organisation.name }}</p>',
            ], [
                'Invoice {{ invoice.number }}{% if event %} – {{ event.title }}{% endif %}',
                '<p>{{ salutation }}</p><p>please find attached invoice <strong>{{ invoice.number }}</strong>{% if event %} for {{ event.title }}{% endif %}{% if invoice.children %} ({{ invoice.children }}){% endif %} for <strong>{{ invoice.total }}</strong>.</p><p>Please transfer the amount by <strong>{{ invoice.due_on }}</strong>{% if invoice.iban %} to the account {{ invoice.iban }}{% endif %} with the reference <strong>{{ invoice.reference }}</strong>. The easiest way is to scan the QR code on the invoice with your banking app.</p><p>You can also find the invoice in the portal.</p>'.$button('View the invoice in the portal').'<p>Kind regards<br>{{ organisation.name }}</p>',
            ]],
            'payment_reminder' => ['reminder', 'guardians', ['de' => 'Zahlungserinnerung (vor Fälligkeit)', 'en' => 'Payment reminder (before due date)'], [
                'Freundliche Erinnerung: Rechnung {{ invoice.number }} ist am {{ invoice.due_on }} fällig',
                '<p>{{ salutation }}</p><p>eine kurze Erinnerung: Die Rechnung <strong>{{ invoice.number }}</strong> über <strong>{{ invoice.open }}</strong> ist am <strong>{{ invoice.due_on }}</strong> fällig. Verwendungszweck: <strong>{{ invoice.reference }}</strong>. Falls Sie bereits bezahlt haben, betrachten Sie diese Nachricht bitte als gegenstandslos.</p>'.$button('Rechnung im Portal ansehen').'<p>Mit freundlichen Grüßen<br>{{ organisation.name }}</p>',
            ], [
                'Friendly reminder: invoice {{ invoice.number }} is due on {{ invoice.due_on }}',
                '<p>{{ salutation }}</p><p>a short reminder: invoice <strong>{{ invoice.number }}</strong> for <strong>{{ invoice.open }}</strong> is due on <strong>{{ invoice.due_on }}</strong>. Reference: <strong>{{ invoice.reference }}</strong>. If you have already paid, please disregard this message.</p>'.$button('View the invoice in the portal').'<p>Kind regards<br>{{ organisation.name }}</p>',
            ]],
            'payment_overdue' => ['reminder', 'guardians', ['de' => 'Zahlungserinnerung (überfällig)', 'en' => 'Payment reminder (overdue)'], [
                'Zahlungserinnerung: Rechnung {{ invoice.number }}',
                '<p>{{ salutation }}</p><p>laut unseren Unterlagen ist die Rechnung <strong>{{ invoice.number }}</strong> (fällig am {{ invoice.due_on }}) noch offen: <strong>{{ invoice.open }}</strong>. Bitte überweisen Sie den Betrag mit dem Verwendungszweck <strong>{{ invoice.reference }}</strong>{% if invoice.iban %} auf das Konto {{ invoice.iban }}{% endif %}. Wenn sich die Zahlung mit dieser Nachricht überschnitten hat oder Sie Fragen haben, antworten Sie einfach auf diese E-Mail.</p>'.$button('Rechnung im Portal ansehen').'<p>Mit freundlichen Grüßen<br>{{ organisation.name }}</p>',
            ], [
                'Payment reminder: invoice {{ invoice.number }}',
                '<p>{{ salutation }}</p><p>according to our records, invoice <strong>{{ invoice.number }}</strong> (due on {{ invoice.due_on }}) is still open: <strong>{{ invoice.open }}</strong>. Please transfer the amount with the reference <strong>{{ invoice.reference }}</strong>{% if invoice.iban %} to the account {{ invoice.iban }}{% endif %}. If your payment crossed with this message or you have questions, simply reply to this e-mail.</p>'.$button('View the invoice in the portal').'<p>Kind regards<br>{{ organisation.name }}</p>',
            ]],
            'payment_confirmation' => ['invoice', 'guardians', ['de' => 'Zahlungsbestätigung', 'en' => 'Payment confirmation'], [
                'Zahlung erhalten: Rechnung {{ invoice.number }}',
                '<p>{{ salutation }}</p><p>vielen Dank! Wir haben Ihre Zahlung über <strong>{{ invoice.paid }}</strong> für die Rechnung <strong>{{ invoice.number }}</strong>{% if event %} ({{ event.title }}){% endif %} erhalten. Die Rechnung ist damit vollständig bezahlt.</p><p>Mit freundlichen Grüßen<br>{{ organisation.name }}</p>',
            ], [
                'Payment received: invoice {{ invoice.number }}',
                '<p>{{ salutation }}</p><p>thank you! We have received your payment of <strong>{{ invoice.paid }}</strong> for invoice <strong>{{ invoice.number }}</strong>{% if event %} ({{ event.title }}){% endif %}. The invoice is now paid in full.</p><p>Kind regards<br>{{ organisation.name }}</p>',
            ]],
            'waitlist_offer' => ['waitlist', 'guardians', ['de' => 'Platzangebot von der Warteliste', 'en' => 'Place offered from the waitlist'], [
                'Ein Platz ist frei: {{ event.title }} für {{ registration.child }}',
                '<p>{{ salutation }}</p><p>gute Nachrichten: Für <strong>{{ event.title }}</strong> ({{ event.starts_at }} – {{ event.ends_at }}) ist ein Platz frei geworden, und {{ registration.child }} ist als Nächstes an der Reihe.</p><p>Bitte nehmen Sie den Platz im Portal <strong>bis {{ registration.offer_until }}</strong> an oder sagen Sie ab. Ohne Antwort geht der Platz an die nächste Person auf der Warteliste.</p>'.$button('Platz annehmen oder absagen').'<p>Mit freundlichen Grüßen<br>{{ organisation.name }}</p>',
            ], [
                'A place is free: {{ event.title }} for {{ registration.child }}',
                '<p>{{ salutation }}</p><p>good news: a place has become free for <strong>{{ event.title }}</strong> ({{ event.starts_at }} – {{ event.ends_at }}), and {{ registration.child }} is next in line.</p><p>Please accept or decline the place in the portal <strong>by {{ registration.offer_until }}</strong>. Without an answer the place goes to the next person on the waitlist.</p>'.$button('Accept or decline the place').'<p>Kind regards<br>{{ organisation.name }}</p>',
            ]],
            'group_place_offer' => ['waitlist', 'guardians', ['de' => 'Platzangebot in einer Gruppe', 'en' => 'Place offered in a group'], [
                'Ein Platz ist frei: {{ group.name }}',
                '<p>{{ salutation }}</p><p>gute Nachrichten: In <strong>{{ group.name }}</strong> ist ein Platz{% if children|length > 0 %} für {% for child in children %}{{ child.first_name }}{% if loop.revindex == 2 %} und {% elseif not loop.last %}, {% endif %}{% endfor %}{% endif %} frei geworden.</p><p>Bitte nehmen Sie den Platz bis <strong>{{ group.offer_until }}</strong> im Portal an oder lehnen Sie ihn ab.</p>'.$button('Platz annehmen oder ablehnen').'<p>Mit freundlichen Grüßen<br>{{ organisation.name }}</p>',
            ], [
                'A place is free: {{ group.name }}',
                '<p>{{ salutation }}</p><p>good news: a place has become free in <strong>{{ group.name }}</strong>{% if children|length > 0 %} for {% for child in children %}{{ child.first_name }}{% if loop.revindex == 2 %} and {% elseif not loop.last %}, {% endif %}{% endfor %}{% endif %}.</p><p>Please accept or decline the place in the portal by <strong>{{ group.offer_until }}</strong>.</p>'.$button('Accept or decline the place').'<p>Kind regards<br>{{ organisation.name }}</p>',
            ]],
            'cancellation_confirmation' => ['registration', 'guardians', ['de' => 'Bestätigung der Abmeldung', 'en' => 'Confirmation of the cancellation'], [
                'Abmeldung von {{ event.title }}: {{ registration.child }}',
                '<p>{{ salutation }}</p><p>{{ registration.child }} ist von <strong>{{ event.title }}</strong> abgemeldet; der Platz wird weitergegeben. Offene Rechnungen dazu werden korrigiert.</p><p>Falls das ein Irrtum ist, antworten Sie bitte gleich auf diese E-Mail.</p><p>Mit freundlichen Grüßen<br>{{ organisation.name }}</p>',
            ], [
                'Cancellation of {{ event.title }}: {{ registration.child }}',
                '<p>{{ salutation }}</p><p>{{ registration.child }} is no longer registered for <strong>{{ event.title }}</strong>; the place is passed on. Open invoices for it are corrected.</p><p>If this is a mistake, please answer this e-mail right away.</p><p>Kind regards<br>{{ organisation.name }}</p>',
            ]],
            // Feedback round 02e: the notice when an event is cancelled, to everybody still registered (also the waitlist).
            'event_cancelled' => ['registration', 'guardians', ['de' => 'Absage der Veranstaltung', 'en' => 'Event cancelled'], [
                'Abgesagt: {{ event.title }}',
                '<p>{{ salutation }}</p><p>leider müssen wir <strong>{{ event.title }}</strong> ({{ event.starts_at }} – {{ event.ends_at }}) absagen: Die Veranstaltung findet nicht statt. Das betrifft die Anmeldung von {{ registration.child }}.</p><p>Was mit bereits bezahlten Beträgen geschieht, teilen wir Ihnen gesondert mit. Bei Fragen antworten Sie bitte auf diese E-Mail.</p><p>Mit freundlichen Grüßen<br>{{ organisation.name }}</p>',
            ], [
                'Cancelled: {{ event.title }}',
                '<p>{{ salutation }}</p><p>unfortunately we have to cancel <strong>{{ event.title }}</strong> ({{ event.starts_at }} – {{ event.ends_at }}): the event does not take place. This concerns the registration of {{ registration.child }}.</p><p>We will tell you separately what happens with amounts already paid. If you have questions, please answer this e-mail.</p><p>Kind regards<br>{{ organisation.name }}</p>',
            ]],
            'offer_expired' => ['waitlist', 'guardians', ['de' => 'Platzangebot abgelaufen', 'en' => 'Offer expired'], [
                'Platzangebot abgelaufen: {{ event.title }}',
                '<p>{{ salutation }}</p><p>das Platzangebot für {{ registration.child }} bei <strong>{{ event.title }}</strong> ist abgelaufen, weil wir bis zur Frist keine Antwort bekommen haben. Der Platz geht an die nächste Person auf der Warteliste.</p><p>Wenn Sie weiter Interesse haben, melden Sie {{ registration.child }} bitte im Portal neu an oder antworten Sie auf diese E-Mail.</p><p>Mit freundlichen Grüßen<br>{{ organisation.name }}</p>',
            ], [
                'Offer expired: {{ event.title }}',
                '<p>{{ salutation }}</p><p>the offer of a place for {{ registration.child }} at <strong>{{ event.title }}</strong> has expired, because we got no answer by the deadline. The place goes to the next person on the waitlist.</p><p>If you are still interested, please register {{ registration.child }} again in the portal or answer this e-mail.</p><p>Kind regards<br>{{ organisation.name }}</p>',
            ]],
            'newsletter' => ['newsletter', 'both', ['de' => 'Newsletter', 'en' => 'Newsletter'], [
                'Neuigkeiten von {{ organisation.name }}',
                '<p>{{ salutation }}</p><p>(Text des Newsletters)</p><p>Mit freundlichen Grüßen<br>{{ organisation.name }}</p>',
            ], [
                'News from {{ organisation.name }}',
                '<p>{{ salutation }}</p><p>(Text of the newsletter)</p><p>Kind regards<br>{{ organisation.name }}</p>',
            ]],
        ];
    }

    /**
     * The general mails of a person form (N4), for every form with "Send reminders" that names no own templates:
     * “{{ form.title }}” names the form, the rest is worded as in the mails of the safety sheet.
     *
     * @param  \Closure(string): string  $button
     * @return array<string, array{0: string, 1: string, 2: array<string, string>, 3: array{0: string, 1: string}, 4: array{0: string, 1: string}}>
     */
    private function forms(\Closure $button): array
    {
        $names = fn (string $and) => '{% for child in children %}{{ child.first_name }}{% if loop.revindex == 2 %} '.$and.' {% elseif not loop.last %}, {% endif %}{% endfor %}';
        // "Ihre Angaben im Formular …" for the person itself, else "… für <first names>".
        $forDe = '{% if not recipient.about_self and children|length > 0 %} für '.$names('und').'{% endif %}';
        $forEn = '{% if not recipient.about_self and children|length > 0 %} for '.$names('and').'{% endif %}';
        $dueDe = '{% if form.due %} bis {{ form.due }}{% endif %}';
        $dueEn = '{% if form.due %} by {{ form.due }}{% endif %}';
        $endDe = '<p>Mit freundlichen Grüßen<br>{{ organisation.name }}</p>';
        $endEn = '<p>Kind regards<br>{{ organisation.name }}</p>';

        return [
            'form_request' => ['forms', 'guardians', ['de' => 'Formular ausfüllen', 'en' => 'Fill in a form'], [
                'Bitte „{{ form.title }}“ ausfüllen',
                '<p>{{ salutation }}</p><p>{% if event %}für {{ event.title }} {% endif %}brauchen wir das Formular „{{ form.title }}“'.$forDe.$dueDe.'. Bestehende Angaben sind im Portal schon vorausgefüllt – bitte kontrollieren und bestätigen Sie sie.</p>'.$button('Formular öffnen').$endDe,
            ], [
                'Please fill in “{{ form.title }}”',
                '<p>{{ salutation }}</p><p>{% if event %}for {{ event.title }} {% endif %}we need the form “{{ form.title }}”'.$forEn.$dueEn.'. Existing information is already prefilled in the portal – please check and confirm it.</p>'.$button('Open the form').$endEn,
            ]],
            'form_confirm' => ['forms', 'guardians', ['de' => 'Formular jährlich bestätigen', 'en' => 'Yearly confirmation of a form'], [
                'Bitte „{{ form.title }}“ bestätigen',
                '<p>{{ salutation }}</p><p>{% if event %}vor {{ event.title }} {% endif %}brauchen wir die Bestätigung, dass die Angaben im Formular „{{ form.title }}“'.$forDe.' noch stimmen'.$dueDe.'. Die Angaben sind im Portal vorausgefüllt – bitte kontrollieren und unten bestätigen.</p>'.$button('Formular öffnen').$endDe,
            ], [
                'Please confirm “{{ form.title }}”',
                '<p>{{ salutation }}</p><p>{% if event %}before {{ event.title }} {% endif %}we need your confirmation that the information in the form “{{ form.title }}”'.$forEn.' is still correct'.$dueEn.'. The information is prefilled in the portal – please check it and confirm it at the bottom.</p>'.$button('Open the form').$endEn,
            ]],
            'form_reminder' => ['reminder', 'guardians', ['de' => 'Erinnerung Formular', 'en' => 'Form reminder'], [
                'Erinnerung: „{{ form.title }}“{% if event %} für {{ event.title }}{% endif %}',
                '<p>{{ salutation }}</p><p>das Formular „{{ form.title }}“'.$forDe.' fehlt noch oder ist nicht bestätigt. Bitte erledigen Sie das im Portal'.$dueDe.' – es dauert nur wenige Minuten.</p>'.$button('Jetzt erledigen').$endDe,
            ], [
                'Reminder: “{{ form.title }}”{% if event %} for {{ event.title }}{% endif %}',
                '<p>{{ salutation }}</p><p>the form “{{ form.title }}”'.$forEn.' is still missing or not confirmed. Please complete it in the portal'.$dueEn.' – it only takes a few minutes.</p>'.$button('Do it now').$endEn,
            ]],
            'form_thanks' => ['forms', 'guardians', ['de' => 'Danke für ein Formular', 'en' => 'Thank you for a form'], [
                'Danke: „{{ form.title }}“ bestätigt',
                '<p>{{ salutation }}</p><p>vielen Dank, die Angaben im Formular „{{ form.title }}“'.$forDe.' sind gespeichert und bestätigt. Sie können sie im Portal jederzeit ansehen und ändern.</p>'.$button('Formular öffnen').$endDe,
            ], [
                'Thank you: “{{ form.title }}” confirmed',
                '<p>{{ salutation }}</p><p>thank you, the information in the form “{{ form.title }}”'.$forEn.' has been saved and confirmed. You can view and change it in the portal at any time.</p>'.$button('Open the form').$endEn,
            ]],
        ];
    }

    /**
     * The mails of the safety sheet (P20): "your safety sheet" when the mail is about the recipient alone (an adult filling in
     * its own sheet), else "the safety sheet of <first names>". The installation template "Club without children" names the
     * form "Emergency contact and health" instead.
     *
     * @param  \Closure(string): string  $button
     * @return array<string, array{0: string, 1: string, 2: array<string, string>, 3: array{0: string, 1: string}, 4: array{0: string, 1: string}}>
     */
    private function safetySheet(\Closure $button, bool $club): array
    {
        $names = fn (string $and) => '{% for child in children %}{{ child.first_name }}{% if loop.revindex == 2 %} '.$and.' {% elseif not loop.last %}, {% endif %}{% endfor %}';
        // "Ihr …" / "your …" for the person itself, else the article and "of" the children (nothing when there are none).
        $whose = fn (string $own, string $other, string $of, string $and) => '{% if recipient.about_self %}'.$own.'{% else %}'.$other.'{% if children|length > 0 %} '.$of.' '.$names($and).'{% endif %}{% endif %}';
        $de = fn (string $own, string $other) => $whose($own, $other, 'von', 'und');
        $en = fn (string $own, string $other) => $whose($own, $other, 'of', 'and');
        $privacyDe = '<p>Die Angaben selbst stehen aus Datenschutzgründen nicht in dieser E-Mail.</p>';
        $privacyEn = '<p>For data protection reasons the information itself is not included in this e-mail.</p>';
        $endDe = '<p>Mit freundlichen Grüßen<br>{{ organisation.name }}</p>';
        $endEn = '<p>Kind regards<br>{{ organisation.name }}</p>';

        if ($club) {
            $formDe = ' im Formular „Notfallkontakt und Gesundheit“';
            $formEn = ' in the form "Emergency contact and health"';

            return [
                'safety_sheet_request' => ['forms', 'guardians', ['de' => 'Notfallkontakt und Gesundheit ausfüllen', 'en' => 'Fill in emergency contact and health'], [
                    'Bitte Angaben zu Notfallkontakt und Gesundheit ausfüllen oder bestätigen',
                    '<p>{{ salutation }}</p><p>für {{ event.title }} brauchen wir '.$de('Ihre aktuellen Angaben', 'die aktuellen Angaben').$formDe.'. Bestehende Angaben sind im Portal schon vorausgefüllt – bitte kontrollieren und bestätigen Sie sie.</p>'.$button('Formular öffnen').$privacyDe.$endDe,
                ], [
                    'Please fill in or confirm emergency contact and health',
                    '<p>{{ salutation }}</p><p>for {{ event.title }} we need '.$en('your current details', 'the current details').$formEn.'. Existing information is already prefilled in the portal – please check and confirm it.</p>'.$button('Open the form').$privacyEn.$endEn,
                ]],
                'safety_sheet_confirm' => ['forms', 'guardians', ['de' => 'Notfallkontakt und Gesundheit jährlich bestätigen', 'en' => 'Yearly confirmation of emergency contact and health'], [
                    'Bitte Angaben zu Notfallkontakt und Gesundheit bestätigen',
                    '<p>{{ salutation }}</p><p>vor {{ event.title }} brauchen wir die Bestätigung, dass '.$de('Ihre Angaben', 'die Angaben').$formDe.' noch stimmen. Die Angaben sind im Portal vorausgefüllt – bitte kontrollieren und unten bestätigen.</p>'.$button('Formular öffnen').$privacyDe.$endDe,
                ], [
                    'Please confirm emergency contact and health',
                    '<p>{{ salutation }}</p><p>before {{ event.title }} we need your confirmation that '.$en('your details', 'the details').$formEn.' are still correct. The information is prefilled in the portal – please check it and confirm it at the bottom.</p>'.$button('Open the form').$privacyEn.$endEn,
                ]],
                'safety_sheet_thanks' => ['forms', 'guardians', ['de' => 'Danke, Notfallkontakt und Gesundheit bestätigt', 'en' => 'Thank you, emergency contact and health confirmed'], [
                    'Danke: Notfallkontakt und Gesundheit bestätigt',
                    '<p>{{ salutation }}</p><p>vielen Dank, '.$de('Ihre Angaben', 'die Angaben').$formDe.' sind gespeichert und bestätigt. Sie können sie im Portal jederzeit ansehen und ändern.</p>'.$button('Formular öffnen').$endDe,
                ], [
                    'Thank you: emergency contact and health confirmed',
                    '<p>{{ salutation }}</p><p>thank you, '.$en('your details', 'the details').$formEn.' have been saved and confirmed. You can view and change them in the portal at any time.</p>'.$button('Open the form').$endEn,
                ]],
                'safety_sheet_reminder' => ['reminder', 'guardians', ['de' => 'Erinnerung Notfallkontakt und Gesundheit', 'en' => 'Emergency contact and health reminder'], [
                    'Erinnerung: Notfallkontakt und Gesundheit für {{ event.title }}',
                    '<p>{{ salutation }}</p><p>'.$de('Ihre Angaben', 'die Angaben').$formDe.' fehlen noch oder sind nicht bestätigt. Bitte erledigen Sie das im Portal – es dauert nur wenige Minuten.</p>'.$button('Jetzt erledigen').$endDe,
                ], [
                    'Reminder: emergency contact and health for {{ event.title }}',
                    '<p>{{ salutation }}</p><p>'.$en('your details', 'the details').$formEn.' are still missing or not confirmed. Please complete them in the portal – it only takes a few minutes.</p>'.$button('Do it now').$endEn,
                ]],
            ];
        }

        return [
            'safety_sheet_request' => ['forms', 'guardians', ['de' => 'Sicherheitsblatt ausfüllen', 'en' => 'Fill in the safety sheet'], [
                'Bitte Sicherheitsblatt ausfüllen oder bestätigen',
                '<p>{{ salutation }}</p><p>für {{ event.title }} brauchen wir '.$de('Ihr aktuelles Sicherheitsblatt', 'das aktuelle Sicherheitsblatt').'. Bestehende Angaben sind im Portal schon vorausgefüllt – bitte kontrollieren und bestätigen Sie sie.</p>'.$button('Sicherheitsblatt öffnen').$privacyDe.$endDe,
            ], [
                'Please fill in or confirm the safety sheet',
                '<p>{{ salutation }}</p><p>for {{ event.title }} we need '.$en('your current safety sheet', 'the current safety sheet').'. Existing information is already prefilled in the portal – please check and confirm it.</p>'.$button('Open the safety sheet').$privacyEn.$endEn,
            ]],
            'safety_sheet_confirm' => ['forms', 'guardians', ['de' => 'Sicherheitsblatt jährlich bestätigen', 'en' => 'Yearly confirmation of the safety sheet'], [
                'Bitte Sicherheitsblatt bestätigen',
                '<p>{{ salutation }}</p><p>vor {{ event.title }} brauchen wir die Bestätigung, dass '.$de('Ihr Sicherheitsblatt', 'das Sicherheitsblatt').' noch stimmt. Die Angaben sind im Portal vorausgefüllt – bitte kontrollieren und unten bestätigen.</p>'.$button('Sicherheitsblatt öffnen').$privacyDe.$endDe,
            ], [
                'Please confirm the safety sheet',
                '<p>{{ salutation }}</p><p>before {{ event.title }} we need your confirmation that '.$en('your safety sheet', 'the safety sheet').' is still correct. The information is prefilled in the portal – please check it and confirm it at the bottom.</p>'.$button('Open the safety sheet').$privacyEn.$endEn,
            ]],
            'safety_sheet_thanks' => ['forms', 'guardians', ['de' => 'Danke, Sicherheitsblatt bestätigt', 'en' => 'Thank you, safety sheet confirmed'], [
                'Danke: Sicherheitsblatt bestätigt',
                '<p>{{ salutation }}</p><p>vielen Dank, '.$de('Ihr Sicherheitsblatt', 'das Sicherheitsblatt').' ist gespeichert und bestätigt. Sie können es im Portal jederzeit ansehen und ändern.</p>'.$button('Sicherheitsblatt öffnen').$endDe,
            ], [
                'Thank you: safety sheet confirmed',
                '<p>{{ salutation }}</p><p>thank you, '.$en('your safety sheet', 'the safety sheet').' has been saved and confirmed. You can view and change it in the portal at any time.</p>'.$button('Open the safety sheet').$endEn,
            ]],
            'safety_sheet_reminder' => ['reminder', 'guardians', ['de' => 'Erinnerung Sicherheitsblatt', 'en' => 'Safety sheet reminder'], [
                'Erinnerung: Sicherheitsblatt für {{ event.title }}',
                '<p>{{ salutation }}</p><p>'.$de('Ihr Sicherheitsblatt', 'das Sicherheitsblatt').' fehlt noch oder ist nicht bestätigt. Bitte erledigen Sie das im Portal – es dauert nur wenige Minuten.</p>'.$button('Jetzt erledigen').$endDe,
            ], [
                'Reminder: safety sheet for {{ event.title }}',
                '<p>{{ salutation }}</p><p>'.$en('your safety sheet', 'the safety sheet').' is still missing or not confirmed. Please complete it in the portal – it only takes a few minutes.</p>'.$button('Do it now').$endEn,
            ]],
        ];
    }
}

<?php

namespace App\Support\Install;

use App\Models\Automation;
use App\Support\Language;

/**
 * Standard automations (AT09, A02–A13), installed switched off: administrators review and activate them. Existing
 * automations with the same key are never changed.
 */
class AutomationDefaults
{
    /** @return array<string, array<string, mixed>> the automations by their key, with the texts in the language in use */
    public static function definitions(): array
    {
        return array_map(fn (array $d): array => ['name' => Language::text($d['name']), 'description' => Language::text($d['description'])] + $d, self::all());
    }

    /** @return array<string, array{name: array{de: string, en: string}, description: array{de: string, en: string}, ...}> */
    private static function all(): array
    {
        return [
            'waitlist_offers' => [
                'name' => ['de' => 'Freie Plätze der Warteliste anbieten', 'en' => 'Offer free places to the waitlist'],
                'description' => ['de' => 'Wird ein Platz frei, bekommt die nächste Person auf der Warteliste ein Angebot mit Frist.', 'en' => 'When a place becomes free, the next person on the waitlist gets an offer with a deadline.'],
                'action' => 'waitlist_offer', 'config' => ['offer_days' => 7], 'trigger' => 'on_place_freed', 'mode' => 'confirm',
            ],
            'waitlist_offers_daily' => [
                'name' => ['de' => 'Warteliste täglich prüfen', 'en' => 'Check the waitlist daily'],
                'description' => ['de' => 'Prüft täglich, ob Plätze frei sind (z. B. nach einer Erhöhung der Plätze), und bietet sie an.', 'en' => 'Checks daily whether places are free (e.g. after raising the capacity) and offers them.'],
                'action' => 'waitlist_offer', 'config' => ['offer_days' => 7], 'trigger' => 'daily', 'trigger_config' => ['time' => '08:00'], 'mode' => 'confirm',
            ],
            'offer_expiry' => [
                'name' => ['de' => 'Unbeantwortete Angebote verfallen lassen', 'en' => 'Expire unanswered offers'],
                'description' => ['de' => 'Nach Ablauf der Frist geht der Platz an die nächste Person.', 'en' => 'After the deadline the place goes to the next person.'],
                'action' => 'offer_expiry', 'trigger' => 'daily', 'trigger_config' => ['time' => '07:30'], 'mode' => 'automatic',
            ],
            'start_season' => [
                'name' => ['de' => 'Saison starten', 'en' => 'Start season'],
                'description' => ['de' => 'Übernimmt die Kinder der letzten Veranstaltung derselben Reihe, deren Alter noch passt; zu alte werden für die nächste Rolle oder den Austritt vorgeschlagen.', 'en' => 'Takes over the children of the last event of the same series whose age still fits; those too old are proposed for the next role or for leaving.'],
                'action' => 'start_season', 'config' => ['role' => 'child', 'next_role' => 'junior_counsellor'], 'trigger' => 'manual', 'mode' => 'manual',
            ],
            'deposit_invoices' => [
                'name' => ['de' => 'Anzahlungsrechnungen', 'en' => 'Deposit invoices'],
                'description' => ['de' => 'Erstellt und versendet die Anzahlungsrechnungen pro zahlender Person.', 'en' => 'Creates and sends the deposit invoices per paying person.'],
                'action' => 'invoice_run', 'config' => ['installment' => 'pos:1', 'send' => true], 'trigger' => 'manual', 'mode' => 'confirm',
            ],
            'balance_invoices' => [
                'name' => ['de' => 'Restzahlungsrechnungen', 'en' => 'Balance invoices'],
                'description' => ['de' => 'Erstellt und versendet die Restzahlungsrechnungen 90 Tage vor Beginn.', 'en' => 'Creates and sends the balance invoices 90 days before the start.'],
                'action' => 'invoice_run', 'config' => ['installment' => 'pos:last', 'send' => true], 'trigger' => 'before_event', 'trigger_config' => ['days' => 90], 'mode' => 'confirm',
            ],
            'group_waitlist_offers' => [
                'name' => ['de' => 'Freie Plätze in Gruppen anbieten', 'en' => 'Offer free places in groups'],
                'description' => ['de' => 'Bietet freie Plätze in Gruppen mit Warteliste den nächsten Personen an.', 'en' => 'Offers free places in groups with a waitlist to the next people.'],
                'action' => 'group_waitlist_offer', 'config' => ['offer_days' => 14], 'trigger' => 'daily', 'trigger_config' => ['time' => '09:30'], 'mode' => 'confirm',
            ],
            'waitlist_positions' => [
                'name' => ['de' => 'Neuer Platz auf der Warteliste', 'en' => 'New position on the waitlist'],
                'description' => ['de' => 'Informiert Familien, wenn ein Kind auf der Warteliste vorgerückt ist.', 'en' => 'Tells families that a child has moved up on the waitlist.'],
                'action' => 'waitlist_positions', 'trigger' => 'daily', 'trigger_config' => ['time' => '10:00'], 'mode' => 'confirm',
            ],
            'mailing_release' => [
                'name' => ['de' => 'Große Aussendungen freigeben', 'en' => 'Approve large mailings'],
                'description' => ['de' => 'Aussendungen mit vielen Mails werden erst nach Freigabe verschickt (Einstellungen).', 'en' => 'Mailings with many mails are sent after an approval (settings).'],
                'action' => 'mailing_release', 'trigger' => 'manual', 'mode' => 'confirm', 'active' => true,
            ],
            'registration_rounds' => [
                'name' => ['de' => 'Anmelderunden', 'en' => 'Registration rounds'],
                'description' => ['de' => 'Bietet in den Runden einer Veranstaltung Plätze an (Wiederkehrende, Auswahl), nach Freigabe.', 'en' => 'Offers places in the rounds of an event (returning participants, selection), after approval.'],
                'action' => 'registration_rounds', 'trigger' => 'daily', 'trigger_config' => ['time' => '08:30'], 'mode' => 'confirm', 'active' => true,
            ],
            'payment_reminders' => [
                'name' => ['de' => 'Zahlungserinnerungen', 'en' => 'Payment reminders'],
                'description' => ['de' => 'Erinnert vor und nach der Fälligkeit an offene Rechnungen, nach Freigabe.', 'en' => 'Reminds of open invoices before and after the due date, after approval.'],
                'action' => 'payment_reminders', 'trigger' => 'daily', 'trigger_config' => ['time' => '09:00'], 'mode' => 'confirm', 'active' => true,
            ],
            'payment_followup' => [
                'name' => ['de' => 'Plätze unbezahlter Rechnungen freigeben', 'en' => 'Release places of unpaid invoices'],
                'description' => ['de' => 'Schlägt 14 Tage nach der letzten Erinnerung vor, den Platz freizugeben.', 'en' => 'Proposes to release the place 14 days after the last reminder.'],
                'action' => 'payment_followup', 'config' => ['days' => 14], 'trigger' => 'daily', 'trigger_config' => ['time' => '09:15'], 'mode' => 'confirm',
            ],
            'invoice_corrections' => [
                'name' => ['de' => 'Rechnungen korrigieren', 'en' => 'Correct invoices'],
                'description' => ['de' => 'Schlägt Korrekturen vor, wenn sich Geschwister, Preise oder Anmeldungen geändert haben.', 'en' => 'Proposes corrections when siblings, prices or registrations have changed.'],
                'action' => 'invoice_corrections', 'config' => ['send' => true], 'trigger' => 'daily', 'trigger_config' => ['time' => '09:30'], 'mode' => 'confirm', 'active' => true,
            ],
            'membership_invoices' => [
                'name' => ['de' => 'Mitgliedsbeiträge', 'en' => 'Membership fees'],
                'description' => ['de' => 'Erstellt und versendet die Rechnungen für den Mitgliedsbeitrag des Jahres pro zahlender Person.', 'en' => 'Creates and sends the invoices for the membership fee of the year per paying person.'],
                'action' => 'membership_invoices', 'config' => ['send' => true], 'trigger' => 'manual', 'mode' => 'confirm',
            ],
            // Package 17: the periods of the types that invoice by themselves; 148B (package 17b): whether they wait for an approval
            // is a switch of each type – the automation runs "automatic" and asks the approvers for those types.
            'membership_period_invoices' => [
                'name' => ['de' => 'Mitgliedsbeiträge je Zeitraum', 'en' => 'Membership fees per period'],
                'description' => ['de' => 'Erstellt und versendet die Rechnungen der Mitgliedsarten, deren Rechnungen Kasmin selbst erstellt (monatlich, vierteljährlich, halbjährlich oder jährlich – am 1. des Zeitraums oder einige Tage vorher); nach Freigabe, wo die Mitgliedsart das verlangt.', 'en' => 'Creates and sends the invoices of the membership types whose invoices Kasmin makes by itself (monthly, quarterly, half-yearly or yearly – on the first day of the period or some days before); after approval where the membership type asks for it.'],
                'action' => 'membership_period_invoices', 'config' => ['send' => true], 'trigger' => 'daily', 'trigger_config' => ['time' => '06:30'], 'mode' => 'automatic', 'active' => true,
            ],
            // Package 17: the joining fee at once with the new membership (also after the confirmation of an application).
            'joining_fee_invoices' => [
                'name' => ['de' => 'Rechnung Beitrittsgebühr', 'en' => 'Joining fee invoice'],
                'description' => ['de' => 'Erstellt und versendet die Rechnung über die Beitrittsgebühr sofort, wenn jemand Mitglied wird (bei Raten die erste Rate).', 'en' => 'Creates and sends the invoice of the joining fee at once when somebody becomes a member (with instalments the first one).'],
                'action' => 'joining_fee_invoices', 'config' => ['send' => true], 'trigger' => 'on_membership_added', 'mode' => 'automatic', 'active' => true,
            ],
            // Package 18: memberships whose fee is not paid end some days after the last reminder – always after approval.
            'membership_nonpayment' => [
                'name' => ['de' => 'Mitgliedschaften bei Nichtzahlung beenden', 'en' => 'End memberships on non-payment'],
                'description' => ['de' => 'Schlägt vor, Mitgliedschaften zu beenden, deren Beitragsrechnung einige Tage nach der letzten Mahnung noch offen ist (Tage je Mitgliedsart): zum Ende des letzten bezahlten Zeitraums, spätere offene Beitragsrechnungen werden storniert. Immer nach Freigabe; Mail an das Mitglied bzw. die Erziehungsberechtigten, Zusammenfassung an die Administrator:innen.', 'en' => 'Proposes to end memberships whose fee invoice is still open some days after the last reminder (days per membership type): at the end of the last period paid; later open fee invoices are cancelled. Always after approval; a mail to the member or its legal guardians, a summary to the administrators.'],
                'action' => 'membership_nonpayment', 'trigger' => 'daily', 'trigger_config' => ['time' => '09:45'], 'mode' => 'confirm', 'active' => true,
            ],
            'safety_sheet_reminders' => [
                'name' => ['de' => 'Erinnerungen an Formulare', 'en' => 'Form reminders'],
                'description' => ['de' => 'Erinnert Familien mit fehlendem oder unbestätigtem Formular (jedes Formular mit „Erinnerungen schicken“, z. B. das Sicherheitsblatt) alle 7 Tage, höchstens 4-mal, für Veranstaltungen in den nächsten 60 Tagen; danach Liste an das Team.', 'en' => 'Reminds families with a missing or unconfirmed form (every form with "Send reminders", e.g. the safety sheet) every 7 days, at most 4 times, for events in the next 60 days; then a list to the team.'],
                'action' => 'safety_sheet_reminder', 'config' => ['interval_days' => 7, 'max' => 4, 'window_days' => 60], 'trigger' => 'daily', 'trigger_config' => ['time' => '18:00'], 'mode' => 'confirm',
            ],
            'event_information' => [
                'name' => ['de' => 'Informationen vor der Veranstaltung', 'en' => 'Information before the event'],
                'description' => ['de' => 'Sendet 14 Tage vor Beginn die Vorlage „Informationen zur Veranstaltung“ an alle Familien.', 'en' => 'Sends the template "Event information" to all families 14 days before the start.'],
                'action' => 'send_template', 'config' => ['template' => 'event_information', 'statuses' => ['registered', 'confirmed'], 'to' => 'guardians'], 'trigger' => 'before_event', 'trigger_config' => ['days' => 14], 'mode' => 'confirm',
            ],
            'close_event' => [
                'name' => ['de' => 'Veranstaltung abschließen', 'en' => 'Close the event'],
                'description' => ['de' => 'Markiert angemeldete Teilnehmende einen Tag nach dem Ende als „teilgenommen“.', 'en' => 'Marks registered participants as "attended" one day after the end.'],
                'action' => 'close_event', 'trigger' => 'after_event', 'trigger_config' => ['days' => 1], 'mode' => 'confirm',
            ],
            'age_notice' => [
                'name' => ['de' => 'Hinweis: Kind wird 14', 'en' => 'Notice: child turns 14'],
                'description' => ['de' => 'Meldet dem Team einmal, wenn ein Kind 14 wird (z. B. für Nachwuchs-Betreuung oder eigenen Zugang).', 'en' => 'Tells the team once when a child turns 14 (e.g. for a junior counsellor role or an own login).'],
                'action' => 'age_notice', 'config' => ['age' => 14, 'window_days' => 30], 'trigger' => 'daily', 'trigger_config' => ['time' => '07:00'], 'mode' => 'automatic',
            ],
        ];
    }

    public function install(): void
    {
        foreach (array_keys(self::definitions()) as $key) {
            self::create($key);
        }
    }

    /** One standard automation; one that is there already stays as it is. */
    public static function create(string $key): void
    {
        Automation::query()->firstOrCreate(['key' => $key], self::definitions()[$key] + ['is_standard' => true, 'active' => false]);
    }
}

<?php

namespace App\Support\Install;

use App\Models\Form;
use App\Support\Fields\ReadyChoices;
use App\Support\Language;
use App\Support\Settings;

/**
 * The form with what one has to know of a child, in the language of the installation (N11, S15): short for every club with children
 * (ChildrenDefaults), with the rest of the safety sheet for a camp (CampDefaults). Every field has a help text (H02).
 */
class FormDefaults
{
    public const string KEY = 'safety_sheet';

    /** The format of the insurance number by the country of the organisation (SF12); its health insurances are offered as well (SF04). */
    private const array NUMBERS = ['AT' => 'at_social_insurance', 'DE' => 'de_health_insurance', 'CH' => 'ch_ahv'];

    /** What only a camp asks for: the fields keep their places, so that they can be added later. */
    private const array CAMP_ONLY = ['co_insured_with', 'tetanus', 'tbe', 'swimmer'];

    /** "None" has nothing to report, "Yes" asks what it is (N11, 47). */
    private const array NONE_OR_WHICH = [
        ['de' => 'Keine', 'en' => 'None', 'means_none' => true],
        ['de' => 'Ja, und zwar:', 'en' => 'Yes, namely:', 'with_text' => true],
    ];

    private const array YES_NO = [['de' => 'Ja', 'en' => 'Yes'], ['de' => 'Nein', 'en' => 'No']];

    /**
     * Creates the form; with $camp the whole safety sheet, or the fields a form that is there already lacks for it.
     *
     * @return array{forms: int, fields: int} how many forms, and how many fields of a form that was there, were created
     */
    public function install(bool $camp = false): array
    {
        $form = Form::query()->where('key', self::KEY)->first();
        $fields = $this->fields();
        if ($form !== null) {
            $have = $form->fields()->pluck('key')->all();
            $missing = $camp ? array_filter($fields, fn (array $f): bool => in_array($f['key'], self::CAMP_ONLY, true) && ! in_array($f['key'], $have, true)) : [];
            if ($missing !== []) {
                $form->fields()->createMany($missing);
                $form->increment('version'); // as a question added by hand: asked for at the next confirmation
            }

            return ['forms' => 0, 'fields' => count($missing)];
        }
        // N4: it contains health data, is asked for for events and reminded of, with its own mails. A camp asks it of everybody up to
        // 15, also of somebody without a legal guardian in Kasmin.
        $form = Form::query()->create([
            'key' => self::KEY, 'name' => Language::text(['de' => 'Sicherheitsblatt', 'en' => 'Safety sheet']), 'description' => Language::text([
                'de' => 'Diese Angaben brauchen wir, damit wir gut auf Ihr Kind aufpassen können. Sie sind vertraulich und nur für wenige Personen sichtbar.',
                'en' => 'We need this information to take good care of your child. It is confidential and visible only to a few people.',
            ]), 'applies_to' => $camp ? 'all' : 'children', 'max_age' => $camp ? 15 : null, 'confirm_every_days' => 365, 'family_emergency_contacts' => true, 'sort' => 10,
            'health_data' => true, 'send_reminders' => true, 'track_missing' => true,
        ] + MailTemplateDefaults::safetySheetTemplates());
        $form->fields()->createMany($camp ? $fields : array_filter($fields, fn (array $f): bool => ! in_array($f['key'], self::CAMP_ONLY, true)));

        return ['forms' => 1, 'fields' => 0];
    }

    /** @return list<array<string, mixed>> the fields of the whole sheet, in their order */
    private function fields(): array
    {
        $country = Settings::get('organisation_country') ?? '';
        $format = self::NUMBERS[$country] ?? null;
        $other = ['de' => 'Andere, und zwar:', 'en' => 'Other, namely:', 'with_text' => true];
        $fields = [
            ['insurance_carrier', $format === null ? 'text' : 'choice', ['de' => 'Krankenversicherung', 'en' => 'Health insurance'], ['de' => 'Name der Krankenkasse oder Versicherung.', 'en' => 'Name of the health insurance.'], 'health', ['insurance'], $format === null ? null : ['choices' => [...ReadyChoices::insurances($country), $other]]],
            ['insurance_number', 'text', ['de' => 'Versicherungsnummer des Kindes', 'en' => 'Insurance number of the child'], ['de' => 'Wird nur im Notfall für Ärztin oder Arzt bzw. Krankenhaus verwendet.', 'en' => 'Only used in an emergency for a doctor or hospital.'], 'identity', ['insurance'], $format === null ? null : ['format' => $format]],
            ['co_insured_with', 'person', ['de' => 'Mitversichert bei', 'en' => 'Co-insured with'], ['de' => 'Eine erziehungsberechtigte oder andere Person und ihre Versicherungsnummer.', 'en' => 'A legal guardian or another person, and their insurance number.'], 'identity', ['insurance'], ['number' => true] + ($format === null ? [] : ['format' => $format])],
            ['diet', 'choice', ['de' => 'Ernährung', 'en' => 'Diet'], ['de' => 'Für die Küche.', 'en' => 'For the kitchen.'], 'health', ['kitchen'], ['choices' => [
                ['de' => 'Keine Einschränkung', 'en' => 'No restrictions', 'means_none' => true],
                ['de' => 'Vegetarisch', 'en' => 'Vegetarian'],
                ['de' => 'Vegan', 'en' => 'Vegan'],
                ['de' => 'Kein Schweinefleisch', 'en' => 'No pork'],
                $other,
            ]], true],
            ['intolerances', 'choice', ['de' => 'Nahrungsmittel-Unverträglichkeiten', 'en' => 'Food intolerances'], ['de' => 'Wählen Sie „Keine“, wenn es keine gibt.', 'en' => 'Choose "None" if there are none.'], 'health', ['kitchen', 'medical'], ['choices' => self::NONE_OR_WHICH], true],
            ['allergies', 'choice', ['de' => 'Bekannte Allergien', 'en' => 'Known allergies'], ['de' => 'Auch Insektenstiche, Pollen, Medikamente.', 'en' => 'Also insect stings, pollen, medication.'], 'health', ['kitchen', 'medical'], ['choices' => self::NONE_OR_WHICH], true],
            // One free text instead of rows (package 02c); the list "Medication" shows it.
            ['medication', 'text', ['de' => 'Dauerhafte Medikation', 'en' => 'Permanent medication'], ['de' => 'Medikament, Dosis, Zeitpunkt und wer es gibt, z. B. „Asthmaspray, 2 Hübe, morgens, selbst“. Leer lassen, wenn keine.', 'en' => 'Medication, dose, time and who gives it, e.g. "asthma spray, 2 puffs, mornings, self". Leave empty if none.'], 'health', ['medication'], ['multiline' => true]],
            ['medical_needs', 'choice', ['de' => 'Besondere medizinische Bedürfnisse', 'en' => 'Special medical needs'], ['de' => 'Z. B. Epilepsie, Asthma, Diabetes.', 'en' => 'E.g. epilepsy, asthma, diabetes.'], 'health', ['medical'], ['choices' => self::NONE_OR_WHICH], true],
            // A choice of the years since the birth of the child, with its age then (package 02c).
            ['tetanus', 'year_since_birth', ['de' => 'Tetanus-Impfung', 'en' => 'Tetanus vaccination'], ['de' => 'Jahr der letzten Impfung, „Nein“ oder „Unbekannt“.', 'en' => 'Year of the last vaccination, "No" or "Unknown".'], 'health', ['medical'], ['choices' => ReadyChoices::besidesYears()], true],
            ['tbe', 'year_since_birth', ['de' => 'FSME-Impfung (Zecken)', 'en' => 'Tick-borne encephalitis vaccination'], ['de' => 'Jahr der letzten Impfung, „Nein“ oder „Unbekannt“.', 'en' => 'Year of the last vaccination, "No" or "Unknown".'], 'health', ['medical'], ['choices' => ReadyChoices::besidesYears()], true],
            // "No" does have something to report here: a child that cannot swim has to stand out.
            ['swimmer', 'choice', ['de' => 'Mein Kind kann schwimmen', 'en' => 'My child can swim'], ['de' => 'Wichtig für Ausflüge ans Wasser.', 'en' => 'Important for trips to the water.'], 'normal', ['emergency'], ['choices' => self::YES_NO], true],
            ['photos_internal', 'consent', ['de' => 'Fotos und Videos für interne Zwecke', 'en' => 'Photos and videos for internal use'], ['de' => 'Z. B. Fotoalbum für Teilnehmende und Erziehungsberechtigte.', 'en' => 'E.g. a photo album for participants and legal guardians.'], 'normal', [], null, true],
            ['photos_public', 'consent', ['de' => 'Veröffentlichung von Fotos', 'en' => 'Publishing photos'], ['de' => 'Auf der Website und in sozialen Medien.', 'en' => 'On the website and in social media.'], 'normal', [], null, true],
            // Carried over and prefilled next time (package 02c); before, a note "for this year only".
            ['notes', 'text', ['de' => 'Sonstige wichtige Informationen, die Sie uns mitteilen möchten', 'en' => 'Other important information you would like to tell us'], ['de' => 'Wird beim nächsten Mal wieder vorausgefüllt – bitte dann prüfen, ob es noch stimmt.', 'en' => 'Prefilled again next time – please check then whether it is still right.'], 'health', ['medical'], ['multiline' => true]],
        ];

        return array_map(function (array $f, int $i): array {
            $options = array_diff_key($f[6] ?? [], ['choices' => true]);

            return [
                'key' => $f[0], 'type' => $f[1], 'label' => Language::text($f[2]), 'help' => Language::text($f[3]), 'sensitivity' => $f[4], 'list_use' => $f[5],
                'options' => $options === [] ? null : $options, 'required' => $f[7] ?? false, 'sort' => ($i + 1) * 10,
            ] + (isset($f[6]['choices']) ? ['choices' => array_map(self::choice(...), $f[6]['choices'])] : []);
        }, $fields, array_keys($fields));
    }

    /** A choice with its label in the language of the installation. */
    private static function choice(mixed $choice): mixed
    {
        return is_array($choice) && is_string($choice['de'] ?? null) && is_string($choice['en'] ?? null)
            ? ['label' => Language::text(['de' => $choice['de'], 'en' => $choice['en']])] + array_diff_key($choice, ['de' => true, 'en' => true]) : $choice;
    }
}

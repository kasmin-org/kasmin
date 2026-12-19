<?php

namespace App\Support\Install;

use App\Models\Form;
use App\Support\Fields\ReadyChoices;
use App\Support\Language;
use App\Support\Settings;

/**
 * Default forms installed with "German/English defaults", in the language of the installation: safety sheet and general
 * information. Every field has a help text (H02).
 */
class FormDefaults
{
    /** Country-specific parts of the default form (SF04, SF12), by the time zone of the installation: the health insurances and the format of the number. */
    private const array COUNTRIES = [
        'Europe/Vienna' => ['AT', 'at_social_insurance'], 'Europe/Berlin' => ['DE', 'de_health_insurance'],
        'Europe/Zurich' => ['CH', 'ch_ahv'],
    ];

    /** "None" has nothing to report, "Yes" asks what it is (N11, 47). */
    private const array NONE_OR_WHICH = [
        ['de' => 'Keine', 'en' => 'None', 'means_none' => true],
        ['de' => 'Ja, und zwar:', 'en' => 'Yes, namely:', 'with_text' => true],
    ];

    private const array YES_NO = [['de' => 'Ja', 'en' => 'Yes'], ['de' => 'Nein', 'en' => 'No']];

    public function install(): void
    {
        [$country, $format] = self::COUNTRIES[Settings::get('timezone') ?? ''] ?? [null, null];
        $other = ['de' => 'Andere, und zwar:', 'en' => 'Other, namely:', 'with_text' => true];
        $this->create('safety_sheet', ['de' => 'Sicherheitsblatt', 'en' => 'Safety sheet'], [
            'de' => 'Diese Angaben brauchen wir, damit wir gut auf Ihr Kind aufpassen können. Sie sind vertraulich und nur für wenige Personen sichtbar.',
            'en' => 'We need this information to take good care of your child. It is confidential and visible only to a few people.',
        ], maxAge: 15, confirmEveryDays: 365, emergency: true, sort: 10, fields: [
            ['insurance_carrier', $country === null ? 'text' : 'choice', ['de' => 'Krankenversicherung', 'en' => 'Health insurance'], ['de' => 'Name der Krankenkasse oder Versicherung.', 'en' => 'Name of the health insurance.'], 'health', ['insurance'], $country === null ? null : ['choices' => [...ReadyChoices::insurances($country), $other]]],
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
        ]);

        $this->create('general_information', ['de' => 'Allgemeine Angaben', 'en' => 'General information'], [
            'de' => 'Nicht vertrauliche Angaben, die wir für Veranstaltungen brauchen.',
            'en' => 'Non-confidential information we need for events.',
        ], maxAge: null, confirmEveryDays: 365, emergency: false, sort: 20, fields: [
            ['tshirt_size', 'choice', ['de' => 'T-Shirt-Größe', 'en' => 'T-shirt size'], ['de' => 'Kinder wachsen – bitte jedes Jahr prüfen.', 'en' => 'Children grow – please check every year.'], 'normal', [], ['choices' => ['116', '128', '140', '152', '164', 'XS', 'S', 'M', 'L', 'XL', 'XXL']]],
            ['needs_new_tshirts', 'choice', ['de' => 'Ich brauche neue T-Shirts (keine vorhanden oder abgetragen)', 'en' => 'I need new T-shirts (I have none or they are worn out)'], ['de' => 'Damit wir genug bestellen.', 'en' => 'So we order enough.'], 'normal', [], ['choices' => ReadyChoices::yesNo()]],
        ]);
    }

    /**
     * @param  array{de: string, en: string}  $name
     * @param  array{de: string, en: string}  $description
     * @param  list<array{0: string, 1: string, 2: array{de: string, en: string}, 3: array{de: string, en: string}, 4: string, 5: list<string>, 6?: array<string, mixed>|null, 7?: bool}>  $fields  [key, type, label, help, sensitivity, list_use, options? with the choices, required?]
     */
    private function create(string $key, array $name, array $description, ?int $maxAge, ?int $confirmEveryDays, bool $emergency, int $sort, array $fields): void
    {
        if (Form::query()->where('key', $key)->exists()) {
            return;
        }
        // N4: the safety sheet contains health data, is asked for for events and reminded of, with its own mails.
        $form = Form::query()->create([
            'key' => $key, 'name' => Language::text($name), 'description' => Language::text($description), 'max_age' => $maxAge,
            'confirm_every_days' => $confirmEveryDays, 'family_emergency_contacts' => $emergency, 'sort' => $sort,
        ] + ($emergency ? ['health_data' => true, 'send_reminders' => true, 'track_missing' => true] + MailTemplateDefaults::safetySheetTemplates() : []));
        foreach ($fields as $i => $f) {
            $options = $f[6] ?? [];
            $settings = array_diff_key($options, ['choices' => true]);
            $form->fields()->create([
                'key' => $f[0], 'type' => $f[1], 'label' => Language::text($f[2]), 'help' => Language::text($f[3]), 'sensitivity' => $f[4], 'list_use' => $f[5],
                'options' => $settings === [] ? null : $settings, 'required' => $f[7] ?? false, 'sort' => ($i + 1) * 10,
            ] + (is_array($options['choices'] ?? null) ? ['choices' => array_map(self::choice(...), $options['choices'])] : []));
        }
    }

    /** A choice with its label in the language of the installation. */
    private static function choice(mixed $choice): mixed
    {
        return is_array($choice) && is_string($choice['de'] ?? null) && is_string($choice['en'] ?? null)
            ? ['label' => Language::text(['de' => $choice['de'], 'en' => $choice['en']])] + array_diff_key($choice, ['de' => true, 'en' => true]) : $choice;
    }
}

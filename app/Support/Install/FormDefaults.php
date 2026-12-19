<?php

namespace App\Support\Install;

use App\Models\Form;
use App\Support\Language;
use App\Support\Settings;

/**
 * Default forms installed with "German/English defaults", in the language of the installation: safety sheet and general
 * information. Every field has a help text (H02).
 */
class FormDefaults
{
    /** Country-specific parts of the default form (SF04, SF12), by the time zone of the installation. */
    private const array COUNTRIES = [
        'Europe/Vienna' => ['carriers_at', 'at_social_insurance'], 'Europe/Berlin' => ['carriers_de', 'de_health_insurance'],
        'Europe/Zurich' => ['carriers_ch', 'ch_ahv'],
    ];

    public function install(): void
    {
        [$carriers, $format] = self::COUNTRIES[Settings::get('timezone') ?? ''] ?? [null, null];
        $this->create('safety_sheet', ['de' => 'Sicherheitsblatt', 'en' => 'Safety sheet'], [
            'de' => 'Diese Angaben brauchen wir, damit wir gut auf Ihr Kind aufpassen können. Sie sind vertraulich und nur für wenige Personen sichtbar.',
            'en' => 'We need this information to take good care of your child. It is confidential and visible only to a few people.',
        ], maxAge: 15, confirmEveryDays: 365, emergency: true, sort: 10, fields: [
            ['insurance_carrier', $carriers === null ? 'text' : 'select', ['de' => 'Krankenversicherung', 'en' => 'Health insurance'], ['de' => 'Name der Krankenkasse oder Versicherung.', 'en' => 'Name of the health insurance.'], 'health', ['insurance'], $carriers === null ? null : ['list' => $carriers, 'other' => true]],
            ['insurance_number', 'text', ['de' => 'Versicherungsnummer des Kindes', 'en' => 'Insurance number of the child'], ['de' => 'Wird nur im Notfall für Ärztin oder Arzt bzw. Krankenhaus verwendet.', 'en' => 'Only used in an emergency for a doctor or hospital.'], 'identity', ['insurance'], $format === null ? null : ['format' => $format]],
            ['co_insured_with', 'person', ['de' => 'Mitversichert bei', 'en' => 'Co-insured with'], ['de' => 'Eine erziehungsberechtigte oder andere Person und ihre Versicherungsnummer.', 'en' => 'A legal guardian or another person, and their insurance number.'], 'identity', ['insurance'], ['number' => true] + ($format === null ? [] : ['format' => $format])],
            ['diet', 'select', ['de' => 'Ernährung', 'en' => 'Diet'], ['de' => 'Für die Küche.', 'en' => 'For the kitchen.'], 'health', ['kitchen'], ['choices' => [
                'none' => ['de' => 'Keine Einschränkung', 'en' => 'No restrictions'],
                'vegetarian' => ['de' => 'Vegetarisch', 'en' => 'Vegetarian'],
                'vegan' => ['de' => 'Vegan', 'en' => 'Vegan'],
                'no_pork' => ['de' => 'Kein Schweinefleisch', 'en' => 'No pork'],
                'other' => ['de' => 'Andere (bitte bei Unverträglichkeiten angeben)', 'en' => 'Other (please describe under intolerances)'],
            ]], true],
            ['intolerances', 'none_or_text', ['de' => 'Nahrungsmittel-Unverträglichkeiten', 'en' => 'Food intolerances'], ['de' => 'Wählen Sie „Keine“, wenn es keine gibt.', 'en' => 'Choose "None" if there are none.'], 'health', ['kitchen', 'medical'], null, true],
            ['allergies', 'none_or_text', ['de' => 'Bekannte Allergien', 'en' => 'Known allergies'], ['de' => 'Auch Insektenstiche, Pollen, Medikamente.', 'en' => 'Also insect stings, pollen, medication.'], 'health', ['kitchen', 'medical'], null, true],
            // One free text instead of rows (package 02c); the list "Medication" shows it.
            ['medication', 'textarea', ['de' => 'Dauerhafte Medikation', 'en' => 'Permanent medication'], ['de' => 'Medikament, Dosis, Zeitpunkt und wer es gibt, z. B. „Asthmaspray, 2 Hübe, morgens, selbst“. Leer lassen, wenn keine.', 'en' => 'Medication, dose, time and who gives it, e.g. "asthma spray, 2 puffs, mornings, self". Leave empty if none.'], 'health', ['medication']],
            ['medical_needs', 'none_or_text', ['de' => 'Besondere medizinische Bedürfnisse', 'en' => 'Special medical needs'], ['de' => 'Z. B. Epilepsie, Asthma, Diabetes.', 'en' => 'E.g. epilepsy, asthma, diabetes.'], 'health', ['medical'], null, true],
            // A choice of the years since the birth of the child, with its age then (package 02c).
            ['tetanus', 'year_since_birth', ['de' => 'Tetanus-Impfung', 'en' => 'Tetanus vaccination'], ['de' => 'Jahr der letzten Impfung, „nein“ oder „unbekannt“.', 'en' => 'Year of the last vaccination, "no" or "unknown".'], 'health', ['medical'], null, true],
            ['tbe', 'year_since_birth', ['de' => 'FSME-Impfung (Zecken)', 'en' => 'Tick-borne encephalitis vaccination'], ['de' => 'Jahr der letzten Impfung, „nein“ oder „unbekannt“.', 'en' => 'Year of the last vaccination, "no" or "unknown".'], 'health', ['medical'], null, true],
            ['swimmer', 'yes_no', ['de' => 'Mein Kind kann schwimmen', 'en' => 'My child can swim'], ['de' => 'Wichtig für Ausflüge ans Wasser.', 'en' => 'Important for trips to the water.'], 'normal', ['emergency'], null, true],
            ['photos_internal', 'consent', ['de' => 'Fotos und Videos für interne Zwecke', 'en' => 'Photos and videos for internal use'], ['de' => 'Z. B. Fotoalbum für Teilnehmende und Erziehungsberechtigte.', 'en' => 'E.g. a photo album for participants and legal guardians.'], 'normal', [], null, true],
            ['photos_public', 'consent', ['de' => 'Veröffentlichung von Fotos', 'en' => 'Publishing photos'], ['de' => 'Auf der Website und in sozialen Medien.', 'en' => 'On the website and in social media.'], 'normal', [], null, true],
            // Carried over and prefilled next time (package 02c); before, a note "for this year only".
            ['notes', 'textarea', ['de' => 'Sonstige wichtige Informationen, die Sie uns mitteilen möchten', 'en' => 'Other important information you would like to tell us'], ['de' => 'Wird beim nächsten Mal wieder vorausgefüllt – bitte dann prüfen, ob es noch stimmt.', 'en' => 'Prefilled again next time – please check then whether it is still right.'], 'health', ['medical']],
        ]);

        $this->create('general_information', ['de' => 'Allgemeine Angaben', 'en' => 'General information'], [
            'de' => 'Nicht vertrauliche Angaben, die wir für Veranstaltungen brauchen.',
            'en' => 'Non-confidential information we need for events.',
        ], maxAge: null, confirmEveryDays: 365, emergency: false, sort: 20, fields: [
            ['tshirt_size', 'select', ['de' => 'T-Shirt-Größe', 'en' => 'T-shirt size'], ['de' => 'Kinder wachsen – bitte jedes Jahr prüfen.', 'en' => 'Children grow – please check every year.'], 'normal', [], ['choices' => array_combine(
                ['116', '128', '140', '152', '164', 'XS', 'S', 'M', 'L', 'XL', 'XXL'],
                ['116', '128', '140', '152', '164', 'XS', 'S', 'M', 'L', 'XL', 'XXL'],
            )]],
            ['needs_new_tshirts', 'yes_no', ['de' => 'Ich brauche neue T-Shirts (keine vorhanden oder abgetragen)', 'en' => 'I need new T-shirts (I have none or they are worn out)'], ['de' => 'Damit wir genug bestellen.', 'en' => 'So we order enough.'], 'normal', []],
        ]);
    }

    /**
     * @param  array{de: string, en: string}  $name
     * @param  array{de: string, en: string}  $description
     * @param  list<array{0: string, 1: string, 2: array{de: string, en: string}, 3: array{de: string, en: string}, 4: string, 5: list<string>, 6?: array{choices?: array<string|int, string|array{de: string, en: string}>, ...}|null, 7?: bool}>  $fields  [key, type, label, help, sensitivity, list_use, options?, required?]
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
            $options = $f[6] ?? null;
            if (isset($options['choices'])) {
                $options['choices'] = array_map(fn (array|string $text): string => is_array($text) ? Language::text($text) : $text, $options['choices']);
            }
            $form->fields()->create([
                'key' => $f[0], 'type' => $f[1], 'label' => Language::text($f[2]), 'help' => Language::text($f[3]), 'sensitivity' => $f[4], 'list_use' => $f[5],
                'options' => $options, 'required' => $f[7] ?? false, 'sort' => ($i + 1) * 10,
            ]);
        }
    }
}

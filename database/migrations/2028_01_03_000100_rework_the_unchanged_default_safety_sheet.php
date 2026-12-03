<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Package 02c: the safety sheet (and the form "Emergency contact and health" of the template "Club without children") as
 * installed by Kasmin get the new questions – only where the form is still exactly as installed, in German or English and
 * for every country variant of the insurance questions. A form changed in any field (label, help text, type, choices,
 * order, a field added or removed …) stays as it is.
 *
 *   safety sheet                           new
 *   ─────────────────────────────────────  ─────────────────────────────────────────────────────────
 *   Severity of the allergy (choice)       removed; a given severity is added to the allergies text
 *   Permanent medication (rows)            one free text (list "Medication"); rows become lines
 *   Tetanus / TBE (year or no/unknown)     year since birth (same stored values)
 *   Other notes for this year              Other important information … (carried over); a note
 *                                          given before is not prefilled once its period is over
 *
 * Stored answers stay. The latest answers of every person are adapted in place (same version, same confirmation);
 * older versions keep the old form of the answers. Upgrade-only.
 */
return new class extends Migration
{
    private const array OLD_HELP_YEAR = ['de' => 'Jahr der letzten Impfung, „nein“ oder „unbekannt“.', 'en' => 'Year of the last vaccination, "no" or "unknown".'];

    private const array COUNTRIES = [[null, null], ['carriers_at', 'at_social_insurance'], ['carriers_de', 'de_health_insurance'], ['carriers_ch', 'ch_ahv']];

    public function up(): void
    {
        if (! Schema::hasTable('forms') || ! Schema::hasTable('form_fields') || ! Schema::hasTable('form_responses')) {
            return;
        }
        foreach (['safety_sheet' => 'safetySheet', 'emergency_health' => 'clubForm'] as $key => $spec) {
            $form = DB::table('forms')->where('key', $key)->first();
            if ($form === null) {
                continue;
            }
            $locale = $this->unchanged((int) $form->id, $spec);
            if ($locale !== null) {
                $this->rework($form, $locale);
            }
        }
    }

    /**
     * The fields of the safety sheet as installed up to 0.49 (FormDefaults), in one language and one country variant.
     *
     * @return list<array<string, mixed>>
     */
    public function safetySheet(string $l, ?string $carriers = null, ?string $format = null): array
    {
        $t = fn (string $de, string $en) => $l === 'de' ? $de : $en;
        $year = self::OLD_HELP_YEAR[$l];

        return [
            $this->field('insurance_carrier', $carriers === null ? 'text' : 'select', $t('Krankenversicherung', 'Health insurance'), $t('Name der Krankenkasse oder Versicherung.', 'Name of the health insurance.'), 'health', ['insurance'], $carriers === null ? null : ['list' => $carriers, 'other' => true]),
            $this->field('insurance_number', 'text', $t('Versicherungsnummer des Kindes', 'Insurance number of the child'), $t('Wird nur im Notfall für Ärztin oder Arzt bzw. Krankenhaus verwendet.', 'Only used in an emergency for a doctor or hospital.'), 'identity', ['insurance'], $format === null ? null : ['format' => $format]),
            $this->field('co_insured_with', 'person', $t('Mitversichert bei', 'Co-insured with'), $t('Eine erziehungsberechtigte oder andere Person und ihre Versicherungsnummer.', 'A legal guardian or another person, and their insurance number.'), 'identity', ['insurance'], ['number' => true] + ($format === null ? [] : ['format' => $format])),
            $this->field('diet', 'select', $t('Ernährung', 'Diet'), $t('Für die Küche.', 'For the kitchen.'), 'health', ['kitchen'], ['choices' => [
                'none' => $t('Keine Einschränkung', 'No restrictions'), 'vegetarian' => $t('Vegetarisch', 'Vegetarian'), 'vegan' => $t('Vegan', 'Vegan'),
                'no_pork' => $t('Kein Schweinefleisch', 'No pork'), 'other' => $t('Andere (bitte bei Unverträglichkeiten angeben)', 'Other (please describe under intolerances)'),
            ]], true),
            $this->field('intolerances', 'none_or_text', $t('Nahrungsmittel-Unverträglichkeiten', 'Food intolerances'), $t('Wählen Sie „Keine“, wenn es keine gibt.', 'Choose "None" if there are none.'), 'health', ['kitchen', 'medical'], null, true),
            $this->field('allergies', 'none_or_text', $t('Bekannte Allergien', 'Known allergies'), $t('Auch Insektenstiche, Pollen, Medikamente.', 'Also insect stings, pollen, medication.'), 'health', ['kitchen', 'medical'], null, true),
            $this->field('allergy_severity', 'select', $t('Schwere der Allergie', 'Severity of the allergy'), $t('Nur ausfüllen, wenn eine Allergie besteht.', 'Only if there is an allergy.'), 'health', ['medical'], ['choices' => [
                'mild' => $t('Leicht', 'Mild'), 'severe' => $t('Schwer', 'Severe'), 'emergency_kit' => $t('Notfallmedikament vorhanden', 'Emergency medication available'),
            ]]),
            $this->field('medication', 'repeater', $t('Dauerhafte Medikation', 'Permanent medication'), $t('Name, Dosis, Zeitpunkt und wer es gibt. Leer lassen, wenn keine.', 'Name, dose, time and who gives it. Leave empty if none.'), 'health', ['medical'], ['fields' => [
                'name' => $t('Medikament', 'Medication'), 'dose' => $t('Dosis', 'Dose'), 'time' => $t('Zeitpunkt', 'Time'), 'given_by' => $t('Wer gibt es', 'Given by'),
            ]]),
            $this->field('medical_needs', 'none_or_text', $t('Besondere medizinische Bedürfnisse', 'Special medical needs'), $t('Z. B. Epilepsie, Asthma, Diabetes.', 'E.g. epilepsy, asthma, diabetes.'), 'health', ['medical'], null, true),
            $this->field('tetanus', 'year_or_no', $t('Tetanus-Impfung', 'Tetanus vaccination'), $year, 'health', ['medical'], null, true),
            $this->field('tbe', 'year_or_no', $t('FSME-Impfung (Zecken)', 'Tick-borne encephalitis vaccination'), $year, 'health', ['medical'], null, true),
            $this->field('swimmer', 'yes_no', $t('Mein Kind kann schwimmen', 'My child can swim'), $t('Wichtig für Ausflüge ans Wasser.', 'Important for trips to the water.'), 'normal', ['emergency'], null, true),
            $this->field('photos_internal', 'consent', $t('Fotos und Videos für interne Zwecke', 'Photos and videos for internal use'), $t('Z. B. Fotoalbum für Teilnehmende und Erziehungsberechtigte.', 'E.g. a photo album for participants and legal guardians.'), 'normal', [], null, true),
            $this->field('photos_public', 'consent', $t('Veröffentlichung von Fotos', 'Publishing photos'), $t('Auf der Website und in sozialen Medien.', 'On the website and in social media.'), 'normal', [], null, true),
            $this->field('notes', 'textarea', $t('Sonstiges für dieses Jahr', 'Other notes for this year'), $t('Wird nicht ins nächste Jahr übernommen.', 'Not carried over to the next year.'), 'health', ['medical'], null, false, false),
        ];
    }

    /**
     * The fields of the form "Emergency contact and health" as installed up to 0.49 (ClubDefaults).
     *
     * @return list<array<string, mixed>>
     */
    public function clubForm(string $l): array
    {
        $t = fn (string $de, string $en) => $l === 'de' ? $de : $en;

        return [
            $this->field('insurance', 'text', $t('Krankenversicherung', 'Health insurance'), $t('Name der Krankenkasse oder Versicherung.', 'Name of the health insurance.'), 'health', ['insurance']),
            $this->field('insurance_number', 'text', $t('Versicherungsnummer', 'Insurance number'), $t('Wird nur im Notfall für Ärztin oder Arzt bzw. Krankenhaus verwendet.', 'Only used in an emergency for a doctor or hospital.'), 'identity', ['insurance']),
            $this->field('diet', 'select', $t('Ernährung', 'Diet'), $t('Für die Verpflegung bei Veranstaltungen.', 'For the meals at events.'), 'health', ['kitchen'], ['choices' => [
                'none' => $t('Keine Einschränkung', 'No restrictions'), 'vegetarian' => $t('Vegetarisch', 'Vegetarian'), 'vegan' => $t('Vegan', 'Vegan'),
                'other' => $t('Andere (bitte bei Unverträglichkeiten angeben)', 'Other (please describe under intolerances)'),
            ]], true),
            $this->field('intolerances', 'none_or_text', $t('Nahrungsmittel-Unverträglichkeiten', 'Food intolerances'), $t('Wählen Sie „Keine“, wenn es keine gibt.', 'Choose "None" if there are none.'), 'health', ['kitchen', 'medical'], null, true),
            $this->field('allergies', 'none_or_text', $t('Bekannte Allergien', 'Known allergies'), $t('Auch Insektenstiche, Pollen, Medikamente.', 'Also insect stings, pollen, medication.'), 'health', ['kitchen', 'medical'], null, true),
            $this->field('medication', 'repeater', $t('Dauerhafte Medikation', 'Permanent medication'), $t('Name, Dosis und Zeitpunkt. Leer lassen, wenn keine.', 'Name, dose and time. Leave empty if none.'), 'health', ['medical'], ['fields' => [
                'name' => $t('Medikament', 'Medication'), 'dose' => $t('Dosis', 'Dose'), 'time' => $t('Zeitpunkt', 'Time'),
            ]]),
            $this->field('medical_needs', 'none_or_text', $t('Besondere medizinische Bedürfnisse', 'Special medical needs'), $t('Z. B. Epilepsie, Asthma, Diabetes – was im Notfall wichtig ist.', 'E.g. epilepsy, asthma, diabetes – what matters in an emergency.'), 'health', ['medical'], null, true),
            $this->field('notes', 'textarea', $t('Sonstiges für dieses Jahr', 'Other notes for this year'), $t('Wird nicht ins nächste Jahr übernommen.', 'Not carried over to the next year.'), 'health', ['medical'], null, false, false),
        ];
    }

    /**
     * @param  list<string>  $lists
     * @param  array<string, mixed>|null  $options
     * @return array<string, mixed>
     */
    private function field(string $key, string $type, string $label, string $help, string $sensitivity, array $lists, ?array $options = null, bool $required = false, bool $carryOver = true): array
    {
        return ['key' => $key, 'type' => $type, 'label' => $label, 'help' => $help, 'sensitivity' => $sensitivity, 'list_use' => $lists, 'options' => $options, 'required' => $required, 'carry_over' => $carryOver];
    }

    /** The language in which the form is exactly as installed, or null when it was changed. */
    private function unchanged(int $formId, string $spec): ?string
    {
        $stored = DB::table('form_fields')->where('form_id', $formId)->orderBy('sort')->orderBy('id')->get();
        foreach (['de', 'en'] as $l) {
            $actual = $stored->map(fn (object $f) => [
                'key' => $f->key, 'type' => $f->type, 'label' => $this->text($f->label, $l), 'help' => $this->text($f->help, $l),
                'sensitivity' => $f->sensitivity, 'list_use' => json_decode((string) $f->list_use, true) ?? [], 'options' => $this->options($f->options, $l),
                'required' => (bool) $f->required, 'carry_over' => (bool) $f->carry_over,
            ])->all();
            foreach ($spec === 'safetySheet' ? self::COUNTRIES : [[null, null]] as [$carriers, $format]) {
                $expected = $spec === 'safetySheet' ? $this->safetySheet($l, $carriers, $format) : $this->clubForm($l);
                // == compares the keys of choices without their order (MySQL may sort the keys of JSON).
                if (count($actual) === count($expected) && $actual == $expected) {
                    return $l;
                }
            }
        }

        return null;
    }

    /** A stored text: one text (since 0.27) or – older – one per language. */
    private function text(mixed $raw, string $l): ?string
    {
        $decoded = $raw === null ? null : json_decode((string) $raw, true);

        return match (true) {
            is_array($decoded) => is_string($decoded[$l] ?? null) ? $decoded[$l] : null,
            is_string($decoded) => $decoded,
            default => $raw === null ? null : (string) $raw,
        };
    }

    /** @return array<string, mixed>|null */
    private function options(mixed $raw, string $l): ?array
    {
        $options = $raw === null ? null : json_decode((string) $raw, true);
        if (! is_array($options)) {
            return null;
        }
        foreach (['choices', 'fields'] as $part) {
            if (is_array($options[$part] ?? null)) {
                $options[$part] = array_map(fn ($text) => is_array($text) ? ($text[$l] ?? null) : $text, $options[$part]);
            }
        }
        // Saving the form in the form builder (e.g. only its confirmation period) writes empty options too – "choices": [],
        // "list": null, "other": false; they mean the same as none.
        $options = array_filter($options, fn ($value) => $value !== null && $value !== false && $value !== []);

        return $options === [] ? null : $options;
    }

    private function rework(stdClass $form, string $l): void
    {
        $t = fn (string $de, string $en) => (string) json_encode($l === 'de' ? $de : $en, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        /** @var Collection<string, stdClass> $fields */
        $fields = DB::table('form_fields')->where('form_id', $form->id)->get()->keyBy('key');
        $medication = $fields->get('medication');
        $notes = $fields->get('notes');
        if ($medication === null || $notes === null) {
            return; // cannot be: both are part of the unchanged form
        }
        $club = $form->key === 'emergency_health';
        $now = now();

        // The answers first: they need the texts of the old choices and columns.
        $this->answers($form, $fields, $l);

        DB::transaction(function () use ($form, $fields, $medication, $notes, $t, $club, $now) {
            if (($severity = $fields->get('allergy_severity')) !== null) {
                DB::table('form_fields')->where('id', $severity->id)->delete();
            }
            DB::table('form_fields')->where('id', $medication->id)->update(['type' => 'textarea', 'options' => null, 'list_use' => json_encode(['medication']), 'updated_at' => $now,
                'help' => $club ? $t('Medikament, Dosis und Zeitpunkt, z. B. „Asthmaspray, 2 Hübe, morgens“. Leer lassen, wenn keine.', 'Medication, dose and time, e.g. "asthma spray, 2 puffs, mornings". Leave empty if none.')
                    : $t('Medikament, Dosis, Zeitpunkt und wer es gibt, z. B. „Asthmaspray, 2 Hübe, morgens, selbst“. Leer lassen, wenn keine.', 'Medication, dose, time and who gives it, e.g. "asthma spray, 2 puffs, mornings, self". Leave empty if none.'),
            ]);
            foreach (['tetanus', 'tbe'] as $key) {
                if (($vaccination = $fields->get($key)) !== null) {
                    DB::table('form_fields')->where('id', $vaccination->id)->update(['type' => 'year_since_birth', 'updated_at' => $now]);
                }
            }
            DB::table('form_fields')->where('id', $notes->id)->update(['carry_over' => true, 'updated_at' => $now,
                'label' => $t('Sonstige wichtige Informationen, die Sie uns mitteilen möchten', 'Other important information you would like to tell us'),
                'help' => $t('Wird beim nächsten Mal wieder vorausgefüllt – bitte dann prüfen, ob es noch stimmt.', 'Prefilled again next time – please check then whether it is still right.'),
            ]);
            DB::table('forms')->where('id', $form->id)->update(['version' => (int) $form->version + 1, 'updated_at' => $now]);
        });
    }

    /**
     * Adapts the latest answers of every person: medication rows become lines of text, a severity is added to the
     * allergies, a note "for this year" is marked as such (not prefilled once its period is over).
     *
     * @param  Collection<string, stdClass>  $fields
     */
    private function answers(stdClass $form, Collection $fields, string $l): void
    {
        $labels = (array) ($this->options($fields->get('medication')?->options, $l)['fields'] ?? []);
        $field = $fields->get('allergy_severity');
        $severity = $field !== null ? [$this->text($field->label, $l), (array) ($this->options($field->options, $l)['choices'] ?? [])] : null;
        $latest = DB::table('form_responses')->where('form_id', $form->id)->groupBy('person_id')->selectRaw('max(id) as id')->pluck('id')->map(fn ($id) => (int) $id)->sort()->values();
        foreach ($latest->chunk(200) as $ids) {
            foreach (DB::table('form_responses')->whereIn('id', $ids->all())->orderBy('id')->get(['id', 'values']) as $response) {
                // Encrypted at rest as the model does it (cast encrypted:array); never logged.
                try {
                    $values = json_decode(Crypt::decryptString((string) $response->values), true);
                } catch (DecryptException) {
                    continue; // encrypted with another key: left as it is
                }
                if (! is_array($values)) {
                    continue;
                }
                $changed = false;
                if (is_array($values['medication'] ?? null)) {
                    $values['medication'] = $this->medicationText($values['medication'], $labels);
                    $changed = true;
                    if ($values['medication'] === '') {
                        unset($values['medication']);
                    }
                }
                if ($severity !== null && is_string($values['allergy_severity'] ?? null) && is_string($values['allergies'] ?? null) && ! in_array(trim($values['allergies']), ['', ':none'], true)) {
                    $line = $severity[0].': '.($severity[1][$values['allergy_severity']] ?? $values['allergy_severity']);
                    if (! str_ends_with(rtrim($values['allergies']), $line)) { // not twice if the update runs again
                        $values['allergies'] = rtrim($values['allergies'])."\n".$line;
                        $changed = true;
                    }
                }
                // Given as a note "for this year only": not prefilled once the period of this answer is over.
                if (is_string($values['notes'] ?? null) && trim($values['notes']) !== '' && ! isset($values[':year_only'])) {
                    $values[':year_only'] = ['notes'];
                    $changed = true;
                }
                if ($changed) {
                    DB::table('form_responses')->where('id', $response->id)->update(['values' => Crypt::encryptString((string) json_encode($values))]);
                }
            }
        }
    }

    /**
     * Rows such as {name: Inhaler, dose: 2 puffs, time: mornings} become "Inhaler, Dose: 2 puffs, Time: mornings", one row
     * per line.
     *
     * @param  array<mixed>  $rows
     * @param  array<array-key, mixed>  $labels
     */
    private function medicationText(array $rows, array $labels): string
    {
        $lines = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $parts = [];
            foreach ($row as $key => $value) {
                $value = is_scalar($value) ? trim((string) $value) : '';
                if ($value !== '') {
                    $parts[] = $key === 'name' ? $value : (is_string($labels[$key] ?? null) ? $labels[$key] : (string) $key).': '.$value;
                }
            }
            if ($parts !== []) {
                $lines[] = implode(', ', $parts);
            }
        }

        return implode("\n", $lines);
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * A label only once per form (0.34, R14). Forms of earlier versions may have two fields with the same label: they are not
 * renamed, the update reports them as a system notification (and the system status lists them until they are changed).
 * Labels count as the same without regard to case and spaces. Upgrade-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('form_fields') || ! Schema::hasTable('forms') || ! Schema::hasTable('system_notifications')) {
            return;
        }
        $forms = [];
        foreach (DB::table('form_fields')->orderBy('form_id')->orderBy('sort')->orderBy('id')->get(['form_id', 'label']) as $field) {
            $label = is_string($field->label) ? $field->label : '';
            $decoded = json_decode($label, true); // texts of versions before one language per installation
            $label = is_array($decoded) ? (string) (reset($decoded) ?: '') : $label;
            $key = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $label)));
            if ($key !== '') {
                $forms[(int) $field->form_id][$key] = ($forms[(int) $field->form_id][$key] ?? 0) + 1;
            }
        }
        $double = array_keys(array_filter($forms, fn (array $labels) => max($labels) > 1));
        if ($double === []) {
            return;
        }
        $names = DB::table('forms')->whereIn('id', $double)->orderBy('id')->pluck('name')->map(function ($name) {
            $decoded = is_string($name) ? json_decode($name, true) : null;

            return is_array($decoded) ? (string) (reset($decoded) ?: '') : (string) $name;
        })->implode(', ');
        DB::table('system_notifications')->updateOrInsert(['key' => 'form_duplicate_labels'], [
            'level' => 'warning', 'url' => '/admin/forms', 'resolved_at' => null,
            'title' => json_encode(['de' => 'Formulare mit doppelten Bezeichnungen', 'en' => 'Forms with the same label twice'], JSON_UNESCAPED_UNICODE),
            'message' => json_encode([
                'de' => 'Diese Formulare haben zwei Felder mit derselben Bezeichnung, aus der Zeit, bevor Kasmin jede Bezeichnung nur einmal erlaubte: '.$names.'. Listen, Exporte und Mail-Platzhalter können solche Felder nicht unterscheiden. Bitte den Feldern unterschiedliche Bezeichnungen geben; umbenannt wurde nichts.',
                'en' => 'These forms have two fields with the same label, from before Kasmin allowed each label only once: '.$names.'. Lists, exports and mail placeholders cannot tell such fields apart. Please give the fields different labels; nothing was renamed.',
            ], JSON_UNESCAPED_UNICODE),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
};

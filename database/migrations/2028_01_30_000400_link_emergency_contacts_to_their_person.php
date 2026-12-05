<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Review 0.44, 8B (package 09): an emergency contact made from a person – the other legal guardian, when a child got exactly
 * one legal guardian (2027_10_10_000100) – stays linked to that person (emergency_contacts.from_person_id). Anonymising the
 * person removes it at the child, and the copy of the data of the person shows it.
 *
 * Existing contacts are linked where the person is clear: a former legal guardian of the child with exactly the name of the
 * contact (what the change to one legal guardian made), otherwise exactly one person with the e-mail address and the name of
 * the contact. Anonymised people are never linked. Upgrade-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('emergency_contacts') || ! Schema::hasTable('people')) {
            return;
        }
        if (! Schema::hasColumn('emergency_contacts', 'from_person_id')) {
            Schema::table('emergency_contacts', function (Blueprint $table) {
                $table->foreignId('from_person_id')->nullable()->constrained('people')->nullOnDelete();
            });
        }
        $text = function (object $row, string $key): string {
            $values = (array) $row;

            return isset($values[$key]) && is_scalar($values[$key]) ? trim((string) $values[$key]) : '';
        };
        $named = fn (object $p, string $wanted): bool => mb_strtolower(trim($text($p, 'first_name').' '.$text($p, 'last_name'))) === $wanted;
        DB::table('emergency_contacts')->whereNull('from_person_id')->orderBy('id')->chunkById(500, function ($contacts) use ($text, $named) {
            foreach ($contacts as $contact) {
                $wanted = mb_strtolower($text($contact, 'name'));
                $email = mb_strtolower($text($contact, 'email'));
                $child = (int) $text($contact, 'person_id');
                $found = [];
                if (Schema::hasTable('guardianships')) {
                    $former = DB::table('guardianships')->where('child_id', $child)->pluck('guardian_id');
                    foreach (DB::table('people')->whereIn('id', $former)->whereNull('anonymised_at')->get(['id', 'first_name', 'last_name']) as $p) {
                        if ($named($p, $wanted)) {
                            $found[] = (int) $text($p, 'id');
                        }
                    }
                }
                if ($found === [] && $email !== '' && Schema::hasTable('contact_points')) {
                    $owners = DB::table('contact_points')->where('type', 'email')->where('value', $email)->pluck('person_id');
                    foreach (DB::table('people')->whereIn('id', $owners)->whereNull('anonymised_at')->get(['id', 'first_name', 'last_name']) as $p) {
                        if ($named($p, $wanted)) {
                            $found[] = (int) $text($p, 'id');
                        }
                    }
                }
                $found = array_values(array_unique($found));
                if (count($found) === 1 && $found[0] !== $child) {
                    DB::table('emergency_contacts')->where('id', $text($contact, 'id'))->update(['from_person_id' => $found[0]]);
                }
            }
        });
    }
};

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
        $name = fn (object $p): string => mb_strtolower(trim($p->first_name.' '.$p->last_name));
        DB::table('emergency_contacts')->whereNull('from_person_id')->orderBy('id')->chunkById(500, function ($contacts) use ($name) {
            foreach ($contacts as $contact) {
                $wanted = mb_strtolower(trim((string) $contact->name));
                $found = [];
                if (Schema::hasTable('guardianships')) {
                    $former = DB::table('guardianships')->where('child_id', $contact->person_id)->pluck('guardian_id');
                    $found = DB::table('people')->whereIn('id', $former)->whereNull('anonymised_at')->get(['id', 'first_name', 'last_name'])
                        ->filter(fn (object $p) => $name($p) === $wanted)->pluck('id')->all();
                }
                if ($found === [] && is_string($contact->email) && $contact->email !== '' && Schema::hasTable('contact_points')) {
                    $owners = DB::table('contact_points')->where('type', 'email')->where('value', mb_strtolower($contact->email))->pluck('person_id');
                    $found = DB::table('people')->whereIn('id', $owners)->whereNull('anonymised_at')->get(['id', 'first_name', 'last_name'])
                        ->filter(fn (object $p) => $name($p) === $wanted)->pluck('id')->all();
                }
                $found = array_values(array_unique(array_map(intval(...), $found)));
                if (count($found) === 1 && $found[0] !== (int) $contact->person_id) {
                    DB::table('emergency_contacts')->where('id', $contact->id)->update(['from_person_id' => $found[0]]);
                }
            }
        });
    }
};

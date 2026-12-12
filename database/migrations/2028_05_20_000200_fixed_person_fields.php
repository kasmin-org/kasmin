<?php

use App\Support\People\CoreFields;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * N7 (204A): the fixed fields of a person (first and last name, date of birth, gender, e-mail address, mobile number, address,
 * country) as rows of person_fields of the type "core", so that the page of the fields shows them with the own fields in one
 * order. They come first, in the order the person form had; the own fields keep their order behind them. Everything as before:
 * shown in the administration and the portal, only the names required, the standard names (empty "name"). A second run
 * changes nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('person_fields')) {
            return;
        }
        $existing = DB::table('person_fields')->where('type', CoreFields::TYPE)->pluck('key')->all();
        if (count($existing) === count(CoreFields::KEYS)) {
            return;
        }
        if ($existing === []) {
            // The own fields behind the fixed ones (in two steps: no subtraction of an unsigned column, no empty UPDATE).
            if (DB::table('person_fields')->exists()) {
                DB::table('person_fields')->where('type', '!=', CoreFields::TYPE)->increment('sort', 100);
            }
        }
        $now = now();
        foreach (CoreFields::KEYS as $i => $key) {
            if (in_array(CoreFields::PREFIX.$key, $existing, true)) {
                continue;
            }
            DB::table('person_fields')->insert(CoreFields::defaults($key, $i) + ['created_at' => $now, 'updated_at' => $now]);
        }
    }
};

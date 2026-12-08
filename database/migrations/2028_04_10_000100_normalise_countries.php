<?php

use App\Support\Countries;
use App\Support\System\UpgradeReport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * N3: the country of an address is a valid ISO 3166-1 alpha-2 code from now on. Stored values are trimmed and written in
 * capitals ("at " becomes "AT"), empty ones become null. A value that is no valid code is not deleted – only the
 * organisation knows what was meant – but reported (count and the first people) in the report of the update; the person
 * page shows it until somebody chooses the right country. In PHP, not in SQL: MariaDB and MySQL compare "at" and "AT" as
 * the same text.
 */
return new class extends Migration
{
    private const int CHUNK = 500;

    public function up(): void
    {
        if (! Schema::hasTable('people') || ! Schema::hasColumn('people', 'country')) {
            return;
        }
        $changed = 0;
        $invalid = [];
        DB::table('people')->whereNotNull('country')->select(['id', 'first_name', 'last_name', 'country'])->orderBy('id')
            ->chunkById(self::CHUNK, function ($rows) use (&$changed, &$invalid): void {
                foreach ($rows as $row) {
                    $code = Countries::normalise($row->country);
                    if ($code !== null && ! Countries::valid($code)) {
                        $name = implode(' ', array_filter([$row->first_name, $row->last_name], is_string(...)));
                        $invalid[] = $name.' (#'.(is_numeric($row->id) ? (int) $row->id : 0).'): '.$code;
                    }
                    if ($code !== $row->country) {
                        DB::table('people')->where('id', $row->id)->update(['country' => $code]);
                        $changed++;
                    }
                }
            });
        if ($changed > 0) {
            UpgradeReport::add('countries_normalised', ['count' => $changed]);
        }
        if ($invalid !== []) {
            UpgradeReport::add('countries_invalid', ['count' => count($invalid), 'people' => implode(', ', array_slice($invalid, 0, 20)).(count($invalid) > 20 ? ' …' : '')]);
        }
    }
};

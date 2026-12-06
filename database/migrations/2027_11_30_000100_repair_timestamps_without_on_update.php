<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * 0.46.2: MariaDB before 10.10 (and any server where explicit_defaults_for_timestamp is off) gives the first NOT NULL
 * TIMESTAMP column of a new table DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, although the migration defines it
 * without a default. Every later update of the row then set the column to "now": a place on the waiting list moved to
 * the end when anything of the participation changed, a login link or code expired when it was used. Since 0.46.2 every
 * connection sets explicit_defaults_for_timestamp = 1 (config/database.php); this migration restores the intended
 * definition of the eight columns that were created with the old behaviour. It only changes a column that still carries
 * a default or an ON UPDATE clause (information_schema), so it does nothing on healthy servers, on SQLite and for tables
 * that a newer version removed.
 */
return new class extends Migration
{
    /** table => column: the first NOT NULL TIMESTAMP without a default of its table. */
    private const array COLUMNS = [
        'participations' => 'registered_at',
        'login_tokens' => 'expires_at',
        'sign_ups' => 'expires_at',
        'email_changes' => 'expires_at',
        'guest_invitations' => 'expires_at',
        'public_submissions' => 'expires_at',
        'automation_approval_tokens' => 'expires_at',
        'invoice_reminders' => 'sent_at',
    ];

    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return; // SQLite has neither ON UPDATE nor implicit defaults
        }
        // Also when the connection was opened with an older configuration (cached config of the version before).
        DB::statement('set session explicit_defaults_for_timestamp = 1');
        foreach (self::COLUMNS as $table => $column) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $info = DB::selectOne(
                'select DATA_TYPE as type, IS_NULLABLE as nullable, COLUMN_DEFAULT as preset, EXTRA as extra from information_schema.COLUMNS where TABLE_SCHEMA = database() and TABLE_NAME = ? and COLUMN_NAME = ?',
                [DB::getTablePrefix().$table, $column], // 96A: the name in the database, with the prefix of the tables
            );
            if ($info === null || strtolower((string) $info->type) !== 'timestamp') {
                continue;
            }
            $nullable = strtoupper((string) $info->nullable) === 'YES';
            // MariaDB reports the default NULL of a nullable column as the text NULL; MySQL as SQL NULL.
            $default = $info->preset === null || strtoupper((string) $info->preset) === 'NULL' ? null : (string) $info->preset;
            $onUpdate = stripos((string) $info->extra, 'on update') !== false;
            if ($default === null && ! $onUpdate) {
                continue; // as the migration defined it
            }
            DB::statement('alter table '.DB::getQueryGrammar()->wrapTable($table).' modify `'.$column.'` timestamp '.($nullable ? 'null' : 'not null'));
        }
    }
};

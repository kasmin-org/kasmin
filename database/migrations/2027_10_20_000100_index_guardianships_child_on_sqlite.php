<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Review after 0.44: every child has one legal guardian, and Kasmin looks it up by the child (guardianships.child_id: the
 * family keys, who pays, the portal, the lists), the emergency contacts and the contact data by the person. MariaDB and MySQL
 * index these foreign keys by themselves, SQLite (the default of the Docker image) does not: each lookup read the whole
 * table (2,000 children: the list of emergency contacts spent 2.4 s in the database instead of 0.9 s). The same as
 * 2027_09_20_000100 for these columns; on MariaDB and MySQL nothing changes.
 */
return new class extends Migration
{
    private const array COLUMNS = [
        'guardianships' => ['child_id'],
        'emergency_contacts' => ['person_id'],
        'contact_points' => ['person_id'],
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return; // MariaDB and MySQL have these indexes with their foreign keys
        }
        foreach (self::COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($columns as $column) {
                if (Schema::hasColumn($table, $column) && ! Schema::hasIndex($table, [$column])) {
                    Schema::table($table, fn (Blueprint $t) => $t->index($column));
                }
            }
        }
    }
};

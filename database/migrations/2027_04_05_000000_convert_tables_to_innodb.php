<?php

use App\Support\System\DatabaseEngine;
use Illuminate\Database\Migrations\Migration;

/**
 * 0.34 (R26): MariaDB and MySQL create every new table with InnoDB (config/database.php). The tables of an installation
 * that are still MyISAM (an old default of the server, a dump restored with ENGINE=MyISAM) are converted first: the new
 * tables of this version have foreign keys to them (people, groups, roles, events), which InnoDB refuses towards a MyISAM
 * table – the upgrade would stop half way, and the button on the system page cannot be reached while an upgrade is
 * pending. The upgrade makes a backup before it runs the migrations. SQLite has no engines: nothing to do. A server without
 * InnoDB is refused by the installers; here the migration then stops with the message of the database.
 */
return new class extends Migration
{
    public function up(): void
    {
        $engine = app(DatabaseEngine::class);
        if ($engine->applies() && ($engine->tablesNotInnoDb() ?? []) !== []) {
            $engine->convert();
        }
    }
};

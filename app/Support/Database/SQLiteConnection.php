<?php

namespace App\Support\Database;

use Illuminate\Database\SQLiteConnection as Base;

/** The SQLite connection of Laravel with points in time in UTC (BindsTimesInUtc). */
class SQLiteConnection extends Base
{
    use BindsTimesInUtc;
}

<?php

namespace App\Support\Database;

use Illuminate\Database\MySqlConnection as Base;

/** The MySql connection of Laravel with points in time in UTC (BindsTimesInUtc). */
class MySqlConnection extends Base
{
    use BindsTimesInUtc;
}

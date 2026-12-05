<?php

namespace App\Support\Database;

use Illuminate\Database\MariaDbConnection as Base;

/** The MariaDb connection of Laravel with points in time in UTC (BindsTimesInUtc). */
class MariaDbConnection extends Base
{
    use BindsTimesInUtc;
}

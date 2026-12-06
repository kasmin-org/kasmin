<?php

namespace App\Models;

use App\Models\Concerns\StoresTimesInUtc;
use Illuminate\Database\Eloquent\Model;

/**
 * The parent of every model of Kasmin: points in time are stored in UTC and read in the time zone of the installation
 * (package 11, see StoresTimesInUtc).
 */
abstract class BaseModel extends Model
{
    use StoresTimesInUtc;
}

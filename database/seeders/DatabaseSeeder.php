<?php

namespace Database\Seeders;

use App\Support\Install\BaseContent;
use Illuminate\Database\Seeder;

/**
 * What every installation has from the start (chart of accounts, fixed fields …), without organisation and people – the state the
 * tests begin with (TestCase). Installations use the installer, demo data comes from `php artisan kasmin:demo`.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        BaseContent::install();
    }
}

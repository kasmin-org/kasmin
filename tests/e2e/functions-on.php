<?php

use App\Support\Accounting\Accounting;
use App\Support\Mail\Letters;
use App\Support\Mail\Newsletter;
use App\Support\Settings;
use App\Support\Webhooks\Webhooks;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;

// Used by the CI GUI job (run in the folder of Kasmin): switches on what a new installation has switched off, so that the
// browser tests open these pages too.
require getcwd().'/vendor/autoload.php';
/** @var Application $app */
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

foreach (['use_accounting', 'use_cost_centers', 'use_funds', Accounting::BUDGETS, Accounting::EXPENSES, Accounting::BALANCE_SHEET, Letters::SETTING, Newsletter::ENABLED, Webhooks::SETTING] as $function) {
    Settings::set($function, '1');
}

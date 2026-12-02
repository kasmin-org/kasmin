<?php

use App\Support\System\Cron;
use Illuminate\Support\Facades\Schedule;

// Runs via cron ("php artisan schedule:run", every 5 minutes or every minute; the Docker container every minute) or the web
// cron hook (GET /system/cron, which calls Cron directly). 0.48 (review 0.45 / 1A, 13B): one entry – Kasmin's own runner runs
// every task of the cron job (App\Support\System\CronTasks) within one shared time budget per call, in turns, and measures
// once a day how long the hoster lets a call run (CronBudget). The order, the locks and the rhythm of each task: CronTasks.
Schedule::call(fn () => app(Cron::class)->run())->everyMinute()->name('kasmin-cron');

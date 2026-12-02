<?php

use App\Support\System\AutoUpdate;
use App\Support\System\DueOnce;
use App\Support\System\Releases;
use App\Support\System\SystemStatus;
use Illuminate\Support\Facades\Schedule;

// Runs via cron ("php artisan schedule:run", every 5 minutes) or the web cron hook (GET /system/cron).
// withoutOverlapping() with a time (minutes): if the hoster stops a web cron call in the middle, nobody removes the lock of
// the task that was running – without a time it would skip the task for 24 hours (mails, imports). The tasks of every call
// keep to 20 seconds (TimeBudget): their lock ends after 10 minutes; the others after an hour (review after 0.45).
// First: an automatic update that still has to be finished must not meet commands that need the new database.
// 0.47.2: GitHub is asked for new releases once a day, a few minutes before the time of the automatic update (a failure once
// more that day; never while its limit is reached; Releases::check()). Before the automatic update, which reads its list.
Schedule::call(fn () => app(Releases::class)->check())->everyMinute()->name('kasmin-release-check');
Schedule::call(fn () => app(AutoUpdate::class)->tick())->everyMinute()->name('kasmin-auto-update')->withoutOverlapping(60);
Schedule::command('kasmin:mail:send')->everyMinute()->withoutOverlapping(10);
Schedule::command('kasmin:mail:fetch')->everyMinute()->when(fn () => DueOnce::minutes('kasmin:mail:fetch', 5))->withoutOverlapping(60);
Schedule::command('kasmin:notifications:digest')->everyMinute()->when(fn () => DueOnce::day('kasmin:notifications:digest', (string) config('kasmin.digest_time', '07:00')));
Schedule::call(fn () => SystemStatus::heartbeat())->everyMinute()->name('kasmin-heartbeat');
Schedule::command('kasmin:system:check')->everyMinute()->when(fn () => DueOnce::hour('kasmin:system:check'));
Schedule::command('kasmin:backup')->everyMinute()->when(fn () => DueOnce::day('kasmin:backup', '02:30'))->withoutOverlapping();
Schedule::command('kasmin:groups:update')->everyMinute()->when(fn () => DueOnce::hour('kasmin:groups:update'))->withoutOverlapping(60);
Schedule::command('kasmin:events:status')->everyMinute()->withoutOverlapping(60);
Schedule::command('kasmin:book-documents')->everyMinute()->when(fn () => DueOnce::day('kasmin:book-documents', '03:15'))->withoutOverlapping();
Schedule::command('kasmin:automations:run')->everyMinute()->when(fn () => DueOnce::hour('kasmin:automations:run'))->withoutOverlapping(60);
Schedule::command('kasmin:webhooks:deliver')->everyMinute()->withoutOverlapping(60);
// 0.45: imports and numbers that did not finish in their request go on in blocks.
Schedule::command('kasmin:continue')->everyMinute()->withoutOverlapping(10);
Schedule::command('kasmin:privacy:retention')->everyMinute()->when(fn () => DueOnce::day('kasmin:privacy:retention', '03:30'));
Schedule::command('kasmin:accounting:retention')->everyMinute()->when(fn () => DueOnce::day('kasmin:accounting:retention', '03:40'))->withoutOverlapping();
Schedule::command('kasmin:person-fields:remind')->everyMinute()->when(fn () => DueOnce::day('kasmin:person-fields:remind', '06:45'));

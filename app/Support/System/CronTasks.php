<?php

namespace App\Support\System;

use App\Support\Places\PlaceUpdate;

/**
 * Every task of the cron job (0.48; before in routes/console.php as events of Laravel's scheduler). docs/installation/cron.md
 * lists them with their purpose and rhythm – a test makes sure that every one is named there.
 *
 * The locks: the tasks of every call keep to the shared time budget of the call (at most 5 minutes): their lock ends after 10
 * minutes; the others after an hour, the nightly backup and booking after a day (if the hoster stops a
 * call in the middle, nobody removes the lock of the task that was running).
 */
final class CronTasks
{
    /** @return list<CronTask> */
    public static function all(): array
    {
        return [
            // 0.47.2: GitHub is asked for new releases once a day, a few minutes before the time of the automatic update.
            new CronTask('kasmin-release-check', fn () => app(Releases::class)->check(), first: true),
            new CronTask('kasmin-auto-update', fn () => app(AutoUpdate::class)->tick(), lockMinutes: 60, first: true),
            new CronTask('kasmin:mail:send', lockMinutes: 10),
            new CronTask('kasmin:mail:fetch', due: fn () => DueOnce::minutes('kasmin:mail:fetch', 5), lockMinutes: 60),
            new CronTask('kasmin:mail:check', due: fn () => DueOnce::hour('kasmin:mail:check'), lockMinutes: 60),
            new CronTask('kasmin:notifications:digest', due: fn () => DueOnce::day('kasmin:notifications:digest', (string) config('kasmin.digest_time', '07:00'))),
            new CronTask('kasmin:system:check', due: fn () => DueOnce::hour('kasmin:system:check')),
            new CronTask('kasmin:backup', due: fn () => DueOnce::day('kasmin:backup', '02:30'), lockMinutes: 1440),
            new CronTask('kasmin:groups:update', due: fn () => DueOnce::hour('kasmin:groups:update'), lockMinutes: 60),
            new CronTask('kasmin:events:status', lockMinutes: 60),
            new CronTask('kasmin:book-documents', due: fn () => DueOnce::day('kasmin:book-documents', '03:15'), lockMinutes: 1440),
            new CronTask('kasmin:automations:run', due: fn () => DueOnce::hour('kasmin:automations:run'), lockMinutes: 60),
            new CronTask('kasmin:webhooks:deliver', lockMinutes: 60),
            // 0.45: imports, numbers and letters PDFs that did not finish in their request go on in blocks.
            new CronTask('kasmin:continue', lockMinutes: 10),
            new CronTask('kasmin:privacy:retention', due: fn () => DueOnce::day('kasmin:privacy:retention', '03:30')),
            new CronTask('kasmin:accounting:retention', due: fn () => DueOnce::day('kasmin:accounting:retention', '03:40'), lockMinutes: 1440),
            // The address list of Cloudflare (daily, after a failure again an hour later) and the nightly check of the proxy setting.
            new CronTask('kasmin:proxy:check', due: fn () => DueOnce::hour('kasmin:proxy:check'), lockMinutes: 60),
            // The official lists of postal codes and places: each every 30 days, one per call.
            new CronTask('kasmin:places:update', due: fn () => PlaceUpdate::due() !== null && DueOnce::hour('kasmin:places:update'), lockMinutes: 60),
        ];
    }

    public static function find(string $name): ?CronTask
    {
        foreach (self::all() as $task) {
            if ($task->name === $name) {
                return $task;
            }
        }

        return null;
    }
}

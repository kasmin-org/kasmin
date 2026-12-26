<?php

namespace Tests\Feature\System;

use App\Models\OutgoingMail;
use App\Models\Person;
use App\Models\Role;
use App\Models\SystemNotification;
use App\Support\Install\Defaults;
use App\Support\System\SystemNotifications;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Two requests that open the first page of a new installation at the same moment raise the same notification. */
class SystemNotificationRaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_same_notification_raised_twice_at_once_is_kept_and_mailed_once(): void
    {
        app(Defaults::class)->install('en');
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        self::loginAddress($admin->id, 'admin@example.org');

        $raise = fn (): SystemNotification => app(SystemNotifications::class)->raise('race_test', 'warning', ['de' => 'Titel', 'en' => 'Title'], ['de' => 'Text', 'en' => 'Text']);
        // The other request is faster: it has raised the notification after this one looked and before it stores its own.
        $other = false;
        DB::listen(function (QueryExecuted $query) use (&$other, $raise): void {
            if (! $other && str_starts_with($query->sql, 'select') && $query->bindings === ['race_test']) {
                $other = true;
                $raise();
            }
        });

        $notification = $raise();
        $this->assertTrue($other);
        $this->assertSame([$notification->id], SystemNotification::query()->where('key', 'race_test')->pluck('id')->all());
        $this->assertSame(1, OutgoingMail::query()->where('to_address', 'admin@example.org')->where('subject', 'Kasmin: Title')->count());

        // Resolved and raised again: it is new for everybody and mailed once more.
        app(SystemNotifications::class)->resolve('race_test');
        $raise();
        $raise();
        $this->assertSame(2, OutgoingMail::query()->where('subject', 'Kasmin: Title')->count());
    }
}

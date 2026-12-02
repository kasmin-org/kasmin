<?php

namespace Tests\Feature\System;

use App\Filament\Pages\GlobalSettingsPage;
use App\Livewire\SystemUpdate;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\Settings;
use App\Support\System\AutoUpdate;
use App\Support\System\CronTasks;
use App\Support\System\Releases;
use App\Support\System\SystemNotifications;
use App\Support\System\SystemStatus;
use App\Support\System\Updater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

/**
 * 0.47.1 (confirmed design after review 0.46.2 / 9B): an installation asks GitHub sparingly – also after a failure (before, a
 * failure was not kept, and a host whose shared IP address had used up the 60 requests an hour asked every minute) –, reads
 * GitHub's limit headers and waits until the reset, counts its requests of 24 hours for the system status, and "Check for
 * updates" asks once more, also counted and never while the limit lasts. 0.47.2 (confirmed design): the cron job asks once a
 * day, a few minutes before the time of the automatic update (05:00 for new installations), with an offset per installation;
 * a failure once more that day. The update hook always asks (review 0.47.1 / 8B).
 */
class ReleaseCheckTest extends TestCase
{
    use RefreshDatabase;

    private int $requests = 0;

    /** @var list<string> when the requests reached GitHub (Y-m-d H:i) */
    private array $times = [];

    /** @var array{0: int, 1: array<string, string>} status and headers of the next answers */
    private array $answer = [200, []];

    /** No answer from GitHub (the request times out). */
    private bool $timeout = false;

    /** A body GitHub answers with instead of the list (null: the list). */
    private ?string $body = null;

    /** The release 1.1.0 is in the list from this time on (null: always). */
    private ?Carbon $publishedFrom = null;

    private string $token = 'hook-token-0123456789abcdef0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        config(['kasmin.version' => '1.0.0', 'kasmin.runtime' => null, 'app.timezone' => 'UTC']);
        $this->travelTo(Carbon::parse('2027-03-01 12:00'));
        $assets = 'https://github.com/kasmin-org/kasmin/releases/download/v1.1.0/';
        Http::fake(function (Request $request) use ($assets) {
            if (! str_starts_with($request->url(), 'https://api.github.com/')) {
                return Http::response('', 404);
            }
            $this->requests++;
            $this->times[] = now()->format('Y-m-d H:i');
            [$status, $headers] = $this->answer;
            if ($this->timeout) {
                throw new ConnectionException('cURL error 28: Operation timed out');
            }
            if ($this->body !== null) {
                return Http::response($this->body, $status, $headers);
            }
            if ($this->publishedFrom !== null && now()->lt($this->publishedFrom)) {
                return Http::response($status === 200 ? [] : ['message' => 'API rate limit exceeded'], $status, $headers);
            }

            return Http::response($status === 200 ? [['tag_name' => 'v1.1.0', 'html_url' => 'https://github.com/kasmin-org/kasmin/releases/tag/v1.1.0', 'published_at' => ($this->publishedFrom ?? Carbon::parse('2027-02-01 10:00'))->toIso8601ZuluString(),
                'assets' => [['name' => 'kasmin-v1.1.0.zip', 'browser_download_url' => $assets.'kasmin-v1.1.0.zip'], ['name' => 'kasmin-v1.1.0.zip.sha256', 'browser_download_url' => $assets.'kasmin-v1.1.0.zip.sha256']]]]
                : ['message' => 'API rate limit exceeded'], $status, $headers);
        });
    }

    /** One run of the cron job: the tasks that read or fetch the releases. */
    private function cronRun(): void
    {
        $task = CronTasks::find('kasmin-release-check');
        $this->assertNotNull($task?->run, 'the cron job checks for releases');
        ($task->run)();
        app(AutoUpdate::class)->tick();
        app(SystemStatus::class)->notify(app(SystemNotifications::class));
        app(SystemStatus::class)->checks();
    }

    /** Runs of the cron job every 5 minutes until $until (the release check and the automatic update only). */
    private function cronUntil(Carbon $until): void
    {
        $task = CronTasks::find('kasmin-release-check');
        $this->assertNotNull($task?->run);
        while (now()->lt($until)) {
            ($task->run)();
            app(AutoUpdate::class)->tick();
            $this->travel(5)->minutes();
        }
    }

    /** The nightly check of this installation on a day (with the time of the automatic update of the settings). */
    private function slot(string $day): Carbon
    {
        return Carbon::createFromTimestamp(app(Releases::class)->nightlySlot(Carbon::parse($day.' 23:59')->getTimestamp()));
    }

    /**
     * How many requests reached GitHub so far (the fake counts them in between).
     *
     * @phpstan-impure
     */
    private function requests(): int
    {
        return $this->requests;
    }

    private function latestVersion(): ?string
    {
        return app(Releases::class)->latest()['version'] ?? null;
    }

    private function admin(): Person
    {
        $person = Person::factory()->create(['locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);

        return self::loginAddress($person->id, 'admin@example.org');
    }

    /** @return array<string, mixed> */
    private function githubCheck(): array
    {
        return (array) collect(app(SystemStatus::class)->checks())->firstWhere('key', 'github');
    }

    public function test_the_cron_job_asks_github_once_a_day_before_the_update_time_and_a_failure_once_more(): void
    {
        Settings::set('auto_update', '1');
        // Never asked: the next run of the cron job asks (an installation that was just set up or updated).
        $this->answer = [500, []];
        $this->cronRun();
        $this->assertSame(1, $this->requests());
        $this->assertNull(app(Releases::class)->latest());
        $this->assertStringContainsString('without an answer (HTTP 500)', (string) $this->githubCheck()['detail']);
        $this->assertStringContainsString('Next check at '.SystemUpdate::time(now()->addHour()), (string) $this->githubCheck()['detail'], 'a failure: once more that day');

        // A failure is kept: tried once more an hour later, then not again that day – every run of the cron job until the night.
        $slot = $this->slot('2027-03-02');
        $this->cronUntil($slot->copy()->subMinute());
        $this->assertSame(['2027-03-01 12:00', '2027-03-01 13:00'], $this->times);

        // The next night, a few minutes before the update time (05:00): the slot of this installation.
        $this->assertTrue($slot->between(Carbon::parse('2027-03-02 04:40'), Carbon::parse('2027-03-02 04:54')), $slot->format('H:i'));
        $this->answer = [200, ['X-RateLimit-Remaining' => '42', 'X-RateLimit-Reset' => (string) $slot->copy()->addMinutes(30)->getTimestamp()]];
        $this->cronUntil(Carbon::parse('2027-03-03 04:30'));
        $this->assertCount(3, $this->times, 'answered: once that night, not again until the next one');
        $this->assertLessThanOrEqual(4, $slot->diffInMinutes(Carbon::parse($this->times[2]), true), 'at the first run of the cron job from the slot on');
        $this->assertSame('1.1.0', $this->latestVersion());
        $this->assertTrue(app(Releases::class)->updateAvailable());
        $check = $this->githubCheck();
        $this->assertSame('ok', $check['status']);
        $this->assertStringContainsString('1 request in the last 24 hours.', (string) $check['detail']);
        $this->assertStringContainsString('GitHub allows 42 more this hour from this address.', (string) $check['detail']);
        $this->assertStringContainsString('Next check at '.SystemUpdate::time($this->slot('2027-03-03')).' (once a day, shortly before the time of the automatic update, 05:00).', (string) $check['detail']);
        app()->setLocale('de');
        $this->assertStringContainsString('(einmal täglich, kurz vor der Uhrzeit der automatischen Updates 05:00).', (string) $this->githubCheck()['detail']);
        app()->setLocale('en');

        // The system page, the update page and the notifications read the stored list and never ask GitHub.
        $this->actingAs($this->admin());
        Livewire::test(SystemUpdate::class)->assertSee('Check for updates');
        app(SystemStatus::class)->checks();
        $this->assertSame(3, $this->requests());
    }

    public function test_the_nightly_check_follows_the_update_time_and_the_update_runs_right_after_it(): void
    {
        // A release published after the check of the day before: found in the night, installed at the update time.
        Settings::set('auto_update', '1');
        Settings::set('auto_update_days', '0');
        Settings::set('auto_update_time', '02:30');
        $this->publishedFrom = Carbon::parse('2027-03-01 13:00');
        $updater = Mockery::mock(Updater::class);
        $updater->shouldReceive('available')->andReturn(true);
        $updater->shouldReceive('run')->once()->andReturnUsing(function () {
            $this->times[] = 'installed '.now()->format('Y-m-d H:i');
            config(['kasmin.version' => '1.1.0']); // the files are replaced

            return 'https://kasmin.test/system/update/finish?token=x';
        });
        $this->app->instance(Updater::class, $updater);
        $this->app->forgetInstance(AutoUpdate::class);
        Http::fake(['kasmin.test/*' => Http::response('')]);

        $this->cronUntil(Carbon::parse('2027-03-02 03:00'));
        $slot = $this->slot('2027-03-02');
        $this->assertTrue($slot->between(Carbon::parse('2027-03-02 02:10'), Carbon::parse('2027-03-02 02:24')), $slot->format('H:i'));
        $this->assertCount(3, $this->times, implode(', ', $this->times));
        $this->assertSame('2027-03-01 12:00', $this->times[0], 'never asked: at once – the release was not out yet');
        $this->assertTrue(Carbon::parse($this->times[1])->between($slot, $slot->copy()->addMinutes(4)), 'the nightly check');
        $this->assertSame('installed 2027-03-02 02:30', $this->times[2], 'the update right after it, at its time');
    }

    public function test_the_offset_differs_between_installations_and_stays_the_same(): void
    {
        $offsets = [];
        foreach (range(1, 40) as $i) {
            config(['app.key' => 'base64:'.base64_encode(str_repeat(chr($i), 32))]);
            $offsets[] = Releases::offsetMinutes();
            $this->assertSame(end($offsets), Releases::offsetMinutes(), 'stable');
            $this->assertContains(Releases::offsetMinutes(), range(0, Releases::SPREAD_MINUTES - 1));
        }
        $this->assertGreaterThan(5, count(array_unique($offsets)), 'spread over the minutes');
        // The slot is always between 20 and 6 minutes before the update time, also across midnight.
        Settings::set('auto_update_time', '00:05');
        $slot = $this->slot('2027-03-01');
        $this->assertTrue($slot->between(Carbon::parse('2027-03-01 23:45'), Carbon::parse('2027-03-01 23:59')), $slot->format('Y-m-d H:i').' for the update at 00:05 on 2 March');
    }

    public function test_new_installations_update_at_five_and_existing_ones_keep_four(): void
    {
        Settings::flush();
        $this->assertSame([5, 0], AutoUpdate::timeOfDay(), 'the default for new installations (0.47.2)');
        $migration = require base_path('database/migrations/2027_12_10_000100_keep_the_update_time_of_existing_installations.php');
        $migration->up(); // a new installation: no schema version recorded yet
        Settings::flush();
        $this->assertNull(DB::table('system_meta')->where('key', 'auto_update_time')->value('value'));
        DB::table('system_meta')->insert(['key' => 'schema_version', 'value' => '0.47.1', 'created_at' => now(), 'updated_at' => now()]);
        $migration->up(); // an existing installation that never chose a time
        Settings::flush();
        $this->assertSame([4, 0], AutoUpdate::timeOfDay());
        Settings::set('auto_update_time', '23:15');
        $migration->up();
        Settings::flush();
        $this->assertSame([23, 15], AutoUpdate::timeOfDay(), 'a chosen time stays');
        Settings::set('auto_update_time', 'nonsense');
        $this->assertSame([5, 0], AutoUpdate::timeOfDay());

        // The settings say that the time is also the one of the daily check.
        Settings::set('auto_update_time', '05:00');
        $this->actingAs($this->admin());
        Livewire::test(GlobalSettingsPage::class)->assertSchemaStateSet(['auto_update_time' => '05:00'])
            ->assertSee('A few minutes before, Kasmin asks GitHub once a day for new versions – also when automatic updates are switched off.');
    }

    /** 0.48 (review 0.47.2 / 1B): the 04:00 that 0.47.2 stored for installations that never chose a time becomes 05:00. */
    public function test_the_stored_four_oclock_of_0_47_2_moves_to_five_but_a_chosen_time_stays(): void
    {
        $old = require base_path('database/migrations/2027_12_10_000100_keep_the_update_time_of_existing_installations.php');
        $new = require base_path('database/migrations/2027_12_20_000100_move_the_never_chosen_update_time_to_five.php');
        $time = fn () => DB::table('system_meta')->where('key', 'auto_update_time')->value('value');
        $schema = function (string $version, Carbon $at): void {
            DB::table('system_meta')->updateOrInsert(['key' => 'schema_version'], ['value' => $version, 'updated_at' => $at, 'created_at' => $at]);
        };
        $this->travelTo('2027-12-01 10:00');
        DB::table('system_meta')->where('key', 'auto_update_time')->delete();

        // 1. Upgraded to 0.47.2 on 1 December (its migration, then the recorded version), to 0.48 two weeks later.
        $schema('0.47.1', now()->subMonth());
        $old->up();
        $this->travel(20)->seconds();
        $schema('0.47.2', now());
        $this->travelTo('2027-12-15 10:00');
        $new->up();
        $this->assertSame('05:00', $time());

        // 2. The same, but an administrator saved the settings (04:00) after the upgrade: chosen, stays.
        DB::table('system_meta')->where('key', 'auto_update_time')->delete();
        $this->travelTo('2027-12-01 10:00');
        $old->up();
        $schema('0.47.2', now());
        $this->travelTo('2027-12-03 09:00');
        Settings::set('auto_update_time', '04:00');
        $this->travelTo('2027-12-15 10:00');
        $new->up();
        $this->assertSame('04:00', $time());

        // 2b. Review before 0.48: also when the administrator saved the settings (04:00) a minute after that upgrade.
        DB::table('system_meta')->where('key', 'auto_update_time')->delete();
        $this->travelTo('2027-12-01 10:00');
        $old->up();
        $this->travel(5)->seconds();
        $schema('0.47.2', now());
        $this->travel(1)->minutes();
        Settings::set('auto_update_time', '04:00');
        $this->travelTo('2027-12-15 10:00');
        $new->up();
        $this->assertSame('04:00', $time(), 'saved after the version was recorded: chosen');

        // 3. From 0.47.1 straight to 0.48: the migration of 0.47.2 wrote the row seconds before, in the same run.
        DB::table('system_meta')->where('key', 'auto_update_time')->delete();
        $schema('0.47.1', now()->subMonth());
        $old->up();
        $this->travel(3)->seconds();
        $new->up();
        $this->assertSame('05:00', $time());

        // 4. From 0.47.1, where an administrator had saved 04:00 before (0.47.2 left the row alone): stays.
        Settings::set('auto_update_time', '04:00');
        $this->travel(2)->hours();
        $old->up();
        $new->up();
        $this->assertSame('04:00', $time());

        // 5. Another time stays; a new installation has no row.
        Settings::set('auto_update_time', '23:15');
        $new->up();
        $this->assertSame('23:15', $time());
        DB::table('system_meta')->whereIn('key', ['auto_update_time', 'schema_version'])->delete();
        $new->up();
        $this->assertNull($time());
        Settings::flush();
        $this->assertSame([5, 0], AutoUpdate::timeOfDay());
    }

    public function test_the_update_hook_always_asks_github_and_only_its_limit_stops_it(): void
    {
        // Review 0.47.1 / 8B: before, the hook asked at most once a minute – a check of the cron job in the minute before
        // hid a release published right then ("Nothing newer to install").
        config(['kasmin.hook_token' => $this->token]);
        $headers = ['Authorization' => 'Bearer '.$this->token];
        $updater = Mockery::mock(Updater::class);
        $updater->shouldReceive('available')->andReturn(true);
        $updater->shouldReceive('run')->once()->with('1.1.0')->andReturnUsing(function () {
            config(['kasmin.version' => '1.1.0']); // the files are replaced

            return 'https://kasmin.test/system/update/finish?token=abc';
        });
        $this->app->instance(Updater::class, $updater);

        $this->publishedFrom = now()->addSeconds(30);
        $this->cronRun();
        $this->assertSame(1, $this->requests());
        $this->assertNull($this->latestVersion(), 'not published yet');
        $this->travel(40)->seconds();
        $this->postJson('/system/hooks/update', ['version' => '1.1.0'], $headers)->assertOk()->assertJson(['ok' => true, 'updated' => true, 'version' => '1.1.0'])->assertJsonMissingPath('github');
        $this->assertSame(2, $this->requests(), 'asked, although the cron job asked a minute before');
        $this->postJson('/system/hooks/update', [], $headers)->assertOk();
        $this->assertSame(3, $this->requests(), 'every call is one request, counted');
        $this->assertStringContainsString('3 requests in the last 24 hours.', (string) $this->githubCheck()['detail']);

        // A reached limit: not asked; the answer says so.
        $reset = now()->addMinutes(20)->startOfSecond();
        $this->answer = [403, ['X-RateLimit-Remaining' => '0', 'X-RateLimit-Reset' => (string) $reset->getTimestamp()]];
        $this->travel(1)->seconds();
        $this->postJson('/system/hooks/update', [], $headers)->assertOk();
        $this->assertSame(4, $this->requests());
        $this->postJson('/system/hooks/update', [], $headers)->assertOk()->assertJson(['updated' => false])
            ->assertJsonPath('github', 'GitHub rate limit reached until '.$reset->toIso8601String().'; the list of the last check was used.');
        $this->assertSame(4, $this->requests());

        // 0.48 (review 0.47.2 / 6B): every other failed check is named as well.
        $this->travelTo($reset->copy()->addMinute());
        $this->answer = [500, []];
        $this->postJson('/system/hooks/update', [], $headers)->assertOk()->assertJson(['updated' => false])
            ->assertJsonPath('github', 'Check of GitHub failed: GitHub answered with HTTP 500; the list of the last check was used.');
        $this->answer = [200, []];
        $this->body = '{"message": "not a list"}';
        $this->postJson('/system/hooks/update', [], $headers)->assertOk()
            ->assertJsonPath('github', 'Check of GitHub failed: GitHub answered with something that is no list of releases (a proxy or a portal of the network?); the list of the last check was used.');
        $this->timeout = true;
        $this->postJson('/system/hooks/update', [], $headers)->assertOk()
            ->assertJsonPath('github', 'Check of GitHub failed: no answer from GitHub (timeout or no connection: ConnectionException); the list of the last check was used.');
        $this->assertSame(7, $this->requests());
    }

    public function test_a_reached_limit_waits_until_its_reset_and_the_status_warns(): void
    {
        $reset = now()->addMinutes(50); // GitHub counts per hour: its reset is at most an hour away
        $this->answer = [403, ['X-RateLimit-Remaining' => '0', 'X-RateLimit-Reset' => (string) $reset->getTimestamp(), 'X-RateLimit-Limit' => '60']];
        $this->cronRun();
        $this->assertSame(1, $this->requests());
        $check = $this->githubCheck();
        $this->assertSame('warning', $check['status']);
        // The next check of the cron job: after the reset, and its retry not before an hour (review before 0.47.1, 0.47.2).
        $this->assertStringContainsString('GitHub limit reached (IP address shared with other customers of the hoster), next check at '.SystemUpdate::time(now()->addHour()).'.', (string) $check['detail']);
        $this->assertStringContainsString('1 request in the last 24 hours.', (string) $check['detail']);
        app()->setLocale('de');
        $this->assertStringContainsString('GitHub-Limit erreicht (gemeinsame IP-Adresse des Hosters), nächste Prüfung um', (string) $this->githubCheck()['detail']);
        app()->setLocale('en');

        // Not before the reset, also not "Check for updates" (which may ask once a minute otherwise) – it says why.
        $this->travel(30)->minutes();
        $this->cronRun();
        $this->actingAs($this->admin());
        Livewire::test(SystemUpdate::class)->call('check')->assertSeeHtml('data-update-github-limit')
            ->assertSee('GitHub limit reached (IP address shared with other customers of the hoster), next check at '.SystemUpdate::time($reset));
        $this->assertSame(1, $this->requests());

        // After the reset (and the hour of the retry) the cron job asks again.
        $this->answer = [200, []];
        $this->travelTo($reset->copy()->addMinutes(11));
        $this->cronRun();
        $this->assertSame(2, $this->requests());
        $this->assertSame('ok', $this->githubCheck()['status']);
        $this->assertSame('1.1.0', $this->latestVersion());

        // An answer that uses up the last request: nobody asks before the reset, also not by hand.
        $this->travel(2)->minutes();
        $this->answer = [200, ['X-RateLimit-Remaining' => '0', 'X-RateLimit-Reset' => (string) now()->addMinutes(20)->getTimestamp()]];
        Livewire::test(SystemUpdate::class)->call('check')->assertSet('target', '1.1.0')->assertSeeHtml('data-update-github-limit');
        $this->assertSame(3, $this->requests());
        $this->travel(2)->minutes();
        Livewire::test(SystemUpdate::class)->call('check')->assertSeeHtml('data-update-github-limit');
        $this->assertSame(3, $this->requests());
    }

    public function test_check_now_asks_once_and_is_counted(): void
    {
        $this->actingAs($this->admin());
        $page = Livewire::test(SystemUpdate::class)->call('check')->assertSet('target', '1.1.0')->assertDontSeeHtml('data-update-github-limit');
        $this->assertSame(1, $this->requests());
        $page->call('check')->call('check');
        $this->assertSame(1, $this->requests(), 'a double click asks once: at most once a minute');
        $this->travel(61)->seconds();
        $page->call('check');
        $this->assertSame(2, $this->requests());
        $this->assertStringContainsString('2 requests in the last 24 hours.', (string) $this->githubCheck()['detail']);
        // An answered check counts for the cron job as well: not again before the next night (0.47.2).
        $this->cronRun();
        $this->travel(3)->hours();
        $this->cronRun();
        $this->assertSame(2, $this->requests());
    }

    public function test_a_check_by_hand_counts_as_the_nightly_one_only_after_its_time(): void
    {
        // As upgrading.md says (review before 0.47.2: it said "counts as the check of that night" without "after"): an answered
        // check by hand in the evening does not replace the check right before the automatic update.
        $this->actingAs($this->admin());
        $this->cronRun();
        $this->travelTo(Carbon::parse('2027-03-01 23:00'));
        Livewire::test(SystemUpdate::class)->call('check');
        $this->assertSame(2, $this->requests());
        $slot = $this->slot('2027-03-02');
        $this->cronUntil($slot->copy()->addMinutes(10));
        $this->assertSame(3, $this->requests(), 'the nightly check asks all the same');
        $this->assertTrue(Carbon::parse($this->times[2])->between($slot, $slot->copy()->addMinutes(4)));

        // After its time: a failed nightly check, then an answered check by hand – no retry an hour later.
        $this->answer = [500, []];
        $next = $this->slot('2027-03-03');
        $this->cronUntil($next->copy()->addMinutes(10));
        $this->assertSame(4, $this->requests());
        $this->answer = [200, []];
        Livewire::test(SystemUpdate::class)->call('check');
        $this->assertSame(5, $this->requests());
        $this->cronUntil($next->copy()->addHours(3));
        $this->assertSame(5, $this->requests(), 'answered after the time of that night: it counts');
    }

    public function test_an_answer_that_is_no_list_keeps_the_last_list(): void
    {
        // Review after 0.47.1: a proxy or captive portal of the hoster answering 200 with HTML or {} emptied the stored list.
        $releases = app(Releases::class);
        $this->assertTrue($releases->check());
        $this->assertSame('1.1.0', $this->latestVersion());
        foreach (['<html>Login to the hotel network</html>', '{}', '{"message":"ok"}'] as $body) {
            $this->body = $body;
            $this->travel(2)->minutes();
            $this->assertFalse($releases->check(Releases::BY_HAND), $body);
            $this->assertSame('1.1.0', $this->latestVersion(), $body);
            $this->assertStringContainsString('without an answer (invalid answer)', (string) $this->githubCheck()['detail']);
        }
    }

    public function test_a_wrong_clock_or_a_reset_far_away_never_stops_the_checks_for_long(): void
    {
        // Review before 0.47.1: GitHub's window is one hour. A reset days away (the clock of the server is wrong) waited days.
        $this->answer = [403, ['X-RateLimit-Remaining' => '0', 'X-RateLimit-Reset' => (string) now()->addDays(30)->getTimestamp()]];
        $releases = app(Releases::class);
        $this->assertFalse($releases->check());
        $limited = $releases->checks()['limited_until'];
        $this->assertNotNull($limited);
        $this->assertTrue($limited->lte(now()->addHour()), 'at most an hour');
        $this->answer = [200, []];
        $this->travel(61)->minutes();
        $this->assertTrue($releases->check());
        $this->assertSame(2, $this->requests());

        // A check stored in the future (the clock of the server was set back): not waited for.
        $this->travel(-3)->days();
        $this->assertTrue($releases->check());
        $this->assertSame(3, $this->requests());
        $this->assertFalse($releases->check(), 'then again in the night');
    }
}

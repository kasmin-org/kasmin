<?php

namespace Tests\Feature\System;

use App\Livewire\SystemUpdate;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\Settings;
use App\Support\System\AutoUpdate;
use App\Support\System\Releases;
use App\Support\System\SystemNotifications;
use App\Support\System\SystemStatus;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 0.47.1 (confirmed design after review 0.46.2 / 9B): an installation asks GitHub for new releases at most once per hour by
 * the cron job – also after a failure (before, a failure was not kept, and a host whose shared IP address had used up the
 * 60 requests an hour asked every minute) – reads GitHub's limit headers and waits until the reset, counts its requests of
 * 24 hours for the system status, and "Check for updates" asks once more, also counted and never while the limit lasts.
 */
class ReleaseCheckTest extends TestCase
{
    use RefreshDatabase;

    private int $requests = 0;

    /** @var array{0: int, 1: array<string, string>} status and headers of the next answers */
    private array $answer = [200, []];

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
            [$status, $headers] = $this->answer;

            return Http::response($status === 200 ? [['tag_name' => 'v1.1.0', 'html_url' => 'https://github.com/kasmin-org/kasmin/releases/tag/v1.1.0', 'published_at' => '2027-02-01T10:00:00Z',
                'assets' => [['name' => 'kasmin-v1.1.0.zip', 'browser_download_url' => $assets.'kasmin-v1.1.0.zip'], ['name' => 'kasmin-v1.1.0.zip.sha256', 'browser_download_url' => $assets.'kasmin-v1.1.0.zip.sha256']]]]
                : ['message' => 'API rate limit exceeded'], $status, $headers);
        });
    }

    /** One run of the cron job: the tasks that read or fetch the releases. */
    private function cronRun(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => $e->description === 'kasmin-release-check');
        $this->assertNotNull($event, 'the cron job checks for releases');
        $event->run($this->app);
        app(AutoUpdate::class)->tick();
        app(SystemStatus::class)->notify(app(SystemNotifications::class));
        app(SystemStatus::class)->checks();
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

    public function test_the_cron_job_asks_github_at_most_once_per_hour_also_after_a_failure(): void
    {
        Settings::set('auto_update', '1');
        $this->answer = [500, []];
        for ($minute = 0; $minute < 60; $minute++) {
            $this->cronRun();
            $this->travel(1)->minutes();
        }
        $this->assertSame(1, $this->requests(), 'a failure is kept: not asked again every minute');
        $this->assertNull(app(Releases::class)->latest());
        $this->assertStringContainsString('without an answer (HTTP 500)', (string) $this->githubCheck()['detail']);

        $this->answer = [200, ['X-RateLimit-Remaining' => '42', 'X-RateLimit-Reset' => (string) now()->addMinutes(30)->getTimestamp()]];
        for ($minute = 0; $minute < 60; $minute++) {
            $this->cronRun();
            $this->travel(1)->minutes();
        }
        $this->assertSame(2, $this->requests(), 'once more after an hour');
        $this->assertSame('1.1.0', $this->latestVersion());
        $this->assertTrue(app(Releases::class)->updateAvailable());
        $check = $this->githubCheck();
        $this->assertSame('ok', $check['status']);
        $this->assertStringContainsString('2 requests in the last 24 hours.', (string) $check['detail']);
        $this->assertStringContainsString('GitHub allows 42 more this hour from this address.', (string) $check['detail']);
        $this->assertStringContainsString('Next check at '.SystemUpdate::time(Carbon::parse('2027-03-01 14:00')), (string) $check['detail']);

        // The system page, the update page and the notifications read the stored list and never ask GitHub.
        $this->actingAs($this->admin());
        Livewire::test(SystemUpdate::class)->assertSee('Check for updates');
        app(SystemStatus::class)->checks();
        $this->assertSame(2, $this->requests());

        // The requests of the last 24 hours: after a day the old ones are no longer counted.
        $this->travel(22)->hours();
        $this->assertStringContainsString('1 request in the last 24 hours.', (string) $this->githubCheck()['detail']);
    }

    public function test_a_reached_limit_waits_until_its_reset_and_the_status_warns(): void
    {
        $reset = now()->addMinutes(50); // GitHub counts per hour: its reset is at most an hour away
        $this->answer = [403, ['X-RateLimit-Remaining' => '0', 'X-RateLimit-Reset' => (string) $reset->getTimestamp(), 'X-RateLimit-Limit' => '60']];
        $this->cronRun();
        $this->assertSame(1, $this->requests());
        $check = $this->githubCheck();
        $this->assertSame('warning', $check['status']);
        // The next check of the cron job: after the reset, and not before its hour is over (review before 0.47.1).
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

        // After the reset (and the hour of the cron job) it asks again.
        $this->answer = [200, []];
        $this->travelTo($reset->copy()->addMinutes(11));
        $this->cronRun();
        $this->assertSame(2, $this->requests());
        $this->assertSame('ok', $this->githubCheck()['status']);
        $this->assertSame('1.1.0', $this->latestVersion());

        // An answer that uses up the last request: nobody asks before the reset, also not by hand.
        $this->travel(61)->minutes();
        $this->answer = [200, ['X-RateLimit-Remaining' => '0', 'X-RateLimit-Reset' => (string) now()->addMinutes(20)->getTimestamp()]];
        $this->cronRun();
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
        // The cron job counts from the last request: not again before an hour has passed.
        $this->cronRun();
        $this->assertSame(2, $this->requests());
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
        $this->assertFalse($releases->check(), 'then again once per hour');
    }
}

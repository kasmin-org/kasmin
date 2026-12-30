<?php

namespace Tests\Feature\System;

use App\Support\Install\Defaults;
use App\Support\System\Cron;
use App\Support\System\CronBudget;
use App\Support\System\CronCaller;
use App\Support\System\CronTask;
use App\Support\System\RunLiveness;
use App\Support\System\SystemStatus;
use App\Support\System\TimeBudget;
use App\Support\System\WebCronBrake;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/** The web cron needs no token; instead it starts a run at most once a minute, and none while one still works. */
class WebCronBrakeTest extends TestCase
{
    use RefreshDatabase;

    private int $runs = 0;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        $this->travelTo(Carbon::parse('2027-03-10 10:00:00'));
        config(['kasmin.cron_mode' => 'in_process', 'kasmin.hook_token' => str_repeat('t', 40)]);
        CronBudget::$sleep = fn (int $seconds) => $this->travel($seconds)->seconds();
        $this->tasks(function (): void {
            $this->runs++;
        });
    }

    protected function tearDown(): void
    {
        CronBudget::$sleep = null;
        TimeBudget::$heartbeat = null;
        parent::tearDown();
    }

    public function test_anybody_may_call_and_learns_nothing(): void
    {
        $this->getJson('/system/cron')->assertOk()->assertExactJson(['ok' => true]);
        $this->assertSame(1, $this->runs);
        $this->travel(5)->minutes();
        // An older cron job, also with a token of another installation, goes on working.
        foreach (['?token='.str_repeat('o', 48), '?token=', '?token[]=a'] as $query) {
            $this->getJson('/system/cron'.$query)->assertOk()->assertJsonMissingPath('ran');
            $this->travel(1)->minutes();
        }
        $this->post('/system/cron', [], ['Authorization' => 'Bearer wrong'])->assertOk()->assertExactJson(['ok' => true]);
        $this->assertSame(5, $this->runs);
    }

    public function test_the_hook_token_shows_the_details(): void
    {
        $this->getJson('/system/cron?token='.str_repeat('t', 40))->assertOk()->assertJson(['ok' => true, 'ran' => ['a'], 'budget' => 25]);
        $this->travel(1)->minutes();
        $this->getJson('/system/cron', ['Authorization' => 'Bearer '.str_repeat('t', 40)])->assertOk()->assertJson(['ran' => ['a']]);
    }

    public function test_a_run_starts_at_most_once_in_fifty_seconds_from_start_to_start(): void
    {
        $this->getJson('/system/cron')->assertOk();
        foreach ([0, 1, 48] as $later) {
            $this->travel($later)->seconds();
            $this->getJson('/system/cron?token='.str_repeat('t', 40))->assertOk()
                ->assertExactJson(['ok' => true, 'message' => 'Nothing to do now: Kasmin ran a moment ago or is still working.']);
        }
        $this->assertSame(1, $this->runs);
        $this->travel(1)->seconds(); // 50 s after the start
        $this->getJson('/system/cron')->assertOk()->assertExactJson(['ok' => true]);
        $this->assertSame(2, $this->runs);
        // A job every minute that comes a few seconds early or late loses no call.
        foreach ([57, 63, 55, 61] as $gap) {
            $this->travel($gap)->seconds();
            $this->getJson('/system/cron')->assertExactJson(['ok' => true]);
        }
        $this->assertSame(6, $this->runs);
    }

    public function test_refused_calls_run_nothing_and_are_not_counted_for_the_time_between_calls(): void
    {
        $this->getJson('/system/cron')->assertOk();
        $before = [CronBudget::calls(), CronBudget::state(), DB::table('system_meta')->where('key', '!=', WebCronBrake::KEY)->orderBy('key')->pluck('value', 'key')->all()];
        $this->travel(20)->seconds();
        DB::enableQueryLog();
        foreach (range(1, 20) as $i) {
            $this->getJson('/system/cron')->assertOk();
        }
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();
        $this->assertSame([], $queries->filter(fn (mixed $q) => is_string($q) && preg_match('/^(insert|update|delete)/i', $q) === 1)->values()->all(), 'a refused call writes nothing');
        $this->assertSame(1, $this->runs);
        $this->assertSame($before, [CronBudget::calls(), CronBudget::state(), DB::table('system_meta')->where('key', '!=', WebCronBrake::KEY)->orderBy('key')->pluck('value', 'key')->all()]);
    }

    public function test_no_run_starts_while_one_started_through_the_address_still_works(): void
    {
        $inside = [];
        $this->tasks(function () use (&$inside): void {
            $this->runs++;
            $this->travel(80)->seconds(); // a long task that says it lives
            (TimeBudget::$heartbeat ?? fn () => null)();
            $this->travel(80)->seconds(); // 160 s after the start: past the budget and 90 s more
            $inside[] = WebCronBrake::claim();
        });
        $files = glob(storage_path('framework/cron/*.lock'));
        $this->getJson('/system/cron')->assertOk();
        $this->assertSame([null], $inside);
        $this->assertSame($files, glob(storage_path('framework/cron/*.lock')), 'a run that ended leaves no file');
        $this->assertSame(1, $this->runs);
        // Ended: the next call may start at once, the start is long ago.
        $this->assertNotNull(WebCronBrake::claim());
    }

    public function test_a_run_the_hoster_killed_blocks_only_until_its_lease_ends(): void
    {
        $killed = WebCronBrake::claim();
        $killed?->hold(25 + Cron::GRACE); // never released
        $this->travel(114)->seconds();
        $this->assertNull(WebCronBrake::claim());
        $this->travel(1)->seconds();
        $next = WebCronBrake::claim();
        $this->assertNotNull($next);
        // The killed one, should it wake up after all, changes nothing of the new one.
        $killed?->release();
        $this->travel(60)->seconds();
        $this->assertNull(WebCronBrake::claim());
    }

    public function test_the_brake_is_never_closed_for_ever(): void
    {
        foreach (['', 'nonsense', null, '[]', (string) json_encode(['at' => now()->addYear()->getTimestampMs(), 'until' => now()->addYear()->getTimestampMs()])] as $value) {
            DB::table('system_meta')->updateOrInsert(['key' => WebCronBrake::KEY], ['value' => $value]);
            $this->assertNotNull(WebCronBrake::claim(), (string) $value);
        }
    }

    public function test_the_measurement_keeps_the_brake_closed_only_while_it_lives(): void
    {
        DB::table('system_meta')->updateOrInsert(['key' => CronBudget::key(CronBudget::CALLS_KEY, CronCaller::Web)], ['value' => (string) json_encode(array_map(fn (int $i) => now()->getTimestamp() - $i * 300, range(5, 1)))]);
        $during = [];
        CronBudget::$sleep = function (int $seconds) use (&$during): void {
            $this->travel($seconds)->seconds();
            if (count($during) < 100) {
                $during[] = WebCronBrake::claim();
            }
        };
        $this->getJson('/system/cron')->assertOk();
        $this->assertSame(240, CronBudget::state()['reached'] ?? null);
        $this->assertCount(100, $during);
        $this->assertSame([], array_filter($during), 'closed for as long as it waits');

        $this->assertNotNull(WebCronBrake::claim(), 'ended: released');

        // Stopped by the hoster, nothing released: the lease ends half a minute after the last second.
        $this->travel(1)->days();
        $leases = [];
        CronBudget::$sleep = function (int $s) use (&$leases): void {
            $this->travel($s)->seconds();
            $row = DB::table('system_meta')->where('key', WebCronBrake::KEY)->first(['value']);
            $state = is_string($row?->value) ? json_decode($row->value, true) : null;
            $until = is_array($state) && is_int($state['until'] ?? null) ? $state['until'] : 0;
            $leases[] = $until - now()->getTimestampMs();
        };
        $this->getJson('/system/cron')->assertOk();
        $this->assertNotSame([], $leases);
        $this->assertSame([], array_filter($leases, fn (int $left): bool => $left <= 0 || $left > WebCronBrake::PROBE_LEASE * 1000));
    }

    public function test_without_a_usable_database_nothing_runs(): void
    {
        Schema::rename('system_meta', 'system_meta_away');
        try {
            $this->getJson('/system/cron')->assertStatus(503)->assertExactJson(['ok' => false]);
            $this->assertSame(0, $this->runs);
        } finally {
            Schema::rename('system_meta_away', 'system_meta');
        }
    }

    public function test_the_cache_has_no_part_in_the_brake(): void
    {
        $brake = WebCronBrake::claim();
        config(['cache.default' => 'null']);
        $this->assertNotNull($brake);
        $this->assertNull(WebCronBrake::claim());
    }

    public function test_a_run_that_throws_releases_the_brake(): void
    {
        app()->instance(Cron::class, new class extends Cron
        {
            public function run(bool $probeNow = true, ?int $maxSeconds = null, ?WebCronBrake $brake = null): array
            {
                $brake?->hold(300);
                throw new RuntimeException('secret detail');
            }
        });
        config(['app.debug' => false]);
        $this->getJson('/system/cron')->assertStatus(500)->assertDontSee('secret detail');
        $this->travel(50)->seconds();
        $this->assertNotNull(WebCronBrake::claim());
    }

    public function test_links_are_never_built_on_the_host_of_a_stranger(): void
    {
        config(['app.url' => '']);
        $this->getJson('http://evil.example/system/cron')->assertOk();
        $this->assertSame('http://localhost/login', route('login'));
    }

    public function test_the_address_does_nothing_while_the_command_line_runs(): void
    {
        $this->rhythm(300);
        app(Cron::class)->run(); // the command line
        $before = $this->meta();
        foreach (range(1, 8) as $minute) {
            $this->travel(1)->minutes();
            $this->getJson('/system/cron?token='.str_repeat('t', 40))->assertOk()
                ->assertExactJson(['ok' => true, 'message' => 'Nothing to do now: Kasmin ran a moment ago or is still working.']);
        }
        $this->assertSame(1, $this->runs);
        $this->assertSame($before, $this->meta(), 'no run, no call counted, no measurement');

        // The command line cron job ended for good: ten minutes later the address works.
        $this->travel(2)->minutes();
        $this->getJson('/system/cron')->assertExactJson(['ok' => true]);
        $this->assertSame(2, $this->runs);
    }

    public function test_a_budget_measured_on_the_command_line_is_never_used_for_the_address(): void
    {
        $this->rhythm(300);
        app(Cron::class)->run(); // quiet: measures, no stop up to the cap
        $this->travel(11)->minutes();
        $this->getJson('/system/cron?token='.str_repeat('t', 40))->assertOk()->assertJson(['budget' => CronBudget::START_SECONDS, 'source' => 'start']);
    }

    public function test_a_web_run_the_hoster_killed_does_not_cost_a_five_minute_job_its_next_call(): void
    {
        $brake = WebCronBrake::claim();
        $brake?->hold(240 + WebCronBrake::MARGIN);
        $this->travel(240)->seconds();
        $brake?->extend(WebCronBrake::RENEW); // the last sign of life, then killed
        $this->travel(60)->seconds();
        $this->assertNotNull(WebCronBrake::claim());
    }

    public function test_each_kind_of_call_keeps_its_own_measurement_and_time_between_calls(): void
    {
        // What a version before stored: nobody knows who measured it.
        DB::table('system_meta')->insert(['key' => 'cron_budget', 'value' => (string) json_encode(['reached' => 240, 'measured_at' => now()->toIso8601String()])]);
        $this->assertSame([CronBudget::START_SECONDS, CronBudget::START_SECONDS], [CronBudget::current(caller: CronCaller::Web)['seconds'], CronBudget::current(caller: CronCaller::CommandLine)['seconds']]);

        $this->rhythm(300);
        app(Cron::class)->run();
        $this->assertSame([300, 240], [CronBudget::interval(CronCaller::CommandLine), CronBudget::current(caller: CronCaller::CommandLine)['seconds']]);
        $this->assertSame([null, 25], [CronBudget::interval(CronCaller::Web), CronBudget::current(caller: CronCaller::Web)['seconds']]);
        $this->assertSame(CronCaller::CommandLine, CronCaller::current());

        // The command line job ended for good; calls of the address shift only what belongs to the address.
        $this->travel(11)->minutes();
        foreach (range(1, 8) as $call) {
            $this->getJson('/system/cron')->assertOk();
            $this->travel(1)->minutes();
        }
        $this->assertSame(CronCaller::Web, CronCaller::current());
        $this->assertSame([60, 48], [CronBudget::interval(CronCaller::Web), CronBudget::cap(CronCaller::Web)]);
        $this->assertSame([300, 240], [CronBudget::interval(CronCaller::CommandLine), CronBudget::current(caller: CronCaller::CommandLine)['seconds']]);
        $status = collect(app(SystemStatus::class)->checks())->firstWhere('key', 'cron_budget');
        $this->assertStringContainsString('calls of the web address', (string) json_encode($status));
        app(Cron::class)->run();
        $status = collect(app(SystemStatus::class)->checks())->firstWhere('key', 'cron_budget');
        $this->assertStringContainsString('command line; the web address does nothing', (string) json_encode($status));
    }

    public function test_the_brake_follows_the_process_of_the_run_where_it_can_be_asked(): void
    {
        $id = 'abc123';
        $process = RunLiveness::hold($id);
        $this->assertNotNull($process);
        $brake = WebCronBrake::claim();
        $brake?->hold(25 + WebCronBrake::MARGIN, $id);
        // Silent far beyond its lease, but alive.
        $this->travel(5)->minutes();
        $this->assertNull(WebCronBrake::claim());
        // … but not for ever.
        $this->travel(2)->minutes();
        $this->assertNotNull(WebCronBrake::claim());

        $this->travel(7)->minutes();
        $brake = WebCronBrake::claim();
        $brake?->hold(240 + WebCronBrake::MARGIN, $id);
        $this->travel(WebCronBrake::INTERVAL)->seconds();
        $this->assertNull(WebCronBrake::claim());
        $process->release(); // gone
        $this->assertNull(RunLiveness::alive($id, RunLiveness::host()), 'no file, nothing to say');
        $this->assertNull(WebCronBrake::claim(), 'then the lease counts');
    }

    public function test_a_killed_run_frees_the_brake_and_the_lock_of_its_task(): void
    {
        $lock = Cache::lock('kasmin-cron:kasmin:backup', 86400);
        $this->assertTrue($lock->get());
        $brake = WebCronBrake::claim();
        $brake?->hold(270, 'gone1');
        // What a process that was killed leaves behind: its mark, its file without a holder, the lock of its task.
        File::ensureDirectoryExists(storage_path('framework/cron'));
        File::put(storage_path('framework/cron/gone1.lock'), '');
        DB::table('system_meta')->insert(['key' => Cron::RUN_PREFIX.'gone1', 'value' => (string) json_encode(['caller' => 'web', 'started' => now()->getTimestamp(),
            'budget' => 240, 'probe' => false, 'alive' => now()->getTimestamp(), 'flock' => true, 'host' => RunLiveness::host(),
            'lock' => ['task' => 'kasmin:backup', 'owner' => $lock->owner()]])]);
        $this->travel(WebCronBrake::INTERVAL)->seconds();
        $this->getJson('/system/cron')->assertExactJson(['ok' => true]);
        $this->assertSame(1, $this->runs, 'at once, not after the lease');
        $this->assertTrue(Cache::lock('kasmin-cron:kasmin:backup', 60)->get(), 'freed');
        $this->assertSame(0, DB::table('system_meta')->where('key', 'like', Cron::RUN_PREFIX.'%')->count());
        $this->assertFileDoesNotExist(storage_path('framework/cron/gone1.lock'));
    }

    public function test_the_lock_of_a_silent_task_that_still_runs_stays(): void
    {
        $process = RunLiveness::hold('silent1');
        $lock = Cache::lock('kasmin-cron:kasmin:backup', 86400);
        $this->assertTrue($lock->get());
        DB::table('system_meta')->insert(['key' => Cron::RUN_PREFIX.'silent1', 'value' => (string) json_encode(['caller' => 'cli', 'started' => now()->subHour()->getTimestamp(),
            'budget' => 25, 'probe' => false, 'alive' => now()->subHour()->getTimestamp(), 'flock' => true, 'host' => RunLiveness::host(),
            'lock' => ['task' => 'kasmin:backup', 'owner' => $lock->owner()]])]);
        app(Cron::class)->run();
        $this->assertFalse(Cache::lock('kasmin-cron:kasmin:backup', 60)->get());
        $this->assertSame(1, DB::table('system_meta')->where('key', Cron::RUN_PREFIX.'silent1')->count());
        $process?->release();
    }

    /** @return array<mixed> the rows the cron job writes, without the brake */
    private function meta(): array
    {
        return DB::table('system_meta')->where('key', 'like', 'cron%')->where('key', '!=', WebCronBrake::KEY)->orderBy('key')->pluck('value', 'key')->all();
    }

    private function rhythm(int $seconds): void
    {
        foreach (range(5, 1) as $i) {
            $this->travelTo(Carbon::parse('2027-03-10 10:00:00')->subSeconds($i * $seconds));
            app(Cron::class)->run();
        }
        $this->travelTo(Carbon::parse('2027-03-10 10:00:00'));
        $this->runs = 0;
    }

    /** @param  \Closure(): void  $work */
    private function tasks(\Closure $work): void
    {
        app()->bind(Cron::class, fn () => new Cron([new CronTask('a', run: function () use ($work): bool {
            $work();

            return true;
        })]));
    }
}

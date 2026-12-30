<?php

namespace Tests\Feature\System;

use App\Support\Install\Defaults;
use App\Support\System\Cron;
use App\Support\System\CronBudget;
use App\Support\System\CronTask;
use App\Support\System\TimeBudget;
use App\Support\System\WebCronBrake;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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
        $this->getJson('/system/cron')->assertOk();
        $this->assertSame([null], $inside);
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
        DB::table('system_meta')->updateOrInsert(['key' => CronBudget::CALLS_KEY], ['value' => (string) json_encode(array_map(fn (int $i) => now()->getTimestamp() - $i * 300, range(5, 1)))]);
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

    /** @param  \Closure(): void  $work */
    private function tasks(\Closure $work): void
    {
        app()->bind(Cron::class, fn () => new Cron([new CronTask('a', run: function () use ($work): bool {
            $work();

            return true;
        })]));
    }
}

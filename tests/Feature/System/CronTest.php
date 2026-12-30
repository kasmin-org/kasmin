<?php

namespace Tests\Feature\System;

use App\Filament\Pages\SystemStatusPage;
use App\Models\AuditEvent;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Models\Role;
use App\Models\SystemNotification;
use App\Support\Install\Defaults;
use App\Support\Install\Requirements;
use App\Support\Proxy\CloudflareIps;
use App\Support\Proxy\ProxyMonitor;
use App\Support\RuntimeSettings;
use App\Support\Settings;
use App\Support\System\Cron;
use App\Support\System\CronBudget;
use App\Support\System\CronCaller;
use App\Support\System\CronTask;
use App\Support\System\CronTasks;
use App\Support\System\SystemNotifications;
use App\Support\System\SystemStatus;
use App\Support\System\TimeBudget;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Tests\Support\LaterVersion;
use Tests\TestCase;

/**
 * 0.48: one call of the cron job runs every due task within one shared time budget, in turns; the
 * budget is measured at the hoster once a day; without proc_open() the tasks run in the call itself.
 */
class CronTest extends TestCase
{
    use LaterVersion, RefreshDatabase;

    /** @var list<string> */
    private array $order = [];

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->travelTo(Carbon::parse('2027-03-10 10:00:00'));
        config(['kasmin.cron_mode' => 'in_process', 'kasmin.hook_token' => str_repeat('t', 40)]);
        CronBudget::$sleep = fn (int $seconds) => $this->travel($seconds)->seconds();
    }

    protected function tearDown(): void
    {
        CronBudget::$sleep = null;
        Cron::$procOpen = null;
        Cron::$phpAnswer = null;
        TimeBudget::$heartbeat = null;
        putenv('PHP_BINARY');
        TimeBudget::$seconds = null;
        Requirements::$assumedLimit = null;
        parent::tearDown();
    }

    /** A task that takes $seconds of the clock. */
    private function task(string $name, int $seconds, bool $first = false): CronTask
    {
        return new CronTask($name, function () use ($name, $seconds) {
            $this->order[] = $name;
            $this->travel($seconds)->seconds();

            return 'done';
        }, first: $first);
    }

    /** Calls of the cron job every $minutes minutes until now (so that Kasmin knows the time between them). */
    private function calls(int $minutes, int $count = 5): void
    {
        $calls = [];
        for ($i = $count; $i >= 1; $i--) {
            $calls[] = now()->subMinutes($minutes * $i)->getTimestamp();
        }
        foreach (CronCaller::cases() as $caller) {
            DB::table('system_meta')->updateOrInsert(['key' => CronBudget::key(CronBudget::CALLS_KEY, $caller)], ['value' => json_encode($calls), 'updated_at' => now(), 'created_at' => now()]);
        }
    }

    private function admin(): Person
    {
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);

        return self::loginAddress($person->id, 'admin@example.org');
    }

    public function test_all_tasks_share_one_budget_and_take_turns(): void
    {
        $tasks = [$this->task('update', 1, true), $this->task('a', 14), $this->task('b', 8), $this->task('c', 3), $this->task('d', 3)];
        $cron = new Cron($tasks);

        // Start value 25 s: "update" and a (15 s) and b (23 s); then less than 5 s are left – c and d wait for the next call.
        $result = $cron->run();
        $this->assertSame([25, 'start'], [$result['budget'], $result['source']]);
        $this->assertSame(['update', 'a', 'b'], $result['ran']);
        $this->assertSame(['c', 'd'], $result['deferred']);
        // The next call starts with them, after the first task; then a and b take their turn again.
        $this->order = [];
        $this->travel(5)->minutes();
        $result = $cron->run();
        $this->assertSame(['update', 'c', 'd', 'a'], $this->order, 'c and d first; b (8 s) no longer fits after a');
        $this->assertSame(['b'], $result['deferred']);
        $this->order = [];
        $this->travel(5)->minutes();
        $cron->run();
        $this->assertSame(['update', 'b', 'c', 'd', 'a'], $this->order, 'nobody waits for ever');
    }

    public function test_while_an_upgrade_waits_only_the_release_check_and_the_update_run(): void
    {
        // The files of a new version are there, its migrations not yet (an update uploaded by hand, or one that broke off).
        $this->newFilesInstalled();
        $cron = new Cron([$this->task('update', 1, true), $this->task('mails', 1), $this->task('backup', 1)]);

        $result = $cron->run(probeNow: false);
        $this->assertSame(['update'], $this->order, 'nothing writes with the new code into the database of the old version');
        $this->assertSame(['mails', 'backup'], $result['deferred']);
        $this->assertFalse($result['probe']);

        // After the upgrade the others run again.
        DB::table('migrations')->insert(['migration' => self::LATER_MIGRATION, 'batch' => 99]);
        $this->order = [];
        $this->travel(5)->minutes();
        $cron->run(probeNow: false);
        $this->assertSame(['update', 'mails', 'backup'], $this->order);
    }

    public function test_the_tasks_get_what_is_left_of_the_budget(): void
    {
        $this->travelBack(); // the budget of the tasks runs on the real clock
        CronBudget::update(['measured' => 12]); // budget 20 s (the floor)
        $seen = [];
        $cron = new Cron([new CronTask('a', fn () => usleep(1_000_000)), new CronTask('b', function () use (&$seen) {
            $seen[] = TimeBudget::seconds();
            $seen[] = (new TimeBudget)->remaining();
        })]);
        $this->assertSame(20, $cron->run(probeNow: false)['budget']);
        $this->assertCount(2, $seen);
        $this->assertEqualsWithDelta(19.0, $seen[0], 0.3, '20 s budget, 1 s used by a');
        $this->assertEqualsWithDelta(19.0, $seen[1], 0.3);
        $this->assertNull(TimeBudget::deadline(), 'only within the call');
        $this->assertSame(20.0, TimeBudget::seconds(), 'a request on the command line keeps its own 20 s');
    }

    public function test_the_deadline_of_the_call_reaches_a_command_started_as_its_own_process(): void
    {
        $deadline = microtime(true) + 12;
        putenv(TimeBudget::DEADLINE_ENV.'='.sprintf('%.3f', $deadline));
        try {
            $this->assertEqualsWithDelta(12.0, TimeBudget::seconds(), 0.5);
            putenv(TimeBudget::DEADLINE_ENV.'='.sprintf('%.3f', $deadline - 7200));
            $this->assertNotEqualsWithDelta(0.0, TimeBudget::seconds(), 0.5, 'a stale value (e.g. left in .env) counts for nothing');
        } finally {
            putenv(TimeBudget::DEADLINE_ENV);
        }
    }

    public function test_without_proc_open_the_web_cron_runs_the_tasks_itself_and_the_mails_go_out(): void
    {
        config(['kasmin.cron_mode' => 'auto']);
        Cron::$procOpen = false; // a hoster that switched proc_open() off
        Http::fake(['*' => Http::response([], 200)]);
        Storage::fake('local'); // the nightly backup is due as well
        $this->assertSame('in_process', Cron::mode());
        OutgoingMail::query()->create(['to_address' => 'kim@example.org', 'subject' => 'Your login code', 'html' => '<p>x</p>', 'text' => 'x']);

        $answer = $this->getJson('/system/cron?token='.str_repeat('t', 40))->assertOk()->assertJson(['ok' => true, 'mode' => 'in_process', 'budget' => 25]);
        $this->assertContains('kasmin:mail:send', $answer->json('ran'));
        $this->assertContains('kasmin:continue', $answer->json('ran'));
        $this->assertSame('sent', OutgoingMail::query()->sole()->status, 'before 0.48 only the heartbeat ran');
        $this->assertNotNull(app(SystemStatus::class)->lastSchedulerRun());
        // The system status says which way the tasks run.
        $check = collect(app(SystemStatus::class)->checks())->firstWhere('key', 'cron_budget');
        $this->assertStringContainsString('all tasks run one after the other in the call itself', (string) ($check['detail'] ?? ''));

        Cron::$procOpen = true;
        $this->assertSame(Cron::php() !== null ? 'processes' : 'in_process', Cron::mode());
    }

    /** Links built by tasks in the web cron are on the address of the installation, as on the command line. */
    public function test_the_web_cron_builds_links_on_the_address_of_the_installation(): void
    {
        config(['kasmin.cron_mode' => 'in_process', 'app.url' => 'https://club.example.org']);
        Http::fake(['*' => Http::response([], 200)]);
        Storage::fake('local');
        $this->getJson('http://server.internal/system/cron?token='.str_repeat('t', 40))->assertOk();
        $this->assertSame('https://club.example.org/login', route('login'));
    }

    /** On the command line the public address of the settings counts with its scheme (APP_URL said http). */
    public function test_the_command_line_builds_links_with_the_scheme_of_the_public_address(): void
    {
        config(['app.url' => 'http://localhost']);
        Settings::set('public_url', 'https://club.example.org');
        RuntimeSettings::apply();
        $this->assertSame('https://club.example.org/login', route('login'));
    }

    public function test_every_task_of_kasmin_is_in_the_list_and_the_scheduler_has_one_entry(): void
    {
        $names = array_map(fn (CronTask $t) => $t->name, CronTasks::all());
        $this->assertSame(['kasmin-release-check', 'kasmin-auto-update'], array_map(fn (CronTask $t) => $t->name, array_values(array_filter(CronTasks::all(), fn (CronTask $t) => $t->first))));
        foreach ($names as $name) {
            if (str_starts_with($name, 'kasmin:')) {
                $this->assertArrayHasKey($name, Artisan::all(), $name);
            }
        }
        $events = app(Schedule::class)->events();
        $this->assertCount(1, $events);
        $this->assertSame('kasmin-cron', $events[0]->description);
        // The documentation lists every task (de/en) – in the page of the cron job under "Installation".
        foreach (['docs/installation/cron.md', 'docs/de/installation/cron.md'] as $doc) {
            $text = (string) file_get_contents(base_path($doc));
            foreach ($names as $name) {
                $this->assertStringContainsString('`'.$name.'`', $text, $doc.' names '.$name);
            }
        }
    }

    public function test_the_daily_measurement_waits_until_the_cap_when_the_hoster_does_not_stop_it(): void
    {
        $this->calls(5);
        $cron = new Cron([$this->task('a', 2)]);
        $result = $cron->run();
        $this->assertTrue($result['probe']);
        // It waited until 80 % of the 5 minutes: 240 s; no stop – the cap is the budget.
        $state = CronBudget::state();
        $this->assertSame([null, 240, 240, 'cap'], [$state['measured'] ?? null, $state['reached'] ?? null, $state['budget'] ?? null, $state['source'] ?? null]);
        $this->assertSame('no stop measured up to the cap – the cron job runs every 5 min., so a call ends after 240 s', SystemStatus::budgetText(CronBudget::report()));
        $this->assertNull(DB::table('system_meta')->where('key', CronBudget::key(CronBudget::PROBE_KEY, CronCaller::CommandLine))->value('value'));
        $this->assertSame(0, DB::table('system_meta')->where('key', 'like', Cron::RUN_PREFIX.'%')->count(), 'the call finished');
        $audit = AuditEvent::query()->where('action', 'system.cron_budget_changed')->sole();
        $this->assertEquals(['budget' => [25, 240]], $audit->changes);

        // Once a day: not again the same day; the next day in its first quiet call.
        $this->travel(5)->minutes();
        $this->assertFalse($cron->run()['probe']);
        $this->travelTo(Carbon::parse('2027-03-11 00:01'));
        $this->calls(5);
        $this->assertTrue($cron->run()['probe']);
        $this->assertCount(2, CronBudget::report()['history']);
    }

    public function test_a_call_every_minute_waits_at_most_48_seconds(): void
    {
        $this->calls(1);
        $this->assertSame([60, 48], [CronBudget::interval(), CronBudget::cap()]);
        (new Cron([]))->run();
        $this->assertSame(48, CronBudget::current()['seconds']);
        $this->assertSame('no stop measured up to the cap – the cron job runs every 1 min., so a call ends after 48 s', SystemStatus::budgetText(CronBudget::report()));
    }

    public function test_the_hoster_that_stops_the_call_sets_the_budget_ten_percent_below(): void
    {
        $this->calls(5);
        $ticks = 0;
        CronBudget::$sleep = function (int $seconds) use (&$ticks) {
            $this->travel($seconds)->seconds();
            if (++$ticks === 32) {
                // the hoster stops the process: the last second noted is 2 s of the task + 31 s of waiting = 33 s
                throw new RuntimeException('the hoster stops the process');
            }
        };
        $cron = new Cron([$this->task('a', 2)]);
        try {
            $cron->run();
            $this->fail('the probe was not stopped');
        } catch (RuntimeException) {
        }
        CronBudget::$sleep = fn (int $seconds) => $this->travel($seconds)->seconds();
        $this->travel(5)->minutes();
        $result = (new Cron([$this->task('a', 2)]))->run();
        $this->assertFalse($result['probe'], 'measured today');
        $this->assertSame([29, 'measured'], [$result['budget'], $result['source']], '33 s minus 10 %, rounded down');
        $this->assertSame(33, CronBudget::state()['measured'] ?? null);
        $this->assertSame('the hoster stops a call after 33 s → budget 29 s', SystemStatus::budgetText(CronBudget::report()));
        $this->assertTrue(CronBudget::report()['history'][0]['stopped']);
        $this->assertFalse(CronBudget::state()['request'] ?? false, 'a stopped probe is no unexpected stop');
        $this->assertSame(1, AuditEvent::query()->where('action', 'system.cron_budget_changed')->count());
    }

    public function test_only_a_quiet_call_measures_and_a_call_stopped_unexpectedly_measures_again_at_once(): void
    {
        $this->calls(5);
        $mail = OutgoingMail::query()->create(['to_address' => 'kim@example.org', 'subject' => 'S', 'html' => 'x', 'text' => 'x', 'send_after' => now()->addHour()]);
        $cron = new Cron([$this->task('a', 1)]);
        $this->assertTrue(Cron::quiet(), 'a mail for later does not count');
        $mail->update(['send_after' => null]);
        $this->assertFalse(Cron::quiet());
        $this->assertFalse($cron->run()['probe'], 'a mail waits: no measurement');
        $mail->update(['status' => 'sent']);
        CronBudget::update(['measured' => 33, 'measured_at' => now()->subHours(2)->toIso8601String()]);
        CronBudget::update(['measured_at' => now()->toIso8601String()]); // measured today

        // A call that ended without finishing (its mark is still there, long after its budget): measured again at once,
        // also in a call that is not quiet – unless the last measurement is younger than an hour.
        DB::table('system_meta')->insert(['key' => Cron::RUN_PREFIX.'gone', 'value' => json_encode(['caller' => 'cli', 'started' => now()->subMinutes(5)->getTimestamp(), 'budget' => 29, 'probe' => false]), 'created_at' => now(), 'updated_at' => now()]);
        $this->assertFalse($cron->run()['probe'], 'the last measurement is younger than an hour');
        $this->travel(2)->hours();
        DB::table('system_meta')->insert(['key' => Cron::RUN_PREFIX.'gone', 'value' => json_encode(['caller' => 'cli', 'started' => now()->subMinutes(5)->getTimestamp(), 'budget' => 29, 'probe' => false]), 'created_at' => now(), 'updated_at' => now()]);
        $mail->update(['status' => 'queued']);
        $this->calls(5);
        $result = $cron->run(probeNow: false);
        $this->assertTrue($result['probe']);
        $this->assertSame('stopped', CronBudget::state()['request'] ?? null);
        // A call that runs right now (within its budget) is not taken for stopped.
        DB::table('system_meta')->insert(['key' => Cron::RUN_PREFIX.'busy', 'value' => json_encode(['caller' => 'cli', 'started' => now()->getTimestamp(), 'budget' => 29, 'probe' => false]), 'created_at' => now(), 'updated_at' => now()]);
        CronBudget::update(['request' => null]);
        $cron->run(probeNow: false);
        $this->assertNull(CronBudget::report()['request']);
        $this->assertSame(1, DB::table('system_meta')->where('key', Cron::RUN_PREFIX.'busy')->count());
    }

    public function test_the_limit_of_php_that_cannot_be_lifted_bounds_the_budget(): void
    {
        CronBudget::update(['reached' => 240, 'max_execution_time' => 30, 'time_limit' => false]);
        $this->calls(5);
        $this->assertSame(['seconds' => 27, 'source' => 'php'], CronBudget::current());
        $this->assertSame('max_execution_time is 30 s and cannot be lifted (no set_time_limit()) → budget 27 s', SystemStatus::budgetText(CronBudget::report() + ['max_execution_time' => 30]));
        CronBudget::update(['time_limit' => true]);
        $this->assertSame(['seconds' => 240, 'source' => 'cap'], CronBudget::current(), 'lifted by the call itself');
        CronBudget::update(['reached' => null, 'measured' => 400]);
        $this->assertSame(['seconds' => 240, 'source' => 'cap'], CronBudget::current(), 'never more than the cap');
        $this->calls(15);
        $this->assertSame(['seconds' => 300, 'source' => 'cap'], CronBudget::current(), 'and never more than 5 minutes');
    }

    public function test_the_web_cron_answers_first_and_measures_after_the_answer(): void
    {
        $this->calls(5);
        app()->instance(Cron::class, new Cron([$this->task('a', 1)]));
        $answer = $this->getJson('/system/cron?token='.str_repeat('t', 40))->assertOk()->assertJson(['ok' => true, 'probe' => true]);
        $this->assertSame(240, CronBudget::state()['reached'] ?? null, 'measured after the answer was sent');
        // Apache with mod_php has no fastcgi_finish_request() – the length of the answer and "Connection:
        // close" tell the cron service that the answer is complete, while the probe goes on.
        $this->assertSame((string) strlen((string) $answer->getContent()), $answer->headers->get('Content-Length'));
        $this->assertSame('close', $answer->headers->get('Connection'));

        // A call without a measurement answers as usual.
        $this->travel(5)->minutes();
        $answer = $this->getJson('/system/cron?token='.str_repeat('t', 40))->assertOk()->assertJson(['probe' => false]);
        $this->assertNotSame('close', $answer->headers->get('Connection'));
    }

    public function test_a_web_cron_call_through_cloudflare_answers_within_its_hundred_seconds(): void
    {
        // Cloudflare ends a request without an answer after 100 s; the tasks run before the answer.
        $this->calls(5);
        CronBudget::update(['reached' => 240, 'measured_at' => now()->toIso8601String()], CronCaller::Web);
        Settings::set(CloudflareIps::LIST, (string) json_encode(['173.245.48.0/20']));
        app()->instance(Cron::class, new Cron([$this->task('a', 1)]));
        $this->withServerVariables(['REMOTE_ADDR' => '173.245.48.10'])->getJson('/system/cron?token='.str_repeat('t', 40))->assertOk()
            ->assertJson(['ok' => true, 'budget' => ProxyMonitor::CLOUDFLARE_BUDGET, 'source' => 'proxy']);
        $this->assertSame(240, CronBudget::current(caller: CronCaller::Web)['seconds'], 'the measurement stays');
        $this->travel(5)->minutes();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.4'])->getJson('/system/cron?token='.str_repeat('t', 40))->assertOk()->assertJson(['budget' => 240]);
    }

    /** A probe ended by something else (a restart of PHP-FPM) right after it began. */
    public function test_a_probe_stopped_after_a_second_does_not_leave_a_budget_of_a_second(): void
    {
        $this->calls(5);
        DB::table('system_meta')->insert(['key' => CronBudget::key(CronBudget::PROBE_KEY, CronCaller::CommandLine), 'created_at' => now(), 'updated_at' => now(),
            'value' => json_encode(['started' => now()->subMinutes(5)->getTimestamp(), 'tick' => now()->subMinutes(5)->getTimestamp() + 1, 'cap' => 240])]);
        $result = (new Cron([$this->task('a', 1)]))->run(probeNow: false);
        $this->assertSame(1, CronBudget::state()['measured'] ?? null, 'the measurement is kept as it was');
        $this->assertSame([CronBudget::MIN_SECONDS, 'measured'], [$result['budget'], $result['source']], 'but the budget never goes below 10 s');
        $this->assertSame(['a'], $result['ran']);
    }

    /** With a budget too small for every task, the daily measurement must still come (it set it right). */
    public function test_the_daily_measurement_also_comes_when_tasks_wait_for_the_next_call(): void
    {
        $this->calls(5);
        CronBudget::update(['measured' => 12, 'measured_at' => now()->subDay()->toIso8601String()]); // budget 20 s (the floor)
        $result = (new Cron([$this->task('a', 17), $this->task('b', 8)]))->run();
        $this->assertSame(['b'], $result['deferred']);
        $this->assertTrue($result['probe'], 'quiet: nothing waits but a task of the cron job itself');
        $this->assertSame([240, 'cap'], [CronBudget::current()['seconds'], CronBudget::current()['source']]);
    }

    /** Calls that overlap a probe (a second cron service, many calls with the token) start no second one. */
    public function test_only_one_probe_runs_at_a_time(): void
    {
        $this->calls(5);
        $other = Cache::lock(Cron::PROBE_LOCK, 330);
        $this->assertTrue($other->get(), 'a probe of another call runs');
        $this->assertFalse((new Cron([]))->run()['probe']);
        $this->assertFalse(isset(CronBudget::state()['measured_at']));
        CronBudget::requestMeasurement('Ada');
        $this->assertFalse((new Cron([]))->run()['probe'], 'also not when asked for');
        $other->release();
        $this->assertTrue((new Cron([]))->run()['probe']);
        // The probe gave its lock back.
        CronBudget::requestMeasurement('Ada');
        $this->travel(5)->minutes();
        $this->assertTrue((new Cron([]))->run()['probe']);
    }

    /** In the call itself, a task that fails inside its own transaction must not take the others along. */
    public function test_a_task_that_fails_inside_a_transaction_leaves_none_open(): void
    {
        $level = DB::transactionLevel();
        $cron = new Cron([
            new CronTask('broken', function () {
                DB::beginTransaction();
                DB::table('system_meta')->insert(['key' => 'broken', 'value' => 'x', 'created_at' => now(), 'updated_at' => now()]);
                throw new RuntimeException('the task fails');
            }),
            new CronTask('fine', fn () => DB::table('system_meta')->insert(['key' => 'fine', 'value' => 'y', 'created_at' => now(), 'updated_at' => now()])),
        ]);
        $result = $cron->run(probeNow: false);
        $this->assertSame([['fine'], ['broken']], [$result['ran'], $result['failed']]);
        $this->assertSame($level, DB::transactionLevel(), 'no transaction left open');
        $this->assertNull(DB::table('system_meta')->where('key', 'broken')->value('value'));
        $this->assertSame('y', DB::table('system_meta')->where('key', 'fine')->value('value'));
    }

    /** In the call itself, the tasks after the first wait for a fresh call when half the memory is used. */
    public function test_in_the_call_itself_tasks_wait_for_the_next_call_when_memory_runs_short(): void
    {
        $tasks = [$this->task('update', 0, true), $this->task('a', 1), $this->task('b', 1), $this->task('c', 1)];
        Requirements::$assumedLimit = '1G';
        $this->assertSame(['update', 'a', 'b', 'c'], (new Cron($tasks))->run(probeNow: false)['ran']);
        Requirements::$assumedLimit = max(1, intdiv(memory_get_usage(), 1048576)).'M'; // more than half of it is used
        $this->order = [];
        $result = (new Cron($tasks))->run(probeNow: false);
        $this->assertSame(['update', 'a'], $this->order, 'the first task after the update always runs');
        $this->assertSame(['b', 'c'], $result['deferred']);
        $this->order = [];
        (new Cron($tasks))->run(probeNow: false);
        $this->assertSame(['update', 'b'], $this->order, 'the next call starts with them');
        // Commands started as their own PHP processes have memory of their own.
        Cron::$procOpen = true;
        config(['kasmin.cron_mode' => 'auto']);
        if (Cron::mode() === 'processes') {
            $this->order = [];
            (new Cron($tasks))->run(probeNow: false);
            $this->assertSame(['update', 'c', 'a', 'b'], $this->order);
        }
    }

    public function test_administrators_see_the_budget_and_ask_for_a_measurement(): void
    {
        $this->calls(5);
        CronBudget::update(['measured' => 33, 'measured_at' => now()->toIso8601String(), 'max_execution_time' => 30, 'time_limit' => true, 'mode' => 'processes',
            'history' => [['at' => now()->toIso8601String(), 'seconds' => 33, 'stopped' => true, 'cap' => 240]]]);
        $admin = $this->admin();
        $this->actingAs($admin);
        Livewire::test(SystemStatusPage::class)
            ->assertSee('the hoster stops a call after 33 s → budget 29 s')->assertSee('Time between calls: 5 min. (cap 240 s)')
            ->assertSee('max_execution_time in the cron call: 30 s')->assertSee('Every task runs as its own PHP command.')
            ->assertSee('stopped after 33 s')
            ->call('measureCron')->assertNotified(__('system.cron_budget.requested'))
            ->assertSee('Measurement asked for: runs with the next call of the cron job.');
        $this->assertSame('manual', CronBudget::state()['request'] ?? null);
        $this->assertSame(1, AuditEvent::query()->where('action', 'system.cron_measure_requested')->where('actor_id', $admin->id)->count());

        // The next call measures, also when it is not quiet – once Kasmin knows the time between calls; the request is then done.
        OutgoingMail::query()->create(['to_address' => 'kim@example.org', 'subject' => 'S', 'html' => 'x', 'text' => 'x']);
        DB::table('system_meta')->where('key', CronBudget::key(CronBudget::CALLS_KEY, CronCaller::CommandLine))->delete();
        $this->assertFalse((new Cron([]))->run()['probe'], 'the cap would not be known');
        $this->assertSame('manual', CronBudget::report()['request'], 'the request waits');
        $this->calls(5);
        $this->assertTrue((new Cron([]))->run()['probe']);
        $this->assertNull(CronBudget::report()['request']);
    }

    /** The budget never goes below 20 s; a hoster that stops calls earlier gets a red notice to forward. */
    public function test_a_hoster_that_stops_calls_before_twenty_seconds_gets_a_red_notice_to_forward(): void
    {
        $this->calls(5);
        CronCaller::Web->seen(); // the calls of this installation come through the address
        // Confirmed – two measurements in a row stopped below 20 s.
        $stop = fn (int $seconds, int $hoursAgo) => ['at' => now()->subHours($hoursAgo)->toIso8601String(), 'seconds' => $seconds, 'stopped' => true, 'cap' => 240];
        CronBudget::update(['measured' => 14, 'measured_at' => now()->toIso8601String(), 'history' => [$stop(14, 0), $stop(13, 1)]]);
        $this->assertSame(['seconds' => 20, 'source' => 'measured'], CronBudget::current(), '14 s minus 10 % would be 12 s');
        $this->assertSame(14, CronBudget::tooShort());
        $check = collect(app(SystemStatus::class)->checks())->firstWhere('key', 'cron_too_short');
        $this->assertNotNull($check);
        $this->assertSame('error', $check['status']);
        $this->assertStringContainsString('after 14 s – Kasmin needs at least 30 s per call', $check['detail']);
        $this->assertStringContainsString(url('/system/cron').' every 5 minutes', $check['forward']);
        $this->assertStringContainsString('after about 14 seconds', $check['forward']);
        $this->assertStringNotContainsString('token', $check['forward'], 'the secret of the address stays out of the text');

        app(SystemStatus::class)->notify(app(SystemNotifications::class));
        $notification = SystemNotification::query()->where('key', 'cron_too_short')->firstOrFail();
        $this->assertSame('danger', $notification->level);
        $this->assertNull($notification->resolved_at);
        $this->assertStringContainsString('nach etwa 14 Sekunden ab', (string) ($notification->message['de'] ?? ''));

        $admin = $this->admin();
        $this->actingAs($admin);
        Livewire::test(SystemStatusPage::class)->assertSee('Text for the hoster')->assertSee('after about 14 seconds');
        // For the command line the text names the command line, not the address.
        $text = SystemStatus::hosterText(14, caller: CronCaller::CommandLine);
        $this->assertStringContainsString('php artisan schedule:run', $text);
        $this->assertStringNotContainsString('/system/cron', $text);

        // A measurement of 25 s meets the floor: no notice; PHP's own limit that cannot be lifted counts as well.
        CronBudget::update(['measured' => 25]);
        $this->assertNull(CronBudget::tooShort());
        app(SystemStatus::class)->notify(app(SystemNotifications::class));
        $this->assertNotNull(SystemNotification::query()->where('key', 'cron_too_short')->value('resolved_at'));
        $this->assertNull(collect(app(SystemStatus::class)->checks())->firstWhere('key', 'cron_too_short'));
        CronBudget::update(['max_execution_time' => 15, 'time_limit' => false]);
        $this->assertSame(15, CronBudget::tooShort());
        CronBudget::update(['time_limit' => true]);
        $this->assertNull(CronBudget::tooShort(), 'the call lifts it itself');
    }

    /** A probe that the hoster stopped after $seconds, read by the next call. */
    private function stoppedProbe(int $seconds): void
    {
        $started = now()->subMinutes(5)->getTimestamp();
        DB::table('system_meta')->updateOrInsert(['key' => CronBudget::key(CronBudget::PROBE_KEY, CronCaller::CommandLine)], ['created_at' => now(), 'updated_at' => now(),
            'value' => json_encode(['started' => $started, 'tick' => $started + $seconds, 'cap' => 240])]);
        CronBudget::readStoppedProbe();
    }

    /** A single measurement below 20 s is measured again an hour later; only a confirmation is red and mailed. */
    public function test_a_single_measurement_below_twenty_seconds_is_measured_again_after_an_hour(): void
    {
        Mail::fake();
        $this->calls(5);
        $this->admin();
        $this->stoppedProbe(12);
        $state = CronBudget::state();
        $this->assertSame(12, $state['measured'] ?? null);
        $this->assertSame('confirm', $state['request'] ?? null);
        $this->assertIsString($state['confirm_at'] ?? null);
        $this->assertSame('2027-03-10T11:00:00+00:00', Carbon::parse($state['confirm_at'])->utc()->toIso8601String());
        $this->assertNull(CronBudget::tooShort(), 'not yet');
        $this->assertSame(12, CronBudget::unconfirmedShort()['seconds'] ?? null);
        $this->assertNull(collect(app(SystemStatus::class)->checks())->firstWhere('key', 'cron_too_short'));
        $detail = collect(app(SystemStatus::class)->checks())->firstWhere('key', 'cron_budget')['detail'] ?? null;
        $this->assertIsString($detail);
        $this->assertStringContainsString('One measurement ended after 12 s', $detail);
        $this->assertStringContainsString('Kasmin measures again at '.Carbon::parse('2027-03-10 11:00')->isoFormat('LT'), $detail);
        app(SystemStatus::class)->notify(app(SystemNotifications::class));
        $this->assertFalse(SystemNotification::query()->where('key', 'cron_too_short')->exists(), 'no mail to the administrators');
        $this->assertTrue(AuditEvent::query()->where('action', 'system.cron_budget_short_once')->exists());

        // Not before the hour – also not by the first quiet call of the next day.
        $this->travel(59)->minutes();
        $this->assertFalse(CronBudget::measureNow(true));
        $this->travel(1)->minutes();
        $this->calls(5);
        $this->assertTrue(CronBudget::measureNow(false), 'an hour later, also in a call that is not quiet');

        // Confirmed: red, and the administrators are told.
        $this->stoppedProbe(13);
        $this->assertSame(13, CronBudget::tooShort());
        $this->assertNull(CronBudget::unconfirmedShort());
        $confirmed = CronBudget::state();
        $this->assertNull($confirmed['request'] ?? null);
        $this->assertSame('error', collect(app(SystemStatus::class)->checks())->firstWhere('key', 'cron_too_short')['status'] ?? null);
        app(SystemStatus::class)->notify(app(SystemNotifications::class));
        $this->assertNull(SystemNotification::query()->where('key', 'cron_too_short')->value('resolved_at'));

        // Not confirmed: the second measurement reaches 33 s – nothing red, no new measurement waits.
        CronBudget::update(['history' => [], 'measured' => null]);
        $this->stoppedProbe(9);
        $this->travel(61)->minutes();
        $this->stoppedProbe(33);
        $this->assertNull(CronBudget::tooShort());
        $this->assertNull(CronBudget::unconfirmedShort());
        $after = CronBudget::state();
        $this->assertNull($after['request'] ?? null);
    }

    /**
     * A single short measurement stored by 0.60 has no request "confirm" and no confirm_at. It is
     * measured again an hour after it – not only with the first quiet call of the next day – and the page names that time,
     * not "now" over and over.
     */
    public function test_a_short_measurement_from_before_the_update_is_measured_again_an_hour_after_it(): void
    {
        $this->calls(5);
        $measuredAt = now()->subMinutes(30);
        CronBudget::update(['measured' => 12, 'reached' => null, 'measured_at' => $measuredAt->toIso8601String(), 'request' => null, 'requested_by' => null,
            'history' => [['at' => $measuredAt->toIso8601String(), 'seconds' => 12, 'stopped' => true, 'cap' => 240]]]);

        $this->assertNull(CronBudget::tooShort());
        $once = CronBudget::unconfirmedShort();
        $this->assertNotNull($once);
        $this->assertSame('2027-03-10T10:30:00+00:00', $once['again_at']->utc()->toIso8601String());
        $this->assertFalse(CronBudget::measureNow(false), 'not before the hour');
        $this->travel(30)->minutes();
        $this->calls(5);
        $this->assertTrue(CronBudget::measureNow(false), 'an hour after the measurement, the same day');
    }

    /** "php" at the hoster is another version or php-cgi – the tasks run in the call itself, with a warning. */
    public function test_a_wrong_php_for_the_command_line_runs_the_tasks_in_the_call_itself(): void
    {
        config(['kasmin.cron_mode' => 'auto']);
        Cron::$procOpen = true;
        $asked = 0;
        $answer = 'cgi-fcgi 7.4';
        Cron::$phpAnswer = function (string $path) use (&$asked, &$answer) {
            $asked++;

            return $answer;
        };
        try {
            $this->assertSame('in_process', Cron::mode());
            $result = (new Cron([$this->task('a', 1)]))->run(probeNow: false);
            $this->assertSame(['in_process', ['a']], [$result['mode'], $result['ran']]);
            $this->assertSame(1, $asked, 'checked once, then known for a day');
            $check = collect(app(SystemStatus::class)->checks())->firstWhere('key', 'cron_php');
            $this->assertNotNull($check);
            $this->assertSame('warning', $check['status']);
            $this->assertStringContainsString('is PHP 7.4 (cgi-fcgi), not PHP '.PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION.' for the command line', $check['detail']);
            $this->assertStringContainsString('PHP_BINARY=', $check['detail']);

            // Another version for the command line, or no answer at all, is just as wrong.
            $this->travel(25)->hours();
            $answer = 'cli 7.4';
            $this->assertFalse(Cron::checkPhp()['ok']);
            $this->travel(25)->hours();
            $answer = null;
            $this->assertFalse(Cron::checkPhp()['ok']);
            (new Cron([]))->run(probeNow: false);
            $check = collect(app(SystemStatus::class)->checks())->firstWhere('key', 'cron_php');
            $this->assertIsArray($check);
            $this->assertStringContainsString('does not answer', (string) $check['detail']);

            // The hoster switched it: the next check (a day later) finds the right PHP, the commands run as processes again.
            $answer = 'cli '.PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;
            $this->travel(25)->hours();
            $this->assertTrue(Cron::checkPhp()['ok']);
            $this->assertSame('processes', Cron::mode());
            $this->assertSame(4, $asked);
            CronBudget::update(['mode' => 'processes']);
            $this->assertNull(collect(app(SystemStatus::class)->checks())->firstWhere('key', 'cron_php'));
        } finally {
            Cron::$phpAnswer = null;
        }
    }

    /** A call busy with one long task gives signs of life – only a call that went silent counts as stopped. */
    public function test_a_call_busy_with_a_long_task_is_no_stop_of_the_hoster(): void
    {
        $this->calls(5);
        CronBudget::update(['measured' => 33, 'measured_at' => now()->subHours(2)->toIso8601String()]);
        $alive = [];
        $long = new CronTask('long', function () use (&$alive) {
            for ($i = 0; $i < 12; $i++) { // 12 blocks of 20 s: four minutes, long after the budget of 29 s
                $this->travel(20)->seconds();
                (new TimeBudget(1000))->over();
            }
            $alive = array_map(fn ($v) => json_decode((string) $v, true)['alive'] ?? null, DB::table('system_meta')->where('key', 'like', Cron::RUN_PREFIX.'%')->pluck('value')->all());
        });
        $cron = new Cron([$long]);
        $cron->run(probeNow: false);
        $this->assertSame([now()->getTimestamp()], $alive, 'the mark of the call was alive at the end of the task');
        $this->assertNull(CronBudget::report()['request'], 'the call ended normally: nothing to measure');

        // A call that is still busy (alive 30 s ago, budget long over) is left alone by the next one ...
        DB::table('system_meta')->insert(['key' => Cron::RUN_PREFIX.'busy', 'created_at' => now(), 'updated_at' => now(),
            'value' => json_encode(['caller' => 'cli', 'started' => now()->subMinutes(10)->getTimestamp(), 'budget' => 29, 'probe' => false, 'alive' => now()->subSeconds(30)->getTimestamp()])]);
        (new Cron([]))->run(probeNow: false);
        $this->assertNull(CronBudget::report()['request']);
        $this->assertSame(1, DB::table('system_meta')->where('key', Cron::RUN_PREFIX.'busy')->count());
        // ... but once it has been silent for longer than 90 s, the hoster stopped it: measured again.
        $this->travel(2)->minutes();
        (new Cron([]))->run(probeNow: false);
        $this->assertSame('stopped', CronBudget::report()['request']);
        $this->assertSame(0, DB::table('system_meta')->where('key', Cron::RUN_PREFIX.'busy')->count());
    }

    /** The real check (no stand-in): php-cgi knows no "-r" – it is named as php-cgi, not as a PHP that does not answer. */
    public function test_the_check_tells_php_cgi_from_the_php_for_the_command_line(): void
    {
        $cgi = dirname(PHP_BINARY).'/php-cgi';
        if (! is_executable($cgi)) {
            $this->markTestSkipped('No php-cgi next to the PHP of the tests.');
        }
        $version = PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;
        putenv('PHP_BINARY='.$cgi);
        $check = Cron::checkPhp();
        $this->assertSame([$cgi, 'cgi-fcgi', $version, false], [$check['path'], $check['sapi'], $check['version'], $check['ok']]);
        $this->assertStringContainsString('is PHP '.$version.' (cgi-fcgi)', SystemStatus::phpText($check));

        putenv('PHP_BINARY='.PHP_BINARY); // the path changed: checked again at once
        $check = Cron::checkPhp();
        $this->assertSame([PHP_BINARY, 'cli', $version, true], [$check['path'], $check['sapi'], $check['version'], $check['ok']]);
    }

    /** A PHP that did not answer once (a server under load) is asked again after an hour, not only a day later. */
    public function test_a_php_that_did_not_answer_is_asked_again_after_an_hour(): void
    {
        config(['kasmin.cron_mode' => 'auto']);
        Cron::$procOpen = true;
        $answer = null;
        Cron::$phpAnswer = function () use (&$answer) {
            return $answer;
        };
        $this->assertSame('in_process', Cron::mode());
        $answer = 'cli '.PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;
        $this->travel(30)->minutes();
        $this->assertSame('in_process', Cron::mode(), 'within the hour: the last check counts');
        $this->travel(31)->minutes();
        $this->assertSame('processes', Cron::mode());

        // A wrong answer is no accident: it is kept for a day.
        $answer = 'cgi-fcgi 7.4';
        $this->travel(25)->hours();
        $this->assertSame('in_process', Cron::mode());
        $answer = 'cli '.PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;
        $this->travel(2)->hours();
        $this->assertSame(['in_process', 'cgi-fcgi'], [Cron::mode(), Cron::phpCheck()['sapi'] ?? null], 'the wrong answer still counts');
    }

    /** The warning about the PHP for the command line only stays while it is the reason why the tasks run in the call. */
    public function test_the_php_warning_follows_the_reason_for_running_in_the_call(): void
    {
        config(['kasmin.cron_mode' => 'auto']);
        Cron::$procOpen = true;
        Cron::$phpAnswer = fn () => 'cgi-fcgi 7.4';
        (new Cron([]))->run(probeNow: false);
        $this->assertNotNull(Cron::phpProblem());

        // A PHP_BINARY in .env that is no program: named, not silently ignored.
        putenv('PHP_BINARY=/nowhere/php8.3');
        (new Cron([]))->run(probeNow: false);
        $problem = Cron::phpProblem(); // null would fail the next line
        $this->assertSame('/nowhere/php8.3', $problem['path']);
        $this->assertStringContainsString('(/nowhere/php8.3) does not answer', SystemStatus::phpText($problem));
        putenv('PHP_BINARY');

        // Without proc_open() or with KASMIN_CRON_MODE=in_process the PHP for the command line is no reason any more.
        (new Cron([]))->run(probeNow: false);
        $this->assertNotNull(Cron::phpProblem());
        Cron::$procOpen = false;
        (new Cron([]))->run(probeNow: false);
        $this->assertNull(Cron::phpProblem());
        $this->assertNull(collect(app(SystemStatus::class)->checks())->firstWhere('key', 'cron_php'));
        Cron::$procOpen = true;
        (new Cron([]))->run(probeNow: false);
        $this->assertNotNull(Cron::phpProblem());
        config(['kasmin.cron_mode' => 'in_process']);
        (new Cron([]))->run(probeNow: false);
        $this->assertNull(Cron::phpProblem());
    }
}

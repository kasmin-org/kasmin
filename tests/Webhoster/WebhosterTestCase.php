<?php

namespace Tests\Webhoster;

use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\People\RuleGroupRefresh;
use Closure;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Heavy operations under the limits of a small web hosting (0.45): memory_limit 128 MB and 30 seconds per request – the
 * smallest packages of typical shared hosting. Runs as its own suite (phpunit.webhoster.xml, CI job "Webhoster limits"),
 * one process, on one database file, so that the limit really applies: phpunit.xml sets 2 GB for the other tests, and the
 * processes of ParaTest do not see "php -d". Kasmin's own request for more memory (Requirements::moreMemory()) is refused
 * here, as at a hoster that fixes the limit of the package.
 *
 * measure() runs one operation – what one request or one call of the web cron does – and asserts its peak memory (of
 * the whole test process, which also holds the framework and the test data: stricter than a request) and its time.
 * The results are written to storage/logs/webhoster-limits.md (shown in the summary of the CI job).
 */
abstract class WebhosterTestCase extends TestCase
{
    use DatabaseTruncation;

    /** memory_limit of the smallest packages (all-inkl, STRATO, many others). */
    public const MEMORY_MB = 128;

    /** max_execution_time of most web hosters. */
    public const SECONDS = 30;

    protected function setUp(): void
    {
        set_time_limit(0); // making the database and the test data is not part of a request (measure() sets the limit)
        // At a hoster the compiled code lies in the shared memory of OPcache and does not count towards memory_limit; without
        // it, the code of Laravel and Filament alone takes about 70 MB of the 128 (see phpunit.webhoster.xml).
        $this->assertTrue(function_exists('opcache_get_status') && (bool) ini_get('opcache.enable_cli'), 'Run this suite with php -d opcache.enable_cli=1 (see phpunit.webhoster.xml).');
        parent::setUp();
        // Also when a single test is started with phpunit.xml (2 GB): the limit of the hoster applies. WEBHOSTER_MEMORY_MB
        // lifts it to see how much an operation needs that fails (the assertions stay as they are).
        ini_set('memory_limit', ((int) getenv('WEBHOSTER_MEMORY_MB') ?: self::MEMORY_MB).'M');
        config(['kasmin.memory_raise' => false]);
        // Mails are rendered and sent as at the hoster, then dropped: the array mailer of the tests would keep every mail with
        // its PDFs in the memory of the process, which an SMTP server does not.
        config(['mail.default' => 'log', 'mail.mailers.log.channel' => 'null']);
        $this->travelTo(Carbon::parse('2027-03-15 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
    }

    /**
     * Runs one operation within the limits: PHP's time limit counts from here (set_time_limit, as in a request), the
     * peak memory is measured from here. Returns what the operation returns.
     *
     * @template T
     *
     * @param  Closure(): T  $operation
     * @return T
     */
    protected function measure(string $label, Closure $operation, int $memoryMb = self::MEMORY_MB, float $seconds = self::SECONDS): mixed
    {
        // The people made by factories before are no change of this request (G3): only what the operation marks is recalculated.
        app(RuleGroupRefresh::class)->forget();
        gc_collect_cycles();
        memory_reset_peak_usage();
        $before = memory_get_usage();
        set_time_limit((int) max(self::SECONDS, $seconds));
        $start = hrtime(true);
        $result = $operation();
        $elapsed = (hrtime(true) - $start) / 1e9;
        set_time_limit(0); // preparing the next step is not part of a request
        $peak = memory_get_peak_usage();
        self::report($label, $elapsed, $peak, $peak - $before);
        $this->assertLessThanOrEqual($memoryMb * 1048576, $peak, sprintf('%s: peak memory %.1f MB, allowed %d MB', $label, $peak / 1048576, $memoryMb));
        $this->assertLessThan($seconds, $elapsed, sprintf('%s: %.1f s, allowed %.0f s', $label, $elapsed, $seconds));

        return $result;
    }

    /** A line of text among the measurements (e.g. how much of a task a request managed). */
    protected static function note(string $text): void
    {
        file_put_contents(storage_path('logs/webhoster-limits.md'), '| '.$text." | | | |\n", FILE_APPEND);
    }

    /** One line per measured operation, for the summary of the CI job. */
    private static function report(string $label, float $seconds, int $peak, int $added): void
    {
        $file = storage_path('logs/webhoster-limits.md');
        if (! is_file($file)) {
            file_put_contents($file, "| Operation | Time | Peak memory of the process | Added by the operation |\n|---|---:|---:|---:|\n");
        }
        $line = sprintf("| %s | %.1f s | %.1f MB | %.1f MB |\n", $label, $seconds, $peak / 1048576, $added / 1048576);
        file_put_contents($file, $line, FILE_APPEND); // not to STDERR: PHPUnit takes that as an error of a test in its own process
    }

    /** An administrator, logged in (also for the API: the tokens act for this person). */
    protected function admin(): Person
    {
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $user = self::loginAddress($person->id, 'admin@example.org');
        $this->actingAs($user)->withSession(['two_factor_passed' => true]);

        return $user;
    }

    /**
     * People made by the factory, written in blocks (one transaction each: fast, and little memory).
     *
     * @param  Closure(int): array<string, mixed>  $attributes  attributes of the n-th person (from 0)
     * @return list<int> their ids
     */
    protected function people(int $count, Closure $attributes): array
    {
        $ids = [];
        for ($from = 0; $from < $count; $from += 500) {
            DB::transaction(function () use ($from, $count, $attributes, &$ids) {
                for ($n = $from; $n < min($count, $from + 500); $n++) {
                    $ids[] = (int) Person::factory()->create($attributes($n))->id;
                }
            });
        }

        return $ids;
    }
}

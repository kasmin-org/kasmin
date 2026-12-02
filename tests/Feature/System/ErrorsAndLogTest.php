<?php

namespace Tests\Feature\System;

use App\Support\Install\Defaults;
use App\Support\System\SystemStatus;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use Throwable;

/**
 * P08 and P20 (0.46.2): database errors are logged without the values of the query, the log of a production installation
 * rotates daily at level warning, and the system status warns about error details (APP_DEBUG) in production.
 */
class ErrorsAndLogTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'robin.secret@example.org';

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        Http::fake(['*' => Http::response([], 404)]);
    }

    /** @return list<MessageLogged> */
    private function logged(callable $action): array
    {
        $messages = [];
        Event::listen(MessageLogged::class, function (MessageLogged $m) use (&$messages): void {
            $messages[] = $m;
        });
        $action();

        return $messages;
    }

    private function failingQuery(): QueryException
    {
        try {
            DB::select('select * from table_that_does_not_exist where email = ? and name = ?', [self::SECRET, 'Robin Secret']);
        } catch (QueryException $e) {
            return $e;
        }
        $this->fail('the query did not fail');
    }

    public function test_a_database_error_is_logged_without_the_values_of_the_query(): void
    {
        $e = $this->failingQuery();
        $this->assertStringContainsString(self::SECRET, $e->getMessage(), 'Laravel puts the values into the message');

        $messages = $this->logged(fn () => report($e));
        $this->assertCount(1, $messages);
        $text = $messages[0]->message.' '.json_encode($messages[0]->context, JSON_UNESCAPED_SLASHES);
        $this->assertSame('error', $messages[0]->level);
        $this->assertStringNotContainsString(self::SECRET, $text);
        $this->assertStringNotContainsString('Robin Secret', $text);
        $this->assertStringContainsString('Database error (SQLSTATE', $text);
        $this->assertStringContainsString('table_that_does_not_exist where email = ? and name = ?', $text);
        $this->assertStringContainsString('tests/Feature/System/ErrorsAndLogTest.php:', $text, 'where it happened');
        foreach ($messages[0]->context as $value) {
            $this->assertNotInstanceOf(Throwable::class, $value, 'no exception (with its message) in the context');
        }
    }

    public function test_the_error_of_the_server_is_logged_without_the_value_it_repeats(): void
    {
        DB::table('system_meta')->insert(['key' => self::SECRET, 'value' => 'x']);
        try {
            DB::table('system_meta')->insert(['key' => self::SECRET, 'value' => 'y']); // the key is unique
            $this->fail('no duplicate error');
        } catch (QueryException $e) {
            $messages = $this->logged(fn () => report($e));
        }
        $this->assertStringNotContainsString(self::SECRET, $messages[0]->message.' '.json_encode($messages[0]->context));
        $this->assertStringContainsString('insert into', $messages[0]->message);
    }

    public function test_an_error_in_a_request_is_logged_without_the_values(): void
    {
        $this->app['router']->get('/test-query-error', fn () => DB::select('select * from table_that_does_not_exist where email = ?', [self::SECRET]));
        $messages = $this->logged(fn () => $this->get('/test-query-error')->assertStatus(500));
        $this->assertNotSame([], $messages);
        foreach ($messages as $message) {
            $this->assertStringNotContainsString(self::SECRET, $message->message.' '.json_encode($message->context));
        }
    }

    public function test_the_log_of_a_production_installation_rotates_daily_at_level_warning(): void
    {
        $config = fn (string $env, array $vars = []) => $this->loggingConfig(['APP_ENV' => $env] + $vars);
        $production = $config('production');
        $this->assertSame(['daily'], $production['channels']['stack']['channels']);
        $this->assertSame('warning', $production['channels']['daily']['level']);
        $this->assertSame('warning', $production['channels']['single']['level']);
        $local = $config('local');
        $this->assertSame(['single'], $local['channels']['stack']['channels']);
        $this->assertSame('debug', $local['channels']['single']['level']);
        $this->assertSame('debug', $config('production', ['LOG_LEVEL' => 'debug'])['channels']['daily']['level'], '.env wins');
    }

    /**
     * config/logging.php as it is read with these variables.
     *
     * @param  array<string, string>  $vars
     * @return array<string, mixed>
     */
    private function loggingConfig(array $vars): array
    {
        $keys = ['APP_ENV', 'LOG_STACK', 'LOG_LEVEL'];
        $before = array_map(fn (string $key) => [$_ENV[$key] ?? null, $_SERVER[$key] ?? null, getenv($key)], array_combine($keys, $keys));
        try {
            foreach ($keys as $key) {
                unset($_ENV[$key], $_SERVER[$key]);
                putenv($key);
                if (isset($vars[$key])) {
                    $_ENV[$key] = $_SERVER[$key] = $vars[$key];
                    putenv($key.'='.$vars[$key]);
                }
            }

            return require config_path('logging.php');
        } finally {
            foreach ($before as $key => [$env, $server, $get]) {
                unset($_ENV[$key], $_SERVER[$key]);
                putenv($key);
                if ($env !== null) {
                    $_ENV[$key] = $env;
                }
                if ($server !== null) {
                    $_SERVER[$key] = $server;
                }
                if ($get !== false) {
                    putenv($key.'='.$get);
                }
            }
        }
    }

    public function test_the_system_status_warns_about_error_details_and_a_log_without_rotation_in_production(): void
    {
        /** @return array<string, string> */
        $keys = fn (): array => array_map('strval', array_column(app(SystemStatus::class)->checks(), 'status', 'key'));
        config(['app.debug' => true, 'app.url' => 'http://localhost']);
        $this->assertArrayNotHasKey('debug', $keys(), 'on this computer, not in production');

        config(['app.url' => 'https://camp.example.org']);
        $this->assertSame('warning', $keys()['debug'] ?? null, 'reachable from outside: a copied .env.example says local');

        $this->app['env'] = 'production';
        config(['app.debug' => false, 'logging.default' => 'stack', 'logging.channels.stack.channels' => ['single'], 'logging.channels.single.level' => 'debug']);
        $checks = collect(app(SystemStatus::class)->checks())->keyBy('key');
        $this->assertArrayNotHasKey('debug', $checks->all());
        $this->assertSame('warning', $checks['log']['status'] ?? null);
        $this->assertStringContainsString('LOG_STACK=daily', (string) $checks['log']['detail']);

        config(['logging.channels.stack.channels' => ['daily'], 'logging.channels.daily.level' => 'debug']);
        $log = collect(app(SystemStatus::class)->checks())->firstWhere('key', 'log');
        $this->assertStringContainsString('LOG_LEVEL=warning', (string) ($log['detail'] ?? ''));

        config(['logging.channels.daily.level' => 'warning']);
        $this->assertArrayNotHasKey('log', $keys());
        config(['app.debug' => true]);
        $after = collect(app(SystemStatus::class)->checks())->firstWhere('key', 'debug');
        $this->assertSame('warning', $after['status'] ?? null);
    }
}

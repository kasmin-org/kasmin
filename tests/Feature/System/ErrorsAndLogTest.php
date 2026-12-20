<?php

namespace Tests\Feature\System;

use App\Models\ExpenseClaim;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Models\Role;
use App\Models\SystemNotification;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\DocumentBookings;
use App\Support\Install\Defaults;
use App\Support\System\DatabaseErrors;
use App\Support\System\SystemStatus;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use PDOException;
use Tests\TestCase;
use Throwable;

/**
 * Database errors are logged without the values of the query, the log of a production installation
 * rotates daily at level warning, and the system status warns about error details (APP_DEBUG) in production.
 */
class ErrorsAndLogTest extends TestCase
{
    use RefreshDatabase;

    private const string SECRET = 'robin.secret@example.org';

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

    /**
     * MariaDB and MySQL repeat a value without escaping its quotes – "Duplicate entry 'o'brien…' for key
     * 'PRIMARY'" – and the masking of quoted texts alone logged "brien.secret@example.org". Shortened values (the server
     * cuts them) and keys of several columns ("7-o'brien") are masked as a whole, too.
     */
    public function test_a_value_with_a_quote_that_the_server_repeats_is_not_logged(): void
    {
        $long = str_repeat("d'Artagnan ", 30);
        foreach ([
            [["o'brien.secret@example.org", 'x'], "Duplicate entry 'o'brien.secret@example.org' for key 'PRIMARY'"],
            [[$long], "Duplicate entry '".substr($long, 0, 64)."' for key 'people_note_unique'"],
            [[7, "o'brien"], "Duplicate entry '7-o'brien' for key 'people_family_name_unique'"],
            [["o'brien x"], "Incorrect integer value: 'o'brien x' for column `kasmin`.`people`.`family_id` at row 1"],
        ] as [$bindings, $error]) {
            $pdo = new PDOException('SQLSTATE[23000]: Integrity constraint violation: 1062 '.$error);
            $pdo->errorInfo = ['23000', 1062, $error];
            $text = DatabaseErrors::describe(new QueryException('mariadb', 'insert into `people` (`note`) values (?)', $bindings, $pdo));
            foreach (['brien', 'Artagnan', 'secret'] as $part) {
                $this->assertStringNotContainsString($part, $text, $error);
            }
            $this->assertStringContainsString('in: insert into `people` (`note`) values (?)', $text);
        }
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

    /**
     * A booking that fails on a database error put the message of the error – the SQL with its values
     * – into the system notification, which is also sent by mail (digest), and the log named the payer. The notification
     * now gives a technical reason only, the log the kind and id of the document and the error without values.
     */
    public function test_a_failed_booking_names_no_values_in_the_notification_or_the_log(): void
    {
        $e = $this->failingQuery();
        $bookings = app(DocumentBookings::class);
        $document = ['payment', ['date' => '01.03.2027', 'payer' => 'Robin Secret'], 'payment id 7'];
        $messages = $this->logged(fn () => (fn () => $this->safely($document, fn () => throw $e))->call($bookings));

        $notice = SystemNotification::query()->where('key', 'accounting_booking')->sole();
        foreach (['de', 'en'] as $locale) {
            $this->assertStringNotContainsString(self::SECRET, $notice->text('message', $locale), $locale);
            $this->assertStringNotContainsString('table_that_does_not_exist', $notice->text('message', $locale), $locale);
        }
        $this->assertStringContainsString('A technical error occurred', $notice->text('message', 'en'));
        $this->assertStringContainsString('Ein technischer Fehler ist aufgetreten', $notice->text('message', 'de'));
        // 0.47.1: kind and date of the document, no name – it is also mailed in the digest.
        $this->assertStringContainsString('Kasmin could not book the payment of 01.03.2027 in the accounting', $notice->text('message', 'en'));
        $this->assertStringContainsString('Kasmin konnte die Zahlung vom 01.03.2027 nicht', $notice->text('message', 'de'));
        foreach (['de', 'en'] as $locale) {
            $this->assertStringNotContainsString('Robin Secret', $notice->text('message', $locale), $locale);
        }
        $this->assertStringContainsString('Robin Secret', implode(' ', $bookings->failures), 'the page Periods still names the document with the payer');

        $this->assertNotSame([], $messages);
        $log = implode("\n", array_map(fn (MessageLogged $m) => $m->message.' '.json_encode($m->context), $messages));
        $this->assertStringNotContainsString(self::SECRET, $log);
        $this->assertStringNotContainsString('Robin Secret', $log, 'no name of a person in the log');
        $this->assertStringContainsString('Accounting: payment id 7 could not be booked: Database error (SQLSTATE', $log);
    }

    /**
     * A deadlock or a locked database inside a nested transaction reaches Kasmin as a DeadlockException that repeats the
     * message of the query, values included: the text of a failed booking (shown on the page of the periods, kept with the
     * run) and its line in the log name no value then either.
     */
    public function test_a_failed_booking_names_no_values_when_the_database_was_locked(): void
    {
        $query = $this->failingQuery();
        $locked = new DeadlockException($query->getMessage(), 0, $query);
        $this->assertStringContainsString(self::SECRET, $locked->getMessage());
        $this->assertStringNotContainsString(self::SECRET, DatabaseErrors::describe($locked));
        $this->assertStringNotContainsString('Robin Secret', DatabaseErrors::describe($locked));
        $this->assertStringStartsWith('Database error (SQLSTATE', DatabaseErrors::describe($locked));
        $this->assertSame('Import failed (caused by: '.DatabaseErrors::describe($query).')', DatabaseErrors::describe(new \RuntimeException('Import failed', 0, $query)));
        $this->assertSame('Nothing of the database', DatabaseErrors::describe(new \RuntimeException('Nothing of the database')));

        $bookings = app(DocumentBookings::class);
        $messages = $this->logged(fn () => (fn () => $this->safely(['payment', ['date' => '01.03.2027', 'payer' => 'Pat Payer'], 'payment id 7'], fn () => throw $locked))->call($bookings));
        $log = implode("\n", array_map(fn (MessageLogged $m) => $m->message.' '.json_encode($m->context), $messages));
        $this->assertStringNotContainsString(self::SECRET, $log.' '.implode(' ', $bookings->failures));
        $this->assertStringNotContainsString('Robin Secret', $log.' '.implode(' ', $bookings->failures));
        $this->assertStringContainsString('Accounting: payment id 7 could not be booked: Database error (SQLSTATE', $log);
    }

    public function test_a_lock_in_the_database_is_told_from_an_error_of_what_was_written(): void
    {
        $this->assertTrue(DatabaseErrors::busy(new PDOException('SQLSTATE[HY000]: General error: 5 database is locked')));
        $this->assertTrue(DatabaseErrors::busy(new \RuntimeException('Booking failed', 0, new DeadlockException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction'))));
        $this->assertTrue(DatabaseErrors::busy(new PDOException('SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded; try restarting transaction')));
        $this->assertFalse(DatabaseErrors::busy($this->failingQuery()));
        $this->assertFalse(DatabaseErrors::busy(new AccountingException('No period')));
    }

    public function test_a_failed_expense_claim_is_named_by_number_and_date_without_the_person_or_the_purpose(): void
    {
        // 0.47.1: the purpose is free text and may name people as well.
        $person = Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Secret']);
        $claim = (new ExpenseClaim)->forceFill(['id' => 42, 'purpose' => 'Train for Kim Krause', 'date' => '2027-03-01'])->setRelation('person', $person);
        $bookings = app(DocumentBookings::class);
        (fn () => $this->safely($this->describe($claim), fn () => throw new AccountingException('The period is closed.')))->call($bookings);

        $notice = SystemNotification::query()->where('key', 'accounting_booking')->sole();
        $date = $claim->date->isoFormat('L');
        $this->assertStringContainsString('Kasmin could not book the expense claim no. 42 of '.$date.' in the accounting: The period is closed.', $notice->text('message', 'en'));
        $this->assertStringContainsString('die Auslage Nr. 42 vom '.$date, $notice->text('message', 'de'));
        $this->assertStringContainsString('the page Periods shows the document with the name', $notice->text('message', 'en'));
        foreach (['de', 'en'] as $locale) {
            $this->assertStringNotContainsString('Robin', $notice->text('message', $locale));
            $this->assertStringNotContainsString('Kim Krause', $notice->text('message', $locale));
        }
        $this->assertStringContainsString('Robin Secret', implode(' ', $bookings->failures), 'only the page names the person');
    }

    /**
     * A database error inside a template reaches the handler wrapped – Laravel turns it into a
     * ViewException whose message repeats the SQL with its values (and Livewire, jobs and other code wrap exceptions,
     * too). Every exception that has a QueryException in its chain is logged without the values.
     */
    public function test_a_database_error_wrapped_in_another_exception_is_logged_without_the_values(): void
    {
        $view = 'kasmin-test-query-'.bin2hex(random_bytes(4));
        $dir = storage_path('framework/testing-views');
        @mkdir($dir, 0777, true);
        file_put_contents($dir.'/'.$view.'.blade.php', "{{ count(\\Illuminate\\Support\\Facades\\DB::select('select * from table_that_does_not_exist where email = ?', ['".self::SECRET."'])) }}");
        try {
            $this->app['router']->get('/test-view-query-error', fn () => view()->file($dir.'/'.$view.'.blade.php')->render());
            $messages = $this->logged(fn () => $this->get('/test-view-query-error')->assertStatus(500));
            $wrapped = new \RuntimeException('Import failed', 0, $this->failingQuery());
            $messages = [...$messages, ...$this->logged(fn () => report($wrapped))];
        } finally {
            @unlink($dir.'/'.$view.'.blade.php');
            @rmdir($dir);
        }
        $this->assertCount(2, $messages);
        foreach ($messages as $message) {
            $text = $message->message.' '.json_encode($message->context, JSON_UNESCAPED_SLASHES);
            $this->assertStringNotContainsString(self::SECRET, $text);
            $this->assertStringContainsString('Database error (SQLSTATE', $text);
            $this->assertStringContainsString('where email = ?', $text);
            foreach ($message->context as $value) {
                $this->assertNotInstanceOf(Throwable::class, $value, 'no exception (with its message) in the context');
            }
        }
        $this->assertStringContainsString('Import failed', $messages[1]->message, 'the exception around it is named');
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
        $keys = fn (): array => array_map(strval(...), array_column(app(SystemStatus::class)->checks(), 'status', 'key'));
        config(['app.debug' => true, 'app.url' => 'http://localhost']);
        $this->assertArrayNotHasKey('debug', $keys(), 'on this computer, not in production');

        config(['app.url' => 'https://club.example.org']);
        $this->assertSame('error', $keys()['debug'] ?? null, 'reachable from outside: a copied .env.example says local (an error since 0.47.1)');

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
        $this->assertSame('error', $after['status'] ?? null);
    }

    public function test_error_details_in_production_raise_a_system_notification_that_is_mailed_once(): void
    {
        // 0.47.1: a red error in the status and a notification for the administrators.
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        self::loginAddress($admin->id, 'admin@example.org');
        $this->app['env'] = 'production';
        config(['app.debug' => true]);
        $check = fn () => $this->artisan('kasmin:system:check')->run(); // @phpstan-ignore method.nonObject
        $check();
        $notification = SystemNotification::query()->where('key', 'app_debug')->sole();
        $this->assertSame(['danger', null], [$notification->level, $notification->resolved_at]);
        $this->assertStringContainsString('APP_DEBUG=false', $notification->text('message', 'en'));
        $mails = fn () => OutgoingMail::query()->where('subject', 'Kasmin: Error details are switched on (APP_DEBUG)')->count();
        $this->assertSame(1, $mails());

        // The check runs every hour: the notification stays one, the mail is not sent again.
        $this->travel(1)->hours();
        $check();
        $this->travel(1)->hours();
        $check();
        $this->assertSame(1, SystemNotification::query()->where('key', 'app_debug')->count());
        $this->assertSame(1, $mails());

        // Switched off: resolved.
        config(['app.debug' => false]);
        $this->travel(1)->hours();
        $check();
        $this->assertNotNull($notification->refresh()->resolved_at);
    }
}

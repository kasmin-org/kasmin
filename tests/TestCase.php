<?php

namespace Tests;

use App\Models\ContactPoint;
use App\Models\Person;
use App\Models\PublicForm;
use App\Support\Accounting\Backfill;
use App\Support\Accounting\FourEyes;
use App\Support\Api\ApiContext;
use App\Support\Auth\Logins;
use App\Support\Dns\DnsResolver;
use App\Support\Dns\Ip;
use App\Support\Install\StagedInstallation;
use App\Support\Places\PlaceUpdate;
use App\Support\Settings;
use App\Support\Webhooks\Webhooks;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Once;
use Illuminate\Testing\ParallelTesting;
use Tests\Support\FakeDns;

abstract class TestCase extends BaseTestCase
{
    /** The one-time token of the web installer in tests (0.46.2): requests to /install pass it. */
    protected const INSTALL_TOKEN = 'test-install-token';

    /**
     * RefreshDatabase seeds what every installation has from the start (DatabaseSeeder: BaseContent), once per process with the
     * tables; each test then works in a transaction.
     *
     * @var bool
     */
    protected $seed = true;

    /** The storage folder of this test process when the tests run in parallel (null: not yet prepared). */
    private static ?string $parallelStorage = null;

    /**
     * With `php artisan test --parallel` every process gets its own storage folder (storage/framework/testing/parallel/<n>):
     * locks (upgrade), update files, backups, uploads on the local disk, logs and compiled views of one process never meet
     * those of another. The folder is emptied when the process starts, so no run sees what the run before left behind.
     */
    public function createApplication()
    {
        self::useOwnStorageInParallel();
        $app = parent::createApplication();
        $this->useOwnDatabaseInParallel($app);

        return $app;
    }

    /**
     * Laravel gives a process of a parallel run its own database (<DB_DATABASE>_test_<n>) only for test classes with a
     * database trait (RefreshDatabase, ...). The classes without one build or empty the database themselves (installer,
     * restore, hooks: dropAllTables, migrate:fresh) and would do so on the shared database at the same time as other
     * processes. So they use the database of their process too, created when it is missing – as in a serial run, where
     * they share the one database with the other tests of the process.
     */
    private function useOwnDatabaseInParallel(Application $app): void
    {
        $parallel = $app->make(ParallelTesting::class);
        if (empty($_SERVER['LARAVEL_PARALLEL_TESTING']) || $parallel->token() === false || $parallel->option('without_databases')) {
            return;
        }
        $traits = class_uses_recursive(static::class);
        foreach ([RefreshDatabase::class, DatabaseMigrations::class, DatabaseTransactions::class, DatabaseTruncation::class] as $trait) {
            if (isset($traits[$trait])) {
                return; // Laravel switches these itself
            }
        }
        $config = $app->make('config');
        $connection = (string) $config->get('database.default');
        $key = 'database.connections.'.$connection.'.database';
        $database = (string) $config->get($key);
        if ($database === ':memory:' || $config->get('database.connections.'.$connection.'.driver') === 'sqlite') {
            return; // SQLite in memory belongs to the process anyway
        }
        $own = $database.'_test_'.$parallel->token();
        $db = $app->make('db');
        $db->purge($connection);
        $base = $db->connection($connection);
        if ($base->selectOne('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$own]) === null) {
            $base->getSchemaBuilder()->createDatabase($own);
        }
        $db->purge($connection);
        $config->set($key, $own);
    }

    private static function useOwnStorageInParallel(): void
    {
        $token = $_SERVER['TEST_TOKEN'] ?? null;
        if (empty($_SERVER['LARAVEL_PARALLEL_TESTING']) || ! is_scalar($token) || ! ctype_digit((string) $token)) {
            return;
        }
        if (self::$parallelStorage === null) {
            $root = __DIR__.'/../storage/framework/testing/parallel/'.$token;
            (new Filesystem)->deleteDirectory($root);
            foreach (['app/private', 'app/public', 'framework/cache/data', 'framework/sessions', 'framework/testing', 'framework/views', 'logs'] as $dir) {
                @mkdir($root.'/'.$dir, 0775, true);
            }
            self::$parallelStorage = $root;
        }
        $_ENV['LARAVEL_STORAGE_PATH'] = self::$parallelStorage;
    }

    protected function setUp(): void
    {
        parent::setUp();
        // The same random people in every run, so no test fails by chance.
        fake()->seed(crc32(static::class.'::'.$this->name()));
        // Tests do not need built frontend assets.
        $this->withoutVite();
        ApiContext::set(null);
        Settings::flush();
        Webhooks::flush();
        // What once() remembers ends with the request, as at a web server: a test can send several.
        EventFacade::listen(RequestHandled::class, fn () => Once::flush());
        config(['kasmin.install_token' => self::INSTALL_TOKEN]);
        // The state of an installation in stages in a file of the tests, never one left by a test before.
        StagedInstallation::$path = storage_path('framework/testing/install-running.json');
        StagedInstallation::$budget = null;
        StagedInstallation::forget();
        // An installation of a test loads no lists of postal codes from the internet.
        PlaceUpdate::$atInstallation = false;
        // The request that asks for the bookings of existing documents books them all (in production: a first block of two
        // seconds, the rest in blocks). The tests of the blocks set their own time.
        Backfill::$firstSeconds = 3600.0;
        // 0.47.1: the installer changes the file .env itself (EnvFile, InstallToken) – never that of the checkout the tests
        // run in. A test that needs one writes it into a folder of its own.
        $this->app->useEnvironmentPath(sys_get_temp_dir().'/kasmin-tests-without-env');
        // No test asks the real DNS: without records of its own nothing exists, so no mail server is found or called either.
        $this->app->instance(DnsResolver::class, new FakeDns);
        Ip::$examples = true; // 203.0.113.25 stands for a server on the internet
    }

    /**
     * Gives a person a login address: an e-mail address (every e-mail address of a person is a login address), confirmed
     * unless said otherwise. Written without the checks of the admin interface, as a fixture. Like a login of the versions
     * before, it works whatever the age of the (random) person: a person below the minimum age is made exactly that old
     * (still a minor, so a child keeps its legal guardians), unless $young is false.
     */
    public static function loginAddress(Person|int $person, string $email, bool $confirmed = true, bool $young = true): Person
    {
        $person = $person instanceof Person ? $person : Person::query()->findOrFail($person);
        if ($young && Logins::belowMinimumAge($person)) {
            $person->forceFill(['birth_date' => Logins::cutoff()])->saveQuietly();
        }
        $email = mb_strtolower(trim($email));
        // The one e-mail address of the person (replaces one it had).
        ContactPoint::withoutEvents(function () use ($person, $email, $confirmed): void {
            $point = $person->contactPoints()->where('type', 'email')->first();
            if ($point !== null) {
                $same = $point->value === $email;
                $point->forceFill(['value' => $email, 'verified_at' => $confirmed ? ($same ? ($point->getAttribute('verified_at') ?? now()) : now()) : null])->save();

                return;
            }
            $person->contactPoints()->create(['type' => 'email', 'value' => $email, 'verified_at' => $confirmed ? now() : null]);
        });
        FourEyes::checkAfterCommit(); // as the model does for a new login address

        return $person->refresh();
    }

    /** The person who logs in with this address (fails the test if there is none). */
    public static function loginOf(string $email): Person
    {
        $person = Logins::find($email);
        self::assertNotNull($person, 'Nobody logs in with '.$email);

        return $person;
    }

    /** Whether somebody may log in with this address now. */
    public static function canLogIn(string $email): bool
    {
        return Logins::find($email)?->mayLogIn() === true;
    }

    /** How many people (not anonymised) have this address as a login address. */
    public static function loginCount(string $email): int
    {
        return Person::query()->whereNull('anonymised_at')->whereHas('contactPoints', fn ($q) => $q->where('type', 'email')->where('value', mb_strtolower($email)))->count();
    }

    /**
     * For tests that make and drop tables, without a transaction around them: every table of the database dropped, then those of
     * Kasmin with what every installation has from the start. Called before and after such a test – the next test class of the
     * process goes on with this database.
     */
    protected function freshDatabase(): void
    {
        Artisan::call('migrate:fresh', ['--force' => true, '--seed' => true]);
    }

    /** Switches on the sign-up form that every installation has (switched off) and returns it. */
    protected function openSignUp(): PublicForm
    {
        $form = PublicForm::query()->where('kind', 'signup')->firstOrFail();
        $form->forceFill(['active' => true])->save();

        return $form;
    }
}

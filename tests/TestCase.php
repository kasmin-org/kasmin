<?php

namespace Tests;

use App\Models\ContactPoint;
use App\Models\Person;
use App\Models\PublicForm;
use App\Support\Accounting\FourEyes;
use App\Support\Api\ApiContext;
use App\Support\Auth\Logins;
use App\Support\Settings;
use App\Support\Webhooks\Webhooks;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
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

        return parent::createApplication();
    }

    private static function useOwnStorageInParallel(): void
    {
        $token = $_SERVER['TEST_TOKEN'] ?? null;
        if (empty($_SERVER['LARAVEL_PARALLEL_TESTING']) || ! is_scalar($token) || ! ctype_digit((string) $token)) {
            return;
        }
        if (self::$parallelStorage === null) {
            $root = dirname(__DIR__).'/storage/framework/testing/parallel/'.$token;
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
    }

    /**
     * Gives a person a login address (0.34: the person is the login): an e-mail address with the purpose login, confirmed
     * unless said otherwise. Written without the checks of the admin interface, as a fixture. Like a login of the versions
     * before, it works whatever the age of the (random) person: below the minimum age the early login is allowed, unless
     * $young is false.
     */
    public static function loginAddress(Person|int $person, string $email, bool $confirmed = true, bool $young = true): Person
    {
        $person = $person instanceof Person ? $person : Person::query()->findOrFail($person);
        if ($young && Logins::belowMinimumAge($person) && $person->early_login_allowed_at === null) {
            $person->forceFill(['early_login_allowed_at' => now()])->saveQuietly();
        }
        $email = mb_strtolower(trim($email));
        ContactPoint::withoutEvents(function () use ($person, $email, $confirmed): void {
            $point = $person->contactPoints()->where('type', 'email')->where('value', $email)->first();
            if ($point !== null) {
                $point->forceFill(['purposes' => array_values(array_unique([...($point->purposes ?? []), 'login'])), 'verified_at' => $confirmed ? ($point->getAttribute('verified_at') ?? now()) : null])->save();

                return;
            }
            $person->contactPoints()->create(['type' => 'email', 'value' => $email, 'purposes' => ['login'], 'is_primary' => ! $person->contactPoints()->where('type', 'email')->exists(), 'verified_at' => $confirmed ? now() : null]);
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
        return Person::query()->whereNull('anonymised_at')->whereHas('contactPoints', fn ($q) => $q->where('type', 'email')->where('value', mb_strtolower($email))->whereJsonContains('purposes', 'login'))->count();
    }

    /**
     * For tests that run a migration of the versions before 0.34 again: those knew an installation in use by its table of
     * logins ("users"), which 0.34 merged into the people.
     */
    protected static function oldLogins(): void
    {
        if (! Schema::hasTable('users')) {
            Schema::create('users', fn (Blueprint $table) => $table->id());
            DB::table('users')->insert(['id' => 1]);
        }
    }

    /** Switches on the sign-up form that every installation has (switched off, B16) and returns it. */
    protected function openSignUp(): PublicForm
    {
        $form = PublicForm::query()->where('kind', 'signup')->firstOrFail();
        $form->forceFill(['active' => true])->save();

        return $form;
    }
}

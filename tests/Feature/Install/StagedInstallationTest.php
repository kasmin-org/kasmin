<?php

namespace Tests\Feature\Install;

use App\Models\Account;
use App\Models\Automation;
use App\Models\DocumentTemplate;
use App\Models\MailTemplate;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PublicForm;
use App\Support\Accounting\AccountingDefaults;
use App\Support\Install\Defaults;
use App\Support\Install\DirectMail;
use App\Support\Install\Installer;
use App\Support\Install\StagedInstallation;
use App\Support\People\CoreFields;
use App\Support\Schema\SchemaGuard;
use App\Support\Schema\SchemaStatus;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Session\SessionManager;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

/**
 * The web installer creates the database in stages (some seconds of migrations per request, then the content in one
 * transaction); a reload, another session with the token or a stopped request go on where it ended; one stage at a time.
 */
class StagedInstallationTest extends TestCase
{
    use OpensWizardSteps;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        Schema::dropAllTables();
    }

    protected function tearDown(): void
    {
        StagedInstallation::forget();
        StagedInstallation::$budget = null;
        Schema::dropAllTables();
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    /** Steps 4 to 7 of the wizard, then "Install": the installation in stages begins. */
    private function begin(string $template = 'camp'): void
    {
        $this->wizardStep(7)->assertOk();
        $this->post('/install', ['token' => self::INSTALL_TOKEN, 'step' => 7, 'action' => 'next', 'template' => $template, 'accounting' => 'no', 'disclaimer' => '1'])
            ->assertRedirect('/install');
        $this->assertTrue(StagedInstallation::running());
    }

    public function test_the_database_is_set_up_in_stages_with_its_progress(): void
    {
        StagedInstallation::$budget = 0.0; // one migration per request
        $this->begin();
        $this->get('/install?lang=en')->assertOk()->assertSeeHtml('data-install-progress')->assertSee('Please keep this page open');

        $first = $this->postJson('/install/run')->assertOk();
        $total = $first->json('total');
        $this->assertIsInt($total);
        $this->assertGreaterThan(5, $total);
        $this->assertSame(['migrate', 1], [$first->json('phase'), $first->json('done')]);
        $this->assertSame('Setting up the database 1/'.$total, $first->json('text'));
        $this->assertSame(2, $this->postJson('/install/run')->json('done'), 'one more migration');
        // While it runs the database counts as not installed: the installer stays open (not "update required").
        $this->assertSame(SchemaStatus::NotInstalled, app(SchemaGuard::class)->status(true));
        $this->get('/install?lang=en')->assertOk()->assertSee('Setting up the database 2/'.$total);

        StagedInstallation::$budget = 60.0;
        $done = $this->runInstallation();
        $this->assertSame('done', $done->json('phase'));
        $this->assertStringContainsString('Kasmin is installed', self::str($done->json('html')));
        $this->assertFalse(StagedInstallation::running());
        $this->assertSame(SchemaStatus::Ok, app(SchemaGuard::class)->status(true));
        $this->assertSame(1, Person::query()->count());
        $this->assertSame('admin@example.org', Person::query()->firstOrFail()->loginEmail());
        $this->flushSession();
        $this->postJson('/install/run')->assertExactJson(['phase' => 'done', 'redirect' => url('/')]);
        $this->post('/install/run')->assertRedirect('/');
        $this->get('/install')->assertRedirect('/');
    }

    /** A tenth of the migrations of the start per request, however much time is left – the same number for every request. */
    public function test_a_request_runs_at_most_a_tenth_of_the_migrations_of_the_start(): void
    {
        StagedInstallation::$budget = 600.0;
        $this->begin();
        $first = $this->postJson('/install/run')->assertOk();
        $total = $first->json('total');
        $this->assertIsInt($total);
        $each = (int) ceil($total / 10);
        $this->assertSame($each, $first->json('done'));

        // 25 open migrations at the start: three per request, also when fewer are left.
        $state = json_decode((string) file_get_contents(StagedInstallation::file()), true);
        $this->assertIsArray($state);
        $this->assertSame($total, $state['open_at_start']);
        file_put_contents(StagedInstallation::file(), json_encode(['open_at_start' => 25] + $state));
        $this->assertSame($each + min(3, $total - $each), $this->postJson('/install/run')->json('done'));
    }

    /** The last page has the only login. It comes again when its answer was lost, and without JavaScript – for this browser, until it was used. */
    public function test_the_last_page_is_shown_again_until_its_login_was_used(): void
    {
        Mail::fake();
        $link = fn (TestResponse $page): string => preg_match('#/install/open/[A-Za-z0-9]+#', str_replace('\\/', '/', (string) $page->getContent()), $found) === 1 ? $found[0] : 'none';
        $this->begin('club');
        $lost = $link($this->runInstallation());
        $again = $this->postJson('/install/run')->assertOk()->assertJsonPath('phase', 'done')->assertJsonPath('percent', 100);
        $this->assertStringContainsString('Kasmin is installed', self::str($again->json('html')));
        $page = $this->followingRedirects()->post('/install/run')->assertOk()->assertSee('Kasmin is installed')->assertSeeHtml('data-open-kasmin'); // without JavaScript
        $this->assertCount(3, array_unique([$lost, $link($again), $link($page)]));
        $this->assertNotContains('none', [$lost, $link($again), $link($page)]);

        $this->get($lost)->assertRedirect('/login'); // only the newest one counts
        $this->assertGuest();
        $this->get($link($page))->assertRedirect('/admin');
        $this->assertAuthenticated();
        // Used once, there is no other one, also not with what the browser knows.
        $this->get('/install')->assertRedirect('/');
        $this->postJson('/install/run')->assertExactJson(['phase' => 'done', 'redirect' => url('/')]);
    }

    /** On web hosting: files until the installation, the database from then on – another place, the same cookie. */
    public function test_the_last_page_is_still_there_when_sessions_move_into_the_database(): void
    {
        config(['session.driver' => 'database']);
        $this->begin('club');
        $this->assertSame(['file', 'database'], [config('session.driver'), config('session.after_installation')]);
        $this->runInstallation();
        $session = self::str(DB::table('sessions')->sole()->id);

        config(['session.driver' => 'database']); // as the next request reads it
        $again = app(SessionManager::class)->driver('database');
        $this->assertInstanceOf(Store::class, $again);
        $again->setId($session);
        $again->flush();
        $again->start();
        $this->withSession($again->all())->get('/install')->assertOk()->assertSeeHtml('data-open-kasmin');
    }

    /** The sessions of other browsers hold names and the password of a mailbox; the one that installs still needs its own. */
    public function test_the_sessions_of_other_browsers_go_with_the_installation(): void
    {
        $this->begin('club');
        $other = config()->string('session.files').'/'.str_repeat('a', 40);
        file_put_contents($other, '{"install_mail":{"password":"x"}}');
        file_put_contents($note = dirname($other).'/note.txt', 'no session');
        $this->withCredentials()->withCookie(config()->string('session.cookie'), $own = session()->getId());
        $this->runInstallation();
        $this->assertFileDoesNotExist($other);
        $this->assertFileExists($note);
        unlink($note);
        $this->assertSame($own, session()->getId());
        $this->assertStringNotContainsString('install_mail', (string) file_get_contents(config()->string('session.files').'/'.$own));
        $this->get('/install')->assertOk()->assertSeeHtml('data-open-kasmin');
    }

    public function test_the_last_page_ends_after_an_hour(): void
    {
        $this->begin('club');
        $this->runInstallation();
        $this->travel(59)->minutes();
        $this->get('/install')->assertOk()->assertSeeHtml('data-open-kasmin');
        $this->travel(2)->minutes();
        $this->get('/install')->assertRedirect('/');
    }

    public function test_another_session_with_the_token_goes_on_where_it_ended(): void
    {
        StagedInstallation::$budget = 0.0;
        $this->begin();
        $this->postJson('/install/run')->assertJson(['phase' => 'migrate', 'done' => 1]);
        $this->postJson('/install/run')->assertJson(['phase' => 'migrate', 'done' => 2]);

        // Another browser: without the token no stage runs, with it the page shows the progress and goes on.
        $this->flushSession();
        $this->postJson('/install/run')->assertStatus(403)->assertJson(['phase' => 'error']);
        $this->get('/install?lang=en&token='.self::INSTALL_TOKEN)->assertOk()->assertSee('Setting up the database 2/');
        $this->postJson('/install/run')->assertJson(['phase' => 'migrate', 'done' => 3]);

        StagedInstallation::$budget = 60.0;
        $this->assertSame('done', $this->runInstallation()->json('phase'));
        $this->assertSame(1, Person::query()->count());
    }

    public function test_one_stage_at_a_time(): void
    {
        $this->begin();
        @mkdir(dirname(StagedInstallation::file()), 0700, true);
        $lock = fopen(StagedInstallation::file().'.lock', 'c');
        $this->assertNotFalse($lock);
        $this->assertTrue(flock($lock, LOCK_EX));
        try {
            $this->postJson('/install/run')->assertOk()->assertJson(['phase' => 'busy', 'done' => 0]);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        $this->assertFalse(Schema::hasTable('migrations'), 'nothing ran while another request had the lock');
    }

    public function test_a_failing_content_stage_is_rolled_back_and_tried_again(): void
    {
        StagedInstallation::$budget = 600.0;
        $this->begin();
        $failing = new class(app(SchemaGuard::class), app(Defaults::class)) extends Installer
        {
            public static bool $fail = true;

            public function setUp(string $organisation, string $locale, string $adminFirstName, string $adminLastName, string $adminEmail, string $template = 'camp', array $accounting = [], array|DirectMail|null $mail = null, ?string $country = null, ?string $currency = null, bool $addressProved = false): Person
            {
                $person = parent::setUp($organisation, $locale, $adminFirstName, $adminLastName, $adminEmail, $template, $accounting, $mail);
                if (self::$fail) {
                    throw new RuntimeException('The database went away.');
                }

                return $person;
            }
        };
        $this->app->instance(Installer::class, $failing);
        $this->app->forgetInstance(StagedInstallation::class);

        do { // a tenth of the migrations per request
            $phase = $this->postJson('/install/run')->json('phase');
        } while ($phase === 'migrate');
        $this->assertSame('content', $phase, 'the content has a request of its own');
        $this->postJson('/install/run')->assertStatus(500)->assertJson(['phase' => 'error']);
        $this->assertTrue(StagedInstallation::running());
        $this->assertSame(0, DB::table('people')->count(), 'rolled back');

        $failing::$fail = false;
        $this->assertSame('done', $this->postJson('/install/run')->json('phase'));
        $this->assertSame(1, Person::query()->count(), 'one administrator, not two');
        $this->assertFalse(StagedInstallation::running());
    }

    /** MariaDB and MySQL keep the tables of a migration that was stopped half way (the process was killed). */
    public function test_a_migration_that_was_stopped_half_way_runs_again(): void
    {
        StagedInstallation::$budget = 0.0;
        $this->begin();
        $this->postJson('/install/run')->assertJson(['phase' => 'migrate', 'done' => 1]);
        Schema::create('people', fn (Blueprint $table) => $table->id()); // the first table of the second migration, not all of them
        $this->postJson('/install/run')->assertJson(['phase' => 'migrate', 'done' => 2]);
        $this->assertTrue(Schema::hasColumn('people', 'first_name'));
        StagedInstallation::$budget = 60.0;
        $this->assertSame('done', $this->runInstallation()->json('phase'));
    }

    public function test_without_standard_content_the_base_content_is_created(): void
    {
        $this->begin('none');
        StagedInstallation::$budget = 60.0;
        $this->assertSame('done', $this->runInstallation()->json('phase'));
        $this->assertTrue(Automation::query()->where('key', 'membership_period_invoices')->exists());
        $this->assertSame(count(AccountingDefaults::ACCOUNTS), Account::query()->count());
        $this->assertSame(count(CoreFields::KEYS), PersonField::query()->withoutGlobalScope(PersonField::CUSTOM)->count());
        $this->assertSame([false], PublicForm::query()->where('kind', 'signup')->pluck('active')->all());
        $this->assertSame(2, DocumentTemplate::query()->count());
        $this->assertSame(0, MailTemplate::query()->count());
    }

    /** A value of the database or of a JSON answer as text (PHPStan: no cast of mixed). */
    private static function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}

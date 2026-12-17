<?php

namespace Tests\Feature\Install;

use App\Support\Install\EnvConfig;
use App\Support\Install\Installer;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\PendingCommand;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * 0.39 (Q3b): the installers ask whether the accounting is used and, with it, for budgets (off unless chosen), cost
 * centres and funds. Without an answer Kasmin is installed as before: accounting on, the others off.
 */
class AccountingChoiceTest extends TestCase
{
    use OpensWizardSteps;

    private const array VARIABLES = ['KASMIN_ACCOUNTING', 'KASMIN_BUDGETS', 'KASMIN_COST_CENTERS', 'KASMIN_FUNDS', 'KASMIN_ORGANISATION', 'KASMIN_LOCALE',
        'KASMIN_TEMPLATE', 'KASMIN_DEFAULTS', 'KASMIN_ADMIN_NAME', 'KASMIN_ADMIN_EMAIL'];

    private const array QUESTIONS = [
        'accounting' => 'Use the accounting (periods, bookings, expense claims, reports)? No: Kasmin only invoices',
        'budgets' => 'Use budgets (a plan per period and cost centre, compared with what was booked)?',
        'cost_centers' => 'Use cost centres (what a booking was for, e.g. per event)?',
        'funds' => 'Use funds (results of projects kept over the years; needs cost centres)?',
    ];

    private const array OPTIONS = ['--organisation' => 'Example Camp', '--locale' => 'en', '--defaults' => 'none', '--admin-name' => 'Alex Example',
        '--admin-email' => 'admin@example.org', '--template' => 'camp', '--accept-disclaimer' => true, '--no-mail' => true];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withoutMiddleware(ThrottleRequests::class); // the limit of the installer is kept in a file before installing
        Schema::dropAllTables();
    }

    protected function tearDown(): void
    {
        Schema::dropAllTables();
        RefreshDatabaseState::$migrated = false;
        foreach (self::VARIABLES as $name) {
            putenv($name);
        }
        parent::tearDown();
    }

    /** @return array<string, string|null> */
    private function switches(): array
    {
        return array_map(fn (string $key) => DB::table('system_meta')->where('key', $key)->value('value'),
            ['accounting' => 'use_accounting', 'budgets' => 'use_budgets', 'cost_centers' => 'use_cost_centers', 'funds' => 'use_funds']);
    }

    /**
     * @param  array<string, string>  $answers
     * @return TestResponse<Response>
     */
    private function web(array $answers): TestResponse
    {
        return $this->post('/install', ['token' => self::INSTALL_TOKEN] + ['organisation' => 'Example Camp', 'locale' => 'en', 'defaults' => 'none', 'template' => 'camp',
            'admin_name' => 'Alex Example', 'admin_email' => 'admin@example.org', 'disclaimer' => '1', ...$answers]);
    }

    public function test_the_web_installer_asks_and_installs_as_before_without_an_answer(): void
    {
        // N2: step 7 – "No, invoices only" first and chosen, the parts only under "Yes".
        $page = $this->wizardStep(7)->assertOk()->assertSee('Use accounting?')->assertSee('No, only invoices')->assertSee('Budgets')->assertSee('Cost centres')->assertSee('Funds');
        $this->assertMatchesRegularExpression('/name="accounting" value="no" checked/', (string) $page->getContent());
        $this->assertMatchesRegularExpression('/data-accounting-parts\s+hidden/', (string) $page->getContent());
        $this->assertLessThan(strpos((string) $page->getContent(), 'name="accounting" value="yes"'), strpos((string) $page->getContent(), 'name="accounting" value="no"'));
        $this->wizardStep(7, 'de')->assertOk()->assertSee('Buchhaltung verwenden?')->assertSee('Kostenstellen');
        $this->web([])->assertOk()->assertSee('Kasmin is installed');
        $this->assertSame(['accounting' => '1', 'budgets' => '0', 'cost_centers' => '0', 'funds' => '0'], $this->switches());
    }

    public function test_the_web_installer_with_budgets_cost_centres_and_funds(): void
    {
        $this->web(['accounting' => 'yes', 'budgets' => '1', 'cost_centers' => '1', 'funds' => '1'])->assertOk()->assertSee('Kasmin is installed');
        $this->assertSame(['accounting' => '1', 'budgets' => '1', 'cost_centers' => '1', 'funds' => '1'], $this->switches());
    }

    public function test_the_web_installer_refuses_funds_without_cost_centres(): void
    {
        $this->web(['accounting' => 'yes', 'funds' => '1'])->assertSessionHasErrors('funds');
        $this->web(['accounting' => 'maybe'])->assertSessionHasErrors('accounting');
        $this->assertFalse(Schema::hasTable('people'));
    }

    public function test_without_the_accounting_the_parts_are_off_whatever_was_ticked(): void
    {
        $this->web(['accounting' => 'no', 'budgets' => '1', 'funds' => '1'])->assertOk()->assertSee('Kasmin is installed');
        $this->assertSame(['accounting' => '0', 'budgets' => '0', 'cost_centers' => '0', 'funds' => '0'], $this->switches());
    }

    public function test_the_command_line_asks_and_takes_options(): void
    {
        // Asked: accounting yes, budgets yes, cost centres no – then funds are not asked (they need cost centres).
        $command = $this->artisan('kasmin:install', self::OPTIONS);
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->expectsConfirmation(self::QUESTIONS['accounting'], 'yes')->expectsConfirmation(self::QUESTIONS['budgets'], 'yes')
            ->expectsConfirmation(self::QUESTIONS['cost_centers'], 'no')->doesntExpectOutputToContain(self::QUESTIONS['funds'])->assertSuccessful()->run();
        $this->assertSame(['accounting' => '1', 'budgets' => '1', 'cost_centers' => '0', 'funds' => '0'], $this->switches());
    }

    public function test_the_command_line_without_the_accounting_asks_nothing_more(): void
    {
        $this->artisan('kasmin:install', self::OPTIONS)->expectsConfirmation(self::QUESTIONS['accounting'], 'no')->assertSuccessful(); // @phpstan-ignore method.nonObject
        $this->assertSame(['accounting' => '0', 'budgets' => '0', 'cost_centers' => '0', 'funds' => '0'], $this->switches());
    }

    public function test_the_command_line_options_and_wrong_answers(): void
    {
        $command = $this->artisan('kasmin:install', self::OPTIONS + ['--accounting' => 'yes', '--cost-centers' => 'no', '--funds' => 'yes']);
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->expectsConfirmation(self::QUESTIONS['budgets'], 'no')->expectsOutputToContain('Funds need cost centres')->assertFailed()->run();
        $this->artisan('kasmin:install', self::OPTIONS + ['--accounting' => 'perhaps'])->expectsOutputToContain('--accounting is yes or no.')->assertFailed(); // @phpstan-ignore method.nonObject
        $this->assertFalse(Schema::hasTable('people'));

        $this->artisan('kasmin:install', self::OPTIONS + ['--accounting' => 'yes', '--budgets' => 'yes', '--cost-centers' => 'yes', '--funds' => 'yes'])->assertSuccessful(); // @phpstan-ignore method.nonObject
        $this->assertSame(['accounting' => '1', 'budgets' => '1', 'cost_centers' => '1', 'funds' => '1'], $this->switches());
    }

    public function test_a_script_without_a_terminal_gets_the_defaults(): void
    {
        $this->artisan('kasmin:install', self::OPTIONS + ['--no-interaction' => true])->assertSuccessful(); // @phpstan-ignore method.nonObject
        $this->assertSame(['accounting' => '1', 'budgets' => '0', 'cost_centers' => '0', 'funds' => '0'], $this->switches());
    }

    public function test_the_container_takes_the_answers_from_variables(): void
    {
        putenv('KASMIN_BUDGETS=maybe');
        $this->assertContains('KASMIN_BUDGETS: must be true or false', EnvConfig::problems());
        putenv('KASMIN_BUDGETS=true');
        putenv('KASMIN_FUNDS=yes');
        $this->assertContains('KASMIN_FUNDS: funds need cost centres (KASMIN_COST_CENTERS=true)', EnvConfig::problems());
        putenv('KASMIN_COST_CENTERS=on');
        putenv('KASMIN_ACCOUNTING=1');
        $this->assertSame([], EnvConfig::problems());
        $this->assertSame(['accounting' => true, 'budgets' => true, 'cost_centers' => true, 'funds' => true], EnvConfig::accounting());

        app(Installer::class)->install('Example Camp', 'en', 'none', 'Alex Example', 'admin@example.org', 'camp', EnvConfig::accounting());
        $this->assertSame(['accounting' => '1', 'budgets' => '1', 'cost_centers' => '1', 'funds' => '1'], $this->switches());
        // Afterwards only the database counts: a variable that differs is reported, never applied.
        DB::table('system_meta')->where('key', 'use_budgets')->update(['value' => '0']);
        Settings::flush();
        $this->assertContains('KASMIN_BUDGETS is "1", but the database contains "0".', app(EnvConfig::class)->differences());
    }

    public function test_the_installer_refuses_unknown_answers_and_funds_without_cost_centres(): void
    {
        $this->assertSame(['use_accounting' => '1', 'use_budgets' => '0', 'use_cost_centers' => '0', 'use_funds' => '0'], Installer::accountingSwitches([]));
        $this->assertSame(['use_accounting' => '0', 'use_budgets' => '0', 'use_cost_centers' => '0', 'use_funds' => '0'], Installer::accountingSwitches(['accounting' => false, 'funds' => true]));
        foreach ([['funds' => true], ['vat' => true]] as $answers) {
            try {
                Installer::accountingSwitches($answers);
                $this->fail('Accepted: '.json_encode($answers));
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_without_the_accounting_the_variables_of_its_parts_are_ignored_without_a_warning(): void
    {
        putenv('KASMIN_ACCOUNTING=false');
        putenv('KASMIN_BUDGETS=maybe');
        putenv('KASMIN_FUNDS=true');
        $this->assertSame([], EnvConfig::problems());
        $this->assertSame(['accounting' => false], EnvConfig::accounting());
        app(Installer::class)->install('Example Camp', 'en', 'none', 'Alex Example', 'admin@example.org', 'camp', EnvConfig::accounting());
        Settings::flush();
        $this->assertSame(['accounting' => '0', 'budgets' => '0', 'cost_centers' => '0', 'funds' => '0'], $this->switches());
        $this->assertSame([], app(EnvConfig::class)->differences());

        // Switched off later in the admin interface: the variables of the parts no longer warn either.
        putenv('KASMIN_ACCOUNTING=true');
        putenv('KASMIN_BUDGETS=true');
        putenv('KASMIN_FUNDS');
        $this->assertSame(['KASMIN_ACCOUNTING is "1", but the database contains "0".'], app(EnvConfig::class)->differences());
    }

    public function test_the_variables_fill_the_web_installer(): void
    {
        foreach (['KASMIN_ORGANISATION=Example Club', 'KASMIN_LOCALE=en', 'KASMIN_TEMPLATE=club', 'KASMIN_DEFAULTS=none', 'KASMIN_ADMIN_NAME=Alex Example',
            'KASMIN_ADMIN_EMAIL=alex@example.org', 'KASMIN_ACCOUNTING=yes', 'KASMIN_BUDGETS=true', 'KASMIN_COST_CENTERS=false'] as $variable) {
            putenv($variable);
        }
        $this->assertSame(['organisation' => 'Example Club', 'locale' => 'en', 'template' => 'club', 'defaults' => 'none', 'admin_name' => 'Alex Example',
            'admin_email' => 'alex@example.org', 'accounting' => 'yes', 'budgets' => '1', 'cost_centers' => ''], EnvConfig::form());
        $this->get('/install?token='.self::INSTALL_TOKEN)->assertOk()->assertSee('Install Kasmin')->assertSeeHtml('value="Example Club"'); // the language of the variable
        $this->wizardStep(6)->assertSeeHtml('value="Alex Example"')->assertSeeHtml('value="alex@example.org"');
        $page = $this->wizardStep(7);
        // N10 (17): "club" is without children – the box "With children" is not ticked.
        $this->assertMatchesRegularExpression('/name="children" value="1"\s+class/', (string) $page->getContent());
        $this->assertMatchesRegularExpression('/name="defaults" value="none" checked/', (string) $page->getContent());
        $this->assertMatchesRegularExpression('/name="budgets" value="1" checked/', (string) $page->getContent());
        $this->assertDoesNotMatchRegularExpression('/name="cost_centers" value="1" checked/', (string) $page->getContent());

        // Without variables nothing is filled in, as before.
        foreach (self::VARIABLES as $name) {
            putenv($name);
        }
        $this->assertSame([], EnvConfig::form());
    }
}

<?php

namespace Tests\Feature\Install;

use App\Support\Install\EnvConfig;
use App\Support\Install\Installer;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\PendingCommand;
use RuntimeException;
use Tests\TestCase;

/**
 * The installers ask only whether the accounting is used. Budgets, cost centres and funds start off and are switched on
 * later in the settings. On the command line without an answer: the accounting on.
 */
class AccountingChoiceTest extends TestCase
{
    use OpensWizardSteps;

    private const array VARIABLES = ['KASMIN_ORGANISATION', 'KASMIN_LOCALE', 'KASMIN_TEMPLATE', 'KASMIN_ADMIN_FIRST_NAME', 'KASMIN_ADMIN_LAST_NAME', 'KASMIN_ADMIN_EMAIL'];

    private const string QUESTION = 'Use the accounting (periods, bookings, expense claims, reports)? No: Kasmin only invoices';

    private const array OPTIONS = ['--organisation' => 'Example Camp', '--locale' => 'en', '--template' => 'none', '--admin-first-name' => 'Alex', '--admin-last-name' => 'Example',
        '--admin-email' => 'admin@example.org', '--accept-disclaimer' => true, '--no-mail' => true];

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
        return array_map(fn (string $key) => Settings::bool($key) ? '1' : '0',
            ['accounting' => 'use_accounting', 'budgets' => 'use_budgets', 'cost_centers' => 'use_cost_centers', 'funds' => 'use_funds']);
    }

    public function test_the_web_installer_asks_only_whether_the_accounting_is_used(): void
    {
        // Step 7 – "No, invoices only" first and chosen; budgets, cost centres and funds are not asked.
        $page = $this->wizardStep(7)->assertOk()->assertSee('Use accounting?')->assertSee('No, only invoices')->assertSee('Finance → Settings → Accounting')
            ->assertDontSeeHtml('name="budgets"')->assertDontSeeHtml('name="cost_centers"')->assertDontSeeHtml('name="funds"')->assertDontSeeHtml('data-accounting-parts');
        $this->assertMatchesRegularExpression('/name="accounting" value="no" checked/', (string) $page->getContent());
        $this->assertLessThan(strpos((string) $page->getContent(), 'name="accounting" value="yes"'), strpos((string) $page->getContent(), 'name="accounting" value="no"'));
        $this->wizardStep(7, 'de')->assertOk()->assertSee('Buchhaltung verwenden?')->assertDontSee('Fonds brauchen Kostenstellen');
        // Boxes of an older form are ignored: the parts start off.
        $this->assertInstalled($this->installInSteps(['accounting' => 'yes', 'budgets' => '1', 'funds' => '1']));
        Settings::flush();
        $this->assertSame(['accounting' => '1', 'budgets' => '0', 'cost_centers' => '0', 'funds' => '0'], $this->switches());
    }

    public function test_without_the_accounting_only_invoices(): void
    {
        $this->assertInstalled($this->installInSteps(['accounting' => 'no']));
        Settings::flush();
        $this->assertSame(['accounting' => '0', 'budgets' => '0', 'cost_centers' => '0', 'funds' => '0'], $this->switches());
    }

    public function test_the_command_line_asks_one_question(): void
    {
        $command = $this->artisan('kasmin:install', self::OPTIONS);
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->expectsConfirmation(self::QUESTION, 'yes')->doesntExpectOutputToContain('budgets')->assertSuccessful()->run();
        Settings::flush();
        $this->assertSame(['accounting' => '1', 'budgets' => '0', 'cost_centers' => '0', 'funds' => '0'], $this->switches());
    }

    public function test_the_command_line_option_and_a_wrong_answer(): void
    {
        $this->artisan('kasmin:install', self::OPTIONS + ['--accounting' => 'perhaps'])->expectsOutputToContain('--accounting is yes or no.')->assertFailed(); // @phpstan-ignore method.nonObject
        $this->assertFalse(Schema::hasTable('people'));
        $this->artisan('kasmin:install', self::OPTIONS + ['--accounting' => 'no'])->assertSuccessful(); // @phpstan-ignore method.nonObject
        Settings::flush();
        $this->assertSame(['accounting' => '0', 'budgets' => '0', 'cost_centers' => '0', 'funds' => '0'], $this->switches());
    }

    public function test_a_script_without_a_terminal_gets_the_accounting(): void
    {
        $this->artisan('kasmin:install', self::OPTIONS + ['--no-interaction' => true])->assertSuccessful(); // @phpstan-ignore method.nonObject
        Settings::flush();
        $this->assertSame(['accounting' => '1', 'budgets' => '0', 'cost_centers' => '0', 'funds' => '0'], $this->switches());
    }

    public function test_the_container_does_not_read_the_accounting_variable(): void
    {
        putenv('KASMIN_ACCOUNTING=maybe'); // chosen in the installer, the variable is only reported
        $this->assertSame([], EnvConfig::problems());
        $this->assertContains('KASMIN_ACCOUNTING is no longer read: set it in the interface after the first login, and remove the variable.', EnvConfig::removed());
        $this->assertArrayNotHasKey('accounting', EnvConfig::form());
    }

    public function test_the_installer_refuses_unknown_answers(): void
    {
        $this->assertSame(['use_accounting' => '1'], Installer::accountingSwitches([]));
        $this->assertSame(['use_accounting' => '0'], Installer::accountingSwitches(['accounting' => false]));
        foreach ([['funds' => true], ['vat' => true]] as $answers) {
            try {
                Installer::accountingSwitches($answers);
                $this->fail('Accepted: '.json_encode($answers));
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_variables_fill_the_web_installer(): void
    {
        foreach (['KASMIN_ORGANISATION=Example Club', 'KASMIN_LOCALE=en', 'KASMIN_TEMPLATE=none', 'KASMIN_ADMIN_FIRST_NAME=Alex', 'KASMIN_ADMIN_LAST_NAME=Example',
            'KASMIN_ADMIN_EMAIL=alex@example.org'] as $variable) {
            putenv($variable);
        }
        $this->assertSame(['organisation' => 'Example Club', 'locale' => 'en', 'template' => 'none', 'admin_first_name' => 'Alex', 'admin_last_name' => 'Example',
            'admin_email' => 'alex@example.org'], EnvConfig::form());
        $this->get('/install?token='.self::INSTALL_TOKEN)->assertOk()->assertSee('Install Kasmin')->assertSeeHtml('value="Example Club"'); // the language of the variable
        $this->wizardStep(6)->assertSeeHtml('value="Alex"')->assertSeeHtml('value="Example"')->assertSeeHtml('value="alex@example.org"');
        $page = $this->wizardStep(7);
        $this->assertMatchesRegularExpression('/name="template" value="none" checked/', (string) $page->getContent());
        $this->assertMatchesRegularExpression('/name="accounting" value="no" checked/', (string) $page->getContent()); // no variable answers it

        // Without variables nothing is filled in, as before.
        foreach (self::VARIABLES as $name) {
            putenv($name);
        }
        $this->assertSame([], EnvConfig::form());
    }
}

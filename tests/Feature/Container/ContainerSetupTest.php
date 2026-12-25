<?php

namespace Tests\Feature\Container;

use App\Models\Person;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\PendingCommand;
use Tests\Feature\Install\OpensWizardSteps;
use Tests\TestCase;

/**
 * The start of a container on an empty database: it takes only the variables that must be fixed before the first login and
 * says which old ones it no longer reads. A test address of the mail is refused, because ignoring it would send real mails.
 */
class ContainerSetupTest extends TestCase
{
    use OpensWizardSteps;

    /** @var list<string> */
    private array $set = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['kasmin.runtime' => 'docker']);
        Schema::dropAllTables();
    }

    protected function tearDown(): void
    {
        foreach ($this->set as $name) {
            putenv($name);
        }
        Schema::dropAllTables();
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    private function env(string $name, string $value): void
    {
        putenv($name.'='.$value);
        $this->set[] = $name;
    }

    private function startContainer(): PendingCommand
    {
        $command = $this->artisan('kasmin:container:setup');
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command;
    }

    public function test_it_installs_with_the_answers_of_the_web_installer_and_names_variables_it_no_longer_reads(): void
    {
        $this->env('KASMIN_ORGANISATION', 'Example Club');
        $this->env('KASMIN_ADMIN_EMAIL', 'admin@example.org');
        $this->env('KASMIN_TEMPLATE', 'none');
        $this->env('KASMIN_ORGANISATION_COUNTRY', 'ch');
        $this->env('KASMIN_ACCOUNTING', 'true');
        $this->env('KASMIN_INVOICE_DUE_DAYS', '99');
        $this->env('KASMIN_ADMIN_FIRST_NAME', 'Alex');
        $this->env('KASMIN_ADMIN_LAST_NAME', 'Example');
        $this->env('KASMIN_ADMIN_NAME', 'Robin Old');

        $this->startContainer()->expectsOutputToContain('[kasmin] KASMIN_ACCOUNTING is no longer read: set it in the interface after the first login')
            ->expectsOutputToContain('[kasmin] KASMIN_INVOICE_DUE_DAYS is no longer read')->doesntExpectOutputToContain('KASMIN_ORGANISATION_COUNTRY is no longer read')
            ->expectsOutputToContain('[kasmin] KASMIN_ADMIN_NAME is no longer read')
            ->expectsOutputToContain('Installed.')->assertSuccessful()->run();
        $this->assertSame(['Alex', 'Example'], [Person::query()->value('first_name'), Person::query()->value('last_name')]);

        Settings::flush();
        $this->assertSame(['CH', 'CHF'], [Settings::get('organisation_country'), Settings::get('currency')], 'the currency follows the country');
        $this->assertSame('0', DB::table('system_meta')->where('key', 'use_accounting')->value('value'), 'like the web installer: only invoices');
        $this->assertNotSame('99', Settings::get('invoice_due_days'));

        // Every later start names it again, until the variable is removed.
        $this->startContainer()->expectsOutputToContain('KASMIN_INVOICE_DUE_DAYS is no longer read')->assertSuccessful()->run();
    }

    public function test_a_test_address_of_the_mail_refuses_the_set_up(): void
    {
        $this->env('KASMIN_ORGANISATION', 'Example Club');
        $this->env('KASMIN_ADMIN_EMAIL', 'admin@example.org');
        $this->env('KASMIN_MAIL_TEST_ADDRESS', 'tester@example.org');

        $this->startContainer()->expectsOutputToContain('KASMIN_MAIL_TEST_ADDRESS: is no longer read, so mails would reach the real recipients')->assertFailed()->run();
        $this->assertFalse(Schema::hasTable('people'), 'nothing was installed');

        // The web installer of the container refuses it as well, before anything is created.
        $this->installInSteps()->assertSessionHasErrors('environment');
        $this->assertFalse(Schema::hasTable('people'));
    }
}

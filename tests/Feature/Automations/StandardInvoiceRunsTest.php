<?php

namespace Tests\Feature\Automations;

use App\Filament\Resources\Automations\Pages\EditAutomation;
use App\Models\Automation;
use App\Models\Event;
use App\Models\Person;
use App\Models\Role;
use App\Models\User;
use App\Support\Automations\InstallmentPosition;
use App\Support\Install\Defaults;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * R13: the standard invoice runs of installations from before 0.31 chose the instalment by its old key ("deposit",
 * "balance"); the update turns a setting that is still that default into the 1st and the last instalment of the plan.
 */
class StandardInvoiceRunsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
    }

    private function migrate(): void
    {
        (require database_path('migrations/2027_01_20_300000_standard_invoice_runs_by_position.php'))->up();
    }

    private function standard(string $key): Automation
    {
        return Automation::query()->where('key', $key)->firstOrFail();
    }

    public function test_the_old_defaults_become_the_first_and_the_last_instalment(): void
    {
        // As an installation from before 0.31 stored them; the other settings are kept.
        $this->standard('deposit_invoices')->update(['config' => ['installment' => 'deposit', 'send' => false]]);
        $this->standard('balance_invoices')->update(['config' => ['installment' => 'balance', 'send' => true], 'active' => true]);

        $this->migrate();

        $this->assertEquals(['installment' => 'pos:1', 'send' => false], $this->standard('deposit_invoices')->refresh()->config); // JSON key order differs on MySQL
        $this->assertEquals(['installment' => 'pos:last', 'send' => true], $this->standard('balance_invoices')->refresh()->config);
        $this->assertTrue($this->standard('balance_invoices')->active, 'only the instalment changes');
        $this->migrate(); // safe to run again
        $this->assertSame('pos:1', $this->standard('deposit_invoices')->refresh()->setting('installment'));
    }

    public function test_a_setting_chosen_by_hand_and_own_automations_stay(): void
    {
        $this->standard('deposit_invoices')->update(['config' => ['installment' => 'second', 'send' => true]]); // another instalment
        $this->standard('balance_invoices')->update(['config' => ['installment' => 'Balance', 'send' => true]]); // not the default as written
        $own = Automation::query()->create(['name' => 'Deposits of the weekend', 'action' => 'invoice_run', 'config' => ['installment' => 'deposit'], 'trigger' => 'manual', 'mode' => 'confirm']);
        $moved = Automation::query()->create(['name' => 'Copy', 'action' => 'send_template', 'config' => ['installment' => 'deposit'], 'trigger' => 'manual', 'mode' => 'confirm']);

        $this->migrate();

        $this->assertSame('second', $this->standard('deposit_invoices')->refresh()->setting('installment'));
        $this->assertSame('Balance', $this->standard('balance_invoices')->refresh()->setting('installment'));
        $this->assertSame('deposit', $own->refresh()->setting('installment'), 'own automations are customised by definition');
        $this->assertSame('deposit', $moved->refresh()->setting('installment'));
    }

    /** The example of docs/admin/automations.md: a payment plan whose instalments have no key "deposit" or "balance". */
    public function test_after_the_update_a_new_payment_plan_is_invoiced_again(): void
    {
        $event = Event::query()->create(['title' => 'Summer camp', 'starts_at' => now()->addMonths(3), 'ends_at' => now()->addMonths(3)->addWeek(), 'status' => 'open']);
        $first = $event->installments()->create(['label' => 'First payment', 'kind' => 'fixed', 'amount_cents' => 10000, 'sort' => 1]);
        $event->installments()->create(['label' => 'Second payment', 'kind' => 'fixed', 'amount_cents' => 10000, 'sort' => 2]);
        $rest = $event->installments()->create(['label' => 'Rest', 'kind' => 'rest', 'sort' => 3]);
        $this->assertSame(['first_payment', 'rest'], [$first->key, $rest->key], 'keys are made from the name');
        $deposit = $this->standard('deposit_invoices');
        $balance = $this->standard('balance_invoices');
        $deposit->update(['config' => ['installment' => 'deposit', 'send' => true]]);
        $balance->update(['config' => ['installment' => 'balance', 'send' => true]]);
        $this->assertNull(InstallmentPosition::resolve($event, $deposit->setting('installment')), 'before: the old key finds nothing');
        $this->assertNull(InstallmentPosition::resolve($event, $balance->setting('installment')));

        $this->migrate();

        $this->assertTrue($first->is(InstallmentPosition::resolve($event, $deposit->refresh()->setting('installment'))));
        $this->assertTrue($rest->is(InstallmentPosition::resolve($event, $balance->refresh()->setting('installment'))));

        // The form shows the position; "Previous setting" is gone.
        $person = Person::factory()->create(['locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(User::query()->create(['name' => 'Admin', 'email' => 'admin@example.org', 'password' => 'x', 'person_id' => $person->id]))->withSession(['two_factor_passed' => true]);
        Livewire::test(EditAutomation::class, ['record' => $deposit->id])->assertFormSet(['config.installment' => 'pos:1'])
            ->assertFormFieldExists('config.installment', fn ($field) => $field instanceof Select && array_keys($field->getOptions()) === InstallmentPosition::CHOICES);
    }
}

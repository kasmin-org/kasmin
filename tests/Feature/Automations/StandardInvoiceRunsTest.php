<?php

namespace Tests\Feature\Automations;

use App\Filament\Resources\Automations\Pages\EditAutomation;
use App\Models\Automation;
use App\Models\Event;
use App\Models\Person;
use App\Models\Role;
use App\Support\Automations\InstallmentPosition;
use App\Support\Install\Defaults;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** R13: the standard invoice runs choose the instalment by its position in the payment plan: the 1st and the last one. */
class StandardInvoiceRunsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
    }

    private function standard(string $key): Automation
    {
        return Automation::query()->where('key', $key)->firstOrFail();
    }

    /** The example of docs/admin/automations.md: a payment plan with instalments of any name. */
    public function test_they_invoice_the_first_and_the_last_instalment_of_any_payment_plan(): void
    {
        $event = Event::query()->create(['title' => 'Summer camp', 'starts_at' => now()->addMonths(3), 'ends_at' => now()->addMonths(3)->addWeek(), 'status' => 'open']);
        $first = $event->installments()->create(['label' => 'First payment', 'kind' => 'fixed', 'amount_cents' => 10000, 'sort' => 1]);
        $event->installments()->create(['label' => 'Second payment', 'kind' => 'fixed', 'amount_cents' => 10000, 'sort' => 2]);
        $rest = $event->installments()->create(['label' => 'Rest', 'kind' => 'rest', 'sort' => 3]);
        $this->assertTrue($first->is(InstallmentPosition::resolve($event, $this->standard('deposit_invoices')->setting('installment'))));
        $this->assertTrue($rest->is(InstallmentPosition::resolve($event, $this->standard('balance_invoices')->setting('installment'))));

        // The form offers the positions.
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($person->id, 'admin@example.org'))->withSession(['two_factor_passed' => true]);
        Livewire::test(EditAutomation::class, ['record' => $this->standard('deposit_invoices')->id])->assertFormSet(['config.installment' => 'pos:1'])
            ->assertFormFieldExists('config.installment', fn ($field) => $field instanceof Select && array_keys($field->getOptions()) === InstallmentPosition::CHOICES);
    }
}

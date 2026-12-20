<?php

namespace Tests\Feature\Accounting;

use App\Filament\Resources\ExpenseClaims\Pages\ManageExpenseClaims;
use App\Filament\Resources\SupplierInvoices\Pages\ManageSupplierInvoices;
use App\Models\Account;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Person;
use App\Models\Role;
use App\Models\SupplierInvoice;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\Periods;
use App\Support\Accounting\SupplierInvoices;
use App\Support\Finance\Organisations;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\WholeAccounting;
use Tests\TestCase;

/**
 * "Change several" in the lists of expense claims (account, cost centre, event – only while submitted) and of supplier
 * invoices (due date – only while open), through the rules of a single change.
 */
class BulkEditDocumentsTest extends TestCase
{
    use RefreshDatabase;
    use WholeAccounting;

    private Person $treasurer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-07-15 10:00');
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('use_cost_centers', '1');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create(['first_name' => 'Toni', 'last_name' => 'Example']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        $this->treasurer = self::loginAddress($person->id, 'toni@example.org');
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
    }

    public function test_submitted_expense_claims_get_account_cost_centre_and_event(): void
    {
        $food = Account::query()->where('name', 'Food')->firstOrFail();
        $camp = CostCenter::query()->create(['name' => 'Summer camp']);
        $weekend = CostCenter::query()->create(['name' => 'Weekend']);
        $series = EventSeries::query()->create(['name' => 'Camps', 'cost_center_id' => $camp->id]);
        $event = Event::query()->create(['title' => 'Holiday camp 2027', 'starts_at' => '2027-08-01 10:00', 'ends_at' => '2027-08-08 16:00', 'event_series_id' => $series->id]);
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Kale']);
        $claims = app(ExpenseClaims::class);
        $glue = $claims->submit($kim, ['date' => '2027-07-02', 'amount_cents' => 1990, 'purpose' => 'Glue'], $this->treasurer);
        $paper = $claims->submit($kim, ['date' => '2027-07-03', 'amount_cents' => 990, 'purpose' => 'Paper'], $this->treasurer);
        $tape = $claims->approve($claims->submit($kim, ['date' => '2027-07-04', 'amount_cents' => 490, 'purpose' => 'Tape'], $this->treasurer), $this->treasurer);

        $data = ['change_account' => true, 'account_id' => $food->id, 'change_cost_center' => true, 'cost_center_id' => $weekend->id];
        Livewire::test(ManageExpenseClaims::class)->mountTableBulkAction('bulk_edit', [$glue, $paper, $tape])->setTableBulkActionData($data)
            ->assertMountedActionModalSee(['2 change.', '1 does not: Kim Kale – Tape – decided already (approved)']);
        Livewire::test(ManageExpenseClaims::class)->callTableBulkAction('bulk_edit', [$glue, $paper, $tape], $data)->assertNotified('2 changed.');
        $this->assertSame([$food->id, $weekend->id], [$glue->refresh()->account_id, $glue->cost_center_id]);
        $this->assertNotSame($food->id, $tape->refresh()->account_id, 'decided: unchanged');

        // The event brings the cost centre of its series, as when a claim is entered.
        Livewire::test(ManageExpenseClaims::class)->callTableBulkAction('bulk_edit', [$paper], ['change_event' => true, 'event_id' => $event->id])->assertNotified('1 changed.');
        $this->assertSame([$event->id, $camp->id, $food->id], [$paper->refresh()->event_id, $paper->cost_center_id, $paper->account_id]);
        // Approved, it books on what the claim says now.
        $claims->approve($paper, $this->treasurer);
        $this->assertSame([$food->id, $camp->id], [(int) $paper->refresh()->account_id, (int) $paper->cost_center_id]);
    }

    public function test_open_supplier_invoices_get_a_due_date(): void
    {
        $supplier = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Hillside Lodge']);
        $enter = fn (string $number, string $issued) => app(SupplierInvoices::class)->enter($supplier, ['number' => $number, 'issued_on' => $issued, 'amount_cents' => 10000, 'text' => 'Tents']);
        $a = $enter('H-1', '2027-07-01');
        $b = $enter('H-2', '2027-07-14');
        $data = ['change_due_on' => true, 'due_on' => '2027-07-12'];
        Livewire::test(ManageSupplierInvoices::class)->mountTableBulkAction('bulk_edit', [$a, $b])->setTableBulkActionData($data)
            ->assertMountedActionModalSee(['1 changes.', 'Hillside Lodge H-2 – The due date cannot be before the invoice date.']);
        Livewire::test(ManageSupplierInvoices::class)->callTableBulkAction('bulk_edit', [$a, $b], $data)->assertNotified('1 changed.');
        $this->assertSame('2027-07-12', SupplierInvoice::query()->findOrFail($a->id)->due_on?->toDateString());
        $this->assertNotSame('2027-07-12', SupplierInvoice::query()->findOrFail($b->id)->due_on?->toDateString());
    }
}

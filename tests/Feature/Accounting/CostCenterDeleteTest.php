<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\EventFlatRate;
use App\Models\EventSeries;
use App\Models\ExpenseClaim;
use App\Models\FixedAsset;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Models\SupplierInvoice;
use App\Models\User;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\CostCenters;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\FixedAssets;
use App\Support\Accounting\FlatRates;
use App\Support\Accounting\Periods;
use App\Support\Accounting\SupplierInvoices;
use App\Support\Accounting\Suppliers;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Deleting a cost centre moves everything that names it and still books on it – also expense claims, supplier invoices,
 * fixed assets and flat rates – to the cost centre chosen; without one, these open documents keep the cost centre.
 */
class CostCenterDeleteTest extends TestCase
{
    use RefreshDatabase;

    private CostCenter $old;

    private CostCenter $camp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-01 10:00');
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('use_cost_centers', '1');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $this->old = CostCenter::query()->create(['name' => 'Old tours', 'carries' => true]);
        $this->camp = CostCenter::query()->create(['name' => 'Summer camp', 'carries' => true]);
        foreach ([$this->old, $this->camp] as $center) {
            $center->periods()->syncWithoutDetaching(Period::query()->pluck('id')->all());
        }
    }

    /** @return array{claim: ExpenseClaim, asset: FixedAsset, rate: EventFlatRate} documents on the old cost centre without a booking yet */
    private function documents(): array
    {
        $kim = Person::factory()->create(['first_name' => 'Kim', 'locale' => 'en']);
        $claim = app(ExpenseClaims::class)->submit($kim, ['date' => '2027-02-20', 'amount_cents' => 1990, 'purpose' => 'Glue', 'cost_center_id' => $this->old->id]);
        $asset = app(FixedAssets::class)->register(['name' => 'Tent', 'acquired_on' => '2027-02-01', 'cost_cents' => 120000, 'useful_life_years' => 4, 'cost_center_id' => $this->old->id]);
        $series = EventSeries::query()->create(['name' => 'Tours']);
        $event = Event::query()->create(['title' => 'Tour 2027', 'event_series_id' => $series->id, 'starts_at' => '2027-07-24 10:00', 'ends_at' => '2027-07-31 12:00', 'status' => 'open']);
        $rate = app(FlatRates::class)->create($event, ['name' => 'Kilometres', 'amount_cents' => 42, 'unit' => 'km', 'cost_center_id' => $this->old->id]);

        return ['claim' => $claim, 'asset' => $asset, 'rate' => $rate];
    }

    public function test_without_a_target_open_documents_keep_the_cost_centre(): void
    {
        $docs = $this->documents();
        $this->assertSame(['1 open expense claim', '1 fixed asset', '1 flat rate'], app(CostCenters::class)->openDocuments($this->old));
        try {
            app(CostCenters::class)->delete($this->old, null, true, CostCenters::confirmation(0));
            $this->fail('deleted with open documents');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('1 open expense claim, 1 fixed asset, 1 flat rate', $e->getMessage());
        }
        $this->assertTrue($this->old->exists());
        $this->assertSame($this->old->id, $docs['claim']->refresh()->cost_center_id);

        // Finished documents do not keep it: a rejected claim and an asset disposed of are left without one.
        $person = Person::factory()->create(['locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        $treasurer = User::query()->create(['name' => 'Toni', 'email' => 'toni@example.org', 'password' => 'x', 'person_id' => $person->id]);
        app(ExpenseClaims::class)->reject($docs['claim'], $treasurer, 'Twice');
        FixedAsset::query()->whereKey($docs['asset']->id)->update(['disposed_on' => '2027-02-15']);
        $docs['rate']->delete();
        app(CostCenters::class)->delete($this->old, null);
        $this->assertNull(CostCenter::query()->find($this->old->id));
        $this->assertNull($docs['claim']->refresh()->cost_center_id);
    }

    public function test_with_a_target_every_document_moves(): void
    {
        $docs = $this->documents();
        $supplier = app(Suppliers::class)->create(['name' => 'Hillside Lodge']);
        $invoice = app(SupplierInvoices::class)->enter($supplier, ['number' => 'H-1', 'issued_on' => '2027-02-10', 'amount_cents' => 50000, 'text' => 'House',
            'account_id' => Account::query()->where('name', 'Accommodation')->value('id'), 'cost_center_id' => $this->old->id]);

        app(CostCenters::class)->delete($this->old, $this->camp);
        $this->assertSame([$this->camp->id, $this->camp->id, $this->camp->id, $this->camp->id], [
            $docs['claim']->refresh()->cost_center_id, $docs['asset']->refresh()->cost_center_id, $docs['rate']->refresh()->cost_center_id,
            SupplierInvoice::query()->findOrFail($invoice->id)->cost_center_id,
        ]);
        $this->assertSame([], app(CostCenters::class)->openDocuments($this->old));
    }
}

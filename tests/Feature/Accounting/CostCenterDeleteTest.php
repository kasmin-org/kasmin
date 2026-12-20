<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Models\CostCenter;
use App\Models\ExpenseClaim;
use App\Models\FixedAsset;
use App\Models\Person;
use App\Models\SupplierInvoice;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\CostCenters;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\FixedAssets;
use App\Support\Accounting\Periods;
use App\Support\Accounting\SupplierInvoices;
use App\Support\Finance\Organisations;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\WholeAccounting;
use Tests\TestCase;

/**
 * Deleting a cost centre moves everything that names it and still books on it – also expense claims, supplier invoices and
 * fixed assets – to the cost centre chosen; without one, these open documents keep the cost centre.
 */
class CostCenterDeleteTest extends TestCase
{
    use RefreshDatabase;
    use WholeAccounting;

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
    }

    /** @return array{claim: ExpenseClaim, asset: FixedAsset} documents on the old cost centre without a booking yet */
    private function documents(): array
    {
        $kim = Person::factory()->create(['first_name' => 'Kim']);
        $claim = app(ExpenseClaims::class)->submit($kim, ['date' => '2027-02-20', 'amount_cents' => 1990, 'purpose' => 'Glue', 'cost_center_id' => $this->old->id]);
        $asset = app(FixedAssets::class)->register(['name' => 'Tent', 'acquired_on' => '2027-02-01', 'cost_cents' => 120000, 'useful_life_years' => 4, 'cost_center_id' => $this->old->id]);

        return ['claim' => $claim, 'asset' => $asset];
    }

    public function test_without_a_target_documents_keep_the_cost_centre(): void
    {
        $docs = $this->documents();
        $this->assertTrue(app(CostCenters::class)->needsTarget($this->old));
        try {
            app(CostCenters::class)->delete($this->old, null);
            $this->fail('deleted with documents');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('choose a cost centre', $e->getMessage());
        }
        $this->assertTrue($this->old->exists());
        $this->assertSame($this->old->id, $docs['claim']->refresh()->cost_center_id);

        // Without anything on it, it goes at once.
        $empty = CostCenter::query()->create(['name' => 'Empty', 'carries' => true]);
        $this->assertFalse(app(CostCenters::class)->needsTarget($empty));
        app(CostCenters::class)->delete($empty, null);
        $this->assertNull(CostCenter::query()->find($empty->id));
    }

    public function test_with_a_target_every_document_moves(): void
    {
        $docs = $this->documents();
        $supplier = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Hillside Lodge']);
        $invoice = app(SupplierInvoices::class)->enter($supplier, ['number' => 'H-1', 'issued_on' => '2027-02-10', 'amount_cents' => 50000, 'text' => 'House',
            'account_id' => Account::query()->where('name', 'Accommodation')->value('id'), 'cost_center_id' => $this->old->id]);

        app(CostCenters::class)->delete($this->old, $this->camp);
        $this->assertSame([$this->camp->id, $this->camp->id, $this->camp->id], [
            $docs['claim']->refresh()->cost_center_id, $docs['asset']->refresh()->cost_center_id,
            SupplierInvoice::query()->findOrFail($invoice->id)->cost_center_id,
        ]);
        $this->assertNull(CostCenter::query()->find($this->old->id));
    }
}

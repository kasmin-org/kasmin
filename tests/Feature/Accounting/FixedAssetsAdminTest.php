<?php

namespace Tests\Feature\Accounting;

use App\Filament\Pages\AccountingReportsPage;
use App\Filament\Resources\FixedAssets\Pages\ManageFixedAssets;
use App\Filament\Resources\SupplierInvoices\Pages\ManageSupplierInvoices;
use App\Models\Account;
use App\Models\FixedAsset;
use App\Models\JournalEntry;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Models\User;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Balances;
use App\Support\Accounting\Closing;
use App\Support\Accounting\FixedAssets;
use App\Support\Accounting\Periods;
use App\Support\Accounting\Suppliers;
use App\Support\Install\Defaults;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The admin page of the fixed assets, the asset in the form of a supplier invoice, the closing preview and the report (0.33). */
class FixedAssetsAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $treasurer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-06-30 10:00');
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->treasurer = $this->user('treasurer', 'Toni');
    }

    private function user(string $role, string $name): User
    {
        $person = Person::factory()->create(['first_name' => $name, 'last_name' => 'User', 'locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return User::query()->create(['name' => $name, 'email' => strtolower($name).'@example.org', 'password' => 'x', 'person_id' => $person->id]);
    }

    public function test_register_change_dispose_undo_and_delete_in_the_admin_interface(): void
    {
        $auditor = $this->user('auditor', 'Audrey');
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        $this->get('/admin/fixed-assets')->assertOk()->assertSee('Register asset');
        Livewire::test(ManageFixedAssets::class)->callAction('register', [
            'name' => 'Tent', 'acquired_on' => '2027-03-15', 'cost_cents' => '1200.00', 'useful_life_years' => 5,
            'account_id' => Account::system('fixed_assets')->id, 'depreciation_account_id' => Account::system('depreciation')->id,
            'acquisition' => 'booking', 'paid_from_account_id' => Account::system('bank')->id,
        ])->assertHasNoActionErrors();
        $tent = FixedAsset::query()->sole();
        $this->assertSame([120000, 'booking'], [$tent->cost_cents, $tent->acquisition]);
        $this->assertSame(-120000, app(Balances::class)->account(Account::system('bank'), '2027-12-31'));
        Livewire::test(ManageFixedAssets::class)->assertSee('Tent')->assertSee('booking no. 1');

        Livewire::test(ManageFixedAssets::class)->callTableAction('edit', $tent, ['name' => 'Big tent', 'useful_life_years' => 4, 'depreciation_account_id' => Account::system('depreciation')->id])
            ->assertHasNoTableActionErrors();
        $this->assertSame(['Big tent', 4, 120000], [$tent->refresh()->name, $tent->useful_life_years, $tent->cost_cents]);

        Livewire::test(ManageFixedAssets::class)->callTableAction('dispose', $tent, ['date' => '2027-06-10', 'proceeds' => '900.00', 'account_id' => Account::system('cash')->id, 'note' => 'Sold'])
            ->assertHasNoTableActionErrors();
        $this->assertSame('2027-06-10', $tent->refresh()->disposed_on?->toDateString());
        $this->assertSame(90000, app(Balances::class)->account(Account::system('cash'), '2027-12-31'));
        Livewire::test(ManageFixedAssets::class)->removeTableFilters()->assertTableActionHidden('delete', $tent)->callTableAction('undo', $tent);
        $this->assertNull($tent->refresh()->disposed_on);
        $this->assertSame(0, app(Balances::class)->account(Account::system('cash'), '2027-12-31'));

        // Deleting is only for an asset without bookings of its own (the disposal and its reversal stay in the books).
        Livewire::test(ManageFixedAssets::class)->assertTableActionHidden('delete', $tent);
        Livewire::test(ManageFixedAssets::class)->callAction('register', [
            'name' => 'Typo', 'acquired_on' => '2027-03-15', 'cost_cents' => '50.00', 'useful_life_years' => 2,
            'account_id' => Account::system('fixed_assets')->id, 'depreciation_account_id' => Account::system('depreciation')->id,
            'acquisition' => 'booking', 'paid_from_account_id' => Account::system('bank')->id,
        ])->assertHasNoActionErrors();
        $typo = FixedAsset::query()->where('name', 'Typo')->sole();
        Livewire::test(ManageFixedAssets::class)->callTableAction('delete', $typo);
        $this->assertSame(['Big tent'], FixedAsset::query()->pluck('name')->all());
        $this->assertSame(-120000, app(Balances::class)->account(Account::system('bank'), '2027-12-31'), 'the booking of the deleted one is reversed');

        $this->actingAs($auditor)->withSession(['two_factor_passed' => true]);
        $this->get('/admin/fixed-assets')->assertOk()->assertDontSee('Register asset');
    }

    public function test_a_disposal_after_the_last_period_names_the_period_in_the_way(): void
    {
        $tent = app(FixedAssets::class)->register(['name' => 'Tent', 'acquired_on' => '2027-03-15', 'cost_cents' => 120000, 'useful_life_years' => 5,
            'account_id' => Account::system('fixed_assets')->id, 'depreciation_account_id' => Account::system('depreciation')->id, 'acquisition' => 'existing']);
        $this->travelTo('2028-01-10 10:00');
        try {
            app(FixedAssets::class)->dispose($tent, '2028-01-05', 0, null, 'Broken');
            $this->fail('refused');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('after the last period “2027”', $e->getMessage());
        }
        // The field says it at once, below the date, before saving (R12).
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        Livewire::test(ManageFixedAssets::class)->callTableAction('dispose', $tent, ['date' => '2028-01-05', 'note' => 'Broken'])
            ->assertHasTableActionErrors(['date']);
        $this->assertNull($tent->refresh()->disposed_on);
    }

    public function test_a_supplier_invoice_on_an_asset_account_registers_the_asset_and_the_closing_preview_and_report_show_it(): void
    {
        $rental = app(Suppliers::class)->create(['name' => 'Tent Rental Ltd']);
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        Livewire::test(ManageSupplierInvoices::class)->callAction('enter', [
            'supplier_id' => $rental->id, 'number' => 'T-15', 'issued_on' => '2027-03-15', 'due_on' => '2027-04-15', 'amount_cents' => '1200.00',
            'account_id' => Account::system('fixed_assets')->id, 'text' => 'Tent', 'asset_name' => 'Big top', 'useful_life_years' => 5,
            'depreciation_account_id' => Account::system('depreciation')->id,
        ])->assertHasNoActionErrors();
        $asset = FixedAsset::query()->sole();
        $this->assertSame(['Big top', 5, 'invoice'], [$asset->name, $asset->useful_life_years, $asset->acquisition]);
        Livewire::test(ManageFixedAssets::class)->assertSee('supplier invoice T-15')->assertTableActionHidden('delete', $asset);

        $period = Period::query()->sole();
        $this->get('/admin/periods')->assertOk();
        $preview = view('filament.accounting.closing-preview', ['preview' => app(Closing::class)->preview($period)])->render();
        $this->assertStringContainsString('Depreciation of fixed assets', $preview);
        $this->assertStringContainsString('Big top', $preview);
        $this->assertStringContainsString('200,00 €', $preview);

        Livewire::test(AccountingReportsPage::class)->set('report', 'fixed_assets')->set('period', $period->id)
            ->assertSee('Fixed assets 2027 (provisional, not closed)')->assertSee('Big top')->assertSee('1.000,00 €');
        $this->assertSame(1, count(app(FixedAssets::class)->forPeriod($period)));
        app(Closing::class)->close($period);
        $this->assertSame(1, JournalEntry::query()->where('kind', 'depreciation')->count());
    }
}

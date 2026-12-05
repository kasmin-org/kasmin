<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Support\Install\Defaults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The update to 0.33 of an installation that keeps its accounts already: the new system accounts take over an own account
 * with their standard name and type – whichever migration runs first – instead of adding a second one ("… 2").
 */
class SystemAccountsUpgradeTest extends TestCase
{
    use RefreshDatabase;

    private const array NEW = ['suspense', 'supplier_payables', 'fixed_assets', 'prepaid_expenses', 'deferred_income', 'depreciation', 'asset_disposals', 'asset_sales'];

    public function test_own_accounts_with_the_standard_names_become_the_new_system_accounts(): void
    {
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        // A chart of 0.32: the system accounts of 0.33 are missing, the organisation had own ones with these names.
        foreach (self::NEW as $key) {
            Account::system($key)->delete();
        }
        $own = [
            'prepaid_expenses' => Account::query()->create(['name' => 'Prepaid expenses', 'type' => 'asset', 'sort' => 61]),
            'fixed_assets' => Account::query()->create(['name' => 'Ausstattung (Anlagen)', 'type' => 'asset', 'sort' => 62]), // the German name counts as well
            'supplier_payables' => Account::query()->create(['name' => 'Payables to suppliers', 'type' => 'liability', 'sort' => 63]),
            'depreciation' => Account::query()->create(['name' => 'Depreciation', 'type' => 'expense', 'sort' => 64]),
        ];
        $otherType = Account::query()->create(['name' => 'Deferred income', 'type' => 'income', 'sort' => 65]);

        // The migrations of 0.33 in their order: the first one already installs the missing system accounts.
        foreach (['2027_01_10_000000_add_unclear_payments', '2027_02_20_400100_create_supplier_invoices', '2027_02_20_400200_create_fixed_assets', '2027_03_10_000400_add_deferrals'] as $migration) {
            (require base_path('database/migrations/'.$migration.'.php'))->up();
        }

        foreach ($own as $key => $account) {
            $this->assertSame($account->id, Account::system($key)->id, $key.' takes over the own account');
        }
        $this->assertNull($otherType->refresh()->system_key, 'another type stays an own account');
        $this->assertSame(['Deferred income 2', 'liability'], [Account::system('deferred_income')->name, Account::system('deferred_income')->type]);
        foreach (self::NEW as $key) {
            $this->assertNotNull(Account::query()->where('system_key', $key)->first(), $key);
        }
        $this->assertSame(['Deferred income 2'], Account::query()->where('name', 'like', '% 2')->pluck('name')->all(), 'no second account otherwise');
    }
}

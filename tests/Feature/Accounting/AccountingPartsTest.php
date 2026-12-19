<?php

namespace Tests\Feature\Accounting;

use App\Filament\Pages\AccountingReportsPage;
use App\Filament\Pages\AccountingSettingsPage;
use App\Filament\Pages\DeferralsPage;
use App\Filament\Resources\ExpenseClaims\ExpenseClaimResource;
use App\Filament\Resources\FixedAssets\FixedAssetResource;
use App\Filament\Support\FinanceMenu;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\ExpenseClaim;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\NotificationSubscription;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Deferrals;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\FixedAssets;
use App\Support\Accounting\Periods;
use App\Support\Accounting\SupplierInvoices;
use App\Support\Finance\Organisations;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** N11 (F33, F39): expense claims, and what only a balance sheet needs, are off in a new installation and leave no trace there. */
class AccountingPartsTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    private Event $camp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-11-15 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('ai_processing', 'all');
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'ada@example.org');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        $this->camp = Event::query()->create(['title' => 'Spring camp', 'starts_at' => '2028-04-10', 'ends_at' => '2028-04-14', 'status' => 'draft']);
    }

    private function token(): string
    {
        return ApiToken::issue($this->admin, 'Books', ['finance:read', 'finance:write', 'approvals:decide', 'settings:write'])['plain'];
    }

    /** A deposit for the camp of next year, invoiced this year. */
    private function deposit(): void
    {
        $lodge = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Hillside Lodge']);
        app(SupplierInvoices::class)->enter($lodge, ['number' => 'H-1', 'issued_on' => '2027-11-15', 'amount_cents' => 100000,
            'account_id' => Account::query()->where('name', 'Accommodation')->sole()->id, 'event_id' => $this->camp->id, 'text' => 'Deposit']);
    }

    /** @return list<string> where the costs of the camp are up to that day (without what is owed to the supplier) */
    private function accountsOfTheCamp(string $day): array
    {
        $sums = [];
        foreach (JournalEntry::query()->whereDate('date', '<=', $day)->with('lines.account')->get() as $entry) {
            foreach ($entry->lines->where('event_id', $this->camp->id)->reject(fn (JournalLine $l): bool => $l->account?->system_key === 'supplier_payables') as $line) {
                $name = (string) $line->account?->name;
                $sums[$name] = ($sums[$name] ?? 0) + $line->debit_cents - $line->credit_cents;
            }
        }

        return array_keys(array_filter($sums, fn (int $cents): bool => $cents !== 0));
    }

    public function test_they_are_off_in_a_new_installation_and_leave_no_trace(): void
    {
        $this->assertSame([true, false, false], [Accounting::used(), Accounting::expenses(), Accounting::balanceSheet()]);
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        foreach ([ExpenseClaimResource::getUrl(), FixedAssetResource::getUrl(), DeferralsPage::getUrl()] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->assertNull(FinanceMenu::url('expenses'));
        $this->assertSame(['journal', 'supplier_invoices'], array_keys(FinanceMenu::tabs('journal')));
        $reports = Livewire::test(AccountingReportsPage::class)->instance();
        $this->assertInstanceOf(AccountingReportsPage::class, $reports);
        $this->assertArrayNotHasKey('fixed_assets', $reports->reports());
        $this->get('/portal')->assertOk()->assertDontSeeHtml('data-expenses-link');
        $this->assertNotContains('expense_claims', NotificationSubscription::topicsFor($this->admin));
        $this->assertFalse(SupplierInvoices::accounts()->contains('system_key', 'fixed_assets'));

        $token = $this->token();
        $this->withToken($token)->getJson('/api/v1/expense-claims')->assertConflict()->assertJsonPath('message', __('accounting.switch.expenses_off_api'));
        foreach (['assets', 'deferrals'] as $path) {
            $this->withToken($token)->getJson('/api/v1/accounting/'.$path)->assertConflict()->assertJsonPath('message', __('accounting.switch.balance_sheet_off_api'));
        }
    }

    public function test_without_deferrals_an_amount_counts_when_it_is_booked(): void
    {
        $this->deposit();
        $this->assertSame(['Accommodation'], $this->accountsOfTheCamp('2027-12-31'));
        $this->assertSame(0, JournalEntry::query()->whereHas('lines', fn ($q) => $q->whereNotNull('deferred_account_id'))->count());
        $this->assertSame([[], []], [app(Deferrals::class)->plan(), app(Deferrals::class)->periodMoves()], 'nothing is moved in the night');
    }

    public function test_switched_on_the_amounts_of_open_periods_are_deferred_in_the_night_and_then_it_stays_on(): void
    {
        $this->deposit();
        Accounting::setBalanceSheet(true, 'accounting');
        app(Deferrals::class)->run();
        $this->assertSame(['Prepaid expenses'], $this->accountsOfTheCamp('2027-12-31'), 'waits for the period of the camp');
        try {
            Accounting::setBalanceSheet(false, 'accounting');
            $this->fail('An amount is still deferred.');
        } catch (AccountingException $e) {
            $this->assertSame(__('accounting.switch.deferred_left'), $e->getMessage());
        }
        // The camp begins: the amount is moved into its period, and the switch can be switched off again.
        $this->travelTo(Carbon::parse('2028-04-11 10:00'));
        app(Deferrals::class)->run();
        $this->assertSame(['Accommodation'], $this->accountsOfTheCamp('2028-12-31'));
        Accounting::setBalanceSheet(false, 'accounting');
        $this->assertFalse(Accounting::balanceSheet());
        $this->assertSame(2, AuditEvent::query()->where('action', 'accounting.balance_sheet_changed')->where('category', 'finance')->count());
    }

    public function test_with_a_fixed_asset_it_stays_on(): void
    {
        Accounting::setBalanceSheet(true, 'accounting');
        app(FixedAssets::class)->register(['name' => 'Trailer', 'acquired_on' => '2027-03-01', 'cost_cents' => 240000, 'useful_life_years' => 8, 'cost_center_id' => CostCenter::default()->id]);
        $this->assertSame(trans_choice('accounting.switch.assets_left', 1, ['count' => 1]), Accounting::whyBalanceSheetStays());
        $this->withToken($this->token())->patchJson('/api/v1/settings', ['use_balance_sheet' => false])->assertUnprocessable()->assertJsonValidationErrors('use_balance_sheet');
    }

    public function test_expense_claims_are_switched_off_only_when_none_is_open(): void
    {
        $token = $this->token();
        $this->withToken($token)->patchJson('/api/v1/settings', ['use_expenses' => true])->assertOk()->assertJsonPath('data.use_expenses', '1');
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true])->get(ExpenseClaimResource::getUrl())->assertOk();
        $this->get('/portal')->assertOk()->assertSeeHtml('data-expenses-link');
        $claim = app(ExpenseClaims::class)->submit($this->admin, ['date' => '2027-11-10', 'amount_cents' => 1250, 'purpose' => 'Paper']);
        Livewire::test(AccountingSettingsPage::class)->set('data.'.Accounting::EXPENSES, false);
        $this->assertTrue(Accounting::expenses(), 'one claim waits');
        $this->withToken($token)->patchJson('/api/v1/settings', ['use_expenses' => false])->assertUnprocessable()
            ->assertJsonPath('errors.use_expenses.0', trans_choice('accounting.switch.expenses_open', 1, ['count' => 1]));
        app(ExpenseClaims::class)->reject($claim, $this->admin, 'Private');
        Livewire::test(AccountingSettingsPage::class)->set('data.'.Accounting::EXPENSES, false);
        $this->assertFalse(Accounting::expenses());
        $this->assertSame(1, ExpenseClaim::query()->count(), 'stays stored');
    }
}

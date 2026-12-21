<?php

namespace Tests\Feature\Accounting;

use App\Filament\Pages\AccountingReportsPage;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Budget;
use App\Models\CostCenter;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\Closing;
use App\Support\Accounting\FixedAssets;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Periods;
use App\Support\Accounting\ReportPack;
use App\Support\Accounting\SupplierInvoices;
use App\Support\Finance\Organisations;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Support\WholeAccounting;
use Tests\TestCase;

/** The report pack of a period for the audit: cover page, every report, checks, one PDF, logged. */
class ReportPackTest extends TestCase
{
    use RefreshDatabase;
    use WholeAccounting;

    private Person $auditor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2028-01-20 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        Settings::set('organisation_name', 'Example Holiday Camps');
        $person = Person::factory()->create(['first_name' => 'Audrey', 'last_name' => 'Auditor']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'auditor')->value('id')]);
        $this->auditor = self::loginAddress($person->id, 'audrey@example.org');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $journal = app(Journal::class);
        $journal->post(['date' => '2027-01-01', 'text' => 'Opening', 'kind' => 'opening'], [['account' => 'bank', 'debit' => 100000], ['account' => 'funds', 'credit' => 100000]]);
        $journal->post(['date' => '2027-05-01', 'text' => 'Donation'], [['account' => 'bank', 'debit' => 25000], ['account' => 'donations', 'credit' => 25000]]);
        $journal->post(['date' => '2027-06-01', 'text' => 'Shop'], [['account' => Account::query()->where('name', 'Food')->firstOrFail(), 'debit' => 4250], ['account' => 'cash', 'credit' => 4250]]);
    }

    public function test_the_pack_has_a_cover_every_report_and_checks_that_add_up(): void
    {
        Settings::set('use_balance_sheet', '0');
        $period = Period::query()->where('name', '2027')->firstOrFail();
        $this->actingAs($this->auditor);
        $pack = app(ReportPack::class)->build($period);
        $this->assertSame(['cash', 'assets', 'open_items', 'journal'], array_keys($pack['tables']), 'without cost centres, funds and balance sheet');
        $this->assertSame(['Example Holiday Camps', 'Audrey Auditor'], [$pack['organisation'], $pack['created_by']]);
        $this->assertSame(['income' => 25000, 'expense' => 4250, 'surplus' => 20750, 'money_start' => 100000, 'money_end' => 120750, 'net' => 120750, 'bookings' => 3], $pack['figures']);
        $this->assertSame(['cash' => 0, 'assets' => 0, 'journal' => 0], $pack['checks']);
        $this->assertStringContainsString('open', $pack['status']);

        Settings::set('use_cost_centers', '1');
        Settings::set('use_funds', '1');
        Settings::set('use_balance_sheet', '1'); // balance sheet and income statement only for an association that keeps a balance sheet
        CostCenter::query()->create(['name' => 'Camp', 'carries' => true]);
        $closer = self::loginAddress(Person::factory()->create(['first_name' => 'Terry', 'last_name' => 'Treasurer'])->id, 'terry@example.org');
        $this->actingAs($closer);
        app(Closing::class)->close($period->refresh());
        $this->actingAs($this->auditor);
        $pack = app(ReportPack::class)->build($period->refresh());
        $this->assertSame(['cash', 'assets', 'balance', 'income', 'cost_centers', 'funds', 'open_items', 'journal'], array_keys($pack['tables']));
        $this->assertStringContainsString('by Terry Treasurer', $pack['status']);
        $this->assertSame(20750, $pack['figures']['result'], 'the closing is no income or expense');
        $this->assertSame(['cash' => 0, 'assets' => 0, 'journal' => 0], $pack['checks']);

        $html = view('pdf.report-pack', ['pack' => $pack])->render();
        foreach (['Report pack for the audit', 'Example Holiday Camps', 'Income and expenditure account 2027', 'Statement of assets on 31/12/2027', 'Balance sheet on 31/12/2027',
            'Income statement 2027', 'Cost centres 2027', 'Statement of funds 2027', 'Open items on 31/12/2027', 'Journal 2027', 'adds up', 'Audrey Auditor'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('The period is not closed', $html);
        $pdf = app(ReportPack::class)->pdf($period);
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertEqualsCanonicalizing(['period' => '2027', 'format' => 'pdf'], AuditEvent::query()->where('action', 'accounting.report_pack_created')->sole()->meta);
    }

    public function test_the_pack_has_the_budget_the_fixed_assets_and_the_open_supplier_invoices_when_there_are_any(): void
    {
        Settings::set('use_budgets', '1'); // 0.39: only with "Use budgets" (BudgetsOptionalTest)
        $period = Period::query()->where('name', '2027')->firstOrFail();
        $food = Account::query()->where('name', 'Food')->firstOrFail();
        Budget::query()->create(['period_id' => $period->id, 'cost_center_id' => CostCenter::default()->id, 'account_id' => $food->id, 'amount_cents' => -5000]);
        $lodge = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Hillside Lodge']);
        app(SupplierInvoices::class)->enter($lodge, ['number' => 'L-7', 'issued_on' => '2027-11-02', 'amount_cents' => 30000, 'account_id' => $food->id, 'text' => 'Bread']);
        app(FixedAssets::class)->register(['name' => 'Tent', 'account_id' => Account::system('fixed_assets')->id, 'acquired_on' => '2027-03-01', 'cost_cents' => 120000,
            'useful_life_years' => 4, 'acquisition' => 'booking', 'paid_from_account_id' => Account::system('bank')->id]);
        $this->actingAs($this->auditor);
        $pack = app(ReportPack::class)->build($period);
        $this->assertSame(['cash', 'assets', 'balance', 'income', 'budget', 'fixed_assets', 'open_items', 'payables', 'journal'], array_keys($pack['tables']));
        $html = view('pdf.report-pack', ['pack' => $pack])->render();
        foreach (['Budget 2027', 'Open supplier invoices on 31/12/2027', 'Hillside Lodge', 'L-7', 'Tent'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        // Amounts right-aligned, the texts of the supplier invoices not.
        $this->assertStringContainsString('<tr><td class="">Hillside Lodge</td><td class="">L-7</td><td class="">02/11/2027</td><td class="">02/11/2027</td><td class="amount">300,00 €</td>', $html);
    }

    public function test_the_pack_from_the_page_rest_and_mcp(): void
    {
        Settings::set('ai_processing', 'non_confidential');
        $admin = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $user = self::loginAddress($admin->id, 'ada@example.org');
        $this->actingAs($this->auditor)->withSession(['two_factor_passed' => true]);
        $period = Period::query()->where('name', '2027')->firstOrFail();
        Livewire::test(AccountingReportsPage::class)->assertActionVisible('pack')->callAction('pack', ['period' => $period->id])->assertFileDownloaded('Report-pack-2027.pdf');
        $this->assertSame($this->auditor->id, AuditEvent::query()->where('action', 'accounting.report_pack_created')->sole()->actor_id);

        $token = ApiToken::issue($user, 'audit', ['finance:read'], true)['plain'];
        $answer = $this->withToken($token)->getJson('/api/v1/accounting/report-pack?period=2027')->assertOk();
        $this->assertSame([250, 42.5, 207.5, 3], [$answer->json('data.figures.income'), $answer->json('data.figures.expense'), $answer->json('data.figures.surplus'), $answer->json('data.figures.bookings')]);
        $this->assertSame(['cash' => 0, 'assets' => 0, 'journal' => 0], $answer->json('data.checks'));
        $this->assertSame('API token “audit” for Ada Admin', $answer->json('data.created_by'));
        $this->assertSame(['cash', 'assets', 'balance', 'income', 'open_items', 'journal'], array_column((array) $answer->json('data.reports'), 'report'));
        $this->withToken($token)->get('/api/v1/accounting/report-pack?format=pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->withToken($token)->getJson('/api/v1/accounting/report-pack?period=1999')->assertJsonValidationErrors('period');
        $this->assertSame(['json', 'pdf'], AuditEvent::query()->where('action', 'accounting.report_pack_created')->where('actor_type', 'api')->orderBy('id')->get()->map(fn (AuditEvent $e) => $e->meta['format'] ?? null)->all());

        $mcp = $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'get_report_pack', 'arguments' => ['period' => '2027', 'format' => 'pdf']]])->assertOk();
        $this->assertSame(207.5, json_decode((string) $mcp->json('result.content.0.text'), true)['data']['figures']['surplus'] ?? null, 'a tool answers with the content, never a file');
        $this->assertSame('mcp', AuditEvent::query()->where('action', 'accounting.report_pack_created')->latest('id')->firstOrFail()->actor_type);
    }
}

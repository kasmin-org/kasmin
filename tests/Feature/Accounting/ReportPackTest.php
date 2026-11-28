<?php

namespace Tests\Feature\Accounting;

use App\Filament\Pages\AccountingReportsPage;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\CostCenter;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Models\User;
use App\Support\Accounting\Closing;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Periods;
use App\Support\Accounting\ReportPack;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** The report pack of a period for the audit: cover page, every report, checks, one PDF, logged. */
class ReportPackTest extends TestCase
{
    use RefreshDatabase;

    private User $auditor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2028-01-20 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        Settings::set('organisation_name', 'Example Holiday Camps');
        $person = Person::factory()->create(['first_name' => 'Audrey', 'last_name' => 'Auditor', 'locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'auditor')->value('id')]);
        $this->auditor = User::query()->create(['name' => 'Audrey', 'email' => 'audrey@example.org', 'password' => 'x', 'person_id' => $person->id]);
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $journal = app(Journal::class);
        $journal->post(['date' => '2027-01-01', 'text' => 'Opening', 'kind' => 'opening'], [['account' => 'bank', 'debit' => 100000], ['account' => 'funds', 'credit' => 100000]]);
        $journal->post(['date' => '2027-05-01', 'text' => 'Donation'], [['account' => 'bank', 'debit' => 25000], ['account' => 'donations', 'credit' => 25000]]);
        $journal->post(['date' => '2027-06-01', 'text' => 'Shop'], [['account' => Account::query()->where('name', 'Food')->firstOrFail(), 'debit' => 4250], ['account' => 'cash', 'credit' => 4250]]);
    }

    public function test_the_pack_has_a_cover_every_report_and_checks_that_add_up(): void
    {
        $period = Period::query()->where('name', '2027')->firstOrFail();
        $this->actingAs($this->auditor);
        $pack = app(ReportPack::class)->build($period);
        $this->assertSame(['cash', 'assets', 'balance', 'income', 'open_items', 'journal'], array_keys($pack['tables']), 'without cost centres and funds');
        $this->assertSame(['Example Holiday Camps', 'Audrey Auditor'], [$pack['organisation'], $pack['created_by']]);
        $this->assertSame(['income' => 25000, 'expense' => 4250, 'surplus' => 20750, 'result' => 20750, 'money_start' => 100000, 'money_end' => 120750, 'net' => 120750, 'bookings' => 3], $pack['figures']);
        $this->assertSame(['cash' => 0, 'assets' => 0, 'journal' => 0], $pack['checks']);
        $this->assertStringContainsString('open', $pack['status']);

        Settings::set('use_cost_centers', '1');
        Settings::set('use_funds', '1');
        CostCenter::query()->create(['name' => 'Camp', 'carries' => true]);
        $closer = User::query()->create(['name' => 'Terry', 'email' => 'terry@example.org', 'password' => 'x', 'person_id' => Person::factory()->create(['first_name' => 'Terry', 'last_name' => 'Treasurer'])->id]);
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

    public function test_the_pack_from_the_page_rest_and_mcp(): void
    {
        Settings::set('ai_processing', 'non_confidential');
        $admin = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $user = User::query()->create(['name' => 'Ada', 'email' => 'ada@example.org', 'password' => 'x', 'person_id' => $admin->id]);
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

<?php

namespace Tests\Feature\Accounting;

use App\Filament\Pages\AccountingReportsPage;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\CostCenter;
use App\Models\JournalEntry;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\Journal;
use App\Support\Accounting\JournalExport;
use App\Support\Accounting\Periods;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The export of the journal for the tax adviser (docs/admin/accounting.md, "Export for the tax adviser"): two documented
 * layouts, persons by their public id unless names are wanted, every export logged.
 */
class JournalExportTest extends TestCase
{
    use RefreshDatabase;

    private Period $period;

    private Person $payer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-04-01 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        Settings::set('use_cost_centers', '1');
        $this->period = app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $camp = CostCenter::query()->create(['name' => 'Summer camp', 'carries' => true]);
        $this->period->costCenters()->attach($camp->id);
        $this->payer = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash']);
        foreach (['bank' => '2800', 'cash' => '2700', 'receivables' => '2000', 'event_income' => '4000', 'discounts' => '4090'] as $key => $number) {
            Account::system($key)->update(['number' => $number]);
        }
        Account::query()->where('name', 'Food')->update(['number' => '5000']);
        $journal = app(Journal::class);
        // The examples of the documentation: a shop receipt on two accounts, an invoice with a discount, its payment.
        $journal->post(['date' => '2027-03-01', 'text' => 'Shop', 'receipt' => 'S-17'], [
            ['account' => Account::query()->where('name', 'Food')->firstOrFail(), 'debit' => 3000, 'cost_center' => $camp], ['account' => Account::query()->where('name', 'Material')->firstOrFail(), 'debit' => 1250, 'cost_center' => $camp],
            ['account' => 'cash', 'credit' => 4250],
        ]);
        $journal->post(['date' => '2027-03-05', 'text' => 'Invoice 2027-001 – Alex Ash', 'receipt' => '2027-001', 'kind' => 'invoice'], [
            ['account' => 'receivables', 'debit' => 40000, 'person_id' => $this->payer->id, 'text' => 'Alex Ash'],
            ['account' => 'event_income', 'credit' => 45000, 'cost_center' => $camp, 'text' => 'Summer camp – Ann Ash'],
            ['account' => 'discounts', 'debit' => 5000, 'cost_center' => $camp, 'text' => 'Sibling discount'],
        ]);
        $journal->post(['date' => '2027-03-20', 'text' => 'Payment Alex Ash: invoice 2027-001', 'receipt' => '2027-001', 'kind' => 'payment'], [
            ['account' => 'bank', 'debit' => 40000], ['account' => 'receivables', 'credit' => 40000, 'person_id' => $this->payer->id],
        ]);
    }

    /** @return list<list<string>> */
    private function rows(string $layout, bool $names = false): array
    {
        return app(JournalExport::class)->table($this->period->starts_on, $this->period->ends_on, $layout, $names)['rows'];
    }

    public function test_the_kasmin_layout_has_one_row_per_line_and_only_public_ids(): void
    {
        $table = app(JournalExport::class)->table($this->period->starts_on, $this->period->ends_on, 'kasmin', false);
        $this->assertSame(['Date', 'Booking number', 'Receipt', 'Account number', 'Account', 'Counter account number', 'Counter account', 'Debit', 'Credit', 'Cost centre',
            'Fund', 'Person', 'Text', 'Note of the line', 'Kind', 'Reverses booking', 'Event'], $table['headers'], 'new columns only at the end');
        $this->assertSame([
            ['2027-03-01', '1', 'S-17', '5000', 'Food', '2700', 'Cash', '30.00', '', 'Summer camp', '', '', 'Shop', '', 'Typed in', '', ''],
            ['2027-03-01', '1', 'S-17', '', 'Material', '2700', 'Cash', '12.50', '', 'Summer camp', '', '', 'Shop', '', 'Typed in', '', ''],
            ['2027-03-01', '1', 'S-17', '2700', 'Cash', '', '', '', '42.50', '', '', '', 'Shop', '', 'Typed in', '', ''],
        ], array_slice($table['rows'], 0, 3), 'the cash line has two counter accounts: none is named');
        $invoice = array_slice($table['rows'], 3, 3);
        $this->assertSame([$this->payer->public_id, '', '4000'], [$invoice[0][11], $invoice[0][13], $invoice[0][5]], 'public id, no note; the other side has one line');
        $this->assertSame(['', '450.00', ''], [$invoice[1][5], $invoice[1][8], $invoice[1][13]], 'income against receivables and discount: no single counter account');
        $this->assertSame(['4000', '50.00'], [$invoice[2][5], $invoice[2][7]]);

        $named = $this->rows('kasmin', true);
        $this->assertSame(['Alex Ash', 'Alex Ash'], [$named[3][11], $named[3][13]]);
        $this->assertSame('Summer camp – Ann Ash', $named[4][13]);

        // A reversal names the booking it reverses; German installations write a decimal comma.
        app(Journal::class)->reverse(JournalEntry::query()->where('number', 1)->firstOrFail());
        Settings::set('default_locale', 'de');
        $reversal = array_values(array_filter($this->rows('kasmin'), fn (array $row) => $row[1] === '4')); // dated like the booking it reverses
        $this->assertSame(['4', '1', '', '30,00'], [$reversal[0][1], $reversal[0][15], $reversal[0][7], $reversal[0][8]]);
    }

    public function test_the_layout_for_accounting_software_pairs_account_and_counter_account(): void
    {
        $rows = $this->rows('bmd_datev');
        $this->assertSame(['30,00', 'S', 'EUR', '5000', '2700', '', '01.03.2027', 'S-17', 'Shop', 'Summer camp', 'Food', 'Cash', '', '', '1', 'Typed in', ''], $rows[0]);
        $this->assertSame(['12,50', 'Material', '2700'], [$rows[1][0], $rows[1][3], $rows[1][4]], 'an account without number: its name');
        // Receivables 400 and discount 50 against income 450: two rows of one receipt.
        $this->assertSame([['400,00', '2000', '4000', 'Summer camp', $this->payer->public_id], ['50,00', '4090', '4000', 'Summer camp', '']],
            array_map(fn (array $r) => [$r[0], $r[3], $r[4], $r[9], $r[13]], array_slice($rows, 2, 2)));
        $this->assertSame(['400,00', '2800', '2000', '20.03.2027', '2027-001'], [$rows[4][0], $rows[4][3], $rows[4][4], $rows[4][6], $rows[4][7]]);

        // A booking of three debit and two credit lines: every amount once, no row without both accounts.
        app(Journal::class)->post(['date' => '2027-03-30', 'text' => str_repeat('A long text ', 8)], [
            ['account' => 'bank', 'debit' => 100], ['account' => 'cash', 'debit' => 200], ['account' => Account::query()->where('name', 'Food')->firstOrFail(), 'debit' => 300],
            ['account' => 'receivables', 'credit' => 250, 'person_id' => $this->payer->id], ['account' => 'donations', 'credit' => 350],
        ]);
        $split = array_slice($this->rows('bmd_datev'), 5);
        $this->assertSame([['1,00', '2800', '2000'], ['1,50', '2700', '2000'], ['0,50', '2700', 'Donations'], ['3,00', '5000', 'Donations']],
            array_map(fn (array $r) => [$r[0], $r[3], $r[4]], $split));
        $this->assertSame(['4', 60], [$split[0][7], mb_strlen($split[0][8])], 'no receipt: the booking number; the text cut to 60 characters');
    }

    public function test_the_files_their_encoding_and_every_export_is_logged(): void
    {
        Account::query()->where('name', 'Food')->update(['name' => 'Café']);
        $export = app(JournalExport::class);
        $kasmin = $export->csv($this->period->starts_on, $this->period->ends_on, 'kasmin', false);
        $this->assertStringStartsWith("\xEF\xBB\xBFDate;\"Booking number\";Receipt;", $kasmin);
        $this->assertStringContainsString('Café', $kasmin);
        $software = $export->csv($this->period->starts_on, $this->period->ends_on, 'bmd_datev', true);
        $this->assertStringStartsWith('Umsatz;Soll/Haben-Kennzeichen;"WKZ Umsatz";Konto;', $software);
        $this->assertStringContainsString("Caf\xE9", $software, 'Windows-1252');
        $this->assertStringContainsString("\r\n", $software);
        $this->assertSame([['kasmin', false, 8], ['bmd_datev', true, 5]], AuditEvent::query()->where('action', 'accounting.journal_exported')->orderBy('id')->get()
            ->map(fn (AuditEvent $e) => [$e->meta['layout'] ?? null, $e->meta['names'] ?? null, $e->meta['rows'] ?? null])->all(), 'layout, names, rows');
        $this->assertSame(1, $export->withoutNumber($this->period->starts_on, $this->period->ends_on), 'Material has no number');
    }

    /**
     * Review of package 19: while "Use account numbers" is off the field Number is hidden – the hint of the export says to switch
     * it on instead of only asking for numbers that cannot be typed in.
     */
    public function test_review_p19_the_export_says_to_switch_on_account_numbers(): void
    {
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($admin->id, 'ada@example.org'))->withSession(['two_factor_passed' => true]);
        Settings::set('use_account_numbers', '0');
        Livewire::test(AccountingReportsPage::class)->mountAction('tax_export')->fillForm(['period' => $this->period->id])
            ->assertMountedActionModalSee('Switch on “Use account numbers” in the accounting settings');
        Settings::set('use_account_numbers', '1');
        $page = Livewire::test(AccountingReportsPage::class)->mountAction('tax_export')->fillForm(['period' => $this->period->id]);
        $page->assertMountedActionModalSee('1 accounts used in this period have no number');
        $page->assertMountedActionModalDontSee('Switch on “Use account numbers”');
    }

    public function test_the_export_from_the_page_rest_and_mcp(): void
    {
        Settings::set('ai_processing', 'non_confidential');
        $admin = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $person = self::loginAddress($admin->id, 'ada@example.org');
        $auditorPerson = Person::factory()->create();
        $auditorPerson->roleAssignments()->create(['role_id' => Role::query()->where('key', 'auditor')->value('id')]);
        $auditor = self::loginAddress($auditorPerson->id, 'audrey@example.org');

        $this->actingAs($auditor)->withSession(['two_factor_passed' => true]);
        Livewire::test(AccountingReportsPage::class)->assertActionVisible('tax_export')
            ->callAction('tax_export', ['period' => $this->period->id, 'layout' => 'bmd_datev', 'names' => false])->assertFileDownloaded('journal-2027-01-01-2027-12-31-bmd_datev.csv');
        $this->assertSame($auditor->id, AuditEvent::query()->where('action', 'accounting.journal_exported')->sole()->actor_id);

        $token = ApiToken::issue($person, 'tax', ['finance:read'], true)['plain'];
        $this->withToken($token)->get('/api/v1/accounting/journal-export?period=2027')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertHeader('Content-Disposition', 'attachment; filename="journal-2027-01-01-2027-12-31-kasmin.csv"');
        $json = $this->withToken($token)->getJson('/api/v1/accounting/journal-export?from=2027-03-01&to=2027-03-10&layout=bmd_datev&format=json&names=1')->assertOk();
        $this->assertSame([4, 'Alex Ash'], [count((array) $json->json('data.rows')), $json->json('data.rows.2.13')]);
        $this->withToken($token)->getJson('/api/v1/accounting/journal-export?layout=excel')->assertJsonValidationErrors('layout');
        $this->withToken($token)->getJson('/api/v1/accounting/journal-export?from=2027-03-10')->assertJsonValidationErrors('to');
        $this->withToken(ApiToken::issue($person, 'people', ['people:read'])['plain'])->getJson('/api/v1/accounting/journal-export')->assertForbidden();

        $mcp = $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'export_journal', 'arguments' => ['period' => '2027']]])->assertOk();
        $answer = json_decode((string) $mcp->json('result.content.0.text'), true);
        $this->assertSame(['kasmin', 8, $this->payer->public_id], [$answer['data']['layout'] ?? null, count($answer['data']['rows'] ?? []), $answer['data']['rows'][3][11] ?? null]);
        $this->assertSame(['csv', 'json', 'json'], AuditEvent::query()->where('action', 'accounting.journal_exported')->where('actor_type', '!=', 'person')->orderBy('id')->get()->map(fn (AuditEvent $e) => $e->meta['format'] ?? null)->all());
    }
}

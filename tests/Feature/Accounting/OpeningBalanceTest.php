<?php

namespace Tests\Feature\Accounting;

use App\Filament\Pages\OpeningBalancePage;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Fund;
use App\Models\JournalEntry;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Balances;
use App\Support\Accounting\Closing;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Money;
use App\Support\Accounting\Opening;
use App\Support\Accounting\OpeningBalance;
use App\Support\Accounting\Periods;
use App\Support\Finance\Invoices;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Support\WholeAccounting;
use Tests\TestCase;

/**
 * Package 19 (118): the opening balance sheet – typed in as one form while the first period is open, each change booked as the
 * difference (kind "opening", audit log), a difference between the sides on the general fund, the open items from the
 * documents read only, locked once the first period is closed, moved with the start of the accounting; REST and MCP alike.
 */
class OpeningBalanceTest extends TestCase
{
    use RefreshDatabase;
    use WholeAccounting;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-02-01 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->admin = Person::factory()->create();
        $this->admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($this->admin->id, 'admin@example.org');
    }

    private function key(string $system): string
    {
        return 'a'.Account::system($system)->id;
    }

    private function general(): string
    {
        return 'f'.Fund::default()->id;
    }

    /** @return array<string, int> key => cents of the rows */
    private function values(): array
    {
        return array_column(app(OpeningBalance::class)->rows(), 'cents', 'key');
    }

    public function test_the_example_of_the_documentation(): void
    {
        $period = app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $balance = app(OpeningBalance::class);
        // The rows: assets and liabilities in the order of the chart, the funds; open items read only.
        $rows = [];
        foreach ($balance->rows() as $row) {
            $rows[$row['key']] = [$row['side'], $row['automatic'], $row['label']];
        }
        $this->assertSame(['asset', false, 'Bank'], $rows[$this->key('bank')] ?? null);
        $this->assertSame(['asset', true, 'Receivables'], $rows[$this->key('receivables')] ?? null);
        $this->assertSame(['passive', true, 'Unclear payments'], $rows[$this->key('suspense')] ?? null);
        $this->assertSame(['passive', false, 'General fund'], $rows[$this->general()] ?? null);
        $this->assertArrayNotHasKey($this->key('funds'), $rows, 'the funds one by one, not the account');

        // Bank 6,000.00, cash 200.00, tents 1,500.00, a loan of 1,000.00: the general fund 6,700.00 – it adds up.
        $tents = Account::system('fixed_assets');
        $values = [$this->key('bank') => 600000, $this->key('cash') => 20000, 'a'.$tents->id => 150000, 'a'.Account::query()->where('name', 'Liabilities')->firstOrFail()->id => 100000, $this->general() => 670000];
        $this->assertSame(['assets' => 770000, 'liabilities' => 770000, 'difference' => 0, 'general_fund' => 670000], $balance->check($values));
        $entry = $balance->save($values, $this->admin->id);
        $this->assertNotNull($entry);
        $this->assertSame(['opening', '2027-01-01', null, 770000], [$entry->kind, $entry->date->toDateString(), $entry->source_type, $entry->totalCents()]);
        $this->assertSame('Opening balance sheet 01/01/2027', $entry->text);
        $this->assertSame(600000, app(Balances::class)->account(Account::system('bank'), '2027-01-01'));
        $this->assertSame(670000, app(Balances::class)->fund(Fund::default(), '2027-01-01'));
        $audit = AuditEvent::query()->where('action', 'accounting.opening_balance_changed')->sole();
        $this->assertEquals(['old' => 0, 'new' => 600000], $audit->changes['Bank'] ?? null);

        // Saved again unchanged: nothing is booked.
        $this->assertNull($balance->save($values, $this->admin->id));
        $this->assertSame(1, JournalEntry::query()->where('kind', 'opening')->count());

        // A correction: the bank had 6,500.00, the general fund is typed in unchanged – the difference of 500.00 goes to it.
        $values[$this->key('bank')] = 650000;
        $this->assertSame(['assets' => 820000, 'liabilities' => 770000, 'difference' => 50000, 'general_fund' => 720000], $balance->check($values));
        $second = $balance->save($values, $this->admin->id);
        $this->assertNotNull($second);
        $this->assertEqualsCanonicalizing([[Account::system('bank')->id, 50000, 0], [Account::system('funds')->id, 0, 50000]],
            $second->lines->map(fn ($l) => [$l->account_id, $l->debit_cents, $l->credit_cents])->all(), 'only the difference, never a silent change');
        $this->assertSame([650000, 720000], [$this->values()[$this->key('bank')], $this->values()[$this->general()]]);
        $this->assertSame(2, AuditEvent::query()->where('action', 'accounting.opening_balance_changed')->count());
        $this->assertFalse($period->refresh()->isClosed());
    }

    public function test_open_items_are_read_only_and_a_closed_first_period_locks_it(): void
    {
        $period = app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $person = Person::factory()->create();
        // As the opening from the documents books them (an invoice of 120.00 from before the start).
        app(Journal::class)->post(['date' => '2027-01-01', 'text' => 'Opening of the open items', 'kind' => 'opening', 'source' => $period, 'created_by_id' => null],
            [['account' => 'receivables', 'debit' => 12000, 'person_id' => $person->id], ['account' => 'funds', 'credit' => 12000]]);
        $balance = app(OpeningBalance::class);
        $this->assertSame([12000, 12000], [$this->values()[$this->key('receivables')], $this->values()[$this->general()]]);
        try {
            $balance->save([$this->key('receivables') => 0], $this->admin->id);
            $this->fail('an open item changed');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('comes from the documents', $e->getMessage());
        }
        // The general fund typed in at 12,120.00 with the bank of 100.00: it adds up with the receivables.
        $entry = $balance->save([$this->key('bank') => 10000, $this->general() => 22000], $this->admin->id);
        $this->assertSame(22000, app(Balances::class)->fund(Fund::default(), '2027-01-01'));
        $this->assertNotNull($entry);
        // Unknown lines are refused.
        try {
            $balance->save(['a999999' => 1], $this->admin->id);
            $this->fail('an unknown line');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('a999999', $e->getMessage());
        }

        app(Closing::class)->close($period);
        $this->assertNull($balance->period());
        $this->expectException(AccountingException::class);
        $balance->save([$this->key('bank') => 20000], $this->admin->id);
    }

    public function test_it_moves_with_the_start_of_the_accounting(): void
    {
        app(Periods::class)->create('2027', '2027-03-01', '2027-12-31');
        app(OpeningBalance::class)->save([$this->key('bank') => 500000, $this->general() => 500000], $this->admin->id);
        // An earlier first period: the opening balance sheet is that of the new first day.
        app(Periods::class)->create('2026/27', '2027-01-01', '2027-02-28');
        $this->assertSame('2027-01-01', JournalEntry::query()->where('kind', 'opening')->sole()->date->toDateString());
        $this->assertSame(500000, $this->values()[$this->key('bank')]);
        // Moved to a later start.
        $first = Period::query()->oldest('starts_on')->firstOrFail();
        app(Periods::class)->move($first, '2027-01-15', '2027-02-28');
        $this->assertSame('2027-01-15', JournalEntry::query()->where('kind', 'opening')->sole()->date->toDateString());
        $this->assertSame(500000, $this->values()[$this->key('bank')]);
        $this->assertTrue(AuditEvent::query()->where('action', 'accounting.opening_balance_moved')->exists());
    }

    public function test_the_page_adds_up_while_typing_and_books(): void
    {
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        $this->get('/admin/accounting/opening-balance')->assertOk()->assertSee('Opening balance sheet')->assertSee('from the documents');
        $this->get('/admin/accounts')->assertOk()->assertSee('Edit opening balance sheet');
        $page = Livewire::test(OpeningBalancePage::class)
            ->set('values.'.$this->key('bank'), '6.000,00')->set('values.'.$this->key('cash'), '200')
            ->assertSee('The difference goes to the general fund: it will hold '.Money::format(620000));
        $page->set('values.'.$this->general(), '6200,00')->assertSee('the opening balance sheet adds up');
        $page->callAction('save')->assertNotified();
        $this->assertSame(620000, app(Balances::class)->fund(Fund::default(), '2027-01-01'));
        $this->assertSame(['1234' => 123400, '1.234,5' => 123450, '1,234.50' => 123450, '-20' => -2000, '' => 0, 'abc' => null, '12,345' => 1234500, '0.125' => null],
            array_map(OpeningBalancePage::parse(...), ['1234' => '1234', '1.234,5' => '1.234,5', '1,234.50' => '1,234.50', '-20' => '-20', '' => '', 'abc' => 'abc', '12,345' => '12,345', '0.125' => '0.125']));
        // Without the accounting the page is gone.
        Settings::set('use_accounting', '0');
        $this->get('/admin/accounting/opening-balance')->assertForbidden();
    }

    /**
     * Review of package 19: an opening typed in by hand before on an account that is no row (an income account) and a fund that
     * was switched off later. Saving unchanged books nothing (before: a pointless booking, the general fund credited and debited
     * at once, on every save), the page shows the general fund the books hold, and a correction books only its difference.
     */
    public function test_review_p19_what_accounts_that_are_no_rows_hold_stays_and_nothing_is_booked_twice(): void
    {
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        Settings::set('use_cost_centers', '1');
        Settings::set('use_funds', '1');
        $tents = Fund::query()->create(['name' => 'Tent fund']);
        $funds = Account::system('funds');
        app(Journal::class)->post(['date' => '2027-01-01', 'text' => 'Opening by hand', 'kind' => 'opening'], [
            ['account' => Account::system('bank'), 'debit' => 170000],
            ['account' => $funds, 'credit' => 100000, 'fund' => Fund::default()],
            ['account' => $funds, 'credit' => 50000, 'fund' => $tents],
            ['account' => Account::system('other_income'), 'credit' => 20000],
        ]);
        Settings::set('use_funds', '0');
        $balance = app(OpeningBalance::class);
        $values = $this->values();
        $this->assertSame([170000, 100000, 50000], [$values[$this->key('bank')], $values[$this->general()], $values['f'.$tents->id] ?? null],
            'a fund that holds something in the opening stays a row while "Use funds" is off');
        $this->assertSame(['assets' => 170000, 'liabilities' => 150000, 'difference' => 0, 'general_fund' => 100000], $balance->check($values));

        $this->assertNull($balance->save($values, $this->admin->id), 'unchanged: nothing is booked');
        $this->assertSame(1, JournalEntry::query()->where('kind', 'opening')->count());

        $values[$this->key('bank')] = 180000;
        $this->assertSame(['assets' => 180000, 'liabilities' => 150000, 'difference' => 10000, 'general_fund' => 110000], $balance->check($values));
        $entry = $balance->save($values, $this->admin->id);
        $this->assertNotNull($entry);
        $this->assertEqualsCanonicalizing([[Account::system('bank')->id, 10000, 0, null], [$funds->id, 0, 10000, Fund::default()->id]],
            $entry->lines->map(fn ($l) => [$l->account_id, $l->debit_cents, $l->credit_cents, $l->fund_id])->all());
        $this->assertSame([110000, 50000], [app(Balances::class)->fund(Fund::default(), '2027-01-01'), app(Balances::class)->fund($tents, '2027-01-01')]);
    }

    /**
     * Review of package 19: the opening balance sheet typed in before the first day of the accounting (the marker of the opening
     * is made by the save, empty); on the first day Kasmin makes the automatic opening of the open items as before – both add up
     * on the general fund, the open items are read only, and saving the form again books nothing.
     */
    public function test_review_p19_saved_before_the_start_day_the_automatic_opening_still_comes(): void
    {
        app(Periods::class)->create('2027', '2027-03-01', '2027-12-31');
        $invoice = app(Invoices::class)->issue(app(Invoices::class)->single($this->admin, [['description' => 'Membership', 'amount_cents' => 30000]]));
        $this->assertNotNull($invoice->issued_on);
        $balance = app(OpeningBalance::class);
        $this->assertNotNull($balance->save([$this->key('bank') => 500000, $this->general() => 500000], $this->admin->id));
        $this->assertFalse(app(Opening::class)->made());

        $this->travelTo(Carbon::parse('2027-03-01 10:00'));
        $this->assertTrue(app(Opening::class)->ensure());
        $this->assertSame(2, JournalEntry::query()->where('kind', 'opening')->count());
        $values = $this->values();
        $this->assertSame([500000, 30000, 530000], [$values[$this->key('bank')], $values[$this->key('receivables')], $values[$this->general()]]);
        $this->assertSame(['assets' => 530000, 'liabilities' => 530000, 'difference' => 0, 'general_fund' => 530000], $balance->check($values));
        $this->assertNull($balance->save($values, $this->admin->id));
    }

    /** Review of package 19: a field that is no amount is refused by its name; nothing is booked (before: it was left out silently). */
    public function test_review_p19_a_field_that_is_no_amount_is_refused(): void
    {
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        Livewire::test(OpeningBalancePage::class)->set('values.'.$this->key('bank'), '6.000,00 EUR')->set('values.'.$this->key('cash'), '200')
            ->callAction('save')->assertNotified('Not an amount for: Bank. Type in an amount there (e.g. 6,000.00) – nothing was booked.');
        $this->assertSame(0, JournalEntry::query()->where('kind', 'opening')->count());
    }

    public function test_rest_and_mcp_alike(): void
    {
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $read = ApiToken::issue($this->admin, 'read', ['finance:read'])['plain'];
        $write = ApiToken::issue($this->admin, 'write', ['finance:read', 'finance:write'])['plain'];
        $bank = $this->key('bank');
        $this->withToken($read)->getJson('/api/v1/accounting/opening-balance')->assertOk()->assertJsonPath('data.start', '2027-01-01')->assertJsonPath('data.editable', true)
            ->assertJsonPath('data.difference', 0);
        $this->withToken($read)->putJson('/api/v1/accounting/opening-balance', ['values' => [$bank => 6000], 'preview' => true])->assertOk()
            ->assertJsonPath('data.difference', 6000)->assertJsonPath('data.general_fund', 6000)->assertJsonPath('booking', null);
        $this->withToken($read)->putJson('/api/v1/accounting/opening-balance', ['values' => [$bank => 6000]])->assertForbidden();
        $this->withToken($write)->putJson('/api/v1/accounting/opening-balance', ['values' => [$bank => 60.005]])->assertUnprocessable();
        $this->withToken($write)->putJson('/api/v1/accounting/opening-balance', ['values' => [$bank => 6000]])->assertOk()
            ->assertJsonPath('data.difference', 0)->assertJsonPath('data.general_fund', 6000)->assertJsonPath('booking.number', JournalEntry::query()->max('number'));
        $this->withToken($write)->putJson('/api/v1/accounting/opening-balance', ['values' => [$this->key('receivables') => 5]])->assertUnprocessable();

        // MCP passes through: the same answer.
        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($this->admin, 'assistant', ['finance:read', 'finance:write'], true)['plain'];
        $tool = function (string $name, array $arguments) use ($mcp): mixed {
            $text = $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
                ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]])->assertOk()->json('result.content.0.text');
            $answer = json_decode(is_string($text) ? $text : '', true);

            return is_array($answer) ? $answer['data'] ?? null : null;
        };
        $this->assertSame($this->withToken($read)->getJson('/api/v1/accounting/opening-balance')->json('data'), $tool('get_opening_balance', []));
        $preview = $tool('set_opening_balance', ['values' => [$bank => 6500], 'preview' => true]);
        $this->assertSame(6500, is_array($preview) ? $preview['general_fund'] ?? null : null);
        $this->assertSame(1, JournalEntry::query()->where('kind', 'opening')->count(), 'a preview books nothing');
    }
}

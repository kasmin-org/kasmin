<?php

namespace Tests\Feature\Accounting;

use App\Filament\Resources\ExpenseClaims\Pages\ManageExpenseClaims;
use App\Filament\Resources\Payments\Widgets\MoneyAccountsWidget;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\ExpenseClaim;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\OutgoingMail;
use App\Models\OutgoingPayment;
use App\Models\Payment;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Models\TransferBatch;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\AnnualReports;
use App\Support\Accounting\Balances;
use App\Support\Accounting\BankReconciliation;
use App\Support\Accounting\DocumentBookings;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Money;
use App\Support\Accounting\Periods;
use App\Support\Accounting\Reports;
use App\Support\Accounting\Retention;
use App\Support\Accounting\SupplierInvoices;
use App\Support\Finance\Invoices;
use App\Support\Finance\Organisations;
use App\Support\Finance\Payments;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\Support\WholeAccounting;
use Tests\TestCase;

/**
 * Kasmin 0.41 – bank and payouts: outgoing lines not matched yet wait on "Unclear payments", a line with the total
 * of exactly one open SEPA file is matched, a payout of an expense claim that came back is booked back,
 * expense claims are paid out without a SEPA file and an incoming payment is ignored via REST and MCP.
 */
class BankAndPayoutsTest extends TestCase
{
    use RefreshDatabase;
    use WholeAccounting;

    private const array MAPPING = ['date' => 0, 'amount' => 1, 'reference' => 2, 'name' => 3, 'iban' => 4, 'skip_rows' => 1, 'delimiter' => ';', 'date_format' => 'd.m.Y'];

    /** Paying out releases money: finance:write and approvals:decide. */
    private const array PAYOUT = ['finance:read', 'finance:write', 'approvals:decide'];

    private BankReconciliation $bank;

    private ExpenseClaims $claims;

    private Person $treasurer;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-07-15 10:00');
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('organisation_name', 'Example camp');
        Settings::set('organisation_iban', 'AT611904300234573201');
        Settings::set('ai_processing', 'non_confidential');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $this->bank = app(BankReconciliation::class);
        $this->claims = app(ExpenseClaims::class);
        $person = Person::factory()->create(['first_name' => 'Toni', 'last_name' => 'Teller', 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        $this->treasurer = self::loginAddress($person->id, 'toni@example.org');
        $admin = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($admin->id, 'ada@example.org');
    }

    /** @param  list<string>  $lines  date;amount;reference;name;IBAN */
    private function import(array $lines): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'statement');
        file_put_contents($path, "Date;Amount;Reference;Name;IBAN\n".implode("\n", $lines)."\n");
        try {
            app(Payments::class)->import($path, 'statement.csv', self::MAPPING);
        } finally {
            @unlink($path);
        }
    }

    private function claim(string $first = 'Kim', string $iban = 'AT483200000012345864', int $cents = 6170): ExpenseClaim
    {
        $person = Person::query()->where('first_name', $first)->first()
            ?? self::loginAddress(Person::factory()->create(['first_name' => $first, 'last_name' => 'Example', 'birth_date' => '1990-01-01'])->id, strtolower($first).'@example.org');
        $this->claims->setIban($person, $iban);

        return $this->claims->approve($this->claims->submit($person, ['date' => '2027-06-20', 'amount_cents' => $cents, 'purpose' => 'Craft material']), $this->treasurer);
    }

    private function line(int $cents, ?string $day = null): OutgoingPayment
    {
        return OutgoingPayment::query()->where('amount_cents', $cents)->when($day, fn ($q, string $d) => $q->whereDate('booked_on', $d))->firstOrFail();
    }

    private function balance(string $key): int
    {
        return app(Balances::class)->account(Account::system($key), '2027-12-31');
    }

    /** Soll = Haben over the whole journal, and in every booking. */
    private function assertBalanced(): void
    {
        $this->assertSame((int) JournalLine::query()->sum('debit_cents'), (int) JournalLine::query()->sum('credit_cents'));
        foreach (JournalEntry::query()->with('lines')->get() as $entry) {
            $this->assertSame((int) $entry->lines->sum('debit_cents'), (int) $entry->lines->sum('credit_cents'), 'booking no. '.$entry->number);
        }
    }

    private function unclear(OutgoingPayment $line): int
    {
        return JournalEntry::query()->where('kind', BankReconciliation::UNCLEAR)->where('source_type', $line->getMorphClass())->where('source_id', $line->id)->count();
    }

    private function refused(callable $change, string $contains): void
    {
        try {
            $change();
            $this->fail('expected a refusal: '.$contains);
        } catch (AccountingException $e) {
            $this->assertStringContainsString($contains, $e->getMessage());
        }
    }

    /** @param  list<string>  $scopes */
    private function token(array $scopes = ['finance:read', 'finance:write'], bool $mcp = false): string
    {
        return ApiToken::issue($this->admin, 'test', $scopes, $mcp)['plain']; // tokens belong to administrators; the scopes decide
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function tool(string $token, string $name, array $arguments, bool $error = false): array
    {
        $response = $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]])->assertOk();
        $this->assertSame($error, (bool) $response->json('result.isError'), (string) $response->json('result.content.0.text'));

        return $error ? ['message' => (string) $response->json('result.content.0.text')] : (array) json_decode((string) $response->json('result.content.0.text'), true);
    }

    // ---------------------------------------------------------------- Unclear payments

    public function test_an_open_line_waits_on_unclear_payments_until_it_is_matched_ignored_or_reset(): void
    {
        // Transferred in online banking on 1 July (no file); the line without an IBAN is only a suggestion.
        $claim = $this->claim();
        $this->claims->payOut([$claim], Account::system('bank'), '2027-07-01', 'transferred', false, $this->treasurer);
        $this->import(['02.07.2027;-61,70;Refund;Somebody;']);
        $line = $this->line(6170);
        $this->assertSame('suggested', $line->status);
        $wait = JournalEntry::query()->where('kind', BankReconciliation::UNCLEAR)->with('lines')->sole();
        $this->assertSame(['2027-07-02', 6170], [$wait->date->toDateString(), $wait->totalCents()]);
        $this->assertStringContainsString('not matched yet: Somebody: Refund', $wait->text);
        $this->assertSame([-12340, 6170], [$this->balance('bank'), $this->balance('suspense')], 'payout and line: the bank is the statement minus the payout it does not show yet');
        $this->assertSame(BankReconciliation::UNCLEAR, $wait->kind);
        $this->assertSame([], $this->bank->candidates($line, wide: true)->filter(fn (array $c) => $c['entry']->id === $wait->id)->all(), 'its own booking never confirms a line');

        // Confirmed: booked back on the day of the line; the bank is the statement.
        $this->bank->match($line, [], $this->treasurer);
        $this->assertSame([-6170, 0], [$this->balance('bank'), $this->balance('suspense')]);
        $this->assertSame(2, $this->unclear($line));
        $this->assertNull(DB::transaction(fn () => $this->bank->settle($line->refresh())), 'safe to run again: nothing missing');
        $this->refused(fn () => $this->bank->match($line, [], $this->treasurer), 'already matched');
        $this->assertSame(2, $this->unclear($line), 'a second click books nothing');

        // Reset: open again, on Unclear payments again; ignored: off again, and logged.
        $this->bank->reset($line, $this->treasurer);
        $this->assertSame([3, 6170], [$this->unclear($line), $this->balance('suspense')]);
        $this->bank->ignore($line->refresh(), 'Paid twice by mistake – the bank will return it', $this->treasurer);
        $this->assertSame([4, 0, -6170], [$this->unclear($line), $this->balance('suspense'), $this->balance('bank')]);
        $this->assertSame(1, AuditEvent::query()->where('action', 'bank_line.ignored')->count());
        $this->assertBalanced();

        // The report of open items names the outgoing lines on their own.
        $this->import(['05.07.2027;-12,40;Account fees June;;']);
        $rows = collect(app(Reports::class)->openItems(Carbon::parse('2027-12-31'))->rows)->filter(fn (array $r) => $r[1] === 'outgoing payments of the statement not matched yet')->values();
        $this->assertCount(1, $rows);
        $this->assertMatchesRegularExpression('/-\s?12[.,]40/', (string) ($rows->first()[2] ?? ''));
    }

    public function test_a_booking_made_from_the_line_and_a_reversed_booking_follow_the_line(): void
    {
        $this->import(['05.07.2027;-12,40;Account fees June;;']);
        $line = $this->line(1240);
        $this->assertSame([-1240, 1240], [$this->balance('bank'), $this->balance('suspense')], 'in the bank at the import');
        $this->bank->book($line, ['account_id' => Account::query()->where('name', 'Bank fees')->value('id')], $this->treasurer);
        $this->assertSame([-1240, 0], [$this->balance('bank'), $this->balance('suspense')], 'booking it moves it off Unclear payments');
        $fees = JournalEntry::query()->where('kind', 'manual')->sole();

        // The typed booking reversed: the line is open again and waits on Unclear payments again – the bank stays the statement.
        app(Journal::class)->reverse($fees);
        $this->assertSame(['unmatched', -1240, 1240], [$line->refresh()->status, $this->balance('bank'), $this->balance('suspense')]);
        $this->assertBalanced();

        // In the income and expenditure account the line is "other" while it waits, an expense once it is booked.
        $period = Period::query()->sole();
        $this->assertSame(['expense' => 0, 'other' => -1240], array_intersect_key(app(AnnualReports::class)->figures($period), ['expense' => 0, 'other' => 0]));
        $this->bank->book($line->refresh(), ['account_id' => Account::query()->where('name', 'Bank fees')->value('id')], $this->treasurer);
        $this->assertSame(['expense' => 1240, 'other' => 0], array_intersect_key(app(AnnualReports::class)->figures($period), ['expense' => 0, 'other' => 0]));
    }

    public function test_lines_before_the_start_and_without_a_period_wait_for_the_backfill(): void
    {
        $this->import([
            '30.12.2026;-5,00;Old fee;;',
            '05.01.2028;-7,00;Fee January;;',
        ]);
        $this->assertSame([0, 0], [$this->unclear($this->line(500)), $this->unclear($this->line(700))], 'before the start, and a day without a period');
        app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        $this->assertSame(1, $this->unclear($this->line(700)), 'the new period books what waited');
        $this->assertSame('2028-01-05', JournalEntry::query()->where('kind', BankReconciliation::UNCLEAR)->sole()->date->toDateString());
        $this->assertSame(0, $this->unclear($this->line(500)));

        // A line of an installation before 0.41: booked by the next backfill (nightly, or "Book missing documents").
        $old = OutgoingPayment::query()->create(['account_id' => Account::system('bank')->id, 'booked_on' => '2027-07-03', 'amount_cents' => 900, 'hash' => str_repeat('a', 64), 'status' => 'unmatched']);
        $this->assertGreaterThanOrEqual(1, app(DocumentBookings::class)->backfill());
        $this->assertSame(1, $this->unclear($old));
        $this->assertSame(0, app(DocumentBookings::class)->backfill(), 'safe to run again');
        $this->assertBalanced();
    }

    public function test_an_old_line_of_a_closed_period_is_not_booked_into_it(): void
    {
        $old = app(Periods::class)->create('2026', '2026-01-01', '2026-12-31');
        $line = OutgoingPayment::query()->create(['account_id' => Account::system('bank')->id, 'booked_on' => '2026-11-03', 'amount_cents' => 900, 'hash' => str_repeat('b', 64), 'status' => 'unmatched']);
        $old->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        app(DocumentBookings::class)->backfill();
        $this->assertSame(0, $this->unclear($line), 'never in Unclear payments: the closed year stays as it is');

        // A line that waited and whose period was closed afterwards goes off (and back) today.
        $old->forceFill(['status' => 'open', 'closed_at' => null])->save();
        $other = OutgoingPayment::query()->create(['account_id' => Account::system('bank')->id, 'booked_on' => '2026-11-04', 'amount_cents' => 300, 'hash' => str_repeat('c', 64), 'status' => 'unmatched']);
        app(DocumentBookings::class)->backfill();
        $old->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        $this->bank->ignore($other->refresh(), 'Not ours', $this->treasurer);
        $this->assertSame(['2026-11-04', '2027-07-15'], JournalEntry::query()->where('kind', BankReconciliation::UNCLEAR)->where('source_id', $other->id)->orderBy('id')->get()->map(fn (JournalEntry $e) => $e->date->toDateString())->all());
        $this->assertBalanced();
    }

    // ---------------------------------------------------------------- SEPA files

    public function test_the_total_of_one_open_sepa_file_is_matched_and_of_several_only_suggested(): void
    {
        $lodge = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Hillside Lodge', 'iban' => 'AT026000000001349870']);
        $coaches = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Rapid Coaches', 'iban' => 'DE89370400440532013000']);
        $invoice = fn ($who, string $number, int $cents) => app(SupplierInvoices::class)->enter($who, ['number' => $number, 'issued_on' => '2027-07-01', 'amount_cents' => $cents, 'text' => 'Camp']);
        // Two files with the same total of 300.00, on 3 and on 8 July.
        app(SupplierInvoices::class)->pay([$invoice($lodge, 'L-1', 20000), $invoice($coaches, 'B-1', 10000)], Account::system('bank'), '2027-07-03');
        app(SupplierInvoices::class)->pay([$invoice($lodge, 'L-2', 25000), $invoice($coaches, 'B-2', 5000)], Account::system('bank'), '2027-07-08');
        $this->import(['09.07.2027;-300,00;Collective order;;']);
        $line = $this->line(30000);
        $this->assertSame('suggested', $line->status, 'two files with the same total: only a suggestion');
        $nearest = TransferBatch::query()->orderByDesc('id')->firstOrFail()->entries()->pluck('journal_entries.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $this->assertEquals($nearest, collect((array) $line->suggestion)->map(fn ($id) => (int) $id)->sort()->values()->all(), 'the nearest file');
        $this->assertSame(1, $this->unclear($line));
        $this->bank->match($line, [], $this->treasurer);
        $this->assertSame(['matched', 0], [$line->refresh()->status, $this->balance('suspense')]);

        // The other file is now the only open one with that total: its line is matched at once.
        $this->import(['10.07.2027;-300,00;Collective order 2;;']);
        $this->assertSame(['matched', 'auto', 0], [$this->line(30000, '2027-07-10')->status, $this->line(30000, '2027-07-10')->match, $this->unclear($this->line(30000, '2027-07-10'))]);

        // One file of 99.00 and a typed booking of 99.00: the amount could be either – a suggestion.
        app(SupplierInvoices::class)->pay([$invoice($lodge, 'L-3', 6000), $invoice($coaches, 'B-3', 3900)], Account::system('bank'), '2027-07-11');
        app(Journal::class)->post(['date' => '2027-07-11', 'text' => 'Stamps'], [['account' => Account::query()->where('name', 'Postage')->value('id'), 'debit' => 9900], ['account' => 'bank', 'credit' => 9900]]);
        $this->import(['12.07.2027;-99,00;Order;;']);
        $this->assertSame('suggested', $this->line(9900)->status);
        $this->assertBalanced();
    }

    /** The total of a file is certain only when nothing in the line speaks against it: another payee, transfer or file. */
    public function test_a_line_with_the_total_of_a_file_that_names_somebody_else_is_only_a_suggestion(): void
    {
        $lodge = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Hillside Lodge', 'iban' => 'AT026000000001349870']);
        $coaches = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Rapid Coaches', 'iban' => 'DE89370400440532013000']);
        $invoice = fn ($who, string $number, int $cents) => app(SupplierInvoices::class)->enter($who, ['number' => $number, 'issued_on' => '2027-07-01', 'amount_cents' => $cents, 'text' => 'Camp']);
        app(SupplierInvoices::class)->pay([$invoice($lodge, 'L-1', 20000), $invoice($coaches, 'B-1', 10000)], Account::system('bank'), '2027-07-03');
        // A direct debit of the insurance with the same amount, the day after.
        $this->import(['04.07.2027;-300,00;Policy 2027;Example Insurance;DE02120300000000202051']);
        $this->assertSame('suggested', $this->line(30000)->status, 'the IBAN of somebody who is not in the file');
        $this->bank->ignore($this->line(30000), 'Insurance, booked separately');
        $this->import(['05.07.2027;-300,00;KASMIN-S9999 Refund;;']);
        $this->assertSame('suggested', $this->line(30000, '2027-07-05')->status, 'a transfer of Kasmin that is not in the file');
        $this->bank->ignore($this->line(30000, '2027-07-05'), 'Test');
        $this->import(['06.07.2027;-300,00;KASMIN-20270101000000-ABC123;;']);
        $this->assertSame('suggested', $this->line(30000, '2027-07-06')->status, 'another file');
        $this->bank->ignore($this->line(30000, '2027-07-06'), 'Test');
        // The collective booking of the file itself, without a payee: matched.
        $this->import(['07.07.2027;-300,00;Collective order;;']);
        $this->assertSame(['matched', 'auto'], [$this->line(30000, '2027-07-07')->status, $this->line(30000, '2027-07-07')->match]);
        $this->assertBalanced();
    }

    // ---------------------------------------------------------------- Paid outside a SEPA file

    public function test_pay_out_already_transferred_or_in_cash_without_a_sepa_file(): void
    {
        $kim = $this->claim();
        $robin = $this->claim('Robin', 'DE89370400440532013000', 1830);
        $this->refused(fn () => $this->claims->payOut([$kim], Account::system('cash'), '2027-07-10', 'transferred'), 'only from a bank account');
        $this->refused(fn () => $this->claims->payOut([$kim], Account::system('bank'), '2027-07-10', 'cash'), 'only from a cash account');
        $this->refused(fn () => $this->claims->payOut([$kim], Account::system('bank'), '2027-07-20', 'transferred'), 'today at the latest');
        $this->assertSame('approved', $kim->refresh()->status);

        $result = $this->claims->payOut([$kim], Account::system('bank'), '2027-07-10', 'transferred', true, $this->treasurer);
        $this->assertNull($result['sepa'], 'no file');
        $this->assertSame([0, 'paid', 'AT483200000012345864'], [TransferBatch::query()->count(), $kim->refresh()->status, $kim->iban]);
        $this->assertSame('transferred', AuditEvent::query()->where('action', 'expense_claims.paid')->latest('id')->firstOrFail()->meta['way'] ?? null);
        $this->refused(fn () => $this->claims->payOut([$kim], Account::system('bank'), '2027-07-10', 'transferred'), 'paid');
        $this->claims->payOut([$robin], Account::system('cash'), '2027-07-12', 'cash', false, $this->treasurer);
        $this->assertSame([-6170, -1830], [$this->balance('bank'), $this->balance('cash')]);

        // As every payout: the statement line is matched by IBAN and amount.
        $this->import(['11.07.2027;-61,70;Refund;Kim Example;AT48 3200 0000 1234 5864']);
        $this->assertSame(['matched', 'auto'], [$this->line(6170)->status, $this->line(6170)->match]);
        $this->assertBalanced();
    }

    public function test_pay_out_without_a_file_in_the_admin_interface_rest_and_mcp(): void
    {
        $kim = $this->claim();
        $robin = $this->claim('Robin', 'DE89370400440532013000', 1830);
        $sam = $this->claim('Sam', 'AT131490022010010999', 2500);
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        Livewire::test(ManageExpenseClaims::class)
            ->callTableAction('pay', $kim, ['way' => 'transferred', 'account_id' => Account::system('bank')->id, 'paid_on' => '2027-07-10'])
            ->assertHasNoTableActionErrors()->assertNoFileDownloaded();
        $this->assertSame(['paid', '2027-07-10'], [$kim->refresh()->status, $kim->paid_on?->toDateString()]);

        $token = $this->token(self::PAYOUT);
        $this->withToken($this->token(['finance:read']))->postJson('/api/v1/expense-claims/pay', ['claims' => [$robin->id], 'account' => 'bank', 'date' => '2027-07-10', 'way' => 'transferred'])->assertForbidden();
        // Paying out releases money, also without a file: finance:write alone is not enough.
        $this->withToken($this->token())->postJson('/api/v1/expense-claims/pay', ['claims' => [$robin->id], 'account' => 'bank', 'date' => '2027-07-10', 'way' => 'transferred'])->assertForbidden();
        $this->withToken($token)->postJson('/api/v1/expense-claims/pay', ['claims' => [$robin->id], 'account' => 'cash', 'date' => '2027-07-10', 'way' => 'transferred'])->assertStatus(422);
        $this->withToken($token)->postJson('/api/v1/expense-claims/pay', ['claims' => [$robin->id], 'account' => 'bank', 'date' => '2027-07-10', 'way' => 'wire'])->assertStatus(422);
        $paid = $this->withToken($token)->postJson('/api/v1/expense-claims/pay', ['claims' => [$robin->id], 'account' => 'bank', 'date' => '2027-07-10', 'way' => 'transferred'])->assertOk();
        $this->assertSame('paid', $paid->json('data.0.status'));
        $this->assertNull($paid->json('sepa_xml'));
        $this->assertSame('paid', $this->tool($this->token(self::PAYOUT, mcp: true), 'pay_expense_claims', ['claims' => [$sam->id], 'account' => 'cash', 'date' => '2027-07-11', 'way' => 'cash'])['data'][0]['status'] ?? null);
        $this->assertSame(0, TransferBatch::query()->count());
    }

    /**
     * Without finance:sepa a payout from a bank account is recorded as already transferred, and way sepa is refused – the
     * token decides, on REST as on MCP. With finance:sepa the SEPA file comes back on both ways.
     */
    public function test_without_finance_sepa_a_payout_is_recorded_with_the_rules_of_already_transferred(): void
    {
        $kim = $this->claim();
        $mcp = $this->token(self::PAYOUT, mcp: true);
        $rest = $this->token(self::PAYOUT);
        $this->assertStringContainsString('today at the latest', $this->tool($mcp, 'pay_expense_claims', ['claims' => [$kim->id], 'account' => 'bank', 'date' => '2027-07-20'], error: true)['message']);
        $this->assertStringContainsString('today at the latest', (string) $this->withToken($rest)->postJson('/api/v1/expense-claims/pay', ['claims' => [$kim->id], 'account' => 'bank', 'date' => '2027-07-20'])->assertStatus(422)->json('message'));
        $this->assertStringContainsString('HTTP 403', $this->tool($mcp, 'pay_expense_claims', ['claims' => [$kim->id], 'account' => 'bank', 'date' => '2027-07-10', 'way' => 'sepa'], error: true)['message']);
        $this->withToken($rest)->postJson('/api/v1/expense-claims/pay', ['claims' => [$kim->id], 'account' => 'bank', 'date' => '2027-07-10', 'way' => 'sepa'])->assertForbidden();
        $sepa = $this->token([...self::PAYOUT, 'finance:sepa']);
        $this->assertStringContainsString('only from a cash account', (string) $this->withToken($sepa)->postJson('/api/v1/expense-claims/pay', ['claims' => [$kim->id], 'account' => 'cash', 'date' => '2027-07-10', 'way' => 'sepa'])->assertStatus(422)->json('message'));
        $this->assertSame('approved', $kim->refresh()->status);
        $this->assertSame('paid', $this->tool($mcp, 'pay_expense_claims', ['claims' => [$kim->id], 'account' => 'bank', 'date' => '2027-07-14'])['data'][0]['status'] ?? null);
        $this->assertSame(['2027-07-14', 0], [$kim->refresh()->paid_on?->toDateString(), TransferBatch::query()->count()]);
        $this->assertSame('transferred', AuditEvent::query()->where('action', 'expense_claims.paid')->latest('id')->firstOrFail()->meta['way'] ?? null);

        // With finance:sepa the default from a bank account is the SEPA file, via MCP as via REST.
        $robin = $this->claim('Robin', 'DE89370400440532013000', 1830);
        $answer = $this->tool($this->token([...self::PAYOUT, 'finance:sepa'], mcp: true), 'pay_expense_claims', ['claims' => [$robin->id], 'account' => 'bank', 'date' => '2027-07-20']);
        $this->assertStringContainsString('pain.001', (string) ($answer['sepa_xml'] ?? ''));
        $this->assertSame(1, TransferBatch::query()->count());
    }

    // ---------------------------------------------------------------- Payouts booked back

    public function test_a_payout_that_never_reached_the_bank_is_booked_back_and_paid_anew(): void
    {
        $kim = $this->claim();
        $first = (string) $this->claims->pay([$kim], Account::system('bank'), '2027-07-01', false, $this->treasurer)['sepa'];
        $this->assertStringContainsString('AT483200000012345864', $first);
        $payout = JournalEntry::query()->where('kind', 'expense_payout')->sole();
        $this->refused(fn () => $this->claims->returnPayout($kim, ' ', $this->treasurer), 'reason');

        $this->claims->returnPayout($kim, 'IBAN wrong', $this->treasurer);
        $this->assertSame(['approved', null, null, null], [$kim->refresh()->status, $kim->paid_on, $kim->iban, $kim->paid_from_account_id]);
        $back = JournalEntry::query()->where('reverses_id', $payout->id)->sole();
        $this->assertSame(['2027-07-01', 'expense_payout', 6170], [$back->date->toDateString(), $back->kind, $back->totalCents()]);
        $this->assertStringContainsString('IBAN wrong', $back->text);
        $this->assertSame([0, 6170], [$this->balance('bank'), -app(Balances::class)->account(Account::system('open_expenses'), '2027-12-31')], 'owed to Kim again');
        $this->assertSame(1, AuditEvent::query()->where('action', 'expense_claim.payout_returned')->count());
        $this->assertSame(1, OutgoingMail::query()->where('to_address', 'kim@example.org')->where('subject', 'Your refund could not be transferred')->count());
        $this->refused(fn () => $this->claims->returnPayout($kim, 'Twice', $this->treasurer), 'approved'); // a second click
        $this->assertSame(1, JournalEntry::query()->whereNotNull('reverses_id')->count());

        // Paid anew to the corrected IBAN: a new booking and a new file.
        $this->claims->setIban($kim->person, 'DE89370400440532013000');
        $again = (string) $this->claims->pay([$kim->refresh()], Account::system('bank'), '2027-07-12', false, $this->treasurer)['sepa'];
        $this->assertStringContainsString('DE89370400440532013000', $again);
        $this->assertSame(['paid', 'DE89370400440532013000', 2], [$kim->refresh()->status, $kim->iban, JournalEntry::query()->where('kind', 'expense_payout')->whereNull('reverses_id')->count()]);
        $this->import(['13.07.2027;-61,70;Refund;Kim Example;DE89370400440532013000']);
        $this->assertSame('matched', $this->line(6170)->status, 'the new payout is matched, the old one is reversed');
        $this->assertSame(-6170, $this->balance('bank'));
        $this->assertBalanced();
    }

    public function test_a_payout_the_statement_shows_needs_the_money_that_came_back(): void
    {
        $kim = $this->claim();
        $this->claims->pay([$kim], Account::system('bank'), '2027-07-01', false, $this->treasurer);
        $this->import(['02.07.2027;-61,70;KASMIN-A'.$kim->id.' Refund;Kim Example;AT483200000012345864']);
        $this->assertSame('matched', $this->line(6170)->status);
        $this->refused(fn () => $this->claims->returnPayout($kim, 'Account closed', $this->treasurer), 'The bank statement shows this payout');

        $this->import(['06.07.2027;61,70;Return: account closed;Bank;', '06.07.2027;10,00;Donation;Friend;']);
        $back = Payment::query()->where('amount_cents', 6170)->sole();
        $donation = Payment::query()->where('amount_cents', 1000)->sole();
        $this->assertSame([1000, 6170], [$this->balance('bank'), -$this->balance('suspense') - 1000], 'out and back in, both as on the statement');
        $this->refused(fn () => $this->claims->returnPayout($kim, 'Account closed', $this->treasurer, $donation->id), 'the same amount');
        $this->assertSame('paid', $kim->refresh()->status, 'nothing changed');

        $this->claims->returnPayout($kim, 'Account closed', $this->treasurer, $back->id);
        $this->assertSame('approved', $kim->refresh()->status);
        $this->assertSame(Payment::RETURNED, $back->refresh()->match, 'the money that came back is taken off Unclear payments and kept');
        $this->assertSame(['matched', 1], [$this->line(6170)->status, $this->line(6170)->entries()->count()], 'the line keeps confirming the payout: the money did leave');
        $this->assertSame(1000, $this->balance('bank'), 'out 61.70, back 61.70, the donation: as the statement');
        $this->assertSame(-1000, $this->balance('suspense'), 'only the donation waits');
        $this->assertSame('2027-07-06', JournalEntry::query()->whereNotNull('reverses_id')->where('kind', 'expense_payout')->sole()->date->toDateString(), 'on the day the money came back');
        $this->assertBalanced();
    }

    public function test_one_transfer_for_several_claims_comes_back_as_a_whole(): void
    {
        // BK6: Kim's claims of 10.00 (glue) and 5.00 (tape) were paid out as one transfer of 15.00 (one transfer per person).
        // The bank sends the 15.00 back (account closed): both are booked back together, the incoming payment is the sum.
        $glue = $this->claim('Kim', 'AT483200000012345864', 1000);
        $tape = $this->claim('Kim', 'AT483200000012345864', 500);
        $other = $this->claim('Robin', 'DE89370400440532013000', 1830);
        $this->claims->pay([$glue, $tape, $other], Account::system('bank'), '2027-07-01', true, $this->treasurer);
        $this->import(['02.07.2027;-15,00;Refund of expenses: Glue, Tape;Kim Example;AT483200000012345864', '02.07.2027;-18,30;Refund;Robin Example;DE89370400440532013000']);
        $this->assertSame('matched', $this->line(1500)->status);
        $this->assertSame([$glue->id, $tape->id], array_map(fn (ExpenseClaim $c) => $c->id, $this->claims->transfer($tape->refresh())), 'by id');
        $this->assertCount(1, $this->claims->transfer($other->refresh()), 'a transfer of its own');

        $this->import(['06.07.2027;10,00;Return part;Bank;', '06.07.2027;15,00;Return: account closed;Bank;']);
        $part = Payment::query()->where('amount_cents', 1000)->sole();
        $back = Payment::query()->where('amount_cents', 1500)->sole();
        // The amount of one claim is not the money of the transfer.
        $this->refused(fn () => $this->claims->returnPayout($glue->refresh(), 'Account closed', $this->treasurer, $part->id), 'of the same amount ('.Money::format(1500).')');
        $stale = ExpenseClaim::query()->findOrFail($tape->id); // a second browser still shows the tape as paid
        // The dialog names both claims and the sum and offers only the 15.00; REST names the claims of the transfer.
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        Livewire::test(ManageExpenseClaims::class)->removeTableFilters()->mountTableAction('payout_return', $tape)
            ->assertMountedActionModalSee(['(2 claims, '.Money::format(1500).')', 'Kim Example · Craft material · '.Money::format(1000), 'Kim Example · Craft material · '.Money::format(500)]);
        $this->withToken($this->token())->postJson('/api/v1/expense-claims/'.$tape->id.'/return', ['reason' => 'Account closed', 'payment' => $part->id])
            ->assertStatus(422)->assertJsonPath('claims', [$glue->id, $tape->id]);

        $answer = $this->withToken($this->token(['finance:read', 'finance:write']))->postJson('/api/v1/expense-claims/'.$tape->id.'/return', ['reason' => 'Account closed', 'payment' => $back->id])->assertOk();
        $this->assertSame([$glue->id, $tape->id], array_column((array) $answer->json('returned'), 'id'));
        $this->assertSame(['approved', 'approved', 'paid'], [$glue->refresh()->status, $tape->refresh()->status, $other->refresh()->status]);
        $this->assertSame(Payment::RETURNED, $back->refresh()->match);
        $this->assertSame(2, JournalEntry::query()->where('kind', 'expense_payout')->whereNotNull('reverses_id')->whereDate('date', '2027-07-06')->count());
        $this->assertSame(['matched', 2], [$this->line(1500)->status, $this->line(1500)->entries()->count()], 'the line keeps confirming both payouts: the money did leave');
        $this->assertSame([1500, 0], [-app(Balances::class)->account(Account::system('open_expenses'), '2027-12-31'), $this->balance('bank') + 1830 - 1000],
            'Kim is owed 15.00 again; the bank follows the statement (−15.00 −18.30 +10.00 +15.00)');
        $this->assertEquals([$glue->id, $tape->id], AuditEvent::query()->where('action', 'expense_claim.payout_returned')->where('subject_id', $glue->id)->sole()->meta['together'] ?? null);
        $this->assertSame(2, OutgoingMail::query()->where('to_address', 'kim@example.org')->where('subject', 'Your refund could not be transferred')->count());
        // A double click: refused, nothing twice.
        $this->refused(fn () => $this->claims->returnPayout($stale, 'Account closed', $this->treasurer, $back->id), 'approved');
        $this->assertSame(2, JournalEntry::query()->whereNotNull('reverses_id')->where('kind', 'expense_payout')->count());
        $this->assertBalanced();
    }

    public function test_one_transfer_of_a_sepa_file_booked_as_its_total_comes_back_alone(): void
    {
        // A SEPA file holds one transfer per claim (or per person); the bank books the file as one line with its total.
        // When Robin's transfer of 18.30 bounces (wrong IBAN), only Robin's 18.30 come back – Kim's money arrived. The line
        // is not one transfer: only the claims of the same person in it come back together; Kim can come back later as well.
        $kim = $this->claim('Kim', 'AT483200000012345864', 1000);
        $robin = $this->claim('Robin', 'DE89370400440532013000', 1830);
        $this->claims->pay([$kim, $robin], Account::system('bank'), '2027-07-01', false, $this->treasurer);
        $this->import(['02.07.2027;-28,30;SEPA collective transfer;;']);
        $this->assertSame(['matched', 2], [$this->line(2830)->status, $this->line(2830)->entries()->count()], 'the total of the file');
        $this->assertCount(1, $this->claims->transfer($robin->refresh()), 'a transfer of its own');

        $this->import(['06.07.2027;18,30;Return: wrong IBAN;Bank;', '08.07.2027;10,00;Return: account closed;Bank;']);
        $this->claims->returnPayout($robin->refresh(), 'Wrong IBAN', $this->treasurer, Payment::query()->where('amount_cents', 1830)->sole()->id);
        $this->assertSame(['paid', 'approved'], [$kim->refresh()->status, $robin->refresh()->status]);
        $this->claims->returnPayout($kim, 'Account closed', $this->treasurer, Payment::query()->where('amount_cents', 1000)->sole()->id);
        $this->assertSame('approved', $kim->refresh()->status);
        $this->assertSame(2, JournalEntry::query()->where('kind', 'expense_payout')->whereNotNull('reverses_id')->count());
        $this->assertBalanced();
    }

    public function test_a_line_that_confirms_other_bookings_as_well_is_reset_first(): void
    {
        // BK6: a line matched with a payout and a booking of something else is no transfer of claims alone: refused.
        $kim = $this->claim('Kim', 'AT483200000012345864', 1000);
        $this->claims->payOut([$kim], Account::system('bank'), '2027-07-01', 'transferred', false, $this->treasurer);
        $fees = app(Journal::class)->post(['date' => '2027-07-01', 'text' => 'Fees'], [
            ['account' => Account::query()->where('name', 'Bank fees')->firstOrFail(), 'debit' => 250], ['account' => 'bank', 'credit' => 250],
        ]);
        $this->import(['02.07.2027;-12,50;Several;;', '06.07.2027;12,50;Return;Bank;']);
        $payout = JournalEntry::query()->where('kind', 'expense_payout')->sole();
        $this->bank->match($this->line(1250), [$payout->id, $fees->id], $this->treasurer);
        $this->assertCount(1, $this->claims->transfer($kim->refresh()));
        $this->refused(fn () => $this->claims->returnPayout($kim, 'Account closed', $this->treasurer, Payment::query()->where('amount_cents', 1250)->sole()->id),
            'also confirms other bookings than payouts of expense claims');
        $this->assertSame('paid', $kim->refresh()->status);
    }

    /** A line suggested for the payout is decided first: booked back, the payout could no longer be matched with it. */
    public function test_a_payout_with_a_suggested_line_is_not_booked_back_before_the_line_is_decided(): void
    {
        $kim = $this->claim();
        $this->claims->payOut([$kim], Account::system('bank'), '2027-07-01', 'transferred', false, $this->treasurer); // no file: the amount alone
        $this->import(['02.07.2027;-61,70;Refund;Somebody;', '06.07.2027;61,70;Return;Bank;']);
        $line = $this->line(6170);
        $back = Payment::query()->where('amount_cents', 6170)->sole();
        $this->assertSame('suggested', $line->status);
        $this->refused(fn () => $this->claims->returnPayout($kim, 'Account closed', $this->treasurer), 'is suggested for this payout');
        $this->refused(fn () => $this->claims->returnPayout($kim, 'Account closed', $this->treasurer, $back->id), 'is suggested for this payout');
        $this->assertSame('paid', $kim->refresh()->status);

        $this->bank->match($line, [], $this->treasurer);
        $this->claims->returnPayout($kim, 'Account closed', $this->treasurer, $back->id);
        $this->assertSame([0, 0, 'matched'], [$this->balance('bank'), $this->balance('suspense'), $line->refresh()->status], 'as the statement, nothing waits');
        $this->assertBalanced();
    }

    /** Cash does not come back from the bank: a payout from a cash account is refused (corrected as in "Correcting mistakes"). */
    public function test_a_payout_in_cash_cannot_come_back(): void
    {
        $kim = $this->claim();
        $this->claims->payOut([$kim], Account::system('cash'), '2027-07-10', 'cash', false, $this->treasurer);
        $this->refused(fn () => $this->claims->returnPayout($kim, 'Wrong person', $this->treasurer), 'Cancel cash payout');
        $this->assertSame(['paid', -6170, 0], [$kim->refresh()->status, $this->balance('cash'), JournalEntry::query()->whereNotNull('reverses_id')->count()]);
        $this->withToken($this->token())->postJson('/api/v1/expense-claims/'.$kim->id.'/return', ['reason' => 'Wrong person'])->assertStatus(422);
        $this->assertStringContainsString('HTTP 422', $this->tool($this->token(mcp: true), 'return_expense_payout', ['id' => $kim->id, 'reason' => 'Wrong person'], error: true)['message']);
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        Livewire::test(ManageExpenseClaims::class)->removeTableFilters()->assertTableActionHidden('payout_return', $kim);
        $this->assertSame(0, AuditEvent::query()->where('action', 'expense_claim.payout_returned')->count());
    }

    /** The money that came back stays known: importing the statement again (e.g. an overlapping export) does not bring it in twice. */
    public function test_the_money_of_a_payout_that_came_back_is_not_imported_again(): void
    {
        $kim = $this->claim();
        $this->claims->pay([$kim], Account::system('bank'), '2027-07-01', false, $this->treasurer);
        $statement = ['02.07.2027;-61,70;KASMIN-A'.$kim->id.' Refund;Kim Example;AT483200000012345864', '06.07.2027;61,70;Return: account closed;Bank;'];
        $this->import($statement);
        $back = Payment::query()->where('amount_cents', 6170)->sole();
        $this->claims->returnPayout($kim, 'Account closed', $this->treasurer, $back->id);
        $this->assertSame([0, 0], [$this->balance('bank'), $this->balance('suspense')]);

        $this->import($statement); // the same statement again, e.g. the next export overlaps
        $this->assertSame(1, Payment::query()->count(), 'recognised, not a new unclear payment');
        $this->assertSame([0, 0], [$this->balance('bank'), $this->balance('suspense')], 'the bank still follows the statement');
        app(DocumentBookings::class)->backfill();
        $this->assertSame([0, 0, 6170], [$this->balance('bank'), $this->balance('suspense'), -$this->balance('open_expenses')], 'the nightly run books nothing again');

        // It is the money of the booking back, not a payment of an invoice or a credit.
        $invoice = app(Invoices::class)->issue(app(Invoices::class)->single($kim->person, [['description' => 'Camp', 'amount_cents' => 6170]]));
        try {
            app(Payments::class)->assign($back->refresh(), $invoice);
            $this->fail('a payout that came back is not assigned');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('came back', $e->getMessage());
        }
        $this->withToken($this->token())->postJson('/api/v1/payments/'.$back->id.'/ignore')->assertStatus(422);
        $this->assertSame([Payment::RETURNED, null], [$back->refresh()->match, $back->invoice_id]);
        $this->assertBalanced();
    }

    /** The IBAN copy of the new payout is kept until the statement confirms that one, not the one that came back. */
    public function test_the_iban_copy_of_a_payout_paid_anew_waits_for_its_own_line(): void
    {
        $kim = $this->claim();
        $this->claims->pay([$kim], Account::system('bank'), '2027-07-01', false, $this->treasurer);
        $this->import(['02.07.2027;-61,70;KASMIN-A'.$kim->id.' Refund;Kim Example;AT483200000012345864', '06.07.2027;61,70;Return: account closed;Bank;']);
        $this->claims->returnPayout($kim, 'Account closed', $this->treasurer, Payment::query()->where('amount_cents', 6170)->sole()->id);
        $this->claims->setIban($kim->person, 'DE89370400440532013000');
        $this->claims->pay([$kim->refresh()], Account::system('bank'), '2027-07-12', false, $this->treasurer);
        $this->assertSame('DE89370400440532013000', $kim->refresh()->iban);
        $this->assertFalse(app(Retention::class)->ibansDue(60)->contains('id', $kim->id), 'the new payout is not confirmed yet');

        $this->import(['13.07.2027;-61,70;KASMIN-A'.$kim->id.' Refund;Kim Example;DE89370400440532013000']);
        $this->assertTrue(app(Retention::class)->ibansDue(60)->contains('id', $kim->id), 'now it is');
    }

    /** A line matched with the payout at the same moment is seen: the booking is locked, then the statement read with a lock. */
    public function test_a_payout_return_locks_the_claim_and_its_booking_before_it_reads_the_statement(): void
    {
        $kim = $this->claim();
        $this->claims->pay([$kim], Account::system('bank'), '2027-07-01', false, $this->treasurer);
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });
        // What is read before the transaction (the claims of the same transfer, BK6) only tells what to lock; inside it the
        // claim is locked first.
        $start = null;
        Event::listen(TransactionBeginning::class, function () use (&$start, &$queries) {
            $start ??= count($queries);
        });
        $this->claims->returnPayout($kim, 'IBAN wrong', $this->treasurer);
        $queries = array_slice($queries, (int) $start);
        $claim = array_key_first(array_filter($queries, fn (string $sql) => str_contains($sql, 'from "expense_claims"') || str_contains($sql, 'from `'.DB::getTablePrefix().'expense_claims`')));
        $entry = array_key_first(array_filter($queries, fn (string $sql) => str_contains($sql, 'from "journal_entries"') || str_contains($sql, 'from `'.DB::getTablePrefix().'journal_entries`')));
        $statement = array_key_first(array_filter($queries, fn (string $sql) => str_contains($sql, 'outgoing_payment_entries')));
        $this->assertNotNull($claim);
        $this->assertNotNull($entry);
        $this->assertNotNull($statement);
        $this->assertLessThan($entry, $claim);
        $this->assertLessThan($statement, $entry);
        if (DB::getDriverName() !== 'sqlite') {
            $this->assertStringContainsString('for update', $queries[(int) $entry]);
            $this->assertMatchesRegularExpression('/lock in share mode|for share/', $queries[(int) $statement]);
        }
    }

    public function test_payout_return_in_the_admin_interface_rest_and_mcp(): void
    {
        $kim = $this->claim();
        $robin = $this->claim('Robin', 'DE89370400440532013000', 1830);
        $sam = $this->claim('Sam', 'AT131490022010010999', 2500);
        $this->claims->pay([$kim, $robin, $sam], Account::system('bank'), '2027-07-01', false, $this->treasurer);
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        Livewire::test(ManageExpenseClaims::class)->removeTableFilters()
            ->callTableAction('payout_return', $kim, ['reason' => 'IBAN wrong'])->assertHasNoTableActionErrors()->assertNotified();
        $this->assertSame('approved', $kim->refresh()->status);
        Livewire::test(ManageExpenseClaims::class)->removeTableFilters()->assertTableActionHidden('payout_return', $kim);

        $read = $this->token(['finance:read']);
        $token = $this->token();
        $this->withToken($read)->postJson('/api/v1/expense-claims/'.$robin->id.'/return', ['reason' => 'IBAN wrong'])->assertForbidden();
        $this->withToken($token)->postJson('/api/v1/expense-claims/'.$robin->id.'/return', [])->assertStatus(422);
        $this->withToken($token)->postJson('/api/v1/expense-claims/'.$robin->id.'/return', ['reason' => 'IBAN wrong'])->assertOk()->assertJsonPath('data.status', 'approved');
        $this->withToken($token)->postJson('/api/v1/expense-claims/'.$robin->id.'/return', ['reason' => 'IBAN wrong'])->assertStatus(422);
        $this->assertSame('approved', $this->tool($this->token(mcp: true), 'return_expense_payout', ['id' => $sam->id, 'reason' => 'Account closed'])['data']['status'] ?? null);
        $this->assertStringContainsString('HTTP 422', $this->tool($this->token(mcp: true), 'return_expense_payout', ['id' => $sam->id, 'reason' => 'Again'], error: true)['message']);
        $this->assertSame(3, AuditEvent::query()->where('action', 'expense_claim.payout_returned')->count());
        $this->assertSame(0, $this->balance('bank'));
        $this->assertBalanced();
    }

    // ---------------------------------------------------------------- Ignoring payments via REST and MCP

    public function test_an_incoming_payment_is_ignored_via_rest_and_mcp_as_in_the_admin_interface(): void
    {
        $this->import(['06.07.2027;61,70;Wrong statement;Somebody;', '07.07.2027;25,00;Wrong statement;Somebody;', '08.07.2027;5,00;Other;Somebody;']);
        [$first, $second, $third] = Payment::query()->oldest('paid_on')->get()->all();
        $this->assertSame([9170, 9170], [$this->balance('bank'), -$this->balance('suspense')]);

        $this->withToken($this->token(['finance:read']))->postJson('/api/v1/payments/'.$first->id.'/ignore')->assertForbidden();
        $this->withToken($this->token())->postJson('/api/v1/payments/'.$first->id.'/ignore')->assertOk()
            ->assertJsonPath('data.id', $first->id)->assertJsonPath('data.ignored', true);
        $this->assertNull(Payment::query()->find($first->id));
        $this->assertSame([3000, -3000], [$this->balance('bank'), $this->balance('suspense')], 'booked back from Unclear payments');
        $this->assertSame(1, AuditEvent::query()->where('action', 'payment.ignored')->count());
        $this->withToken($this->token())->postJson('/api/v1/payments/'.$first->id.'/ignore')->assertNotFound();

        $this->assertTrue((bool) ($this->tool($this->token(mcp: true), 'ignore_payment', ['id' => $second->id])['data']['ignored'] ?? false));
        $this->assertSame(500, $this->balance('bank'));

        // An assigned payment is no unclear payment: refused (also a double click finds it gone).
        $third->forceFill(['match' => 'other'])->save();
        $this->withToken($this->token())->postJson('/api/v1/payments/'.$third->id.'/ignore')->assertStatus(422);

        // Importing the statement again brings an ignored row back.
        $this->import(['06.07.2027;61,70;Wrong statement;Somebody;']);
        $this->assertSame(1, Payment::query()->where('amount_cents', 6170)->count());
        $this->assertBalanced();
    }

    // ---------------------------------------------------------------- Backfill, ordering and joined payments

    /** More lines than one page of the backfill, imported newest first (as many banks export): every one is booked. */
    public function test_the_backfill_books_every_line_also_beyond_its_first_page(): void
    {
        Period::query()->delete(); // imported before the period exists: they wait for the backfill
        $bank = Account::system('bank');
        $start = Carbon::parse('2027-01-02');
        foreach (range(0, 200) as $i) {
            OutgoingPayment::query()->create(['account_id' => $bank->id, 'booked_on' => $start->copy()->addDays(200 - $i)->toDateString(), 'amount_cents' => 100 + $i,
                'hash' => hash('sha256', 'line'.$i), 'status' => 'unmatched']);
        }
        $this->assertSame(0, JournalEntry::query()->count());
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31'); // books what waits
        $this->assertSame(201, JournalEntry::query()->where('kind', BankReconciliation::UNCLEAR)->count(), 'one booking per line, none left out');
        $this->assertSame(-(int) OutgoingPayment::query()->sum('amount_cents'), $this->balance('bank'));
        $this->assertSame(0, $this->bank->backfill(), 'nothing left to book');
    }

    /** The comparison with the statement (on the page of the bank import) counts the outgoing lines that are on Unclear payments, not the old ones that never were. */
    public function test_the_money_page_counts_only_the_outgoing_lines_on_unclear_payments(): void
    {
        $this->import(['30.12.2026;-20,00;Fees of the old year;Bank;', '02.07.2027;-12,50;Fees;Bank;']);
        $this->assertSame([0, 1], [$this->unclear($this->line(2000)), $this->unclear($this->line(1250))]);
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        Livewire::test(MoneyAccountsWidget::class)->assertSee('One outgoing payment of the statement is not matched yet')->assertDontSee('2 outgoing payments');
    }

    /** An imported line is locked before it is put on Unclear payments: a backfill at the same moment cannot book it twice. */
    public function test_an_imported_line_is_locked_before_it_is_put_on_unclear_payments(): void
    {
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });
        $this->import(['02.07.2027;-12,50;Fees;Bank;']);
        $this->assertSame(1, $this->unclear($this->line(1250)));
        $insert = array_key_first(array_filter($queries, fn (string $sql) => str_starts_with($sql, 'insert into "journal_entries"') || str_starts_with($sql, 'insert into `'.DB::getTablePrefix().'journal_entries`')));
        $this->assertNotNull($insert);
        $before = array_slice($queries, 0, (int) $insert);
        $balance = array_key_last(array_filter($before, fn (string $sql) => str_contains($sql, 'as balance')
            || (preg_match('/from [`"]\w*journal_entries[`"]/', $sql) === 1 && str_contains($sql, 'source_id'))));
        $this->assertNotNull($balance, 'what is on Unclear payments is read first');
        $locked = array_filter(array_slice($before, 0, (int) $balance), fn (string $sql) => preg_match('/^select .* from [`"]\w*outgoing_payments[`"] where [`"]\w*outgoing_payments[`"].[`"]id[`"] = \\?/', $sql) === 1);
        $last = array_key_last(array_filter(array_slice($before, 0, (int) $balance), fn (string $sql) => str_contains($sql, 'outgoing_payments')));
        $this->assertNotSame([], $locked, 'the line is read again (with a lock) before');
        $this->assertSame($last, array_key_last($locked), 'and nothing else of the line in between');
        if (DB::getDriverName() !== 'sqlite') {
            $this->assertStringContainsString('for update', $queries[(int) array_key_last($locked)]);
        }
    }

    // ---------------------------------------------------------------- Lines of a closed year

    /**
     * A line that waits on Unclear payments when its year is closed (carried into the new year with the closing) is booked
     * today: on its day the period is closed. Before, booking it was refused – only ignoring was left, which takes money that
     * did leave the account back into the bank.
     */
    public function test_a_line_of_a_closed_period_that_waits_on_unclear_payments_is_booked_today(): void
    {
        $old = app(Periods::class)->create('2026', '2026-01-01', '2026-12-31');
        $this->import(['30.12.2026;-20,00;Card payment;Hardware store;', '29.12.2026;-35,00;Direct debit;Insurance;', '28.12.2026;-61,70;Refund;Kim Example;']);
        $kim = $this->claim();
        $old->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        $this->assertSame([-11670, 11670], [$this->balance('bank'), $this->balance('suspense')], 'carried over: on Unclear payments');

        $this->bank->book($this->line(2000), ['account_id' => Account::query()->where('name', 'Bank fees')->value('id')], $this->treasurer);
        $entry = JournalEntry::query()->where('kind', 'manual')->sole();
        $this->assertSame('2027-07-15', $entry->date->toDateString(), 'today: the day of the line is in a closed period');
        $this->assertStringContainsString('(12/30/2026)', $entry->text, 'with the day of the line');
        $this->assertSame(['matched', 'booked'], [$this->line(2000)->status, $this->line(2000)->match]);

        // Also the payout of an expense claim transferred in online banking.
        $this->bank->book($this->line(6170), ['kind' => 'expense_claims', 'expense_claim_ids' => [$kim->id]], $this->treasurer);
        $this->assertSame(['paid', '2027-07-15'], [$kim->refresh()->status, $kim->paid_on?->toDateString()]);
        $this->assertSame([-11670, 3500], [$this->balance('bank'), $this->balance('suspense')], 'the bank is the statement; only the insurance waits');
        $this->assertBalanced();
    }

    /** The money of a payout that came back is taken off Unclear payments with its own text, not as "removed". */
    public function test_the_money_of_a_payout_that_came_back_is_booked_with_its_own_text(): void
    {
        $kim = $this->claim();
        $this->claims->pay([$kim], Account::system('bank'), '2027-07-01', false, $this->treasurer);
        $this->import(['02.07.2027;-61,70;KASMIN-A'.$kim->id.' Refund;Kim Example;AT483200000012345864', '06.07.2027;61,70;Return: account closed;Bank;']);
        $back = Payment::query()->where('amount_cents', 6170)->sole();
        $this->claims->returnPayout($kim, 'Account closed', $this->treasurer, $back->id);
        $entry = JournalEntry::query()->where('kind', 'payment')->where('source_id', $back->id)->orderByDesc('id')->firstOrFail();
        $this->assertSame('Payment of 07/06/2027, Bank: a payout that came back (in the booking back of the payout)', $entry->text);
    }

    /**
     * In the income and expenditure account an outgoing line waiting on Unclear payments is kept apart from incoming
     * money that waits there: an incoming payment assigned to an invoice later is income, the line stays "unclear".
     */
    public function test_an_open_outgoing_line_does_not_take_the_place_of_waiting_incoming_money_in_the_cash_report(): void
    {
        $payer = Person::factory()->create(['first_name' => 'Pat', 'last_name' => 'Payer']);
        $invoice = app(Invoices::class)->issue(app(Invoices::class)->single($payer, [['description' => 'Camp', 'amount_cents' => 10000,
            'revenue_account_id' => Account::system('event_income')->id]]));
        $this->import(['01.07.2027;100,00;Thanks;Somebody;', '02.07.2027;-30,00;Fee;Bank;']);
        app(Payments::class)->assign(Payment::query()->sole(), $invoice);

        $period = Period::query()->sole();
        $figures = app(AnnualReports::class)->figures($period);
        $this->assertSame(['income' => 10000, 'expense' => 0, 'other' => -3000], array_intersect_key($figures, ['income' => 0, 'expense' => 0, 'other' => 0]));
        // Also when the line is booked later: then it is an expense, nothing stays unclear.
        $this->bank->book($this->line(3000), ['account_id' => Account::query()->where('name', 'Bank fees')->value('id')], $this->treasurer);
        $figures = app(AnnualReports::class)->figures($period);
        $this->assertSame(['income' => 10000, 'expense' => 3000, 'other' => 0], array_intersect_key($figures, ['income' => 0, 'expense' => 0, 'other' => 0]));
    }
}

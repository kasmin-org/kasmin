<?php

namespace Tests\Feature\Accounting;

use App\Filament\Resources\JournalEntries\Pages\ManageJournalEntries;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Balances;
use App\Support\Accounting\BankReconciliation;
use App\Support\Accounting\DocumentBookings;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Periods;
use App\Support\Accounting\Reports;
use App\Support\Finance\Credits;
use App\Support\Finance\Invoices;
use App\Support\Finance\Payments;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * R18: a payment that is not assigned yet is booked from the bank to "Unclear payments" on the day it was paid, so the
 * bank in the books always matches the statement; assigning it books it to the receivables on the day of the assignment,
 * a split and a credit follow the same idea, money that is no invoice payment is booked on another account, and a row
 * that is no payment of the account is ignored and booked back. The examples of docs/admin/invoices.md are tests here.
 */
class UnclearPaymentsTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-10 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'ada@example.org');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
    }

    private function invoice(string $first, string $last, int $cents): Invoice
    {
        $payer = Person::factory()->create(['first_name' => $first, 'last_name' => $last, 'locale' => 'en']);

        return app(Invoices::class)->issue(app(Invoices::class)->single($payer, [['description' => 'Camp', 'amount_cents' => $cents]]));
    }

    /**
     * Imports a statement: date; amount; reference; name.
     *
     * @param  list<array{0: string, 1: string, 2: string, 3: string}>  $rows
     * @return array{imported: int, matched: int, suggested: int, duplicates: int}
     */
    private function import(array $rows): array
    {
        $path = storage_path('framework/testing-statement-'.uniqid().'.csv');
        file_put_contents($path, "Date;Amount;Reference;Name\n".implode("\n", array_map(fn (array $r) => implode(';', $r), $rows))."\n");
        try {
            return app(Payments::class)->import($path, 'statement.csv', ['date' => 0, 'amount' => 1, 'reference' => 2, 'name' => 3, 'skip_rows' => 1, 'delimiter' => ';', 'date_format' => 'd.m.Y']);
        } finally {
            @unlink($path);
        }
    }

    private function balance(string $key): int
    {
        return app(Balances::class)->account(Account::system($key), '2099-12-31');
    }

    private function receivable(Invoice $invoice): int
    {
        $q = JournalLine::query()->where('account_id', Account::system('receivables')->id)->where('person_id', $invoice->payer_id);

        return (int) $q->sum('debit_cents') - (int) $q->sum('credit_cents');
    }

    /** @return list<string> "account: +debit/−credit" of the entries of a payment, oldest first, with their dates */
    private function bookings(Payment $payment): array
    {
        $list = [];
        foreach (JournalEntry::query()->where('source_type', $payment->getMorphClass())->where('source_id', $payment->id)->orderBy('number')->with('lines')->get() as $entry) {
            $list[] = $entry->date->toDateString().' '.$entry->lines->map(function (JournalLine $l) {
                $account = Account::query()->findOrFail($l->account_id);

                return ($account->system_key ?? $account->name).($l->debit_cents > 0 ? ' +'.$l->debit_cents : ' -'.$l->credit_cents);
            })->implode(', ');
        }

        return $list;
    }

    /** The example of docs/admin/invoices.md (section 4, "Unclear payments"). */
    public function test_the_bank_matches_the_statement_and_unclear_payments_wait_on_their_own_account(): void
    {
        $alex = $this->invoice('Alex', 'Ash', 30000);
        $bo = $this->invoice('Bo', 'Birch', 8000);
        $result = $this->import([
            ['05.03.2027', '300,00', (string) $alex->number, 'Alex Ash'],   // certain: assigned at once
            ['06.03.2027', '120,00', 'Thank you', 'Parish'],       // nobody knows yet
            ['07.03.2027', '80,00', 'Camp Robin', 'Bo Birch'],     // a suggestion
        ]);
        $this->assertSame(['imported' => 3, 'matched' => 1, 'suggested' => 1, 'duplicates' => 0, 'outgoing' => 0, 'outgoing_matched' => 0, 'remaining' => 0, 'ambiguous' => 0], $result);

        // The bank has all 500.00 of the statement; 200.00 of them are unclear.
        $this->assertSame([50000, -20000, 8000], [$this->balance('bank'), $this->balance('suspense'), $this->balance('receivables')]);
        $donation = Payment::query()->where('payer_name', 'Parish')->sole();
        $robin = Payment::query()->where('payer_name', 'Bo Birch')->sole();
        $this->assertSame(['2027-03-05 bank +30000, receivables -30000'], $this->bookings(Payment::query()->where('payer_name', 'Alex Ash')->sole()));
        $this->assertSame(['2027-03-06 bank +12000, suspense -12000'], $this->bookings($donation));

        // Confirming the suggestion a week later: from the unclear payments to the receivables, on the day of the assignment.
        $this->travelTo(Carbon::parse('2027-03-15 09:00'));
        app(Payments::class)->assign($robin, $bo);
        $this->assertSame(['2027-03-07 bank +8000, suspense -8000', '2027-03-15 suspense +8000, receivables -8000'], $this->bookings($robin));
        $this->assertSame([50000, -12000, 0], [$this->balance('bank'), $this->balance('suspense'), $this->receivable($bo)]);

        // The rest is a donation: booked on Donations, on the day of the payment (its period is open).
        app(Payments::class)->bookElsewhere($donation, Account::system('donations'), null, 'Donation of the parish');
        $this->assertSame(['2027-03-06 bank +12000, suspense -12000', '2027-03-06 suspense +12000, donations -12000'], $this->bookings($donation));
        $this->assertSame([50000, 0, -12000], [$this->balance('bank'), $this->balance('suspense'), $this->balance('donations')]);
        $this->assertSame(['other', 'Donation of the parish'], [$donation->refresh()->match, $donation->booked_text]);
        $this->assertSame(CostCenter::default()->id, JournalLine::query()->where('account_id', Account::system('donations')->id)->value('cost_center_id'));

        // After all it was meant for an invoice: assigning books it back, on the day of the assignment.
        $this->travelTo(Carbon::parse('2027-03-20 09:00'));
        $late = $this->invoice('Cleo', 'Parish', 12000);
        app(Payments::class)->assign($donation->refresh(), $late);
        $this->assertSame('2027-03-20 donations +12000, receivables -12000', $this->bookings($donation)[2]);
        $this->assertSame([0, 0, null], [$this->balance('donations'), $this->receivable($late), $donation->refresh()->booked_account_id]);
    }

    public function test_a_split_and_a_credit_follow_the_same_idea(): void
    {
        $dana = $this->invoice('Dana', 'Dale', 20000);
        $eli = $this->invoice('Eli', 'Elm', 25000);
        $this->import([['08.03.2027', '500,00', 'Camp two children', 'Dale family']]);
        $payment = Payment::query()->sole();
        $this->assertSame(-50000, $this->balance('suspense'));

        app(Payments::class)->split($payment, [$dana->id => 20000, $eli->id => 25000]);
        $this->assertSame([50000, -5000, 0, 0], [$this->balance('bank'), $this->balance('suspense'), $this->receivable($dana), $this->receivable($eli)], 'the rest stays unclear');
        $this->assertStringContainsString('2027-03-10 suspense +45000', $this->bookings($payment)[1]);

        // The rest was paid twice: it becomes a credit and is paid back.
        $refund = app(Credits::class)->makeCredit($payment->refresh(), 'Paid twice') ?? $this->fail('no refund proposal');
        $this->assertSame([0, -5000], [$this->balance('suspense'), $this->balance('credits')]);
        app(Credits::class)->markRefunded($refund, Carbon::parse('2027-03-12'));
        $this->assertSame([45000, 0, 0], [$this->balance('bank'), $this->balance('suspense'), $this->balance('credits')]);
    }

    /** Two people assign the same payment at the same moment (each with the page of before): the second one is refused. */
    public function test_a_payment_assigned_in_another_window_is_not_assigned_again(): void
    {
        $dana = $this->invoice('Dana', 'Dale', 20000);
        $eli = $this->invoice('Eli', 'Elm', 20000);
        $this->import([['08.03.2027', '200,00', 'Camp', 'Dale family']]);
        $first = Payment::query()->sole();
        $second = Payment::query()->sole(); // the same payment, as other windows have it
        $third = Payment::query()->sole();
        app(Payments::class)->assign($first, $dana);
        foreach ([fn () => app(Payments::class)->assign($second, $eli), fn () => app(Payments::class)->split($third, [$eli->id => 10000])] as $late) {
            try {
                $late();
                $this->fail('assigned twice');
            } catch (\RuntimeException $e) {
                $this->assertSame(__('finance.already_assigned'), $e->getMessage());
            }
        }
        $this->assertSame([$dana->id, 'paid', 'issued', 1], [$first->refresh()->invoice_id, $dana->refresh()->status, $eli->refresh()->status, Payment::query()->count()]);
        $this->assertSame([0, 0, 20000], [$this->receivable($dana), $this->balance('suspense'), $this->receivable($eli)], 'Eli still owes the whole invoice');
    }

    public function test_ignore_removes_a_row_of_the_wrong_statement_and_books_it_back(): void
    {
        $this->import([['09.03.2027', '75,00', 'Interest', 'Other bank']]);
        $wrong = Payment::query()->sole();
        $this->assertSame([7500, -7500], [$this->balance('bank'), $this->balance('suspense')]);
        app(Payments::class)->ignore($wrong);
        $this->assertSame([0, 0, 0], [$this->balance('bank'), $this->balance('suspense'), Payment::query()->count()]);
        $this->assertSame(['payment', 'payment'], JournalEntry::query()->orderBy('number')->pluck('kind')->all());
        $this->assertStringContainsString('removed', (string) JournalEntry::query()->orderByDesc('number')->value('text'));

        // An assigned payment is not ignored.
        $assigned = app(Payments::class)->record($this->invoice('Finn', 'Fir', 1000), 1000, Carbon::now());
        $this->expectException(\RuntimeException::class);
        app(Payments::class)->ignore($assigned);
    }

    public function test_payments_of_an_installation_before_the_update_are_booked_by_the_backfill(): void
    {
        // As 0.32 left them: imported, not assigned, not booked.
        $old = Payment::query()->create(['amount_cents' => 4200, 'paid_on' => '2027-02-01', 'method' => 'bank', 'match' => 'unmatched', 'payer_name' => 'Gia Gum']);
        $this->assertSame(0, JournalEntry::query()->count());
        $this->assertSame(1, app(DocumentBookings::class)->backfill());
        $this->assertSame(['2027-02-01 bank +4200, suspense -4200'], $this->bookings($old));
        $this->assertSame(0, app(DocumentBookings::class)->backfill(), 'once');
    }

    public function test_the_account_is_kept_by_kasmin_and_shown_where_it_helps(): void
    {
        $this->import([['06.03.2027', '120,00', 'Thank you', 'Parish']]);
        try {
            app(Journal::class)->post(['date' => '2027-03-11', 'text' => 'By hand'], [['account' => 'suspense', 'debit' => 12000], ['account' => 'donations', 'credit' => 12000]]);
            $this->fail('typed in on the unclear payments');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('Kasmin keeps it from the payments', $e->getMessage());
        }

        $open = collect(app(Reports::class)->openItems(Carbon::parse('2027-03-31'))->rows);
        $this->assertSame(['Unclear payments', 'not assigned yet', app(Reports::class)->openItems(Carbon::parse('2027-03-31'))->rows[0][2]], $open->first());
        $this->assertNotNull(collect(app(Reports::class)->balanceSheet(Carbon::parse('2027-03-31'))->rows)->first(fn (array $r) => str_contains($r[0], 'Unclear payments')));

        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        // Package 19: on the page of the bank import (incoming payments), where the page "Bank and cash accounts" was.
        $this->get('/admin/payments')->assertOk()->assertSee('Unclear payments')->assertSee('One payment is not assigned yet.');
        // Not offered in the form of a typed booking, and refused if sent anyway.
        $before = JournalEntry::query()->count();
        Livewire::test(ManageJournalEntries::class)->callAction('book', ['date' => '2027-03-11', 'text' => 'By hand', 'lines' => [
            ['account' => Account::system('suspense')->id, 'debit' => '120.00', 'credit' => null], ['account' => Account::system('donations')->id, 'debit' => null, 'credit' => '120.00'],
        ]]);
        $this->assertSame($before, JournalEntry::query()->count());
    }

    public function test_booking_elsewhere_in_the_admin_interface_rest_and_mcp(): void
    {
        $this->import([['06.03.2027', '120,00', 'Grant', 'City'], ['07.03.2027', '60,00', 'Savings', 'Own savings']]);
        [$grant, $savings] = [Payment::query()->where('payer_name', 'City')->sole(), Payment::query()->where('payer_name', 'Own savings')->sole()];
        Settings::set('use_cost_centers', '1');
        $camp = CostCenter::query()->create(['name' => 'Camp']);
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);

        Livewire::test(ListPayments::class)->callTableAction('elsewhere', $grant, ['account_id' => Account::system('other_income')->id, 'cost_center_id' => $camp->id, 'text' => 'Grant of the city', 'date' => '2028-01-02'])
            ->assertHasTableActionErrors(['date']);
        $this->assertSame('unmatched', $grant->refresh()->match);
        Livewire::test(ListPayments::class)->callTableAction('elsewhere', $grant, ['account_id' => Account::system('other_income')->id, 'cost_center_id' => $camp->id, 'text' => 'Grant of the city', 'date' => '2027-03-08'])
            ->assertHasNoTableActionErrors();
        $this->assertSame(-12000, app(Balances::class)->account(Account::system('other_income'), '2027-12-31', $camp->id));

        // REST: another own account takes a transfer between own accounts; the account the money came in on is refused.
        $other = Account::query()->create(['name' => 'Savings account', 'type' => 'asset', 'money' => 'bank']);
        $token = ApiToken::issue($this->admin, 'test', ['finance:read', 'finance:write'])['plain'];
        $this->withToken($token)->postJson("/api/v1/payments/{$savings->id}/book-elsewhere", ['account' => 'Bank'])->assertUnprocessable();
        $this->withToken($token)->postJson("/api/v1/payments/{$savings->id}/book-elsewhere", ['account' => 'Savings account', 'date' => '2028-02-01'])->assertUnprocessable()
            ->assertJsonPath('message', fn (string $m) => str_contains($m, 'after the last period'));
        $this->withToken($token)->postJson("/api/v1/payments/{$savings->id}/book-elsewhere", ['account' => 'Savings account', 'date' => '2027-03-01'])->assertUnprocessable()
            ->assertJsonPath('message', fn (string $m) => str_contains($m, 'before that day'));
        $this->withToken($token)->postJson("/api/v1/payments/{$savings->id}/book-elsewhere", ['account' => 'Savings account', 'text' => 'From the savings'])->assertOk()
            ->assertJsonPath('data.match', 'other')->assertJsonPath('data.booked_elsewhere.account.name', 'Savings account')->assertJsonPath('data.unclear', false);
        $this->assertSame([18000, -6000, 0], [$this->balance('bank'), app(Balances::class)->account($other, '2027-12-31'), $this->balance('suspense')]);
        $this->withToken($token)->getJson('/api/v1/payments?match=other')->assertOk()->assertJsonPath('meta.total', 2);
        $assigned = app(Payments::class)->record($this->invoice('Hal', 'Hazel', 1000), 1000, Carbon::now());
        $this->withToken($token)->postJson("/api/v1/payments/{$assigned->id}/book-elsewhere", ['account' => 'Donations'])->assertUnprocessable();

        // MCP: the same, after the human has approved it.
        Settings::set('ai_processing', 'non_confidential');
        $this->import([['09.03.2027', '15,00', 'Gift', 'Ivy']]);
        $gift = Payment::query()->where('payer_name', 'Ivy')->sole();
        $mcp = ApiToken::issue($this->admin, 'assistant', ['finance:read', 'finance:write'], true)['plain'];
        $answer = (array) json_decode((string) $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'book_payment_elsewhere', 'arguments' => ['id' => $gift->id, 'account' => 'Donations']]])
            ->assertOk()->json('result.content.0.text'), true);
        $this->assertSame('Donations', $answer['data']['booked_elsewhere']['account']['name'] ?? null);
        $this->assertSame(0, $this->balance('suspense'));
    }

    /** Found by the review: what is booked elsewhere keeps its cost centre when a standard changes later. */
    public function test_a_payment_booked_elsewhere_keeps_its_cost_centre(): void
    {
        Settings::set('use_cost_centers', '1');
        $this->import([['06.03.2027', '50,00', 'Gift', 'Jo']]);
        $gift = Payment::query()->sole();
        try {
            app(Payments::class)->bookElsewhere($gift, Account::system('donations'), null, null, '2027-03-05');
            $this->fail('before the payment came in');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('cannot be booked on another account before that day', $e->getMessage());
        }
        app(Payments::class)->bookElsewhere($gift, Account::system('donations'));
        $this->assertSame(CostCenter::default()->id, $gift->refresh()->booked_cost_center_id, 'the cost centre of that day is kept');
        $other = CostCenter::query()->create(['name' => 'Office']);
        CostCenter::query()->whereKey(CostCenter::default()->id)->update(['is_default' => false]);
        $other->update(['is_default' => true]);
        $before = JournalEntry::query()->count();
        app(DocumentBookings::class)->backfill();
        $this->assertSame($before, JournalEntry::query()->count(), 'nothing moves between cost centres');
    }

    /**
     * A payment split between an invoice of a later event and a part booked elsewhere: only the money and the open items
     * name the event. On the donation the event would defer it, the part would never be booked as wanted and be booked
     * again every time.
     */
    public function test_a_failure_of_the_database_is_no_refusal_and_its_message_stays_inside(): void
    {
        $payment = Payment::query()->create(['amount_cents' => 5000, 'paid_on' => '2027-03-05', 'method' => 'bank', 'match' => 'unmatched']);
        $invoice = $this->invoice('Hal', 'Hazel', 5000);
        $failure = new QueryException('sqlite', 'update "payments" set "secret" = ?', [], new \RuntimeException('database is locked'));
        $this->mock(Payments::class, function ($mock) use ($failure) {
            $mock->shouldReceive('bookElsewhere')->andThrow($failure);
            $mock->shouldReceive('assign')->andThrow($failure);
        });
        $token = ApiToken::issue($this->admin, 'test', ['finance:read', 'finance:write'])['plain'];
        config(['app.debug' => false]);
        $answer = $this->withToken($token)->postJson("/api/v1/payments/{$payment->id}/book-elsewhere", ['account' => 'Donations']);
        $this->assertSame(500, $answer->status(), 'not a 422 with the SQL of the failure');
        $this->assertStringNotContainsString('payments', (string) $answer->getContent());
        $this->assertSame(500, $this->withToken($token)->postJson("/api/v1/payments/{$payment->id}/assign", ['invoice' => $invoice->id])->status());
    }

    public function test_a_part_booked_elsewhere_does_not_get_the_event_of_the_invoice(): void
    {
        $series = EventSeries::query()->create(['name' => 'Camps']);
        $camp = Event::query()->create(['title' => 'Camp 2028', 'event_series_id' => $series->id, 'starts_at' => '2028-07-23 10:00', 'ends_at' => '2028-07-30 12:00', 'status' => 'open']);
        $payer = Person::factory()->create(['first_name' => 'Dana', 'last_name' => 'Dale', 'locale' => 'en']);
        $draft = app(Invoices::class)->single($payer, [['description' => 'Deposit camp 2028', 'amount_cents' => 30000, 'revenue_account_id' => Account::system('event_income')->id]]);
        $draft->update(['event_id' => $camp->id]);
        $invoice = app(Invoices::class)->issue($draft);
        $this->import([['08.03.2027', '500,00', 'Camp and a gift', 'Dale family']]);
        $payment = Payment::query()->sole();
        app(Payments::class)->split($payment, [$invoice->id => 30000]);
        app(Payments::class)->bookElsewhere($payment->refresh(), Account::system('donations'), null, 'Gift');
        $count = JournalEntry::query()->count();

        app(DocumentBookings::class)->bookPayment($payment->refresh());
        app(DocumentBookings::class)->backfill();
        $this->assertSame($count, JournalEntry::query()->count(), 'nothing is missing, nothing is booked again');
        $this->assertSame([-20000, -30000, 0], [$this->balance('donations'), $this->balance('deferred_income'), $this->balance('suspense')], 'the gift is income of 2027, the deposit deferred');
        $donation = JournalLine::query()->where('account_id', Account::system('donations')->id)->sole();
        $this->assertNull($donation->event_id);
        $this->assertSame($camp->id, JournalLine::query()->where('account_id', Account::system('receivables')->id)->where('credit_cents', 30000)->value('event_id'));
    }

    /** Not offered, and refused: the accounts Kasmin keeps for documents, deposits and the asset register. */
    public function test_the_system_accounts_of_documents_deposits_and_assets_are_not_offered(): void
    {
        $this->import([['06.03.2027', '120,00', 'Gift', 'Parish']]);
        $gift = Payment::query()->where('payer_name', 'Parish')->sole();
        $kept = ['supplier_payables', 'prepaid_expenses', 'deferred_income', 'fixed_assets', 'suspense', 'receivables'];
        $offered = Payments::elsewhereAccounts($gift)->pluck('system_key')->filter()->values()->all();
        $this->assertSame([], array_values(array_intersect($kept, $offered)));
        foreach (['prepaid_expenses', 'deferred_income', 'supplier_payables', 'fixed_assets'] as $key) {
            try {
                app(Payments::class)->bookElsewhere($gift, Account::system($key));
                $this->fail('booked on '.$key);
            } catch (\RuntimeException) {
            }
        }
        $this->assertSame(0, $this->balance('prepaid_expenses'));
        // The outgoing lines of the statement: the same accounts, except the payables (booked with their supplier invoice).
        $bookable = BankReconciliation::bookableAccounts(Account::system('bank')->id)->pluck('system_key')->filter()->values()->all();
        $this->assertSame([], array_values(array_intersect($kept, $bookable)));
        $this->assertContains('donations', $bookable);
    }

    public function test_an_existing_installation_gets_the_account_in_its_language(): void
    {
        Account::system('suspense')->delete();
        DB::table('system_meta')->updateOrInsert(['key' => 'default_locale'], ['value' => 'de']);
        Settings::flush();
        (require base_path('database/migrations/2027_01_10_000000_add_unclear_payments.php'))->up();
        $this->assertSame(['Ungeklärte Zahlungen', 'liability'], [Account::system('suspense')->name, Account::system('suspense')->type]);
    }
}

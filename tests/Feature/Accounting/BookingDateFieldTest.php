<?php

namespace Tests\Feature\Accounting;

use App\Filament\Resources\Advances\Pages\ManageAdvances;
use App\Filament\Resources\ExpenseClaims\Pages\ManageExpenseClaims;
use App\Filament\Resources\Funds\Pages\ManageFunds;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\JournalEntries\Pages\ManageJournalEntries;
use App\Filament\Resources\SupplierInvoices\Pages\ManageSupplierInvoices;
use App\Filament\Support\BookingDate;
use App\Models\Account;
use App\Models\Advance;
use App\Models\ApiToken;
use App\Models\ExpenseClaim;
use App\Models\Fund;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Models\SupplierInvoice;
use App\Models\User;
use App\Support\Accounting\Advances;
use App\Support\Accounting\Closing;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Periods;
use App\Support\Accounting\SupplierInvoices;
use App\Support\Accounting\Suppliers;
use App\Support\Finance\Invoices;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * R12, the addition of the product owner: wherever a day that is booked is typed in, the field shows the period of the
 * day at once, and a day without an open period is an error at once – with the start and end of the period in the way –
 * and refused on saving; REST and MCP answer with the same message. Documents (payments, refunds) only warn.
 */
class BookingDateFieldTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Period $old;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-12-20 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = User::query()->create(['name' => 'Ada', 'email' => 'ada@example.org', 'password' => 'x', 'person_id' => $person->id]);
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        $this->old = app(Periods::class)->create('2026', '2026-01-01', '2026-12-31');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        app(Closing::class)->close($this->old);
    }

    private function d(string $date): string
    {
        return Carbon::parse($date)->isoFormat('L');
    }

    private function afterLast(string $date): string
    {
        return __('accounting.errors.after_last', ['date' => $this->d($date), 'period' => '2027', 'from' => $this->d('2027-01-01'), 'to' => $this->d('2027-12-31')]);
    }

    private function closed(): string
    {
        return __('accounting.errors.closed_period', ['period' => '2026', 'from' => $this->d('2026-01-01'), 'to' => $this->d('2026-12-31')]);
    }

    public function test_the_field_shows_the_period_of_the_day_and_an_error_at_once(): void
    {
        $this->assertSame('Period “2027”: '.$this->d('2027-01-01').' – '.$this->d('2027-12-31'), BookingDate::hint('2027-03-01')?->getContent());
        $this->assertNull(BookingDate::hint('2028-01-03'), 'a refused day shows the error of the field instead');
        $this->assertNull(BookingDate::hint(''));

        // The error appears while typing, before saving, and goes away with a day in an open period.
        $page = Livewire::test(ManageJournalEntries::class)->mountAction('book')->fillForm(['date' => '2028-01-03']);
        $page->assertHasFormErrors(['date' => $this->afterLast('2028-01-03')]);
        $page->fillForm(['date' => '2026-05-01'])->assertHasFormErrors(['date' => $this->closed()]);
        $page->fillForm(['date' => '2025-12-31'])->assertHasFormErrors(['date' => __('accounting.errors.before_first', ['date' => $this->d('2025-12-31'), 'period' => '2026', 'from' => $this->d('2026-01-01'), 'to' => $this->d('2026-12-31')])]);
        $page->fillForm(['date' => '2027-03-01'])->assertHasNoFormErrors(['date']);

        // Saving checks the same.
        $lines = [['account' => Account::system('bank')->id, 'debit' => '10.00', 'credit' => null], ['account' => Account::system('donations')->id, 'debit' => null, 'credit' => '10.00']];
        Livewire::test(ManageJournalEntries::class)->callAction('book', ['date' => '2028-01-03', 'text' => 'Gift', 'lines' => $lines])->assertHasActionErrors(['date']);
        $this->assertSame(0, JournalEntry::query()->where('kind', 'manual')->count());
        Livewire::test(ManageJournalEntries::class)->callAction('book', ['date' => '2027-03-01', 'text' => 'Gift', 'lines' => $lines])->assertHasNoActionErrors();
        $this->assertSame(1, JournalEntry::query()->where('kind', 'manual')->count());
    }

    public function test_every_form_that_books_checks_its_day(): void
    {
        Settings::set('use_cost_centers', '1');
        Settings::set('use_funds', '1');
        $tents = Fund::query()->create(['name' => 'Tents']);
        Livewire::test(ManageFunds::class)->callTableAction('transfer', Fund::default(), ['to' => $tents->id, 'amount' => '5.00', 'date' => '2026-06-01', 'text' => 'Board'])
            ->assertHasTableActionErrors(['date' => $this->closed()]);

        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Kale', 'locale' => 'en']);
        $claim = app(ExpenseClaims::class)->submit($kim, ['date' => '2027-12-01', 'amount_cents' => 1990, 'purpose' => 'Glue']);
        $page = Livewire::test(ManageExpenseClaims::class);
        $page->callTableAction('approve', $claim, ['date' => '2028-01-02'])->assertHasTableActionErrors(['date' => $this->afterLast('2028-01-02')]);
        $this->assertSame('submitted', $claim->refresh()->status);
        // Without a change the day of the receipt.
        Livewire::test(ManageExpenseClaims::class)->callTableAction('approve', $claim)->assertHasNoTableActionErrors();
        $this->assertSame('2027-12-01', JournalEntry::query()->where('kind', 'expense')->sole()->date->toDateString());
        Livewire::test(ManageExpenseClaims::class)->callTableAction('pay', $claim->refresh(), ['account_id' => Account::system('cash')->id, 'paid_on' => '2028-01-02'])
            ->assertHasTableActionErrors(['paid_on' => $this->afterLast('2028-01-02')]);
        $this->assertSame('approved', $claim->refresh()->status);

        Livewire::test(ManageAdvances::class)->callAction('hand_out', ['person_id' => $kim->id, 'amount_cents' => '50.00', 'account_id' => Account::system('cash')->id, 'paid_on' => '2026-12-31'])
            ->assertHasActionErrors(['paid_on' => $this->closed()]);
        $this->assertSame(0, Advance::query()->count());
        $advance = app(Advances::class)->handOut($kim, 5000, Account::system('cash'), '2027-12-10', 'Shop', $this->admin);
        Livewire::test(ManageAdvances::class)->callTableAction('settle', $advance, ['returned' => '50.00', 'account_id' => Account::system('cash')->id, 'date' => '2028-01-05'])
            ->assertHasTableActionErrors(['date' => $this->afterLast('2028-01-05')]);
        $this->assertFalse($advance->refresh()->isSettled());

        // A reversal: the day of the booking while its period is open, another day is checked too.
        $entry = app(Journal::class)->post(['date' => '2027-04-01', 'text' => 'Typo'], [['account' => 'bank', 'debit' => 700], ['account' => 'donations', 'credit' => 700]]);
        Livewire::test(ManageJournalEntries::class)->callTableAction('reverse', $entry, ['date' => '2026-04-01'])->assertHasTableActionErrors(['date' => $this->closed()]);
        Livewire::test(ManageJournalEntries::class)->callTableAction('reverse', $entry)->assertHasNoTableActionErrors();
        $this->assertSame('2027-04-01', JournalEntry::query()->whereNotNull('reverses_id')->sole()->date->toDateString());
    }

    public function test_supplier_invoices_their_payments_and_cancellations_check_their_days(): void
    {
        $lodge = app(Suppliers::class)->create(['name' => 'Hillside Lodge']);
        $food = Account::query()->where('name', 'Food')->value('id');
        Livewire::test(ManageSupplierInvoices::class)->callAction('enter', ['supplier_id' => $lodge->id, 'number' => 'A-1', 'issued_on' => '2026-06-01', 'amount_cents' => '100.00',
            'account_id' => $food, 'text' => 'Bread'])->assertHasActionErrors(['issued_on' => $this->closed()]);
        $this->assertSame(0, SupplierInvoice::query()->count());
        // Before the start of the accounting: saved, not booked – the field says so.
        $this->assertSame(__('accounting.suppliers.before_start'), BookingDate::hint('2025-06-01', beforeStart: true, beforeStartText: 'accounting.suppliers.before_start')?->getContent());
        Livewire::test(ManageSupplierInvoices::class)->callAction('enter', ['supplier_id' => $lodge->id, 'number' => 'A-0', 'issued_on' => '2025-06-01', 'amount_cents' => '10.00',
            'account_id' => $food, 'text' => 'Old bread'])->assertHasNoActionErrors();
        $this->assertSame(0, JournalEntry::query()->where('kind', 'supplier_invoice')->count());

        $invoice = app(SupplierInvoices::class)->enter($lodge, ['number' => 'A-2', 'issued_on' => '2027-12-01', 'amount_cents' => 10000, 'account_id' => $food, 'text' => 'Bread']);
        Livewire::test(ManageSupplierInvoices::class)->callTableAction('pay', $invoice, ['account_id' => Account::system('cash')->id, 'paid_on' => '2028-01-02'])
            ->assertHasTableActionErrors(['paid_on' => $this->afterLast('2028-01-02')]);
        Livewire::test(ManageSupplierInvoices::class)->callTableAction('cancel', $invoice, ['date' => '2028-01-02', 'reason' => 'Credit note'])
            ->assertHasTableActionErrors(['date' => $this->afterLast('2028-01-02')]);
        $this->assertSame(['open', 0], [$invoice->refresh()->status, $invoice->paid_cents]);
        Livewire::test(ManageSupplierInvoices::class)->callTableAction('pay', $invoice, ['account_id' => Account::system('cash')->id, 'paid_on' => '2027-12-15'])->assertHasNoTableActionErrors();
        $this->assertSame('paid', $invoice->refresh()->status);
    }

    public function test_the_day_of_a_payment_only_warns_because_the_payment_waits_for_its_period(): void
    {
        $waits = BookingDate::hint('2028-01-03', document: true);
        $this->assertSame(__('accounting.periods.waits', ['reason' => $this->afterLast('2028-01-03')]), $waits?->getContent());
        $this->assertNull(BookingDate::refusal(null));

        $payer = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash', 'locale' => 'en']);
        $invoice = app(Invoices::class)->issue(app(Invoices::class)->single($payer, [['description' => 'Camp', 'amount_cents' => 30000]]));
        $this->travelTo(Carbon::parse('2028-01-04 10:00'));
        Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])
            ->callAction('payment', ['amount' => '300.00', 'paid_on' => '2028-01-03', 'method' => 'bank'])->assertHasNoActionErrors();
        $this->assertSame('paid', $invoice->refresh()->status);
        $this->assertSame(1, Payment::query()->count());
        $this->assertSame(0, JournalEntry::query()->where('kind', 'payment')->count(), 'waits for the period 2028');
    }

    public function test_rest_and_mcp_say_whether_a_day_can_be_booked(): void
    {
        $token = ApiToken::issue($this->admin, 'test', ['finance:read', 'finance:write'])['plain'];
        $this->withToken($token)->getJson('/api/v1/accounting/booking-date?date=2027-03-01')->assertOk()
            ->assertJsonPath('data.bookable', true)->assertJsonPath('data.period.name', '2027')->assertJsonPath('data.message', null);
        $this->withToken($token)->getJson('/api/v1/accounting/booking-date?date=2028-01-03')->assertOk()
            ->assertJsonPath('data.bookable', false)->assertJsonPath('data.period.name', '2027')->assertJsonPath('data.message', $this->afterLast('2028-01-03'));
        $this->withToken($token)->getJson('/api/v1/accounting/booking-date?date=2025-06-01')->assertOk()->assertJsonPath('data.period.name', '2026');
        $this->withToken($token)->getJson('/api/v1/accounting/booking-date?date=2026-06-01')->assertOk()
            ->assertJsonPath('data.period.status', 'closed')->assertJsonPath('data.message', $this->closed());
        $this->withToken($token)->getJson('/api/v1/accounting/booking-date')->assertJsonValidationErrors('date');

        // The approval takes a day and is refused with the same message.
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Kale', 'locale' => 'en']);
        $claim = app(ExpenseClaims::class)->submit($kim, ['date' => '2027-12-01', 'amount_cents' => 1990, 'purpose' => 'Glue']);
        $this->withToken($token)->postJson("/api/v1/expense-claims/{$claim->id}/approve", ['date' => '2026-12-01'])->assertUnprocessable()->assertJsonPath('message', $this->closed());
        $this->withToken($token)->postJson("/api/v1/expense-claims/{$claim->id}/approve", ['date' => '2027-12-05'])->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertSame('2027-12-05', JournalEntry::query()->where('kind', 'expense')->sole()->date->toDateString());
        $this->assertSame(ExpenseClaim::query()->findOrFail($claim->id)->decided_by_id, $this->admin->id);

        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($this->admin, 'assistant', ['finance:read'], true)['plain'];
        $answer = (array) json_decode((string) $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'check_booking_date', 'arguments' => ['date' => '2028-01-03']]])
            ->assertOk()->json('result.content.0.text'), true);
        $this->assertSame([false, $this->afterLast('2028-01-03')], [$answer['data']['bookable'] ?? null, $answer['data']['message'] ?? null]);
    }
}

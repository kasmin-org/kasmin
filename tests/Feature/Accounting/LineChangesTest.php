<?php

namespace Tests\Feature\Accounting;

use App\Filament\Resources\JournalEntries\Pages\ManageJournalEntries;
use App\Models\Account;
use App\Models\AllocationRule;
use App\Models\AuditEvent;
use App\Models\CostCenter;
use App\Models\Fund;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\JournalLineChange;
use App\Models\Payment;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Models\SupplierInvoice;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Balances;
use App\Support\Accounting\Budgets;
use App\Support\Accounting\Closing;
use App\Support\Accounting\DocumentBookings;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\Journal;
use App\Support\Accounting\LineChanges;
use App\Support\Accounting\Money;
use App\Support\Accounting\Periods;
use App\Support\Accounting\Reports;
use App\Support\Accounting\SupplierInvoices;
use App\Support\Finance\Invoices;
use App\Support\Finance\Organisations;
use App\Support\Finance\Payments;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\WholeAccounting;
use Tests\TestCase;

/**
 * Changing the cost centre and the account of bookings afterwards (since 0.66): the lines change with a note at the booking,
 * the document changes with them, and every later counter-booking lands where the lines are now – checked with numbers for a
 * booking of every source (typed in, invoice, payment booked elsewhere, expense claim, supplier invoice).
 */
class LineChangesTest extends TestCase
{
    use RefreshDatabase;
    use WholeAccounting;

    private Person $treasurer;

    private Period $period;

    private CostCenter $general;

    private CostCenter $camp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-07-15 10:00');
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('use_cost_centers', '1');
        Settings::set('use_funds', '1');
        Settings::set('use_budgets', '1');
        $this->period = app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $this->general = CostCenter::default();
        $this->camp = CostCenter::query()->create(['name' => 'Summer camp', 'carries' => true, 'fund_id' => Fund::query()->create(['name' => 'Camp fund'])->id]);
        $this->treasurer = $this->user('treasurer', 'Toni');
    }

    private function user(string $role, string $first): Person
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Example', 'payout_iban' => 'AT483200000012345864']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return self::loginAddress($person->id, strtolower($first).'@example.org');
    }

    private function account(string $name): Account
    {
        return Account::query()->where('name', $name)->firstOrFail();
    }

    /** Debit minus credit of an account, on one cost centre or all. */
    private function on(Account $account, ?CostCenter $center = null): int
    {
        $q = JournalLine::query()->where('account_id', $account->id)->when($center !== null, fn ($q) => $q->where('cost_center_id', $center?->id));

        return (int) $q->sum('debit_cents') - (int) $q->sum('credit_cents');
    }

    /**
     * @param  array{cost_center?: int|null, account_from?: int|null, account_to?: int|null}  $change
     * @return array{changed: int, refused: array<string, list<int>>}
     */
    private function change(JournalEntry $entry, array $change, string $reason = 'wrong account'): array
    {
        return app(LineChanges::class)->apply([$entry->id], $change, $reason, $this->treasurer);
    }

    /** @return array{cost_center: int, account_from: int, account_to: int} */
    private function toCampAndFood(string $from = 'Material'): array
    {
        return ['cost_center' => $this->camp->id, 'account_from' => $this->account($from)->id, 'account_to' => $this->account('Food')->id];
    }

    public function test_a_typed_in_booking_and_its_reversal(): void
    {
        $material = $this->account('Material');
        $food = $this->account('Food');
        $entry = app(Journal::class)->post(['date' => '2027-03-14', 'text' => 'Craft material', 'receipt' => 'K-17'], [
            ['account' => $material->id, 'debit' => 6170], ['account' => 'bank', 'credit' => 6170],
        ]);

        $this->assertSame(['changed' => 1, 'refused' => []], $this->change($entry, $this->toCampAndFood()));

        // The result line moved; the money side, amount, date, text and receipt stayed.
        $this->assertSame([0, 6170, 6170, -6170], [$this->on($material), $this->on($food, $this->camp), $this->on($food), $this->on(Account::system('bank'))]);
        $entry->refresh();
        $this->assertSame(['2027-03-14', 'Craft material', 'K-17', 6170], [$entry->date->toDateString(), $entry->text, $entry->receipt, $entry->load('lines')->totalCents()]);
        $this->assertNull($entry->lines->firstWhere('account_id', Account::system('bank')->id)?->cost_center_id);
        // The note stays at the booking, with the names as they were.
        $this->assertSame(['Changed on '.now()->isoFormat('L').' by Toni Example: cost centre General → Summer camp, account '.$material->label().' → '.$food->label().'. Reason: wrong account'],
            LineChanges::notes($entry));
        $this->assertSame(2, JournalLineChange::query()->where('journal_entry_id', $entry->id)->count());
        $this->assertSame(1, AuditEvent::query()->where('action', 'journal.changed')->count());

        // The reversal mirrors the lines as they are now: everything is at 0 again.
        app(Journal::class)->reverse($entry);
        $this->assertSame([0, 0, 0, 0], [$this->on($material), $this->on($food), $this->on($food, $this->camp), $this->on(Account::system('bank'))]);
        // A reversed booking cannot be changed any more.
        $this->assertSame(['changed' => 0, 'refused' => ['reversed or a reversal itself' => [$entry->number]]], $this->change($entry, ['cost_center' => $this->general->id]));
    }

    public function test_an_invoice_and_its_credit_note(): void
    {
        $other = Account::system('other_income');
        $donations = Account::system('donations');
        $payer = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash']);
        $invoice = app(Invoices::class)->issue(app(Invoices::class)->single($payer, [['description' => 'Songbook', 'amount_cents' => 1500]]));
        $entry = JournalEntry::query()->where('kind', 'invoice')->sole();

        $this->change($entry, ['cost_center' => $this->camp->id, 'account_from' => $other->id, 'account_to' => $donations->id]);
        $this->assertSame([0, -1500], [$this->on($other), $this->on($donations, $this->camp)]);
        // The line of the single invoice changes with it (shown on the draft, never printed).
        $this->assertSame([$donations->id, $this->camp->id], [$invoice->lines()->value('revenue_account_id'), $invoice->lines()->value('cost_center_id')]);

        app(Invoices::class)->cancel($invoice->refresh(), 'Ordered twice');
        $this->assertSame([0, 0, 0], [$this->on($other), $this->on($donations), $this->on(Account::system('receivables'))]);
        // With its credit note, the invoice stays as it is: the pair must cancel out.
        $this->assertSame(['its document has a credit note or a cancellation' => [$entry->number]], $this->change($entry, ['cost_center' => $this->general->id])['refused']);
    }

    public function test_a_payment_booked_elsewhere_is_not_booked_again(): void
    {
        $other = Account::system('other_income');
        $donations = Account::system('donations');
        $payment = Payment::query()->create(['amount_cents' => 5000, 'paid_on' => '2027-07-02', 'method' => 'bank', 'match' => 'unmatched']);
        app(Payments::class)->bookElsewhere($payment, $donations, $this->general->id, 'Gift');
        $entry = JournalEntry::query()->where('kind', 'payment')->where('source_id', $payment->id)->sole();

        $this->change($entry, ['cost_center' => $this->camp->id, 'account_from' => $donations->id, 'account_to' => $other->id]);
        $this->assertSame([0, -5000, 5000], [$this->on($donations), $this->on($other, $this->camp), $this->on(Account::system('bank'))]);
        $this->assertSame([$other->id, $this->camp->id], [$payment->refresh()->booked_account_id, $payment->booked_cost_center_id]);

        // What the payment should have booked is what it booked: nothing more is booked when it is looked at again.
        $count = JournalEntry::query()->count();
        app(DocumentBookings::class)->paymentChanged($payment);
        $this->assertSame($count, JournalEntry::query()->count());
        $this->assertSame([0, -5000], [$this->on($donations), $this->on($other, $this->camp)]);
    }

    public function test_an_expense_claim_and_its_cancelled_approval(): void
    {
        $material = $this->account('Material');
        $food = $this->account('Food');
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Kale']);
        $claims = app(ExpenseClaims::class);
        $claim = $claims->submit($kim, ['date' => '2027-07-02', 'amount_cents' => 6170, 'purpose' => 'Craft material', 'account_id' => $material->id], $this->treasurer);
        $claims->approve($claim, $this->treasurer);
        $entry = JournalEntry::query()->where('kind', 'expense')->sole();

        $this->change($entry, $this->toCampAndFood());
        $this->assertSame([0, 6170, -6170], [$this->on($material), $this->on($food, $this->camp), $this->on(Account::system('open_expenses'))]);
        $this->assertSame([$food->id, $this->camp->id], [$claim->refresh()->account_id, $claim->cost_center_id]);

        $claims->cancelApproval($claim, $this->treasurer);
        $this->assertSame([0, 0, 0], [$this->on($material), $this->on($food), $this->on(Account::system('open_expenses'))]);
        // Approved anew, it books where the claim says now.
        $claims->approve($claim->refresh(), $this->treasurer);
        $this->assertSame([0, 6170], [$this->on($material), $this->on($food, $this->camp)]);
    }

    public function test_a_supplier_invoice_and_its_cancellation(): void
    {
        $accommodation = $this->account('Accommodation');
        $food = $this->account('Food');
        $supplier = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Hillside Lodge']);
        $invoice = app(SupplierInvoices::class)->enter($supplier, ['number' => 'H-1', 'issued_on' => '2027-07-01', 'amount_cents' => 50000, 'text' => 'House',
            'account_id' => $accommodation->id, 'cost_center_id' => $this->general->id]);
        $entry = JournalEntry::query()->where('kind', 'supplier_invoice')->sole();

        $this->change($entry, $this->toCampAndFood('Accommodation'));
        $this->assertSame([0, 50000, -50000], [$this->on($accommodation), $this->on($food, $this->camp), $this->on(Account::system('supplier_payables'))]);
        $this->assertSame([$food->id, $this->camp->id], [SupplierInvoice::query()->findOrFail($invoice->id)->account_id, SupplierInvoice::query()->findOrFail($invoice->id)->cost_center_id]);

        app(SupplierInvoices::class)->cancel($invoice->refresh(), '2027-07-10', 'Booked twice', $this->treasurer);
        $this->assertSame([0, 0, 0], [$this->on($accommodation), $this->on($food), $this->on(Account::system('supplier_payables'))]);
        $this->assertSame(['its document has a credit note or a cancellation' => [$entry->number]], $this->change($entry, ['cost_center' => $this->general->id])['refused']);
    }

    public function test_reports_budget_allocation_and_closing_count_the_line_where_it_is_now(): void
    {
        $food = $this->account('Food');
        $admin = CostCenter::query()->create(['name' => 'Administration', 'carries' => false]);
        AllocationRule::query()->create(['period_id' => $this->period->id, 'source_cost_center_id' => $admin->id, 'target_cost_center_id' => $this->camp->id, 'kind' => 'percent', 'value' => 10000]);
        app(Budgets::class)->save($this->period, [$this->camp->id => [$food->id => 20000]]); // planned costs of 200.00: a planned result of −200.00
        $entry = app(Journal::class)->post(['date' => '2027-05-01', 'text' => 'Food'], [['account' => $food->id, 'debit' => 30000, 'cost_center' => $this->general->id], ['account' => 'bank', 'credit' => 30000]]);
        $entry2 = app(Journal::class)->post(['date' => '2027-05-02', 'text' => 'Paper'], [['account' => $food->id, 'debit' => 1000, 'cost_center' => $this->general->id], ['account' => 'bank', 'credit' => 1000]]);

        $this->change($entry, ['cost_center' => $this->camp->id]);
        $this->change($entry2, ['cost_center' => $admin->id]);
        $results = app(Balances::class)->results($this->period, false);
        $this->assertSame([-30000, -1000, 0], [$results[$this->camp->id] ?? 0, $results[$admin->id] ?? 0, $results[$this->general->id] ?? 0]);
        // The report of the cost centres: the camp 300.00 against a budget of −200.00 (the allocation comes with the closing).
        $row = collect(app(Reports::class)->costCenters($this->period)->rows)->first(fn (array $r) => $r[0] === 'Summer camp');
        $this->assertSame(['Summer camp', Money::format(0), Money::format(30000), '', Money::format(-30000), Money::format(-20000), Money::format(-10000)], $row);

        // Closing: the camp fund carries −310.00 (its own and the allocated administration).
        app(Closing::class)->close($this->period);
        $this->assertSame(-31000, app(Balances::class)->fund(Fund::query()->where('name', 'Camp fund')->sole(), '2027-12-31'));
        // Closed: nothing changes any more.
        $this->assertSame(['lies in the closed period 2027' => [$entry->number]], $this->change($entry, ['cost_center' => $this->general->id])['refused']);
        // Reopened: it can be changed again, and the new closing counts anew.
        app(Periods::class)->reopen($this->period->refresh(), 'correction');
        $this->change($entry, ['cost_center' => $this->general->id], 'back to general');
        app(Closing::class)->close($this->period->refresh());
        $this->assertSame(-1000, app(Balances::class)->fund(Fund::query()->where('name', 'Camp fund')->sole(), '2027-12-31'));
        $this->assertCount(2, LineChanges::notes($entry));
    }

    public function test_what_is_never_changed(): void
    {
        $food = $this->account('Food');
        // A booking Kasmin makes by a rule of its own, e.g. a depreciation.
        $depreciation = app(Journal::class)->post(['date' => '2027-05-01', 'text' => 'Tent', 'kind' => 'depreciation'], [
            ['account' => 'depreciation', 'debit' => 1000], ['account' => 'fixed_assets', 'credit' => 1000]]);
        // A booking of money only, like a deposit waiting on the deferral account: no income or expense line.
        $money = app(Journal::class)->post(['date' => '2027-05-01', 'text' => 'Bank fee'], [['account' => 'bank', 'debit' => 500], ['account' => 'cash', 'credit' => 500]]);
        $preview = app(LineChanges::class)->preview([$depreciation, $money], ['cost_center' => $this->camp->id]);
        $this->assertSame(['ok' => [], 'refused' => ['a booking made by Kasmin (Depreciation)' => [$depreciation->number], 'no income or expense line that can be changed' => [$money->number]]], $preview);

        // An account is only replaced by one of the same type, never by one with a meaning of its own.
        foreach ([['account_from' => $food->id, 'account_to' => Account::system('donations')->id], ['account_from' => $food->id, 'account_to' => Account::system('depreciation')->id],
            ['account_from' => Account::system('bank')->id, 'account_to' => Account::system('cash')->id], ['cost_center' => null]] as $change) {
            $this->assertThrows(fn () => app(LineChanges::class)->check($change), AccountingException::class);
        }
        $this->camp->update(['active' => false]);
        $this->assertThrows(fn () => app(LineChanges::class)->check(['cost_center' => $this->camp->id]), AccountingException::class, 'Choose an active cost centre.');
    }

    public function test_only_who_may_edit_the_finances_with_a_reason_and_at_most_500(): void
    {
        $entry = app(Journal::class)->post(['date' => '2027-05-01', 'text' => 'Food'], [['account' => $this->account('Food')->id, 'debit' => 1000], ['account' => 'bank', 'credit' => 1000]]);
        $auditor = $this->user('auditor', 'Ari');
        $this->assertThrows(fn () => app(LineChanges::class)->apply([$entry->id], ['cost_center' => $this->camp->id], 'x', $auditor), AccountingException::class, 'Only people who may edit');
        $this->assertThrows(fn () => app(LineChanges::class)->apply([$entry->id], ['cost_center' => $this->camp->id], '  ', $this->treasurer), AccountingException::class, 'short reason');
        $this->assertThrows(fn () => app(LineChanges::class)->apply(range(1, 501), ['cost_center' => $this->camp->id], 'x', $this->treasurer), AccountingException::class, 'At most 500');
        $this->assertSame($this->general->id, $entry->lines()->whereNotNull('cost_center_id')->value('cost_center_id'));
    }

    public function test_the_window_of_the_list_of_bookings(): void
    {
        $material = $this->account('Material');
        $food = $this->account('Food');
        $open = app(Journal::class)->post(['date' => '2027-03-14', 'text' => 'Craft material'], [['account' => $material->id, 'debit' => 6170], ['account' => 'bank', 'credit' => 6170]]);
        $money = app(Journal::class)->post(['date' => '2027-03-15', 'text' => 'Cash'], [['account' => 'cash', 'debit' => 500], ['account' => 'bank', 'credit' => 500]]);
        $auditor = $this->user('auditor', 'Ari');
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        $this->withoutMiddleware(AuthenticateSession::class);
        $data = ['change_cost_center' => true, 'cost_center' => $this->camp->id, 'change_account' => true, 'account_from' => $material->id, 'account_to' => $food->id, 'reason' => 'wrong account'];

        // The window says beforehand what changes and what does not, and why.
        Livewire::test(ManageJournalEntries::class)->mountTableBulkAction('bulk_edit', [$open, $money])->setTableBulkActionData($data)
            ->assertMountedActionModalSee(['1 changes.', '1 does not: No. '.$money->number.' – no line on the account '.$material->name, 'Amount, date, text, receipt']);
        // A reason is needed.
        Livewire::test(ManageJournalEntries::class)->callTableBulkAction('bulk_edit', [$open, $money], ['reason' => ''] + $data)->assertHasTableBulkActionErrors(['reason' => 'required']);
        Livewire::test(ManageJournalEntries::class)->callTableBulkAction('bulk_edit', [$open, $money], $data)->assertHasNoTableBulkActionErrors()->assertNotified('1 changed.');
        $this->assertSame([0, 6170], [$this->on($material), $this->on($food, $this->camp)]);
        // The note is shown at the booking.
        Livewire::test(ManageJournalEntries::class)->mountTableAction('lines', $open)->assertMountedActionModalSee('Reason: wrong account');

        // Somebody who may only view the finances has no such button.
        $this->actingAs($auditor)->withSession(['two_factor_passed' => true]);
        Livewire::test(ManageJournalEntries::class)->assertTableBulkActionHidden('bulk_edit');
    }
}

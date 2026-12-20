<?php

namespace Tests\Feature\Accounting;

use App\Filament\Resources\ExpenseClaims\Pages\ManageExpenseClaims;
use App\Filament\Support\BookingDate;
use App\Models\Account;
use App\Models\ExpenseClaim;
use App\Models\Fund;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\OpeningItem;
use App\Models\Payment;
use App\Models\Period;
use App\Models\Person;
use App\Models\Refund;
use App\Models\Role;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Balances;
use App\Support\Accounting\DocumentBookings;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Money;
use App\Support\Accounting\Opening;
use App\Support\Accounting\Periods;
use App\Support\Accounting\Reports;
use App\Support\Finance\Credits;
use App\Support\Finance\Invoices;
use App\Support\Finance\Payments;
use App\Support\Install\Defaults;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\WholeAccounting;
use Tests\TestCase;

/**
 * The opening of the open items. What is open of the documents from before the start of the accounting is
 * one opening booking against the general fund; later changes of these documents are booked from their start state, so
 * the open items stay right. Every example of docs/admin/accounting.md, "Start of the accounting", is a test here.
 */
class OpeningTest extends TestCase
{
    use RefreshDatabase;
    use WholeAccounting;

    private Person $alex;

    private Person $treasurer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-01 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->alex = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash']);
        $person = Person::factory()->create(['first_name' => 'Toni', 'last_name' => 'Treasurer']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        $this->treasurer = self::loginAddress($person->id, 'toni@example.org');
    }

    private function on(string $day): void
    {
        $this->travelTo(Carbon::parse($day.' 10:00'));
    }

    private function invoice(int $cents, ?Person $payer = null): Invoice
    {
        return app(Invoices::class)->issue(app(Invoices::class)->single($payer ?? $this->alex, [['description' => 'Summer camp', 'amount_cents' => $cents]]));
    }

    /** The accounting starts on 19 October 2026, with the year to 18 October 2027. */
    private function start(): Period
    {
        return app(Periods::class)->create('2026/27', '2026-10-19', '2027-10-18');
    }

    /** A day as the journal of an English installation writes it. */
    private function journalDay(string $date): string
    {
        $day = Carbon::parse($date);
        $day->locale('en');

        return $day->isoFormat('L');
    }

    /** @phpstan-impure the balance changes with every booking */
    private function balance(string $key, ?Person $person = null): int
    {
        $q = JournalLine::query()->where('account_id', Account::system($key)->id)->when($person !== null, fn ($q) => $q->where('person_id', $person?->id));

        return (int) $q->sum('debit_cents') - (int) $q->sum('credit_cents');
    }

    /** @return list<string> kind and date of every booking, in their order */
    private function journal(): array
    {
        $list = [];
        foreach (JournalEntry::query()->orderBy('number')->get() as $entry) {
            $list[] = $entry->kind.' '.$entry->date->toDateString();
        }

        return $list;
    }

    /**
     * The example of the decision: an invoice of 300.00 issued and paid in September, the accounting starts on
     * 19 October, the invoice is cancelled in November and the money paid back in December.
     */
    public function test_the_example_of_the_decision_cancelled_and_paid_back_after_the_start(): void
    {
        $this->on('2026-09-10');
        $invoice = $this->invoice(30000);
        $this->on('2026-09-15');
        app(Payments::class)->record($invoice, 30000, Carbon::parse('2026-09-15'));

        $this->on('2026-10-19');
        $this->start();
        // Nothing was open on the start day: paid in full, no credit. The documents of September stay in the time before.
        $this->assertSame([], $this->journal());
        $this->assertTrue(app(Opening::class)->made());

        $this->on('2026-11-10');
        app(Invoices::class)->cancel($invoice->refresh(), 'Moved away');
        $this->on('2026-12-05');
        app(Credits::class)->markRefunded(Refund::query()->sole(), Carbon::parse('2026-12-05'));

        $this->assertSame(['credit_note 2026-11-10', 'credit 2026-11-10', 'refund 2026-12-05'], $this->journal());
        $balances = app(Balances::class);
        $this->assertSame(-30000, $balances->account(Account::system('bank'), '2027-10-18'), 'the bank: −300.00');
        $this->assertSame(30000, $balances->account(Account::system('other_income'), '2027-10-18'), 'income −300.00 in the period');
        $this->assertSame([0, 0], [$this->balance('receivables', $this->alex), $this->balance('credits', $this->alex)], 'open items of Alex: 0');
        $this->assertSame([], app(Reports::class)->openItems(Carbon::parse('2027-10-18'))->rows);
        // The move of the old payment is booked from its start state: receivables to credits, on the day of the cancellation.
        $move = JournalEntry::query()->where('kind', 'credit')->sole();
        $this->assertSame([30000, Account::system('receivables')->id], [(int) $move->lines->firstWhere('debit_cents', '>', 0)?->debit_cents, $move->lines->firstWhere('debit_cents', '>', 0)?->account_id]);
    }

    /** The same documents, but the accounting is started only after all of them: the opening has what was open then. */
    public function test_the_same_example_with_the_first_period_created_after_the_refund(): void
    {
        $invoice = $this->invoice(30000);
        $this->on('2026-09-15');
        app(Payments::class)->record($invoice, 30000, Carbon::parse('2026-09-15'));
        $this->on('2026-11-10');
        app(Invoices::class)->cancel($invoice->refresh(), 'Moved away');
        $this->on('2026-12-05');
        app(Credits::class)->markRefunded(Refund::query()->sole(), Carbon::parse('2026-12-05'));

        $this->on('2026-12-20');
        $this->start();
        $this->assertSame(['opening 2026-10-19', 'credit_note 2026-11-10', 'refund 2026-12-05'], $this->journal());
        $opening = JournalEntry::query()->where('kind', 'opening')->sole();
        $this->assertSame([null, 'Opening of the open items on '.$this->journalDay('2026-10-19').': documents from before the start of the accounting'], [$opening->created_by_id, $opening->text]);
        $this->assertSame(-30000, app(Balances::class)->account(Account::system('bank'), '2027-10-18'));
        $this->assertSame(30000, app(Balances::class)->account(Account::system('other_income'), '2027-10-18'));
        $this->assertSame([0, 0], [$this->balance('receivables', $this->alex), $this->balance('credits', $this->alex)]);
        $this->assertSame(0, app(Balances::class)->fund(Fund::default(), '2027-10-18'), 'the receivable and the credit of the opening even out');
    }

    public function test_an_invoice_open_at_the_start_is_paid_later(): void
    {
        $invoice = $this->invoice(25000);
        $this->on('2026-10-19');
        $this->start();
        $opening = JournalEntry::query()->where('kind', 'opening')->with('lines')->sole();
        $this->assertSame('2026-10-19', $opening->date->toDateString());
        $receivable = $opening->lines->firstWhere('account_id', Account::system('receivables')->id);
        $this->assertSame([25000, $this->alex->id, 'Invoice '.$invoice->number], [$receivable?->debit_cents, $receivable?->person_id, $receivable?->text]);
        $this->assertSame(25000, $opening->lines->firstWhere('account_id', Account::system('funds')->id)?->credit_cents, 'against the general fund');
        $this->assertFalse(Journal::reversible($opening), 'corrected through the documents, not reversed');
        try {
            app(Journal::class)->reverse($opening);
            $this->fail('reversed');
        } catch (AccountingException) {
        }

        $this->on('2026-11-05');
        app(Payments::class)->record($invoice->refresh(), 25000, Carbon::parse('2026-11-05'));
        $this->assertSame([0, 25000, 25000], [$this->balance('receivables', $this->alex), $this->balance('bank'), app(Balances::class)->fund(Fund::default(), '2027-10-18')]);
        // In the statement of funds the opening is the opening of the general fund, not a transfer.
        $row = collect(app(Reports::class)->funds(Period::query()->sole())->rows)->first(fn (array $r) => $r[0] === Fund::default()->name);
        $this->assertSame([Money::format(25000), Money::format(0)], [$row[1] ?? null, $row[3] ?? null]);
    }

    public function test_a_payment_of_the_opening_that_is_ignored_leaves_it(): void
    {
        $this->on('2026-10-10');
        $wrong = Payment::query()->create(['amount_cents' => 5000, 'paid_on' => '2026-10-09', 'method' => 'bank', 'match' => 'unmatched', 'payer_name' => 'Other account']);
        $this->on('2026-10-19');
        $this->start();
        $this->assertSame([-5000, -5000], [$this->balance('suspense'), app(Balances::class)->fund(Fund::default(), '2027-10-18')], 'unclear on the start day');
        $this->on('2026-10-30');
        app(Payments::class)->ignore($wrong);
        $this->assertSame([0, 0, 0, 0], [$this->balance('suspense'), app(Balances::class)->fund(Fund::default(), '2027-10-18'), Payment::query()->count(), OpeningItem::query()->count()]);
        $this->assertSame(['opening 2026-10-19', 'opening 2026-10-30'], $this->journal());
    }

    public function test_a_credit_at_the_start_is_used_later(): void
    {
        $first = $this->invoice(10000);
        $this->on('2026-09-20');
        app(Payments::class)->record($first, 13000, Carbon::parse('2026-09-20')); // 30.00 too much: a credit
        $this->on('2026-10-19');
        $this->start();
        $this->assertSame([0, -3000], [$this->balance('receivables', $this->alex), $this->balance('credits', $this->alex)], 'the opening: the credit of Alex');

        $this->on('2026-11-02');
        $next = $this->invoice(8000);
        app(Credits::class)->useFor(Payment::query()->where('match', 'credit')->sole(), $next);
        $this->assertSame([5000, 0], [$this->balance('receivables', $this->alex), $this->balance('credits', $this->alex)], '80.00 − 30.00 still open, the credit is used');
        $this->assertSame(['opening 2026-10-19', 'invoice 2026-11-02', 'credit 2026-11-02'], $this->journal());
        $this->assertSame(0, $this->balance('bank'), 'the money came before the start');
    }

    /** A claim approved before the start (the first period was created in advance) and paid out after it. */
    public function test_an_expense_claim_approved_before_the_start_is_paid_later(): void
    {
        $this->on('2026-10-01');
        $this->start(); // in advance: the opening comes on the start day
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Kale']);
        $claims = app(ExpenseClaims::class);
        $this->on('2026-10-05');
        $claim = $claims->submit($kim, ['date' => '2026-10-03', 'amount_cents' => 4200, 'purpose' => 'Craft material']);
        $this->on('2026-10-10');
        $claims->approve($claim, $this->treasurer);
        $this->assertSame(['approved', []], [$claim->refresh()->status, $this->journal()], 'before the start: nothing is booked');
        $rejected = $claims->submit($kim, ['date' => '2026-10-09', 'amount_cents' => 1500, 'purpose' => 'Snacks']);

        $this->on('2026-10-19');
        $this->artisan('kasmin:book-documents')->assertSuccessful(); // @phpstan-ignore method.nonObject (the nightly run makes the opening on the start day)
        $this->assertSame(['opening 2026-10-19'], $this->journal());
        $this->assertSame(-5700, $this->balance('open_expenses', $kim), 'both claims are owed on the start day');

        $this->on('2026-10-25');
        $claims->reject($rejected->refresh(), $this->treasurer, 'Private');
        $this->assertSame(-4200, $this->balance('open_expenses', $kim), 'the rejected claim leaves the opening');
        $this->on('2026-11-05');
        $claims->pay([$claim->refresh()], Account::system('cash'), '2026-11-05');
        $this->assertSame(['opening 2026-10-19', 'opening 2026-10-25', 'expense_payout 2026-11-05'], $this->journal(), 'only the payment, no expense');
        $this->assertSame([0, -4200], [$this->balance('open_expenses', $kim), $this->balance('cash')]);
        $this->assertSame(0, (int) JournalLine::query()->whereHas('account', fn ($q) => $q->where('type', 'expense'))->sum('debit_cents'), 'the expense stays in the time before');
    }

    /**
     * A claim of the opening that is rejected afterwards corrects the opening against the general
     * fund – the result of the new period stays untouched.
     */
    public function test_a_rejected_claim_of_the_opening_corrects_the_general_fund_not_the_result(): void
    {
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Kale']);
        $claims = app(ExpenseClaims::class);
        $this->on('2026-10-05');
        $claim = $claims->submit($kim, ['date' => '2026-10-03', 'amount_cents' => 1500, 'purpose' => 'Snacks']);
        $this->on('2026-10-19');
        $period = $this->start();
        $this->assertSame([-1500, -1500], [$this->balance('open_expenses', $kim), app(Balances::class)->fund(Fund::default(), '2027-10-18')]);

        $this->on('2026-10-25');
        $claims->reject($claim->refresh(), $this->treasurer, 'Private');
        $correction = JournalEntry::query()->where('kind', 'opening')->whereDate('date', '2026-10-25')->with('lines')->sole();
        $this->assertSame([1500, 1500], [
            (int) $correction->lines->firstWhere('account_id', Account::system('open_expenses')->id)?->debit_cents,
            (int) $correction->lines->firstWhere('account_id', Account::system('funds')->id)?->credit_cents,
        ], 'expenses to pay back against the general fund');
        $this->assertSame([0, 0], [$this->balance('open_expenses', $kim), app(Balances::class)->fund(Fund::default(), '2027-10-18')]);
        $this->assertSame(0, JournalLine::query()->whereHas('account', fn ($q) => $q->whereIn('type', ['income', 'expense']))->count(), 'nothing in the result of the new period');
        $this->assertSame(0, app(Reports::class)->openResult($period->ends_on));
    }

    public function test_a_claim_of_the_opening_paid_out_before_the_start_is_not_booked_at_all(): void
    {
        $this->on('2026-10-01');
        $this->start();
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Kale']);
        $claims = app(ExpenseClaims::class);
        $claim = $claims->submit($kim, ['date' => '2026-09-30', 'amount_cents' => 2500, 'purpose' => 'Paint']);
        $claims->approve($claim, $this->treasurer);
        $claims->submit($kim, ['date' => '2026-10-01', 'amount_cents' => 900, 'purpose' => 'Tape']);
        $this->on('2026-10-12');

        // The payout form allows the day before the start for it, and says why.
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        $this->assertSame(__('accounting.periods.before_start_payout'), BookingDate::hint('2026-10-12', beforeStart: true)?->getContent());
        Livewire::test(ManageExpenseClaims::class)
            ->callTableAction('pay', $claim->refresh(), ['account_id' => Account::system('cash')->id, 'paid_on' => '2026-10-12'])->assertHasNoTableActionErrors();
        $this->assertSame(['paid', []], [$claim->refresh()->status, $this->journal()], 'paid before the start: it belongs to the time before');

        $this->on('2026-10-19');
        app(DocumentBookings::class)->backfill();
        $this->assertSame(-900, $this->balance('open_expenses', $kim), 'only the claim still owed on the start day is in the opening');
        $this->assertSame(0, $this->balance('cash'));
    }

    /** Found by the review: a claim whose expense is booked already is in the books, never in an opening made later. */
    public function test_a_claim_that_is_booked_already_is_not_added_to_a_later_opening(): void
    {
        $this->on('2026-10-19');
        $period = $this->start();
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Kale']);
        $this->on('2026-11-10');
        $late = app(ExpenseClaims::class)->submit($kim, ['date' => '2026-10-02', 'amount_cents' => 1990, 'purpose' => 'Train']);
        app(ExpenseClaims::class)->approve($late, $this->treasurer); // after the opening: booked as usual
        $this->assertSame(-1990, $this->balance('open_expenses', $kim));
        // The start moves a day later: the opening is made anew, without the claim that is booked.
        app(Periods::class)->move($period, '2026-10-20', '2027-10-18');
        $this->assertSame(-1990, $this->balance('open_expenses', $kim));
        $this->assertSame(0, OpeningItem::query()->count());

        // As an accounting of 0.32 left it: approved after the start with the expense booked, then the opening comes.
        OpeningItem::query()->delete();
        DB::table('system_meta')->where('key', 'accounting_opening_on')->delete();
        app(Opening::class)->ensure();
        $this->assertSame(-1990, $this->balance('open_expenses', $kim), 'not twice');
    }

    /** Found by the review: a payout dated before the start that is recorded after the opening was made. */
    public function test_a_payout_before_the_start_recorded_after_the_opening_takes_the_claim_out_of_it(): void
    {
        $this->on('2026-10-10');
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Kale']);
        $claim = app(ExpenseClaims::class)->submit($kim, ['date' => '2026-10-03', 'amount_cents' => 4200, 'purpose' => 'Paint']);
        $this->on('2026-10-19');
        $this->start();
        app(ExpenseClaims::class)->approve($claim, $this->treasurer);
        $this->assertSame(-4200, $this->balance('open_expenses', $kim));
        $this->on('2026-11-05');
        app(ExpenseClaims::class)->pay([$claim->refresh()], Account::system('cash'), '2026-10-15'); // paid in cash before the start
        $this->assertSame([0, 0, 0], [$this->balance('open_expenses', $kim), $this->balance('cash'), app(Balances::class)->fund(Fund::default(), '2027-10-18')]);
        $this->assertSame(['opening 2026-10-19', 'opening 2026-10-19'], $this->journal());
    }

    /** Found by the review: a payout made while nothing was booked, inside the first period once its start moves earlier. */
    public function test_moving_the_start_earlier_books_a_payout_that_now_lies_inside(): void
    {
        $this->on('2026-10-01');
        $period = $this->start(); // starts on 19 October
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Kale']);
        $this->on('2026-10-04');
        $claim = app(ExpenseClaims::class)->submit($kim, ['date' => '2026-10-03', 'amount_cents' => 2500, 'purpose' => 'Paint']);
        app(ExpenseClaims::class)->approve($claim, $this->treasurer);
        $this->on('2026-10-10');
        app(ExpenseClaims::class)->pay([$claim->refresh()], Account::system('cash'), '2026-10-10');
        $this->assertSame([], $this->journal());

        $this->on('2026-10-12');
        app(Periods::class)->move($period, '2026-10-05', '2027-10-18');
        $this->assertSame(['opening 2026-10-05', 'expense_payout 2026-10-10'], $this->journal(), 'owed on the new start day, paid out after it');
        $this->assertSame([0, -2500], [$this->balance('open_expenses', $kim), $this->balance('cash')]);
    }

    public function test_moving_the_start_earlier_makes_the_opening_anew(): void
    {
        $this->on('2026-09-15');
        $invoice = $this->invoice(12000);
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Kale']);
        $this->on('2026-09-26');
        $claim = app(ExpenseClaims::class)->submit($kim, ['date' => '2026-09-25', 'amount_cents' => 4200, 'purpose' => 'Glue']);
        $payment = Payment::query()->create(['amount_cents' => 12000, 'paid_on' => '2026-09-20', 'method' => 'bank', 'match' => 'unmatched', 'payer_name' => 'Alex Ash']);
        $this->on('2026-10-19');
        $period = $this->start();
        $this->assertSame([12000, -12000, -4200], [$this->balance('receivables'), $this->balance('suspense'), $this->balance('open_expenses')], 'all three in the opening');

        $this->on('2026-11-02');
        app(ExpenseClaims::class)->approve($claim, $this->treasurer);
        app(Payments::class)->assign($payment, $invoice->refresh());
        $this->assertSame(['opening 2026-10-19', 'credit 2026-11-02'], $this->journal(), 'the approval books nothing, the assignment moves from the start state');
        $this->assertSame([0, 0], [$this->balance('receivables'), $this->balance('suspense')]);

        // The accounting starts on 1 September instead: everything of September is booked on its day, nothing is opening.
        app(Periods::class)->move($period, '2026-09-01', '2027-10-18');
        $this->assertSame(['invoice 2026-09-15', 'payment 2026-09-20', 'expense 2026-09-25'], $this->journal());
        $this->assertSame([0, 0, -4200, 12000], [$this->balance('receivables'), $this->balance('suspense'), $this->balance('open_expenses'), $this->balance('bank')]);
        $this->assertSame(0, OpeningItem::query()->count());
        $this->assertSame('approved', $claim->refresh()->status);

        // Back to 19 October is refused now: the documents of September are booked, they would be in no period.
        try {
            app(Periods::class)->move($period->refresh(), '2026-10-19', '2027-10-18');
            $this->fail('bookings without a period');
        } catch (AccountingException $e) {
            $this->assertSame(__('accounting.errors.period_orphans'), $e->getMessage());
        }
    }

    public function test_a_later_start_makes_the_opening_anew_on_the_new_day(): void
    {
        $this->invoice(7000);
        $this->on('2026-10-19');
        $period = $this->start();
        $this->assertSame(['opening 2026-10-19'], $this->journal());
        // Nothing is booked between 19 and 25 October: the start can move, the opening moves with it.
        $this->on('2026-10-26');
        app(Periods::class)->move($period, '2026-10-25', '2027-10-18');
        $this->assertSame(['opening 2026-10-25'], $this->journal());
        $this->assertSame(7000, $this->balance('receivables', $this->alex));
        $this->assertSame(1, OpeningItem::query()->count());
    }

    public function test_a_payment_from_before_the_start_imported_later_is_added_to_the_opening(): void
    {
        $invoice = $this->invoice(9000);
        $this->on('2026-10-19');
        $this->start();
        $this->assertSame(9000, $this->balance('receivables', $this->alex));

        // In November the statement of October is imported; one payment of 15 October is unclear.
        $this->on('2026-11-03');
        $late = Payment::query()->create(['amount_cents' => 9000, 'paid_on' => '2026-10-15', 'method' => 'bank', 'match' => 'unmatched', 'payer_name' => 'A. Ash']);
        app(DocumentBookings::class)->bookPayment($late);
        $added = JournalEntry::query()->where('kind', 'opening')->whereNotNull('source_type')->where('source_type', $late->getMorphClass())->with('lines')->sole();
        $this->assertSame('2026-10-19', $added->date->toDateString(), 'on the start day: the first period is open');
        $this->assertSame([-9000, 0], [$this->balance('suspense'), $this->balance('bank')], 'unclear, the money came before the start');

        $this->on('2026-11-04');
        app(Payments::class)->assign($late->refresh(), $invoice->refresh());
        $this->assertSame([0, 0], [$this->balance('receivables', $this->alex), $this->balance('suspense')]);
        $this->assertSame(0, app(DocumentBookings::class)->backfill(), 'nothing twice');
    }

    /**
     * Two requests at the same moment: one books a payment from before the start (it has decided to add it to the opening
     * and waits for the lock of the opening), the other one saves an earlier period, which removes the opening. The first
     * one must not add the payment to an opening that is gone – it would stay there next to its own booking.
     */
    public function test_a_payment_is_not_added_to_an_opening_that_an_earlier_period_has_just_removed(): void
    {
        $this->invoice(9000);
        $this->on('2026-10-19');
        $first = $this->start();
        $this->on('2026-11-03');
        $late = Payment::query()->create(['amount_cents' => 9000, 'paid_on' => '2026-10-15', 'method' => 'bank', 'match' => 'unmatched', 'payer_name' => 'A. Ash']);
        // What the other request has committed by the time the lock is free: no opening, and a period that covers 15 October.
        app(Opening::class)->forget();
        Period::query()->create(['name' => '2026', 'starts_on' => '2026-10-01', 'ends_on' => '2026-10-18', 'status' => 'open']);

        $this->assertNull(app(Opening::class)->include($late));
        $this->assertSame(0, OpeningItem::query()->count());
        $this->assertSame(0, JournalEntry::query()->where('kind', 'opening')->count());

        // The run the new period asks for makes the opening for the new start and books the payment as one of the accounting.
        app(DocumentBookings::class)->backfill();
        $this->assertSame(0, OpeningItem::query()->where('source_type', $late->getMorphClass())->count());
        $this->assertSame(1, JournalEntry::query()->where('kind', 'payment')->where('source_id', $late->id)->count());
        $this->assertSame([-9000, 9000], [$this->balance('suspense'), $this->balance('bank')]);
        $this->assertSame('2026-10-19', $first->refresh()->starts_on->toDateString());
    }

    public function test_the_opening_waits_for_its_day_and_is_made_once(): void
    {
        $this->invoice(5000);
        $this->on('2026-10-01');
        $this->start();
        $this->assertFalse(app(Opening::class)->made());
        $this->assertTrue(app(Opening::class)->pending());
        $this->assertSame([], $this->journal());
        $this->on('2026-10-19');
        $this->assertSame(1, app(DocumentBookings::class)->backfill());
        $this->assertSame(0, app(DocumentBookings::class)->backfill());
        $this->assertTrue(app(Opening::class)->ensure());
        $this->assertSame(['opening 2026-10-19'], $this->journal());
    }

    public function test_a_claim_from_before_the_start_that_is_submitted_after_the_opening_is_booked_as_before(): void
    {
        $this->on('2026-10-19');
        $this->start();
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Kale']);
        $this->on('2026-11-10');
        $claim = app(ExpenseClaims::class)->submit($kim, ['date' => '2026-10-02', 'amount_cents' => 1990, 'purpose' => 'Train']);
        $this->assertFalse(app(ExpenseClaims::class)->fromBeforeStart($claim));
        app(ExpenseClaims::class)->approve($claim, $this->treasurer);
        $this->assertSame(['expense 2026-11-10'], $this->journal(), 'the receipt is before the start: the expense is booked on the day of the approval');
        $this->assertSame(ExpenseClaim::query()->findOrFail($claim->id)->status, 'approved');
    }
}

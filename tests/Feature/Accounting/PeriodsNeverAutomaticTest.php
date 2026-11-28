<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Models\Advance;
use App\Models\ApiToken;
use App\Models\ExpenseClaim;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Models\SystemNotification;
use App\Models\User;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Advances;
use App\Support\Accounting\Balances;
use App\Support\Accounting\Closing;
use App\Support\Accounting\DocumentBookings;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Periods;
use App\Support\Finance\Invoices;
use App\Support\Finance\Payments;
use App\Support\Install\Defaults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * R12: Kasmin never creates a period by itself. A document whose day lies in no open period waits (system notification);
 * creating the period, or moving one so that it covers the day, books it. What is typed in, approved or handed out is
 * refused at once with the period in the way and its dates (also via REST).
 */
class PeriodsNeverAutomaticTest extends TestCase
{
    use RefreshDatabase;

    private Person $payer;

    private User $treasurer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-12-20 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->payer = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash', 'locale' => 'en']);
        $person = Person::factory()->create(['first_name' => 'Toni', 'last_name' => 'Treasurer', 'locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        $this->treasurer = User::query()->create(['name' => 'Toni', 'email' => 'toni@example.org', 'password' => 'x', 'person_id' => $person->id]);
    }

    private function invoice(int $cents = 30000): Invoice
    {
        return app(Invoices::class)->issue(app(Invoices::class)->single($this->payer, [['description' => 'Camp', 'amount_cents' => $cents]]));
    }

    /** A day as the texts show it (the short date of the language). */
    private function d(string $date): string
    {
        return Carbon::parse($date)->isoFormat('L');
    }

    private function balance(string $key): int
    {
        return app(Balances::class)->account(Account::system($key), '2099-12-31');
    }

    public function test_a_payment_after_the_last_period_waits_until_the_next_period_is_created(): void
    {
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $invoice = $this->invoice();
        $this->travelTo(Carbon::parse('2028-01-05 09:00'));
        app(Payments::class)->record($invoice, 30000, Carbon::parse('2028-01-03'));

        // Saved and paid, but not booked; no period 2028 appears by itself.
        $this->assertSame(['paid', null], [$invoice->refresh()->status, Period::of('2028-01-03')]);
        $this->assertSame(0, JournalEntry::query()->where('kind', 'payment')->count());
        $notice = SystemNotification::query()->where('key', 'accounting_booking')->whereNull('resolved_at')->sole();
        $this->assertStringContainsString($this->d('2028-01-03').' is after the last period “2027” ('.$this->d('2027-01-01').' – '.$this->d('2027-12-31').')', $notice->text('message', 'en'));
        $this->assertStringContainsString('create it (Accounting → Settings → Periods → New period)', $notice->text('message', 'en'));
        $this->assertStringContainsString('Buchungsperioden → Neue Periode', $notice->text('message', 'de'));
        $this->assertSame(url('/admin/periods'), $notice->url);

        // Creating the period books what waited for its days and solves the notification.
        app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        $entry = JournalEntry::query()->where('kind', 'payment')->sole();
        $this->assertSame('2028-01-03', $entry->date->toDateString());
        $this->assertSame([0, 30000], [$this->balance('receivables'), $this->balance('bank')]);
        $this->assertNotNull($notice->refresh()->resolved_at);
    }

    /** Found by the review: a move of an older payment on a day without a period is booked when that period comes. */
    public function test_a_new_period_also_books_what_waits_from_earlier_days(): void
    {
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $invoice = $this->invoice();
        $old = Payment::query()->create(['amount_cents' => 30000, 'paid_on' => '2027-12-22', 'method' => 'bank', 'match' => 'unmatched', 'payer_name' => 'Alex Ash']);
        app(DocumentBookings::class)->bookPayment($old); // unclear in December
        $this->travelTo(Carbon::parse('2028-01-05 09:00'));
        app(Payments::class)->assign($old, $invoice);
        $this->assertSame(30000, $this->balance('receivables'), 'the assignment waits: no period on 05.01.2028');
        app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        $this->assertSame([0, 0], [$this->balance('receivables'), $this->balance('suspense')]);
        $this->assertNull(SystemNotification::query()->where('key', 'accounting_booking')->whereNull('resolved_at')->first());
    }

    public function test_a_period_that_covers_more_days_books_the_documents_of_these_days(): void
    {
        $year = app(Periods::class)->create('2027', '2027-01-01', '2027-06-30');
        $this->travelTo(Carbon::parse('2027-07-15 10:00'));
        $invoice = $this->invoice(12000);
        $this->assertSame(0, JournalEntry::query()->count(), 'July is in no period yet');

        app(Periods::class)->move($year, '2027-01-01', '2027-12-31');
        $this->assertSame(['2027-07-15'], JournalEntry::query()->where('kind', 'invoice')->pluck('date')->map(fn ($d) => $d->toDateString())->all());
        $this->assertSame(12000, $this->balance('receivables'));
        $this->assertSame($invoice->number, JournalEntry::query()->sole()->receipt);
    }

    public function test_the_refusal_names_the_period_in_the_way_with_its_dates(): void
    {
        $periods = app(Periods::class);
        $this->assertSame(__('accounting.errors.no_periods', ['date' => $this->d('2027-03-01')]), $periods->refusal('2027-03-01'));
        $first = $periods->create('2027', '2027-01-01', '2027-12-31');
        $periods->create('2028', '2028-01-01', '2028-12-31');
        $this->assertNull($periods->refusal('2027-03-01'));
        $this->assertSame(['period' => '2027', 'from' => $this->d('2027-01-01'), 'to' => $this->d('2027-12-31')], Periods::describe($first));
        $this->assertSame(__('accounting.errors.before_first', ['date' => $this->d('2026-12-31'), 'period' => '2027', 'from' => $this->d('2027-01-01'), 'to' => $this->d('2027-12-31')]), $periods->refusal('2026-12-31'));
        $this->assertSame(__('accounting.errors.after_last', ['date' => $this->d('2029-01-01'), 'period' => '2028', 'from' => $this->d('2028-01-01'), 'to' => $this->d('2028-12-31')]), $periods->refusal('2029-01-01'));
        app(Closing::class)->close($first);
        $closed = __('accounting.errors.closed_period', ['period' => '2027', 'from' => $this->d('2027-01-01'), 'to' => $this->d('2027-12-31')]);
        $this->assertSame($closed, $periods->refusal('2027-03-01'));

        // The same text when booking, in the admin interface and via REST.
        try {
            app(Journal::class)->post(['date' => '2027-03-01', 'text' => 'Gift'], [['account' => 'bank', 'debit' => 100], ['account' => 'donations', 'credit' => 100]]);
            $this->fail('closed');
        } catch (AccountingException $e) {
            $this->assertSame($closed, $e->getMessage());
        }
        $this->treasurer->person?->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]); // tokens are for administrators
        $token = ApiToken::issue($this->treasurer, 'test', ['finance:read', 'finance:write'])['plain'];
        $this->withToken($token)->postJson('/api/v1/accounting/bookings', ['date' => '2029-02-01', 'text' => 'Gift', 'lines' => [
            ['account' => 'Bank', 'debit' => 1], ['account' => 'Donations', 'credit' => 1],
        ]])->assertUnprocessable()->assertJsonPath('message', __('accounting.errors.after_last', ['date' => $this->d('2029-02-01'), 'period' => '2028', 'from' => $this->d('2028-01-01'), 'to' => $this->d('2028-12-31')]));
    }

    public function test_expense_claims_and_advances_are_refused_on_a_day_without_an_open_period(): void
    {
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Kale', 'locale' => 'en']);
        $claims = app(ExpenseClaims::class);
        $this->travelTo(Carbon::parse('2027-12-29 10:00'));
        $claim = $claims->submit($kim, ['date' => '2027-12-28', 'amount_cents' => 4200, 'purpose' => 'Glue']);
        $this->travelTo(Carbon::parse('2028-01-04 10:00'));
        $claims->approve($claim, $this->treasurer); // the receipt is from December: booked then
        $this->assertSame('2027-12-28', JournalEntry::query()->where('kind', 'expense')->sole()->date->toDateString());

        $afterLast = __('accounting.errors.after_last', ['date' => $this->d('2028-01-04'), 'period' => '2027', 'from' => $this->d('2027-01-01'), 'to' => $this->d('2027-12-31')]);
        try {
            $claims->pay([$claim->refresh()], Account::system('cash'), today());
            $this->fail('no period 2028');
        } catch (AccountingException $e) {
            $this->assertSame($afterLast, $e->getMessage());
        }
        $this->assertSame('approved', ExpenseClaim::query()->findOrFail($claim->id)->status, 'nothing changed');
        try {
            app(Advances::class)->handOut($kim, 30000, Account::system('cash'), '2026-12-30', 'Shopping', $this->treasurer);
            $this->fail('before the first period');
        } catch (AccountingException $e) {
            $this->assertStringContainsString($this->d('2026-12-30').' is before the first period “2027” ('.$this->d('2027-01-01').' – '.$this->d('2027-12-31').')', $e->getMessage());
        }
        $this->assertSame(0, Advance::query()->count());
        $this->assertNull(Period::of('2028-01-04'));
    }

    public function test_a_reversal_of_a_closed_year_needs_an_open_period_today(): void
    {
        $year = app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $entry = app(Journal::class)->post(['date' => '2027-05-01', 'text' => 'Wrong'], [['account' => 'bank', 'debit' => 900], ['account' => 'donations', 'credit' => 900]]);
        app(Closing::class)->close($year);
        $this->travelTo(Carbon::parse('2028-02-01 10:00'));
        try {
            app(Journal::class)->reverse($entry);
            $this->fail('today is in no period');
        } catch (AccountingException $e) {
            $this->assertStringContainsString($this->d('2028-02-01').' is after the last period “2027”', $e->getMessage());
        }
        $this->assertSame(1, JournalEntry::query()->where('kind', 'manual')->count());
        app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        $this->assertSame('2028-02-01', app(Journal::class)->reverse($entry)->date->toDateString());
    }
}

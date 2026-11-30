<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Models\ApiToken;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Payment;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\Balances;
use App\Support\Accounting\Closing;
use App\Support\Accounting\DocumentBookings;
use App\Support\Accounting\Periods;
use App\Support\Finance\Invoices;
use App\Support\Finance\Payments;
use App\Support\Install\Defaults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Q28 (0.42): a move of the money of a payment (assigned, split, booked elsewhere, became a credit) on a day without an open
 * period keeps that day; once the period exists, the move is booked with it – not with the day the period was created.
 */
class WaitingMovesTest extends TestCase
{
    use RefreshDatabase;

    private Person $payer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-12-20 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->payer = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash', 'locale' => 'en']);
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
    }

    private function invoice(int $cents = 30000): Invoice
    {
        return app(Invoices::class)->issue(app(Invoices::class)->single($this->payer, [['description' => 'Camp', 'amount_cents' => $cents]]));
    }

    /** An unclear payment of December, booked on "Unclear payments". */
    private function unclear(int $cents = 30000): Payment
    {
        $payment = Payment::query()->create(['amount_cents' => $cents, 'paid_on' => '2027-12-22', 'method' => 'bank', 'match' => 'unmatched', 'payer_name' => 'Alex Ash']);
        app(DocumentBookings::class)->bookPayment($payment);

        return $payment;
    }

    private function balance(string $key): int
    {
        return app(Balances::class)->account(Account::system($key), '2099-12-31');
    }

    private function assertBalanced(): void
    {
        $this->assertSame((int) JournalLine::query()->sum('debit_cents'), (int) JournalLine::query()->sum('credit_cents'), 'debit = credit');
    }

    public function test_the_assignment_is_booked_with_its_own_day_once_the_period_exists(): void
    {
        $invoice = $this->invoice();
        $payment = $this->unclear();
        // 05.01.2028: the treasurer assigns the payment – the period 2028 does not exist yet.
        $this->travelTo(Carbon::parse('2028-01-05 09:00'));
        app(Payments::class)->assign($payment, $invoice);
        $this->assertSame('2028-01-05', $payment->refresh()->move_due_on?->toDateString(), 'the day of the assignment is kept');
        $this->assertSame([30000, -30000], [$this->balance('receivables'), $this->balance('suspense')], 'not booked yet');

        // The nightly run on 08.01. changes nothing: the period is still missing, the day stays.
        $this->travelTo(Carbon::parse('2028-01-08 02:00'));
        app(DocumentBookings::class)->backfill();
        $this->assertSame('2028-01-05', Payment::query()->find($payment->id)?->move_due_on?->toDateString());

        // 12.01.2028: the period is created – the move is booked on 05.01., the day of the assignment.
        $this->travelTo(Carbon::parse('2028-01-12 10:00'));
        app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        $move = JournalEntry::query()->where('kind', 'credit')->sole();
        $this->assertSame('2028-01-05', $move->date->toDateString());
        $this->assertSame([0, 0, 30000], [$this->balance('receivables'), $this->balance('suspense'), $this->balance('bank')]);
        $this->assertNull($payment->refresh()->move_due_on, 'nothing waits any more');
        $this->assertBalanced();
    }

    public function test_a_move_that_can_be_booked_at_once_keeps_nothing(): void
    {
        $invoice = $this->invoice();
        $payment = $this->unclear();
        $this->travelTo(Carbon::parse('2027-12-28 09:00'));
        app(Payments::class)->assign($payment, $invoice);
        $this->assertSame('2027-12-28', JournalEntry::query()->where('kind', 'credit')->sole()->date->toDateString());
        $this->assertNull($payment->refresh()->move_due_on);
    }

    public function test_a_kept_day_in_a_period_closed_since_then_is_booked_today(): void
    {
        $invoice = $this->invoice();
        $payment = $this->unclear();
        $this->travelTo(Carbon::parse('2028-01-05 09:00'));
        app(Payments::class)->assign($payment, $invoice);
        // As if the day kept were 30.12.2027 and the year were closed since then: Kasmin never books into a closed period.
        Payment::query()->whereKey($payment->id)->update(['move_due_on' => '2027-12-30']);
        $this->travelTo(Carbon::parse('2028-01-10 09:00'));
        app(Closing::class)->close(Period::query()->where('name', '2027')->firstOrFail());
        $this->travelTo(Carbon::parse('2028-01-12 10:00'));
        app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        $this->assertSame('2028-01-12', JournalEntry::query()->where('kind', 'credit')->sole()->date->toDateString());
        $this->assertSame([0, 0], [$this->balance('receivables'), $this->balance('suspense')]);
        $this->assertNull($payment->refresh()->move_due_on);
        $this->assertBalanced();
    }

    /**
     * Review 0.42 (F3): only a change keeps its day. A move that waited before the update to 0.42 (no day kept) is not given
     * the day of a nightly run that could not book it either: it is booked on the day the period is created, as documented.
     */
    public function test_a_run_without_a_change_keeps_no_day(): void
    {
        $invoice = $this->invoice();
        $payment = $this->unclear();
        $this->travelTo(Carbon::parse('2028-01-05 09:00'));
        app(Payments::class)->assign($payment, $invoice);
        Payment::query()->whereKey($payment->id)->update(['move_due_on' => null]); // as if it had waited since before 0.42

        $this->travelTo(Carbon::parse('2028-01-08 02:00'));
        app(DocumentBookings::class)->backfill();
        $this->assertNull(Payment::query()->find($payment->id)?->move_due_on, 'the nightly run keeps no day');

        $this->travelTo(Carbon::parse('2028-01-12 10:00'));
        app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        $this->assertSame('2028-01-12', JournalEntry::query()->where('kind', 'credit')->sole()->date->toDateString());
        $this->assertSame([0, 0], [$this->balance('receivables'), $this->balance('suspense')]);
        $this->assertBalanced();
    }

    public function test_the_api_shows_the_day_a_move_waits_with(): void
    {
        $invoice = $this->invoice();
        $payment = $this->unclear();
        $this->travelTo(Carbon::parse('2028-01-05 09:00'));
        app(Payments::class)->assign($payment, $invoice);
        $person = Person::factory()->create(['locale' => 'en', 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $plain = ApiToken::issue(self::loginAddress($person->id, 'owner@example.org'), 'test', ['finance:read'])['plain'];
        $rows = collect((array) $this->withToken($plain)->getJson('/api/v1/payments')->assertOk()->json('data'));
        $this->assertSame('2028-01-05', $rows->firstWhere('id', $payment->id)['move_due_on'] ?? null);
    }
}

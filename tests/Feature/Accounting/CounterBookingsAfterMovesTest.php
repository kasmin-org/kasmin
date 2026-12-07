<?php

namespace Tests\Feature\Accounting;

use App\Filament\Resources\ExpenseClaims\ExpenseClaimResource;
use App\Filament\Resources\ExpenseClaims\Pages\ManageExpenseClaims;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\ExpenseClaim;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\Closing;
use App\Support\Accounting\CostCenterMoves;
use App\Support\Accounting\Deferrals;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Periods;
use App\Support\Accounting\SeriesCostCenter;
use App\Support\Accounting\SupplierInvoices;
use App\Support\Finance\Invoices;
use App\Support\Finance\Organisations;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as Events;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Package 15: every counter-booking follows the moves of the series (94A) – a reversed typed booking, a credit note, a cancelled
 * supplier invoice, a cancelled approval, a donation – so each cost centre ends at zero; and a booking that reads the cost
 * centre of a series locks the series first (95A). The numbers are those of docs/admin/accounting.md ("Counter-bookings after
 * a series changed its cost centre").
 */
class CounterBookingsAfterMovesTest extends TestCase
{
    use RefreshDatabase;

    private CostCenter $a;

    private CostCenter $b;

    private CostCenter $c;

    private EventSeries $series;

    private Event $camp;

    private Person $toni;

    private Person $bo;

    private Person $alex;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-07-15 10:00');
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('organisation_name', 'Example camp');
        Settings::set('organisation_iban', 'AT611904300234573201');
        Settings::set('use_cost_centers', '1');
        $this->withoutMiddleware(AuthenticateSession::class);
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        [$this->a, $this->b, $this->c] = array_map(fn (string $n) => CostCenter::query()->create(['name' => $n, 'carries' => true]), ['Camp A', 'Camp B', 'Camp C']);
        Period::query()->each(fn (Period $p) => $p->costCenters()->syncWithoutDetaching([$this->a->id, $this->b->id, $this->c->id]));
        $this->series = EventSeries::query()->create(['name' => 'Camp', 'cost_center_id' => $this->a->id]);
        $this->camp = Event::query()->create(['title' => 'Camp 2027', 'starts_at' => '2027-07-03 10:00', 'ends_at' => '2027-07-10 16:00', 'event_series_id' => $this->series->id]);
        $this->toni = $this->user('treasurer', 'Toni');
        $this->bo = $this->user('board', 'Bo');
        $this->alex = $this->user('administrator', 'Alex'); // tokens are for administrators
        Settings::set('ai_processing', 'non_confidential');
    }

    private function user(string $role, string $first): Person
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Example', 'locale' => 'en', 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return self::loginAddress($person->id, strtolower($first).'@example.org');
    }

    private function account(string $name): Account
    {
        return Account::query()->where('name', $name)->firstOrFail();
    }

    private function move(CostCenter $to): void
    {
        app(SeriesCostCenter::class)->assign($this->series->refresh(), $to, true, $this->bo);
    }

    /**
     * What each of A, B and C has on the account (a deposit on its deferral account counts for its real account, unless
     * $result), without the year-end: debit minus credit.
     *
     * @return list<int>
     */
    private function on(Account $account, ?string $from = null, ?string $to = null, bool $result = false): array
    {
        return array_map(function (CostCenter $center) use ($account, $from, $to, $result): int {
            $lines = DB::table('journal_lines')->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
                ->whereNotIn('journal_entries.kind', ['closing', 'allocation'])->where('journal_lines.cost_center_id', $center->id)
                ->where(fn (Builder $q) => $q->where('journal_lines.account_id', $account->id)->unless($result, fn (Builder $q) => $q->orWhere('journal_lines.deferred_account_id', $account->id)))
                ->when($from !== null, fn ($q) => $q->whereDate('journal_entries.date', '>=', $from))->when($to !== null, fn ($q) => $q->whereDate('journal_entries.date', '<=', $to));

            return (int) (clone $lines)->sum('journal_lines.debit_cents') - (int) (clone $lines)->sum('journal_lines.credit_cents');
        }, [$this->a, $this->b, $this->c]);
    }

    private function typed(string $date, int $cents, ?Event $event = null): JournalEntry
    {
        return app(Journal::class)->post(['date' => $date, 'text' => 'Craft material'], [
            ['account' => $this->account('Material'), 'debit' => $cents, 'event' => $event ?? $this->camp->fresh()], ['account' => 'cash', 'credit' => $cents]]);
    }

    private function invoice(int $cents, Event $event, CostCenter $center): Invoice
    {
        $draft = app(Invoices::class)->single(Person::factory()->create(), [['description' => 'Camp fee', 'amount_cents' => $cents,
            'revenue_account_id' => Account::system('event_income')->id, 'cost_center_id' => $center->id]]);
        $draft->update(['event_id' => $event->id]);

        return app(Invoices::class)->issue($draft);
    }

    public function test_a_typed_booking_reversed_after_its_series_moved_is_taken_back_on_the_new_cost_centre(): void
    {
        // The example of the documentation: 120.00 of craft material typed in on "Camp A" (the cost centre of the series); the
        // series changes to "Camp B" (73B) and moves the 120.00. The reversal (over REST, as the MCP tool reverse_booking) takes
        // them back on B: before package 15 it went onto A – A -120.00, B 120.00.
        $entry = $this->typed('2027-07-12', 12000);
        $material = $this->account('Material');
        $this->move($this->b);
        $this->assertSame([0, 12000, 0], $this->on($material));

        $token = ApiToken::issue($this->alex, 'finance', ['finance:read', 'finance:write'])['plain'];
        $this->withToken($token)->postJson("/api/v1/accounting/bookings/{$entry->id}/reverse")->assertCreated();
        $this->assertSame([0, 0, 0], $this->on($material));
        $reversal = JournalEntry::query()->where('reverses_id', $entry->id)->sole();
        $this->assertSame($this->b->id, $reversal->lines()->where('account_id', $material->id)->value('cost_center_id'));
        $this->assertSame('2027-07-12', $reversal->date->toDateString(), 'on the day of the booking: its period is open');
    }

    public function test_a_credit_note_after_two_moves_takes_the_income_back_where_it_is_now(): void
    {
        // An invoice of 300.00 for the camp on A; the series moves A → B → C. The credit note takes the income back on C.
        $invoice = $this->invoice(30000, $this->camp, $this->a);
        $income = Account::system('event_income');
        $this->move($this->b);
        $this->move($this->c);
        $this->assertSame([0, 0, -30000], $this->on($income));

        app(Invoices::class)->cancel($invoice, 'Registered twice');
        $this->assertSame([0, 0, 0], $this->on($income));
        $credit = JournalEntry::query()->where('kind', 'credit_note')->sole();
        $this->assertSame($this->c->id, $credit->lines()->where('account_id', $income->id)->value('cost_center_id'));
    }

    public function test_a_credit_note_of_a_deposit_follows_the_moves_of_the_deferral_and_of_the_result(): void
    {
        // The camp of 2028 is invoiced in 2027: deferred income on A. The series moves A → B in 2027 (the deposit moves along on
        // Deferred income); the first invoice is cancelled at once. The second one goes into the result of 2028 when the camp
        // begins (still B), the series then moves B → C in 2028, and only then is it cancelled – nothing stays anywhere.
        $camp = Event::query()->create(['title' => 'Camp 2028', 'starts_at' => '2028-07-03 10:00', 'ends_at' => '2028-07-10 16:00', 'event_series_id' => $this->series->id]);
        $income = Account::system('event_income');
        $first = $this->invoice(30000, $camp, $this->a);
        $second = $this->invoice(20000, $camp, $this->a);
        $this->assertSame([-50000, 0, 0], $this->on($income));
        $this->assertSame(2, DB::table('journal_lines')->where('deferred_account_id', $income->id)->count(), 'deposits: on Deferred income');
        $this->move($this->b);
        $this->assertSame([0, -50000, 0], $this->on($income));

        app(Invoices::class)->cancel($first, 'Wrong camp');
        $this->assertSame([0, -20000, 0], $this->on($income));

        $this->travelTo('2028-07-04 10:00');
        app(Deferrals::class)->run();
        $this->assertSame([0, -20000, 0], $this->on($income, '2028-01-01', '2028-12-31', true), 'in the result of 2028 on B');
        $this->move($this->c);
        $this->assertSame([0, 0, -20000], $this->on($income, '2028-01-01', '2028-12-31', true));

        app(Invoices::class)->cancel($second, 'Cancelled by the payer');
        $this->assertSame([0, 0, 0], $this->on($income));
        $this->assertSame([0, 0, 0], $this->on($income, '2028-01-01', '2028-12-31', true));
    }

    public function test_a_reversal_in_a_later_period_follows_a_move_before_the_closing_and_not_one_after_it(): void
    {
        // 2027: 100.00 typed in on A; the series moves A → B (in 2027); 50.00 typed in on B. 2027 is closed. In 2028 the series
        // moves B → C – the lines of the closed year stay on B. Reversed in 2028 (today: 2027 is closed), both go onto B.
        $first = $this->typed('2027-07-10', 10000);
        $this->move($this->b);
        $second = $this->typed('2027-07-12', 5000);
        $material = $this->account('Material');
        $this->travelTo('2028-01-10 10:00');
        app(Closing::class)->close(Period::query()->where('name', '2027')->firstOrFail());
        $this->move($this->c);
        $this->assertSame([0, 15000, 0], $this->on($material, '2027-01-01', '2027-12-31'), 'the closed year keeps its result');

        foreach ([$first, $second] as $entry) {
            $reversal = app(Journal::class)->reverse($entry->refresh());
            $this->assertSame('2028-01-10', $reversal->date->toDateString());
            $this->assertSame($this->b->id, $reversal->lines()->where('account_id', $material->id)->value('cost_center_id'));
        }
        $this->assertSame([0, -15000, 0], $this->on($material, '2028-01-01', '2028-12-31'));
        $this->assertSame([0, 0, 0], $this->on($material));
    }

    public function test_a_cancelled_supplier_invoice_credits_the_cost_centre_its_expense_is_on_now(): void
    {
        $lodge = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Hillside Lodge']);
        $material = $this->account('Material');
        $invoice = app(SupplierInvoices::class)->enter($lodge, ['number' => 'L-17', 'issued_on' => '2027-07-08', 'amount_cents' => 45000,
            'account_id' => $material->id, 'event_id' => $this->camp->id, 'text' => 'Tents']);
        $this->assertSame([45000, 0, 0], $this->on($material));
        $this->move($this->b);

        app(SupplierInvoices::class)->cancel($invoice->refresh(), '2027-07-15', 'Credit note of the supplier');
        $this->assertSame([0, 0, 0], $this->on($material));
    }

    public function test_a_donation_after_a_move_goes_onto_the_cost_centre_of_the_expense(): void
    {
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Kale', 'locale' => 'en', 'birth_date' => '1990-01-01']);
        $claims = app(ExpenseClaims::class);
        $material = $this->account('Material');
        $claim = $claims->submit($kim, ['date' => '2027-07-02', 'amount_cents' => 6170, 'purpose' => 'Craft material', 'event_id' => $this->camp->id, 'account_id' => $material->id], $this->toni);
        $claims->approve($claim, $this->bo);
        $this->move($this->b);

        $claims->donate($claim->refresh(), $this->bo);
        $donations = Account::system('donations');
        $this->assertSame([0, 6170, 0], $this->on($material));
        $this->assertSame([0, -6170, 0], $this->on($donations), 'the donation offsets the expense on B');
    }

    public function test_a_claim_entered_before_its_series_changed_is_approved_on_the_new_cost_centre(): void
    {
        // 95A: Kim's claim was entered while the series booked on A (the claim remembers A); the series changes to B before the
        // approval. Approved without a cost centre (the form proposes B, REST and MCP leave it out), it books on B; a cost
        // centre chosen by hand is booked as chosen.
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Kale', 'locale' => 'en', 'birth_date' => '1990-01-01']);
        $claims = app(ExpenseClaims::class);
        $material = $this->account('Material');
        $submit = fn (int $cents) => $claims->submit($kim, ['date' => '2027-07-02', 'amount_cents' => $cents, 'purpose' => 'Craft material', 'event_id' => $this->camp->id, 'account_id' => $material->id], $this->toni);
        [$first, $second, $third] = [$submit(6170), $submit(2000), $submit(1000)];
        $this->assertSame($this->a->id, $first->cost_center_id);
        $this->move($this->b);

        $this->actingAs($this->bo)->withSession(['two_factor_passed' => true]);
        Livewire::test(ManageExpenseClaims::class)->removeTableFilters()->mountTableAction('approve', $first)
            ->assertTableActionDataSet(['cost_center_id' => $this->b->id, 'cost_center_proposed' => $this->b->id]);
        $this->assertNull(ExpenseClaimResource::chosenCostCenter(['cost_center_id' => $this->b->id, 'cost_center_proposed' => $this->b->id]), 'as proposed: none chosen');
        $this->assertSame($this->a->id, ExpenseClaimResource::chosenCostCenter(['cost_center_id' => $this->a->id, 'cost_center_proposed' => $this->b->id]));
        $claims->approve($first, $this->bo);

        $token = ApiToken::issue($this->alex, 'decider', ['finance:read', 'finance:write', 'approvals:decide'])['plain'];
        $this->withToken($token)->postJson("/api/v1/expense-claims/{$second->id}/approve")->assertOk();
        $this->withToken($token)->postJson("/api/v1/expense-claims/{$third->id}/approve", ['cost_center' => $this->a->id])->assertOk();
        $this->assertSame([$this->b->id, $this->b->id, $this->a->id], array_map(fn (ExpenseClaim $c) => $c->refresh()->cost_center_id, [$first, $second, $third]));
        $this->assertSame([1000, 8170, 0], $this->on($material));
    }

    public function test_a_change_of_the_series_just_before_the_booking_is_seen(): void
    {
        // 95A: the series changes from A to B at the very moment the approval starts. The approval reads the cost centre only
        // inside its transaction, after the lock of the series – it books on B, and A keeps nothing (the move found no line).
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Kale', 'locale' => 'en', 'birth_date' => '1990-01-01']);
        $claims = app(ExpenseClaims::class);
        $material = $this->account('Material');
        $claim = $claims->submit($kim, ['date' => '2027-07-02', 'amount_cents' => 6170, 'purpose' => 'Craft material', 'event_id' => $this->camp->id, 'account_id' => $material->id], $this->toni);
        $changed = false;
        Events::listen(TransactionBeginning::class, function () use (&$changed) {
            if (! $changed) {
                $changed = true;
                $this->move($this->b);
            }
        });
        $claims->approve($claim, $this->bo);

        $this->assertTrue($changed);
        $this->assertSame([0, 6170, 0], $this->on($material));
    }

    public function test_bookings_lock_the_series_before_anything_else(): void
    {
        // 95A: the order of the locks of a change of the series (73B/76B, SeriesDeletion): the series first. An approval, taking
        // it back and a reversal read the series before the claim or the booking – two of them never wait for each other in a
        // circle. (SQLite has no row locks; the order of the queries shows the order of the locks on MariaDB/MySQL.)
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Kale', 'locale' => 'en', 'birth_date' => '1990-01-01']);
        $claims = app(ExpenseClaims::class);
        $claim = $claims->submit($kim, ['date' => '2027-07-02', 'amount_cents' => 6170, 'purpose' => 'Craft material', 'event_id' => $this->camp->id, 'account_id' => $this->account('Material')->id], $this->toni);
        $entry = $this->typed('2027-07-12', 12000);
        $order = function (callable $run, string $then): void {
            $log = [];
            DB::listen(function ($query) use (&$log) {
                $log[] = $query->sql;
            });
            Events::listen(TransactionBeginning::class, function () use (&$log) {
                if (DB::transactionLevel() === 2) { // 1 is the transaction of the test (RefreshDatabase)
                    $log[] = 'BEGIN';
                }
            });
            $run();
            $begin = array_search('BEGIN', array_reverse($log, true), true); // the transaction that books (the last one of the service)
            $this->assertIsInt($begin);
            $after = array_slice($log, $begin, null, true);
            $series = array_key_first(array_filter($after, fn (string $sql) => preg_match('/event_series(?!_id)/', $sql) === 1));
            $other = array_key_first(array_filter($after, fn (string $sql) => str_starts_with(strtolower($sql), 'select') && str_contains($sql, $then)));
            $this->assertNotNull($series, 'the series is locked');
            $this->assertNotNull($other);
            $this->assertLessThan($other, $series, 'the series before '.$then);
            Events::forget(TransactionBeginning::class);
        };
        $order(fn () => $claims->approve($claim, $this->bo), 'expense_claims');
        $order(fn () => $claims->cancelApproval($claim->refresh(), $this->bo), 'expense_claims');
        $order(fn () => app(Journal::class)->reverse($entry), 'journal_entries');
    }

    public function test_lock_series_reads_the_cost_centre_of_the_series_of_each_event(): void
    {
        $plain = Event::query()->create(['title' => 'Open day', 'starts_at' => '2027-07-20 10:00', 'ends_at' => '2027-07-20 16:00']);
        $other = EventSeries::query()->create(['name' => 'Workshops']);
        $workshop = Event::query()->create(['title' => 'Workshop', 'starts_at' => '2027-07-21 10:00', 'ends_at' => '2027-07-21 16:00', 'event_series_id' => $other->id]);
        $this->assertEquals([$this->camp->id => $this->a->id, $plain->id => null, $workshop->id => null], CostCenterMoves::lockSeries([$workshop->id, null, $this->camp->id, $plain->id]));
        $this->assertSame([], CostCenterMoves::lockSeries([null]));
    }

    public function test_a_line_without_a_move_and_one_of_the_opening_stay_where_they_are(): void
    {
        $entry = $this->typed('2027-07-12', 12000, Event::query()->create(['title' => 'Open day', 'starts_at' => '2027-07-20 10:00', 'ends_at' => '2027-07-20 16:00']));
        $line = $entry->lines->first(fn (JournalLine $l) => $l->cost_center_id !== null) ?? $this->fail('a line with a cost centre');
        $this->move($this->b); // another event: nothing of this one moves
        $this->assertSame($line->cost_center_id, CostCenterMoves::now($line, $entry));
        $entry->forceFill(['kind' => 'opening']);
        $this->assertSame($line->cost_center_id, CostCenterMoves::now($line, $entry));
    }

    public function test_review_066_the_row_of_the_numbering_is_inserted_only_while_it_is_missing(): void
    {
        // Review of package 15: an INSERT IGNORE of the row that exists took a shared lock on it (InnoDB) before the lock for
        // update – two bookings at once deadlocked. It is inserted only by the first booking of an installation.
        $inserts = function (callable $book): int {
            $log = [];
            DB::listen(function ($query) use (&$log) {
                $log[] = strtolower($query->sql);
            });
            $book();

            return count(array_filter($log, fn (string $sql) => str_starts_with($sql, 'insert') && str_contains($sql, 'system_meta')));
        };
        DB::table('system_meta')->where('key', 'journal_last_number')->delete();
        $this->assertSame(1, $inserts(fn () => $this->typed('2027-07-12', 100)));
        $this->assertSame(0, $inserts(fn () => $this->typed('2027-07-13', 200)));
        $this->assertSame(2, Journal::lockNumbering());
    }
}

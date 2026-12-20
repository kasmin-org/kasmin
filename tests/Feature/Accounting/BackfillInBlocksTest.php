<?php

namespace Tests\Feature\Accounting;

use App\Filament\Pages\AccountingReportsPage;
use App\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Filament\Resources\Periods\Pages\ManagePeriods;
use App\Filament\Resources\Periods\PeriodResource;
use App\Livewire\BackfillProgress;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\OpeningItem;
use App\Models\Payment;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Models\SupplierInvoice;
use App\Models\SystemNotification;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Backfill;
use App\Support\Accounting\Closing;
use App\Support\Accounting\Periods;
use App\Support\Accounting\SupplierInvoices;
use App\Support\Finance\Invoices;
use App\Support\Finance\Organisations;
use App\Support\Finance\Payments;
use App\Support\Install\Defaults;
use App\Support\Settings;
use App\Support\System\TimeBudget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * The bookings of documents that exist already are made in blocks (Backfill): the first period of an organisation with a
 * few hundred invoices and payments took longer than the 30 seconds of a web hoster. In these tests the time of every
 * block is used up at once, so a block books exactly one document.
 */
class BackfillInBlocksTest extends TestCase
{
    use RefreshDatabase;

    private const string STATE = 'accounting_backfill';

    /** While true a line of a booking cannot be written (as if the database failed there). */
    private bool $broken = false;

    private Person $admin;

    private Person $payer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('use_accounting', '1');
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'owner@example.org');
        $this->payer = Person::factory()->create(['first_name' => 'Pat', 'last_name' => 'Payer']);
        Backfill::$firstSeconds = 0.0; // the request that asks for the bookings: one unit, as every block here
        TimeBudget::$seconds = 0.0;
    }

    protected function tearDown(): void
    {
        TimeBudget::$seconds = null;
        Backfill::$firstSeconds = null;
        parent::tearDown();
    }

    private function invoice(string $day, int $cents): Invoice
    {
        $this->travelTo(Carbon::parse($day.' 10:00'));
        $invoice = app(Invoices::class)->issue(app(Invoices::class)->single($this->payer, [['description' => 'Fee of '.$day, 'amount_cents' => $cents,
            'revenue_account_id' => Account::system('other_income')->id]]));
        $this->travelTo(Carbon::parse('2027-03-01 10:00'));

        return $invoice;
    }

    /**
     * Invoices of January and February 2027, three days apart; every second one is paid two days later. Nothing is booked:
     * there is no period yet.
     *
     * @return list<Invoice>
     */
    private function documents(int $count = 6): array
    {
        $invoices = [];
        foreach (range(1, $count) as $i) {
            $day = Carbon::parse('2027-01-10')->addDays($i * 3);
            $invoices[] = $invoice = $this->invoice($day->toDateString(), 1000 * $i);
            if ($i % 2 === 0) {
                app(Payments::class)->record($invoice, 1000 * $i, $day->copy()->addDays(2));
            }
        }
        $this->assertSame(0, JournalEntry::query()->count());

        return $invoices;
    }

    private function year(string $from = '2027-01-01', string $to = '2027-12-31'): Period
    {
        return app(Periods::class)->create('2027', $from, $to);
    }

    /** Blocks until the run is done; returns how many it took. */
    private function finish(): int
    {
        $backfill = app(Backfill::class);
        $blocks = 0;
        for (; $backfill->pending(); $blocks++) {
            $this->assertLessThan(200, $blocks, 'the run never ends');
            $backfill->work(new TimeBudget);
        }

        return $blocks;
    }

    /** @return array{pending: bool, done: int, total: int, made: int, failed: int, failures: list<string>} */
    private function state(): array
    {
        $status = app(Backfill::class)->status();
        $this->assertNotNull($status);

        return $status;
    }

    /** Every booking has lines, debit equals credit, and the numbers run from 1 without a gap. */
    private function assertBooksAreWhole(): void
    {
        $entries = JournalEntry::query()->with('lines')->orderBy('number')->get();
        $this->assertSame($entries->isEmpty() ? [] : range(1, $entries->count()), $entries->pluck('number')->all(), 'numbers without a gap');
        foreach ($entries as $entry) {
            $this->assertGreaterThanOrEqual(2, $entry->lines->count(), 'booking '.$entry->number.' has its lines');
            $this->assertSame($entry->lines->sum('debit_cents'), $entry->lines->sum('credit_cents'), 'booking '.$entry->number.' is balanced');
        }
        $this->assertSame(0, JournalLine::query()->whereNotIn('journal_entry_id', JournalEntry::query()->select('id'))->count(), 'no line without its booking');
    }

    /**
     * How often each document is booked.
     *
     * @return array<string, int>
     */
    private function timesBooked(): array
    {
        $times = [];
        foreach (JournalEntry::query()->whereNotNull('source_type')->get() as $entry) {
            $key = $entry->kind.' '.$entry->source_type.' '.$entry->source_id;
            $times[$key] = ($times[$key] ?? 0) + 1;
        }

        return $times;
    }

    /**
     * The journal as it reads, without the ids of the rows.
     *
     * @return list<string>
     */
    private function journal(): array
    {
        $accounts = Account::query()->get()->mapWithKeys(fn (Account $account): array => [$account->id => $account->name])->all();

        return array_values(JournalEntry::query()->with('lines')->orderBy('number')->get()->map(fn (JournalEntry $e) => $e->number.' '.$e->date->toDateString().' '.$e->kind.' '.$e->text.' ['.$e->receipt.'] '
            .$e->lines->map(fn (JournalLine $l) => $accounts[$l->account_id].' '.$l->debit_cents.'/'.$l->credit_cents.' p'.$l->person_id.' s'.$l->supplier_id.' c'.$l->cost_center_id)->implode(' | '))->all());
    }

    public function test_a_new_period_answers_at_once_and_the_documents_are_booked_block_by_block(): void
    {
        $this->documents(6);
        $this->year();
        // The request that created the period booked no document yet: it only made the opening (nothing was open before 2027).
        $status = $this->state();
        $this->assertTrue($status['pending']);
        $this->assertSame([0, 9], [$status['done'], $status['total']], 'six invoices and three payments wait');
        $this->assertSame(0, JournalEntry::query()->count());

        $backfill = app(Backfill::class);
        foreach (range(1, 9) as $done) {
            $status = $backfill->work(new TimeBudget);
            $this->assertSame([true, $done, 9], [$status['pending'], $status['done'], $status['total']], 'one document per block');
            $this->assertSame($done, JournalEntry::query()->count());
        }
        $status = $backfill->work(new TimeBudget); // the steps without documents (refunds, supplier invoices, bank lines, deferrals)
        $this->assertSame(['pending' => false, 'done' => 9, 'total' => 9, 'made' => 9, 'failed' => 0, 'failures' => []], $status);
        $this->assertSame(6, JournalEntry::query()->where('kind', 'invoice')->count());
        $this->assertSame(3, JournalEntry::query()->where('kind', 'payment')->count());
        $this->assertSame([1], array_values(array_unique($this->timesBooked())), 'every document once');
        $this->assertBooksAreWhole();
        // Nothing is left to do: another run finds every document booked.
        $this->assertSame(0, $backfill->start()['made']);
        $this->finish();
        $this->assertSame(9, JournalEntry::query()->count());
    }

    public function test_a_small_organisation_is_booked_in_the_request_that_creates_the_period(): void
    {
        Backfill::$firstSeconds = null; // as in production: two seconds
        TimeBudget::$seconds = null;
        $this->documents(4);
        $this->year();
        $this->assertFalse(app(Backfill::class)->pending());
        $this->assertSame(6, JournalEntry::query()->count());
    }

    public function test_a_block_books_as_many_documents_as_fit_into_its_time(): void
    {
        $this->documents(10);
        $this->year();
        JournalEntry::created(fn () => usleep(60_000)); // a booking takes its time
        $status = app(Backfill::class)->work(new TimeBudget(0.15));
        $this->assertTrue($status['pending'], 'fifteen documents of 60 ms do not fit into 150 ms');
        $this->assertGreaterThanOrEqual(1, $status['done'], 'one document at least');
        $this->assertLessThan(15, $status['done']);
        $this->assertSame($status['done'], JournalEntry::query()->count());
    }

    public function test_blocks_book_the_same_in_the_same_order_as_one_run(): void
    {
        // From before the start: an open invoice and one paid within the first period (they are the opening).
        $this->invoice('2026-12-10', 5000);
        $old = $this->invoice('2026-12-12', 7000);
        app(Payments::class)->record($old, 7000, Carbon::parse('2027-01-05'));
        $invoices = $this->documents(6);
        $this->travelTo(Carbon::parse('2027-02-20 10:00'));
        app(Invoices::class)->cancel($invoices[2], 'A mistake'); // a credit note
        app(Invoices::class)->cancel($invoices[3], 'Paid by mistake'); // its payment becomes a credit
        $supplier = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Example bakery', 'address' => "Main road 1\n1234 Hilltown"]);
        // A supplier invoice that waits for its period (entered while the first period began later, in the real program).
        SupplierInvoice::query()->forceCreate(['supplier_id' => $supplier->id, 'number' => 'B-1', 'issued_on' => '2027-02-10', 'due_on' => '2027-02-24', 'amount_cents' => 4200,
            'text' => 'Bread', 'account_id' => SupplierInvoices::accounts()->firstOrFail()->id, 'status' => 'open']);
        $this->travelTo(Carbon::parse('2027-03-01 10:00'));

        // One run: everything in the request that creates the period.
        Backfill::$firstSeconds = 3600.0;
        TimeBudget::$seconds = null;
        $this->year();
        $this->assertFalse(app(Backfill::class)->pending());
        $atOnce = $this->journal();
        $this->assertGreaterThan(12, count($atOnce));
        $this->assertBooksAreWhole();

        // The same documents with no booking again, then block by block.
        JournalLine::query()->delete();
        JournalEntry::query()->delete();
        OpeningItem::query()->delete();
        DB::table('system_meta')->whereIn('key', ['accounting_opening_on', 'journal_last_number', self::STATE])->delete();
        Backfill::$firstSeconds = 0.0;
        TimeBudget::$seconds = 0.0;
        app(Backfill::class)->start(restart: true);
        $this->assertGreaterThan(12, $this->finish());

        $this->assertSame($atOnce, $this->journal());
        $this->assertBooksAreWhole();
    }

    public function test_a_document_that_cannot_be_booked_is_named_and_the_others_are_booked(): void
    {
        $invoices = $this->documents(4);
        $late = $this->invoice('2027-07-10', 3300); // after the end of the period
        $this->year('2027-01-01', '2027-06-30');
        $this->finish();

        $status = $this->state();
        $this->assertSame([false, 1], [$status['pending'], $status['failed']]);
        $this->assertStringContainsString((string) $late->number, $status['failures'][0]);
        $this->assertStringContainsString((string) app(Periods::class)->refusal('2027-07-10'), $status['failures'][0], 'with the reason: the day is after the last period');
        $this->assertSame(6, $status['made']);
        foreach ($invoices as $invoice) {
            $this->assertSame(1, JournalEntry::query()->where('kind', 'invoice')->where('source_id', $invoice->id)->count());
        }
        $this->assertSame(0, JournalEntry::query()->where('source_id', $late->id)->where('kind', 'invoice')->count());
        $this->assertNotNull(SystemNotification::query()->where('key', 'accounting_booking')->whereNull('resolved_at')->first(), 'the administrators are told');
        // The page of the periods shows what could not be booked, also to who was not there when the run ended.
        $this->actingAs($this->admin);
        Livewire::test(BackfillProgress::class, ['details' => true])->assertSee('One document could not be booked')->assertSee((string) $late->number);
        Livewire::test(BackfillProgress::class)->assertDontSee('could not be booked');

        // The period covers the day now: the run asked for by the change books it, and nothing is left to report.
        app(Periods::class)->move(Period::query()->firstOrFail(), '2027-01-01', '2027-12-31');
        $this->finish();
        $this->assertSame(1, JournalEntry::query()->where('source_id', $late->id)->where('kind', 'invoice')->count());
        $this->assertSame(0, $this->state()['failed']);
        $this->assertNull(SystemNotification::query()->where('key', 'accounting_booking')->whereNull('resolved_at')->first());
        $this->assertBooksAreWhole();
    }

    public function test_a_booking_that_breaks_in_the_middle_leaves_nothing_behind_and_is_made_by_a_later_run(): void
    {
        $invoices = $this->documents(4);
        $this->broken = true;
        // The second line of the booking of the third invoice cannot be written (as if the database failed there).
        JournalLine::creating(function (JournalLine $line) use ($invoices): void {
            $entry = JournalEntry::query()->find($line->journal_entry_id);
            if ($this->broken && $entry?->kind === 'invoice' && (int) $entry->source_id === $invoices[2]->id && $entry->lines()->count() === 1) {
                throw new RuntimeException('The database is gone.');
            }
        });
        $this->year();
        $this->finish();

        $this->assertSame(0, JournalEntry::query()->where('kind', 'invoice')->where('source_id', $invoices[2]->id)->count(), 'not half a booking');
        $this->assertBooksAreWhole();
        $this->assertSame(5, JournalEntry::query()->count(), 'the three other invoices and the two payments');
        $status = $this->state();
        $this->assertSame(1, $status['failed']);
        $this->assertStringContainsString((string) $invoices[2]->number, $status['failures'][0]);

        $this->broken = false;
        app(Backfill::class)->start();
        $this->finish();
        $this->assertSame(1, JournalEntry::query()->where('kind', 'invoice')->where('source_id', $invoices[2]->id)->count());
        $this->assertSame([1], array_values(array_unique($this->timesBooked())));
        $this->assertSame(0, $this->state()['failed']);
        $this->assertBooksAreWhole();
    }

    public function test_a_block_that_was_stopped_before_it_noted_its_place_is_made_up_without_booking_twice(): void
    {
        $this->documents(6);
        $this->year();
        $backfill = app(Backfill::class);
        $backfill->work(new TimeBudget);
        $before = DB::table('system_meta')->where('key', self::STATE)->value('value');
        $backfill->work(new TimeBudget);
        $backfill->work(new TimeBudget);
        $this->assertSame(3, JournalEntry::query()->count());
        // The hoster stopped the request after the bookings and before the note: the run still stands where it stood.
        DB::table('system_meta')->where('key', self::STATE)->update(['value' => $before]);
        $this->assertSame(1, $this->state()['done']);

        $this->finish();
        $this->assertSame(9, JournalEntry::query()->count());
        $this->assertSame([1], array_values(array_unique($this->timesBooked())));
        $this->assertSame([9, 9], [$this->state()['done'], $this->state()['total']]);
        $this->assertBooksAreWhole();
    }

    public function test_while_one_block_works_another_request_only_answers_with_the_progress(): void
    {
        $this->documents(4);
        $this->year();
        $lock = Cache::lock('accounting-backfill', 120);
        $this->assertTrue($lock->get(), 'a block is at work (or was stopped by the hoster)');
        $status = app(Backfill::class)->work(new TimeBudget);
        $this->assertSame([true, 0], [$status['pending'], $status['done']]);
        $this->assertSame(0, JournalEntry::query()->count());
        Artisan::call('kasmin:continue');
        $this->assertSame(0, JournalEntry::query()->count(), 'the cron job waits as well');

        // The lock of a block that was stopped ends by itself: the run goes on.
        $this->travel(121)->seconds();
        $this->assertSame(1, app(Backfill::class)->work(new TimeBudget)['done']);
        $this->finish();
        $this->assertSame(6, JournalEntry::query()->count());
    }

    public function test_two_blocks_at_the_same_time_book_every_document_once(): void
    {
        $this->documents(6);
        $this->year();
        TimeBudget::$seconds = null;
        // While the first block books its first document, its lock has run out and a second one (the cron job) starts on the
        // same document; the first then goes on to the end.
        $second = false;
        JournalEntry::created(function () use (&$second): void {
            if (! $second) {
                $second = true;
                Cache::lock('accounting-backfill')->forceRelease();
                app(Backfill::class)->work(new TimeBudget(0.0));
            }
        });
        app(Backfill::class)->work(new TimeBudget(30.0));
        $this->assertTrue($second);
        $this->assertSame(9, JournalEntry::query()->count());
        $this->assertSame([1], array_values(array_unique($this->timesBooked())));
        // The note of the block that came first counts; the next one finds the rest booked and ends the run.
        $this->assertTrue(app(Backfill::class)->pending());
        $this->finish();
        $this->assertSame(9, JournalEntry::query()->count());
        $this->assertSame([9, 9], [$this->state()['done'], $this->state()['total']]);
        $this->assertBooksAreWhole();
    }

    public function test_the_cron_job_goes_on_when_nobody_is_on_a_page(): void
    {
        $this->documents(4);
        $this->year();
        Artisan::call('kasmin:continue');
        $this->assertSame(1, $this->state()['done']);
        $this->assertStringContainsString('documents booked 1 of 6', Artisan::output());
        // The nightly task inside a call of the cron job keeps to the time of the call …
        TimeBudget::until(microtime(true) + 60, fn () => Artisan::call('kasmin:book-documents'));
        $this->assertStringContainsString('2 of 6 documents booked so far', Artisan::output());
        $this->assertTrue(app(Backfill::class)->pending());
        // … and on the command line it books to the end.
        $this->assertSame(0, Artisan::call('kasmin:book-documents'));
        $this->assertStringContainsString('6 bookings made.', Artisan::output());
        $this->assertFalse(app(Backfill::class)->pending());
        $this->assertSame(6, JournalEntry::query()->count());
        Artisan::call('kasmin:continue');
        $this->assertStringNotContainsString('documents booked', Artisan::output());
    }

    public function test_no_period_is_closed_and_the_pages_say_so_while_documents_are_still_being_booked(): void
    {
        $this->documents(4);
        $period = $this->year();
        app(Backfill::class)->work(new TimeBudget);
        $closing = app(Closing::class);
        $refusal = (string) __('accounting.backfill.no_closing', ['done' => 1, 'total' => 6]);
        $this->assertContains($refusal, $closing->preview($period)['errors']);
        try {
            $closing->close($period);
            $this->fail('closed while documents were still being booked');
        } catch (AccountingException $e) {
            $this->assertStringContainsString($refusal, $e->getMessage());
        }
        $this->assertFalse($period->refresh()->isClosed());
        $token = ApiToken::issue($this->admin, 'test', ['finance:read', 'finance:write'])['plain'];
        $this->withToken($token)->postJson('/api/v1/accounting/periods/'.$period->id.'/close')->assertStatus(422);
        $this->assertFalse($period->refresh()->isClosed());

        // Journal, reports and the periods say that the books are incomplete, with the progress.
        $this->actingAs($this->admin);
        foreach ([AccountingReportsPage::getUrl(), JournalEntryResource::getUrl(), PeriodResource::getUrl()] as $url) {
            $this->get($url)->assertOk()->assertSee('1 of 6 documents booked')->assertSee('incomplete');
        }
        // The band books the next block when the page asks, and says when everything is booked.
        $band = Livewire::test(BackfillProgress::class)->assertSee('1 of 6 documents booked')->call('tick')->assertSee('2 of 6 documents booked');
        $this->finish();
        $band->call('tick')->assertSee('All documents are booked.')->assertDontSee('of 6 documents booked');
        Livewire::test(BackfillProgress::class)->assertDontSee('All documents are booked.'); // a page opened afterwards shows nothing

        $this->assertSame([], $closing->preview($period->refresh())['errors']);
        $closing->close($period);
        $this->assertTrue($period->refresh()->isClosed());
    }

    public function test_the_accounting_switched_off_meanwhile_ends_the_run(): void
    {
        $this->documents(4);
        $this->year();
        $this->assertTrue(app(Backfill::class)->pending());
        Settings::set('use_accounting', '0'); // nothing is booked yet, so this is allowed
        $status = app(Backfill::class)->work(new TimeBudget);
        $this->assertFalse($status['pending']);
        $this->assertSame(0, JournalEntry::query()->count());
        $this->assertNull(SystemNotification::query()->where('key', 'accounting_booking')->whereNull('resolved_at')->first());

        // Switched on again, the documents of the period are booked as after a new period.
        Accounting::set(true, 'test');
        $this->finish();
        $this->assertSame(6, JournalEntry::query()->count());
    }

    public function test_a_period_closed_meanwhile_gets_no_booking_and_the_run_ends_with_the_reason(): void
    {
        $this->documents(6);
        $period = $this->year();
        $backfill = app(Backfill::class);
        $backfill->work(new TimeBudget);
        $backfill->work(new TimeBudget);
        $this->assertSame(2, JournalEntry::query()->count());
        // Closed behind the back of the run (the pages refuse it while a run is open).
        $period->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        $this->finish();

        $this->assertSame(2, JournalEntry::query()->count(), 'nothing is booked into a closed period');
        $status = $this->state();
        $this->assertSame([false, 7], [$status['pending'], $status['failed']]);
        $this->assertStringContainsString('closed', $status['failures'][0]);
        $this->assertBooksAreWhole();

        // Reopened, what waited is booked by the run the reopening asks for.
        app(Periods::class)->reopen($period->refresh(), 'Documents were missing');
        $this->finish();
        $this->assertSame(9, JournalEntry::query()->count());
        $this->assertSame([1], array_values(array_unique($this->timesBooked())));
        $this->assertSame(0, $this->state()['failed']);
        $this->assertBooksAreWhole();
    }

    public function test_a_run_asked_for_anew_starts_from_the_beginning_and_one_asked_for_again_goes_on(): void
    {
        $this->documents(6);
        $late = $this->invoice('2028-01-05', 900);
        $this->year();
        $backfill = app(Backfill::class);
        $backfill->work(new TimeBudget);
        $backfill->work(new TimeBudget);
        // "Book missing documents" and REST while the run is open: it goes on where it stands.
        $this->assertSame(3, $backfill->start()['done']);
        // The next period covers more days: from the beginning, and what was booked stays counted.
        app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        $status = $this->state();
        $this->assertSame([true, 0, 10, 3], [$status['pending'], $status['done'], $status['total'], $status['made']]);
        $this->finish();
        $status = $this->state();
        $this->assertSame([10, 10, 10, 0], [$status['done'], $status['total'], $status['made'], $status['failed']]);
        $this->assertSame(1, JournalEntry::query()->where('kind', 'invoice')->where('source_id', $late->id)->count());
        $this->assertSame([1], array_values(array_unique($this->timesBooked())));
        $this->assertBooksAreWhole();
    }

    public function test_rest_and_the_button_book_a_block_and_say_that_more_is_left(): void
    {
        $this->documents(4);
        $this->year();
        $token = ApiToken::issue($this->admin, 'test', ['finance:read', 'finance:write'])['plain'];
        $this->withToken($token)->postJson('/api/v1/accounting/book-documents')->assertStatus(202)
            ->assertJsonPath('data.pending', true)->assertJsonPath('data.done', 1)->assertJsonPath('data.total', 6)->assertJsonPath('data.booked', 1);

        $this->actingAs($this->admin);
        $page = Livewire::test(ManagePeriods::class)->callAction('book_documents');
        $page->assertDispatched('backfill-changed');
        $page->assertNotified((string) __('accounting.backfill.started'));
        $this->assertSame(2, $this->state()['done']);

        $response = $this->withToken($token)->postJson('/api/v1/accounting/book-documents');
        for ($calls = 0; $this->state()['pending']; $calls++) {
            $this->assertLessThan(20, $calls);
            $response->assertStatus(202);
            $response = $this->withToken($token)->postJson('/api/v1/accounting/book-documents');
        }
        $response->assertOk()->assertJsonPath('data.pending', false)->assertJsonPath('data.booked', 6)->assertJsonPath('data.failed', 0)->assertJsonPath('data.failures', []);
        Backfill::$firstSeconds = 60.0; // nothing is missing: done in the request, and the page says so
        Livewire::test(ManagePeriods::class)->callAction('book_documents')->assertNotified(trans_choice('accounting.periods.booked', 0, ['count' => 0]));
        $this->assertSame(6, JournalEntry::query()->count());
    }

    public function test_a_run_that_fails_again_and_again_without_booking_is_given_up(): void
    {
        $this->documents(2);
        $this->year();
        // Not a failure of one document: the list of the documents itself cannot be read.
        DB::listen(function ($query): void {
            if (str_contains($query->sql, 'invoices') && str_contains($query->sql, 'limit 200')) {
                throw new RuntimeException('The database is gone.');
            }
        });
        $backfill = app(Backfill::class);
        $this->assertTrue($backfill->work(new TimeBudget)['pending']);
        $this->assertTrue($backfill->work(new TimeBudget)['pending']);
        $status = $backfill->work(new TimeBudget);
        $this->assertSame([false, 1], [$status['pending'], $status['failed']]);
        $this->assertSame((string) __('accounting.backfill.gave_up'), $status['failures'][0]);
        $this->assertNotNull(SystemNotification::query()->where('key', 'accounting_booking')->whereNull('resolved_at')->first());
        $this->assertSame([], app(Closing::class)->preview(Period::query()->firstOrFail())['errors'], 'the closing is not locked for good');
    }

    /**
     * The run as it is noted.
     *
     * @return array<mixed>
     */
    private function noted(): array
    {
        $value = DB::table('system_meta')->where('key', self::STATE)->value('value');
        $run = is_string($value) ? json_decode($value, true) : null;

        return is_array($run) ? $run : [];
    }

    /**
     * While $this->broken: the note at the end of a block (it has got further: no stall) or the request for a run cannot be
     * written, as if the database were locked there.
     */
    private function theNoteCannotBeWritten(): void
    {
        DB::listen(function ($query): void {
            if ($this->broken && str_starts_with($query->sql, 'update') && str_contains($query->sql, 'system_meta') && in_array(self::STATE, $query->bindings, true)
                && is_string($query->bindings[0] ?? null) && str_contains($query->bindings[0], '"stalls":0')) {
                throw new \PDOException('SQLSTATE[HY000]: General error: 5 database is locked');
            }
        });
    }

    public function test_a_locked_database_is_no_failure_of_the_document_and_the_next_block_books_it(): void
    {
        $invoices = $this->documents(4);
        $this->broken = true;
        // Another request holds the database while the third invoice is booked: SQLite answers "database is locked",
        // MariaDB and MySQL with a deadlock or a wait that took too long.
        JournalLine::creating(function (JournalLine $line) use ($invoices): void {
            $entry = JournalEntry::query()->find($line->journal_entry_id);
            if ($this->broken && $entry?->kind === 'invoice' && (int) $entry->source_id === $invoices[2]->id) {
                throw new \PDOException('SQLSTATE[HY000]: General error: 5 database is locked');
            }
        });
        $this->year();
        $backfill = app(Backfill::class);
        foreach (range(1, 8) as $block) {
            $backfill->work(new TimeBudget);
        }
        $status = $this->state();
        $this->assertSame([true, 0, []], [$status['pending'], $status['failed'], $status['failures']], 'no failure, and the run is not given up: it waits at the document');
        $this->assertSame(2, JournalEntry::query()->count(), 'the two invoices before it; nothing behind it is booked ahead of it');
        $this->assertSame(0, $this->noted()['stalls'], 'a locked database does not count towards giving up');
        $this->assertNull(SystemNotification::query()->where('key', 'accounting_booking')->whereNull('resolved_at')->first(), 'nobody is told about a failure');

        $this->broken = false;
        $this->finish();
        $this->assertSame([0, 6], [$this->state()['failed'], $this->state()['made']]);
        $this->assertSame([1], array_values(array_unique($this->timesBooked())));
        $numbers = fn (Invoice $invoice): int => JournalEntry::query()->where('kind', 'invoice')->where('source_id', $invoice->id)->firstOrFail()->number;
        $this->assertSame([1, 2, 3, 4], array_map($numbers, $invoices), 'in the order of one run');
        $this->assertBooksAreWhole();
    }

    public function test_a_note_that_cannot_be_written_is_no_error_of_the_page_that_asked(): void
    {
        $this->documents(4);
        $this->year();
        $this->theNoteCannotBeWritten();
        $this->actingAs($this->admin);
        $this->broken = true;
        Livewire::test(BackfillProgress::class)->call('tick')->assertOk()->assertSee('0 of 6 documents booked');
        $this->assertSame(1, JournalEntry::query()->count(), 'the booking of the block stays');
        $this->broken = false;
        $this->finish();
        $this->assertSame([1], array_values(array_unique($this->timesBooked())), 'the next block found it booked');
        $this->assertSame([6, 0], [JournalEntry::query()->count(), $this->state()['failed']]);
        $this->assertBooksAreWhole();
    }

    public function test_a_period_is_not_saved_without_the_run_that_books_its_documents(): void
    {
        $invoices = $this->documents(4);
        $this->year('2027-02-01', '2027-12-31'); // the first two invoices are from before the start: part of the opening
        $backfill = app(Backfill::class);
        $backfill->work(new TimeBudget);
        $backfill->work(new TimeBudget);
        $before = [$this->noted(), OpeningItem::query()->count(), JournalEntry::query()->count()];
        $this->assertGreaterThan(0, $before[1]);
        $this->theNoteCannotBeWritten();

        // An earlier period while the run is open: the request for the new run cannot be noted (the database is locked).
        $this->broken = true;
        try {
            app(Periods::class)->create('January', '2027-01-01', '2027-01-31');
            $this->fail('the period was saved although its run could not be noted');
        } catch (\PDOException) {
        }
        $this->assertSame(1, Period::query()->count(), 'no period without its run: the older run would end behind the new days');
        $this->assertSame($before, [$this->noted(), OpeningItem::query()->count(), JournalEntry::query()->count()], 'the opening and the open run are as before');
        try {
            app(Periods::class)->move(Period::query()->firstOrFail(), '2027-01-01', '2027-12-31');
            $this->fail('the period was moved although its run could not be noted');
        } catch (\PDOException) {
        }
        $this->assertSame('2027-02-01', Period::query()->firstOrFail()->starts_on->toDateString());

        // The same again once the database answers: the period and its run, and every document of January is booked.
        $this->broken = false;
        app(Periods::class)->create('January', '2027-01-01', '2027-01-31');
        $this->assertNotSame($before[0]['token'], $this->noted()['token'], 'asked for anew');
        $this->finish();
        foreach ($invoices as $invoice) {
            $this->assertSame(1, JournalEntry::query()->where('kind', 'invoice')->where('source_id', $invoice->id)->count());
        }
        $this->assertSame(0, $this->state()['failed']);
        $this->assertSame([1], array_values(array_unique($this->timesBooked())));
    }

    public function test_the_first_block_that_fails_does_not_undo_or_hide_the_period(): void
    {
        $this->documents(2);
        // The lock of the blocks cannot be taken (the cache is not there): the period is saved, the run is noted and goes on later.
        $cache = Cache::getFacadeRoot();
        Cache::shouldReceive('lock')->once()->andThrow(new RuntimeException('The cache is gone.'));
        try {
            $period = $this->withoutExceptionHandling()->year();
        } finally {
            Cache::swap($cache);
        }
        $this->assertTrue($period->exists);
        $this->assertTrue(app(Backfill::class)->pending());
        $this->finish();
        $this->assertSame(3, JournalEntry::query()->count());
    }

    public function test_the_accounting_is_not_switched_on_without_the_run_that_books_the_documents(): void
    {
        $this->documents(2);
        $this->year();
        $this->finish();
        DB::table('journal_lines')->delete();
        DB::table('journal_entries')->delete();
        Settings::set('use_accounting', '0');
        $this->theNoteCannotBeWritten();
        $this->broken = true;
        try {
            Accounting::set(true, 'test');
            $this->fail('switched on although the run could not be noted');
        } catch (\PDOException) {
        }
        $this->assertFalse(Accounting::used());
        Settings::flush();
        $this->assertFalse(Accounting::used(), 'also in the database');
        $this->broken = false;
        Accounting::set(true, 'test');
        $this->finish();
        $this->assertSame(3, JournalEntry::query()->count());
    }

    public function test_a_run_whose_blocks_never_get_to_their_note_is_given_up(): void
    {
        $this->documents(4);
        $period = $this->year();
        $this->theNoteCannotBeWritten();
        $backfill = app(Backfill::class);
        // The server stops every block in the middle (the time limit of the hoster): none notes where it came to.
        $this->broken = true;
        foreach ([1, 2, 3] as $block) {
            $this->assertTrue($backfill->work(new TimeBudget)['pending']);
            $this->assertSame($block, $this->noted()['stalls'], 'counted before it worked');
        }
        $this->assertNotSame([], app(Closing::class)->preview($period)['errors']);
        $status = $backfill->work(new TimeBudget);
        $this->assertSame([false, 1], [$status['pending'], $status['failed']]);
        $this->assertSame((string) __('accounting.backfill.gave_up'), $status['failures'][0]);
        $this->assertStringContainsString('stopped by the server', $status['failures'][0]);
        $this->assertNotNull(SystemNotification::query()->where('key', 'accounting_booking')->whereNull('resolved_at')->first(), 'the administrators are told');
        $this->assertSame([], app(Closing::class)->preview($period)['errors'], 'the closing is not locked for good');

        // A block that gets further in between starts the count again.
        $this->broken = false;
        $backfill->start();
        $this->assertSame(0, $this->noted()['stalls']);
        $this->finish();
        $this->assertSame([6, 0], [JournalEntry::query()->count(), $this->state()['failed']]);
    }

    public function test_a_booking_that_failed_behind_the_run_keeps_its_notification(): void
    {
        $this->documents(4);
        $this->year('2027-01-01', '2027-02-28'); // today is 1 March: no period for today
        $backfill = app(Backfill::class);
        for ($blocks = 0; ($this->noted()['step'] ?? 99) < 2; $blocks++) {
            $this->assertLessThan(50, $blocks);
            $backfill->work(new TimeBudget);
        }
        $this->assertTrue($backfill->pending(), 'the run is behind the invoices');
        $today = $this->invoice('2027-03-01', 4400); // issued while the run is open: saved, it waits for its period
        $open = fn () => SystemNotification::query()->where('key', 'accounting_booking')->whereNull('resolved_at')->first();
        $this->assertNotNull($open(), 'the administrators are told');
        $this->finish();
        $this->assertSame([false, 0], [$this->state()['pending'], $this->state()['failed']], 'the run itself booked everything it saw');
        $this->assertSame(0, JournalEntry::query()->where('kind', 'invoice')->where('source_id', $today->id)->count());
        $this->assertNotNull($open(), 'the invoice still waits: its notification stays');

        // The next run sees it: it fails there too, and once the period covers the day it is booked and the notification done.
        $backfill->start();
        $this->finish();
        $this->assertSame(1, $this->state()['failed']);
        $this->assertNotNull($open());
        app(Periods::class)->move(Period::query()->firstOrFail(), '2027-01-01', '2027-12-31');
        $this->finish();
        $this->assertSame(1, JournalEntry::query()->where('kind', 'invoice')->where('source_id', $today->id)->count());
        $this->assertNull($open());
    }

    public function test_what_a_block_books_has_no_author_and_a_reader_is_never_named(): void
    {
        $invoices = $this->documents(4);
        $this->actingAs($this->admin);
        Backfill::$firstSeconds = 0.0;
        $this->year(); // the opening
        app(Backfill::class)->work(new TimeBudget); // in the request of the administrator
        $auditor = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Auditor']);
        $auditor->roleAssignments()->create(['role_id' => Role::query()->where('key', 'auditor')->value('id')]);
        $this->actingAs(self::loginAddress($auditor->id, 'auditor@example.org'));
        Livewire::test(BackfillProgress::class)->call('tick')->call('tick'); // somebody who may only read has a page open
        $this->assertSame(3, JournalEntry::query()->count());
        $this->finish();
        $this->assertSame(6, JournalEntry::query()->count());
        $this->assertSame(0, JournalEntry::query()->whereNotNull('created_by_id')->count(), 'Kasmin booked them, not who had a page open');
        $entry = JournalEntry::query()->where('kind', 'invoice')->where('source_id', $invoices[1]->id)->firstOrFail();
        $shown = view('filament.accounting.entry', ['entry' => $entry->load('lines.account'), 'by' => Person::query()->find($entry->created_by_id)])->render();
        $this->assertStringContainsString('Booked on', $shown);
        $this->assertStringNotContainsString('Auditor', $shown);
        $this->assertStringNotContainsString(' by ', strip_tags($shown));

        // A document somebody issues is still booked in that person's name.
        $this->actingAs($this->admin);
        $mine = $this->invoice('2027-03-01', 700);
        $this->assertSame($this->admin->id, JournalEntry::query()->where('kind', 'invoice')->where('source_id', $mine->id)->firstOrFail()->created_by_id);
    }

    public function test_an_open_run_from_a_later_day_starts_anew_for_a_request_that_asks_for_more(): void
    {
        $invoices = $this->documents(6);
        Period::query()->create(['name' => '2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'status' => 'open']);
        $backfill = app(Backfill::class);
        $backfill->request(from: Carbon::parse('2027-01-25')); // kasmin:book-documents --from=…, not at its end yet
        $backfill->work(new TimeBudget);
        $token = $this->noted()['token'];
        $backfill->request(from: Carbon::parse('2027-01-28')); // asks for less: the open run covers it
        $this->assertSame($token, $this->noted()['token']);
        $backfill->start(); // "Book missing documents", REST, the nightly run: every document
        $this->assertNotSame($token, $this->noted()['token'], 'the open run left out the documents before its day');
        $this->assertNull($this->noted()['from']);
        $this->finish();
        foreach ($invoices as $invoice) {
            $this->assertSame(1, JournalEntry::query()->where('kind', 'invoice')->where('source_id', $invoice->id)->count());
        }
        $this->assertSame([1], array_values(array_unique($this->timesBooked())));
        $this->assertBooksAreWhole();
    }
}

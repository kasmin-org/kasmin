<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\OutgoingPayment;
use App\Models\Payment;
use App\Models\Person;
use App\Support\Accounting\BankReconciliation;
use App\Support\Accounting\DocumentBookings;
use App\Support\Accounting\Periods;
use App\Support\Finance\Invoices;
use App\Support\Finance\Payments;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Review after 0.43.0 (web hoster: 30 s per request or cron call): a statement of 2,000 lines took 281 s on MariaDB, the
 * nightly run 30 s with nothing to do. Importing reads the open invoices once, not again per row; the backfill of the
 * outgoing lines on "Unclear payments" (Q29) leaves the lines alone whose balance is right.
 */
class LargeStatementsTest extends TestCase
{
    use RefreshDatabase;

    private const array MAPPING = ['date' => 0, 'amount' => 1, 'reference' => 2, 'name' => 3, 'iban' => 4, 'skip_rows' => 1, 'delimiter' => ';', 'date_format' => 'd.m.Y'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-07-15 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('use_accounting', '1');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
    }

    /** @param  list<string>  $lines */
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

    /**
     * @return list<string> the SQL of the queries $run makes
     */
    private function queries(callable $run): array
    {
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });
        $run();

        return $queries;
    }

    public function test_importing_reads_the_open_invoices_once_and_not_per_row(): void
    {
        $payer = Person::factory()->create(['first_name' => 'Pat', 'last_name' => 'Payer']);
        $invoices = [];
        foreach (range(1, 5) as $i) {
            $invoices[] = app(Invoices::class)->issue(app(Invoices::class)->single($payer, [['description' => 'Camp '.$i, 'amount_cents' => 10000 + $i,
                'revenue_account_id' => Account::system('event_income')->id]]));
        }
        $rows = array_map(fn (int $i) => '01.07.2027;'.(20 + $i).',00;Donation '.$i.';Friend '.$i.';', range(1, 20));
        $rows[] = '02.07.2027;100,01;'.$invoices[0]->number.';Pat Payer;'; // pays the first invoice
        $rows[] = '03.07.2027;100,01;'.$invoices[0]->number.';Pat Payer;'; // paid already: only a suggestion no more
        $queries = $this->queries(fn () => $this->import($rows));
        $reads = array_filter($queries, fn (string $sql) => preg_match('/^select \* from [`"]\w*invoices[`"] where [`"]type[`"] = \?/', $sql) === 1);
        $this->assertLessThanOrEqual(3, count($reads), 'the open invoices read once (and the one paid read again), not per row: '.count($reads));
        $this->assertSame('paid', $invoices[0]->refresh()->status);
        $this->assertSame(['issued', 'issued'], [$invoices[1]->refresh()->status, $invoices[4]->refresh()->status]);
    }

    public function test_the_nightly_run_leaves_the_outgoing_lines_alone_that_are_booked_right(): void
    {
        $this->import(array_map(fn (int $i) => '0'.($i % 9 + 1).'.07.2027;-'.$i.',00;Fee '.$i.';Bank;', range(1, 30)));
        $this->assertSame(30, OutgoingPayment::query()->count());
        $this->assertSame(0, app(BankReconciliation::class)->backfill(), 'all booked at the import');
        $queries = $this->queries(fn () => app(DocumentBookings::class)->backfill());
        $locks = array_filter($queries, fn (string $sql) => preg_match('/from [`"]\w*outgoing_payments[`"] where [`"]\w*outgoing_payments[`"].[`"]id[`"] = \?/', $sql) === 1);
        $this->assertSame([], array_values($locks), 'no line read again one by one');

        // A line whose booking is missing (e.g. from before 0.41) is still booked.
        $old = OutgoingPayment::query()->create(['account_id' => Account::system('bank')->id, 'booked_on' => '2027-07-03', 'amount_cents' => 900, 'hash' => str_repeat('d', 64), 'status' => 'unmatched']);
        $this->assertSame(1, app(BankReconciliation::class)->backfill());
        $this->assertSame(0, app(BankReconciliation::class)->backfill());
        $this->assertSame(1, JournalEntry::query()->where('kind', BankReconciliation::UNCLEAR)->where('source_id', $old->id)->count());
    }

    /** SQLite (the Docker image) has no index on foreign keys by itself: the bank reconciliation looks bookings up by them. */
    public function test_the_columns_bookings_are_looked_up_by_have_an_index_on_every_database(): void
    {
        foreach (['journal_lines' => 'journal_entry_id', 'transfer_batch_entries' => 'journal_entry_id', 'payments' => 'invoice_id', 'invoice_lines' => 'invoice_id'] as $table => $column) {
            $this->assertTrue(Schema::hasIndex($table, [$column]), "{$table}.{$column}");
        }
    }

    /** A statement too long for the time limit stops after a row and goes on when the same file is imported again. */
    public function test_a_long_statement_goes_on_where_it_stopped_when_imported_again(): void
    {
        $lines = ['01.07.2027;10,00;Donation;Friend;', '02.07.2027;-5,00;Fee;Bank;', '03.07.2027;20,00;Donation;Friend;', '03.07.2027;20,00;Donation;Friend;'];
        $path = (string) tempnam(sys_get_temp_dir(), 'statement');
        file_put_contents($path, "Date;Amount;Reference;Name;IBAN\n".implode("\n", $lines)."\n");
        $results = [];
        try {
            for ($pass = 0; $pass < 5; $pass++) {
                $results[] = $r = app(Payments::class)->import($path, 'statement.csv', self::MAPPING, null, 0.0);
                if ($r['remaining'] === 0) {
                    break;
                }
            }
        } finally {
            @unlink($path);
        }
        $this->assertSame([3, 2, 1, 0], array_column($results, 'remaining'), 'one new row per pass with no time left');
        $this->assertSame([0, 1, 2, 3], array_column($results, 'duplicates'), 'the rows done are recognised');
        $this->assertSame(3, Payment::query()->count(), 'both identical rows, each once');
        $this->assertSame(1, OutgoingPayment::query()->count());
    }
}

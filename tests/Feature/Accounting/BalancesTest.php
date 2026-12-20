<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Fund;
use App\Models\JournalLine;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Accounting\AnnualReports;
use App\Support\Accounting\Balances;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Periods;
use App\Support\Accounting\Reports;
use App\Support\Install\Defaults;
use App\Support\Reports\Statistics;
use App\Support\Settings;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** A report reads the balances of all accounts and funds at once: the same amounts as one by one, however many there are. */
class BalancesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-06-01 10:00'));
        app(Defaults::class)->install('en');
        Settings::set('use_accounting', '1');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
    }

    private function donation(string $day, int $cents): void
    {
        app(Journal::class)->post(['date' => $day, 'text' => 'Donation'], [['account' => 'bank', 'debit' => $cents], ['account' => 'donations', 'credit' => $cents]]);
    }

    /** @param  Closure(): mixed  $work */
    private static function queries(Closure $work): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $work();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    public function test_all_balances_at_once_are_the_balances_one_by_one(): void
    {
        $this->donation('2027-02-01', 1000);
        $this->donation('2027-03-01', 250);
        $this->donation('2027-04-01', 70);
        $fund = Fund::query()->firstOrFail();
        // Half of a line of the bank as if it belonged to the equity of a fund: enough for the sums of the funds.
        JournalLine::query()->where('debit_cents', 250)->update(['account_id' => Account::system('funds')->id, 'fund_id' => $fund->id]);
        $balances = app(Balances::class);
        foreach (['2027-01-31', '2027-03-01', '2027-12-31'] as $day) {
            $accounts = $balances->accounts($day);
            foreach (Account::query()->get() as $account) {
                $this->assertSame($balances->account($account, $day), $accounts[$account->id] ?? 0, $account->name.' on '.$day);
            }
            $funds = $balances->funds($day);
            foreach (Fund::query()->get() as $one) {
                $this->assertSame($balances->fund($one, $day), $funds[$one->id] ?? 0, $one->name.' on '.$day);
            }
        }
        $this->assertSame([$fund->id => -250], $balances->funds('2027-12-31'));
    }

    public function test_the_balance_sheet_asks_no_more_with_more_accounts(): void
    {
        $this->donation('2027-02-01', 1000);
        $day = Carbon::parse('2027-12-31');
        $reports = [fn () => app(Reports::class)->balanceSheet($day), fn () => app(AnnualReports::class)->assets($day, Carbon::parse('2027-01-31'))];
        array_map(self::queries(...), $reports); // the first one also reads the settings
        $before = array_map(self::queries(...), $reports);
        $group = Account::system('bank')->account_group_id;
        foreach (range(1, 10) as $i) {
            Account::query()->create(['name' => 'Account '.$i, 'type' => 'asset', 'account_group_id' => $group]);
        }
        $this->assertSame($before, array_map(self::queries(...), $reports));
    }

    public function test_the_years_of_the_series_ask_no_more_with_more_events(): void
    {
        $series = EventSeries::query()->create(['name' => 'Camp']);
        $people = Person::factory()->count(3)->create();
        $camp = function (int $year, int $count) use ($series, $people): void {
            $event = Event::query()->create(['title' => 'Camp '.$year, 'event_series_id' => $series->id, 'starts_at' => $year.'-07-01 10:00', 'ends_at' => $year.'-07-08 10:00']);
            foreach ($people->take($count) as $person) {
                Participation::query()->create(['event_id' => $event->id, 'person_id' => $person->id, 'role_key' => 'guest', 'status' => 'registered', 'registered_at' => now()]);
            }
        };
        $camp(2025, 1);
        $before = self::queries(fn () => app(Statistics::class)->years());
        $camp(2026, 2);
        $camp(2027, 3);
        $this->assertSame($before, self::queries(fn () => app(Statistics::class)->years()));
        $this->assertSame([[2025, 1, 0, 1], [2026, 2, 1, 1], [2027, 3, 2, 1]],
            array_map(fn (array $row): array => [$row['year'], $row['participants'], $row['returning'], $row['new']], app(Statistics::class)->years()));
    }
}

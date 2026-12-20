<?php

namespace Tests\Feature\Accounting;

use App\Filament\Pages\AccountingReportsPage;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\AnnualReports;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Periods;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The journal on the reports page comes in pages: a year at once was a megabyte of HTML. Every page starts with what the
 * pages before brought forward and ends with what it carries forward, the last one with the total of the period – the
 * same total as the whole journal, which Excel, CSV and PDF still contain. In these tests a page has three bookings.
 */
class JournalPagesTest extends TestCase
{
    use RefreshDatabase;

    private Period $period;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-06-01 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('use_accounting', '1');
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($person->id, 'owner@example.org'))->withSession(['two_factor_passed' => true]);
        $this->period = app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        AnnualReports::$bookingsPerPage = 3;
    }

    protected function tearDown(): void
    {
        AnnualReports::$bookingsPerPage = 100;
        parent::tearDown();
    }

    /** A donation of $euros on $day; with $cash a booking of three lines (one euro of it came in cash). */
    private function donation(string $day, int $euros, bool $cash = false): void
    {
        app(Journal::class)->post(['date' => $day, 'text' => 'Donation of '.$euros], $cash
            ? [['account' => 'bank', 'debit' => ($euros - 1) * 100], ['account' => 'cash', 'debit' => 100], ['account' => 'donations', 'credit' => $euros * 100]]
            : [['account' => 'bank', 'debit' => $euros * 100], ['account' => 'donations', 'credit' => $euros * 100]]);
    }

    /** Eight bookings from January to August: 10, 20 … 80 euros, the third one with three lines. */
    private function eight(): void
    {
        foreach (range(1, 8) as $i) {
            $this->donation(sprintf('2027-%02d-15', $i), $i * 10, cash: $i === 3);
        }
    }

    /** @return list<list<string>> */
    private function page(?int $page): array
    {
        return app(AnnualReports::class)->journal($this->period->starts_on, $this->period->ends_on, null, $page)->rows;
    }

    /**
     * @param  list<list<string>>  $rows
     * @return list<string> the last row
     */
    private static function last(array $rows): array
    {
        return $rows[count($rows) - 1] ?? [];
    }

    public function test_every_page_starts_with_what_was_brought_forward_and_ends_with_what_it_carries_forward(): void
    {
        $this->eight();
        $reports = app(AnnualReports::class);
        $this->assertSame(3, $reports->journalPages($this->period->starts_on, $this->period->ends_on));

        $first = $this->page(1);
        $this->assertSame(['1', '15/01/2027'], array_slice($first[0], 0, 2), 'no row in front of the first page');
        $this->assertCount(2 + 2 + 3 + 1, $first, 'three bookings with all their lines – a booking is never split – and the sum');
        $this->assertSame(['Carried forward to the next page', '60,00 €', '60,00 €'], [$first[7][0], $first[7][5], $first[7][6]]);

        $second = $this->page(2);
        $this->assertSame(['Brought forward from the pages before', '60,00 €', '60,00 €'], [$second[0][0], $second[0][5], $second[0][6]]);
        $this->assertSame(['4', '15/04/2027'], array_slice($second[1], 0, 2));
        $last = self::last($second);
        $this->assertSame(['Carried forward to the next page', '210,00 €', '210,00 €'], [$last[0], $last[5], $last[6]]);

        $third = $this->page(3);
        $this->assertSame(['Brought forward from the pages before', '210,00 €', '210,00 €'], [$third[0][0], $third[0][5], $third[0][6]]);
        $this->assertCount(1 + 2 * 2 + 1, $third, 'the two bookings that are left');
        $whole = $this->page(null);
        $this->assertSame(['Total', '', '', '', '', '360,00 €', '360,00 €'], self::last($third));
        $this->assertSame(self::last($whole), self::last($third), 'the last page ends with the total of the whole journal');

        // The pages one after the other, without their sums, are the whole journal.
        /** @param list<list<string>> $rows */
        $bookings = fn (array $rows): array => array_values(array_filter($rows, fn (mixed $row): bool => is_array($row) && ! in_array($row[0], ['Total', 'Brought forward from the pages before', 'Carried forward to the next page'], true)));
        $this->assertSame($bookings($whole), [...$bookings($first), ...$bookings($second), ...$bookings($third)]);
        $this->assertCount(8 * 2 + 1, $bookings($whole));
    }

    public function test_the_pages_follow_the_date_and_not_the_order_of_entry(): void
    {
        $this->eight();
        $this->donation('2027-01-02', 5); // entered last, the first by its date
        $first = $this->page(1);
        $this->assertSame(['9', '02/01/2027'], array_slice($first[0], 0, 2));
        $this->assertSame('35,00 €', self::last($first)[5], '5 + 10 + 20');
        $second = $this->page(2);
        $this->assertSame(['35,00 €', '3'], [$second[0][5], $second[1][0]]);
    }

    public function test_a_page_that_does_not_exist_is_the_nearest_one_and_a_short_journal_has_one_page(): void
    {
        $this->donation('2027-02-01', 10);
        $this->donation('2027-02-02', 20);
        $this->assertSame(1, app(AnnualReports::class)->journalPages($this->period->starts_on, $this->period->ends_on));
        $this->assertSame($this->page(null), $this->page(1), 'one page: the journal as it always was');
        $this->assertSame($this->page(1), $this->page(7));
        $this->donation('2027-03-01', 30);
        $this->donation('2027-03-02', 40);
        $this->assertSame($this->page(2), $this->page(7));
        $this->assertSame($this->page(1), $this->page(0));
        $empty = app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        $this->assertSame(1, app(AnnualReports::class)->journalPages($empty->starts_on, $empty->ends_on));
        $this->assertSame([['Total', '', '', '', '', '0,00 €', '0,00 €']], app(AnnualReports::class)->journal($empty->starts_on, $empty->ends_on, null, 1)->rows);
    }

    public function test_the_reports_page_shows_one_page_and_the_exports_contain_everything(): void
    {
        $this->eight();
        $page = Livewire::test(AccountingReportsPage::class)->set('report', 'journal')->set('period', $this->period->id);
        $page->assertSeeHtml('data-journal-pages')->assertSee('of 3')->assertSee('Donation of 30')->assertDontSee('Donation of 40')
            ->assertSee('Carried forward to the next page')->assertDontSee('Brought forward from the pages before')->assertSee('Excel, CSV and PDF contain the whole journal.');
        $page->set('journalPage', 2)->assertSee('Donation of 40')->assertSee('Donation of 60')->assertDontSee('Donation of 30')->assertDontSee('Donation of 70')
            ->assertSee('Brought forward from the pages before');
        $page->set('journalPage', 3)->assertSee('Donation of 80')->assertSee('360,00 €')->assertDontSee('Carried forward to the next page');
        $page->set('journalPage', 99)->assertSet('journalPage', 3)->assertSee('Donation of 80');

        // The exports: every booking, and no carry-over of a page.
        $page->set('journalPage', 2)->call('export', 'csv');
        $page->assertFileDownloaded();
        $content = data_get($page->__get('effects'), 'download.content');
        $this->assertIsString($content);
        $csv = base64_decode($content, true);
        $this->assertIsString($csv);
        foreach (range(1, 8) as $i) {
            $this->assertStringContainsString('Donation of '.($i * 10), $csv);
        }
        $this->assertStringNotContainsString('Brought forward', $csv);
        $this->assertStringContainsString('360,00', $csv);

        // Another period or another report starts at the first page again.
        $next = app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        $page->set('period', $next->id)->assertSet('journalPage', 1)->assertDontSeeHtml('data-journal-pages');
        $page->set('period', $this->period->id)->set('journalPage', 3)->set('report', 'balance')->set('report', 'journal')->assertSet('journalPage', 1)->assertSee('Donation of 10');
    }

    public function test_a_journal_of_one_page_has_no_pager(): void
    {
        $this->donation('2027-02-01', 10);
        Livewire::test(AccountingReportsPage::class)->set('report', 'journal')->set('period', $this->period->id)
            ->assertSee('Donation of 10')->assertSee('Total')->assertDontSeeHtml('data-journal-pages');
    }

    public function test_a_page_with_many_lines_is_shown_whole(): void
    {
        // Three bookings of 400 lines each on the first page (an opening or a closing has that many), a fourth on the second.
        $lines = [];
        foreach (range(1, 200) as $n) {
            $lines[] = ['account' => 'bank', 'debit' => 100];
            $lines[] = ['account' => 'donations', 'credit' => 100];
        }
        foreach (['2027-01-10', '2027-01-11', '2027-01-12', '2027-01-13'] as $day) {
            app(Journal::class)->post(['date' => $day, 'text' => 'Many lines '.$day], $lines);
        }
        $this->assertGreaterThan(AccountingReportsPage::SCREEN_ROWS, count($this->page(1)));
        $page = Livewire::test(AccountingReportsPage::class)->set('period', $this->period->id)->set('report', 'journal');
        $page->assertSee('Many lines 2027-01-12')->assertSee('Carried forward to the next page')->assertDontSee('The page shows the first')->assertDontSee('Many lines 2027-01-13');
        $this->assertSame(count($this->page(1)), substr_count($page->html(), '<tr class="border-t'), 'every row of the page, none cut');
        $page->set('journalPage', 2)->assertSee('Brought forward from the pages before')->assertSee('Many lines 2027-01-13');
    }
}

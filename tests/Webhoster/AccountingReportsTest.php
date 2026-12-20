<?php

namespace Tests\Webhoster;

use App\Filament\Pages\AccountingReportsPage;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\JournalEntry;
use App\Models\Period;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Periods;
use App\Support\Backup\Backups;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * A busy year of the books: 10,000 bookings with 30,000 lines. The report pack for the audit and the journal as PDF (both
 * printed in parts by date when the journal is long), the journal as JSON and XLSX, the income and expenditure account.
 */
class AccountingReportsTest extends WebhosterTestCase
{
    public const BOOKINGS = 10000;

    public function test_report_pack_and_journal_of_ten_thousand_bookings(): void
    {
        $admin = $this->admin();
        app(Periods::class)->create('2026', '2026-01-01', '2026-12-31');
        $journal = app(Journal::class);
        $food = Account::query()->where('type', 'expense')->orderBy('id')->firstOrFail();
        $income = Account::query()->where('type', 'income')->orderBy('id')->firstOrFail();
        $journal->post(['date' => '2026-01-01', 'text' => 'Opening', 'kind' => 'opening'], [['account' => 'bank', 'debit' => 10000000], ['account' => 'funds', 'credit' => 10000000]]);
        for ($from = 1; $from < self::BOOKINGS; $from += 500) {
            DB::transaction(function () use ($from, $journal, $food, $income) {
                for ($n = $from; $n < min(self::BOOKINGS, $from + 500); $n++) {
                    $date = sprintf('2026-%02d-%02d', 1 + $n % 12, 1 + $n % 28);
                    $journal->post(['date' => $date, 'text' => 'Booking '.$n.' with a text that is about as long as a real one', 'receipt' => 'R-'.$n], $n % 3 === 0
                        ? [['account' => $food, 'debit' => 1000 + $n], ['account' => 'bank', 'credit' => 900 + $n], ['account' => 'cash', 'credit' => 100]]
                        : [['account' => 'bank', 'debit' => 2000 + $n], ['account' => $income, 'credit' => 1500 + $n], ['account' => 'donations', 'credit' => 500]]);
                }
            });
        }
        $this->assertSame(self::BOOKINGS, JournalEntry::query()->count());
        $period = Period::query()->where('name', '2026')->firstOrFail();
        $token = ApiToken::issue($admin, 'reports', ['finance:read'])['plain'];

        $this->measure('Income and expenditure account, 10,000 bookings (REST, JSON)', fn () => $this->withToken($token)->getJson('/api/v1/accounting/reports/cash?period='.$period->id)->assertOk());
        $this->measure('Journal as JSON, 10,000 bookings (REST)', fn () => $this->withToken($token)->getJson('/api/v1/accounting/reports/journal?period='.$period->id)->assertOk());
        $this->measure('Journal as XLSX, 10,000 bookings (REST)', fn () => $this->withToken($token)->get('/api/v1/accounting/reports/journal?format=xlsx&period='.$period->id)->assertOk());
        $first = $this->measure('Journal as PDF, part 1, 10,000 bookings (REST)', fn () => $this->withToken($token)->get('/api/v1/accounting/reports/journal?format=pdf&period='.$period->id)->assertOk());
        $parts = (int) $first->headers->get('X-Journal-Parts');
        $this->assertGreaterThan(1, $parts, 'too long for one PDF');
        $this->measure('Journal as PDF, last part (REST)', fn () => $this->withToken($token)->get('/api/v1/accounting/reports/journal?format=pdf&part='.$parts.'&period='.$period->id)->assertOk());
        $this->withToken($token)->get('/api/v1/accounting/reports/journal?format=pdf&part='.($parts + 1).'&period='.$period->id)->assertStatus(422);
        $this->measure('Report pack PDF, 10,000 bookings, journal in parts (REST)', fn () => $this->withToken($token)->get('/api/v1/accounting/report-pack?format=pdf&period='.$period->id)->assertOk());
        $this->measure('Daily backup with 10,000 bookings (cron)', fn () => app(Backups::class)->daily());
        $this->measure('Reports page: the journal on screen, 10,000 bookings', fn () => Livewire::test(AccountingReportsPage::class)->set('period', $period->id)->set('report', 'journal')->assertOk()->assertSee('Part '.$parts.':')->assertSeeHtml('data-journal-pages')->assertSee('Carried forward to the next page')->assertDontSee('The page shows the first'));
    }
}

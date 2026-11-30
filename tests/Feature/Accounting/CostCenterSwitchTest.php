<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Models\AuditEvent;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Closing;
use App\Support\Accounting\CostCenterMoves;
use App\Support\Accounting\CostCenterSwitch;
use App\Support\Accounting\Deferrals;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Periods;
use App\Support\Accounting\SeriesDeletion;
use App\Support\Finance\Invoices;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Q38 (0.42): switching cost centres on later creates the cost centres of the series ticked and moves the lines with an
 * event in open periods onto them; Q45: deleting a series moves the lines of its events onto the cost centre they book on
 * then. The examples of docs/admin/accounting.md ("Switching cost centres on later", "Deleting a series").
 */
class CostCenterSwitchTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    private EventSeries $camps;

    private EventSeries $alumni;

    private Event $camp2026;

    private Event $camp2027;

    private Event $camp2028;

    private Event $weekend;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-03-01 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('use_accounting', '1');
        Settings::set('use_cost_centers', '0');
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'locale' => 'en', 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'ada@example.org');
        app(Periods::class)->create('2026', '2026-01-01', '2026-12-31');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $this->camps = EventSeries::query()->create(['name' => 'Summer camp']);
        $this->alumni = EventSeries::query()->create(['name' => 'Alumni weekend']);
        $this->camp2026 = Event::query()->create(['title' => 'Summer camp 2026', 'starts_at' => '2026-07-20 10:00', 'ends_at' => '2026-07-27 16:00', 'event_series_id' => $this->camps->id]);
        $this->camp2027 = Event::query()->create(['title' => 'Summer camp 2027', 'starts_at' => '2027-07-19 10:00', 'ends_at' => '2027-07-26 16:00', 'event_series_id' => $this->camps->id]);
        $this->camp2028 = Event::query()->create(['title' => 'Summer camp 2028', 'starts_at' => '2028-07-17 10:00', 'ends_at' => '2028-07-24 16:00', 'event_series_id' => $this->camps->id]);
        $this->weekend = Event::query()->create(['title' => 'Alumni weekend 2027', 'starts_at' => '2027-05-01 10:00', 'ends_at' => '2027-05-02 16:00', 'event_series_id' => $this->alumni->id]);
    }

    private function invoice(Event $event, int $cents): Invoice
    {
        $draft = app(Invoices::class)->single(Person::factory()->create(), [['description' => $event->title, 'amount_cents' => $cents, 'revenue_account_id' => Account::system('event_income')->id]]);
        $draft->update(['event_id' => $event->id]);

        return app(Invoices::class)->issue($draft);
    }

    private function account(string $name): Account
    {
        return Account::query()->where('name', $name)->firstOrFail();
    }

    /** The example: 2026 closed with the camp of 2026; in 2027 income and expenses of events, one typed booking without an event and a deposit for 2028. */
    private function example(): void
    {
        $this->invoice($this->camp2026, 30000);
        $this->travelTo(Carbon::parse('2027-01-15 10:00'));
        app(Closing::class)->close(Period::query()->where('name', '2026')->firstOrFail());
        $this->travelTo(Carbon::parse('2027-03-01 10:00'));
        $this->invoice($this->camp2027, 40000);
        $this->invoice($this->weekend, 5000);
        $journal = app(Journal::class);
        $journal->post(['date' => '2027-03-02', 'text' => 'Food for the camp'], [['account' => $this->account('Food'), 'debit' => 10000, 'event' => $this->camp2027], ['account' => 'cash', 'credit' => 10000]]);
        $journal->post(['date' => '2027-03-03', 'text' => 'Insurance'], [['account' => $this->account('Insurance'), 'debit' => 5000], ['account' => 'bank', 'credit' => 5000]]);
        $journal->post(['date' => '2027-03-04', 'text' => 'Deposit camp house 2028'], [['account' => $this->account('Accommodation'), 'debit' => 20000, 'event' => $this->camp2028], ['account' => 'bank', 'credit' => 20000]]);
    }

    /** @return array<string, int> "account/cost centre" => debit minus credit of the lines of the period, without closings */
    private function lines(string $period): array
    {
        $p = Period::query()->where('name', $period)->firstOrFail();
        $sums = [];
        $lines = JournalLine::query()->with('account', 'costCenter')->whereNotNull('cost_center_id')
            ->whereHas('entry', fn ($q) => $q->where('kind', '!=', 'closing')->whereBetween('date', [$p->starts_on->toDateString(), $p->ends_on->toDateString()]))->get();
        foreach ($lines as $line) {
            $key = $line->account?->name.($line->deferredAccount !== null ? ' → '.$line->deferredAccount->name : '').'/'.$line->costCenter?->name;
            $sums[$key] = ($sums[$key] ?? 0) + $line->debit_cents - $line->credit_cents;
        }

        $sums = array_filter($sums);
        ksort($sums);

        return $sums;
    }

    private function assertBalanced(): void
    {
        $this->assertSame((int) JournalLine::query()->sum('debit_cents'), (int) JournalLine::query()->sum('credit_cents'), 'debit = credit');
        foreach (JournalEntry::query()->where('kind', CostCenterMoves::KIND)->with('lines')->get() as $entry) {
            $this->assertSame($entry->lines->sum('debit_cents'), $entry->lines->sum('credit_cents'), 'every move is balanced');
        }
    }

    public function test_the_preview_shows_series_lines_and_sums_and_changes_nothing(): void
    {
        $this->example();
        $before = JournalEntry::query()->count();
        $preview = app(CostCenterSwitch::class)->preview([$this->camps->id]);
        $rows = collect($preview['series'])->keyBy(fn (array $r) => $r['series']->name);
        $this->assertSame([true, 'Summer camp', 3], [$rows['Summer camp']['create'], $rows['Summer camp']['cost_center'], $rows['Summer camp']['events']]);
        $this->assertSame([false, null], [$rows['Alumni weekend']['create'], $rows['Alumni weekend']['cost_center']]);
        // 2027: the invoice of the camp (income 400.00), the food (100.00), the deposit for 2028 (200.00) – 2026 is closed.
        $this->assertSame(['lines' => 3, 'income' => 40000, 'expense' => 10000, 'deferred' => 20000], $rows['Summer camp']['sums']);
        $this->assertSame($rows['Summer camp']['sums'], $preview['total']);
        $this->assertSame([$before, null, false], [JournalEntry::query()->count(), CostCenter::query()->where('name', 'Summer camp')->first(), Accounting::costCenters()]);
        // Both series ticked (the default): the weekend moves too.
        $this->assertSame(4, app(CostCenterSwitch::class)->preview()['total']['lines']);
    }

    public function test_switching_on_creates_the_cost_centres_and_moves_lines_with_an_event_in_open_periods(): void
    {
        $this->example();
        $closed2026 = $this->lines('2026');
        $this->actingAs($this->admin);
        $done = app(CostCenterSwitch::class)->switchOn([$this->camps->id], $this->admin);

        $center = CostCenter::query()->where('name', 'Summer camp')->sole();
        $this->assertTrue(Accounting::costCenters());
        $this->assertSame($center->id, $this->camps->refresh()->cost_center_id);
        $this->assertNull($this->alumni->refresh()->cost_center_id, 'not ticked: no cost centre');
        $this->assertSame([['Summer camp → Summer camp'], 3], [$done['created'], $done['lines']]);
        $move = JournalEntry::query()->where('kind', CostCenterMoves::KIND)->sole();
        $this->assertSame('2027-03-04', $move->date->toDateString(), 'today, never before the latest line moved');
        $this->assertSame([$move->number], $done['bookings']);

        $this->assertSame([
            'Food/Summer camp' => 10000,
            'Income from events/General' => -5000, // the weekend: its series has no cost centre
            'Income from events/Summer camp' => -40000,
            'Insurance/General' => 5000, // without an event: stays
            'Prepaid expenses → Accommodation/Summer camp' => 20000, // the deposit for 2028, still deferred
        ], $this->lines('2027'));
        $this->assertSame($closed2026, $this->lines('2026'), 'the closed period is unchanged');
        $keys = app(Deferrals::class)->balances([$this->camp2028->id])->get($this->camp2028->id, []);
        $this->assertSame([[$center->id, 20000]], array_values(array_map(fn (array $k) => [$k['cost_center_id'], $k['balance']], array_filter($keys, fn (array $k) => $k['balance'] !== 0))));
        $this->assertBalanced();
        $audit = AuditEvent::query()->where('action', 'cost_center.switched_on')->sole();
        $this->assertSame([$move->number], $audit->meta['bookings'] ?? null);

        // 2028: the deposit goes into the result on the cost centre of the series.
        $this->travelTo(Carbon::parse('2028-01-03 10:00'));
        app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        $this->assertSame(['Accommodation/Summer camp' => 20000], array_filter($this->lines('2028'), fn (int $v, string $k) => str_starts_with($k, 'Accommodation'), ARRAY_FILTER_USE_BOTH));
        $this->assertBalanced();

        // Switching on twice is refused.
        $this->expectException(AccountingException::class);
        app(CostCenterSwitch::class)->switchOn();
    }

    public function test_deleting_a_series_moves_the_lines_of_its_events_onto_the_cost_centre_chosen(): void
    {
        $this->example();
        app(CostCenterSwitch::class)->switchOn();
        $camp = CostCenter::query()->where('name', 'Summer camp')->sole();
        $alumni = CostCenter::query()->where('name', 'Alumni weekend')->sole();
        $closed2026 = $this->lines('2026');
        $this->assertTrue($this->camps->refresh()->bindsEvents());

        // Into no series: the standard cost centre.
        $preview = app(SeriesDeletion::class)->preview($this->camps);
        $this->assertSame([3, 'Summer camp', 'General'], [$preview['events'], $preview['from']?->name, $preview['to']->name]);
        $this->assertSame(['lines' => 3, 'income' => 40000, 'expense' => 10000, 'deferred' => 20000], $preview['sums']);
        // Into the series "Alumni weekend": its cost centre.
        $this->assertSame('Alumni weekend', app(SeriesDeletion::class)->preview($this->camps, $this->alumni->refresh())['to']->name);
        try {
            app(SeriesDeletion::class)->delete($this->camps, $this->camps);
            $this->fail('into itself');
        } catch (AccountingException) {
            $this->assertNotNull(EventSeries::query()->find($this->camps->id));
        }

        $this->travelTo(Carbon::parse('2027-04-01 10:00'));
        $done = app(SeriesDeletion::class)->delete($this->camps->refresh(), $this->alumni->refresh(), $this->admin);
        $this->assertNull(EventSeries::query()->find($this->camps->id));
        $this->assertSame([$this->alumni->id, $this->alumni->id, $this->alumni->id], [$this->camp2026->refresh()->event_series_id, $this->camp2027->refresh()->event_series_id, $this->camp2028->refresh()->event_series_id]);
        $this->assertSame([3, 3, 'Alumni weekend'], [$done['events'], $done['lines'], $done['cost_center']]);
        $this->assertSame('2027-04-01', JournalEntry::query()->where('kind', CostCenterMoves::KIND)->orderByDesc('number')->first()?->date->toDateString());
        $this->assertSame([
            'Food/Alumni weekend' => 10000,
            'Income from events/Alumni weekend' => -45000,
            'Insurance/General' => 5000,
            'Prepaid expenses → Accommodation/Alumni weekend' => 20000,
        ], $this->lines('2027'));
        $this->assertSame($closed2026, $this->lines('2026'), 'the closed period keeps the cost centre of the deleted series');
        $this->assertNotNull(CostCenter::query()->find($camp->id), 'the cost centre stays');
        $this->assertSame($alumni->id, $this->camp2028->refresh()->costCenterId());
        $this->assertBalanced();
        $this->assertSame(1, AuditEvent::query()->where('action', 'event.series_deleted')->count());

        // A series without events (or without a cost centre) is simply deleted.
        $empty = EventSeries::query()->create(['name' => 'Empty']);
        $this->assertSame([0, []], [app(SeriesDeletion::class)->delete($empty)['events'], app(SeriesDeletion::class)->delete(EventSeries::query()->create(['name' => 'No events']))['bookings']]);
        $this->assertSame(0, EventSeries::query()->whereIn('name', ['Empty', 'No events'])->count());
    }
}

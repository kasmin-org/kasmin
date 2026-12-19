<?php

namespace Tests\Feature\Accounting;

use App\Filament\Pages\AccountingSettingsPage;
use App\Filament\Resources\EventSeries\Pages\EditEventSeries;
use App\Filament\Resources\EventSeries\Schemas\EventSeriesForm;
use App\Models\Account;
use App\Models\ApiToken;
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
use App\Support\Accounting\AnnualReports;
use App\Support\Accounting\CashFlows;
use App\Support\Accounting\Closing;
use App\Support\Accounting\CostCenterMoves;
use App\Support\Accounting\CostCenters;
use App\Support\Accounting\CostCenterSwitch;
use App\Support\Accounting\Deferrals;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Money;
use App\Support\Accounting\Periods;
use App\Support\Accounting\SeriesCostCenter;
use App\Support\Accounting\SeriesDeletion;
use App\Support\Finance\Invoices;
use App\Support\Finance\Payments;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Support\WholeAccounting;
use Tests\TestCase;

/**
 * Q38 (0.42): switching cost centres on later creates the cost centres of the series ticked and moves the lines with an
 * event in open periods onto them; Q45: deleting a series moves the lines of its events onto the cost centre they book on
 * then. The examples of docs/admin/accounting.md ("Switching cost centres on later", "Deleting a series").
 */
class CostCenterSwitchTest extends TestCase
{
    use RefreshDatabase;
    use WholeAccounting;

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
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']);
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
        $rows = collect($preview['series'])->keyBy(fn (array $r) => $r['series']->name)->all();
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

    public function test_a_series_that_gets_a_cost_centre_later_moves_the_lines_of_its_events(): void
    {
        // PR2 (package 08): the alumni weekend was not ticked when cost centres were switched on, so its invoice of 50.00
        // stayed on "General". Given the cost centre "Alumni weekend" later, its lines in open periods move onto it – after
        // the preview "1 line, income 50.00" and the confirmation; the closed 2026 stays.
        $this->example();
        app(CostCenterSwitch::class)->switchOn([$this->camps->id]);
        $closed2026 = $this->lines('2026');
        $alumni = CostCenter::query()->create(['name' => 'Alumni weekend', 'carries' => true]);
        $assign = app(SeriesCostCenter::class);
        $preview = $assign->preview($this->alumni->refresh(), $alumni);
        $this->assertSame(['General', 'Alumni weekend', 1, ['lines' => 1, 'income' => 5000, 'expense' => 0, 'deferred' => 0]],
            [$preview['from']->name, $preview['to'], $preview['events'], $preview['sums']]);
        $this->assertSame(['lines' => 1, 'income' => 5000, 'expense' => 0, 'deferred' => 0], $assign->preview($this->alumni, null)['sums'], 'also for a new cost centre');

        // Without the confirmation nothing changes.
        $this->assertThrows(fn () => $assign->assign($this->alumni, $alumni, false), AccountingException::class, 'moves 1 booking lines');
        $this->assertNull($this->alumni->refresh()->cost_center_id);

        $stale = EventSeries::query()->findOrFail($this->alumni->id); // a second browser: still without a cost centre
        $done = $assign->assign($this->alumni, $alumni, true, $this->admin);
        $this->assertSame([1, 'Alumni weekend'], [$done['lines'], $done['cost_center']]);
        $this->assertSame($alumni->id, $this->alumni->refresh()->cost_center_id);
        $this->assertSame([
            'Food/Summer camp' => 10000,
            'Income from events/Alumni weekend' => -5000,
            'Income from events/Summer camp' => -40000,
            'Insurance/General' => 5000,
            'Prepaid expenses → Accommodation/Summer camp' => 20000,
        ], $this->lines('2027'));
        $this->assertSame($closed2026, $this->lines('2026'));
        $this->assertSame($done['bookings'], AuditEvent::query()->where('action', 'event.series_cost_center_assigned')->sole()->meta['bookings'] ?? null);
        // Twice at once (a double click): the second finds the cost centre and moves nothing.
        $this->assertSame([], $assign->assign($stale, $alumni, true)['bookings']);
        $this->assertSame(2, JournalEntry::query()->where('kind', CostCenterMoves::KIND)->count(), 'the switch and this one');
        $this->assertBalanced();
    }

    public function test_the_form_rest_and_mcp_show_the_preview_and_ask_first(): void
    {
        $this->example();
        app(CostCenterSwitch::class)->switchOn([$this->camps->id]);
        $alumni = CostCenter::query()->create(['name' => 'Alumni weekend', 'carries' => true]);
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        Livewire::test(EditEventSeries::class, ['record' => $this->alumni->id])->fillForm(['cost_center_id' => $alumni->id])
            ->assertSee('With the cost centre “Alumni weekend”, 1 booking lines of its 1 events in open periods move onto it') // the preview
            ->call('save')->assertHasFormErrors(['confirm_move' => 'accepted']);
        $this->assertNull($this->alumni->refresh()->cost_center_id);
        Livewire::test(EditEventSeries::class, ['record' => $this->alumni->id])->fillForm(['cost_center_id' => $alumni->id, 'confirm_move' => true])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame($alumni->id, $this->alumni->refresh()->cost_center_id);
        $this->assertSame(-5000, (int) JournalLine::query()->where('cost_center_id', $alumni->id)->sum('debit_cents') - (int) JournalLine::query()->where('cost_center_id', $alumni->id)->sum('credit_cents'));

        // REST and MCP: 422 with the preview, then with confirm.
        $other = EventSeries::query()->create(['name' => 'Hiking']);
        $hike = Event::query()->create(['title' => 'Hike 2027', 'starts_at' => '2027-04-01 10:00', 'ends_at' => '2027-04-01 16:00', 'event_series_id' => $other->id]);
        $this->invoice($hike, 2500);
        $token = ApiToken::issue($this->admin, 'events', ['events:read', 'events:write'])['plain'];
        $this->withToken($token)->patchJson('/api/v1/event-series/'.$other->id, ['cost_center' => 'Alumni weekend'])->assertUnprocessable()
            ->assertJsonPath('moved', ['lines' => 1, 'income' => 25, 'expense' => 0, 'deferred' => 0]);
        $this->assertNull($other->refresh()->cost_center_id);
        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($this->admin, 'mcp', ['events:read', 'events:write'], mcp: true)['plain'];
        $answer = (string) $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'update_event_series', 'arguments' => ['id' => $other->id, 'cost_center' => 'Alumni weekend', 'confirm' => true]]])->getContent();
        $this->assertStringContainsString('\"lines\":1', $answer);
        $this->assertSame($alumni->id, $other->refresh()->cost_center_id);
        // A series with a cost centre that changes it (73B, package 12c): the same preview, then the lines move back.
        $this->withToken($token)->patchJson('/api/v1/event-series/'.$other->id, ['cost_center' => 'General'])->assertUnprocessable()
            ->assertJsonPath('moved.lines', 1);
        $this->withToken($token)->patchJson('/api/v1/event-series/'.$other->id, ['cost_center' => 'General', 'confirm' => true])->assertOk()->assertJsonPath('moved.lines', 1);
        $this->assertSame(CostCenter::default()->id, $other->refresh()->cost_center_id);
        // The same cost centre again: nothing to move, no confirmation needed.
        $this->withToken($token)->patchJson('/api/v1/event-series/'.$other->id, ['cost_center' => 'General'])->assertOk()->assertJsonPath('moved.lines', 0);
        $this->assertBalanced();
    }

    public function test_a_series_that_changes_its_cost_centre_moves_its_lines_from_the_old_one(): void
    {
        // 73B (package 12c): "Summer camp" books on its cost centre "Summer camp" since switching on; it moves to "Camps". Its lines
        // of 2027 on "Summer camp" move onto "Camps" after the preview (income 400.00, expenses 100.00, the deposit for 2028 of
        // 200.00 still deferred); lines without an event and the closed 2026 stay.
        $this->example();
        app(CostCenterSwitch::class)->switchOn([$this->camps->id]);
        $summer = CostCenter::query()->where('name', 'Summer camp')->firstOrFail();
        $this->assertSame($summer->id, $this->camps->refresh()->cost_center_id);
        $closed2026 = $this->lines('2026');
        $camps = CostCenter::query()->create(['name' => 'Camps', 'carries' => true]);
        $assign = app(SeriesCostCenter::class);
        $preview = $assign->preview($this->camps, $camps);
        $this->assertSame(['Summer camp', 'Camps', 3, ['lines' => 3, 'income' => 40000, 'expense' => 10000, 'deferred' => 20000]],
            [$preview['from']->name, $preview['to'], $preview['events'], $preview['sums']]);

        // The form names the old cost centre and asks for the box.
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        Livewire::test(EditEventSeries::class, ['record' => $this->camps->id])->fillForm(['cost_center_id' => $camps->id])
            ->assertSee('This series books on the cost centre “Summer camp” so far. With the cost centre “Camps”, 3 booking lines of its 3 events in open periods move from “Summer camp” onto it')
            ->call('save')->assertHasFormErrors(['confirm_move' => 'accepted']);
        $this->assertSame($summer->id, $this->camps->refresh()->cost_center_id);
        $stale = EventSeries::query()->findOrFail($this->camps->id); // a second browser: still on "Summer camp"
        Livewire::test(EditEventSeries::class, ['record' => $this->camps->id])->fillForm(['cost_center_id' => $camps->id, 'confirm_move' => true])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame($camps->id, $this->camps->refresh()->cost_center_id);
        $this->assertSame([
            'Food/Camps' => 10000,
            'Income from events/Camps' => -40000,
            'Income from events/General' => -5000,
            'Insurance/General' => 5000,
            'Prepaid expenses → Accommodation/Camps' => 20000,
        ], $this->lines('2027'));
        $this->assertSame($closed2026, $this->lines('2026'));
        $audit = AuditEvent::query()->where('action', 'event.series_cost_center_assigned')->sole();
        $this->assertSame(['Summer camp', 'Camps', 3], [$audit->meta['from'] ?? null, $audit->meta['cost_center'] ?? null, $audit->meta['lines'] ?? null]);
        // The second browser saves the same: the series is read again, nothing moves twice.
        $this->assertSame([], $assign->assign($stale, $camps, true)['bookings']);
        // Back through "a new cost centre with the name of the series": that is "Summer camp", which exists – the preview names it.
        Livewire::test(EditEventSeries::class, ['record' => $this->camps->id])->fillForm(['cost_center_id' => EventSeriesForm::NEW, 'confirm_move' => true])
            ->assertSee('With the cost centre “Summer camp”, 3 booking lines')->call('save')->assertHasNoFormErrors();
        $this->assertSame([$summer->id, 1], [$this->camps->refresh()->cost_center_id, CostCenter::query()->where('name', 'Summer camp')->count()]);
        $this->assertBalanced();
    }

    public function test_the_name_and_the_cost_centre_are_saved_in_one_transaction(): void
    {
        // 76B (package 12c): the booking of the moves fails (here: refused by a listener, as a database error or a refusal of the
        // journal would) – the series keeps its old name, gets no cost centre, and the new cost centre "with the name of the
        // series" is not created. Before, the name was saved first.
        $this->example();
        app(CostCenterSwitch::class)->switchOn([$this->camps->id]);
        $alumni = CostCenter::query()->create(['name' => 'Alumni weekend', 'carries' => true]);
        $centres = CostCenter::query()->count();
        $entries = JournalEntry::query()->count();
        JournalEntry::creating(function (JournalEntry $entry) {
            if ($entry->kind === CostCenterMoves::KIND) {
                throw AccountingException::because('closed', ['period' => '2027']);
            }
        });
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        Livewire::test(EditEventSeries::class, ['record' => $this->alumni->id])
            ->fillForm(['name' => 'Alumni days', 'cost_center_id' => EventSeriesForm::NEW, 'confirm_move' => true])->call('save')
            ->assertNotified('The period 2027 is closed. Reopen it first to change anything in it.');
        $this->assertSame(['Alumni weekend', null], [$this->alumni->refresh()->name, $this->alumni->cost_center_id]);
        $this->assertSame([$centres, $entries], [CostCenter::query()->count(), JournalEntry::query()->count()]);
        $this->assertSame(0, AuditEvent::query()->where('action', 'event.series_cost_center_assigned')->count());

        $token = ApiToken::issue($this->admin, 'events', ['events:read', 'events:write'])['plain'];
        $this->withToken($token)->patchJson('/api/v1/event-series/'.$this->alumni->id, ['name' => 'Alumni days', 'cost_center' => $alumni->id, 'confirm' => true])
            ->assertUnprocessable()->assertJsonPath('message', 'The period 2027 is closed. Reopen it first to change anything in it.');
        $this->assertSame(['Alumni weekend', null], [$this->alumni->refresh()->name, $this->alumni->cost_center_id]);
        $this->assertSame($entries, JournalEntry::query()->count());
    }

    /** @return array<string, int> "account" => cents of the income and expenditure account of a period, per cost centre (null: all) */
    private function cash(string $period, ?CostCenter $center): array
    {
        $totals = app(AnnualReports::class)->totals(app(CashFlows::class)->between(Period::query()->where('name', $period)->firstOrFail()->starts_on,
            Period::query()->where('name', $period)->firstOrFail()->ends_on)['flows'], $center);
        $names = [];
        foreach (array_filter($totals, fn (int $cents) => $cents !== 0) as $key => $cents) {
            $names[str_starts_with($key, 'r:') ? Account::query()->whereKey((int) substr($key, 2))->firstOrFail()->name : $key] = $cents;
        }
        ksort($names);

        return $names;
    }

    public function test_the_income_and_expenditure_account_per_cost_centre_follows_the_moves(): void
    {
        // PR5 (package 08): money with an event follows the cost centre of its series. Of the camp invoice of 400.00, 300.00
        // are paid before cost centres are switched on and 100.00 after; the food of 100.00 was paid in cash before. After
        // switching on, the income and expenditure account of "Summer camp" shows all of it, as the income statement does.
        $this->example();
        $invoice = Invoice::query()->where('event_id', $this->camp2027->id)->sole();
        app(Payments::class)->record($invoice, 30000, Carbon::parse('2027-03-04'));
        $this->assertSame(['Food' => -10000, 'Income from events' => 30000, 'Insurance' => -5000], array_diff_key($this->cash('2027', CostCenter::default()), ['Accommodation' => 0]));

        app(CostCenterSwitch::class)->switchOn([$this->camps->id]);
        $camp = CostCenter::query()->where('name', 'Summer camp')->sole();
        $this->travelTo(Carbon::parse('2027-04-01 10:00'));
        app(Payments::class)->record($invoice->refresh(), 10000, Carbon::parse('2027-04-01'));

        // The deposit for 2028 (200.00, paid in March) is expenditure of the year it was paid and follows its event as well.
        $this->assertSame(['Accommodation' => -20000, 'Food' => -10000, 'Income from events' => 40000], $this->cash('2027', $camp));
        $this->assertSame(['Insurance' => -5000], $this->cash('2027', CostCenter::default()), 'without an event: stays');
        $all = $this->cash('2027', null);
        $this->assertSame(['Accommodation' => -20000, 'Food' => -10000, 'Income from events' => 40000, 'Insurance' => -5000], array_intersect_key($all, array_flip(['Accommodation', 'Food', 'Income from events', 'Insurance'])),
            'the total of all cost centres does not change');
        // The closed 2026: as it was closed.
        $this->assertSame([], $this->cash('2026', $camp));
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

    /**
     * Review 0.42 (F1): the series the events go into is locked and read again when deleting – a cost centre changed since the
     * preview is the one the lines move onto, a series deleted meanwhile stops the deletion.
     */
    public function test_deleting_a_series_takes_the_target_series_as_it_is_now(): void
    {
        $this->example();
        app(CostCenterSwitch::class)->switchOn();
        $stale = $this->alumni->refresh(); // as the dialog loaded it: cost centre "Alumni weekend"
        $projects = app(CostCenters::class)->forSeries('Projects');
        EventSeries::query()->whereKey($this->alumni->id)->update(['cost_center_id' => $projects->id]); // changed meanwhile

        $gone = EventSeries::query()->create(['name' => 'Gone']);
        $staleGone = $gone->refresh();
        $gone->delete();
        $this->assertThrows(fn () => app(SeriesDeletion::class)->delete($this->camps->refresh(), $staleGone), AccountingException::class, 'no longer exists');
        $this->assertNotNull(EventSeries::query()->find($this->camps->id), 'nothing deleted');
        $this->assertSame($this->camps->id, $this->camp2027->refresh()->event_series_id);

        $done = app(SeriesDeletion::class)->delete($this->camps->refresh(), $stale);
        $this->assertSame('Projects', $done['cost_center']);
        $this->assertSame($projects->id, $this->camp2027->refresh()->costCenterId());
        $this->assertSame(-40000, $this->lines('2027')['Income from events/Projects'] ?? null, 'the lines follow the cost centre the events book on now');
        $this->assertArrayNotHasKey('Income from events/Summer camp', $this->lines('2027'));
        $this->assertBalanced();
    }

    /**
     * Review 0.42 (F2): two requests switching on at once – the second read "off" before the first was saved. The switch is
     * locked and read again in the transaction: the second is refused, nothing is created, moved or logged twice.
     */
    public function test_switching_on_twice_at_once_switches_on_once(): void
    {
        $this->example();
        $this->assertFalse(Accounting::costCenters()); // the second request reads "off" now …
        $cache = new \ReflectionProperty(Settings::class, 'cache');
        $before = $cache->getValue();
        app(CostCenterSwitch::class)->switchOn(); // … while the first one switches on
        $moves = JournalEntry::query()->where('kind', CostCenterMoves::KIND)->count();
        $cache->setValue(null, $before);
        $this->assertFalse(Accounting::costCenters(), 'what the second request read');

        $this->assertThrows(fn () => app(CostCenterSwitch::class)->switchOn(), AccountingException::class, 'switched on already');
        $this->assertSame($moves, JournalEntry::query()->where('kind', CostCenterMoves::KIND)->count());
        $this->assertSame(1, AuditEvent::query()->where('action', 'cost_center.switched_on')->count());
        $this->assertTrue(Accounting::costCenters());
        $this->assertBalanced();
    }

    /** @param  list<string>  $scopes */
    private function mcp(array $scopes): \Closure
    {
        Settings::set('ai_processing', 'non_confidential');
        $token = ApiToken::issue($this->admin, 'assistant', $scopes, true)['plain'];

        return fn (string $name, array $arguments) => (array) json_decode((string) $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]])->assertOk()->json('result.content.0.text'), true);
    }

    public function test_rest_and_mcp_switch_on_with_a_preview_and_delete_a_series(): void
    {
        $this->example();
        $settings = ApiToken::issue($this->admin, 'test', ['settings:write'])['plain'];
        $finance = ApiToken::issue($this->admin, 'test', ['finance:read', 'finance:write', 'events:write'])['plain'];
        // The plain switch would skip the preview: refused while there is something to do.
        $this->withToken($settings)->patchJson('/api/v1/settings', ['use_cost_centers' => true])->assertJsonValidationErrors('use_cost_centers');
        $this->assertFalse(Accounting::costCenters());
        // N5: the switch is in the accounting settings – finance:write may use it as well as settings:write, nothing less.
        $events = ApiToken::issue($this->admin, 'test', ['finance:read', 'events:write'])['plain'];
        $this->withToken($events)->getJson('/api/v1/accounting/cost-centers/switch-on')->assertForbidden();
        $this->withToken($events)->postJson('/api/v1/accounting/cost-centers/switch-on')->assertForbidden();
        $this->withToken($finance)->getJson('/api/v1/accounting/cost-centers/switch-on')->assertOk();

        $preview = $this->withToken($settings)->getJson('/api/v1/accounting/cost-centers/switch-on?'.http_build_query(['create' => [$this->camps->id]]))->assertOk();
        $preview->assertJsonPath('data.use_cost_centers', false)->assertJsonPath('data.total.lines', 3)->assertJsonPath('data.total.income', 400)->assertJsonPath('data.bookings', 1);
        $this->assertSame([['Alumni weekend', false, null], ['Summer camp', true, 'Summer camp']], array_map(fn (array $r) => [$r['name'], $r['create'], $r['cost_center']], (array) $preview->json('data.series')));
        $this->assertSame(0, JournalEntry::query()->where('kind', CostCenterMoves::KIND)->count(), 'the preview changes nothing');
        $this->withToken($settings)->postJson('/api/v1/accounting/cost-centers/switch-on', ['create' => [999]])->assertJsonValidationErrors('create.0');

        $call = $this->mcp(['settings:write', 'events:write']);
        $this->assertSame(4, $call('cost_centers_switch_on_preview', [])['data']['total']['lines'] ?? null);
        $done = $call('switch_on_cost_centers', ['create' => [$this->camps->id, $this->alumni->id]]);
        $this->assertSame([true, 4], [$done['data']['use_cost_centers'] ?? null, $done['data']['lines'] ?? null]);
        $this->assertTrue(Accounting::costCenters());
        $this->withToken($settings)->postJson('/api/v1/accounting/cost-centers/switch-on')->assertStatus(409);

        // Deleting a series: the preview, then DELETE with into; events:read is not enough.
        $reader = ApiToken::issue($this->admin, 'test', ['events:read'])['plain'];
        $this->withToken($reader)->deleteJson("/api/v1/event-series/{$this->alumni->id}")->assertForbidden();
        $this->withToken($finance)->getJson("/api/v1/event-series/{$this->alumni->id}/deletion?into={$this->alumni->id}")->assertJsonValidationErrors('into');
        $this->withToken($finance)->getJson("/api/v1/event-series/{$this->alumni->id}/deletion")->assertOk()
            ->assertJsonPath('data.events', 1)->assertJsonPath('data.from', 'Alumni weekend')->assertJsonPath('data.to', 'General')->assertJsonPath('data.lines', 1)->assertJsonPath('data.income', 50);
        $this->assertSame('Summer camp', $call('preview_event_series_deletion', ['series' => $this->alumni->id, 'into' => $this->camps->id])['data']['to'] ?? null);
        $deleted = $call('delete_event_series', ['series' => $this->alumni->id, 'into' => $this->camps->id]);
        $this->assertSame([true, 1, 'Summer camp'], [$deleted['data']['deleted'] ?? null, $deleted['data']['events'] ?? null, $deleted['data']['cost_center'] ?? null]);
        $this->assertSame($this->camps->id, $this->weekend->refresh()->event_series_id);
        $this->assertSame(-45000, $this->lines('2027')['Income from events/Summer camp'] ?? null);
        $this->withToken($finance)->deleteJson("/api/v1/event-series/{$this->camps->id}")->assertOk()->assertJsonPath('data.cost_center', 'General');
        $this->assertSame(0, EventSeries::query()->count());
        $this->assertBalanced();
    }

    public function test_the_global_settings_switch_on_with_the_list_of_series_and_the_preview(): void
    {
        $this->example();
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        $preview = AccountingSettingsPage::previewText(app(CostCenterSwitch::class)->preview([$this->camps->id]));
        $this->assertStringContainsString('“Summer camp”: 3 lines – income '.Money::format(40000).', expenses '.Money::format(10000).', deposits still deferred '.Money::format(20000), $preview);
        $this->assertStringContainsString('stay on the standard cost centre “General”', $preview);
        $this->assertStringContainsString('No booking line moves', AccountingSettingsPage::previewText(app(CostCenterSwitch::class)->preview([])));
        // Feedback round 02e: a toggle in the section Accounting; switching it on opens the set-up dialog.
        Livewire::test(AccountingSettingsPage::class)->assertFormFieldVisible('use_cost_centers')->assertSet('data.use_cost_centers', false)
            ->set('data.use_cost_centers', true)->assertActionMounted('switchOnCostCenters')->assertActionDataSet(['create' => [$this->camps->id, $this->alumni->id]])
            ->setActionData(['create' => [$this->camps->id]])->callMountedAction()->assertHasNoActionErrors();
        $this->assertTrue(Accounting::costCenters());
        $this->assertSame([true, false], [$this->camps->refresh()->cost_center_id !== null, $this->alumni->refresh()->cost_center_id !== null]);
        Livewire::test(AccountingSettingsPage::class)->assertFormFieldVisible('use_cost_centers')->assertSet('data.use_cost_centers', true)->assertActionHidden('switchOnCostCenters');
        $this->assertBalanced();
    }

    public function test_cancelling_the_set_up_dialog_lets_the_toggle_spring_back_and_saves_nothing(): void
    {
        $this->example();
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        Livewire::test(AccountingSettingsPage::class)->set('data.use_cost_centers', true)->assertActionMounted('switchOnCostCenters')
            ->unmountAction()->assertSet('data.use_cost_centers', false);
        $this->assertFalse(Accounting::costCenters());
        $this->assertSame([null, null], [$this->camps->refresh()->cost_center_id, $this->alumni->refresh()->cost_center_id]);

        // Only the dialog switches them on: undoing a switch-off while there is something to set up is refused too.
        $this->expectException(AccountingException::class);
        Accounting::setCostCenters(true, 'test');
    }
}

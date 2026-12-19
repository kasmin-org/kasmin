<?php

namespace Tests\Feature\Accounting;

use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Support\RecurrenceActions;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Balances;
use App\Support\Accounting\Closing;
use App\Support\Accounting\Deferrals;
use App\Support\Accounting\Money;
use App\Support\Accounting\Periods;
use App\Support\Accounting\SupplierInvoices;
use App\Support\Events\Cancellation;
use App\Support\Finance\Invoices;
use App\Support\Finance\Organisations;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Support\WholeAccounting;
use Tests\TestCase;

/**
 * Q36 (0.42): cancelling an event asks "Book deposits into the result now?" – the deposits deferred for it, each with a tick.
 * The ticked ones go into the result on their account and cost centre, the others stay deferred and held; "Take place after
 * all" takes the hold back. The example of docs/admin/calendar.md and accounting.md.
 */
class EventCancellationTest extends TestCase
{
    use RefreshDatabase;
    use WholeAccounting;

    private Person $admin;

    private Event $camp;

    private CostCenter $center;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-10 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('use_accounting', '1');
        Settings::set('use_cost_centers', '1');
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'ada@example.org');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $this->center = CostCenter::query()->create(['name' => 'Summer camp', 'carries' => true]);
        Period::query()->each(fn (Period $p) => $p->costCenters()->syncWithoutDetaching([$this->center->id]));
        $series = EventSeries::query()->create(['name' => 'Summer camps', 'cost_center_id' => $this->center->id]);
        $this->camp = Event::query()->create(['title' => 'Summer camp 2028', 'starts_at' => '2028-07-17 10:00', 'ends_at' => '2028-07-24 16:00', 'event_series_id' => $series->id, 'status' => 'open']);
        // A deposit of 1,000.00 for the camp house and 400.00 invoiced to a payer – both for the camp of 2028.
        $lodge = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Hillside Lodge']);
        $house = app(SupplierInvoices::class)->enter($lodge, ['number' => 'H-2028', 'issued_on' => '2027-03-10', 'amount_cents' => 100000,
            'account_id' => $this->accommodation()->id, 'event_id' => $this->camp->id, 'text' => 'Deposit camp house 2028']);
        app(SupplierInvoices::class)->pay([$house], Account::system('bank'), '2027-03-10', sepa: false);
        $draft = app(Invoices::class)->single(Person::factory()->create(), [['description' => 'Deposit camp 2028', 'amount_cents' => 40000,
            'revenue_account_id' => Account::system('event_income')->id, 'cost_center_id' => $this->center->id]]);
        $draft->update(['event_id' => $this->camp->id]);
        app(Invoices::class)->issue($draft);
    }

    private function accommodation(): Account
    {
        return Account::query()->where('name', 'Accommodation')->firstOrFail();
    }

    private function key(Account $account): string
    {
        return Deferrals::key(['account_id' => $account->id, 'cost_center_id' => $this->center->id]);
    }

    private function balance(string $key): int
    {
        return app(Balances::class)->account(Account::system($key), '2099-12-31');
    }

    private function assertBalanced(): void
    {
        $this->assertSame((int) JournalLine::query()->sum('debit_cents'), (int) JournalLine::query()->sum('credit_cents'), 'debit = credit');
    }

    public function test_cancelling_books_the_ticked_deposits_into_the_result_and_holds_the_others(): void
    {
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        $deposits = app(Cancellation::class)->deposits($this->camp);
        $this->assertSame([[$this->key($this->accommodation()), 100000], [$this->key(Account::system('event_income')), -40000]],
            array_map(fn (array $d) => [$d['key'], $d['balance']], $deposits));

        // The dialog lists both with a tick (none ticked); the day and reason appear once one is ticked.
        $this->travelTo(Carbon::parse('2027-04-02 10:00'));
        $this->assertSame([$this->key($this->accommodation()) => 'Prepaid expenses → Accommodation (Summer camp): '.Money::format(100000),
            $this->key(Account::system('event_income')) => 'Deferred income → Income from events (Summer camp): '.Money::format(40000)], RecurrenceActions::depositOptions($this->camp));
        Livewire::test(EditEvent::class, ['record' => $this->camp->getRouteKey()])->mountAction('cancel_event')
            ->setActionData(['deposits' => [$this->key($this->accommodation())], 'date' => '2027-04-01', 'reason' => 'Camp cancelled, the deposit is lost', 'confirm' => 'cancel'])
            ->callMountedAction()->assertHasNoActionErrors();

        $this->camp->refresh();
        $this->assertSame(['cancelled', true], [$this->camp->status, $this->camp->deferrals_held]);
        $entry = JournalEntry::query()->where('kind', 'deferral_manual')->with('lines.account')->sole();
        $this->assertSame('2027-04-01', $entry->date->toDateString());
        $this->assertSame([[100000, 'Accommodation', $this->center->id]], $entry->lines->filter(fn ($l) => $l->debit_cents > 0)->map(fn ($l) => [$l->debit_cents, $l->account?->name, $l->cost_center_id])->values()->all());
        $this->assertSame([0, -40000], [$this->balance('prepaid_expenses'), $this->balance('deferred_income')], 'the income stays deferred and held');
        $this->assertSame(['Camp cancelled, the deposit is lost'], [AuditEvent::query()->where('action', 'deferral.written_off')->sole()->meta['reason'] ?? null]);
        $this->assertSame(1, AuditEvent::query()->where('action', 'event.cancelled')->count());
        $this->assertBalanced();

        // Held: neither the nightly run nor the new period moves the rest.
        $this->travelTo(Carbon::parse('2028-01-05 10:00'));
        app(Closing::class)->close(Period::query()->where('name', '2027')->firstOrFail());
        app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        $this->assertSame(0, JournalEntry::query()->where('kind', 'deferral')->count());

        // Take place after all: the hold goes, the rest is moved into the period of the camp; what was booked into the result stays.
        Livewire::test(EditEvent::class, ['record' => $this->camp->getRouteKey()])->callAction('reinstate_event', data: ['status' => 'open'])->assertHasNoActionErrors();
        $this->assertSame(['open', false], [$this->camp->refresh()->status, $this->camp->deferrals_held]);
        $this->assertSame([0, 0, 1], [$this->balance('prepaid_expenses'), $this->balance('deferred_income'), JournalEntry::query()->where('kind', 'deferral_manual')->count()]);
        $this->assertSame('2028-01-01', JournalEntry::query()->where('kind', 'deferral')->sole()->date->toDateString());
        $this->assertBalanced();
    }

    public function test_without_a_tick_the_deposits_stay_held_and_a_day_without_an_open_period_changes_nothing(): void
    {
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        // A day after the last period: refused, the event is not cancelled either.
        $this->assertThrows(fn () => app(Cancellation::class)->cancel($this->camp, [$this->key($this->accommodation())], '2028-02-01', 'Lost'), AccountingException::class);
        $this->assertSame(['open', false], [$this->camp->refresh()->status, $this->camp->deferrals_held]);
        // A deposit that is not deferred for the event is refused.
        $this->assertThrows(fn () => app(Cancellation::class)->cancel($this->camp, ['999:'], '2027-03-10', 'Lost'), AccountingException::class, 'Not a deposit');

        Livewire::test(EditEvent::class, ['record' => $this->camp->getRouteKey()])->callAction('cancel_event', data: ['deposits' => [], 'confirm' => 'cancel'])->assertHasNoActionErrors();
        $this->assertSame(['cancelled', true], [$this->camp->refresh()->status, $this->camp->deferrals_held]);
        $this->assertSame([100000, -40000, 0], [$this->balance('prepaid_expenses'), $this->balance('deferred_income'), JournalEntry::query()->where('kind', 'deferral_manual')->count()]);
        $this->assertThrows(fn () => app(Cancellation::class)->cancel($this->camp->refresh()), AccountingException::class, 'cancelled already');
    }

    public function test_somebody_without_finance_edit_cancels_and_only_sees_the_hint(): void
    {
        $organiser = Person::factory()->create(['first_name' => 'Olli', 'birth_date' => '1990-01-01']);
        $organiser->roleAssignments()->create(['role_id' => Role::query()->where('key', 'event_organiser')->value('id')]);
        $this->camp->forceFill(['organiser_id' => $organiser->id])->saveQuietly();
        $this->actingAs(self::loginAddress($organiser->id, 'olli@example.org'))->withSession(['two_factor_passed' => true]);
        Livewire::test(EditEvent::class, ['record' => $this->camp->getRouteKey()])->mountAction('cancel_event')
            ->setActionData(['deposits' => [$this->key($this->accommodation())], 'confirm' => 'Cancel '])->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame(['cancelled', true, 0], [$this->camp->refresh()->status, $this->camp->deferrals_held, JournalEntry::query()->where('kind', 'deferral_manual')->count()]);
    }

    /**
     * Review 0.35, K2: with cancel_registrations the registrations still in the event are cancelled too (no mail "Cancellation
     * confirmed", no place offered) and its open invoices are cancelled with a credit note; with open invoices that needs
     * finance:write (REST, MCP) or Finance: edit (the dialog). Without the option nothing of it changes.
     */
    public function test_cancelling_can_cancel_the_registrations_and_the_open_invoices(): void
    {
        $this->camp->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 1]);
        $kim = Person::factory()->create(['first_name' => 'Kim', 'birth_date' => '2016-01-01']);
        $lou = Person::factory()->create(['first_name' => 'Lou', 'birth_date' => '2016-01-01']);
        $registered = Participation::query()->create(['event_id' => $this->camp->id, 'person_id' => $kim->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);
        $waiting = Participation::query()->create(['event_id' => $this->camp->id, 'person_id' => $lou->id, 'role_key' => 'child', 'status' => 'waitlist', 'registered_at' => now()]);
        $invoice = Invoice::query()->where('event_id', $this->camp->id)->where('type', 'invoice')->sole();
        $url = "/api/v1/events/{$this->camp->public_id}/cancel";

        $events = ApiToken::issue($this->admin, 'test', ['events:write'])['plain'];
        $this->withToken($events)->postJson($url, ['confirm' => true, 'cancel_registrations' => true])->assertForbidden();
        $this->assertSame('open', $this->camp->refresh()->status);

        $finance = ApiToken::issue($this->admin, 'test', ['events:write', 'finance:write'])['plain'];
        $this->withToken($finance)->postJson($url, ['confirm' => true, 'cancel_registrations' => true, 'notify' => false])->assertOk()
            ->assertJsonPath('data.registrations_cancelled', 2)->assertJsonPath('data.invoices_cancelled', 1);
        $this->assertSame(['cancelled', 'cancelled'], [$registered->refresh()->status, $waiting->refresh()->status]);
        $this->assertSame('Event cancelled', $registered->cancel_reason);
        $this->assertSame('cancelled', $invoice->refresh()->status);
        $this->assertSame(-40000, Invoice::query()->where('corrects_id', $invoice->id)->where('type', 'credit_note')->sole()->total_cents);
        $this->assertSame(0, OutgoingMail::query()->count(), 'no mail "Cancellation confirmed", no offer');
        $this->assertBalanced();
    }

    public function test_without_the_option_registrations_and_invoices_stay(): void
    {
        $this->camp->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 5]);
        $kim = Participation::query()->create(['event_id' => $this->camp->id, 'person_id' => Person::factory()->create()->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);
        $done = app(Cancellation::class)->cancel($this->camp);
        $this->assertSame([0, 0, 'registered', 'issued'], [$done['registrations_cancelled'], $done['invoices_cancelled'], $kim->refresh()->status,
            Invoice::query()->where('event_id', $this->camp->id)->where('type', 'invoice')->sole()->status]);
    }

    /**
     * Review 0.42 (F4): the deposits are named as GET /accounting/deferrals lists them – a line sent as it is (its "account" is
     * the deferral account, "real_account" the one that counts), or {real_account, cost_center} with ids, also via MCP.
     */
    public function test_rest_and_mcp_take_the_deposits_as_the_list_names_them(): void
    {
        $token = ApiToken::issue($this->admin, 'test', ['events:write', 'finance:write', 'finance:read', 'approvals:decide'])['plain'];
        $line = collect((array) $this->withToken($token)->getJson('/api/v1/accounting/deferrals')->json('data.0.lines'))->firstWhere('real_account.name', 'Accommodation');
        $this->assertSame('Prepaid expenses', $line['account']['name'] ?? null);
        $this->withToken($token)->postJson("/api/v1/events/{$this->camp->public_id}/cancel", ['deposits_into_result' => [$line], 'date' => '2027-03-20', 'reason' => 'Lost', 'confirm' => true])
            ->assertOk()->assertJsonPath('data.booking.kind', 'deferral_manual');
        $this->assertSame([0, -40000], [$this->balance('prepaid_expenses'), $this->balance('deferred_income')], 'only the deposit of the line');
        $this->withToken($token)->postJson("/api/v1/events/{$this->camp->public_id}/reinstate", ['status' => 'open'])->assertOk();

        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($this->admin, 'assistant', ['events:write', 'finance:write', 'approvals:decide'], true)['plain'];
        $result = (array) json_decode((string) $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'cancel_event', 'arguments' => ['event' => $this->camp->public_id,
                'deposits_into_result' => [['real_account' => Account::system('event_income')->id, 'cost_center' => $this->center->id]], 'date' => '2027-03-21', 'reason' => 'Refunded elsewhere', 'confirm' => true]]])
            ->assertOk()->json('result.content.0.text'), true);
        $this->assertSame('cancelled', $result['data']['event']['status'] ?? null);
        $this->assertSame([0, 0], [$this->balance('prepaid_expenses'), $this->balance('deferred_income')]);
        $this->assertBalanced();
    }

    public function test_rest_and_mcp_cancel_with_the_deposits_chosen(): void
    {
        $events = ApiToken::issue($this->admin, 'test', ['events:write'])['plain'];
        $finance = ApiToken::issue($this->admin, 'test', ['events:write', 'finance:write', 'finance:read'])['plain'];
        $both = ApiToken::issue($this->admin, 'test', ['events:write', 'finance:write', 'finance:read', 'approvals:decide'])['plain'];
        $url = "/api/v1/events/{$this->camp->public_id}/cancel";
        $deposit = ['account' => $this->accommodation()->id, 'cost_center' => $this->center->id];
        $this->withToken($events)->postJson($url, ['deposits_into_result' => [$deposit], 'reason' => 'Lost'])->assertForbidden();
        // A decision about money (PA2): finance:write alone does not book deposits into the result.
        $this->withToken($finance)->postJson($url, ['deposits_into_result' => [$deposit], 'reason' => 'Lost'])->assertForbidden()
            ->assertJsonPath('message', 'Releasing money needs the scope approvals:decide in addition to finance:write: booking deposits into the result.');
        $this->withToken($both)->postJson($url, ['deposits_into_result' => [$deposit]])->assertJsonValidationErrors('reason');
        $this->withToken($both)->postJson($url, ['deposits_into_result' => 'some'])->assertJsonValidationErrors('deposits_into_result');
        $this->withToken($both)->postJson($url, ['deposits_into_result' => [['account' => 999, 'cost_center' => null]], 'reason' => 'Lost'])->assertStatus(422);
        $this->assertSame('open', $this->camp->refresh()->status, 'nothing changed');
        // The keys are those of GET /accounting/deferrals.
        $line = collect((array) $this->withToken($both)->getJson('/api/v1/accounting/deferrals')->json('data.0.lines'))->firstWhere('real_account.name', 'Accommodation');
        $this->assertSame([$deposit['account'], $deposit['cost_center']], [$line['real_account']['id'] ?? null, $line['cost_center']['id'] ?? null]);
        $done = $this->withToken($both)->postJson($url, ['deposits_into_result' => [$deposit], 'date' => '2027-03-20', 'reason' => 'Lost', 'confirm' => true])->assertOk();
        $done->assertJsonPath('data.event.status', 'cancelled')->assertJsonPath('data.deposits_held', true)->assertJsonPath('data.booking.kind', 'deferral_manual')->assertJsonPath('data.booking.date', '2027-03-20');
        $this->withToken($both)->postJson($url, ['confirm' => true])->assertStatus(422);

        // Taking place again (POST reinstate, 88B – never a PATCH of the status) takes the hold back; cancelling is never a PATCH
        // of the status (45B).
        $this->withToken($events)->patchJson("/api/v1/events/{$this->camp->public_id}", ['status' => 'open'])->assertStatus(422);
        $this->assertTrue($this->camp->refresh()->deferrals_held);
        $this->withToken($events)->postJson("/api/v1/events/{$this->camp->public_id}/reinstate", ['status' => 'open'])->assertOk()->assertJsonPath('data.status', 'open');
        $this->assertFalse($this->camp->refresh()->deferrals_held);
        $this->withToken($events)->patchJson("/api/v1/events/{$this->camp->public_id}", ['status' => 'cancelled'])->assertStatus(422);
        $this->assertFalse($this->camp->refresh()->deferrals_held);

        // MCP: all deposits at once.
        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($this->admin, 'assistant', ['events:write', 'finance:write', 'approvals:decide'], true)['plain'];
        $result = (array) json_decode((string) $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'cancel_event',
                'arguments' => ['event' => $this->camp->public_id, 'deposits_into_result' => ['all'], 'date' => '2027-03-21', 'reason' => 'Camp cancelled', 'confirm' => true]]])->assertOk()->json('result.content.0.text'), true);
        $this->assertSame('cancelled', $result['data']['event']['status'] ?? null);
        $this->assertSame([0, 0], [$this->balance('prepaid_expenses'), $this->balance('deferred_income')]);
        $this->assertBalanced();
    }
}

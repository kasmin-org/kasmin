<?php

namespace Tests\Feature\Accounting;

use App\Filament\Resources\EventSeries\Pages\CreateEventSeries;
use App\Filament\Resources\EventSeries\Pages\EditEventSeries;
use App\Filament\Resources\EventSeries\Pages\ListEventSeries;
use App\Filament\Resources\EventSeries\Schemas\EventSeriesForm;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Periods;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\WholeAccounting;
use Tests\TestCase;

/**
 * 0.33: a new event series gets a cost centre with its name (or one that exists); its events book on it. There is no
 * cost centre per event.
 */
class EventSeriesCostCentersTest extends TestCase
{
    use RefreshDatabase;
    use WholeAccounting;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'ada@example.org');
        Settings::set('use_cost_centers', '1');
    }

    public function test_a_new_series_gets_a_cost_centre_with_its_name_active_in_the_open_periods(): void
    {
        $period = app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        Livewire::test(CreateEventSeries::class)->assertFormSet(['cost_center_id' => EventSeriesForm::NEW])
            ->fillForm(['name' => 'Summer camp'])->call('create')->assertHasNoFormErrors();
        $series = EventSeries::query()->where('name', 'Summer camp')->sole();
        $center = CostCenter::query()->where('name', 'Summer camp')->sole();
        $this->assertSame($center->id, $series->cost_center_id);
        $this->assertTrue($center->carries);
        $this->assertTrue($period->costCenters()->whereKey($center->id)->exists(), 'active in the open periods');

        // An event of the series books on it: there is no cost centre per event.
        $event = Event::query()->create(['title' => 'Camp 2027', 'starts_at' => '2027-07-01 10:00', 'ends_at' => '2027-07-08 16:00', 'event_series_id' => $series->id]);
        $this->assertSame($center->id, $event->costCenterId());
        $this->assertSame($center->id, app(ExpenseClaims::class)->costCenterFor($event, CostCenter::default()->id), 'the event wins over a chosen one');

        // A second series can share the cost centre; the same name in another case is the same cost centre.
        Livewire::test(CreateEventSeries::class)->fillForm(['name' => 'Summer camp juniors', 'cost_center_id' => $center->id])->call('create')->assertHasNoFormErrors();
        Livewire::test(CreateEventSeries::class)->fillForm(['name' => 'SUMMER CAMP'])->call('create')->assertHasNoFormErrors();
        // The names compared in PHP: MariaDB/MySQL compare text without upper and lower case ("SUMMER CAMP" = "Summer camp").
        $others = EventSeries::query()->orderBy('id')->get()->filter(fn (EventSeries $s) => $s->name !== 'Summer camp');
        $this->assertSame(['Summer camp juniors', 'SUMMER CAMP'], $others->pluck('name')->values()->all());
        $this->assertSame([$center->id, $center->id], $others->pluck('cost_center_id')->values()->all());
        $this->assertSame(2, CostCenter::query()->count(), 'General and Summer camp');

        // Editing: "new" makes the cost centre of the name, or another one is chosen.
        $old = EventSeries::query()->create(['name' => 'Alumni weekend']);
        Livewire::test(EditEventSeries::class, ['record' => $old->getRouteKey()])->fillForm(['cost_center_id' => EventSeriesForm::NEW])->call('save')->assertHasNoFormErrors();
        $this->assertSame('Alumni weekend', $old->refresh()->costCenter?->name);
    }

    public function test_without_cost_centres_or_without_accounting_the_field_is_hidden_and_nothing_is_created(): void
    {
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        Settings::set('use_cost_centers', '0');
        Livewire::test(CreateEventSeries::class)->assertFormFieldHidden('cost_center_id')->fillForm(['name' => 'Summer camp'])->call('create')->assertHasNoFormErrors();
        Settings::set('use_cost_centers', '1');
        Settings::set('use_accounting', '0');
        Livewire::test(CreateEventSeries::class)->assertFormFieldHidden('cost_center_id')->fillForm(['name' => 'Alumni weekend'])->call('create')->assertHasNoFormErrors();
        $this->assertSame([null, null], EventSeries::query()->orderBy('id')->pluck('cost_center_id')->all());
        $this->assertSame(1, CostCenter::query()->count());
    }

    public function test_a_series_whose_events_book_on_its_cost_centre_is_deleted_only_with_the_dialog(): void
    {
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        Livewire::test(CreateEventSeries::class)->fillForm(['name' => 'Hiking'])->call('create')->assertHasNoFormErrors();
        Livewire::test(CreateEventSeries::class)->fillForm(['name' => 'Empty'])->call('create')->assertHasNoFormErrors();
        Livewire::test(CreateEventSeries::class)->fillForm(['name' => 'Walks'])->call('create')->assertHasNoFormErrors();
        $hiking = EventSeries::query()->where('name', 'Hiking')->sole();
        $empty = EventSeries::query()->where('name', 'Empty')->sole();
        $walks = EventSeries::query()->where('name', 'Walks')->sole();
        $event = Event::query()->create(['title' => 'Hike 2027', 'starts_at' => '2027-07-01 10:00', 'ends_at' => '2027-07-02 16:00', 'event_series_id' => $hiking->id]);

        // Deleting several at once leaves a series whose events book on its cost centre; so does deleting it without the dialog.
        Livewire::test(ListEventSeries::class)->callTableBulkAction('delete', [$hiking, $empty]);
        $this->assertSame(['Hiking', 'Walks'], EventSeries::query()->orderBy('name')->pluck('name')->all(), 'only the one without events is deleted');
        $this->assertThrows(fn () => $hiking->delete(), AccountingException::class, 'move them to another series first');
        $this->assertSame($hiking->cost_center_id, $event->refresh()->costCenterId());

        // The dialog asks where the events go – no series (the standard cost centre, preselected) or another series.
        Livewire::test(EditEventSeries::class, ['record' => $hiking->id])->assertActionVisible('delete')
            ->mountAction('delete')->assertActionDataSet(['into' => null])
            ->setActionData(['into' => $walks->id])->callMountedAction()->assertHasNoActionErrors();
        $this->assertFalse(EventSeries::query()->whereKey($hiking->id)->exists());
        $this->assertSame([$walks->id, $walks->cost_center_id], [$event->refresh()->event_series_id, $event->costCenterId()]);
    }

    public function test_a_new_cost_centre_of_a_series_counts_from_now_on_and_moves_nothing(): void
    {
        // The series "Hiking" booked 61.70 for material on "General" while it had no cost centre. It gets "Hiking" (form),
        // later the series is deleted: the booking stays on "General" each time, and no booking is added.
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $this->travelTo('2027-06-01 10:00');
        $series = EventSeries::query()->create(['name' => 'Hiking']);
        $event = Event::query()->create(['title' => 'Hike 2027', 'starts_at' => '2027-05-01 10:00', 'ends_at' => '2027-05-02 16:00', 'event_series_id' => $series->id]);
        $material = Account::query()->where('name', 'Material')->firstOrFail();
        app(Journal::class)->post(['date' => '2027-05-03', 'text' => 'Craft material'], [
            ['account' => $material, 'debit' => 6170, 'event' => $event], ['account' => 'bank', 'credit' => 6170]]);
        $on = fn (CostCenter $center): int => (int) JournalLine::query()->where('account_id', $material->id)->where('cost_center_id', $center->id)->sum('debit_cents');
        $general = CostCenter::default();

        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        Livewire::test(EditEventSeries::class, ['record' => $series->getRouteKey()])->fillForm(['cost_center_id' => EventSeriesForm::NEW])->call('save')->assertHasNoFormErrors();
        $hiking = CostCenter::query()->where('name', 'Hiking')->sole();
        $this->assertSame($hiking->id, $event->refresh()->costCenterId(), 'the next booking of the event goes on it');
        $this->assertSame([6170, 0, 1], [$on($general), $on($hiking), JournalEntry::query()->count()]);

        Livewire::test(EditEventSeries::class, ['record' => $series->getRouteKey()])->mountAction('delete')->callMountedAction()->assertHasNoActionErrors();
        $this->assertNull($event->refresh()->event_series_id);
        $this->assertSame([6170, 0, 1], [$on($general), $on($hiking), JournalEntry::query()->count()]);
    }

    public function test_rest_and_mcp_create_the_cost_centre_or_use_the_one_named(): void
    {
        Settings::set('ai_processing', 'non_confidential');
        $token = ApiToken::issue($this->admin, 'test', ['events:read', 'events:write'])['plain'];
        $camp = $this->withToken($token)->postJson('/api/v1/event-series', ['name' => 'Summer camp'])->assertCreated()->assertJsonPath('data.cost_center', 'Summer camp');
        $center = CostCenter::query()->where('name', 'Summer camp')->sole();
        $this->assertSame($center->id, $camp->json('data.cost_center_id'));
        $this->withToken($token)->postJson('/api/v1/event-series', ['name' => 'Juniors', 'cost_center' => 'Summer camp'])->assertCreated()->assertJsonPath('data.cost_center_id', $center->id);
        $this->withToken($token)->postJson('/api/v1/event-series', ['name' => 'Elsewhere', 'cost_center' => 'Nowhere'])->assertUnprocessable()->assertJsonValidationErrors('cost_center');
        $this->withToken($token)->postJson('/api/v1/event-series', ['name' => 'None', 'cost_center' => null])->assertUnprocessable()->assertJsonValidationErrors('cost_center');
        // Changing it keeps one, as the form does: emptying it is refused, another one and the name alone are fine.
        $id = (int) $camp->json('data.id');
        $this->withToken($token)->patchJson('/api/v1/event-series/'.$id, ['cost_center' => null])->assertUnprocessable()->assertJsonValidationErrors('cost_center');
        $this->assertSame($center->id, EventSeries::query()->findOrFail($id)->cost_center_id);
        $this->withToken($token)->patchJson('/api/v1/event-series/'.$id, ['name' => 'Summer camps'])->assertOk()->assertJsonPath('data.cost_center_id', $center->id);
        $this->withToken($token)->patchJson('/api/v1/event-series/'.$id, ['cost_center' => 'General'])->assertOk()->assertJsonPath('data.cost_center', 'General');
        $this->withToken($token)->patchJson('/api/v1/event-series/'.$id, ['cost_center' => 'Summer camp'])->assertOk()->assertJsonPath('data.cost_center_id', $center->id);

        // An event has no cost centre of its own (BREAKING): REST refuses it, the event shows the one of its series.
        $event = Event::query()->create(['title' => 'Camp 2027', 'starts_at' => '2027-07-01 10:00', 'ends_at' => '2027-07-08 16:00', 'event_series_id' => (int) $camp->json('data.id')]);
        $this->withToken($token)->patchJson('/api/v1/events/'.$event->public_id, ['cost_center' => 'General'])->assertUnprocessable()->assertJsonValidationErrors('cost_center');
        $this->withToken($token)->getJson('/api/v1/events/'.$event->public_id)->assertOk()->assertJsonPath('data.cost_center', 'Summer camp');

        $mcp = ApiToken::issue($this->admin, 'assistant', ['events:read', 'events:write'], true)['plain'];
        $answer = (array) json_decode((string) $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'create_event_series', 'arguments' => ['name' => 'Alumni weekend']]])
            ->assertOk()->json('result.content.0.text'), true);
        $this->assertSame('Alumni weekend', $answer['data']['cost_center'] ?? null);
    }
}

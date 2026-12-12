<?php

namespace Tests\Feature\Accounting;

use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\Events\RelationManagers\FlatRatesRelationManager;
use App\Filament\Support\PersonPicker;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\EventFlatRate;
use App\Models\EventSeries;
use App\Models\ExpenseClaim;
use App\Models\JournalEntry;
use App\Models\NotificationEvent;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Models\SystemNotification;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Balances;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\FlatRates;
use App\Support\Accounting\FourEyes;
use App\Support\Accounting\Periods;
use App\Support\Events\EventCopier;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Flat rates belong to the event (R39): a list per event, assigned by the administration to a person once with a
 * quantity, which makes an expense claim. The examples of the section "Flat rates" of docs/admin/expenses.md.
 */
class FlatRatesTest extends TestCase
{
    use RefreshDatabase;

    private FlatRates $rates;

    private Person $treasurer;

    private Event $camp;

    private CostCenter $center;

    private Person $kim;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        Settings::set('organisation_iban', 'AT611904300234573201');
        $this->travelTo('2027-08-02 10:00');
        app(Periods::class)->create('2026/27', '2026-10-19', '2027-10-18');
        $this->rates = app(FlatRates::class);
        $this->center = CostCenter::query()->create(['name' => 'Summer camp', 'carries' => true]);
        $series = EventSeries::query()->create(['name' => 'Summer camp']);
        $series->forceFill(['cost_center_id' => $this->center->id])->save();
        $this->camp = Event::query()->create(['title' => 'Summer camp 2027', 'event_series_id' => $series->id, 'starts_at' => '2027-07-24 10:00', 'ends_at' => '2027-07-31 12:00', 'status' => 'open']);
        $this->treasurer = $this->login('treasurer', 'Toni');
        $this->kim = $this->person('Kim');
    }

    private function person(string $first): Person
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Lee', 'locale' => 'en', 'birth_date' => '1995-01-01']);
        $person->contactPoints()->create(['type' => 'email', 'value' => strtolower($first).'@example.org']);

        return $person;
    }

    /** @param  array<string, mixed>  $assignment */
    private function login(string $role, string $first, array $assignment = []): Person
    {
        $person = $this->person($first);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')] + $assignment);

        return Person::query()->find($person->id)
            ?? self::loginAddress($person->id, strtolower($first).'@example.org');
    }

    private function account(string $name): int
    {
        return (int) Account::query()->where('name', $name)->value('id');
    }

    /** Mileage 0.42 per km, an extra night 25.00, meals 15.00 per day. */
    private function list(Event $event): void
    {
        foreach ([['Mileage', 42, 'km', 'Travel'], ['Extra night', 2500, 'night', 'Accommodation'], ['Meals', 1500, 'day', 'Food']] as [$name, $cents, $unit, $account]) {
            $this->rates->create($event, ['name' => $name, 'amount_cents' => $cents, 'unit' => $unit, 'account_id' => $this->account($account)]);
        }
    }

    private function rate(string $name, ?Event $event = null): EventFlatRate
    {
        return ($event ?? $this->camp)->flatRates()->where('name', $name)->firstOrFail();
    }

    public function test_the_worked_example_a_rate_assigned_by_the_treasurer_is_approved_and_booked(): void
    {
        $this->list($this->camp);
        $this->assertSame(['0,42 € per km', '25,00 € per night', '15,00 € per day'], $this->camp->flatRates()->get()->map(fn (EventFlatRate $r) => $r->rate())->all());

        // Kim drove 230 km to the camp and back.
        $claim = $this->rates->assign($this->rate('Mileage'), $this->kim, '230', $this->treasurer, 'to the camp and back');
        $this->assertSame([9660, 'Mileage: 230 km × 0,42 € – to the camp and back', 'approved', '2027-07-31'], [$claim->amount_cents, $claim->purpose, $claim->status, $claim->date->toDateString()]);
        $this->assertSame([$this->account('Travel'), $this->center->id, $this->camp->id, true, 'Mileage', '230.00'],
            [$claim->account_id, $claim->cost_center_id, $claim->event_id, $claim->flat, $claim->flat_rate, $claim->quantity]);
        $this->assertNull($claim->receipt_path);
        $this->assertSame(-9660, app(Balances::class)->account(Account::system('open_expenses'), now()), 'owed to Kim');
        $expense = JournalEntry::query()->where('kind', 'expense')->sole()->lines->firstWhere('debit_cents', 9660);
        $this->assertSame([$this->account('Travel'), $this->center->id], [$expense?->account_id, $expense?->cost_center_id]);

        // Once per rate: the second time is refused, also with another quantity.
        try {
            $this->rates->assign($this->rate('Mileage'), $this->kim, 100, $this->treasurer);
            $this->fail('the same rate twice');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('Kim Lee already has “Mileage” for Summer camp 2027', $e->getMessage());
        }
        // Other rates of the event are fine: 3 extra nights, 7 days of meals.
        $this->assertSame(7500, $this->rates->assign($this->rate('Extra night'), $this->kim, 3, $this->treasurer)->amount_cents);
        $this->assertSame('Meals: 7 days × 15,00 €', $this->rates->assign($this->rate('Meals'), $this->kim, 7, $this->treasurer)->purpose);
        $this->assertSame(9660 + 7500 + 10500, (int) ExpenseClaim::query()->where('person_id', $this->kim->id)->sum('amount_cents'));

        // Paid out like every other claim.
        app(ExpenseClaims::class)->setIban($this->kim, 'AT483200000012345864');
        $result = app(ExpenseClaims::class)->pay(ExpenseClaim::query()->where('person_id', $this->kim->id)->get(), Account::system('bank'), now(), true, $this->treasurer);
        $this->assertStringContainsString('<InstdAmt Ccy="EUR">276.60</InstdAmt>', (string) $result['sepa']);
        $this->assertSame(0, app(Balances::class)->account(Account::system('open_expenses'), now()));
    }

    public function test_a_rate_once_a_quantity_with_a_comma_and_the_day_of_the_claim(): void
    {
        $once = $this->rates->create($this->camp, ['name' => 'Travel allowance', 'amount_cents' => 9000, 'unit' => 'once']);
        $claim = $this->rates->assign($once, $this->kim, 5, $this->treasurer); // the quantity of a rate "once" is 1
        $this->assertSame([9000, 'Travel allowance', '1.00'], [$claim->amount_cents, $claim->purpose, $claim->quantity]);
        $this->assertSame('90,00 € once', $once->rate());

        $miles = $this->rates->create($this->camp, ['name' => 'Mileage', 'amount_cents' => 42, 'unit' => 'km']);
        $robin = $this->rates->assign($miles, $this->person('Robin'), '12,5', $this->treasurer, null, '2027-07-30');
        $this->assertSame([525, 'Mileage: 12,5 km × 0,42 €', '2027-07-30'], [$robin->amount_cents, $robin->purpose, $robin->date->toDateString()]);
        foreach (['0', '-3', '100001'] as $quantity) {
            try {
                $this->rates->assign($miles, $this->person('Q'.ltrim($quantity, '-')), $quantity, $this->treasurer);
                $this->fail("quantity {$quantity}");
            } catch (AccountingException) {
            }
        }
        // An event that has not ended yet: today; never a day in the future.
        $later = Event::query()->create(['title' => 'Autumn weekend', 'starts_at' => '2027-10-01 10:00', 'ends_at' => '2027-10-03 12:00', 'status' => 'open']);
        $this->assertSame('2027-08-02', FlatRates::defaultDate($later)->toDateString());
        $this->expectException(AccountingException::class);
        $this->rates->assign($miles, $this->person('Sam'), 10, $this->treasurer, null, '2027-08-03');
    }

    public function test_who_assigns_and_when_the_claim_waits_for_the_approval(): void
    {
        $this->list($this->camp);
        // The camp leader of this event may assign to the team, but not approve: the claim waits, the finance roles are notified.
        Participation::query()->create(['event_id' => $this->camp->id, 'person_id' => $this->kim->id, 'role_key' => 'staff', 'status' => 'confirmed', 'registered_at' => now()]);
        $leader = $this->login('camp_leader', 'Lou', ['event_id' => $this->camp->id]);
        $claim = $this->rates->assign($this->rate('Extra night'), $this->kim, 2, $leader);
        $this->assertSame(['submitted', $leader->id], [$claim->status, $claim->submitted_by_id]);
        $this->assertSame(0, JournalEntry::query()->count());
        $this->assertSame(1, NotificationEvent::query()->where('topic', 'expense_claims')->count());
        app(ExpenseClaims::class)->approve($claim, $this->treasurer);
        $this->assertSame('approved', $claim->refresh()->status);

        // When the claim cannot be booked now (no period for its day), it waits for the approval instead of failing.
        $old = Event::query()->create(['title' => 'Camp before the accounting', 'starts_at' => '2026-07-20 10:00', 'ends_at' => '2026-07-27 12:00', 'status' => 'open']);
        $rate = $this->rates->create($old, ['name' => 'Mileage', 'amount_cents' => 42, 'unit' => 'km']);
        $this->travelTo('2030-01-10 10:00'); // more than two years after the last period: none is made for today
        $late = $this->rates->assign($rate, $this->person('Ray'), 10, $this->treasurer);
        $this->assertSame('submitted', $late->status);
        $this->assertSame(0, JournalEntry::query()->where('source_id', $late->id)->where('kind', 'expense')->count());
        $this->travelTo('2027-08-02 10:00');

        // A counsellor may not assign, and nobody without access to the event.
        $counsellor = $this->login('counsellor', 'Cara');
        $this->expectExceptionMessage('Only people who may edit the event and the finance roles assign flat rates.');
        $this->rates->assign($this->rate('Meals'), $this->kim, 1, $counsellor);
    }

    /** Who may only edit the event (and not see the people) assigns rates to its team, and the form searches only there. */
    public function test_without_access_to_the_people_only_the_team_is_offered(): void
    {
        $this->list($this->camp);
        $team = $this->person('Tess');
        Participation::query()->create(['event_id' => $this->camp->id, 'person_id' => $team->id, 'role_key' => 'staff', 'status' => 'confirmed', 'registered_at' => now()]);
        $editor = Role::query()->create(['key' => 'event_editor', 'name' => 'Event editor', 'is_admin' => true, 'permissions' => ['events' => 'edit']]);
        $ed = $this->person('Ed');
        $ed->roleAssignments()->create(['role_id' => $editor->id]);
        $login = self::loginAddress($ed->id, 'ed@example.org');
        $this->assertFalse(FlatRates::mayChooseAnybody($login));
        $this->assertTrue(FlatRates::mayChooseAnybody($this->treasurer));

        try {
            $this->rates->assign($this->rate('Meals'), $this->kim, 1, $login);
            $this->fail('Kim is not in the team');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('team of the event', $e->getMessage());
        }
        $this->assertSame('submitted', $this->rates->assign($this->rate('Meals'), $team, 2, $login)->status);

        // The form: a search finds only the team, not everybody of the organisation.
        $this->actingAs($login)->withSession(['two_factor_passed' => true]);
        $page = Livewire::test(FlatRatesRelationManager::class, ['ownerRecord' => $this->camp, 'pageClass' => EditEvent::class])->mountTableAction('assign', $this->rate('Mileage'));
        $component = $page->instance();
        $this->assertInstanceOf(FlatRatesRelationManager::class, $component);
        $select = null;
        foreach ($component->getSchema('mountedActionSchema0')?->getFlatComponents() ?? [] as $field) {
            $select = $field instanceof PersonPicker && $field->getName() === 'person_id' ? $field : $select;
        }
        $this->assertInstanceOf(PersonPicker::class, $select);
        $found = fn (string $search) => array_column($select->searchPeople($search)['people'], 'label', 'id');
        $this->assertSame([], $found('Kim'));
        $this->assertSame([$team->id => 'Tess Lee'], $found('tess'));
        $this->assertSame([$team->id], array_column($select->browsePeople()['groups'][0]['people'], 'id'), 'also without a search');
        $this->actingAs($this->treasurer);
        $this->assertSame([$this->kim->id => 'Kim Lee'], $found('Kim'), 'the finance roles find anybody');
    }

    public function test_with_the_four_eyes_principle_a_second_person_approves(): void
    {
        $this->list($this->camp);
        $bo = $this->login('board', 'Bo');
        Settings::set(FourEyes::SETTING, '1');
        $claim = $this->rates->assign($this->rate('Mileage'), $this->kim, 120, $this->treasurer);
        $this->assertSame('submitted', $claim->status, 'the one who assigns never approves with the principle on');
        $this->assertFalse(app(ExpenseClaims::class)->mayApprove($claim, $this->treasurer));
        app(ExpenseClaims::class)->approve($claim, $bo);
        $this->assertSame('approved', $claim->refresh()->status);

        // A rejected claim does not count: the rate can be assigned again, e.g. with the right quantity.
        $wrong = $this->rates->assign($this->rate('Meals'), $this->kim, 70, $bo);
        app(ExpenseClaims::class)->reject($wrong, $this->treasurer, 'Seven days, not seventy');
        $this->assertSame(10500, $this->rates->assign($this->rate('Meals'), $this->kim, 7, $bo)->amount_cents);
    }

    public function test_the_list_is_copied_from_the_latest_event_of_the_series_and_with_the_event(): void
    {
        $this->list($this->camp);
        $next = Event::query()->create(['title' => 'Summer camp 2028', 'event_series_id' => $this->camp->event_series_id, 'starts_at' => '2028-07-22 10:00', 'ends_at' => '2028-07-29 12:00', 'status' => 'draft']);
        $this->rates->create($next, ['name' => 'mileage', 'amount_cents' => 45, 'unit' => 'km']); // already there, kept
        $this->assertSame($this->camp->id, FlatRates::previous($next)?->id);
        $result = $this->rates->copyFromPrevious($next);
        $this->assertSame([2, $this->camp->id], [$result['copied'], $result['from']->id]);
        $this->assertSame(['mileage' => 45, 'Extra night' => 2500, 'Meals' => 1500], $next->flatRates()->pluck('amount_cents', 'name')->all());
        $this->assertSame(0, $this->rates->copyFromPrevious($next)['copied'], 'copying again adds nothing');

        // An event without a series has nothing to copy from.
        $single = Event::query()->create(['title' => 'Single day', 'starts_at' => '2027-09-01 10:00', 'ends_at' => '2027-09-01 18:00', 'status' => 'open']);
        $this->assertNull(FlatRates::previous($single));
        try {
            $this->rates->copyFromPrevious($single);
            $this->fail('copied without a series');
        } catch (AccountingException) {
        }

        // Copying an event copies its list, not who has a rate.
        $this->rates->assign($this->rate('Mileage'), $this->kim, 100, $this->treasurer);
        $copy = app(EventCopier::class)->copy($this->camp, 'Summer camp 2029', Carbon::parse('2029-07-21'));
        $this->assertSame(['Mileage', 'Extra night', 'Meals'], $copy->flatRates()->pluck('name')->all());
        $this->assertSame(0, ExpenseClaim::query()->where('event_id', $copy->id)->count());
    }

    public function test_names_are_unique_per_event_and_an_assigned_rate_stays(): void
    {
        $this->list($this->camp);
        foreach (['MILEAGE', '  mileage '] as $name) {
            try {
                $this->rates->create($this->camp, ['name' => $name, 'amount_cents' => 30, 'unit' => 'km']);
                $this->fail("{$name} twice");
            } catch (AccountingException $e) {
                $this->assertStringContainsString('already', $e->getMessage());
            }
        }
        $claim = $this->rates->assign($this->rate('Mileage'), $this->kim, 100, $this->treasurer);
        try {
            $this->rates->delete($this->rate('Mileage'));
            $this->fail('deleted with a claim');
        } catch (AccountingException) {
        }
        // A new amount counts for the next assignments only.
        $this->rates->update($this->rate('Mileage'), ['name' => 'Mileage', 'amount_cents' => 50, 'unit' => 'km', 'account_id' => $this->account('Travel')]);
        $this->assertSame(4200, $claim->refresh()->amount_cents);
        $this->assertSame(5000, $this->rates->assign($this->rate('Mileage'), $this->person('Robin'), 100, $this->treasurer)->amount_cents);
        $this->rates->delete($this->rate('Meals'));
        $this->assertSame(['Mileage', 'Extra night'], $this->camp->flatRates()->pluck('name')->all());
    }

    public function test_an_inactive_account_is_refused_and_changes_of_the_list_are_checked_again(): void
    {
        $this->list($this->camp);
        Account::query()->whereKey($this->account('Travel'))->update(['active' => false]);
        try {
            $this->rates->assign($this->rate('Mileage'), $this->kim, 100, $this->treasurer);
            $this->fail('booked on an inactive account');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('The expense account of “Mileage” is not active any more', $e->getMessage());
        }
        $this->assertSame(0, ExpenseClaim::query()->count(), 'not silently on other expenses');

        // A rate loaded before somebody got it: deleting it is refused after the lock (checked again, not on the old model).
        $stale = $this->rate('Meals');
        $this->rates->assign($this->rate('Meals'), $this->kim, 7, $this->treasurer);
        try {
            $this->rates->delete($stale);
            $this->fail('deleted a rate somebody has');
        } catch (AccountingException) {
        }
        // Leaving it out of the list is refused the same way; the list stays as it was.
        $keep = array_values($this->camp->flatRates()->where('name', '!=', 'Meals')->get()->map(fn (EventFlatRate $r) => ['id' => $r->id, 'name' => $r->name, 'amount_cents' => $r->amount_cents, 'unit' => $r->unit])->all());
        try {
            $this->rates->replace($this->camp, $keep);
            $this->fail('removed a rate somebody has');
        } catch (AccountingException) {
        }
        $this->assertSame(3, $this->camp->flatRates()->count());
    }

    public function test_the_tab_of_the_event_in_the_admin_interface(): void
    {
        $team = $this->person('Tess');
        Participation::query()->create(['event_id' => $this->camp->id, 'person_id' => $team->id, 'role_key' => 'staff', 'status' => 'confirmed', 'registered_at' => now()]);
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        $this->get('/admin/events/'.$this->camp->id.'/edit')->assertOk()->assertSee('Flat rates');
        $page = Livewire::test(FlatRatesRelationManager::class, ['ownerRecord' => $this->camp, 'pageClass' => EditEvent::class]);
        $page->assertSee('No flat rates')
            ->callTableAction('create', data: ['name' => 'Mileage', 'amount_cents' => '0.42', 'unit' => 'km', 'account_id' => $this->account('Travel')])->assertHasNoTableActionErrors();
        $rate = $this->rate('Mileage');
        $this->assertSame([42, 'km', $this->account('Travel')], [$rate->amount_cents, $rate->unit, $rate->account_id]);
        $page->callTableAction('create', data: ['name' => 'mileage', 'amount_cents' => '1', 'unit' => 'km']);
        $this->assertSame(1, $this->camp->flatRates()->count(), 'the name is refused twice');

        $page = Livewire::test(FlatRatesRelationManager::class, ['ownerRecord' => $this->camp, 'pageClass' => EditEvent::class]);
        $page->mountTableAction('assign', $rate)->assertTableActionDataSet(['date' => '2027-07-31'])
            ->setTableActionData(['person_id' => $team->id, 'quantity' => '230', 'note' => 'by car'])->callMountedTableAction()->assertHasNoTableActionErrors();
        $claim = ExpenseClaim::query()->where('person_id', $team->id)->sole();
        $this->assertSame([9660, 'approved', 'Mileage: 230 km × 0,42 € – by car'], [$claim->amount_cents, $claim->status, $claim->purpose]);
        $this->assertSame([$team->id => 'Tess Lee'], FlatRates::team($this->camp), 'the team is suggested');
        $page->assertSee('Tess Lee (96,60 €, approved)')->assertTableActionHidden('delete', $rate);

        // The next event of the series copies the list.
        $next = Event::query()->create(['title' => 'Summer camp 2028', 'event_series_id' => $this->camp->event_series_id, 'starts_at' => '2028-07-22 10:00', 'ends_at' => '2028-07-29 12:00', 'status' => 'draft']);
        Livewire::test(FlatRatesRelationManager::class, ['ownerRecord' => $next, 'pageClass' => EditEvent::class])
            ->assertTableActionVisible('copy')->callTableAction('copy')->assertNotified();
        $this->assertSame(['Mileage'], $next->flatRates()->pluck('name')->all());

        // Auditors (Finance – View) see the list and who has a rate, but cannot change or assign.
        $this->app['auth']->forgetGuards();
        $viewer = Role::query()->create(['key' => 'own_viewer', 'name' => 'Event viewer', 'is_admin' => true, 'permissions' => ['events' => 'view']]);
        $eve = $this->person('Eve');
        $eve->roleAssignments()->create(['role_id' => $viewer->id]);
        $eveLogin = self::loginAddress($eve->id, 'eve@example.org');
        $this->actingAs($this->login('auditor', 'Audrey'));
        Livewire::test(FlatRatesRelationManager::class, ['ownerRecord' => $this->camp, 'pageClass' => EditEvent::class])
            ->assertTableActionHidden('assign', $rate)->assertTableActionHidden('create')->assertTableColumnVisible('assigned')->assertSee('Tess Lee (96,60 €');
        // Somebody who may only view the event sees the rates, not who got which amount.
        $this->actingAs($eveLogin);
        Livewire::test(FlatRatesRelationManager::class, ['ownerRecord' => $this->camp, 'pageClass' => EditEvent::class])
            ->assertTableColumnHidden('assigned')->assertDontSee('Tess Lee (96,60 €')->assertSee('0,42 € per km');
    }

    public function test_rest_and_mcp(): void
    {
        $admin = Person::factory()->create(['first_name' => 'Ada']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $ada = self::loginAddress($admin->id, 'ada@example.org');
        $token = ApiToken::issue($ada, 'test', ['finance:read', 'finance:write', 'approvals:decide'])['plain'];
        $read = ApiToken::issue($ada, 'read', ['finance:read'])['plain'];
        $url = '/api/v1/events/'.$this->camp->public_id.'/flat-rates';

        $this->withToken($read)->putJson($url, ['rates' => []])->assertForbidden();
        $saved = $this->withToken($token)->putJson($url, ['rates' => [
            ['name' => 'Mileage', 'amount' => 0.42, 'unit' => 'km', 'account' => 'Travel'],
            ['name' => 'Extra night', 'amount' => 25, 'unit' => 'night', 'account' => 'Accommodation', 'cost_center' => 'General'],
        ]])->assertOk();
        $this->assertSame(['Mileage', 'Extra night'], array_column((array) $saved->json('data'), 'name'));
        $this->assertSame(['0,42 € per km', 'General'], [$saved->json('data.0.rate'), $saved->json('data.1.cost_center_name')]);
        $this->withToken($token)->putJson($url, ['rates' => [['name' => 'A', 'amount' => 1, 'unit' => 'km'], ['name' => 'a', 'amount' => 2, 'unit' => 'km']]])->assertStatus(422);
        // Q18: any unit up to 30 characters; a longer one is refused.
        $this->withToken($token)->putJson($url, ['rates' => [['name' => 'A', 'amount' => 1, 'unit' => str_repeat('x', 31)]]])->assertStatus(422)->assertJsonValidationErrors('rates.0.unit');
        $mileage = (int) $saved->json('data.0.id');

        $claim = $this->withToken($token)->postJson("/api/v1/flat-rates/{$mileage}/assign", ['person' => $this->kim->public_id, 'quantity' => 230])->assertCreated()->json('data');
        $this->assertSame([96.6, 'approved', 'Mileage', $mileage, 230.0], [$claim['amount'], $claim['status'], $claim['flat_rate'], $claim['flat_rate_id'], (float) $claim['quantity']]);
        $this->withToken($token)->postJson("/api/v1/flat-rates/{$mileage}/assign", ['person' => $this->kim->public_id, 'quantity' => 10])->assertStatus(422);
        $this->withToken($token)->getJson($url)->assertOk()->assertJsonPath('data.0.assignments.0.name', 'Kim Lee')->assertJsonPath('data.0.assignments.0.quantity', 230);
        // A rate somebody has stays: leaving it out of the list is refused.
        $this->withToken($token)->putJson($url, ['rates' => [['id' => (int) $saved->json('data.1.id'), 'name' => 'Extra night', 'amount' => 25, 'unit' => 'night']]])->assertStatus(422);
        $this->withToken($token)->putJson($url, ['rates' => [['id' => $mileage, 'name' => 'Mileage', 'amount' => 0.5, 'unit' => 'km']]])->assertOk()->assertJsonCount(1, 'data');

        // Claims are no longer entered with a flat rate.
        $this->withToken($token)->postJson('/api/v1/expense-claims', ['person' => $this->kim->public_id, 'date' => '2027-08-01', 'flat_rate' => 'Mileage', 'quantity' => 3])
            ->assertStatus(422)->assertJsonValidationErrors('flat_rate');

        // The next event copies the list; MCP assigns.
        $next = Event::query()->create(['title' => 'Summer camp 2028', 'event_series_id' => $this->camp->event_series_id, 'starts_at' => '2028-07-22 10:00', 'ends_at' => '2028-07-29 12:00', 'status' => 'draft']);
        $this->withToken($token)->postJson('/api/v1/events/'.$next->public_id.'/flat-rates/copy')->assertOk()->assertJsonPath('copied', 1)->assertJsonPath('from.title', 'Summer camp 2027');
        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($ada, 'assistant', ['finance:read', 'finance:write'], true)['plain'];
        $answer = $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'assign_flat_rate',
                'arguments' => ['id' => $mileage, 'person' => $this->person('Robin')->public_id, 'quantity' => 40, 'note' => 'shopping trip']]])->assertOk();
        $this->assertFalse((bool) $answer->json('result.isError'), (string) $answer->json('result.content.0.text'));
        // Q43: without approvals:decide the claim waits for an approval, on REST as on MCP.
        $robin = ExpenseClaim::query()->where('purpose', 'like', '%shopping trip')->sole();
        $this->assertSame([2000, 'submitted'], [$robin->amount_cents, $robin->status]);
        Settings::set('ai_processing', 'none');
        $rest = ApiToken::issue($ada, 'rest', ['finance:read', 'finance:write'])['plain'];
        $sam = $this->withToken($rest)->postJson("/api/v1/flat-rates/{$mileage}/assign", ['person' => $this->person('Sam')->public_id, 'quantity' => 10])->assertCreated();
        $this->assertSame('submitted', $sam->json('data.status'));
    }

    public function test_existing_installations_are_told_that_the_global_list_is_gone(): void
    {
        DB::table('system_meta')->updateOrInsert(['key' => 'expense_flat_rates'], ['value' => "Travel allowance per event: 90\nMileage: 0,42"]);
        self::oldLogins(); // an installation in use, as the migration of the time knew it
        (require database_path('migrations/2027_01_30_310300_create_event_flat_rates.php'))->up();
        $notification = SystemNotification::query()->where('key', 'expense_flat_rates_moved')->sole();
        $this->assertStringContainsString('It held: Travel allowance per event: 90; Mileage: 0,42', $notification->text('message', 'en'));
        $this->assertStringContainsString('Veranstaltung öffnen → Pauschalen', $notification->text('message', 'de'));
        $this->assertSame('/admin/events', $notification->url);
    }
}

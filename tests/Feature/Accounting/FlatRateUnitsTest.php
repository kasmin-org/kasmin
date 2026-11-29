<?php

namespace Tests\Feature\Accounting;

use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\Events\RelationManagers\FlatRatesRelationManager;
use App\Models\ApiToken;
use App\Models\Event;
use App\Models\EventFlatRate;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\FlatRates;
use App\Support\Accounting\Periods;
use App\Support\Install\Defaults;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Q18 (0.35): the unit of a flat rate is free text with suggestions – the standard units (km, day, night, hour, piece,
 * stored as keys, shown translated) and every unit used so far; an empty unit is a fixed amount without a quantity.
 */
class FlatRateUnitsTest extends TestCase
{
    use RefreshDatabase;

    private FlatRates $rates;

    private Person $treasurer;

    private Event $camp;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->travelTo('2027-08-02 10:00');
        app(Periods::class)->create('2026/27', '2026-10-19', '2027-10-18');
        $this->rates = app(FlatRates::class);
        $this->camp = Event::query()->create(['title' => 'Summer camp 2027', 'starts_at' => '2027-07-24 10:00', 'ends_at' => '2027-07-31 12:00', 'status' => 'open']);
        $person = Person::factory()->create(['first_name' => 'Toni', 'last_name' => 'Lee', 'locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        $this->treasurer = self::loginAddress($person->id, 'toni@example.org');
    }

    public function test_standard_units_are_keys_in_both_languages_any_other_is_kept_as_typed(): void
    {
        foreach (['km' => 'km', 'Tag' => 'day', 'days' => 'day', 'NÄCHTE' => 'night', ' Stunde ' => 'hour', 'Stück' => 'piece', 'pieces' => 'piece',
            'meal' => 'meal', '  Mahl   zeit ' => 'Mahl zeit', '' => null, 'once' => null] as $typed => $stored) {
            $this->assertSame($stored, EventFlatRate::normaliseUnit($typed), "typed: {$typed}");
        }
        $this->assertNull(EventFlatRate::normaliseUnit(null));
        $this->assertSame(['day', 'days', 'Tag', 'Tage', 'meal', ''], [EventFlatRate::unitLabel('day'), EventFlatRate::unitLabel('day', 2), EventFlatRate::unitLabel('day', 1, 'de'),
            EventFlatRate::unitLabel('day', 2.5, 'de'), EventFlatRate::unitLabel('meal', 3), EventFlatRate::unitLabel(null)]);
    }

    public function test_a_unit_typed_in_a_fixed_amount_and_the_suggestions(): void
    {
        $meals = $this->rates->create($this->camp, ['name' => 'Meals', 'amount_cents' => 1200, 'unit' => 'meal']);
        $this->assertSame(['meal', '12,00 € per meal'], [$meals->unit, $meals->rate()]);
        $claim = $this->rates->assign($meals, Person::factory()->create(['first_name' => 'Kim']), 3, $this->treasurer);
        $this->assertSame([3600, 'Meals: 3 meal × 12,00 €'], [$claim->amount_cents, $claim->purpose]);

        // Empty: a fixed amount – no quantity, the claim is the amount.
        $fixed = $this->rates->create($this->camp, ['name' => 'Travel allowance', 'amount_cents' => 9000, 'unit' => '']);
        $this->assertTrue($fixed->fixed());
        $this->assertSame([null, '90,00 € once'], [$fixed->unit, $fixed->rate()]);
        $this->assertSame(9000, $this->rates->assign($fixed, Person::factory()->create(['first_name' => 'Robin']), 4, $this->treasurer)->amount_cents);

        try {
            $this->rates->create($this->camp, ['name' => 'Long', 'amount_cents' => 100, 'unit' => str_repeat('x', 31)]);
            $this->fail('a unit longer than 30 characters');
        } catch (AccountingException) {
        }

        // The suggestions: the standard units in the language in use, then the units used in the database – each once.
        $this->rates->create($this->camp, ['name' => 'Snacks', 'amount_cents' => 300, 'unit' => 'bag']);
        $this->rates->create($this->camp, ['name' => 'Lunch', 'amount_cents' => 900, 'unit' => 'meal']);
        $this->assertSame(['km', 'day', 'night', 'hour', 'piece', 'bag', 'meal'], EventFlatRate::suggestions());
        app()->setLocale('de');
        $this->assertSame(['km', 'Tag', 'Nacht', 'Stunde', 'Stück', 'bag', 'meal'], EventFlatRate::suggestions());
    }

    public function test_the_form_takes_a_typed_unit_and_shows_a_standard_unit_translated(): void
    {
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        $page = Livewire::test(FlatRatesRelationManager::class, ['ownerRecord' => $this->camp, 'pageClass' => EditEvent::class]);
        $page->callTableAction('create', data: ['name' => 'Extra night', 'amount_cents' => '25', 'unit' => 'nights'])->assertHasNoTableActionErrors();
        $page->callTableAction('create', data: ['name' => 'Meals', 'amount_cents' => '12', 'unit' => 'meal'])->assertHasNoTableActionErrors();
        $page->callTableAction('create', data: ['name' => 'Allowance', 'amount_cents' => '90', 'unit' => ''])->assertHasNoTableActionErrors();
        $this->assertSame(['Extra night' => 'night', 'Meals' => 'meal', 'Allowance' => null], $this->camp->flatRates()->orderBy('sort')->pluck('unit', 'name')->all());

        $night = $this->camp->flatRates()->where('name', 'Extra night')->sole();
        app()->setLocale('de');
        Livewire::test(FlatRatesRelationManager::class, ['ownerRecord' => $this->camp, 'pageClass' => EditEvent::class])
            ->mountTableAction('edit', $night)->assertSchemaStateSet(['unit' => 'Nacht']);
        $allowance = $this->camp->flatRates()->where('name', 'Allowance')->sole();
        Livewire::test(FlatRatesRelationManager::class, ['ownerRecord' => $this->camp, 'pageClass' => EditEvent::class])
            ->mountTableAction('assign', $allowance)->assertFormFieldHidden('quantity');
    }

    public function test_rest_and_mcp_take_any_unit_and_the_migration_empties_once(): void
    {
        $admin = Person::factory()->create(['first_name' => 'Ada']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $token = ApiToken::issue(self::loginAddress($admin->id, 'ada@example.org'), 'test', ['finance:read', 'finance:write'])['plain'];
        $url = '/api/v1/events/'.$this->camp->public_id.'/flat-rates';
        $saved = $this->withToken($token)->putJson($url, ['rates' => [
            ['name' => 'Mileage', 'amount' => 0.42, 'unit' => 'km'], ['name' => 'Meals', 'amount' => 12, 'unit' => 'meal'],
            ['name' => 'Extra night', 'amount' => 25, 'unit' => 'Nacht'], ['name' => 'Allowance', 'amount' => 90, 'unit' => null],
        ]])->assertOk();
        $this->assertSame(['km', 'meal', 'night', null], array_column((array) $saved->json('data'), 'unit'));
        $this->assertSame(['km', 'meal', 'night', ''], array_column((array) $saved->json('data'), 'unit_label'));
        $this->assertSame('90,00 € once', $saved->json('data.3.rate'));

        DB::table('event_flat_rates')->where('name', 'Allowance')->update(['unit' => 'once']); // as stored before 0.35
        (require database_path('migrations/2027_07_10_000300_flat_rate_units_as_free_text.php'))->up();
        $this->assertNull(DB::table('event_flat_rates')->where('name', 'Allowance')->value('unit'));
        $this->assertSame('km', DB::table('event_flat_rates')->where('name', 'Mileage')->value('unit'));
    }
}

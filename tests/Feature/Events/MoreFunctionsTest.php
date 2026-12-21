<?php

namespace Tests\Feature\Events;

use App\Filament\Resources\Events\Pages\CreateEvent;
use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\Events\Pages\ListEvents;
use App\Models\Event;
use App\Models\EventTemplate;
use App\Models\Form;
use App\Models\MembershipType;
use App\Models\Person;
use App\Models\Role;
use App\Support\Events\EventCopier;
use App\Support\Install\Defaults;
use App\Support\People\Children;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The form of an event shows what every event needs; the bus, the discounts and the cancellation terms come with a button and stay
 * while they are filled in. In the database there is nothing about it: what is not shown is empty.
 */
class MoreFunctionsTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->actAs('administrator');
        $this->event = Event::query()->create(['title' => 'Assembly', 'starts_at' => '2027-07-01 18:00', 'ends_at' => '2027-07-01 20:00', 'status' => 'open']);
    }

    private function actAs(string $role): void
    {
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);
        $this->actingAs(self::loginAddress($person->id, $role.'@example.org'));
    }

    /** @return Testable<EditEvent> */
    private function form(): Testable
    {
        return Livewire::test(EditEvent::class, ['record' => $this->event->refresh()->getRouteKey()]);
    }

    private static function add(string $function): TestAction
    {
        return TestAction::make('add_'.$function)->schemaComponent(schema: 'form');
    }

    private static function remove(string $function): TestAction
    {
        return TestAction::make('remove_'.$function)->schemaComponent(schema: 'form');
    }

    private static function button(string $function): string
    {
        return 'data-add-function="'.$function.'"';
    }

    /** The section of a function as the page shows it. */
    private static function section(string $function): string
    {
        return 'data-function="'.$function.'"';
    }

    public function test_a_plain_event_has_none_of_them_and_saves_without(): void
    {
        $this->form()->assertDontSeeHtml([self::section('bus'), self::section('sibling_discount'), self::section('member_discount'), self::section('cancellation')])
            ->assertSeeHtml([self::button('bus'), self::button('sibling_discount'), self::button('cancellation')])
            ->assertDontSeeHtml(self::button('member_discount')) // no role: nobody pays a price
            ->fillForm(['title' => 'General assembly'])->call('save')->assertHasNoFormErrors();
        $this->event->refresh();
        $this->assertSame(['General assembly', null, 'none', 0, null, 2, 0, null], [$this->event->title, $this->event->bus_seats, $this->event->sibling_mode, $this->event->sibling_amount_cents,
            $this->event->sibling_cap_position, $this->event->sibling_min_children, $this->event->cancellation_fee_cents, $this->event->cancellation_text]);
    }

    /** Prices by age or registration date are empty for most events: they come with the button, stay open when there are some and go with "Remove". */
    public function test_price_tiers_come_with_a_button_and_stay_open_when_there_are_some(): void
    {
        $this->form()->assertDontSeeHtml(self::button('price_tiers')); // without a role there is nothing to price
        $this->event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'price_cents' => 40000, 'capacity' => 10]);
        $this->form()->assertDontSeeHtml(self::section('price_tiers'))->assertSeeHtml(self::button('price_tiers'))->call('save')->assertHasNoFormErrors();
        $this->assertSame(0, $this->event->prices()->count());

        $this->event->prices()->create(['role_key' => 'child', 'max_age' => 9, 'price_cents' => 35000, 'sort' => 1]);
        $this->form()->assertSeeHtml(self::section('price_tiers'))->assertDontSeeHtml(self::button('price_tiers'));
        $this->form()->mountAction(self::remove('price_tiers'))->assertMountedActionModalSee('Remove')->callMountedAction()->assertDontSeeHtml(self::section('price_tiers'))->call('save')->assertHasNoFormErrors();
        $this->assertSame(0, $this->event->prices()->count(), 'removed with the function');
    }

    public function test_the_bus_is_added_filled_in_and_removed_after_a_question(): void
    {
        $form = $this->form()->callAction(self::add('bus'))->assertSeeHtml(self::section('bus'))->assertDontSeeHtml(self::button('bus'));
        $form->call('save')->assertHasFormErrors(['bus_seats' => 'required']);
        // Nothing is entered yet: removed without a question, and nothing hidden stops the form from being saved.
        $form->callAction(self::remove('bus'))->assertActionNotMounted()->assertDontSeeHtml(self::section('bus'))->call('save')->assertHasNoFormErrors();
        $form->callAction(self::add('bus'))->fillForm(['bus_seats' => 50])->call('save')->assertHasNoFormErrors();
        $this->assertSame(50, $this->event->refresh()->bus_seats);

        $form = $this->form()->assertSeeHtml(self::section('bus'))->mountAction(self::remove('bus'))->assertMountedActionModalSee(['Remove Bus?', 'takes effect once you save']);
        $form->callMountedAction()->assertDontSeeHtml(self::section('bus'));
        $this->assertSame(50, $this->event->refresh()->bus_seats, 'only saving changes the event');
        $form->call('save')->assertHasNoFormErrors();
        $this->assertNull($this->event->refresh()->bus_seats);
    }

    public function test_the_sibling_discount_and_the_cancellation_terms(): void
    {
        $this->form()->callAction(self::add('sibling_discount'))->assertFormSet(['sibling_mode' => 'staggered'])->assertFormFieldIsVisible('sibling_cap_position')->assertFormFieldIsHidden('sibling_min_children')
            ->fillForm(['sibling_amount_cents' => '25.50', 'sibling_cap_position' => 3])
            ->callAction(self::add('cancellation'))->fillForm(['cancellation_fee_cents' => '30', 'cancellation_text' => 'Terms'])->call('save')->assertHasNoFormErrors();
        $this->event->refresh();
        $this->assertSame(['staggered', 2550, 3, 3000, 'Terms'], [$this->event->sibling_mode, $this->event->sibling_amount_cents, $this->event->sibling_cap_position, $this->event->cancellation_fee_cents, $this->event->cancellation_text]);

        $this->form()->assertSchemaStateSet(['sibling_amount_cents' => '25.50', 'cancellation_fee_cents' => '30.00'])->callAction(self::remove('sibling_discount'))
            ->call('save')->assertHasNoFormErrors();
        $this->event->refresh();
        $this->assertSame(['none', 0, null, 2, 3000], [$this->event->sibling_mode, $this->event->sibling_amount_cents, $this->event->sibling_cap_position, $this->event->sibling_min_children, $this->event->cancellation_fee_cents]);

        // Without children there are no siblings.
        Children::set(false, 'test');
        $this->form()->assertDontSeeHtml(self::button('sibling_discount'));
    }

    /** Entered once for all roles with the prices, stored with each role. */
    public function test_the_member_discount_of_every_role(): void
    {
        $this->event->roles()->createMany([['name' => 'Adult', 'role_key' => 'adult', 'registered_by' => 'self', 'price_cents' => 5000], ['name' => 'Student', 'role_key' => 'student', 'registered_by' => 'self', 'price_cents' => 3000]]);
        $form = $this->form()->callAction(self::add('member_discount'))->assertSee(['Adult', 'Student']);
        [$adult, $student] = array_keys((array) $form->get('data.roles'));
        $form->set("data.roles.{$adult}.member_discount_cents", '12.50')->set("data.roles.{$student}.member_discount_percent", 10)->call('save')->assertHasNoFormErrors();
        $discounts = fn (): array => $this->event->roles()->get()->map(fn ($role) => [$role->role_key, $role->member_discount_cents, $role->member_discount_percent, $role->price_cents])->all();
        $this->assertSame([['adult', 1250, 0, 5000], ['student', 0, 10, 3000]], $discounts());

        $form = $this->form()->assertSee('Member discount (amount)');
        $form->set("data.roles.{$adult}.member_discount_percent", 5)->call('save')->assertHasErrors(["data.roles.{$adult}.member_discount_cents"]);
        $form->callAction(self::remove('member_discount'))->call('save')->assertHasNoFormErrors();
        $this->assertSame([['adult', 0, 0, 5000], ['student', 0, 0, 3000]], $discounts());

        // Nobody can be a member: no discount for members.
        MembershipType::query()->delete();
        $this->form()->assertDontSeeHtml(self::button('member_discount'));
    }

    /** Who may change the prices only does not change the bus, also not by sending an empty field the page does not show. */
    public function test_the_treasurer_adds_what_belongs_to_the_prices_only(): void
    {
        $this->event->update(['bus_seats' => 50]);
        $this->event->roles()->create(['name' => 'Adult', 'role_key' => 'adult', 'member_discount_cents' => 1000]);
        $this->actAs('treasurer');
        $form = $this->form()->assertSeeHtml(self::section('bus'))->assertDontSee('Remove: Bus')->callAction(self::add('cancellation'))->fillForm(['cancellation_fee_cents' => '15']);
        $form->assertSeeHtml(self::section('member_discount'))->assertDontSee('Remove: Member discount'); // stored with the roles: shown, but not changed here
        $role = (string) array_key_first((array) $form->get('data.roles'));
        $form->set('data.bus_seats', null)->set('data.general_functions', [])->set("data.roles.{$role}.member_discount_cents", '0')->call('save')->assertHasNoFormErrors();
        $this->assertSame([50, 1500, 1000], [$this->event->refresh()->bus_seats, $this->event->cancellation_fee_cents, $this->event->roles()->sole()->member_discount_cents]);
        $this->event->roles()->update(['member_discount_cents' => 0]);
        $this->form()->assertSeeHtml(self::button('sibling_discount'))->assertDontSeeHtml(self::button('member_discount'));
    }

    /** How new the health data have to be is asked only where a form with health data is asked for, whatever it is called. */
    public function test_the_age_of_the_health_data_only_with_such_a_form(): void
    {
        $label = 'Health data not older than … days';
        $this->form()->assertSee($label)->assertDontSee('Safety sheet');
        Form::query()->where('health_data', true)->update(['track_missing' => false]);
        $this->form()->assertDontSee($label)->call('save')->assertHasNoFormErrors();
        $this->event->update(['forms_confirm_days' => 60]);
        $this->form()->assertSee($label); // filled in: always shown
        $this->assertSame(['Health data', 'Keep health data (years after the last event)'], [__('mail.topics.health_updates'), __('admin.settings.retention_health_years')]);
    }

    public function test_templates_and_copies_bring_their_functions_with_the_right_amounts(): void
    {
        $template = EventTemplate::query()->create(['title' => 'Camp template', 'is_template' => true, 'starts_at' => '2026-07-01 09:00', 'ends_at' => '2026-07-08 16:00',
            'bus_seats' => 50, 'sibling_mode' => 'staggered', 'sibling_amount_cents' => 2500, 'cancellation_fee_cents' => 3050, 'cancellation_text' => 'Terms']);
        $values = fn (string $title): array => Event::query()->where('title', $title)->sole()->only(['bus_seats', 'sibling_mode', 'sibling_amount_cents', 'cancellation_fee_cents', 'cancellation_text']);
        $expected = ['bus_seats' => 50, 'sibling_mode' => 'staggered', 'sibling_amount_cents' => 2500, 'cancellation_fee_cents' => 3050, 'cancellation_text' => 'Terms'];
        Livewire::test(CreateEvent::class)->assertDontSeeHtml(self::section('bus'))->assertFormFieldDoesNotExist('template');
        Livewire::test(ListEvents::class)->callAction('from_template', data: ['template' => $template->id, 'title' => 'Camp', 'starts_on' => '2027-07-07'])->assertHasNoActionErrors();
        $this->assertSame($expected, $values('Camp'));

        $this->event = app(EventCopier::class)->copy(Event::query()->where('title', 'Camp')->sole(), 'Copy', Carbon::parse('2028-07-05'));
        $this->form()->assertSeeHtml(self::section('bus'))->assertSeeHtml(self::section('cancellation'))->call('save')->assertHasNoFormErrors();
        $this->assertSame($expected, $values('Copy'));
    }
}

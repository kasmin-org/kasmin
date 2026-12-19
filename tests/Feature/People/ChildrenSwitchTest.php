<?php

namespace Tests\Feature\People;

use App\Filament\Pages\GlobalSettingsPage;
use App\Filament\Pages\OrganisationSettingsPage;
use App\Filament\Resources\Automations\Pages\CreateAutomation;
use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\Events\RelationManagers\WaitlistRelationManager;
use App\Filament\Resources\Forms\Pages\CreateForm;
use App\Filament\Resources\Mailings\Pages\CreateMailing;
use App\Models\ApiToken;
use App\Models\Event;
use App\Models\MailTemplate;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PublicForm;
use App\Models\Role;
use App\Support\Finance\SiblingDiscounts;
use App\Support\Install\Defaults;
use App\Support\People\Children;
use App\Support\People\Guardians;
use App\Support\People\Guardianships;
use App\Support\Settings;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * V6 (0.34): the switch "Use children and legal guardians" – on by default, off only while nobody has a running legal
 * guardian; off, everything about children is hidden and refused.
 */
class ChildrenSwitchTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create(['first_name' => 'Admin', 'last_name' => 'Ash']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'admin@example.org');
    }

    /** @return array{0: Person, 1: Person} guardian and child */
    private function family(): array
    {
        $guardian = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash', 'birth_date' => '1985-01-01']);
        $child = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => '2015-01-01']);
        app(Guardianships::class)->add($child, $guardian, 'test');

        return [$guardian, $child];
    }

    public function test_it_is_on_by_default_and_off_only_without_legal_guardians(): void
    {
        $this->assertTrue(Children::used());
        [$guardian, $child] = $this->family();
        $this->assertSame('One person still has a legal guardian. End this guardianship first.', Children::whyStays());
        try {
            Children::set(false, 'test');
            $this->fail('switched off with a legal guardian');
        } catch (RuntimeException) {
            $this->assertTrue(Children::used());
        }

        // The global settings (administrators only) refuse it with the reason.
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        Livewire::test(GlobalSettingsPage::class)->set('data.'.Children::SETTING, false)->assertActionMounted('confirmSwitch')->callMountedAction()
            ->assertNotified(__('switches.refused'))->assertSet('data.'.Children::SETTING, true);
        $this->assertTrue(Children::used());

        // An ended guardianship links nobody any more: then it can be switched off, and on again at any time.
        app(Guardianships::class)->end($child, $guardian, 'test');
        Livewire::test(GlobalSettingsPage::class)->set('data.'.Children::SETTING, false)->assertActionMounted('confirmSwitch')->callMountedAction()->assertRedirect(GlobalSettingsPage::getUrl());
        Settings::flush();
        $this->assertFalse(Children::used());
        $this->assertDatabaseHas('audit_events', ['action' => 'settings.use_children_changed']);
        Children::set(true, 'test');
        $this->assertTrue(Children::used());
    }

    public function test_off_nothing_about_children_is_offered(): void
    {
        Settings::set(Children::SETTING, '0');
        $guardian = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash', 'birth_date' => '1985-01-01']);
        $guardian->contactPoints()->create(['type' => 'email', 'value' => 'alex@example.org']);
        $user = self::loginAddress($guardian->id, 'alex@example.org');
        $child = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => '2015-01-01']);
        PublicForm::query()->where('kind', 'signup')->update(['active' => true]);

        try {
            app(Guardianships::class)->add($child, $guardian, 'test');
            $this->fail('a legal guardian was added');
        } catch (RuntimeException $e) {
            $this->assertSame('Children and legal guardians are not used (global settings).', $e->getMessage());
        }
        // Portal: no children, no "add child"; the own emergency contacts stay.
        $this->actingAs($user)->get('/portal')->assertOk()->assertDontSee(__('portal.add_child'))->assertSee(__('forms.emergency_contacts'));
        $this->get('/portal/children/new')->assertRedirect('/portal');
        $this->post('/portal/children', ['first_name' => 'Lou', 'last_name' => 'Ash', 'birth_date' => '2018-01-01', 'gender' => 'male'])->assertForbidden();
        $this->get('/portal/emergency-contacts')->assertOk();

        // No sibling discount.
        $event = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-07-01', 'ends_at' => '2027-07-08', 'status' => 'open', 'sibling_mode' => 'staggered', 'sibling_amount_cents' => 2500]);
        $event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 10, 'price_cents' => 30000, 'registered_by' => 'guardian']);
        $other = Person::factory()->create(['birth_date' => '2016-01-01']);
        $participations = collect([$child, $other])->map(fn (Person $p) => Participation::query()->create(['event_id' => $event->id, 'person_id' => $p->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]));
        $discounts = app(SiblingDiscounts::class)->compute($event->load('roles'), $participations);
        $this->assertSame([0, 0], array_values(array_map(fn (array $d) => $d['discount'], $discounts)));
        Settings::set(Children::SETTING, '1');
        $discounts = app(SiblingDiscounts::class)->compute($event->load('roles'), $participations);
        $this->assertSame([0, 2500], array_values(array_map(fn (array $d) => $d['discount'], $discounts)));
    }

    /** A club that begins with children later: what Kasmin itself writes to legal guardians is there, also without the content for children. */
    public function test_switched_on_later_kasmin_can_write_about_the_end_of_a_guardianship(): void
    {
        MailTemplate::query()->delete();
        Children::set(false, 'test');
        app(Defaults::class)->install('en', 'club');
        $this->assertFalse(MailTemplate::query()->where('key', 'guardianship_ended')->exists());
        Children::set(true, 'test');
        $template = MailTemplate::query()->where('key', 'guardianship_ended')->sole();
        $this->assertFalse(MailTemplate::query()->where('key', 'safety_sheet_request')->exists(), 'the content for children has a button of its own');
        $template->update(['subject' => 'Ours']);
        Children::set(true, 'test');
        $this->assertSame('Ours', $template->refresh()->subject);

        $child = self::loginAddress(Person::factory()->create(['birth_date' => now()->subYears(17)->toDateString()])->id, 'kid@example.org');
        $guardian = self::loginAddress(Person::factory()->create(['birth_date' => '1980-01-01'])->id, 'guardian@example.org');
        app(Guardianships::class)->add($child, $guardian, 'test');
        $this->travel(2)->years();
        $this->assertSame(1, app(Guardians::class)->endAtAge());
        $this->assertSame(['guardian@example.org', 'kid@example.org'], OutgoingMail::query()->orderBy('to_address')->pluck('to_address')->all());
    }

    public function test_settings_pages_hide_the_settings_for_children(): void
    {
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        Livewire::test(OrganisationSettingsPage::class)->assertFormFieldIsVisible('min_login_age')
            ->assertFormFieldDoesNotExist('max_guardians'); // 0.44: exactly one legal guardian per child
        Settings::set(Children::SETTING, '0');
        Livewire::test(OrganisationSettingsPage::class)->assertFormFieldIsHidden('min_login_age')
            ->assertFormFieldIsHidden('guardian_until_age')->assertFormFieldIsVisible('own_event_days')
            ->assertFormFieldIsHidden('own_registrations')->assertSee('Own events')->assertDontSee('Children and legal guardians'); // 0.34.1
        // Saving keeps the hidden values.
        Settings::set('min_login_age', '12');
        Livewire::test(OrganisationSettingsPage::class)->call('save')->assertHasNoFormErrors();
        Settings::flush();
        $this->assertSame('12', Settings::get('min_login_age'));
    }

    /** 0.34.1: off, the forms of the admin interface and the public event page offered choices about children. */
    public function test_off_the_forms_offer_no_choices_about_children(): void
    {
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        Settings::set(Children::SETTING, '0');
        $event = Event::query()->create(['title' => 'Assembly', 'starts_at' => '2027-07-01 18:00', 'ends_at' => '2027-07-01 21:00', 'status' => 'open', 'public_page' => true]);
        $event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 1, 'registered_by' => 'guardian']);
        Participation::query()->create(['event_id' => $event->id, 'person_id' => Person::factory()->create()->id, 'role_key' => 'child', 'status' => 'waitlist', 'registered_at' => now()]);

        Livewire::test(CreateForm::class)->assertFormFieldExists('applies_to', fn (Select $field) => array_keys($field->getOptions()) === ['all', 'adults', 'groups']);
        Livewire::test(CreateMailing::class)->assertFormFieldIsHidden('one_per_family');
        Livewire::test(CreateAutomation::class)->fillForm(['action' => 'send_template'])
            ->assertFormFieldExists('config.to', fn (Select $field) => array_keys($field->getOptions()) === ['person']);
        Livewire::test(WaitlistRelationManager::class, ['ownerRecord' => $event, 'pageClass' => EditEvent::class])->assertOk()->assertDontSee(__('events.waitlist_sibling'));
        $this->get('/events/'.$event->public_id)->assertOk()->assertDontSee(__('public.register_child'));

        Settings::set(Children::SETTING, '1');
        Livewire::test(CreateForm::class)->assertFormFieldExists('applies_to', fn (Select $field) => array_keys($field->getOptions()) === ['all', 'children', 'adults', 'groups']);
        // Package 21 (127): "siblings in one mail" only shows when a family has two or more children among the recipients.
        Livewire::test(CreateMailing::class)->assertFormFieldIsVisible('routing')->assertFormFieldIsHidden('one_per_family');
        $this->get('/events/'.$event->public_id)->assertOk()->assertSee(__('public.register_child'));
    }

    public function test_rest_reads_and_sets_the_switch(): void
    {
        $token = ApiToken::issue($this->admin, 'test', ['settings:write', 'people:write', 'people:read'])['plain'];
        $this->withToken($token)->getJson('/api/v1/settings')->assertOk()->assertJsonPath('data.use_children', '1')->assertJsonMissingPath('data.max_guardians');
        [, $child] = $this->family();
        $this->withToken($token)->patchJson('/api/v1/settings', ['use_children' => false])->assertStatus(422)
            ->assertJsonPath('errors.use_children.0', 'One person still has a legal guardian. End this guardianship first.');
        $guardian = $child->guardians()->firstOrFail();
        $this->withToken($token)->deleteJson('/api/v1/people/'.$child->public_id.'/guardians/'.$guardian->public_id)->assertOk()->assertJsonPath('data', null);
        $this->withToken($token)->patchJson('/api/v1/settings', ['use_children' => false])->assertOk()->assertJsonPath('data.use_children', '0');
        $this->withToken($token)->postJson('/api/v1/people/'.$child->public_id.'/guardians', ['guardian' => $guardian->public_id])->assertStatus(422)
            ->assertJsonPath('message', 'Children and legal guardians are not used (global settings).');
        $this->withToken($token)->putJson('/api/v1/people/'.$child->public_id.'/guardian', ['guardian' => $guardian->public_id])->assertStatus(422)
            ->assertJsonPath('message', 'Children and legal guardians are not used (global settings).');
        $this->assertDatabaseHas('audit_events', ['action' => 'settings.use_children_changed']);
    }
}

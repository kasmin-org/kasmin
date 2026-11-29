<?php

namespace Tests\Feature\People;

use App\Filament\Pages\GlobalSettingsPage;
use App\Filament\Pages\OrganisationSettingsPage;
use App\Models\ApiToken;
use App\Models\Event;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PublicForm;
use App\Models\Role;
use App\Models\User;
use App\Support\Finance\SiblingDiscounts;
use App\Support\Install\Defaults;
use App\Support\People\Children;
use App\Support\People\Guardianships;
use App\Support\Settings;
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

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create(['first_name' => 'Admin', 'last_name' => 'Ash']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = User::query()->create(['name' => 'Admin', 'email' => 'admin@example.org', 'password' => 'x', 'person_id' => $person->id]);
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
        Livewire::test(GlobalSettingsPage::class)->fillForm([Children::SETTING => false])->call('save')->assertHasFormErrors([Children::SETTING]);
        $this->assertTrue(Children::used());

        // An ended guardianship links nobody any more: then it can be switched off, and on again at any time.
        app(Guardianships::class)->end($child, $guardian, 'test');
        Livewire::test(GlobalSettingsPage::class)->fillForm([Children::SETTING => false])->call('save')->assertHasNoFormErrors();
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
        $guardian->contactPoints()->create(['type' => 'email', 'value' => 'alex@example.org', 'purposes' => ['login'], 'is_primary' => true]);
        $user = User::query()->create(['name' => 'Alex', 'email' => 'alex@example.org', 'password' => 'x', 'person_id' => $guardian->id]);
        $child = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => '2015-01-01']);
        PublicForm::query()->where('kind', 'signup')->update(['active' => true]);

        try {
            app(Guardianships::class)->add($child, $guardian, 'test');
            $this->fail('a legal guardian was added');
        } catch (RuntimeException $e) {
            $this->assertSame('Children and legal guardians are not used (global settings).', $e->getMessage());
        }
        // Portal: no children, no "add child", no invitation; the own emergency contacts stay.
        $this->actingAs($user)->get('/portal')->assertOk()->assertDontSee(__('portal.add_child'))->assertDontSee(__('portal.invite_guardian'))->assertSee(__('forms.emergency_contacts'));
        $this->get('/portal/children/new')->assertRedirect('/portal');
        $this->post('/portal/children', ['first_name' => 'Lou', 'last_name' => 'Ash', 'birth_date' => '2018-01-01', 'gender' => 'male'])->assertForbidden();
        $this->post('/portal/guardians', ['first_name' => 'Lee', 'last_name' => 'Birch', 'email' => 'lee@example.org'])->assertSessionHasErrors('email');
        $this->get('/portal/emergency-contacts')->assertOk();

        // No sibling discount.
        $event = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-07-01', 'ends_at' => '2027-07-08', 'status' => 'open', 'sibling_mode' => 'staggered', 'sibling_amount_cents' => 2500]);
        $event->roles()->create(['role_key' => 'child', 'capacity' => 10, 'price_cents' => 30000, 'counts_as_sibling' => true]);
        $other = Person::factory()->create(['birth_date' => '2016-01-01']);
        $participations = collect([$child, $other])->map(fn (Person $p) => Participation::query()->create(['event_id' => $event->id, 'person_id' => $p->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]));
        $discounts = app(SiblingDiscounts::class)->compute($event->load('roles'), $participations);
        $this->assertSame([0, 0], array_values(array_map(fn (array $d) => $d['discount'], $discounts)));
        Settings::set(Children::SETTING, '1');
        $discounts = app(SiblingDiscounts::class)->compute($event->load('roles'), $participations);
        $this->assertSame([0, 2500], array_values(array_map(fn (array $d) => $d['discount'], $discounts)));
    }

    public function test_settings_pages_hide_the_settings_for_children(): void
    {
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        Livewire::test(OrganisationSettingsPage::class)->assertFormFieldIsVisible('max_guardians')->assertFormFieldIsVisible('gender_note_female');
        Settings::set(Children::SETTING, '0');
        Livewire::test(OrganisationSettingsPage::class)->assertFormFieldIsHidden('max_guardians')->assertFormFieldIsHidden('min_login_age')
            ->assertFormFieldIsHidden('guardian_until_age')->assertFormFieldIsHidden('gender_note_female')->assertFormFieldIsVisible('own_event_days');
        // Saving keeps the hidden values.
        Settings::set('max_guardians', '4');
        Livewire::test(OrganisationSettingsPage::class)->call('save')->assertHasNoFormErrors();
        Settings::flush();
        $this->assertSame('4', Settings::get('max_guardians'));
    }

    public function test_rest_reads_and_sets_the_switch(): void
    {
        $token = ApiToken::issue($this->admin, 'test', ['settings:write', 'people:write', 'people:read'])['plain'];
        $this->withToken($token)->getJson('/api/v1/settings')->assertOk()->assertJsonPath('data.use_children', '1')->assertJsonPath('data.max_guardians', '3');
        [, $child] = $this->family();
        $this->withToken($token)->patchJson('/api/v1/settings', ['use_children' => false])->assertStatus(422)
            ->assertJsonPath('errors.use_children.0', 'One person still has a legal guardian. End this guardianship first.');
        $guardian = $child->guardians()->firstOrFail();
        $this->withToken($token)->deleteJson('/api/v1/people/'.$child->public_id.'/guardians/'.$guardian->public_id)->assertOk()->assertJsonCount(0, 'data');
        $this->withToken($token)->patchJson('/api/v1/settings', ['use_children' => false])->assertOk()->assertJsonPath('data.use_children', '0');
        $this->withToken($token)->postJson('/api/v1/people/'.$child->public_id.'/guardians', ['guardian' => $guardian->public_id])->assertStatus(422)
            ->assertJsonPath('message', 'Children and legal guardians are not used (global settings).');
        $this->assertDatabaseHas('audit_events', ['action' => 'settings.use_children_changed']);
    }
}

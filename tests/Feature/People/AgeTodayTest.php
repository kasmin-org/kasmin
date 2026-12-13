<?php

namespace Tests\Feature\People;

use App\Filament\Resources\People\Pages\EditPerson;
use App\Filament\Resources\People\Pages\ViewPerson;
use App\Models\Event;
use App\Models\Person;
use App\Models\PublicForm;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\People\AgeToday;
use App\Support\People\Guardianships;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Package 12b: next to the birth date of the master data the age as of today – in the administration, the portal and the
 * public forms; at once by a small script, without JavaScript once the page comes back from the server. A date in the
 * future gets a hint instead of an age.
 */
class AgeTodayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-05 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
    }

    public function test_the_text_counts_full_years_and_warns_of_a_date_in_the_future(): void
    {
        $this->assertSame('Age today: 10 years', AgeToday::text('2016-12-05'), 'the birthday today counts');
        $this->assertSame('Age today: 9 years', AgeToday::text('2016-12-06'));
        $this->assertSame('Age today: 1 year', AgeToday::text(Carbon::parse('2025-01-01')));
        $this->assertSame('Age today: under 1 year', AgeToday::text('2026-12-05'));
        $this->assertSame('This date is in the future – please check it.', AgeToday::text('2026-12-06'));
        $this->assertNull(AgeToday::text(''));
        $this->assertNull(AgeToday::text('2026-02-31'));
        $this->assertNull(AgeToday::text(null));
        $this->assertSame(['zero' => 'Age today: under 1 year', 'one' => 'Age today: 1 year', 'many' => 'Age today: :age years', 'future' => 'This date is in the future – please check it.'], AgeToday::texts());
        app()->setLocale('de');
        $this->assertSame('Alter heute: 10 Jahre', AgeToday::text('2016-05-01'));
        $this->assertSame('Dieses Datum liegt in der Zukunft – bitte prüfen.', AgeToday::text('2030-01-01'));
    }

    public function test_the_public_form_shows_the_age_and_after_sending_without_javascript(): void
    {
        $event = Event::query()->create(['title' => 'Alumni', 'starts_at' => '2027-07-01 09:00', 'ends_at' => '2027-07-03 16:00', 'status' => 'open']);
        $event->roles()->create(['role_key' => 'staff', 'capacity' => 10, 'registered_by' => 'self']);
        PublicForm::query()->create(['slug' => 'event', 'kind' => 'event', 'event_id' => $event->id, 'role_key' => 'staff', 'title' => ['en' => 'Alumni', 'de' => 'x'], 'active' => true]);

        $this->get('/f/event')->assertOk()->assertSeeHtml('data-age-today')->assertSeeHtml('aria-describedby="birth_date-age birth_date-error"')->assertSeeHtml('data-texts=');
        // Sent with a mistake: the page comes back with the date and its age (no JavaScript needed).
        $this->from('/f/event')->post('/f/event', ['first_name' => 'Robin', 'last_name' => 'Example', 'email' => 'robin@example.org', 'birth_date' => '1990-05-05', 'locale' => 'en'])
            ->assertRedirect('/f/event')->assertSessionHasErrors('privacy');
        $this->get('/f/event')->assertSee('Age today: 36 years');
    }

    public function test_the_portal_shows_the_age_for_a_new_child_and_on_the_page_of_the_child(): void
    {
        $guardian = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash', 'locale' => 'en', 'birth_date' => '1985-01-01']);
        $child = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => '2016-05-01', 'locale' => 'en']);
        app(Guardianships::class)->add($child, $guardian, 'test');
        $login = self::loginAddress($guardian->id, 'alex@example.org');

        $this->actingAs($login)->get('/portal/children/new')->assertOk()->assertSeeHtml('data-age-today')->assertSeeHtml('id="birth_date"');
        $this->actingAs($login)->get('/portal/children/'.$child->public_id)->assertOk()->assertSee('Age today: 10 years');
    }

    public function test_the_person_form_and_page_of_the_administration_show_the_age(): void
    {
        $admin = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($admin->id, 'admin@example.org'))->withSession(['two_factor_passed' => true]);
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => '2016-05-01']);

        Livewire::test(EditPerson::class, ['record' => $kim->getRouteKey()])->assertOk()
            ->assertSeeHtml('data-age-today')->assertSee('Age today: 10 years')
            // Alpine reads the field on the page; a request (e.g. saving) writes the text on the server as well.
            ->assertSeeHtml('$wire.$get(')
            ->fillForm(['birth_date' => '2027-01-01'])->call('save')->assertHasFormErrors(['birth_date'])
            ->assertSee('This date is in the future – please check it.');
        Livewire::test(ViewPerson::class, ['record' => $kim->getRouteKey()])->assertOk()->assertSee('Age today: 10 years');
    }
}

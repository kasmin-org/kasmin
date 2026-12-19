<?php

namespace Tests\Feature\System;

use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\People\Pages\EditPerson;
use App\Models\Event;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PersonFieldValue;
use App\Models\PublicForm;
use App\Models\PublicSubmission;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\RuntimeSettings;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\MessageBag;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** N11 (33): dates are typed or picked – in the administration, the portal and the public forms. */
class DateFieldTest extends TestCase
{
    use RefreshDatabase;

    private const string MESSAGE = 'Das ist kein gültiges Datum. Beispiel: 18.12.2026';

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('de');
        DB::table('system_meta')->updateOrInsert(['key' => 'default_locale'], ['value' => 'de']);
        app(Defaults::class)->installRoles();
    }

    private function administrator(): void
    {
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($admin, 'admin@example.org'))->withSession(['login_scope' => 'full', 'two_factor_passed' => true]);
    }

    /**
     * @param  Testable<covariant Component>  $page
     * @return list<string> the messages at a field of the page
     */
    private static function messages(Testable $page, string $field): array
    {
        $errors = $page->errors();
        self::assertInstanceOf(MessageBag::class, $errors);

        return array_values(array_filter($errors->get($field), is_string(...)));
    }

    public function test_the_administration_refuses_a_text_that_is_no_date_with_one_message_when_the_field_is_left_and_when_saving(): void
    {
        $this->administrator();
        $person = Person::factory()->create(['birth_date' => '2015-05-03']);
        $page = Livewire::test(EditPerson::class, ['record' => $person->getKey()])->assertFormSet(['birth_date' => '2015-05-03'])
            ->assertSeeHtml('kasminDate(')->assertSeeHtml('placeholder="TT.MM.JJJJ"');
        foreach (['31.02.2015', '12/18/2015', 'gestern'] as $text) { // the browser sends what it cannot read as it is
            $page->set('data.birth_date', $text)->assertSet('data.birth_date', $text);
            $this->assertSame([self::MESSAGE], self::messages($page, 'data.birth_date'), $text);
            $page->call('save');
            $this->assertSame([self::MESSAGE], self::messages($page, 'data.birth_date'), $text);
        }
        $this->assertSame('2015-05-03', $person->refresh()->birth_date?->toDateString(), 'nothing is saved');
        $page->set('data.birth_date', '2014-01-02')->call('save')->assertHasNoFormErrors();
        $this->assertSame('2014-01-02', $person->refresh()->birth_date?->toDateString());
    }

    public function test_a_date_with_a_time_is_kept_in_the_time_zone_of_the_settings(): void
    {
        $this->administrator();
        Settings::set('timezone', 'Europe/Vienna');
        RuntimeSettings::apply();
        $event = Event::query()->create(['title' => 'Probe', 'starts_at' => '2027-07-03 08:00', 'ends_at' => '2027-07-03 10:00', 'status' => 'draft']); // UTC, as stored
        $page = Livewire::test(EditEvent::class, ['record' => $event->getKey()])->assertSet('data.starts_at', '2027-07-03 10:00');
        $page->set('data.starts_at', '2027-07-03 09:30')->set('data.ends_at', '2027-07-03 25:00')->call('save');
        $this->assertSame(self::MESSAGE, self::messages($page, 'data.ends_at')[0] ?? null);
        $page->set('data.ends_at', '2027-07-03 11:00')->call('save')->assertHasNoFormErrors();
        $this->assertSame(['2027-07-03 07:30', '2027-07-03 09:00'], [$event->refresh()->starts_at->utc()->format('Y-m-d H:i'), $event->ends_at->utc()->format('Y-m-d H:i')]);
    }

    public function test_a_public_form_takes_a_typed_birth_date_also_without_javascript(): void
    {
        $event = Event::query()->create(['title' => 'Ausflug', 'starts_at' => now()->addMonth(), 'ends_at' => now()->addMonth()->addDay(), 'status' => 'open']);
        $event->roles()->create(['name' => 'Teilnahme', 'registered_by' => 'self']);
        $form = PublicForm::query()->create(['kind' => 'event', 'slug' => 'ausflug', 'title' => 'Ausflug', 'event_id' => $event->id, 'active' => true, 'needs_approval' => true]);
        $this->get('/f/ausflug')->assertOk()->assertSeeHtml('data-date-field')->assertSeeHtml('placeholder="TT.MM.JJJJ"')->assertDontSeeHtml('type="date"');
        $send = fn (string $date) => $this->post('/f/ausflug', ['first_name' => 'Kim', 'last_name' => 'Probe', 'email' => 'kim@example.org', 'birth_date' => $date, 'privacy' => '1']);
        $send('31.02.1990')->assertSessionHasErrors(['birth_date' => self::MESSAGE]);
        $this->followingRedirects();
        $send('31.02.1990')->assertSeeHtml('value="31.02.1990"');
        $send('3.5.90')->assertSessionDoesntHaveErrors('birth_date');
        $submission = PublicSubmission::query()->where('public_form_id', $form->id)->sole();
        $this->assertSame('1990-05-03', $submission->data['birth_date'] ?? null);
    }

    public function test_the_portal_takes_a_typed_date_for_an_own_field(): void
    {
        $person = self::loginAddress(Person::factory()->create(['birth_date' => '1990-05-03']), 'kim@example.org');
        $field = PersonField::query()->create(['name' => 'Führerschein seit', 'type' => 'date', 'portal' => 'editable']);
        $this->actingAs($person)->withSession(['login_scope' => 'full']);
        $save = fn (string $date) => $this->post(route('portal.fields.save', $person->public_id), ['fields' => [$field->id => $date]]);
        $save('3.5.2010')->assertSessionHasNoErrors();
        $this->assertSame('2010-05-03', PersonFieldValue::query()->where('person_field_id', $field->id)->sole()->date_value?->toDateString());
        $save('31.02.2010')->assertSessionHasErrors('fields.'.$field->id);
    }
}

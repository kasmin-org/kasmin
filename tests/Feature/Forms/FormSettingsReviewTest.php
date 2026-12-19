<?php

namespace Tests\Feature\Forms;

use App\Models\Automation;
use App\Models\Event;
use App\Models\Form;
use App\Models\MailTemplate;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Automations\Engine;
use App\Support\Install\Defaults;
use App\Support\Lists\MissingSheets;
use App\Support\People\Guardianships;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Review of package N4: reminders of several forms, older definition files of a safety sheet and the setting "Send
 * reminders" with an automation that names its form.
 */
class FormSettingsReviewTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 12:00'));
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        Settings::set('organisation_name', 'Example Camp');
        $this->event = Event::query()->create(['title' => 'Summer camp 2027', 'starts_at' => '2027-04-10 09:00', 'ends_at' => '2027-04-17 16:00', 'status' => 'open']);
        $this->event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'registered_by' => 'guardian']);
    }

    private function child(string $name): Person
    {
        $guardian = Person::factory()->create(['first_name' => 'G', 'last_name' => $name, 'birth_date' => '1980-01-01']);
        $guardian->contactPoints()->create(['type' => 'email', 'value' => strtolower($name).'@example.org']);
        $child = Person::factory()->create(['first_name' => 'Kid', 'last_name' => $name, 'birth_date' => '2017-05-01']);
        app(Guardianships::class)->add($child, $guardian, 'test');
        Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $child->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);

        return $child;
    }

    private function ownForm(string $name, int $sort): Form
    {
        $form = Form::query()->create(['name' => $name, 'kind' => 'person', 'applies_to' => 'all', 'send_reminders' => true, 'track_missing' => true, 'sort' => $sort]);
        $form->fields()->create(['key' => 'answer', 'type' => 'text', 'label' => 'Answer', 'required' => true, 'sort' => 10]);

        return $form;
    }

    /** Both forms use the general reminder: the pause of the button must not take the mail of the first form for the second one. */
    public function test_review_n4_two_forms_with_the_same_reminder_template_are_both_reminded(): void
    {
        Form::query()->where('key', 'safety_sheet')->update(['send_reminders' => false, 'track_missing' => false]);
        $this->ownForm('Bike check', 50);
        $this->ownForm('Photo consent', 60);
        $this->child('Ash');
        $missing = app(MissingSheets::class);

        $result = $missing->remind($this->event, array_keys($missing->labels($this->event)));

        $this->assertSame(['sent' => 2, 'skipped' => 0], $result);
        $subjects = OutgoingMail::query()->where('mail_template_id', MailTemplate::query()->where('key', 'form_reminder')->value('id'))->pluck('subject')->sort()->values()->all();
        $this->assertSame(['Reminder: “Bike check” for Summer camp 2027', 'Reminder: “Photo consent” for Summer camp 2027'], $subjects);
        $this->assertSame(['sent' => 0, 'skipped' => 2], $missing->remind($this->event, array_keys($missing->labels($this->event))), 'the pause stays');
    }

    /** The reminders of a form stop with "Send reminders" also when the automation names the form (as after the update). */
    public function test_review_n4_switching_off_reminders_stops_the_automation_that_names_the_form(): void
    {
        $this->child('Birch');
        $automation = Automation::query()->where('key', 'safety_sheet_reminders')->firstOrFail();
        $automation->update(['active' => true, 'mode' => 'automatic', 'config' => ['form' => 'safety_sheet', 'interval_days' => 7, 'max' => 4, 'window_days' => 60]]);
        Form::query()->where('key', 'safety_sheet')->firstOrFail()->update(['send_reminders' => false]);

        $this->travelTo(now()->setTime(19, 0));
        app(Engine::class)->tick();

        $this->assertSame(0, OutgoingMail::query()->count());
    }
}

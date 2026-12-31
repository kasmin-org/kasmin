<?php

namespace Tests\Feature\Events;

use App\Filament\Resources\Events\Pages\CreateEvent;
use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\Events\Pages\ListEvents;
use App\Filament\Resources\EventTemplates\Pages\EditEventTemplate;
use App\Models\ApiToken;
use App\Models\Event;
use App\Models\EventTemplate;
use App\Models\Person;
use App\Models\Role;
use App\Support\Calendar\Recurrences;
use App\Support\Events\EventCopier;
use App\Support\Events\EventStatus;
use App\Support\Install\Defaults;
use App\Support\LocalTime;
use App\Support\Reports\DashboardData;
use App\Support\RuntimeSettings;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The registration closes at the start of the event unless another time is entered – in the form, REST, MCP, copies,
 * recurring dates and events from templates alike. After the start is allowed, with a warning. In the time zone of Vienna, so that a
 * time read or written in the wrong zone shows.
 */
class RegistrationClosesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('timezone', 'Europe/Vienna');
        RuntimeSettings::apply();
    }

    /** @param  array<string, mixed>  $more  times as they are entered: local */
    private function event(array $more = []): Event
    {
        $data = $more + ['title' => 'Trip', 'starts_at' => '2027-06-05 09:00', 'ends_at' => '2027-06-05 18:00', 'status' => 'open'];

        return Event::query()->create(LocalTime::inputs($data, EventCopier::DATES))->refresh();
    }

    private function admin(): Person
    {
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);

        return self::loginAddress($admin->id, 'admin@example.org');
    }

    private static function text(?Carbon $time): ?string
    {
        return LocalTime::local($time)?->format('Y-m-d H:i');
    }

    public function test_without_an_end_of_its_own_the_registration_closes_at_the_start(): void
    {
        $event = $this->event();
        $this->assertSame('2027-06-05 09:00', self::text($event->registration_closes_at));

        $event->update(['starts_at' => LocalTime::parse('2027-06-12 10:30'), 'ends_at' => LocalTime::parse('2027-06-12 18:00')]);
        $this->assertSame('2027-06-12 10:30', self::text($event->refresh()->registration_closes_at), 'moves with the start');

        $event->update(['registration_closes_at' => LocalTime::parse('2027-06-01 20:00')]);
        $event->update(['starts_at' => LocalTime::parse('2027-06-12 08:00')]);
        $this->assertSame('2027-06-01 20:00', self::text($event->refresh()->registration_closes_at), 'an end that was entered stays');

        $event->update(['registration_closes_at' => null]);
        $this->assertSame('2027-06-12 08:00', self::text($event->refresh()->registration_closes_at), 'emptied: the start again');

        $event->update(['title' => 'Day trip']);
        $this->assertSame('2027-06-12 08:00', self::text($event->refresh()->registration_closes_at));
    }

    /** The start is put off by an hour, but the registration is to close when it was planned to: that is entered, so it stays. */
    public function test_an_end_entered_together_with_a_new_start_stays_also_when_it_is_the_old_start(): void
    {
        $event = $this->event();
        $event->update(['starts_at' => LocalTime::parse('2027-06-05 10:00'), 'registration_closes_at' => LocalTime::parse('2027-06-05 09:00')]);
        $this->assertSame(['2027-06-05 10:00', '2027-06-05 09:00'], [self::text($event->refresh()->starts_at), self::text($event->registration_closes_at)]);
    }

    /** 31 October 2027: the clocks go back. The same time of day on the other side of the change, and still exactly the start. */
    public function test_copies_templates_and_recurring_dates_across_the_change_of_summer_time(): void
    {
        $event = $this->event(['starts_at' => '2027-10-29 00:30', 'ends_at' => '2027-10-29 20:00']);
        $copy = app(EventCopier::class)->copy($event, 'Copy', Carbon::parse('2027-11-05'))->refresh();
        $this->assertSame(['2027-11-05 00:30', '2027-11-05 00:30'], [self::text($copy->starts_at), self::text($copy->registration_closes_at)]);

        // Saved as a template, "at the start" is no date but stays empty; the event made from it closes at its own start.
        $template = EventTemplate::query()->findOrFail(app(EventCopier::class)->copy($event, 'Template', $event->starts_at, asTemplate: true)->id);
        $this->assertNull($template->registration_closes_at);
        $made = app(EventCopier::class)->copy($template, 'Made', Carbon::parse('2028-02-01'))->refresh();
        $this->assertSame(['2028-02-01 00:30', '2028-02-01 00:30'], [self::text($made->starts_at), self::text($made->registration_closes_at)]);

        app(Recurrences::class)->create($event->refresh(), ['frequency' => 'weekly', 'interval' => 1, 'count' => 3]);
        $dates = Event::query()->where('recurrence_id', $event->refresh()->getAttribute('recurrence_id'))->oldest('starts_at')->get();
        $expected = ['2027-10-29 00:30', '2027-11-05 00:30', '2027-11-12 00:30'];
        $this->assertSame([$expected, $expected], [$dates->map(fn (Event $e) => self::text($e->starts_at))->all(), $dates->map(fn (Event $e) => self::text($e->registration_closes_at))->all()]);

        // Another time of day for all of them: every date closes at its new start.
        $event->update(['starts_at' => LocalTime::parse('2027-10-29 08:00')]);
        app(Recurrences::class)->apply($event->refresh(), 'all', ['time']);
        $this->assertSame(['2027-10-29 08:00', '2027-11-05 08:00', '2027-11-12 08:00'], Event::query()->whereKey($dates->modelKeys())->oldest('starts_at')->get()
            ->map(fn (Event $e) => self::text($e->registration_closes_at))->all());
    }

    public function test_the_status_by_date(): void
    {
        $event = $this->event(['registration_opens_at' => '2027-03-27 08:00', 'status' => 'announced']); // the night after it summer time begins
        $late = $this->event(['title' => 'Late', 'starts_at' => '2027-03-29 09:00', 'ends_at' => '2027-04-02 12:00', 'registration_closes_at' => '2027-03-30 20:00']);
        $at = function (Event $event, string $local): string {
            $this->travelTo(LocalTime::parse($local));
            app(EventStatus::class)->tick();

            return $event->refresh()->status;
        };
        $this->assertSame('announced', $at($event, '2027-03-27 07:59'));
        $this->assertSame('open', $at($event, '2027-03-27 08:00'));
        // Late registrations: the registration stays open after the start, then the event is running.
        $this->assertSame('open', $at($late, '2027-03-29 09:01'));
        $this->assertTrue($late->isOpenForRegistration());
        $this->assertSame('open', $at($late, '2027-03-30 19:59'));
        $this->assertSame('running', $at($late, '2027-03-30 20:00'));
        $this->assertSame('finished', $at($late, '2027-04-02 12:00'));
        // At the start the registration is over and the event runs, in one step.
        $this->assertSame('open', $at($event, '2027-06-05 08:59'));
        $this->assertSame('running', $at($event, '2027-06-05 09:00'));
        $this->assertFalse($event->isOpenForRegistration());
    }

    public function test_the_dashboard_warns_only_of_an_end_that_was_entered(): void
    {
        $event = $this->event(['starts_at' => '2027-03-05 09:00', 'ends_at' => '2027-03-05 18:00']);
        $this->assertSame([], app(DashboardData::class)->warnings());
        $event->update(['registration_closes_at' => LocalTime::parse('2027-03-04 20:00')]);
        $this->assertSame(['Registration closes in 3 days: Trip'], array_column(app(DashboardData::class)->warnings(), 'text'));
    }

    public function test_the_form_shows_the_end_at_once_and_warns_without_blocking(): void
    {
        $this->actingAs($this->admin());
        $late = __('admin.event.closes_late');
        $form = Livewire::test(CreateEvent::class)->fillForm(['title' => 'Trip', 'starts_at' => '2027-06-05 09:00', 'ends_at' => '2027-06-05 18:00', 'roles' => []])
            ->assertSet('data.registration_closes_at', '2027-06-05 09:00')->assertDontSee($late);
        $form->set('data.starts_at', '2027-06-12 10:30')->assertSet('data.registration_closes_at', '2027-06-12 10:30');
        // Another time than the start is a choice of its own; the field holds the start until another one is entered.
        $form->assertSet('data.registration_closes_at_limited', '0')->set('data.registration_closes_at_limited', '1')
            ->set('data.registration_closes_at', '2027-06-20 20:00')->assertSee($late);
        $form->set('data.starts_at', '2027-06-19 10:30')->assertSet('data.registration_closes_at', '2027-06-20 20:00')->assertSee($late);
        // Back to "with the start": the warning goes, the typed time stays for when it is chosen again.
        $form->set('data.registration_closes_at_limited', '0')->assertDontSee($late)->assertSet('data.registration_closes_at', '2027-06-20 20:00')
            ->set('data.registration_closes_at_limited', '1')->assertSee($late);
        // Text that is no date stays where it was typed, and saving names the field.
        $form->set('data.registration_closes_at', '31.2.')->assertSet('data.registration_closes_at', '31.2.')
            ->set('data.starts_at', '2027-06-12 09:00')->assertSet('data.registration_closes_at', '31.2.')
            ->call('create')->assertHasFormErrors(['registration_closes_at']);
        $form->set('data.registration_closes_at', '2027-06-13 20:00')->set('data.ends_at', '2027-06-14 18:00')->call('create')->assertHasNoFormErrors();
        $event = Event::query()->where('title', 'Trip')->sole();
        $this->assertSame(['2027-06-12 09:00', '2027-06-13 20:00'], [self::text($event->starts_at), self::text($event->registration_closes_at)]);

        Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()])->assertSet('data.registration_closes_at_limited', '1')->assertSee($late)
            ->set('data.registration_closes_at_limited', '0')->assertDontSee($late)
            ->set('data.starts_at', '2027-06-13 09:30')->call('save')->assertHasNoFormErrors();
        $this->assertSame('2027-06-13 09:30', self::text($event->refresh()->registration_closes_at));
    }

    /** The dates of a template move with the start in local days and keep their local time of day, also for a start soon after midnight. */
    public function test_a_template_makes_an_event_with_local_times(): void
    {
        $this->actingAs($this->admin());
        $template = EventTemplate::query()->create(LocalTime::inputs(['title' => 'Night walk', 'is_template' => true, 'starts_at' => '2027-07-01 00:30', 'ends_at' => '2027-07-01 06:00',
            'registration_opens_at' => '2027-02-01 08:00', 'answers_until' => '2027-06-30'], ['starts_at', 'ends_at', 'registration_opens_at']));
        $this->assertNull($template->refresh()->registration_closes_at);
        Livewire::test(EditEventTemplate::class, ['record' => $template->id])->assertSet('data.registration_closes_at', null)
            ->set('data.starts_at', '2027-07-01 01:00')->assertSet('data.registration_closes_at', null)->call('save')->assertHasNoFormErrors();
        $this->assertNull($template->refresh()->registration_closes_at);

        // The empty form has no template: "From a template …" makes the event.
        Livewire::test(CreateEvent::class)->assertFormFieldDoesNotExist('template');
        Livewire::test(ListEvents::class)->callAction('from_template', data: ['template' => $template->id, 'title' => 'Night walk 2027', 'starts_on' => '2027-07-11'])->assertHasNoActionErrors();
        $made = Event::query()->where('title', 'Night walk 2027')->firstOrFail();
        $this->assertSame(['2027-02-11 08:00', '2027-07-10', '2027-07-11 06:00'], [self::text($made->registration_opens_at), $made->answers_until?->toDateString(), self::text($made->ends_at)]);
    }

    public function test_rest_answers_with_the_end_and_a_warning(): void
    {
        $token = ApiToken::issue($this->admin(), 'app', ['events:read', 'events:write'])['plain'];
        $late = __('admin.event.closes_late');
        $id = $this->withToken($token)->postJson('/api/v1/events', ['title' => 'Trip', 'starts_at' => '2027-06-05T09:00', 'ends_at' => '2027-06-05T18:00'])->assertCreated()
            ->assertJsonPath('data.registration_closes_at', '2027-06-05T09:00:00+02:00')->assertJsonPath('warnings', [])->json('data.id');
        $url = '/api/v1/events/'.(is_string($id) ? $id : '');
        $this->withToken($token)->patchJson($url, ['starts_at' => '2027-06-05T10:00'])->assertOk()->assertJsonPath('data.registration_closes_at', '2027-06-05T10:00:00+02:00');
        $this->withToken($token)->patchJson($url, ['registration_closes_at' => '2027-06-05T12:00'])->assertOk()
            ->assertJsonPath('data.registration_closes_at', '2027-06-05T12:00:00+02:00')->assertJsonPath('warnings', [$late]);
        $this->withToken($token)->patchJson($url, ['registration_closes_at' => null])->assertOk()->assertJsonPath('data.registration_closes_at', '2027-06-05T10:00:00+02:00')->assertJsonPath('warnings', []);
        // It cannot open after it closes, also when it closes at the start.
        $this->withToken($token)->patchJson($url, ['registration_opens_at' => '2027-06-05T11:00'])->assertUnprocessable()->assertJsonValidationErrors('registration_closes_at');
        $this->withToken($token)->postJson('/api/v1/event-templates', ['title' => 'Trip', 'starts_at' => '2027-06-05T09:00', 'ends_at' => '2027-06-05T18:00'])->assertCreated()
            ->assertJsonPath('data.registration_closes_at', null)->assertJsonPath('warnings', []);
    }
}

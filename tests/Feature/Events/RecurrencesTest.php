<?php

namespace Tests\Feature\Events;

use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\Events\Pages\EventRecurrencePage;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Event;
use App\Models\EventRecurrence;
use App\Models\EventRole;
use App\Models\Form;
use App\Models\MembershipType;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\FlatRates;
use App\Support\Calendar\RecurrenceRule;
use App\Support\Calendar\Recurrences;
use App\Support\Events\EventCopier;
use App\Support\Events\Registrations;
use App\Support\Finance\Billing;
use App\Support\Install\Defaults;
use App\Support\People\EventMemberships;
use App\Support\People\Memberships;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as Events;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Recurring dates (V14): the rule, the dates as copies with everything configured, single dates moved or cancelled alone,
 * changes for the following or all dates, a new rule from a day on, single events again – in the admin interface, the
 * REST API and MCP, with the rights of the person.
 */
class RecurrencesTest extends TestCase
{
    use RefreshDatabase;

    private Event $evening;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->travelTo(Carbon::parse('2026-12-01 10:00'));
        Storage::fake('local');
        Storage::disk('local')->put('event-documents/way.pdf', '%PDF-1.4');
        $form = Form::query()->create(['key' => 'evening_questions', 'kind' => 'registration', 'name' => 'Questions']);
        // The first Tuesday of January 2027, 19:00–21:30, with roles, a price, a payment plan, questions and a document.
        $this->evening = Event::query()->create(['title' => 'Open evening', 'status' => 'open', 'starts_at' => '2027-01-05 19:00', 'ends_at' => '2027-01-05 21:30',
            'location' => 'Club house', 'public_page' => true, 'registration_closes_at' => '2027-01-04 12:00']);
        $this->evening->roles()->create(['role_key' => 'guest', 'capacity' => 6, 'registered_by' => 'self', 'price_cents' => 500, 'registration_form_id' => $form->id]);
        $this->evening->installments()->create(['key' => 'price', 'label' => 'Fee', 'kind' => 'rest', 'due_days' => 7, 'sort' => 1]);
        $this->evening->documents()->create(['title' => 'Way to the house', 'path' => 'event-documents/way.pdf', 'visibility' => 'public']);
        $this->evening->flatRates()->create(['name' => 'Mileage', 'amount_cents' => 42, 'unit' => 'km']);
    }

    private function admin(): Person
    {
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $user = self::loginAddress($person->id, 'ada@example.org');
        $this->actingAs($user)->withSession(['two_factor_passed' => true]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<string>
     */
    private function days(array $rule, string $first): array
    {
        return array_map(fn (CarbonImmutable $d) => $d->toDateString(), RecurrenceRule::fromInput($rule, Carbon::parse($first))->dates());
    }

    private function register(Event $event): Participation
    {
        $person = Person::factory()->create(['birth_date' => '1990-01-01']);

        return Participation::query()->create(['event_id' => $event->id, 'person_id' => $person->id, 'role_key' => 'guest', 'status' => 'registered', 'registered_at' => now()]);
    }

    public function test_the_rule_gives_the_days(): void
    {
        // Every first Tuesday, six dates.
        $this->assertSame(['2027-01-05', '2027-02-02', '2027-03-02', '2027-04-06', '2027-05-04', '2027-06-01'], $this->days(['frequency' => 'monthly', 'count' => 6], '2027-01-05'));
        // Every second week on Monday and Thursday, until 2027-01-31: the first day counts even though it is a Tuesday.
        $this->assertSame(['2027-01-05', '2027-01-07', '2027-01-18', '2027-01-21'], $this->days(['frequency' => 'weekly', 'interval' => 2, 'weekdays' => [1, 4], 'until' => '2027-01-31'], '2027-01-05'));
        // On the 31st: months without it are left out.
        $this->assertSame(['2027-01-31', '2027-03-31', '2027-05-31'], $this->days(['frequency' => 'monthly', 'monthly_by' => 'day', 'count' => 3], '2027-01-31'));
        // The last Friday of every second month.
        $this->assertSame(['2027-01-29', '2027-03-26', '2027-05-28'], $this->days(['frequency' => 'monthly', 'interval' => 2, 'week_of_month' => -1, 'weekday' => 5, 'until' => '2027-06-30'], '2027-01-29'));
        // A day in the fifth week means "the last".
        $this->assertSame(['2027-01-29', '2027-02-26'], $this->days(['frequency' => 'monthly', 'count' => 2], '2027-01-29'));
        // Every third day.
        $this->assertSame(['2027-01-05', '2027-01-08', '2027-01-11'], $this->days(['frequency' => 'daily', 'interval' => 3, 'count' => 3], '2027-01-05'));
        $this->assertSame('Every month on the first Tuesday, 6 dates', RecurrenceRule::fromInput(['frequency' => 'monthly', 'count' => 6], Carbon::parse('2027-01-05'))->describe());
        $this->assertCount(RecurrenceRule::MAX_DATES, $this->days(['frequency' => 'daily', 'until' => '2031-12-31'], '2027-01-05'), 'never more than the maximum');

        foreach ([
            [['frequency' => 'weekly'], 'until'], [['frequency' => 'weekly', 'until' => '2027-02-01', 'count' => 3], 'count'], [['frequency' => 'hourly', 'count' => 2], 'frequency'],
            [['frequency' => 'weekly', 'until' => '2026-12-31'], 'until'], [['frequency' => 'weekly', 'until' => '2033-01-01'], 'until'], [['frequency' => 'weekly', 'count' => 201], 'count'],
            [['frequency' => 'weekly', 'weekdays' => [8], 'count' => 2], 'weekdays'], [['frequency' => 'monthly', 'week_of_month' => 5, 'count' => 2], 'week_of_month'], [['frequency' => 'daily', 'interval' => 0, 'count' => 2], 'interval'],
        ] as [$rule, $field]) {
            try {
                RecurrenceRule::fromInput($rule, Carbon::parse('2027-01-05'));
                $this->fail('accepted '.json_encode($rule));
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($field, $e->errors(), (string) json_encode($rule));
            }
        }
    }

    public function test_the_dates_are_copies_with_everything_configured(): void
    {
        $this->admin();
        $recurrence = app(Recurrences::class)->create($this->evening, ['frequency' => 'monthly', 'count' => 4]);
        $dates = $recurrence->events()->get()->all();
        $this->assertSame(['2027-01-05 19:00', '2027-02-02 19:00', '2027-03-02 19:00', '2027-04-06 19:00'], collect($dates)->map(fn (Event $e) => $e->starts_at->format('Y-m-d H:i'))->all());
        $this->assertSame(['2027-01-05 21:30', '2027-02-02 21:30'], collect($dates)->take(2)->map(fn (Event $e) => $e->ends_at->format('Y-m-d H:i'))->all());
        $second = $dates[1];
        $this->assertSame(['Open evening', 'Club house', true, 'open', '2027-02-02'], [$second->title, $second->location, $second->public_page, $second->status, $second->recurrence_date?->toDateString()]);
        $this->assertSame('2027-02-01 12:00', $second->registration_closes_at?->format('Y-m-d H:i'), 'dates move with the day');
        $this->assertSame([6, 500, $this->evening->roles()->value('registration_form_id')], [$second->roles()->value('capacity'), $second->roles()->value('price_cents'), $second->roles()->value('registration_form_id')]);
        $this->assertSame(['Fee'], $second->installments()->pluck('label')->all());
        $this->assertSame(['event-documents/way.pdf'], $second->documents()->pluck('path')->all());
        $this->assertSame(['Mileage'], $second->flatRates()->pluck('name')->all());
        $this->assertSame($this->evening->id, $recurrence->source_event_id);
        $this->assertSame(1, AuditEvent::query()->where('action', 'event.recurrence_created')->count());
        $this->assertSame('events', AuditEvent::query()->where('action', 'event.recurrence_created')->value('category'));

        // A copy of a date is a single event again.
        $copy = app(EventCopier::class)->copy($second, 'Special evening', Carbon::parse('2027-07-01'));
        $this->assertNull($copy->recurrence_id);

        $this->expectException(ValidationException::class);
        app(Recurrences::class)->create($second, ['frequency' => 'weekly', 'count' => 2]);
    }

    public function test_the_dates_keep_the_own_roles_the_membership_for_the_duration_and_the_member_discount(): void
    {
        $this->admin();
        // Own roles (V4), a membership for the duration of the event (V3) and a member discount (V5) on the first date.
        $type = MembershipType::query()->create(['name' => 'Evening member', 'validity' => 'event', 'pays_fee' => true, 'fee_cents' => 100]);
        $yearly = MembershipType::query()->create(['name' => 'Member', 'pays_fee' => true, 'fee_cents' => 3000]);
        $this->evening->update(['membership_fee' => 'extra']);
        $this->evening->roles()->update(['name' => 'Visitor', 'for_guests' => true, 'sort' => 2, 'member_discount_percent' => 10, 'event_membership_type_id' => $type->id]);
        $this->evening->roles()->create(['name' => 'Hosts', 'kind' => 'care', 'registered_by' => 'self', 'sort' => 1, 'member_discount_cents' => 200]);
        $dates = app(Recurrences::class)->create($this->evening, ['frequency' => 'monthly', 'count' => 3])->events()->get()->all();
        $roles = fn (Event $e) => $e->roles()->get()->map(fn (EventRole $r) => [$r->role_key, $r->name, $r->kind, $r->for_guests, $r->member_discount_cents, $r->member_discount_percent, $r->event_membership_type_id])->all();
        $this->assertSame([['hosts', 'Hosts', 'care', false, 200, 0, null], ['guest', 'Visitor', 'participant', true, 0, 10, $type->id]], $roles($dates[1]), 'names, kinds, order and keys');
        $this->assertSame('extra', $dates[1]->refresh()->membership_fee);

        // A registration for a date makes a member for that date, not for the first one.
        $guest = Person::factory()->create(['birth_date' => '1990-01-01']);
        $participation = app(Registrations::class)->register($dates[1], $guest, 'guest', $guest, true);
        $membership = EventMemberships::of($participation) ?? $this->fail('no membership for the duration');
        $this->assertSame([$type->id, '2027-02-02', '2027-02-02'], [(int) $membership->membership_type_id, $membership->getAttribute('starts_on')?->toDateString(), $membership->getAttribute('ends_on')?->toDateString()]);
        // The member discount of the date: 10 % of its price for a member of the yearly type.
        $member = Person::factory()->create(['birth_date' => '1985-01-01']);
        Memberships::add($member, $yearly, '2026-01-01');
        $host = app(Registrations::class)->register($dates[2], $member, 'guest', $member, true);
        $this->assertSame(50, app(Billing::class)->memberDiscount(Event::query()->findOrFail($dates[2]->id), $host));

        // The configuration carried over: the date with a registration keeps its roles, the others take the new ones.
        Participation::query()->whereKey($host->id)->delete();
        $this->evening->roles()->where('role_key', 'guest')->update(['name' => 'Guest of the evening', 'member_discount_percent' => 20]);
        app(Recurrences::class)->apply($this->evening->refresh(), 'all', [], configuration: true);
        $this->assertSame(['Visitor', 10], [$dates[1]->roles()->where('role_key', 'guest')->value('name'), (int) $dates[1]->roles()->where('role_key', 'guest')->value('member_discount_percent')]);
        $this->assertSame(['Guest of the evening', 20, $type->id], [$dates[2]->roles()->where('role_key', 'guest')->value('name'), (int) $dates[2]->roles()->where('role_key', 'guest')->value('member_discount_percent'),
            (int) $dates[2]->roles()->where('role_key', 'guest')->value('event_membership_type_id')]);
    }

    public function test_status_of_new_dates_follows_their_own_dates(): void
    {
        $this->admin();
        $this->evening->update(['registration_opens_at' => '2026-11-20 08:00', 'registration_closes_at' => null]);
        $dates = app(Recurrences::class)->create($this->evening, ['frequency' => 'monthly', 'count' => 3])->events()->get()->all();
        // Registration of the second date opens on 2026-12-18 (moved by four weeks): announced until then.
        $this->assertSame(['open', 'announced', 'announced'], collect($dates)->pluck('status')->all());
    }

    public function test_one_date_is_moved_or_cancelled_alone(): void
    {
        $this->admin();
        $dates = app(Recurrences::class)->create($this->evening, ['frequency' => 'monthly', 'count' => 3])->events()->get()->all();
        $dates[1]->update(['starts_at' => '2027-02-03 19:00', 'ends_at' => '2027-02-03 21:30']);
        $dates[2]->update(['status' => 'cancelled']);
        $this->assertSame(['open', 'open', 'cancelled'], collect($dates)->map(fn (Event $e) => $e->refresh()->status)->all());
        $this->assertSame('2027-02-02', app(Recurrences::class)->day($dates[1]), 'the day by the rule stays');
        $this->assertSame('2027-01-05 19:00', $this->evening->refresh()->starts_at->format('Y-m-d H:i'));
        $this->get(route('filament.admin.resources.events.recurrence', ['record' => $dates[1]]))->assertOk()->assertSee('moved from')->assertSee('Cancelled');
    }

    public function test_changes_for_the_following_or_all_dates(): void
    {
        $this->admin();
        $dates = app(Recurrences::class)->create($this->evening, ['frequency' => 'monthly', 'count' => 5])->events()->get()->all();
        $this->register($dates[4]);
        $dates[3]->update(['status' => 'cancelled']);
        $third = $dates[2];
        $third->update(['location' => 'Garden', 'starts_at' => '2027-03-02 18:30', 'ends_at' => '2027-03-02 22:00']);
        $third->roles()->update(['price_cents' => 600]);

        $result = app(Recurrences::class)->apply($third, 'following', ['location', 'time'], configuration: true);
        $this->assertSame(['2027-04-06'], array_column($result['skipped'], 'date'), 'cancelled');
        $this->assertSame(['2027-05-04'], $result['changed']);
        $this->assertSame(['2027-05-04'], array_column($result['configuration_kept'], 'date'), 'registrations keep the configuration');
        $all = array_map(fn (Event $e) => $e->refresh(), $dates);
        $this->assertSame(['Club house', 'Club house', 'Garden', 'Club house', 'Garden'], collect($all)->pluck('location')->all());
        $this->assertSame('2027-05-04 18:30–22:00', $all[4]->starts_at->format('Y-m-d H:i').'–'.$all[4]->ends_at->format('H:i'));
        $this->assertSame(500, $all[4]->roles()->value('price_cents'), 'registered: the configuration stays');
        $this->assertSame('2027-05-04', $all[4]->starts_at->toDateString(), 'the day stays');

        // All dates, all details; the configuration only where nobody is registered.
        $dates[1]->roles()->update(['capacity' => 8]);
        $result = app(Recurrences::class)->apply($all[0], 'all', ['*'], configuration: true);
        $this->assertSame(['2027-04-06'], array_column($result['skipped'], 'date'));
        $this->assertSame(['2027-02-02', '2027-03-02', '2027-05-04'], $result['changed']);
        $this->assertSame(['Club house', 'Club house', 'Club house', 'Club house', 'Club house'], collect($dates)->map(fn (Event $e) => $e->refresh()->location)->all());
        $this->assertSame('19:00', $dates[4]->starts_at->format('H:i'));
        $this->assertSame(6, $dates[1]->roles()->value('capacity'));
        $this->assertSame('2027-02-01 12:00', $dates[1]->refresh()->registration_closes_at?->format('Y-m-d H:i'));
        $this->assertSame(['event-documents/way.pdf'], $dates[1]->documents()->pluck('path')->all(), 'the shared file stays');
        $this->assertSame(2, AuditEvent::query()->where('action', 'event.recurrence_applied')->count());
    }

    public function test_a_new_rule_from_a_day_on(): void
    {
        $this->admin();
        $recurrence = app(Recurrences::class)->create($this->evening, ['frequency' => 'monthly', 'count' => 6]);
        $dates = $recurrence->events()->get()->all();
        $this->register($dates[4]); // 2027-05-04
        $dates[2]->update(['location' => 'Garden']); // 2027-03-02, the last date before the change

        // From April on every second Wednesday … until 2027-05-31.
        $plan = app(Recurrences::class)->change($recurrence, ['frequency' => 'weekly', 'interval' => 2, 'weekdays' => [3], 'until' => '2027-05-31'], Carbon::parse('2027-04-01'), dryRun: true);
        $this->assertSame(['2027-04-07', '2027-04-21', '2027-05-05', '2027-05-19'], $plan['added']);
        $this->assertSame(['2027-04-06', '2027-06-01'], $plan['removed']);
        $this->assertSame(['2027-05-04'], array_column($plan['kept'], 'date'));
        $this->assertSame(6, $recurrence->events()->count(), 'a dry run changes nothing');

        app(Recurrences::class)->change($recurrence, ['frequency' => 'weekly', 'interval' => 2, 'weekdays' => [3], 'until' => '2027-05-31'], Carbon::parse('2027-04-01'));
        $after = $recurrence->events()->get()->all();
        $this->assertSame(['2027-01-05', '2027-02-02', '2027-03-02', '2027-04-07', '2027-04-21', '2027-05-04', '2027-05-05', '2027-05-19'], collect($after)->map(fn (Event $e) => $e->starts_at->toDateString())->all());
        $this->assertSame('Garden', $after[3]->location, 'copied from the last date before');
        $this->assertSame('2027-04-07 19:00', $after[3]->starts_at->format('Y-m-d H:i'));
        $this->assertSame(['weekly', 2, '2027-04-07'], [$recurrence->refresh()->frequency, $recurrence->every, $recurrence->starts_on->toDateString()]);

        // End earlier: the dates after it go.
        $result = app(Recurrences::class)->change($recurrence, ['frequency' => 'weekly', 'interval' => 2, 'weekdays' => [3], 'until' => '2027-04-30'], Carbon::parse('2027-04-07'));
        $this->assertSame(['2027-05-05', '2027-05-19'], $result['removed']);
        $this->expectException(ValidationException::class);
        app(Recurrences::class)->change($recurrence, ['frequency' => 'weekly', 'count' => 2], Carbon::parse('2026-12-01'));
    }

    /** Runs the callback once, when the next transaction begins – a request that comes in while a change is planned. */
    private function onNextTransaction(\Closure $callback): void
    {
        $done = false;
        Events::listen(TransactionBeginning::class, function () use (&$done, $callback) {
            if (! $done) {
                $done = true;
                $callback();
            }
        });
    }

    public function test_a_registration_while_the_rule_is_changed_keeps_its_date(): void
    {
        $this->admin();
        $recurrence = app(Recurrences::class)->create($this->evening, ['frequency' => 'monthly', 'count' => 3]);
        $last = $recurrence->events()->get()->all()[2];
        // Somebody registers for the last date just when the rule is shortened: the date stays with the registration.
        $this->onNextTransaction(function () use ($last, &$participation) {
            $participation = $this->register($last);
        });
        $result = app(Recurrences::class)->change($recurrence, ['frequency' => 'monthly', 'count' => 2], $this->evening->starts_at);
        $this->assertNotNull($participation);
        $this->assertTrue(Participation::query()->whereKey($participation->id)->exists(), 'the registration was deleted with its date');
        $this->assertSame([], $result['removed']);
        $this->assertSame([$last->starts_at->toDateString()], array_column($result['kept'], 'date'));
        $this->assertSame(3, $recurrence->events()->count());
    }

    public function test_a_registration_while_the_configuration_is_carried_over_keeps_it(): void
    {
        $this->admin();
        $recurrence = app(Recurrences::class)->create($this->evening, ['frequency' => 'monthly', 'count' => 2]);
        [$first, $second] = $recurrence->events()->get()->all();
        $first->roles()->update(['price_cents' => 900]);
        $this->onNextTransaction(function () use ($second) {
            $this->register($second);
        });
        $result = app(Recurrences::class)->apply($first->refresh(), 'following', [], configuration: true);
        $this->assertSame(500, $second->roles()->value('price_cents'), 'the registration keeps the price it was made with');
        $this->assertSame(1, $second->participations()->count());
        $this->assertSame([$second->starts_at->toDateString()], array_column($result['configuration_kept'], 'date'));
        $this->assertSame([], $result['changed']);
    }

    /**
     * A flat rate somebody has is never removed (R39): carrying the configuration over leaves a date alone whose flat rates
     * are assigned – also to somebody who is not registered (e.g. a driver), whose claim keeps its rate.
     */
    public function test_a_date_whose_flat_rates_are_assigned_keeps_its_configuration(): void
    {
        $admin = $this->admin();
        $recurrence = app(Recurrences::class)->create($this->evening, ['frequency' => 'monthly', 'count' => 2]);
        [$first, $second] = $recurrence->events()->get()->all();
        $driver = Person::factory()->create(['first_name' => 'Dana', 'last_name' => 'Driver', 'birth_date' => '1985-01-01']);
        $rate = $second->flatRates()->sole();
        $claim = app(FlatRates::class)->assign($rate, $driver, 120, $admin);
        $first->roles()->update(['price_cents' => 900]);

        $result = app(Recurrences::class)->apply($first->refresh(), 'following', [], configuration: true);
        $this->assertSame($rate->id, $second->flatRates()->sole()->id, 'the assigned rate stays');
        $this->assertSame($rate->id, (int) $claim->refresh()->event_flat_rate_id);
        $this->assertSame(500, $second->roles()->value('price_cents'));
        $this->assertSame([$second->starts_at->toDateString()], array_column($result['configuration_kept'], 'date'));
        $this->assertSame('flat rates are assigned', $result['configuration_kept'][0]['reason']);
    }

    public function test_the_dates_page_of_an_event_without_recurrence_leads_to_the_event(): void
    {
        $this->admin();
        // An old link or a crawler: no error page, but the event itself.
        $this->get('/admin/events/'.$this->evening->id.'/recurrence')->assertRedirect(EventResource::getUrl('edit', ['record' => $this->evening]));
    }

    public function test_an_event_is_repeated_once(): void
    {
        $this->admin();
        // Two requests at the same time (the button pressed twice) each hold the event as it was before.
        $once = Event::query()->findOrFail($this->evening->id);
        $twice = Event::query()->findOrFail($this->evening->id);
        app(Recurrences::class)->create($once, ['frequency' => 'weekly', 'count' => 3]);
        try {
            app(Recurrences::class)->create($twice, ['frequency' => 'weekly', 'count' => 3]);
            $this->fail('the event was repeated twice');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('event', $e->errors());
        }
        $this->assertSame(1, EventRecurrence::query()->count());
        $this->assertSame(3, Event::query()->where('title', 'Open evening')->count());
    }

    public function test_at_most_200_dates_also_when_extended(): void
    {
        $this->admin();
        $recurrence = app(Recurrences::class)->create($this->evening, ['frequency' => 'daily', 'count' => 2]);
        $second = $recurrence->events()->get()->all()[1];
        try {
            // From the second date on 200 more: 201 dates in all.
            app(Recurrences::class)->change($recurrence, ['frequency' => 'daily', 'count' => RecurrenceRule::MAX_DATES], $second->starts_at);
            $this->fail('the recurrence got more than '.RecurrenceRule::MAX_DATES.' dates');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('count', $e->errors());
            $this->assertStringContainsString('201', $e->errors()['count'][0]);
        }
        $this->assertSame(2, $recurrence->events()->count());
    }

    public function test_single_events_again(): void
    {
        $this->admin();
        $recurrence = app(Recurrences::class)->create($this->evening, ['frequency' => 'weekly', 'count' => 3]);
        $this->assertSame(3, app(Recurrences::class)->dissolve($recurrence));
        $this->assertSame(0, EventRecurrence::query()->count());
        $this->assertSame(3, Event::query()->where('title', 'Open evening')->whereNull('recurrence_id')->count());
    }

    public function test_the_admin_interface(): void
    {
        $this->admin();
        Livewire::test(EditEvent::class, ['record' => $this->evening->getRouteKey()])->assertActionVisible('repeat')->assertActionHidden('apply_recurrence')
            ->callAction('repeat', data: ['frequency' => 'monthly', 'interval' => 1, 'monthly_by' => 'weekday', 'week_of_month' => 1, 'weekday' => 2, 'end' => 'count', 'count' => 3])
            ->assertHasNoActionErrors()->assertNotified('2 more dates were created.');
        $dates = Event::query()->where('title', 'Open evening')->orderBy('starts_at')->get()->all();
        $this->assertCount(3, $dates);

        Livewire::test(EditEvent::class, ['record' => $dates[1]->getRouteKey()])->assertActionHidden('repeat')
            ->fillForm(['location' => 'Library'])
            ->callAction('apply_recurrence', data: ['scope' => 'following', 'what' => 'changed', 'configuration' => false])->assertHasNoActionErrors()
            ->assertNotified('One more date was changed.');
        $this->assertSame(['Club house', 'Library', 'Library'], collect($dates)->map(fn (Event $e) => $e->refresh()->location)->all());

        $this->register($dates[2]);
        Livewire::test(EditEvent::class, ['record' => $dates[2]->getRouteKey()])->callAction('cancel_event', data: ['confirm' => 'cancel'])->assertHasNoActionErrors();
        $this->assertSame('cancelled', $dates[2]->refresh()->status);
        Livewire::test(EditEvent::class, ['record' => $dates[2]->getRouteKey()])->assertActionHidden('cancel_event')->callAction('reinstate_event', data: ['status' => 'open'])->assertHasNoActionErrors();
        $this->assertSame('open', $dates[2]->refresh()->status);

        Livewire::test(EventRecurrencePage::class, ['record' => $dates[0]->getRouteKey()])->assertOk()->assertSee('Every month on the first Tuesday, 3 dates')
            ->callAction('change_rule', data: ['from' => '2027-03-01', 'frequency' => 'monthly', 'interval' => 1, 'monthly_by' => 'weekday', 'week_of_month' => 1, 'weekday' => 2, 'end' => 'count', 'count' => 2])
            ->assertHasNoActionErrors();
        $this->assertSame(4, Event::query()->where('title', 'Open evening')->count(), 'the registered date stays, April is added');
        Livewire::test(EventRecurrencePage::class, ['record' => $dates[0]->getRouteKey()])->callAction('dissolve')->assertHasNoActionErrors();
        $this->assertSame(0, EventRecurrence::query()->count());
    }

    public function test_cancelling_needs_the_right_to_edit_the_event(): void
    {
        // The treasurer opens every event for its prices, but may not change its status: neither cancel nor reinstate it.
        $treasurer = Person::factory()->create(['first_name' => 'Tess', 'birth_date' => '1990-01-01']);
        $treasurer->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        $this->actingAs(self::loginAddress($treasurer->id, 'tess@example.org'))->withSession(['two_factor_passed' => true]);
        Livewire::test(EditEvent::class, ['record' => $this->evening->getRouteKey()])->assertOk()->assertActionHidden('cancel_event');
        $this->evening->forceFill(['status' => 'cancelled'])->saveQuietly();
        Livewire::test(EditEvent::class, ['record' => $this->evening->getRouteKey()])->assertActionHidden('reinstate_event');
        $this->assertSame('cancelled', $this->evening->refresh()->status);
    }

    /**
     * The rights of an organiser (own events only) are worked out once per request (0.39.1): the page of a recurrence asked
     * them for every date and field again – with 200 dates 75–97 s and over 15 000 queries, beyond the time limit of a host.
     */
    public function test_the_dates_page_of_a_long_recurrence_stays_fast_for_an_organiser(): void
    {
        $organiser = Person::factory()->create(['first_name' => 'Olli', 'birth_date' => '1990-01-01']);
        $organiser->roleAssignments()->create(['role_id' => Role::query()->where('key', 'event_organiser')->value('id')]);
        $this->evening->update(['organiser_id' => $organiser->id]);
        $this->actingAs(self::loginAddress($organiser->id, 'olli@example.org'))->withSession(['two_factor_passed' => true]);
        app(Recurrences::class)->create($this->evening, ['frequency' => 'weekly', 'count' => 40]);
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });
        $this->get('/admin/events/'.$this->evening->id.'/recurrence')->assertOk()->assertSee('Open evening');
        $this->assertLessThan(300, $queries, 'queries for the page of 40 dates');
    }

    public function test_rights_of_who_creates_own_events(): void
    {
        $organiser = Person::factory()->create(['first_name' => 'Olli', 'birth_date' => '1990-01-01']);
        $organiser->roleAssignments()->create(['role_id' => Role::query()->where('key', 'event_organiser')->value('id')]);
        $leader = Person::factory()->create(['first_name' => 'Lee', 'birth_date' => '1990-01-01']);
        $leader->roleAssignments()->create(['role_id' => Role::query()->where('key', 'camp_leader')->value('id'), 'event_id' => $this->evening->id]);
        $this->evening->update(['organiser_id' => $organiser->id]);
        $this->actingAs(self::loginAddress($leader->id, 'lee@example.org'))->withSession(['two_factor_passed' => true]);
        Livewire::test(EditEvent::class, ['record' => $this->evening->getRouteKey()])->assertActionHidden('repeat');

        $this->actingAs(self::loginAddress($organiser->id, 'olli@example.org'))->withSession(['two_factor_passed' => true]);
        Livewire::test(EditEvent::class, ['record' => $this->evening->getRouteKey()])->assertActionVisible('repeat');
        $recurrence = app(Recurrences::class)->create($this->evening, ['frequency' => 'weekly', 'count' => 3]);
        $dates = $recurrence->events()->get()->all();
        $this->assertSame([$organiser->id, $organiser->id, $organiser->id], collect($dates)->pluck('organiser_id')->all());
        // A date somebody else organises now is not changed by the organiser.
        auth()->forgetUser();
        $dates[2]->update(['organiser_id' => $leader->id]);
        $this->actingAs($organiser)->withSession(['two_factor_passed' => true]);
        $dates[0]->update(['location' => 'Hall']);
        $result = app(Recurrences::class)->apply($dates[0]->refresh(), 'all', ['location', 'organiser_id']);
        $this->assertSame([['date' => $dates[2]->starts_at->toDateString(), 'title' => 'Open evening', 'reason' => 'you may not edit it']], $result['skipped']);
        $this->assertSame(['Hall', 'Hall', 'Club house'], collect($dates)->map(fn (Event $e) => $e->refresh()->location)->all());

        // Changing the rule would remove the date of somebody else: not for the organiser, neither on the page nor in the service.
        $this->assertFalse(app(Recurrences::class)->mayChange($recurrence));
        Livewire::test(EventRecurrencePage::class, ['record' => $dates[0]->getRouteKey()])->assertOk()->assertActionHidden('change_rule')->assertActionHidden('dissolve');
        try {
            app(Recurrences::class)->change($recurrence, ['frequency' => 'weekly', 'count' => 1], $dates[0]->starts_at);
            $this->fail('the rule was changed');
        } catch (AuthorizationException) {
            $this->assertSame(3, $recurrence->events()->count());
        }
        $this->expectException(AuthorizationException::class);
        app(Recurrences::class)->dissolve($recurrence);
    }

    public function test_rest_and_mcp(): void
    {
        $admin = $this->admin();
        $token = ApiToken::issue($admin, 'test', ['events:read', 'events:write'], mcp: true)['plain'];
        Settings::set('ai_processing', 'non_confidential'); // a token for AI assistants is refused on REST too while AI processing is off (0.40)
        $reader = ApiToken::issue($admin, 'reader', ['events:read'])['plain'];
        $auth = ['Authorization' => 'Bearer '.$token];
        $id = $this->evening->public_id;
        $this->postJson('/api/v1/recurrences', ['event' => $id, 'frequency' => 'monthly', 'count' => 3, 'dry_run' => true], $auth)->assertOk()
            ->assertJsonPath('data.dates', ['2027-01-05', '2027-02-02', '2027-03-02'])->assertJsonPath('data.rule.text', 'Every month on the first Tuesday, 3 dates');
        $this->assertSame(1, Event::query()->count());
        $this->postJson('/api/v1/recurrences', ['event' => $id, 'frequency' => 'monthly', 'count' => 3], ['Authorization' => 'Bearer '.$reader])->assertForbidden();
        $this->postJson('/api/v1/recurrences', ['event' => $id, 'frequency' => 'monthly'], $auth)->assertUnprocessable()->assertJsonValidationErrors('until');
        $created = $this->postJson('/api/v1/recurrences', ['event' => $id, 'frequency' => 'monthly', 'count' => 3], $auth)->assertCreated();
        $recurrence = (int) $created->json('data.id');
        $this->assertSame(['2027-01-05', '2027-02-02', '2027-03-02'], array_column((array) $created->json('data.dates'), 'day'));
        $this->getJson('/api/v1/events/'.$id, $auth)->assertOk()->assertJsonPath('data.recurrence', ['id' => $recurrence, 'day' => '2027-01-05']);
        $this->getJson('/api/v1/recurrences', ['Authorization' => 'Bearer '.$reader])->assertOk()->assertJsonPath('data.0.id', $recurrence);

        $second = (string) $created->json('data.dates.1.id');
        $this->patchJson('/api/v1/events/'.$second, ['location' => 'Library'], $auth)->assertOk();
        $this->postJson('/api/v1/recurrences/'.$recurrence.'/apply', ['event' => $second, 'scope' => 'following', 'fields' => ['location']], $auth)->assertOk()->assertJsonPath('data.changed', ['2027-03-02']);
        $this->postJson('/api/v1/recurrences/'.$recurrence.'/apply', ['event' => $second, 'scope' => 'sideways'], $auth)->assertUnprocessable();
        $this->patchJson('/api/v1/recurrences/'.$recurrence, ['from' => '2027-02-01', 'frequency' => 'monthly', 'count' => 4, 'dry_run' => true], $auth)->assertOk()
            ->assertJsonPath('data.added', ['2027-04-06', '2027-05-04']);
        $this->patchJson('/api/v1/recurrences/'.$recurrence, ['from' => '2027-02-01', 'frequency' => 'monthly', 'count' => 4], $auth)->assertOk()->assertJsonCount(5, 'data.recurrence.dates');

        Settings::set('ai_processing', 'non_confidential');
        $mcp = $auth + ['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'];
        $answer = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'get_recurrence', 'arguments' => ['id' => $recurrence]]], $mcp)->assertOk();
        $this->assertSame(5, count((array) (json_decode((string) $answer->json('result.content.0.text'), true)['data']['dates'] ?? [])));
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => 'delete_recurrence', 'arguments' => ['id' => $recurrence]]], $mcp)->assertOk()->assertJsonPath('result.isError', false);
        $this->assertSame(0, DB::table('event_recurrences')->count());
    }
}

<?php

namespace Tests\Feature\Events;

use App\Models\Event;
use App\Models\Person;
use App\Models\Role;
use App\Support\Calendar\Recurrences;
use App\Support\Events\DayShift;
use App\Support\Events\EventCopier;
use App\Support\Install\Defaults;
use App\Support\LocalTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * N7 (226B): the dates of a copy, of an event from a template and of a series move by local calendar days. An event that
 * starts between midnight and 2 o'clock local time lies on the day before in UTC – before, its prices, payment plan and
 * registration rounds were then a day off; and a time keeps its local time of day across a change of summer time.
 */
class LocalDayShiftTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        config(['kasmin.timezone' => 'Europe/Vienna']);
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($admin->id, 'admin@example.org'));
    }

    private static function local(?Carbon $time): string
    {
        return (string) LocalTime::local($time)?->format('Y-m-d H:i');
    }

    public function test_days_are_counted_between_local_days_and_times_keep_their_local_time(): void
    {
        // 00:30 in Vienna on 1 July is 22:30 UTC on 30 June.
        $this->assertSame(1, DayShift::days(LocalTime::parse('2027-07-01 00:30') ?? now(), LocalTime::parse('2027-07-02 23:30') ?? now()));
        $this->assertSame(31, DayShift::daysTo(LocalTime::parse('2027-07-01 00:30') ?? now(), '2027-08-01'));
        // Across the end of summer time (31 October 2027): 10:00 stays 10:00 local time.
        $this->assertSame('2027-11-01 10:00', self::local(DayShift::time(LocalTime::parse('2027-10-25 10:00'), 7)));
    }

    public function test_the_parts_of_an_event_that_starts_after_local_midnight_move_to_the_right_days(): void
    {
        $source = Event::query()->create(['title' => 'Night hike', 'status' => 'draft', 'starts_at' => LocalTime::parse('2027-07-01 00:30'), 'ends_at' => LocalTime::parse('2027-07-01 06:00'),
            'registration_opens_at' => LocalTime::parse('2027-03-01 08:00')]);
        $source->prices()->create(['role_key' => 'child', 'price_cents' => 1000, 'from_date' => '2027-03-01', 'until_date' => '2027-04-30']);
        $source->installments()->create(['key' => 'deposit', 'label' => 'Deposit', 'kind' => 'fixed', 'amount_cents' => 500, 'due_date' => '2027-05-01', 'sort' => 1]);
        $source->rounds()->create(['role_key' => 'child', 'kind' => 'open', 'opens_at' => LocalTime::parse('2027-03-01 08:00'), 'closes_at' => LocalTime::parse('2027-03-15 20:00')]);

        // A copy on 1 July 2028: 366 local days later (29 February 2028 lies in between).
        $copy = app(EventCopier::class)->copy($source->refresh(), 'Night hike 2028', Carbon::parse('2028-07-01'));
        $this->assertSame(['2028-07-01 00:30', '2028-03-01 08:00'], [self::local($copy->starts_at), self::local($copy->registration_opens_at)]);
        $price = $copy->prices()->firstOrFail();
        $this->assertSame(['2028-03-01', '2028-04-30'], [$price->from_date?->toDateString(), $price->until_date?->toDateString()]);

        // The parts of a template for an event that starts at 00:30 local time as well: the same days, not one before.
        $target = Event::query()->create(['title' => 'Night hike B', 'status' => 'draft', 'starts_at' => LocalTime::parse('2027-07-08 00:30'), 'ends_at' => LocalTime::parse('2027-07-08 06:00')]);
        app(EventCopier::class)->replaceParts($source, $target);
        $price = $target->prices()->firstOrFail();
        $this->assertSame(['2027-03-08', '2027-05-07'], [$price->from_date?->toDateString(), $price->until_date?->toDateString()]);
        $this->assertSame('2027-05-08', $target->installments()->firstOrFail()->due_date?->toDateString());
        $round = $target->rounds()->firstOrFail();
        $this->assertSame(['2027-03-08 08:00', '2027-03-22 20:00'], [self::local($round->opens_at), self::local($round->closes_at)]);
    }

    public function test_the_dates_of_a_series_keep_their_local_time_across_summer_time(): void
    {
        $evening = Event::query()->create(['title' => 'Open evening', 'status' => 'draft', 'starts_at' => LocalTime::parse('2027-10-19 19:00'), 'ends_at' => LocalTime::parse('2027-10-19 21:00')]);
        $recurrence = app(Recurrences::class)->create($evening, ['frequency' => 'weekly', 'count' => 3]);
        $this->assertSame(['2027-10-19 19:00', '2027-10-26 19:00', '2027-11-02 19:00'], $recurrence->events()->get()->map(fn (Event $e) => self::local($e->starts_at))->all());
    }
}

<?php

namespace Tests\Feature\System;

use App\Models\Account;
use App\Models\ApiToken;
use App\Models\Consent;
use App\Models\Event;
use App\Models\EventInstallment;
use App\Models\LoginToken;
use App\Models\Participation;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Periods;
use App\Support\Audit\Audit;
use App\Support\Auth\Logins;
use App\Support\Events\EventCopier;
use App\Support\Finance\Billing;
use App\Support\Install\Defaults;
use App\Support\LocalTime;
use App\Support\Mail\Newsletter;
use App\Support\Privacy\Privacy;
use App\Support\RuntimeSettings;
use App\Support\Settings;
use App\Support\System\DueOnce;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\WholeAccounting;
use Tests\TestCase;

/**
 * Points in time are stored in UTC, shown and entered in the time zone of the settings; changing it
 * changes only what is shown. Dates (DATE columns) have no time zone.
 */
class UtcTimesTest extends TestCase
{
    use RefreshDatabase;
    use WholeAccounting;

    private function zone(?string $zone): void
    {
        Settings::set('timezone', $zone);
        RuntimeSettings::apply();
    }

    private function event(string $start, string $end): Event
    {
        return Event::query()->create(['title' => 'Camp', 'status' => 'open', 'starts_at' => LocalTime::parse($start), 'ends_at' => LocalTime::parse($end)]);
    }

    /** @return array<string> the stored values (UTC), to the second */
    private function raw(Event $event): array
    {
        $row = (array) DB::table('events')->where('id', $event->id)->first(['starts_at', 'ends_at', 'created_at']);

        return array_map(self::text(...), $row);
    }

    private static function text(mixed $value): string
    {
        return substr(is_scalar($value) ? (string) $value : '', 0, 19);
    }

    public function test_times_are_stored_in_utc_and_read_in_the_time_zone_of_the_settings(): void
    {
        $this->zone('Europe/Vienna');
        $this->travelTo(Carbon::parse('2027-03-01 09:15:00', 'UTC'));
        $event = $this->event('2027-01-05 19:00', '2027-07-06 19:00'); // winter (UTC+1) and summer time (UTC+2)

        $raw = $this->raw($event);
        $this->assertSame('2027-01-05 18:00:00', $raw['starts_at']);
        $this->assertSame('2027-07-06 17:00:00', $raw['ends_at']);
        $this->assertSame('2027-03-01 09:15:00', $raw['created_at'], 'the timestamps of the framework are UTC');

        $fresh = Event::query()->findOrFail($event->id);
        $this->assertSame('Europe/Vienna', $fresh->starts_at->getTimezone()->getName());
        $this->assertSame('2027-01-05 19:00', $fresh->starts_at->format('Y-m-d H:i'));
        $this->assertSame('2027-07-06 19:00', $fresh->ends_at->format('Y-m-d H:i'));
        $this->assertSame('2027-03-01 10:15', $fresh->created_at?->format('Y-m-d H:i'));
        $this->assertSame('2027-01-05T19:00:00+01:00', LocalTime::iso($fresh->starts_at));
        $this->assertSame('2027-01-05T18:00:00.000000Z', $fresh->toArray()['starts_at'] ?? null, 'JSON of a model stays UTC');

        // A local time written back is stored in UTC again; a text without an offset (Filament, the framework) is UTC.
        $fresh->update(['ends_at' => $fresh->ends_at->copy()->addHour()]);
        $this->assertSame('2027-07-06 18:00:00', $this->raw($event)['ends_at']);
        $fresh->update(['ends_at' => '2027-07-06 18:30:00']);
        $this->assertSame('2027-07-06 18:30:00', $this->raw($event)['ends_at']);
        $fresh->update(['ends_at' => '2027-07-06T21:00:00+02:00']);
        $this->assertSame('2027-07-06 19:00:00', $this->raw($event)['ends_at']);
        $this->assertFalse($fresh->fresh()?->isDirty(), 'reading and writing back changes nothing');
    }

    public function test_a_local_time_in_a_query_is_compared_in_utc(): void
    {
        $this->zone('Europe/Vienna');
        $event = $this->event('2027-07-20 10:00', '2027-07-27 16:00');
        $start = Event::query()->findOrFail($event->id)->starts_at;

        $this->assertTrue(Event::query()->where('starts_at', '>', $start->copy()->subMinute())->exists());
        $this->assertFalse(Event::query()->where('starts_at', '>', $start->copy()->addMinute())->exists());
        $this->assertTrue(Event::query()->where('starts_at', LocalTime::now()->setDateTime(2027, 7, 20, 10, 0))->exists());
        $this->assertSame(1, DB::table('events')->where('starts_at', '<=', Carbon::parse('2027-07-20 08:00:00', 'UTC'))->count());
    }

    public function test_changing_the_time_zone_changes_only_what_is_shown(): void
    {
        $this->zone('Europe/Vienna');
        $event = $this->event('2027-07-20 10:00', '2027-07-27 16:00');
        $before = $this->raw($event);

        $this->zone('America/New_York');
        $this->assertSame($before, $this->raw($event), 'stored values stay');
        $fresh = Event::query()->findOrFail($event->id);
        $this->assertSame('2027-07-20 04:00', $fresh->starts_at->format('Y-m-d H:i'), 'the same moment in New York (UTC-4)');
        $this->assertSame('America/New_York', FilamentTimezone::get());

        $this->zone(null);
        $this->assertSame('2027-07-20 08:00', Event::query()->findOrFail($event->id)->starts_at->format('Y-m-d H:i'));
        $this->assertSame('UTC', FilamentTimezone::get());
    }

    public function test_input_without_an_offset_is_local_time_also_at_the_change_of_summer_time(): void
    {
        $this->zone('Europe/Vienna');
        $stored = fn (string $input): ?string => LocalTime::parse($input)?->format('Y-m-d H:i:s');
        $this->assertSame('2027-01-05 18:00:00', $stored('2027-01-05 19:00'));
        $this->assertSame('2027-07-06 17:00:00', $stored('2027-07-06T19:00'));
        $this->assertSame('2027-07-06 19:00:00', $stored('2027-07-06T19:00:00Z'), 'an offset is taken as it is');
        $this->assertSame('2027-07-06 21:00:00', $stored('2027-07-06T19:00:00-02:00'));
        // 31 October 2027: 02:30 happens twice – the second one (winter time) counts, as PHP reads it.
        $this->assertSame('2027-10-31 01:30:00', $stored('2027-10-31 02:30'));
        $this->assertSame('2027-10-31 00:59:00', $stored('2027-10-31 02:59:00+02:00'), 'send the offset for the first one');
        $this->assertSame('2027-10-31 02:30:00', $stored('2027-10-31 03:30'));
        // 28 March 2027: 02:30 does not exist; it is read as 03:30 summer time.
        $this->assertSame('2027-03-28 01:30:00', $stored('2027-03-28 02:30'));
        $this->assertNull(LocalTime::parse(''));
        $this->assertSame('2027-03-28T03:30:00+02:00', LocalTime::iso(Carbon::parse('2027-03-28 01:30:00', 'UTC')));
    }

    public function test_the_local_day_is_used_for_dates_and_daily_times(): void
    {
        $this->zone('Europe/Vienna');
        $this->travelTo(Carbon::parse('2027-07-01 22:30:00', 'UTC')); // 00:30 on 2 July in Vienna
        $this->assertSame('2027-07-01', now()->toDateString());
        $this->assertSame('2027-07-02', LocalTime::today()->toDateString());
        $this->assertSame('UTC', LocalTime::today()->getTimezone()->getName(), 'a date is midnight UTC, like a date column');
        $this->assertSame('2027-07-02 00:30', LocalTime::now()->format('Y-m-d H:i'));
        $this->assertTrue(DueOnce::day('utc-test', '00:15'), 'a daily time is local: 00:15 has passed');
        $this->assertFalse(DueOnce::day('utc-test', '00:15'), 'once per local day');
        $this->assertSame('Europe/Vienna', config('app.schedule_timezone'));

        // The age on the local day.
        $child = Person::factory()->create(['birth_date' => '2017-07-02']);
        $this->assertSame(10, $child->ageAt());
    }

    public function test_the_api_writes_times_with_the_offset_and_reads_local_input(): void
    {
        $this->zone('Europe/Vienna');
        app(Defaults::class)->install('en');
        $person = Person::factory()->create(['birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $token = ApiToken::issue(self::loginAddress($person->id, 'owner@example.org'), 'test', ['events:read', 'events:write'])['plain'];
        $event = $this->event('2027-07-20 10:00', '2027-07-27 16:00');
        $headers = ['Authorization' => 'Bearer '.$token];

        $this->getJson('/api/v1/events/'.$event->public_id, $headers)->assertOk()
            ->assertJsonPath('data.starts_at', '2027-07-20T10:00:00+02:00')->assertJsonPath('data.ends_at', '2027-07-27T16:00:00+02:00');
        $this->patchJson('/api/v1/events/'.$event->public_id, ['starts_at' => '2027-07-21 09:00', 'ends_at' => '2027-07-28T14:00:00Z'], $headers)->assertOk()
            ->assertJsonPath('data.starts_at', '2027-07-21T09:00:00+02:00')->assertJsonPath('data.ends_at', '2027-07-28T16:00:00+02:00');
        $this->assertSame('2027-07-21 07:00:00', $this->raw($event)['starts_at']);
    }

    public function test_login_links_expire_at_the_same_moment_whatever_the_time_zone(): void
    {
        $this->zone('Pacific/Auckland');
        $this->travelTo(Carbon::parse('2027-01-10 12:00:00', 'UTC'));
        $person = Person::factory()->create();
        $token = LoginToken::query()->forceCreate(['person_id' => $person->id, 'token_hash' => hash('sha256', Str::random(48)), 'purpose' => 'login', 'expires_at' => now()->addMinutes(30)]);
        $this->assertSame('2027-01-10 12:30:00', self::text(DB::table('login_tokens')->where('id', $token->id)->value('expires_at')));
        $this->zone('Europe/Vienna');
        $this->travelTo(Carbon::parse('2027-01-10 12:29:00', 'UTC'));
        $this->assertTrue(LoginToken::query()->whereKey($token->id)->where('expires_at', '>', LocalTime::now())->exists());
        $this->travelTo(Carbon::parse('2027-01-10 12:31:00', 'UTC'));
        $this->assertFalse(LoginToken::query()->whereKey($token->id)->where('expires_at', '>', now())->exists());
    }

    public function test_bookings_and_refund_deadlines_after_local_midnight_take_the_local_day(): void
    {
        $this->zone('Europe/Vienna');
        app(Defaults::class)->install('en');
        $periods = app(Periods::class);
        $journal = app(Journal::class);
        $old = $periods->create('2027', '2027-01-01', '2027-12-31');
        $periods->create('2028', '2028-01-01', '2028-12-31');
        $entry = $journal->post(['date' => '2027-06-01', 'text' => 'Donation'], [
            ['account' => Account::system('bank'), 'debit' => 500], ['account' => Account::system('donations'), 'credit' => 500],
        ]);
        $old->forceFill(['status' => 'closed'])->save();

        // 00:30 on 1 January in Vienna is still 31 December in UTC: the reversal belongs to the new year.
        $this->travelTo(Carbon::parse('2027-12-31 23:30:00', 'UTC'));
        $this->assertSame('2028-01-01', $journal->reverse($entry)->date->toDateString());
        $this->assertSame('2028', Period::of(LocalTime::today())?->name);

        // Refund up to 30 days before the start (1 July for a camp on 31 July): at 00:30 on 2 July it is too late.
        $event = $this->event('2027-07-31 10:00', '2027-08-07 12:00');
        $installment = new EventInstallment(['refundable' => true, 'refund_until_days' => 30]);
        $this->travelTo(Carbon::parse('2027-07-01 21:30:00', 'UTC'));
        $this->assertTrue(app(Billing::class)->refunded($event, $installment, new Participation));
        $this->travelTo(Carbon::parse('2027-07-01 22:30:00', 'UTC'));
        $this->assertFalse(app(Billing::class)->refunded($event, $installment, new Participation));
    }

    public function test_today_in_validation_and_ages_is_the_local_day(): void
    {
        // 01:00 on 2 August in Auckland is still 1 August in UTC.
        $this->zone('Pacific/Auckland');
        app(Defaults::class)->install('en');
        $this->travelTo(Carbon::parse('2027-08-01 13:00:00', 'UTC'));
        $this->assertSame('2027-08-02', LocalTime::today()->toDateString());
        $person = Person::factory()->create(['birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $token = ApiToken::issue(self::loginAddress($person->id, 'owner@example.org'), 'test', ['finance:write'])['plain'];
        $claim = ['person' => $person->public_id, 'amount' => 12.5, 'purpose' => 'Train ticket'];

        // A receipt of today is not "after today"; one of tomorrow is.
        $this->withToken($token)->postJson('/api/v1/expense-claims', $claim + ['date' => '2027-08-02'])->assertJsonMissingValidationErrors('date');
        $this->withToken($token)->postJson('/api/v1/expense-claims', $claim + ['date' => '2027-08-03'])->assertJsonValidationErrors('date');

        // Whoever turns 14 on the local day may log in from local midnight on.
        Settings::set('min_login_age', '14');
        $this->assertSame('2013-08-02', Logins::cutoff());
    }

    public function test_the_audit_log_and_the_dashboard_answer_with_the_offset_of_the_time_zone(): void
    {
        $this->zone('Europe/Vienna');
        app(Defaults::class)->install('en');
        $this->travelTo(Carbon::parse('2027-03-01 09:15:00', 'UTC'));
        $person = Person::factory()->create(['birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $token = ApiToken::issue(self::loginAddress($person->id, 'owner@example.org'), 'test', ['audit:read', 'events:read', 'settings:write'])['plain'];
        Audit::record('test.done', null, null, null, 'system');
        $this->event('2027-07-20 10:00', '2027-07-27 16:00');

        $this->withToken($token)->getJson('/api/v1/audit?action=test.')->assertOk()->assertJsonPath('data.0.occurred_at', '2027-03-01T10:15:00+01:00');
        $this->withToken($token)->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('data.events.0.starts_at', '2027-07-20T10:00:00+02:00');
    }

    /**
     * "to" as a date alone (2027-08-01) includes that whole local day, as on the page of the admin interface; with a time
     * or an offset it stays the moment. REST and MCP answer alike.
     */
    public function test_the_audit_log_to_a_date_includes_that_local_day(): void
    {
        $this->zone('Europe/Vienna');
        app(Defaults::class)->install('en');
        $person = Person::factory()->create(['birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $owner = self::loginAddress($person->id, 'owner@example.org');
        // 1 August 2027 in Vienna (UTC+2): 00:30 local is 31 July 22:30 UTC, 23:30 local is 21:30 UTC; 2 August 00:10 local is 1 August 22:10 UTC.
        foreach (['early' => '2027-07-31 22:30:00', 'late' => '2027-08-01 21:30:00', 'next' => '2027-08-01 22:10:00'] as $name => $utc) {
            $this->travelTo(Carbon::parse($utc, 'UTC'));
            Audit::record('test.'.$name, null, null, null, 'system');
        }
        $token = ApiToken::issue($owner, 'test', ['audit:read', 'settings:write'])['plain']; // entries of the category system
        $actions = fn (string $query) => collect((array) $this->withToken($token)->getJson('/api/v1/audit?action=test.&'.$query)->assertOk()->json('data'))
            ->pluck('action')->sort()->values()->all();

        $this->assertSame(['test.early', 'test.late'], $actions('to=2027-08-01'), 'the whole local day, not the next one');
        $this->assertSame(['test.early', 'test.late'], $actions('from=2027-08-01&to=2027-08-01'));
        $this->assertSame([], $actions('to=2027-07-31'), '00:30 local on 1 August is not 31 July, though it is in UTC');
        $this->assertSame(['test.early'], $actions('to=2027-08-01T12:00:00'), 'with a time: the moment, local');
        $this->assertSame(['test.early', 'test.late'], $actions('to=2027-08-01T21:30:00Z'), 'with an offset: the moment, included');

        // MCP passes the call on: the same answer.
        Settings::set('ai_processing', 'all');
        $mcp = ApiToken::issue($owner, 'assistant', ['audit:read', 'settings:write'], true)['plain'];
        $text = $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'read_audit_log', 'arguments' => ['action' => 'test.', 'to' => '2027-08-01']]])
            ->assertOk()->json('result.content.0.text');
        $this->assertIsString($text);
        $answer = json_decode($text, true);
        $this->assertIsArray($answer);
        $this->assertSame(['test.early', 'test.late'], collect((array) ($answer['data'] ?? []))->pluck('action')->sort()->values()->all());
    }

    public function test_the_age_at_the_start_of_an_event_counts_the_local_day(): void
    {
        $child = Person::factory()->create(['birth_date' => '2013-07-21']);

        // 20:00 on 20 July in New York is already 21 July in UTC: the child is still 13.
        $this->zone('America/New_York');
        $evening = $this->event('2027-07-20 20:00', '2027-07-27 12:00');
        $this->assertSame(13, $child->ageAt(Event::query()->findOrFail($evening->id)->starts_at));
        $this->assertSame(14, $child->ageAt(Carbon::parse('2027-07-21')), 'a date stays the day it is');

        // 00:30 on 21 July in Vienna is still 20 July in UTC: the child is 14.
        $this->zone('Europe/Vienna');
        $night = $this->event('2027-07-21 00:30', '2027-07-27 12:00');
        $this->assertSame(14, $child->ageAt(Event::query()->findOrFail($night->id)->starts_at));
        $this->assertSame(14, $child->ageAt(Event::query()->findOrFail($night->id)->ageReferenceDate()));
    }

    public function test_the_day_of_a_newsletter_subscription_is_the_local_day(): void
    {
        $this->zone('Europe/Vienna');
        app(Defaults::class)->install('en');
        $person = Person::factory()->create(['birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $token = ApiToken::issue(self::loginAddress($person->id, 'owner@example.org'), 'test', ['people:read'])['plain'];
        // 23:30 UTC on 1 March is 00:30 on 2 March in Vienna.
        $this->travelTo(Carbon::parse('2027-03-01 23:30:00', 'UTC'));
        Newsletter::set($person, true, 'admin');

        $this->withToken($token)->getJson('/api/v1/newsletter/subscribers')->assertOk()->assertJsonPath('data.0.since', '2027-03-02');

        // The portal names the local day of a request for deletion as well.
        Consent::query()->create(['person_id' => $person->id, 'kind' => 'deletion_request', 'granted' => true]);
        $this->assertSame('2027-03-02', app(Privacy::class)->requestedOn($person)?->toDateString());
    }

    public function test_a_copy_of_an_event_starts_on_the_day_asked_for(): void
    {
        $this->zone('Europe/Vienna');
        app(Defaults::class)->install('en');
        $person = Person::factory()->create(['birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $token = ApiToken::issue(self::loginAddress($person->id, 'owner@example.org'), 'test', ['events:read', 'events:write'])['plain'];
        $camp = $this->event('2027-07-24 10:00', '2027-07-31 12:00');

        // A day without a time is local midnight, 22:00 UTC the day before: the copy still starts on 22 July.
        $this->withToken($token)->postJson('/api/v1/events', ['copy_of' => $camp->public_id, 'title' => 'Camp 2028', 'starts_at' => '2028-07-22'])
            ->assertCreated()->assertJsonPath('data.starts_at', '2028-07-22T10:00:00+02:00')->assertJsonPath('data.ends_at', '2028-07-29T12:00:00+02:00');

        // 12 or 13 hours ahead of UTC (the admin interface hands over the day as a date).
        $this->zone('Pacific/Auckland');
        $copy = app(EventCopier::class)->copy(Event::query()->findOrFail($camp->id), 'Camp NZ', Carbon::parse('2028-07-22'));
        $this->assertSame('2028-07-22', $copy->starts_at->toDateString());
    }
}

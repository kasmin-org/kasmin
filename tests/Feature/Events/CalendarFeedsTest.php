<?php

namespace Tests\Feature\Events;

use App\Filament\Pages\CalendarPage;
use App\Models\ApiToken;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\EventTemplate;
use App\Models\Person;
use App\Models\Role;
use App\Support\Calendar\ICal;
use App\Support\Calendar\Recurrences;
use App\Support\Install\Defaults;
use App\Support\LocalTime;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Calendars: the public iCal feed and the list of dates for websites (public events only, filters by series and
 * recurrence, time zone of the settings).
 */
class CalendarFeedsTest extends TestCase
{
    use RefreshDatabase;

    private EventSeries $evenings;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        // Times are stored in UTC and shown in the time zone of the settings.
        config(['kasmin.timezone' => 'Europe/Vienna']);
        $this->travelTo(Carbon::parse('2026-12-01 10:00'));
        $this->evenings = EventSeries::query()->create(['name' => 'Open evenings']);
    }

    /** @param  array<string, mixed>  $more */
    private function event(string $title, string $start, array $more = []): Event
    {
        return Event::query()->create($more + ['title' => $title, 'status' => 'announced', 'public_page' => true, 'starts_at' => LocalTime::parse($start), 'ends_at' => LocalTime::parse($start)?->addHours(2)]);
    }

    private function person(string $first): Person
    {
        return Person::factory()->create(['first_name' => $first, 'last_name' => 'Example', 'birth_date' => '1985-01-01']);
    }

    public function test_the_public_feed_shows_public_events_in_utc(): void
    {
        $organiser = $this->person('Olli');
        $this->event('Winter evening; with tea, cake', '2027-01-05 19:00', ['event_series_id' => $this->evenings->id, 'organiser_id' => $organiser->id, 'location' => 'Club house', 'address' => 'Main Street 1']);
        $this->event('Summer evening', '2027-07-06 19:00', ['event_series_id' => $this->evenings->id, 'status' => 'cancelled']);
        $this->event('Camp', '2027-07-20 10:00', ['status' => 'open', 'description' => str_repeat('A long description with umlauts äöü. ', 6)]);
        $this->event('Draft', '2027-02-01 19:00', ['status' => 'draft']);
        $this->event('Archived', '2027-02-02 19:00', ['status' => 'archived']);
        $this->event('Internal', '2027-02-03 19:00', ['public_page' => false]);
        $this->event('Long ago', '2026-06-01 19:00');
        EventTemplate::query()->create(['title' => 'Template', 'status' => 'draft', 'is_template' => true, 'public_page' => false, 'starts_at' => '2027-03-01 19:00', 'ends_at' => '2027-03-01 21:00']);

        $response = $this->get('/calendar.ics')->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8');
        $ics = (string) $response->getContent();
        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\nVERSION:2.0\r\n", $ics);
        $this->assertStringContainsString("X-WR-TIMEZONE:Europe/Vienna\r\n", $ics);
        $unfolded = str_replace("\r\n ", '', $ics);
        $this->assertSame(3, substr_count($ics, 'BEGIN:VEVENT'));
        $this->assertStringContainsString('SUMMARY:Winter evening\; with tea\, cake', $unfolded);
        $this->assertStringContainsString("DTSTART:20270105T180000Z\r\nDTEND:20270105T200000Z", $unfolded, 'winter time: UTC+1');
        $this->assertStringContainsString('DTSTART:20270706T170000Z', $unfolded, 'summer time: UTC+2');
        $this->assertStringContainsString('LOCATION:Club house\, Main Street 1', $unfolded);
        $this->assertStringContainsString('Organiser: Olli Example', $unfolded);
        $this->assertStringContainsString("STATUS:CANCELLED\r\n", $ics);
        $this->assertStringContainsString('UID:'.Event::query()->where('title', 'Camp')->value('public_id').'@', $ics);
        foreach (['Draft', 'Archived', 'Internal', 'Long ago', 'Template'] as $hidden) {
            $this->assertStringNotContainsString('SUMMARY:'.$hidden, $unfolded);
        }
        foreach (explode("\r\n", $ics) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line), $line);
        }
        $this->assertStringContainsString('umlauts äöü', $unfolded, 'folding keeps UTF-8 characters whole');

        // Filtered by series, and by recurrence.
        $series = (string) $this->get('/calendar.ics?series='.$this->evenings->id)->getContent();
        $this->assertSame(2, substr_count($series, 'BEGIN:VEVENT'));
        $this->assertStringContainsString('X-WR-CALNAME:', $series);
        $this->assertStringContainsString('Open evenings', str_replace("\r\n ", '', $series));
        $recurrence = app(Recurrences::class)->create(Event::query()->where('title', 'Camp')->sole(), ['frequency' => 'weekly', 'count' => 2]);
        $this->assertSame(2, substr_count((string) $this->get('/calendar.ics?recurrence='.$recurrence->id)->getContent(), 'BEGIN:VEVENT'));
        $this->assertSame(0, substr_count((string) $this->get('/calendar.ics?series=99999')->getContent(), 'BEGIN:VEVENT'));
    }

    public function test_the_list_of_dates_for_websites(): void
    {
        $this->event('Winter evening', '2027-01-05 19:00', ['event_series_id' => $this->evenings->id, 'organiser_id' => $this->person('Olli')->id]);
        $this->event('Summer evening', '2027-07-06 19:00', ['event_series_id' => $this->evenings->id, 'status' => 'cancelled']);
        $this->event('Camp', '2027-07-20 10:00', ['status' => 'open']);
        $this->event('Over', '2026-11-20 19:00');

        $this->get('/calendar')->assertOk()->assertSeeInOrder(['January 2027', 'Winter evening', 'Organiser: Olli Example', 'July 2027', 'Summer evening', 'Cancelled', 'Camp'])
            ->assertDontSee('Over')->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $embedded = $this->get('/calendar?embed=1&series='.$this->evenings->id)->assertOk()->assertSee('Winter evening')->assertDontSee('Camp')->assertSeeHtml(route('public.calendar.ics', ['series' => $this->evenings->id]));
        $this->assertFalse($embedded->headers->has('X-Frame-Options'));
        $this->assertStringEndsWith('frame-ancestors *', (string) $embedded->headers->get('Content-Security-Policy'));
        $this->get('/calendar?limit=1')->assertOk()->assertSee('Winter evening')->assertDontSee('Summer evening');

        // The same as JSON for own websites.
        $this->getJson('/api/v1/public/events?series='.$this->evenings->id)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.organiser', 'Olli Example')->assertJsonPath('data.0.series', 'Open evenings')->assertJsonPath('data.1.status', 'cancelled');
    }

    public function test_the_page_for_the_website(): void
    {
        $admin = $this->person('Ada');
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($admin->id, 'ada@example.org'))->withSession(['two_factor_passed' => true]);

        // The page for the website.
        $this->get('/admin/calendar')->assertOk()->assertSee('All public events')->assertSee(route('public.calendar.ics'))->assertSee('embed=1');
        Livewire::test(CalendarPage::class)->assertSee('Any website can embed the list with the code below')->assertDontSee('Global settings'); // No setting needed
    }

    public function test_rest_and_mcp(): void
    {
        $admin = $this->person('Ada');
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $admin = self::loginAddress($admin->id, 'ada@example.org');
        $token = ApiToken::issue($admin, 'test', ['events:read'], mcp: true)['plain'];
        Settings::set('ai_processing', 'non_confidential'); // a token for AI assistants is refused on REST too while AI processing is off (0.40)
        $auth = ['Authorization' => 'Bearer '.$token];
        $this->getJson('/api/v1/calendar', $auth)->assertOk()->assertJsonPath('data.feed', route('public.calendar.ics'))
            ->assertJsonPath('data.series.0.list', route('public.calendar', ['series' => $this->evenings->id]));

        Settings::set('ai_processing', 'non_confidential');
        $mcp = $auth + ['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'];
        $answer = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'get_calendar_addresses', 'arguments' => []]], $mcp)->assertOk();
        $this->assertStringContainsString('calendar.ics', (string) $answer->json('result.content.0.text'));
        // There is no personal calendar address (any more): neither its feed nor its REST route exists.
        $this->getJson('/api/v1/people/1/calendar-link', $auth)->assertNotFound();
        $this->get('/calendar/'.str_repeat('a', 40).'.ics')->assertNotFound();
    }

    public function test_text_is_escaped_and_folded(): void
    {
        $this->assertSame('a\\\\b\\;c\\,d\\ne', ICal::text("a\\b;c,d\r\ne"));
        $line = 'DESCRIPTION:'.str_repeat('ü', 60);
        $folded = ICal::fold($line);
        foreach (explode("\r\n", $folded) as $part) {
            $this->assertLessThanOrEqual(75, strlen($part));
            $this->assertTrue(mb_check_encoding($part, 'UTF-8'));
        }
        $this->assertSame($line, str_replace("\r\n ", '', $folded));
    }

    public function test_the_title_names_only_what_is_public(): void
    {
        // A recurrence of internal dates and a series without public events: their names are not shown to anybody.
        $board = $this->event('Board meeting about the lease', '2027-01-12 19:00', ['public_page' => false, 'status' => 'draft']);
        $recurrence = app(Recurrences::class)->create($board, ['frequency' => 'weekly', 'count' => 2]);
        $internal = EventSeries::query()->create(['name' => 'Internal negotiations']);
        $this->event('Talk', '2027-01-13 19:00', ['event_series_id' => $internal->id, 'public_page' => false]);

        foreach (['/calendar?recurrence='.$recurrence->id, '/calendar?series='.$internal->id] as $url) {
            $this->get($url)->assertOk()->assertDontSee('Board meeting')->assertDontSee('Internal negotiations');
        }
        $ics = str_replace("\r\n ", '', (string) $this->get('/calendar.ics?recurrence='.$recurrence->id.'&series='.$internal->id)->getContent());
        $this->assertStringNotContainsString('Board meeting', $ics);
        $this->assertStringNotContainsString('Internal negotiations', $ics);

        // With public dates, the title names the series and the recurrence.
        $this->event('Winter evening', '2027-01-05 19:00', ['event_series_id' => $this->evenings->id]);
        $this->get('/calendar?series='.$this->evenings->id)->assertOk()->assertSee('Open evenings');
    }

    public function test_control_characters_are_left_out(): void
    {
        // A calendar program may stop reading at them (RFC 5545 allows no control characters in text); line breaks stay.
        $this->assertSame("ab c\\nd\tx", ICal::text("a\x00\x0Bb\x1F \x7Fc\nd\tx"));
    }

    public function test_the_feeds_set_no_cookie(): void
    {
        $this->event('Winter evening', '2027-01-05 19:00');
        // Calendar programs keep no cookies: no session for every poll, and nothing a cache could hand on to others.
        $this->get('/calendar.ics')->assertOk()->assertCookieMissing((string) config('session.cookie'))->assertCookieMissing('XSRF-TOKEN');
        $this->get('/calendar')->assertOk();
    }
}

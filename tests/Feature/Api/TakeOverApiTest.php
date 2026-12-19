<?php

namespace Tests\Feature\Api;

use App\Models\ApiToken;
use App\Models\Event;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Privacy\Privacy;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TakesOver;
use Tests\TestCase;

/**
 * N11 (S12): the participants of an event come along into its copy over REST and MCP, with a preview (dry_run).
 */
class TakeOverApiTest extends TestCase
{
    use RefreshDatabase;
    use TakesOver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->camp();
    }

    /** @param  list<string>  $scopes */
    private function token(array $scopes = ['events:read', 'events:write'], bool $ai = false): string
    {
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);

        return ApiToken::issue(self::loginAddress($person->id, uniqid().'@example.org'), 'test', $scopes, $ai)['plain'];
    }

    /** @return array<string, mixed> */
    private function copy(): array
    {
        return ['copy_of' => $this->event->public_id, 'title' => 'Camp 2028', 'starts_at' => '2028-07-30'];
    }

    private static function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * @param  array<array-key, mixed>|null  $roles  take_over of the answer
     * @return array<string, string> name => result and reason
     */
    private static function results(?array $roles): array
    {
        return collect($roles)->flatMap(fn (mixed $role) => (array) data_get($role, 'people'))->mapWithKeys(fn (mixed $p) => [self::str(data_get($p, 'name')) => self::str(data_get($p, 'result')).' '.self::str(data_get($p, 'reason'))])->all();
    }

    public function test_a_dry_run_says_what_would_become_of_everybody_and_then_it_happens(): void
    {
        $this->join('Ann', '2017-01-01', on: '2027-01-02');
        $this->join('Ben', '2017-01-01', on: '2027-01-03');
        $old = $this->join('Old', '2013-01-01', on: '2027-01-04');
        $this->join('Older', '2012-01-01', on: '2027-01-05');
        $left = $this->join('Left', '2017-01-01', on: '2027-01-06');
        $this->join('Dan', '2017-01-01', on: '2027-01-07');
        $this->join('Wes', '2017-01-01', 'waitlist', '2027-01-20');
        $this->join('Cook', '1990-01-01', role: 'staff', guardian: false);
        $token = $this->token();
        $body = $this->copy() + ['take_over' => ['Child'], 'take_over_also' => [$old->person?->public_id], 'take_over_not' => [$left->person?->public_id]];
        $before = [Event::query()->count(), Participation::query()->count()];

        $answer = $this->withToken($token)->postJson('/api/v1/events', $body + ['dry_run' => true])->assertOk()->assertJsonPath('data.dry_run', true)->assertJsonCount(1, 'data.take_over')
            ->assertJsonPath('data.take_over.0.role', 'Child')->assertJsonPath('data.take_over.0.places', 3)->assertJsonPath('data.take_over.0.people.0.was', 'registered')->assertJsonPath('data.take_over.0.people.0.age', 11);
        $expected = ['Ann Ash' => 'place ', 'Ben Ash' => 'place ', 'Old Ash' => 'place too_old', 'Older Ash' => 'left_out too_old', 'Left Ash' => 'left_out not_chosen', 'Dan Ash' => 'waitlist ', 'Wes Ash' => 'waitlist '];
        $this->assertSame($expected, self::results((array) $answer->json('data.take_over')));
        $this->assertSame($before, [Event::query()->count(), Participation::query()->count()], 'a dry run changes nothing');

        $answer = $this->withToken($token)->postJson('/api/v1/events', $body)->assertCreated()->assertJsonPath('data.title', 'Camp 2028')->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('warnings', [])->assertJsonPath('mails_queued', 0);
        $this->assertSame($expected, self::results((array) $answer->json('take_over')), 'the same answer as the dry run');
        $new = Event::query()->where('title', 'Camp 2028')->sole();
        $this->assertSame(['Ann' => 'registered', 'Ben' => 'registered', 'Old' => 'registered', 'Dan' => 'waitlist', 'Wes' => 'waitlist'], self::statuses($new));
        $this->assertSame(0, OutgoingMail::query()->count());
        $this->withToken($token)->getJson('/api/v1/events/'.$new->public_id.'/participations')->assertOk()->assertJsonCount(5, 'data');

        // With the confirmation, and roles by their id.
        $this->withToken($token)->postJson('/api/v1/events', ['title' => 'Camp 2029', 'starts_at' => '2029-07-29', 'take_over' => [$this->event->roles()->where('role_key', 'staff')->sole()->id], 'send_confirmation' => true] + $this->copy())
            ->assertCreated()->assertJsonPath('take_over.0.role', 'Team')->assertJsonPath('take_over.0.places', null);
    }

    /** What cannot be done is refused, and nothing is created – above all a dry run never becomes an event. */
    public function test_what_does_not_fit_together_is_refused(): void
    {
        $ann = $this->join('Ann', '2017-01-01');
        $nobody = $this->join('Nobody', '2017-01-01', guardian: false);
        $leaving = $this->join('Leaving', '2017-01-01');
        app(Privacy::class)->requestDeletion($leaving->person ?? $this->fail(), 'portal');
        $cook = $this->join('Cook', '1990-01-01', role: 'staff', guardian: false);
        $id = fn (Participation $p): string => (string) $p->person?->public_id;
        $token = $this->token();
        $plain = ['title' => 'Evening', 'starts_at' => '2027-05-01 19:00', 'ends_at' => '2027-05-01 21:00'];
        $events = Event::query()->count();
        foreach ([
            [$plain + ['dry_run' => true], 'copy_of'], [$plain + ['take_over' => ['Child']], 'copy_of'], [$plain + ['send_confirmation' => true], 'copy_of'],
            [$this->copy() + ['dry_run' => true], 'take_over'], [$this->copy() + ['send_confirmation' => true], 'take_over'], [$this->copy() + ['take_over_also' => [$id($ann)]], 'take_over'],
            [$this->copy() + ['take_over' => ['Nobody']], 'take_over.0'],
            [$this->copy() + ['take_over' => ['Child'], 'take_over_also' => [$id($cook)]], 'take_over_also.0'],
            [$this->copy() + ['take_over' => ['Child'], 'take_over_also' => [$id($ann), $id($nobody)]], 'take_over_also.1'],
            [$this->copy() + ['take_over' => ['Child'], 'take_over_also' => [$id($leaving)]], 'take_over_also.0'],
            [$this->copy() + ['take_over' => ['Child'], 'take_over_not' => ['unknown']], 'take_over_not.0'],
            [$this->copy() + ['take_over' => ['Child'], 'take_over_also' => [$id($ann)], 'take_over_not' => [$id($ann)]], 'take_over_not.0'],
        ] as [$body, $field]) {
            $this->withToken($token)->postJson('/api/v1/events', $body)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->assertSame($events, Event::query()->count());
        // The answer names people: without the right to read them nothing is taken over; a plain copy stays possible, also with the fields switched off.
        $writer = $this->token(['events:write']);
        $this->withToken($writer)->postJson('/api/v1/events', $this->copy() + ['take_over' => ['Child']])->assertForbidden();
        $this->assertSame($events, Event::query()->count());
        $this->withToken($writer)->postJson('/api/v1/events', $this->copy() + ['dry_run' => false, 'send_confirmation' => false])->assertCreated()->assertJsonMissingPath('take_over');
        $this->withToken($writer)->postJson('/api/v1/events', $plain + ['dry_run' => false])->assertCreated();
        $this->assertSame([], self::statuses(Event::query()->where('title', 'Camp 2028')->sole()));
    }

    public function test_an_assistant_does_the_same(): void
    {
        Settings::set('ai_processing', 'non_confidential');
        $this->join('Ann', '2017-01-01');
        $this->join('Old', '2013-01-01');
        $token = $this->token(ai: true);
        $call = fn (array $arguments) => $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'create_event', 'arguments' => $arguments]])->assertOk();
        $events = Event::query()->count();
        $text = self::str($call($this->copy() + ['take_over' => ['Child'], 'dry_run' => true])->json('result.content.0.text'));
        $this->assertSame(['Ann Ash' => 'place ', 'Old Ash' => 'left_out too_old'], self::results((array) data_get(json_decode($text, true), 'data.take_over')));
        $this->assertSame($events, Event::query()->count());
        $call($this->copy() + ['take_over' => ['Child']]);
        $this->assertSame(['Ann' => 'registered'], self::statuses(Event::query()->where('title', 'Camp 2028')->sole()));
        $this->assertTrue((bool) $call(['title' => 'Evening', 'starts_at' => '2027-05-01', 'ends_at' => '2027-05-01', 'dry_run' => true])->json('result.isError'));
        $this->assertSame($events + 1, Event::query()->count());
    }
}

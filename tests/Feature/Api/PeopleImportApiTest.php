<?php

namespace Tests\Feature\Api;

use App\Models\ApiToken;
use App\Models\Group;
use App\Models\MembershipType;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\People\Children;
use App\Support\People\Guardianships;
use App\Support\People\Memberships;
use App\Support\Settings;
use App\Support\System\TimeBudget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * An AI assistant takes a club over through MCP: dry run, import by the dry run, the person id of every row, memberships with
 * their days and history, the filters and the change of many of the list of people – with the rules of the admin interface.
 */
class PeopleImportApiTest extends TestCase
{
    use RefreshDatabase;

    private Person $user;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('ai_processing', 'non_confidential');
        Settings::set(Children::SETTING, '1');
        $person = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->user = self::loginAddress($person->id, 'alex@example.org');
    }

    protected function tearDown(): void
    {
        TimeBudget::$seconds = null;
        parent::tearDown();
    }

    /** @param  list<string>  $scopes */
    private function token(array $scopes, bool $mcp = true): string
    {
        return ApiToken::issue($this->user, 'assistant', $scopes, $mcp)['plain'];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return TestResponse<JsonResponse>
     */
    private function callTool(string $token, string $name, array $arguments): TestResponse
    {
        return $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]]);
    }

    /**
     * Calls a tool that has to work; its JSON answer as a response to assert on.
     *
     * @param  array<string, mixed>  $arguments
     * @return TestResponse<JsonResponse>
     */
    private function tool(string $token, string $name, array $arguments = []): TestResponse
    {
        $response = $this->callTool($token, $name, $arguments)->assertOk();
        $text = $response->json('result.content.0.text');
        $this->assertFalse((bool) ($response->json('error') ?? $response->json('result.isError')), $name.' failed: '.(is_string($text) ? $text : ''));

        return TestResponse::fromBaseResponse(new JsonResponse(json_decode(is_string($text) ? $text : 'null', true)));
    }

    /** @param  array<string, mixed>  $arguments */
    private function refused(string $token, string $name, array $arguments): string
    {
        $response = $this->callTool($token, $name, $arguments);
        $this->assertTrue((bool) ($response->json('error') ?? $response->json('result.isError')), "{$name} must be refused.");
        $text = $response->json('result.content.0.text') ?? $response->json('error.message');

        return is_string($text) ? $text : '';
    }

    /** @return list<array<string, mixed>> */
    private function rows(): array
    {
        return [
            ['source_id' => 'A-1', 'first_name' => 'Ann', 'last_name' => 'Ash', 'birth_date' => '1975-03-01', 'email' => 'ann@example.org', 'memberships' => 'Regular member:2001-01-01:2010-12-31;Regular member:2015-01-01:'],
            ['source_id' => 'A-2', 'first_name' => 'Ben', 'last_name' => 'Ash', 'birth_date' => '2015-05-05', 'guardian1_first_name' => 'Ann', 'guardian1_email' => 'ann@example.org', 'membership_type' => 'Associate member', 'membership_start' => '2022-01-01'],
            ['source_id' => 'B-1', 'first_name' => 'Cy', 'last_name' => 'Birch', 'birth_date' => '1960-07-07', 'membership_type' => 'Regular member', 'membership_start' => '1990-01-01', 'membership_end' => '2020-12-31'],
        ];
    }

    public function test_an_assistant_imports_by_the_dry_run_and_finds_every_row_again(): void
    {
        $token = $this->token(['people:read', 'people:write', 'import:write']);
        $preview = $this->tool($token, 'import_preview', ['source' => 'old-list', 'rows' => $this->rows()])
            ->assertJsonPath('data.summary', ['create' => 3, 'update' => 0, 'error' => 0, 'hints' => 0])->assertJsonPath('data.complete', true);
        $previewId = $preview->json('data.preview_id');
        $this->assertIsString($previewId);

        // The import names the dry run instead of sending the rows again.
        $batch = $this->tool($token, 'import_people', ['preview_id' => $previewId])->assertJsonPath('data.status', 'imported')->json('data.batch');
        $this->assertStringContainsString('Unknown or expired dry run', $this->refused($token, 'import_people', ['preview_id' => $previewId]));

        // The way from the rows to the people: the person id of every source_id.
        $people = $this->tool($token, 'list_import_people', ['id' => $batch])->assertJsonPath('data.0.action', 'created');
        $bySource = $people->collect('data')->pluck('id', 'source_id')->all();
        $this->assertSame(['A-1', 'A-2', 'B-1'], array_keys($bySource));
        $this->tool($token, 'search_people', ['source' => 'old-list', 'source_id' => ['B-1']])->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $bySource['B-1'])
            // The membership of every person, worked out from its memberships.
            ->assertJsonPath('data.0.membership.status', 'ended')->assertJsonPath('data.0.membership.joined_on', '1990-01-01')->assertJsonPath('data.0.membership.left_on', '2020-12-31');
        $this->tool($token, 'get_person', ['id' => $bySource['A-1']])->assertJsonPath('data.sources', [['source' => 'old-list', 'source_id' => 'A-1']])
            ->assertJsonPath('data.membership', ['status' => 'running', 'day' => null, 'joined_on' => '2001-01-01', 'left_on' => null]);

        // The same file again: nothing new.
        $this->tool($token, 'import_people', ['source' => 'old-list', 'rows' => $this->rows()])->assertJsonPath('data.stats.created', 0)->assertJsonPath('data.stats.updated', 3);
        $this->assertSame(4, Person::query()->count());
        $this->assertSame(2, Person::query()->where('public_id', $bySource['A-1'])->sole()->memberships()->count());
    }

    public function test_the_dry_run_goes_on_where_it_stopped_and_shows_only_problems(): void
    {
        $token = $this->token(['people:read', 'import:write']);
        $rows = [...$this->rows(), ['first_name' => str_repeat('x', 130), 'last_name' => 'Long']];
        TimeBudget::$seconds = 0.0; // one row per request
        $first = $this->tool($token, 'import_preview', ['source' => 'old-list', 'rows' => $rows])
            ->assertJsonPath('data.checked_to', 1)->assertJsonPath('data.rows_total', 4)->assertJsonPath('data.complete', false);
        $id = $first->json('data.preview_id');
        $this->tool($token, 'import_preview', ['preview_id' => $id, 'from' => 2])->assertJsonPath('data.checked_to', 2);
        TimeBudget::$seconds = null;
        $this->tool($token, 'import_preview', ['preview_id' => $id, 'from' => 3, 'only_problems' => true])->assertJsonPath('data.complete', true)
            ->assertJsonCount(1, 'data.rows')->assertJsonPath('data.rows.0.row', 4)->assertJsonPath('data.rows.0.messages', ['first_name is longer than 120 characters']);
        $this->tool($token, 'import_preview', ['preview_id' => $id, 'limit' => 1])->assertJsonPath('data.rows_left_out', 3);

        // Another token does not get the rows of this one.
        $other = $this->token(['people:read', 'import:write']);
        $this->assertStringContainsString('Unknown or expired dry run', $this->refused($other, 'import_preview', ['preview_id' => $id]));
    }

    /** @return array<string, mixed> */
    private function listedSchema(string $token, string $name): array
    {
        $cursor = null;
        do {
            $page = $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
                ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => $cursor !== null ? ['cursor' => $cursor] : []])->assertOk();
            foreach ($page->collect('result.tools') as $tool) {
                if (is_array($tool) && ($tool['name'] ?? null) === $name && is_array($tool['inputSchema'] ?? null)) {
                    return array_combine(array_map(strval(...), array_keys($tool['inputSchema'])), $tool['inputSchema']);
                }
            }
            $cursor = $page->json('result.nextCursor');
        } while (is_string($cursor) && $cursor !== '');

        return [];
    }

    public function test_the_import_tools_describe_every_column(): void
    {
        $schema = $this->listedSchema($this->token(['people:read', 'import:write']), 'import_preview');
        $rows = data_get($schema, 'properties.rows.description');
        $this->assertIsString($rows);
        foreach (['membership_start', 'memberships', 'gender', 'family', 'postal_mail', 'guardian1_name', 'notes', 'participations'] as $column) {
            $this->assertStringContainsString($column.':', $rows);
        }
    }

    public function test_a_person_with_a_membership_and_its_corrections(): void
    {
        $token = $this->token(['people:read', 'people:write']);
        $created = $this->tool($token, 'create_person', ['first_name' => 'Eli', 'last_name' => 'Elm', 'gender' => 'female', 'source_id' => 'E-1',
            'membership_type' => 'Regular member', 'membership_start' => '2010-04-01', 'membership_end' => '2019-12-31', 'groups' => 'Choir'])
            ->assertJsonPath('data.membership.status', 'ended')->assertJsonPath('data.membership.joined_on', '2010-04-01')->assertJsonPath('data.membership.left_on', '2019-12-31')
            ->assertJsonPath('data.groups.0.name', 'Choir');
        $id = $created->json('data.id');
        $this->assertIsString($id);
        $membership = $this->tool($token, 'list_memberships', ['person' => $id])->assertJsonPath('data.0.joining_fee', 0)->json('data.0.id');
        // The type was entered wrongly.
        $this->tool($token, 'update_membership', ['person' => $id, 'id' => $membership, 'type' => 'Honorary member'])
            ->assertJsonPath('data.0.name', 'Honorary member')->assertJsonPath('data.0.starts_on', '2010-04-01')->assertJsonPath('data.0.ends_on', '2019-12-31');
        $this->withToken($token)->patchJson('/api/v1/people/'.$id, ['gender' => 'f'])->assertUnprocessable()->assertJsonValidationErrors('gender');

        // add_membership owes a joining fee only when it is asked for.
        MembershipType::query()->where('name', 'Regular member')->update(['joining_fee_cents' => 2500]);
        $fred = Person::factory()->create(['first_name' => 'Fred', 'last_name' => 'Fir']);
        $this->tool($token, 'add_membership', ['person' => $fred->public_id, 'type' => 'Regular member', 'starts_on' => '2020-01-01', 'ends_on' => '2020-12-31'])->assertJsonPath('data.0.joining_fee', 0);
        $this->tool($token, 'add_membership', ['person' => $fred->public_id, 'type' => 'Regular member', 'starts_on' => '2023-01-01', 'charge_joining_fee' => true])->assertJsonPath('data.0.joining_fee', 25);
        // REST stays as the admin interface: the fee of the type.
        $gil = Person::factory()->create(['first_name' => 'Gil', 'last_name' => 'Fir']);
        $this->withToken($token)->postJson('/api/v1/people/'.$gil->public_id.'/memberships', ['type' => 'Regular member'])->assertCreated()->assertJsonPath('data.0.joining_fee', 25);
    }

    public function test_the_filters_of_the_list_of_people(): void
    {
        $token = $this->token(['people:read', 'events:read']);
        $regular = MembershipType::query()->where('name', 'Regular member')->firstOrFail();
        $person = fn (string $name) => Person::factory()->create(['first_name' => $name, 'last_name' => 'Test', 'birth_date' => '1980-01-01']);
        Memberships::add($person('Old'), $regular, '1995-01-01', '2016-06-30');
        Memberships::add($long = $person('Long'), $regular, '1990-01-01');
        Memberships::add($person('New'), $regular, now()->subYear()->toDateString());
        $child = Person::factory()->create(['first_name' => 'Kid', 'last_name' => 'Test', 'birth_date' => now()->subYears(8)->toDateString()]);
        app(Guardianships::class)->add($child, $long, 'test');
        $names = fn (string $key, mixed $value, ?string $from = null, ?string $until = null): array => $this->tool($token, 'search_people', [$key => $value, 'member_on' => $from, 'member_until' => $until])
            ->collect('data')->pluck('first_name')->sort()->values()->all();

        $this->assertSame(['Long', 'New'], $names('membership', 'running'));
        $this->assertSame(['Long', 'Old'], $names('membership', 'running', '2016-01-01', '2016-12-31'));
        $this->assertSame(['Old'], $names('membership', 'ended'));
        $this->assertSame(['Long'], $names('member_years_min', 25));
        $this->assertSame(['Long', 'New'], $names('membership_type', 'Regular member'));
        $this->assertSame(['Kid'], $names('children', true));
        $this->assertSame(['Long'], $names('guardians', true));
        $this->tool($token, 'get_statistics', ['members_on' => '2016-01-01', 'members_until' => '2016-12-31'])->assertJsonPath('data.members.total', 2);
        $this->tool($token, 'search_people', ['per_page' => 1])->assertJsonCount(1, 'data')->assertJsonPath('meta.last_page', 5);
    }

    public function test_change_several_people_with_the_rules_of_the_list(): void
    {
        $token = $this->token(['people:read', 'people:write']);
        $spirit = PersonField::query()->create(['name' => 'Spirit name', 'type' => 'text']);
        $number = PersonField::query()->create(['name' => 'Member number', 'type' => 'auto_number', 'auto_assign' => 'manual']);
        $badge = PersonField::query()->create(['name' => 'Badge', 'type' => 'date', 'view_area' => 'health']);
        $a = Person::factory()->create(['first_name' => 'Ann', 'last_name' => 'Ash']);
        $b = Person::factory()->create(['first_name' => 'Ben', 'last_name' => 'Ash']);
        $gone = Person::factory()->create(['first_name' => 'Cy', 'last_name' => 'Ash', 'anonymised_at' => now()]);
        $ids = [$a->public_id, $b->public_id, $gone->public_id, 'nobody'];

        $this->tool($token, 'change_people', ['people' => $ids, 'fields' => ['Spirit name' => 'Owl'], 'dry_run' => true])
            ->assertJsonPath('data.changed', 2)->assertJsonPath('data.refused.Unknown id', ['nobody'])->assertJsonCount(2, 'data.refused');
        $this->assertSame(0, $spirit->values()->count(), 'a dry run changes nothing');

        $this->tool($token, 'change_people', ['people' => $ids, 'fields' => ['Spirit name' => 'Owl']])->assertJsonPath('data.changed', 2)->assertJsonPath('data.dry_run', false);
        $this->assertSame(2, $spirit->values()->count());

        $this->assertStringContainsString('cannot be set for many people at once', $this->refused($token, 'change_people', ['people' => $ids, 'fields' => [(string) $number->id => 'M1']]));
        $this->assertStringContainsString('cannot be set for many people at once', $this->refused($token, 'change_people', ['people' => $ids, 'fields' => ['Badge' => '2027-01-01']]));
        $this->assertStringContainsString('Nothing to change', $this->refused($token, 'change_people', ['people' => $ids]));
        $this->assertStringContainsString('HTTP 422', $this->refused($token, 'change_people', ['people' => [$a->public_id], 'postal_mail' => true])); // letters by post are off
        $this->withToken($token)->postJson('/api/v1/people/change', ['people' => array_fill(0, 201, 'x'), 'fields' => ['Spirit name' => 'Owl']])->assertUnprocessable()->assertJsonValidationErrors('people');
        $this->assertSame(0, $badge->values()->count());

        // Many people into a group at once.
        $group = Group::query()->create(['name' => 'Choir', 'kind' => 'manual']);
        $this->tool($token, 'add_group_member', ['id' => $group->id, 'people' => $ids])->assertJsonPath('added', 2)
            ->assertJsonPath('unknown', [$gone->public_id, 'nobody']) // anonymised people are not there any more
            ->assertJsonPath('data.members_count', 2);
    }
}

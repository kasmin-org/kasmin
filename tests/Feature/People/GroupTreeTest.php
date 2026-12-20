<?php

namespace Tests\Feature\People;

use App\Filament\Resources\Groups\Pages\CreateGroup;
use App\Filament\Resources\Groups\Pages\EditGroup;
use App\Filament\Resources\Groups\Pages\ListGroups;
use App\Filament\Resources\Mailings\Pages\CreateMailing;
use App\Filament\Resources\PersonFields\Pages\ManagePersonFields;
use App\Models\ApiToken;
use App\Models\Group;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\People\GroupDeletion;
use App\Support\People\GroupTree;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** N11 (42): groups as a tree – list, choices with their path, no circles, REST and MCP. */
class GroupTreeTest extends TestCase
{
    use RefreshDatabase;

    private Group $team;

    private Group $kitchen;

    private Group $washing;

    private Group $board;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('de');
        app(Defaults::class)->installRoles();
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->board = $this->group('Vorstand');
        $this->team = $this->group('Team');
        $this->washing = $this->group('Abwasch');
        $this->kitchen = $this->group('Küche', $this->team);
        $this->group('Ärzte', $this->team);
        $this->washing->update(['parent_id' => $this->kitchen->id]);
    }

    private function group(string $name, ?Group $parent = null): Group
    {
        return Group::query()->create(['name' => $name, 'kind' => 'manual', 'parent_id' => $parent?->id]);
    }

    private function admin(): Person
    {
        $person = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);

        return self::loginAddress($person->id, 'admin@example.org');
    }

    public function test_the_order_of_the_tree_and_the_paths(): void
    {
        $this->assertSame(['Team', 'Team › Ärzte', 'Team › Küche', 'Team › Küche › Abwasch', 'Vorstand'], array_values(GroupTree::options()), 'Ä is sorted like A');
        $this->assertSame('Team › Küche › Abwasch', GroupTree::path($this->washing->refresh()));
        $this->assertSame(['Vorstand'], array_values(GroupTree::options(fn ($q) => $q->where('name', 'Vorstand'))));
        $this->assertSame(['Team › Küche › Abwasch'], array_values(GroupTree::options(fn ($q) => $q->where('name', 'Abwasch'))), 'the path also names groups that are not offered');
        $this->assertSame(['Ärzte', 'Küche', 'Abwasch'], array_column(GroupTree::below($this->team), 'name'));
    }

    public function test_a_group_is_never_below_itself(): void
    {
        $this->assertSame(['Team', 'Team › Ärzte', 'Vorstand'], array_values(GroupTree::parentsFor($this->kitchen)));
        foreach ([$this->team->id, $this->kitchen->id, $this->washing->id] as $parent) {
            try {
                $this->team->update(['parent_id' => $parent]);
                $this->fail('a circle was saved');
            } catch (ValidationException $e) {
                $this->assertSame(['parent' => ['Eine Gruppe kann nicht Untergruppe von sich selbst oder von einer ihrer Untergruppen sein.']], $e->errors());
            }
            $this->team->refresh();
        }
        // Two changes at the same moment could still make a circle: every group stays in the list once, and nothing runs for ever.
        DB::table('groups')->where('id', $this->team->id)->update(['parent_id' => $this->washing->id]);
        $this->assertCount(5, GroupTree::all());
        $this->assertSame('Team › Küche › Abwasch', GroupTree::path($this->washing->refresh()));
    }

    public function test_the_list_shows_the_tree_its_branches_close_and_a_search_shows_the_paths(): void
    {
        $this->actingAs($this->admin());
        $page = Livewire::test(ListGroups::class);
        $page->assertSeeHtml('aria-expanded="true"')->assertSeeHtml('aria-label="Untergruppen von Küche ausblenden"')->assertDontSee('Untergruppe von');
        $page->assertSeeTextInOrder(['Team', 'Ärzte', 'Küche', 'Ebene 3:', 'Abwasch', 'Vorstand']);
        $page->call('toggleBranch', $this->kitchen->id)->assertDontSee('Abwasch')->assertSeeHtml('aria-label="Untergruppen von Küche zeigen"')->assertSee('Ärzte');
        Livewire::test(ListGroups::class)->assertDontSee('Abwasch'); // closed branches stay closed for the session
        $page->searchTable('Abwasch')->assertSee('Abwasch')->assertDontSee('Vorstand')->assertDontSeeHtml('aria-expanded="false"');
        $page->assertSeeText('Team › Küche ›');
        $page->searchTable(null)->callAction('branches')->assertSet('closed', []); // "open all"
        $open = Livewire::test(ListGroups::class);
        $open->assertSeeTextInOrder(['Küche', 'Abwasch']);
        $open->callAction('branches');
        $closed = Livewire::test(ListGroups::class)->assertDontSee('Küche');
        $closed->assertSeeTextInOrder(['Team', 'Vorstand']);
        $closed->sortTable('kind')->assertSeeText('Team › Küche ›');
    }

    /** The column "last 30 days" is read for the whole list at once: its queries do not grow with the number of groups. */
    public function test_the_changes_of_the_last_30_days_are_read_once_for_the_whole_list(): void
    {
        $this->actingAs($this->admin());
        [$joined, $left, $long] = [Person::factory()->create(), Person::factory()->create(), Person::factory()->create()];
        $member = fn (Person $person, string $from, ?string $until = null): bool => DB::table('group_memberships')->insert(['group_id' => $this->board->id, 'person_id' => $person->id,
            'ended_id' => $until === null ? 0 : $person->id, 'starts_on' => $from, 'ends_on' => $until, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        $member($joined, now()->subDays(3)->toDateString());
        $member($left, now()->subDays(200)->toDateString(), now()->subDays(5)->toDateString());
        $member($long, now()->subDays(200)->toDateString());

        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            // The queries for the column alone: on the memberships, not the list itself (which counts the members of each group).
            if (preg_match('/^select (group_id, )?count\(\*\) as \w+ from .?group_memberships.? where/', $query->sql) === 1) {
                $queries[] = $query->sql;
            }
        });
        $page = Livewire::test(ListGroups::class);
        $page->assertSeeTextInOrder(['Team', '+0 / −0', 'Vorstand', '+1 / −1']);
        $this->assertLessThanOrEqual(2, count($queries), 'five groups, and not two queries for each of them: '.implode(' | ', $queries));
    }

    public function test_the_export_has_all_groups_and_the_group_above_as_a_column(): void
    {
        $this->actingAs($this->admin());
        $page = Livewire::test(ListGroups::class)->call('toggleBranch', $this->team->id);
        $page->callAction('export_csv')->assertFileDownloaded();
        $content = data_get($page->effects, 'download.content'); // @phpstan-ignore property.notFound
        $csv = (string) base64_decode(is_string($content) ? $content : '', true);
        $this->assertStringContainsString('Untergruppe von', $csv);
        $this->assertMatchesRegularExpression('/Abwasch"?[;,]"?Küche/', $csv);
        $page->assertSet('closed', [$this->team->id]);
    }

    public function test_the_page_of_a_group_names_its_subgroups_and_offers_only_possible_groups_above(): void
    {
        $this->actingAs($this->admin());
        $page = Livewire::test(EditGroup::class, ['record' => $this->team->id])->assertSee('Untergruppe von')->assertSee('Aussendungen an die übergeordnete Gruppe');
        $page->assertSeeTextInOrder(['Untergruppen', 'Ärzte', 'Küche', 'Abwasch']);
        $page->fillForm(['parent_id' => $this->washing->id])->call('save')->assertHasFormErrors(['parent_id']);
        $page->fillForm(['parent_id' => $this->board->id])->call('save')->assertHasNoFormErrors();
        $this->assertSame('Vorstand › Team › Küche › Abwasch', GroupTree::path($this->washing->refresh()));
        Livewire::test(EditGroup::class, ['record' => $this->washing->id])->assertDontSeeHtml('data-subgroups');
        Livewire::test(CreateGroup::class)->fillForm(['name' => 'Einkauf', 'kind' => 'manual', 'parent_id' => $this->kitchen->id])->call('create')->assertHasNoFormErrors();
        $this->assertSame($this->kitchen->id, Group::query()->where('name', 'Einkauf')->sole()->parent_id);
    }

    public function test_choices_of_groups_show_the_path(): void
    {
        $this->actingAs($this->admin());
        $paths = fn (Select $select): bool => in_array('Team › Küche › Abwasch', $select->getOptions(), true);
        Livewire::test(CreateMailing::class)->assertFormFieldExists('recipients.group_ids', $paths);
        Livewire::test(ManagePersonFields::class)->mountAction('create')->fillForm(['applies_to' => 'groups'])->assertFormFieldExists('groups', $paths);
    }

    public function test_deleting_says_what_happens_to_the_subgroups(): void
    {
        $this->assertStringContainsString('Ihre 2 Untergruppen bleiben und sind dann eigenständige Gruppen.', GroupDeletion::message($this->team));
        $this->assertStringNotContainsString('Untergruppe', GroupDeletion::message($this->board));
        GroupDeletion::delete($this->team);
        $this->assertNull($this->kitchen->refresh()->parent_id);
        $this->assertSame(['Ärzte', 'Küche', 'Küche › Abwasch', 'Vorstand'], array_values(GroupTree::options()));
    }

    public function test_rest_takes_the_group_above_by_id_or_name_shows_the_path_and_refuses_a_circle(): void
    {
        $token = ApiToken::issue($this->admin(), 'test', ['people:read', 'people:write'])['plain'];
        $this->withToken($token)->postJson('/api/v1/groups', ['name' => 'Einkauf', 'kind' => 'manual', 'parent' => 'Küche'])->assertCreated()
            ->assertJsonPath('data.parent', $this->kitchen->id)->assertJsonPath('data.path', 'Team › Küche › Einkauf');
        $this->withToken($token)->patchJson('/api/v1/groups/'.$this->team->id, ['parent' => $this->washing->id])->assertUnprocessable()->assertJsonValidationErrors(['parent']);
        $this->withToken($token)->patchJson('/api/v1/groups/'.$this->kitchen->id, ['parent' => 'Keller'])->assertUnprocessable()->assertJsonValidationErrors(['parent']);
        $this->withToken($token)->patchJson('/api/v1/groups/'.$this->kitchen->id, ['parent' => null])->assertOk()->assertJsonPath('data.parent', null)->assertJsonPath('data.path', 'Küche');
    }
}

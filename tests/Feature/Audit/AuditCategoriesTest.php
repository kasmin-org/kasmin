<?php

namespace Tests\Feature\Audit;

use App\Filament\Resources\AuditEvents\Pages\ListAuditEvents;
use App\Filament\Resources\Roles\Pages\ManageRoles;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Concerns\Auditable;
use App\Models\Event;
use App\Models\Form;
use App\Models\Person;
use App\Models\Role;
use App\Support\Audit\Audit;
use App\Support\Audit\AuditCategories;
use App\Support\Auth\Permissions;
use App\Support\Forms\Forms;
use App\Support\Install\Defaults;
use App\Support\Lists\MissingForms;
use App\Support\RuntimeSettings;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Every entry of the audit log has exactly one category, derived from its action when it is written. The permission
 * "Audit log" of a role counts for the categories of the areas the role may see – entries of the others are not shown, also
 * not in the exports or through REST/MCP. The standard role "Auditor" sees the category Finance and accounting. See
 * docs/administration/privacy.md, "Categories of the audit log".
 */
class AuditCategoriesTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('ai_processing', 'non_confidential');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->admin = $this->user('administrator', 'admin');
    }

    private function user(string $role, string $name): Person
    {
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return self::loginAddress($person->id, $name.'@example.org');
    }

    /**
     * Every action written anywhere in app/: the texts in the first argument of Audit::record() – not the ones it is
     * compared with – and in named arguments "action:" (passed on to it). Calls without a text in the first argument fail.
     * The automatic entries of Auditable are checked by their models.
     *
     * @return array<string, list<string>> action => files
     */
    private function actionsInTheCode(): array
    {
        $found = [];
        $noText = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path())) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $tokens = array_values(array_filter(token_get_all((string) file_get_contents($file->getPathname())), fn ($t) => ! is_array($t) || ! in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
            $count = count($tokens);
            $name = str_replace(app_path().'/', '', $file->getPathname());
            if ($name === 'Models/Concerns/Auditable.php') {
                continue; // the automatic entries: checked by their models below
            }
            for ($i = 0; $i < $count; $i++) {
                $token = $tokens[$i];
                if (is_array($token) && $token[0] === T_STRING && $token[1] === 'action' && ($tokens[$i + 1] ?? null) === ':' && is_array($tokens[$i + 2] ?? null) && $tokens[$i + 2][0] === T_CONSTANT_ENCAPSED_STRING) {
                    $found[trim($tokens[$i + 2][1], '\'"')][] = $name;
                }
                if (! is_array($token) || $token[0] !== T_STRING || $token[1] !== 'Audit' || ! is_array($tokens[$i + 1] ?? null) || $tokens[$i + 1][0] !== T_DOUBLE_COLON
                    || ($tokens[$i + 2][1] ?? null) !== 'record' || ($tokens[$i + 3] ?? null) !== '(') {
                    continue;
                }
                $depth = 0;
                $texts = [];
                $comparisons = [T_IS_IDENTICAL, T_IS_NOT_IDENTICAL, T_IS_EQUAL, T_IS_NOT_EQUAL];
                for ($j = $i + 4; $j < $count; $j++) {
                    $t = $tokens[$j];
                    if (in_array($t, ['(', '['], true)) {
                        $depth++;
                    } elseif (in_array($t, [')', ']'], true)) {
                        if ($depth-- === 0) {
                            break;
                        }
                    } elseif ($t === ',' && $depth === 0) {
                        break;
                    } elseif (is_array($t) && $t[0] === T_CONSTANT_ENCAPSED_STRING) {
                        $compared = (is_array($tokens[$j - 1]) && in_array($tokens[$j - 1][0], $comparisons, true)) || (is_array($tokens[$j + 1] ?? null) && in_array($tokens[$j + 1][0], $comparisons, true));
                        if (! $compared) {
                            $texts[] = trim($t[1], '\'"');
                        }
                    }
                }
                if ($texts === []) {
                    $noText[] = $name.':'.$token[2];
                }
                foreach ($texts as $text) {
                    $found[$text][] = $name;
                }
            }
        }
        $this->assertSame([], $noText, 'Audit::record() without the action as text: give it a text, or add the way it gets its action to this test');

        return $found;
    }

    public function test_every_action_in_the_code_has_a_category(): void
    {
        $found = $this->actionsInTheCode();
        // Auditable writes "Model.created/updated/deleted" for every model that uses it.
        $models = [];
        foreach (glob(app_path('Models/*.php')) ?: [] as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            if (class_exists($class) && in_array(Auditable::class, class_uses_recursive($class), true)) {
                $models[] = basename($file, '.php');
                foreach (['created', 'updated', 'deleted'] as $event) {
                    $found[basename($file, '.php').'.'.$event][] = 'Models/'.basename($file);
                }
            }
        }
        $this->assertGreaterThan(150, count($found), 'the scan finds the actions');
        $this->assertContains('Invoice', $models);
        $this->assertArrayHasKey('login.succeeded', $found);
        $this->assertArrayHasKey('form.saved_by_api', $found, 'named arguments are found');
        $this->assertArrayNotHasKey('file', $found, 'a text the action is chosen by is not an action');
        $missing = array_keys(array_filter($found, fn (array $files, string $action) => AuditCategories::defined($action) === null, ARRAY_FILTER_USE_BOTH));
        $this->assertSame([], $missing, 'Actions without a category: add them to App\Support\Audit\AuditCategories');
        foreach (array_keys($found) as $action) {
            $this->assertContains(AuditCategories::of($action), AuditCategories::CATEGORIES, $action);
        }
    }

    public function test_the_categories_are_one_list_with_texts_in_both_languages(): void
    {
        $this->assertSame(['security', 'people', 'events', 'forms', 'health', 'finance', 'mail', 'automations', 'privacy', 'system'], AuditCategories::CATEGORIES);
        foreach (['de', 'en'] as $language) {
            app()->setLocale($language);
            foreach (AuditCategories::CATEGORIES as $key) {
                $this->assertNotSame('privacy.categories.'.$key, AuditCategories::label($key), "{$language}: {$key}");
            }
        }
        app()->setLocale('de');
        $this->assertSame('6 Finanzen und Buchhaltung', AuditCategories::options()['finance']);
        $this->assertContains('6 Finanzen und Buchhaltung', array_values(AuditCategories::options()));
    }

    public function test_every_entry_gets_its_category_when_it_is_written(): void
    {
        $this->assertSame('security', Audit::record('login.succeeded')->category);
        $this->assertSame('security', Audit::record('logout')->category);
        $this->assertSame('people', Audit::record('person.merged')->category);
        $this->assertSame('health', Audit::record('person.emergency_contacts_viewed')->category, 'the exact action wins over the prefix');
        $this->assertSame('finance', Audit::record('Invoice.created')->category);
        $this->assertSame('events', Audit::record('list.exported', null, null, ['list' => 'participants', 'confidential' => false])->category);
        $this->assertSame('health', Audit::record('list.exported', null, null, ['list' => 'medical', 'confidential' => true])->category);
        $this->assertSame('forms', Audit::record('form.saved', null, null, ['form' => 'general'])->category);
        $this->assertSame('health', Audit::record('form.saved', null, null, ['form' => 'health_form', 'confidential' => true])->category);
        $this->assertSame('finance', Audit::record('table.exported', null, null, ['page' => 'ListInvoices', 'area' => 'finance'])->category);
        $this->assertSame('system', Audit::record('table.exported', null, null, ['page' => 'ManageRoles'])->category);
        $this->assertSame('system', Audit::record('something.unknown')->category);
        // The automatic entries of a model.
        $role = Role::query()->create(['key' => 'own_test', 'name' => 'Test', 'is_admin' => true]);
        $this->assertSame('security', AuditEvent::query()->where('action', 'Role.created')->where('subject_id', $role->id)->sole()->category);

        // Saving the health form (confidential fields) is health data, a form without them is a form.
        $healthForm = Form::query()->where('key', 'health_form')->with('fields')->firstOrFail();
        $child = Person::factory()->create(['birth_date' => now()->subYears(10)->toDateString()]);
        app(Forms::class)->save($healthForm, $child, [], null);
        $this->assertSame('health', AuditEvent::query()->whereIn('action', ['form.saved', 'form.confirmed_unchanged'])->latest('id')->firstOrFail()->category);
        $plain = Form::query()->create(['key' => 'travel', 'name' => 'How people travel', 'kind' => 'person']);
        $plain->fields()->create(['key' => 'size', 'label' => 'Size', 'type' => 'text', 'sort' => 1]);
        app(Forms::class)->save($plain->load('fields'), $child, ['size' => 'M'], null);
        $this->assertSame('forms', AuditEvent::query()->where('action', 'form.saved')->latest('id')->firstOrFail()->category);
    }

    /** Who has not filled in a form with health data is health data as well; a reminder of another form is about forms. */
    public function test_a_reminder_belongs_to_the_category_of_its_forms(): void
    {
        $event = Event::query()->create(['title' => 'Camp', 'starts_at' => now()->addMonth(), 'ends_at' => now()->addMonth()->addWeek(), 'status' => 'open']);
        Form::query()->where('key', 'health_form')->update(['track_missing' => true, 'health_data' => true]);
        $category = function () use ($event): string {
            app(MissingForms::class)->remind($event, []);

            return AuditEvent::query()->where('action', 'form.reminded')->latest('id')->firstOrFail()->category;
        };
        $this->assertSame('health', $category());
        Form::query()->update(['health_data' => false]);
        $this->assertSame('forms', $category());
    }

    public function test_the_permission_counts_for_the_areas_the_role_sees(): void
    {
        $finance = Audit::record('journal.posted');
        $login = Audit::record('login.failed');
        $privacy = Audit::record('privacy.anonymised');
        $treasurer = Role::query()->where('key', 'treasurer')->firstOrFail();
        $treasurer->update(['permissions' => ['finance' => 'edit', 'privacy' => 'view', 'audit' => 'view']]);
        $person = $this->user('treasurer', 'treasurer');
        $this->assertSame(['finance', 'privacy'], AuditCategories::visibleTo($person));
        $this->actingAs($person);
        $page = Livewire::test(ListAuditEvents::class)->assertCanSeeTableRecords([$finance, $privacy])->assertCanNotSeeTableRecords([$login])
            ->filterTable('category', ['privacy'])->assertCanSeeTableRecords([$privacy])->assertCanNotSeeTableRecords([$finance]);
        // The filter offers only the categories the role sees; a hidden entry cannot be opened.
        $list = $page->instance();
        $this->assertInstanceOf(ListAuditEvents::class, $list);
        $filter = $list->getTable()->getFilter('category');
        $this->assertInstanceOf(SelectFilter::class, $filter);
        $this->assertSame(['finance', 'privacy'], array_keys($filter->getOptions()));
        Livewire::test(ListAuditEvents::class)->mountTableAction('view', $login)->assertTableActionNotMounted('view');
        // The export holds only what the table shows (the filter of above stays for the session, so it is removed first).
        $csv = base64_decode((string) (Livewire::test(ListAuditEvents::class)->removeTableFilters()->callAction('export_csv')->effects['download']['content'] ?? ''));
        $this->assertStringContainsString('journal.posted', $csv);
        $this->assertStringNotContainsString('login.failed', $csv);
        $this->assertSame('system', AuditEvent::query()->where('action', 'table.exported')->latest('id')->firstOrFail()->category, 'the export of the audit log is a system entry');

        // Two roles: their categories together; a role without the permission adds nothing.
        $board = Role::query()->where('key', 'board')->firstOrFail();
        DB::table('role_assignments')->insert(['person_id' => $person->id, 'role_id' => $board->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(['finance', 'privacy'], AuditCategories::visibleTo($person), 'the board has no permission "Audit log"');
        $board->update(['permissions' => ['settings' => 'edit', 'audit' => 'view']]);
        $this->assertSame(['security', 'finance', 'privacy', 'system'], AuditCategories::visibleTo($person));
        $board->update(['permissions' => ['settings' => 'edit']]);
        $treasurer->update(['permissions' => ['finance' => 'edit', 'privacy' => 'view']]);
        $this->assertSame([], AuditCategories::visibleTo($person));
        $this->assertSame(0, AuditCategories::visible(AuditEvent::query(), $person)->count());
        $this->assertNull(AuditCategories::visibleTo($this->admin), 'administrators see all');
        $this->assertSame(0, AuditCategories::visible(AuditEvent::query())->count(), 'nobody logged in: nothing');
    }

    /**
     * The standard roles that see each category – before the categories followed from the areas, the leader saw the
     * registrations of its events and the auditor with audit log the accounting; nobody else but the administrators.
     *
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function categories(): array
    {
        $before = ['events' => ['administrator', 'leader'], 'finance' => ['administrator', 'auditor']];

        return array_combine(AuditCategories::CATEGORIES, array_map(fn (string $category) => [$category, $before[$category] ?? ['administrator']], AuditCategories::CATEGORIES));
    }

    /** @param  list<string>  $seenBy */
    #[DataProvider('categories')]
    public function test_a_category_is_seen_by_no_more_standard_roles_than_before_and_never_without_its_area(string $category, array $seenBy): void
    {
        $roles = Role::query()->whereIn('key', array_keys(Defaults::ROLES))->orderBy('id')->get();
        $this->assertCount(count(Defaults::ROLES), $roles);
        $sees = $roles->filter(fn (Role $role) => in_array($category, AuditCategories::ofRole($role) ?? AuditCategories::CATEGORIES, true))->pluck('key')->all();
        $this->assertSame($seenBy, array_values($sees));

        // A role with the permission "Audit log" and every area but the one of the category does not see it; with that area it does.
        $area = AuditCategories::AREA[$category];
        $others = array_fill_keys(array_diff(Permissions::AREAS, [$area]), 'edit');
        $role = Role::query()->create(['key' => 'own_test', 'name' => 'Test', 'is_admin' => true, 'permissions' => $others]);
        $this->assertNotContains($category, (array) AuditCategories::ofRole($role));
        $role->update(['permissions' => [$area => 'view', 'audit' => 'view']]);
        $this->assertContains($category, (array) AuditCategories::ofRole($role));
        $role->update(['permissions' => [$area => 'edit']]);
        $this->assertSame([], AuditCategories::ofRole($role), 'without the permission "Audit log" nothing');
        // A role for the own events reads only the changes of the registrations of its events.
        $role->update(['permissions' => [$area => 'edit', 'audit' => 'view'], 'scope' => 'own']);
        $this->assertSame($category === 'events' ? ['events'] : [], AuditCategories::ofRole($role));
    }

    public function test_the_role_form_has_no_choice_of_categories_and_the_list_names_them(): void
    {
        $this->assertFalse(Schema::hasColumn('roles', 'audit_categories'));
        $this->actingAs($this->admin);
        $treasurer = Role::query()->where('key', 'treasurer')->firstOrFail();
        Livewire::test(ManageRoles::class)->callTableAction('edit', $treasurer, ['permissions' => ['people' => 'view', 'finance' => 'edit', 'audit' => 'view']])
            ->assertHasNoTableActionErrors();
        Livewire::test(ManageRoles::class)->assertSee('Audit log (View: People and memberships, Finance and accounting)');
    }

    public function test_one_role_auditor_reads_the_accounting_and_its_log(): void
    {
        $this->assertFalse(Role::query()->where('key', 'auditor_with_log')->exists());
        $role = Role::query()->where('key', 'auditor')->firstOrFail();
        $this->assertSame(['Auditor', true], [$role->label(), $role->is_admin]);
        $this->assertSame(['finance' => 'view', 'audit' => 'view'], Permissions::ofRole($role));
        $this->assertSame(['finance'], AuditCategories::ofRole($role));
        $auditor = $this->user('auditor', 'audrey');
        $journal = Audit::record('journal.posted');
        $login = Audit::record('login.succeeded');
        $this->actingAs($auditor);
        $this->get('/admin/audit-events')->assertOk();
        Livewire::test(ListAuditEvents::class)->assertCanSeeTableRecords([$journal])->assertCanNotSeeTableRecords([$login]);
    }

    public function test_rest_and_mcp_filter_by_category(): void
    {
        DB::table('audit_events')->delete(); // only the entries of this test
        Audit::record('journal.posted');
        Audit::record('login.failed');
        Audit::record('privacy.anonymised');
        $token = ApiToken::issue($this->admin, 'test', ['audit:read', 'finance:read', 'people:read', 'settings:write'])['plain'];
        $all = $this->withToken($token)->getJson('/api/v1/audit')->assertOk();
        $this->assertContains('finance', array_column((array) $all->json('data'), 'category'));
        $actions = fn (string $query) => array_column((array) $this->withToken($token)->getJson('/api/v1/audit?'.$query)->assertOk()->json('data'), 'action');
        $this->assertSame(['journal.posted'], $actions('category=finance'));
        $this->assertSame(['privacy.anonymised', 'login.failed'], $actions('category=security,privacy'));
        $this->assertSame(['privacy.anonymised', 'login.failed'], $actions('category[]=security&category[]=privacy'));
        $this->withToken($token)->getJson('/api/v1/audit?category=money')->assertUnprocessable()->assertJsonValidationErrors('category.0');

        $mcp = ApiToken::issue($this->admin, 'mcp', ['audit:read', 'finance:read'], mcp: true)['plain'];
        $answer = (string) $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'read_audit_log', 'arguments' => ['category' => 'finance']]])->getContent();
        $this->assertStringContainsString('journal.posted', $answer);
        $this->assertStringNotContainsString('login.failed', $answer);
    }

    /**
     * A token reads the log of a category only with the read scope of its area, as a role sees only the log of the areas it
     * may see: audit:read alone shows nothing. Security and system need settings:write, health data health:read (with the
     * switch of the token). Naming a category without its scope is refused; MCP passes the call on.
     */
    public function test_rest_and_mcp_read_only_the_categories_of_the_scopes_of_the_token(): void
    {
        DB::table('audit_events')->delete();
        $actions = ['security' => 'login.failed', 'people' => 'person.merged', 'events' => 'participation.moved', 'forms' => 'public_form.accepted',
            'health' => 'person.emergency_contacts_viewed', 'finance' => 'journal.posted', 'mail' => 'mail.failed', 'automations' => 'automation.ran',
            'privacy' => 'privacy.anonymised', 'system' => 'settings.updated'];
        foreach ($actions as $category => $action) {
            $this->assertSame($category, Audit::record($action)->category);
        }
        $this->assertSame(AuditCategories::CATEGORIES, array_keys(AuditCategories::SCOPE), 'every category has its scope');
        $categories = $this->apiCategories(...);

        $this->assertSame([], $categories([]), 'audit:read alone reads no category');
        $this->assertEqualsCanonicalizing(['people', 'forms', 'privacy'], $categories(['people:read']));
        $this->assertSame(['events'], $categories(['events:read']));
        $this->assertSame(['finance'], $categories(['finance:read']));
        $this->assertSame(['mail'], $categories(['mail:read']));
        $this->assertSame(['automations'], $categories(['automations:read']));
        $this->assertEqualsCanonicalizing(['security', 'system'], $categories(['settings:write']));
        $this->assertSame(['health'], $categories(['health:read']));
        $this->assertEqualsCanonicalizing(AuditCategories::CATEGORIES, $categories(ApiToken::SCOPES));
        // Writing an area without reading it is no way around: writing needs reading (TokenScopes), and the log asks for reading.
        $this->assertSame([], $categories(['finance:write', 'events:write', 'mail:write']));
        $this->assertSame(['finance'], $categories(['finance:read', 'people:read'], '?category=finance'));

        // Health data: not without the switch of the token, even with the scope.
        $noSwitch = ApiToken::issue($this->admin, 'test', ['audit:read', 'health:read'], healthData: false)['plain'];
        $this->assertSame([], array_column((array) $this->withToken($noSwitch)->getJson('/api/v1/audit')->assertOk()->json('data'), 'category'));

        // Naming a category without its scope is refused (403), also among allowed ones; an unknown one stays 422.
        $finance = ApiToken::issue($this->admin, 'test', ['audit:read', 'finance:read'])['plain'];
        foreach (['security', 'system', 'health', 'people', 'forms', 'privacy', 'events', 'mail', 'automations', 'finance,security'] as $category) {
            $this->withToken($finance)->getJson('/api/v1/audit?category='.$category)->assertForbidden();
        }
        $this->withToken($noSwitch)->getJson('/api/v1/audit?category=health')->assertForbidden();
        $this->withToken($finance)->getJson('/api/v1/audit?category=money')->assertUnprocessable();
        $this->withToken(ApiToken::issue($this->admin, 'test', ['finance:read'])['plain'])->getJson('/api/v1/audit')->assertForbidden();

        // MCP: the same categories and the same refusal.
        Settings::set('ai_processing', 'all');
        $mcp = ApiToken::issue($this->admin, 'mcp', ['audit:read', 'finance:read'], mcp: true)['plain'];
        $call = fn (array $arguments) => $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'read_audit_log', 'arguments' => $arguments]]);
        $answer = (string) $call([])->assertOk()->getContent();
        $this->assertStringContainsString('journal.posted', $answer);
        foreach (['login.failed', 'person.merged', 'emergency_contacts_viewed', 'settings.updated', 'privacy.anonymised'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $answer);
        }
        $refused = $call(['category' => 'security']);
        $this->assertTrue((bool) $refused->json('result.isError'));
        $this->assertStringContainsString('403', (string) json_encode($refused->json('result.content')));
    }

    /**
     * The categories of the entries a token with audit:read and these scopes reads over REST.
     *
     * @param  list<string>  $scopes
     * @return list<string>
     */
    private function apiCategories(array $scopes, string $query = ''): array
    {
        $token = ApiToken::issue($this->admin, 'test', ['audit:read', ...$scopes])['plain'];
        $categories = [];
        foreach ((array) $this->withToken($token)->getJson('/api/v1/audit'.$query)->assertOk()->json('data') as $entry) {
            $categories[] = is_array($entry) && is_string($entry['category'] ?? null) ? $entry['category'] : '';
        }

        return array_values(array_unique($categories));
    }

    public function test_time_filters_take_local_times_and_days(): void
    {
        // Stored in UTC, filtered in the time zone of the settings (REST, MCP and the page).
        Settings::set('timezone', 'Europe/Vienna');
        RuntimeSettings::apply();
        DB::table('audit_events')->delete();
        $insert = fn (string $action, string $utc) => DB::table('audit_events')->insertGetId(['occurred_at' => $utc, 'actor_type' => 'system', 'action' => $action, 'category' => 'system']);
        $insert('system.before', '2027-07-31 21:30:00'); // 23:30 on 31 July in Vienna (filtered out below)
        $early = $insert('system.early', '2027-07-31 22:30:00');   // 00:30 on 1 August
        $late = $insert('system.late', '2027-08-01 21:30:00');     // 23:30 on 1 August
        $token = ApiToken::issue($this->admin, 'test', ['audit:read', 'people:read', 'settings:write'])['plain'];
        $actions = fn (string $query) => array_column((array) $this->withToken($token)->getJson('/api/v1/audit?'.$query)->assertOk()->json('data'), 'action');

        $this->assertSame(['system.late', 'system.early'], $actions('from=2027-08-01T00:00'), 'local time without an offset');
        $this->assertSame(['system.early', 'system.before'], $actions('to=2027-08-01T01:00'));
        $this->assertSame(['system.late', 'system.early'], $actions('from='.urlencode('2027-07-31T22:00:00Z')), 'with an offset as sent');

        $this->actingAs($this->admin);
        $page = Livewire::test(ListAuditEvents::class)->instance();
        $this->assertInstanceOf(ListAuditEvents::class, $page);
        $filter = $page->getTable()->getFilter('date');
        $this->assertNotNull($filter);
        $query = AuditEvent::query();
        $filter->apply($query, ['from' => '2027-08-01', 'to' => '2027-08-01']);
        $this->assertEqualsCanonicalizing([$early, $late], $query->pluck('id')->all(), 'the local day 1 August');

        $person = Person::factory()->create();
        DB::table('people')->where('id', $person->id)->update(['updated_at' => '2027-08-01 08:30:00']); // 10:30 in Vienna
        $this->travelTo(Carbon::parse('2027-08-02 12:00:00', 'UTC'));
        $ids = fn (string $since) => array_column((array) $this->withToken($token)->getJson('/api/v1/people?updated_since='.$since)->assertOk()->json('data'), 'id');
        $this->assertContains($person->public_id, $ids('2027-08-01T10:00'), 'updated after 10:00 local time');
        $this->assertNotContains($person->public_id, $ids('2027-08-01T11:00'));
    }
}

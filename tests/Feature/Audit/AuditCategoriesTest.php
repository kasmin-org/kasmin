<?php

namespace Tests\Feature\Audit;

use App\Filament\Resources\AuditEvents\Pages\ListAuditEvents;
use App\Filament\Resources\Roles\Pages\ManageRoles;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Concerns\Auditable;
use App\Models\Form;
use App\Models\Person;
use App\Models\Role;
use App\Support\Audit\Audit;
use App\Support\Audit\AuditCategories;
use App\Support\Auth\Permissions;
use App\Support\Forms\Forms;
use App\Support\Install\Defaults;
use App\Support\RuntimeSettings;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Q6: every entry of the audit log has exactly one category, derived from its action when it is written; the migration
 * gives it to the entries that are there. The permission "Audit log" of a role counts for all or for chosen categories –
 * entries of the others are not shown, also not in the exports or through REST/MCP. The standard role "Auditor with audit
 * log" sees the category Finance and accounting. See docs/admin/privacy.md, "Categories of the audit log".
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
        $person = Person::factory()->create(['locale' => 'en']);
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
        $this->assertSame(['security', 'people', 'events', 'forms', 'safety', 'finance', 'mail', 'automations', 'privacy', 'system'], AuditCategories::CATEGORIES);
        foreach (['de', 'en'] as $language) {
            app()->setLocale($language);
            foreach (AuditCategories::CATEGORIES as $key) {
                $this->assertNotSame('privacy.categories.'.$key, AuditCategories::label($key), "{$language}: {$key}");
            }
        }
        app()->setLocale('de');
        $this->assertSame('6 Finanzen und Buchhaltung', AuditCategories::options()['finance']);
        $this->assertContains('6 Finanzen und Buchhaltung', array_values(AuditCategories::options()));
        foreach (array_merge(...array_values(AuditCategories::patterns())) as $pattern) {
            $this->assertLessThanOrEqual(64, strlen($pattern));
        }
    }

    public function test_every_entry_gets_its_category_when_it_is_written(): void
    {
        $this->assertSame('security', Audit::record('login.succeeded')->category);
        $this->assertSame('security', Audit::record('logout')->category);
        $this->assertSame('people', Audit::record('person.merged')->category);
        $this->assertSame('safety', Audit::record('person.emergency_contacts_viewed')->category, 'the exact action wins over the prefix');
        $this->assertSame('finance', Audit::record('Invoice.created')->category);
        $this->assertSame('events', Audit::record('list.exported', null, null, ['list' => 'participants', 'confidential' => false])->category);
        $this->assertSame('safety', Audit::record('list.exported', null, null, ['list' => 'medical', 'confidential' => true])->category);
        $this->assertSame('forms', Audit::record('form.saved', null, null, ['form' => 'general'])->category);
        $this->assertSame('safety', Audit::record('form.saved', null, null, ['form' => 'safety_sheet', 'confidential' => true])->category);
        $this->assertSame('finance', Audit::record('table.exported', null, null, ['page' => 'ListInvoices', 'area' => 'finance'])->category);
        $this->assertSame('system', Audit::record('table.exported', null, null, ['page' => 'ManageRoles'])->category);
        $this->assertSame('system', Audit::record('something.unknown')->category);
        // The automatic entries of a model.
        $role = Role::query()->create(['key' => 'own_test', 'name' => 'Test', 'is_admin' => true]);
        $this->assertSame('security', AuditEvent::query()->where('action', 'Role.created')->where('subject_id', $role->id)->sole()->category);

        // Saving the safety sheet (confidential fields) is safety data, a form without them is a form.
        $sheet = Form::query()->where('key', 'safety_sheet')->with('fields')->firstOrFail();
        $child = Person::factory()->create(['birth_date' => now()->subYears(10)->toDateString()]);
        app(Forms::class)->save($sheet, $child, [], null);
        $this->assertSame('safety', AuditEvent::query()->whereIn('action', ['form.saved', 'form.confirmed_unchanged'])->latest('id')->firstOrFail()->category);
        $plain = Form::query()->create(['key' => 'tshirt', 'name' => 'T-shirt size', 'kind' => 'person']);
        $plain->fields()->create(['key' => 'size', 'label' => 'Size', 'type' => 'text', 'sort' => 1]);
        app(Forms::class)->save($plain->load('fields'), $child, ['size' => 'M'], null);
        $this->assertSame('forms', AuditEvent::query()->where('action', 'form.saved')->latest('id')->firstOrFail()->category);
    }

    public function test_the_migration_gives_existing_entries_their_category(): void
    {
        DB::table('audit_events')->delete();
        $insert = fn (string $action, ?array $meta = null) => DB::table('audit_events')->insertGetId(['occurred_at' => now(), 'actor_type' => 'system', 'action' => $action, 'category' => 'system', 'meta' => $meta !== null ? json_encode($meta) : null]);
        $rows = [
            'security' => $insert('login.failed'), 'people' => $insert('Person.updated'), 'safety' => $insert('person.emergency_contacts_viewed'),
            'events' => $insert('participation.offered'), 'finance' => $insert('Budget.created'), 'mail' => $insert('newsletter.subscribed'),
            'automations' => $insert('automation.executed'), 'privacy' => $insert('privacy.anonymised'), 'system' => $insert('old.unknown'),
            'forms' => $insert('form.saved', ['form' => 'tshirt']),
        ];
        $sheet = $insert('form.saved', ['form' => 'safety_sheet', 'changed_fields' => []]);
        $medical = $insert('list.exported', ['list' => 'medical', 'confidential' => true]);
        $participants = $insert('list.exported', ['list' => 'participants', 'confidential' => false]);
        $users = $insert('User.updated'); // logins up to 0.33
        $migration = require database_path('migrations/2027_05_30_000100_add_categories_to_the_audit_log.php');
        $migration->up();
        $categories = DB::table('audit_events')->pluck('category', 'id');
        foreach ($rows as $category => $id) {
            $this->assertSame($category, $categories[$id], $category);
        }
        $this->assertSame(['safety', 'safety', 'events', 'security'], [$categories[$sheet], $categories[$medical], $categories[$participants], $categories[$users]]);
        // Again: nothing changes.
        $migration->up();
        $this->assertEquals($categories, DB::table('audit_events')->pluck('category', 'id'));
    }

    public function test_the_permission_counts_for_all_or_the_chosen_categories(): void
    {
        $finance = Audit::record('journal.posted');
        $login = Audit::record('login.failed');
        $privacy = Audit::record('privacy.anonymised');
        $board = Role::query()->where('key', 'board')->firstOrFail();
        $board->update(['permissions' => ['audit' => 'view']]);
        $person = $this->user('board', 'board');
        $this->assertNull(AuditCategories::visibleTo($person), 'existing roles keep all');
        $this->actingAs($person)->withSession(['two_factor_passed' => true]);
        Livewire::test(ListAuditEvents::class)->assertCanSeeTableRecords([$finance, $login, $privacy]);

        $board->update(['audit_categories' => ['finance', 'privacy']]);
        $this->assertSame(['finance', 'privacy'], AuditCategories::visibleTo($person));
        $page = Livewire::test(ListAuditEvents::class)->assertCanSeeTableRecords([$finance, $privacy])->assertCanNotSeeTableRecords([$login])
            ->filterTable('category', ['privacy'])->assertCanSeeTableRecords([$privacy])->assertCanNotSeeTableRecords([$finance]);
        // The filter offers only the categories the role sees; a hidden entry cannot be opened.
        $list = $page->instance();
        $this->assertInstanceOf(ListAuditEvents::class, $list);
        $filter = $list->getTable()->getFilter('category');
        $this->assertInstanceOf(SelectFilter::class, $filter);
        $this->assertSame(['finance', 'privacy'], array_keys($filter->getOptions()));
        Livewire::test(ListAuditEvents::class)->mountTableAction('view', $login)->assertTableActionNotMounted('view');
        // The export holds only what the table shows (the filter of above stays for the session, G16: removed first).
        $csv = base64_decode((string) (Livewire::test(ListAuditEvents::class)->removeTableFilters()->callAction('export_csv')->effects['download']['content'] ?? ''));
        $this->assertStringContainsString('journal.posted', $csv);
        $this->assertStringNotContainsString('login.failed', $csv);
        $this->assertSame('system', AuditEvent::query()->where('action', 'table.exported')->latest('id')->firstOrFail()->category, 'the export of the audit log is a system entry');

        // Two roles: their categories together; one that counts for all opens all.
        $treasurer = Role::query()->where('key', 'treasurer')->firstOrFail();
        $treasurer->update(['permissions' => ['finance' => 'edit', 'audit' => 'view'], 'audit_categories' => ['security']]);
        DB::table('role_assignments')->insert(['person_id' => $person->id, 'role_id' => $treasurer->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(['security', 'finance', 'privacy'], AuditCategories::visibleTo($person));
        $treasurer->update(['audit_categories' => null]);
        $this->assertNull(AuditCategories::visibleTo($person));
        // A role without the permission adds nothing; no category chosen means none.
        $treasurer->update(['permissions' => ['finance' => 'edit'], 'audit_categories' => null]);
        $board->update(['audit_categories' => []]);
        $this->assertSame([], AuditCategories::visibleTo($person));
        $this->assertSame(0, AuditCategories::visible(AuditEvent::query(), $person)->count());
        $this->assertNull(AuditCategories::visibleTo($this->admin), 'administrators see all');
        $this->assertSame(0, AuditCategories::visible(AuditEvent::query())->count(), 'nobody logged in: nothing');
    }

    public function test_the_role_form_chooses_all_or_some_categories(): void
    {
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        $board = Role::query()->where('key', 'board')->firstOrFail();
        Livewire::test(ManageRoles::class)->mountTableAction('edit', $board)
            ->fillForm(['permissions' => ['audit' => 'view'], 'audit_scope' => 'selected', 'audit_categories' => []])
            ->callMountedTableAction()->assertHasTableActionErrors(['audit_categories']);
        Livewire::test(ManageRoles::class)->callTableAction('edit', $board, ['permissions' => ['audit' => 'view', 'finance' => 'edit'], 'audit_scope' => 'selected', 'audit_categories' => ['finance', 'privacy']])
            ->assertHasNoTableActionErrors();
        $this->assertSame(['finance', 'privacy'], $board->refresh()->audit_categories);
        Livewire::test(ManageRoles::class)->assertSee('Audit log (View: Finance and accounting, Data protection)')
            ->mountTableAction('edit', $board)->assertSchemaStateSet(['audit_scope' => 'selected', 'audit_categories' => ['finance', 'privacy']]);
        Livewire::test(ManageRoles::class)->callTableAction('edit', $board, ['permissions' => ['audit' => 'view'], 'audit_scope' => 'all'])->assertHasNoTableActionErrors();
        $this->assertNull($board->refresh()->audit_categories);
        // Without the permission, no categories are kept.
        $board->update(['audit_categories' => ['finance']]);
        Livewire::test(ManageRoles::class)->callTableAction('edit', $board, ['permissions' => ['audit' => null]])->assertHasNoTableActionErrors();
        $this->assertNull($board->refresh()->audit_categories);
        $this->assertArrayNotHasKey('audit', Permissions::ofRole($board));
    }

    public function test_the_role_auditor_with_audit_log(): void
    {
        $role = Role::query()->where('key', 'auditor_with_log')->firstOrFail();
        $this->assertSame(['Auditor with audit log', true, true, ['finance']], [$role->label(), $role->is_admin, $role->requires_second_factor, $role->audit_categories]);
        $this->assertSame(['finance' => 'view', 'audit' => 'view'], Permissions::ofRole($role));
        $this->assertSame(['finance' => 'view'], Permissions::ofRole(Role::query()->where('key', 'auditor')->firstOrFail()), 'the auditor stays without the log');
        $auditor = $this->user('auditor_with_log', 'audrey');
        $plain = $this->user('auditor', 'alex');
        $journal = Audit::record('journal.posted');
        $login = Audit::record('login.succeeded');
        $this->actingAs($auditor)->withSession(['two_factor_passed' => true]);
        $this->get('/admin/audit-events')->assertOk();
        Livewire::test(ListAuditEvents::class)->assertCanSeeTableRecords([$journal])->assertCanNotSeeTableRecords([$login]);
        $this->actingAs($plain)->withSession(['two_factor_passed' => true]);
        $this->get('/admin/audit-events')->assertForbidden();

        // Existing installations get it once, with a name of its own.
        $migration = require database_path('migrations/2027_05_30_000200_audit_log_categories_for_roles.php');
        $migration->up();
        $this->assertSame(1, Role::query()->where('key', 'auditor_with_log')->count());
        DB::table('role_assignments')->where('role_id', $role->id)->delete();
        DB::table('roles')->where('id', $role->id)->delete();
        Role::query()->create(['key' => 'own_check', 'name' => 'Auditor with audit log', 'is_admin' => true]);
        $migration->up();
        $created = Role::query()->where('key', 'auditor_with_log')->sole();
        $this->assertSame(['Auditor with audit log 2', ['finance'], null, 'all'], [$created->label(), $created->audit_categories, $created->permissions, $created->scope]);
        $this->assertSame(['finance' => 'view', 'audit' => 'view'], Permissions::ofRole($created));
    }

    public function test_rest_and_mcp_filter_by_category(): void
    {
        DB::table('audit_events')->delete(); // only the entries of this test
        Audit::record('journal.posted');
        Audit::record('login.failed');
        Audit::record('privacy.anonymised');
        $token = ApiToken::issue($this->admin, 'test', ['audit:read'])['plain'];
        $all = $this->withToken($token)->getJson('/api/v1/audit')->assertOk();
        $this->assertContains('finance', array_column((array) $all->json('data'), 'category'));
        $actions = fn (string $query) => array_column((array) $this->withToken($token)->getJson('/api/v1/audit?'.$query)->assertOk()->json('data'), 'action');
        $this->assertSame(['journal.posted'], $actions('category=finance'));
        $this->assertSame(['privacy.anonymised', 'login.failed'], $actions('category=security,privacy'));
        $this->assertSame(['privacy.anonymised', 'login.failed'], $actions('category[]=security&category[]=privacy'));
        $this->withToken($token)->getJson('/api/v1/audit?category=money')->assertUnprocessable()->assertJsonValidationErrors('category.0');

        $mcp = ApiToken::issue($this->admin, 'mcp', ['audit:read'], mcp: true)['plain'];
        $answer = (string) $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'read_audit_log', 'arguments' => ['category' => 'finance']]])->getContent();
        $this->assertStringContainsString('journal.posted', $answer);
        $this->assertStringNotContainsString('login.failed', $answer);
    }

    public function test_time_filters_take_local_times_and_days(): void
    {
        // Package 11: stored in UTC, filtered in the time zone of the settings (REST, MCP and the page).
        Settings::set('timezone', 'Europe/Vienna');
        RuntimeSettings::apply();
        DB::table('audit_events')->delete();
        $insert = fn (string $action, string $utc) => DB::table('audit_events')->insertGetId(['occurred_at' => $utc, 'actor_type' => 'system', 'action' => $action, 'category' => 'system']);
        $insert('system.before', '2027-07-31 21:30:00'); // 23:30 on 31 July in Vienna (filtered out below)
        $early = $insert('system.early', '2027-07-31 22:30:00');   // 00:30 on 1 August
        $late = $insert('system.late', '2027-08-01 21:30:00');     // 23:30 on 1 August
        $token = ApiToken::issue($this->admin, 'test', ['audit:read', 'people:read'])['plain'];
        $actions = fn (string $query) => array_column((array) $this->withToken($token)->getJson('/api/v1/audit?'.$query)->assertOk()->json('data'), 'action');

        $this->assertSame(['system.late', 'system.early'], $actions('from=2027-08-01T00:00'), 'local time without an offset');
        $this->assertSame(['system.early', 'system.before'], $actions('to=2027-08-01T01:00'));
        $this->assertSame(['system.late', 'system.early'], $actions('from='.urlencode('2027-07-31T22:00:00Z')), 'with an offset as sent');

        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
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

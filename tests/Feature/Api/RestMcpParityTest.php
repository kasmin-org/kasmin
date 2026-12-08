<?php

namespace Tests\Feature\Api;

use App\Mcp\ApiTool;
use App\Mcp\KasminServer;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\Automation;
use App\Models\Event as KasminEvent;
use App\Models\EventSeries;
use App\Models\ExpenseClaim;
use App\Models\JournalEntry;
use App\Models\Organisation;
use App\Models\Person;
use App\Models\Role;
use App\Models\Webhook;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\Periods;
use App\Support\Auth\LoginLock;
use App\Support\Finance\Invoices;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Laravel\Mcp\Server\Attributes\Name;
use ReflectionClass;
use Tests\TestCase;

/**
 * Parity of REST and MCP (Q41, 0.40): the same token decides alike on both ways. An MCP tool only passes the call on to
 * the REST API; every check sits there and depends on the token (its scopes, its switch "May be used by AI assistants",
 * its switch "Health and safety data"), never on the way the request came in.
 *
 * The first test walks every tool of the server – new tools are part of it without a change here – calls it via MCP,
 * takes the REST request the tool made and sends it again directly to the REST API with the same token: the status and
 * the reason (message, errors) must be the same. The other tests show the special rights one by one.
 */
class RestMcpParityTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    /** @var list<array{method: string, uri: string, content: string, status: int, body: string}> */
    private array $inner = [];

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->travelTo('2027-06-15 10:00');
        $person = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin', 'locale' => 'en', 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'alex@example.org');
        // The REST requests an MCP tool makes internally (App\Mcp\ApiTool marks them as MCP).
        Event::listen(RequestHandled::class, function (RequestHandled $handled) {
            if ($handled->request->attributes->get('kasmin_channel') === 'mcp') {
                $this->inner[] = ['method' => $handled->request->getMethod(), 'uri' => $handled->request->getRequestUri(), 'content' => (string) $handled->request->getContent(),
                    'status' => $handled->response->getStatusCode(), 'body' => (string) $handled->response->getContent()];
            }
        });
    }

    /** @param  list<string>  $scopes */
    private function token(array $scopes, bool $ai = true, ?bool $safety = null): string
    {
        return ApiToken::issue($this->admin, 'parity', $scopes, $ai, null, $safety)['plain'];
    }

    /** @return list<string> every scope but the given ones */
    private function allScopesBut(string ...$without): array
    {
        return array_values(array_diff(ApiToken::SCOPES, $without));
    }

    /**
     * The tools the token is offered, with their input schema.
     *
     * @return array<string, array<string, mixed>>
     */
    private function listed(string $token): array
    {
        $tools = [];
        $cursor = null;
        do {
            $page = $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
                ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => $cursor !== null ? ['cursor' => $cursor] : []])->assertOk();
            foreach ((array) $page->json('result.tools') as $tool) {
                $tools[(string) $tool['name']] = (array) ($tool['inputSchema'] ?? []);
            }
            $cursor = $page->json('result.nextCursor');
        } while (is_string($cursor) && $cursor !== '');

        return $tools;
    }

    /**
     * Arguments of the required fields of a schema, filled with simple values.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private function arguments(array $schema): array
    {
        $arguments = [];
        foreach ((array) ($schema['required'] ?? []) as $name) {
            $type = (string) data_get($schema, "properties.{$name}.type", 'string');
            $arguments[$name] = match ($type) {
                'integer', 'number' => 1,
                'boolean' => false,
                'array' => [],
                'object' => (object) [],
                default => '1',
            };
        }

        return $arguments;
    }

    /**
     * Calls a tool via MCP and the same request directly via REST, each in a transaction that is rolled back, and returns
     * both decisions: [status, reason] of the REST request the tool made, and of the direct REST request.
     *
     * @param  array<string, mixed>  $arguments
     * @return array{mcp: array{int, mixed}, rest: array{int, mixed}, tool_error: bool, inner: int}
     */
    private function decide(string $token, string $tool, array $arguments): array
    {
        $this->inner = [];
        DB::beginTransaction();
        try {
            $answer = $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
                ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $arguments]])->assertOk();
        } finally {
            DB::rollBack();
            $this->reset();
        }
        $this->assertCount(1, $this->inner, "{$tool} makes exactly one call of the REST API");
        $call = $this->innerCall();
        DB::beginTransaction();
        try {
            $rest = $this->call($call['method'], $call['uri'], [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$token, 'HTTP_ACCEPT' => 'application/json',
                'CONTENT_TYPE' => 'application/json'], $call['method'] === 'GET' ? null : $call['content']);
            $direct = [$rest->getStatusCode(), $this->reason((string) $rest->getContent(), $rest->getStatusCode())];
        } finally {
            DB::rollBack();
            $this->reset();
        }

        return ['mcp' => [$call['status'], $this->reason($call['body'], $call['status'])], 'rest' => $direct,
            'tool_error' => (bool) ($answer->json('result.isError') ?? $answer->json('error')), 'inner' => count($this->inner)];
    }

    /** @return array{method: string, uri: string, content: string, status: int, body: string} the REST request a tool made */
    private function innerCall(): array
    {
        return $this->inner[0];
    }

    /** Settings and caches that a rolled-back call may have filled. */
    private function reset(): void
    {
        Settings::flush();
        Cache::flush(); // also the rate limit of the token
    }

    /** The reason of a refusal (message and errors, without the trace of the debug mode); null for an answer that worked. */
    private function reason(string $body, int $status): mixed
    {
        if ($status < 400) {
            return null;
        }
        $json = json_decode($body, true);

        return is_array($json) ? array_intersect_key($json, array_flip(['message', 'errors', 'interface_only', 'receipt_files', 'iban_copies'])) : $body;
    }

    /**
     * Asserts that a tool decides alike via MCP and REST and returns the status.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function assertSameDecision(string $token, string $tool, array $arguments, ?int $expected = null): int
    {
        $decision = $this->decide($token, $tool, $arguments);
        $this->assertEquals($decision['mcp'], $decision['rest'], "{$tool}: REST and MCP decide alike");
        $this->assertSame($decision['mcp'][0] >= 400, $decision['tool_error'], "{$tool}: the tool answers with an error exactly when the REST API refuses");
        if ($expected !== null) {
            $this->assertSame($expected, $decision['mcp'][0], "{$tool}: ".json_encode($decision['mcp'][1]));
        }

        return $decision['mcp'][0];
    }

    /** @return list<class-string<ApiTool>> */
    private function tools(): array
    {
        /** @var list<class-string<ApiTool>> $tools */
        $tools = (new ReflectionClass(KasminServer::class))->getProperty('tools')->getDefaultValue();

        return $tools;
    }

    public function test_every_tool_decides_alike_via_rest_and_mcp(): void
    {
        $robin = Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Birch', 'locale' => 'en', 'birth_date' => '1990-01-01']);
        $variants = [
            // An assistant without the special rights, while the organisation allows non-confidential data only.
            'limited' => ['non_confidential', fn () => $this->token($this->allScopesBut('approvals:decide', 'finance:sepa'), true, false)],
            // An assistant with every right, while the organisation allows all data.
            'everything' => ['all', fn () => $this->token(ApiToken::SCOPES, true, true)],
        ];
        $names = [];
        foreach ($variants as $variant => [$ai, $make]) {
            Settings::set('ai_processing', $ai);
            $listed = $this->listed($make());
            $this->assertGreaterThan(150, count($listed), $variant);
            foreach ($listed as $tool => $schema) {
                $arguments = $this->arguments($schema);
                foreach (['person', 'id'] as $key) {
                    if (($arguments[$key] ?? null) === '1') {
                        $arguments[$key] = $robin->public_id; // a person that exists, so that more calls get past the lookup
                    }
                }
                $this->assertSameDecision($make(), $tool, $arguments);
                $names[$tool] = true;
            }
        }
        // Every tool of the server took part (the limited assistant does not see the ones of approvals:decide).
        $all = array_map(fn (string $class) => (string) (new ReflectionClass($class))->getAttributes(Name::class)[0]->newInstance()->value, $this->tools());
        $this->assertSame([], array_values(array_diff($all, array_keys($names))));
    }

    public function test_a_tool_whose_endpoint_always_needs_approvals_decide_is_offered_only_with_it(): void
    {
        // An endpoint that checks the special right first (releasing money, Q43/PA2; roles, locks for tokens of AI assistants):
        // its tool is not offered without approvals:decide, as approve_expense_claim (review after 0.43: write_off_deferrals).
        $routes = app('router')->getRoutes();
        $checked = [];
        foreach ($this->tools() as $class) {
            [$method, $uri] = $class::ENDPOINT;
            $route = collect($routes->getRoutes())->first(fn ($r) => $r->uri() === 'api/v1'.$uri && in_array($method, $r->methods(), true));
            $this->assertNotNull($route, $class.': '.$method.' '.$uri);
            [$controller, $action] = explode('@', (string) $route->getActionName()) + [1 => ''];
            $reflection = new \ReflectionMethod($controller, $action);
            $start = (int) $reflection->getStartLine();
            $lines = array_slice((array) file((string) $reflection->getFileName()), $start, (int) $reflection->getEndLine() - $start);
            // A check at the top level of the method (not inside a condition): eight spaces, as Pint formats it.
            $always = preg_grep('/^        ApiContext::(requireMoneyRelease|requireApprovalRightForAi)\(/', $lines) !== [];
            if ($always) {
                $alsoNeeds = (new ReflectionClass($class))->getProperty('alsoNeeds')->getDefaultValue();
                $this->assertContains('approvals:decide', $alsoNeeds, $class.' calls '.$controller.'::'.$action);
                $checked[] = $class;
            }
        }
        $this->assertGreaterThanOrEqual(5, count($checked));
    }

    public function test_a_tool_the_token_is_not_offered_is_refused_by_the_rest_api_as_well(): void
    {
        Settings::set('ai_processing', 'non_confidential');
        $limited = $this->token($this->allScopesBut('approvals:decide', 'finance:sepa'));
        $hidden = array_diff(array_keys($this->listed($this->token(ApiToken::SCOPES))), array_keys($this->listed($limited)));
        // The tools of the special right approvals:decide: deciding approvals, roles, locks, releasing money (Q43).
        $this->assertEqualsCanonicalizing(['decide_approval', 'assign_role', 'remove_role', 'assign_group_role', 'remove_group_role', 'lock_login', 'unlock_login',
            'approve_expense_claim', 'cancel_expense_claim_approval', 'cancel_cash_payout', 'pay_expense_claims', 'create_advance', 'mark_refund_done', 'pay_supplier_invoice', 'pay_supplier_invoices', 'write_off_deferrals'], array_values($hidden));
        $robin = Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Birch', 'locale' => 'en', 'birth_date' => '1990-01-01']);
        $claim = app(ExpenseClaims::class)->submit($robin, ['date' => '2027-06-01', 'amount_cents' => 1250, 'purpose' => 'Paper']);
        $rest = [
            ['POST', '/automation-runs/1/decision', ['decision' => 'approve']],
            ['POST', "/people/{$robin->public_id}/roles", ['role' => 'treasurer']],
            ['POST', "/people/{$robin->public_id}/login/lock", ['reason' => 'Mailbox taken over']],
            ['POST', "/expense-claims/{$claim->id}/approve", []],
            ['POST', "/expense-claims/{$claim->id}/cancel-approval", []],
            ['POST', "/expense-claims/{$claim->id}/cancel-cash-payout", []],
            ['POST', '/advances', ['person' => $robin->public_id, 'amount' => 50, 'account' => 'cash', 'date' => '2027-06-15']],
            ['POST', '/refunds/1/done', ['date' => '2027-06-15']],
            ['POST', '/expense-claims/pay', ['claims' => [$claim->id], 'account' => 'bank', 'date' => '2027-06-15']],
            ['POST', '/accounting/supplier-invoices/pay', ['invoices' => [1], 'account' => 'bank', 'date' => '2027-06-15']],
            ['POST', '/accounting/deferrals/1/write-off', ['reason' => 'Camp cancelled']],
        ];
        foreach ($rest as [$method, $path, $body]) {
            $this->withToken($limited)->json($method, '/api/v1'.$path, $body)->assertForbidden()->assertJsonPath('message', fn (string $m) => str_contains($m, 'approvals:decide'));
        }
    }

    public function test_no_decision_depends_on_the_way_and_tools_only_pass_the_call_on(): void
    {
        // The way (REST or MCP) only names the source in the audit log – in every file of the application (controllers,
        // middleware, models, support classes at any depth, the admin interface …). Only the context itself, the tool base
        // that marks its inner calls, and the MCP endpoint (a token without the AI switch cannot use it) know the way.
        $knowsTheWay = ['Support/Api/ApiContext.php', 'Mcp/ApiTool.php', 'Http/Middleware/AuthenticateApiToken.php'];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS));
        $scanned = 0;
        foreach ($files as $file) {
            $path = str_replace('\\', '/', (string) $file);
            if (! str_ends_with($path, '.php') || array_filter($knowsTheWay, fn (string $allowed) => str_ends_with($path, $allowed)) !== []) {
                continue;
            }
            $scanned++;
            foreach (file($path) ?: [] as $number => $line) {
                $where = substr($path, strlen(app_path()) + 1).':'.($number + 1);
                if (str_contains($line, 'viaMcp()')) {
                    $this->assertMatchesRegularExpression("/ApiContext::viaMcp\(\) \? 'mcp' : 'api'/", $line, $where.' decides by the way the request came in');
                }
                if (str_contains($line, 'kasmin_channel')) {
                    $this->fail($where.' reads the way the request came in');
                }
            }
        }
        $this->assertGreaterThan(500, $scanned);
        // A tool calls the REST API and checks nothing of its own (also no own list of who sees it).
        foreach ($this->tools() as $tool) {
            $source = (string) file_get_contents((string) (new ReflectionClass($tool))->getFileName());
            foreach (['ApiContext', 'Settings::', 'abort', 'Response::error', 'AuthorizationException', 'Auth::', 'shouldRegister', 'kasmin_channel', 'viaMcp'] as $check) {
                $this->assertStringNotContainsString($check, $source, "{$tool} checks something itself ({$check})");
            }
        }
    }

    public function test_approvals_roles_locks_and_ibans_need_approvals_decide_for_a_token_of_ai_assistants(): void
    {
        Settings::set('ai_processing', 'non_confidential');
        $robin = Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Birch', 'locale' => 'en', 'birth_date' => '1990-01-01']);
        $robin->contactPoints()->create(['type' => 'email', 'value' => 'robin@example.org']);
        $robin = self::loginAddress($robin->id, 'robin@example.org');
        Organisation::query()->create(['name' => 'Hillside Lodge', 'is_supplier' => true]);
        // A sign-up with the name of a team member and an IBAN: merging it must not give the team member that IBAN.
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Lee', 'locale' => 'en', 'birth_date' => '1990-01-01']);
        $copy = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Lee', 'locale' => 'en', 'birth_date' => '1990-01-01', 'payout_iban' => 'DE89370400440532013000']);
        $automation = Automation::query()->where('mode', '!=', 'automatic')->firstOrFail();
        $mode = $automation->mode === 'confirm' ? 'automatic' : 'confirm';
        $cases = [
            ['update_organisation', ['organisation' => 'Hillside Lodge', 'iban' => 'DE89370400440532013000']],
            ['create_organisation', ['name' => 'Rapid Coaches', 'is_supplier' => true, 'iban' => 'DE89370400440532013000']],
            ['create_expense_claim', ['person' => $robin->public_id, 'date' => '2027-06-01', 'amount' => 12.5, 'purpose' => 'Paper', 'iban' => 'DE89370400440532013000']],
            ['update_automation', ['automation' => $automation->id, 'mode' => $mode]],
            ['update_settings', ['expense_four_eyes' => true]],
            ['update_settings', ['mailing_approval_above' => 0]],
            ['merge_duplicates', ['keep' => $kim->public_id, 'duplicate' => $copy->public_id]],
        ];
        // Without approvals:decide: refused with the same status and reason on both ways.
        $without = $this->allScopesBut('approvals:decide');
        foreach ($cases as [$tool, $arguments]) {
            $this->assertSameDecision($this->token($without), $tool, $arguments, 403);
        }
        // With it: allowed on both ways (the four-eyes principle needs two approvers: 422 alike).
        foreach ($cases as [$tool, $arguments]) {
            $status = $this->assertSameDecision($this->token(ApiToken::SCOPES), $tool, $arguments);
            $this->assertNotSame(403, $status, $tool);
        }
        // A token without the switch for AI assistants keeps finance:write, roles:write … alone (REST only).
        $integration = $this->token($without, false);
        $this->withToken($integration)->patchJson('/api/v1/organisations/Hillside Lodge', ['iban' => 'DE89370400440532013000'])->assertOk();
        $this->withToken($integration)->postJson("/api/v1/people/{$robin->public_id}/roles", ['role' => 'treasurer'])->assertSuccessful();
        // Roles and locks: the tools are offered only with approvals:decide, and the REST API refuses the same token.
        $assistant = $this->token($without);
        $this->withToken($assistant)->deleteJson("/api/v1/people/{$robin->public_id}/roles/".$robin->roleAssignments()->value('id'))->assertForbidden()
            ->assertJsonPath('message', 'A token for AI assistants needs the scope approvals:decide to give or take roles.');
        $this->withToken($assistant)->postJson("/api/v1/people/{$robin->public_id}/login/lock", ['reason' => 'Mailbox taken over'])->assertForbidden()
            ->assertJsonPath('message', 'A token for AI assistants needs the scope approvals:decide to lock a login or lift the lock.');
        $this->assertSameDecision($this->token(ApiToken::SCOPES), 'lock_login', ['person' => $robin->public_id, 'reason' => 'Mailbox taken over'], 200);
    }

    public function test_the_reason_of_a_lock_and_webhooks_are_not_for_a_token_of_ai_assistants(): void
    {
        Settings::set('ai_processing', 'non_confidential');
        $robin = Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Birch', 'locale' => 'en', 'birth_date' => '1990-01-01']);
        $robin->contactPoints()->create(['type' => 'email', 'value' => 'robin@example.org']);
        $robin = self::loginAddress($robin->id, 'robin@example.org');
        app(LoginLock::class)->lock($robin, $this->admin, 'Somebody else read the mailbox');
        $assistant = $this->token(ApiToken::SCOPES);
        $this->assertSameDecision($assistant, 'get_login', ['person' => $robin->public_id], 200);
        $this->withToken($assistant)->getJson("/api/v1/people/{$robin->public_id}/login")->assertOk()->assertJsonPath('data.locked.reason', null);
        $this->withToken($this->token(ApiToken::SCOPES, false))->getJson("/api/v1/people/{$robin->public_id}/login")->assertOk()
            ->assertJsonPath('data.locked.reason', 'Somebody else read the mailbox');
        // Nor through the audit log, which keeps the reason of the lock and of the lock that was lifted.
        app(LoginLock::class)->unlock($robin, $this->admin, 'Mailbox secured');
        app(LoginLock::class)->lock($robin, $this->admin, 'Somebody else read the mailbox');
        $entries = fn (string $token) => collect((array) $this->withToken($token)->getJson('/api/v1/audit?action=login.')->assertOk()->json('data'))
            ->map(fn (array $e) => [$e['action'], $e['meta']['reason'] ?? $e['meta']['locked']['reason'] ?? null])->all();
        $this->assertEquals([['login.locked', null], ['login.unlocked', null], ['login.locked', null]], $entries($assistant));
        $this->assertSameDecision($assistant, 'read_audit_log', ['action' => 'login.'], 200);
        $this->assertStringNotContainsString('Somebody else', (string) $this->withToken($assistant)->getJson('/api/v1/audit')->getContent());
        $this->assertEquals([['login.locked', 'Somebody else read the mailbox'], ['login.unlocked', 'Somebody else read the mailbox'], ['login.locked', 'Somebody else read the mailbox']],
            $entries($this->token(ApiToken::SCOPES, false)));

        // Webhooks: no new address and no secret for a token of AI assistants, on REST as on MCP.
        $hook = Webhook::query()->create(['name' => 'crm', 'url' => 'https://hooks.example.org/kasmin', 'events' => ['person.created'], 'secret' => 'top-secret-value', 'active' => true]);
        $this->assertSameDecision($assistant, 'update_webhook', ['id' => $hook->id, 'url' => 'https://elsewhere.example.org/collect'], 403);
        $this->withToken($assistant)->postJson('/api/v1/webhooks', ['name' => 'x', 'url' => 'https://elsewhere.example.org/collect', 'events' => ['person.created']])->assertForbidden();
        $this->withToken($assistant)->postJson("/api/v1/webhooks/{$hook->id}/secret")->assertForbidden();
        $this->withToken($this->token(['settings:write'], false))->postJson("/api/v1/webhooks/{$hook->id}/secret")->assertOk();
    }

    public function test_health_and_safety_data_follow_the_switch_of_the_token_and_the_ai_setting(): void
    {
        $robin = Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Birch', 'locale' => 'en', 'birth_date' => '1990-01-01']);
        $scopes = ['people:read', 'people:write', 'health:read', 'health:write'];
        $cases = [
            // [AI setting, AI token, switch, expected]
            ['all', true, true, 200], ['all', true, false, 403], ['non_confidential', true, true, 403], ['non_confidential', false, true, 200], ['none', false, true, 200], ['none', false, false, 403],
        ];
        foreach ($cases as [$setting, $ai, $safety, $expected]) {
            Settings::set('ai_processing', $setting);
            $token = $this->token($scopes, $ai, $safety);
            $this->withToken($token)->getJson("/api/v1/people/{$robin->public_id}/emergency-contacts")->assertStatus($expected);
            if ($ai) {
                $this->assertSameDecision($token, 'get_emergency_contacts', ['person' => $robin->public_id], $expected);
            }
        }
        // Without health scopes the switch alone gives nothing; with them and without the switch nothing either.
        Settings::set('ai_processing', 'all');
        $this->withToken($this->token(['people:read'], false, true))->getJson("/api/v1/people/{$robin->public_id}/emergency-contacts")->assertForbidden();
        $this->withToken($this->token(['people:read'], false, true))->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.safety_data', true);
    }

    public function test_a_token_of_ai_assistants_follows_the_ai_setting_on_rest_as_well(): void
    {
        Settings::set('ai_processing', 'none');
        $assistant = $this->token(['people:read']);
        $this->withToken($assistant)->getJson('/api/v1/me')->assertForbidden()
            ->assertJsonPath('message', 'This token is for AI assistants, and AI processing is switched off in the settings.');
        $this->withToken($this->token(['people:read'], false))->getJson('/api/v1/me')->assertOk();
        Settings::set('ai_processing', 'non_confidential');
        $this->withToken($assistant)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.mcp', true);
    }

    public function test_sepa_files_need_their_own_scope_and_releasing_money_needs_approvals_decide(): void
    {
        Settings::set('ai_processing', 'non_confidential');
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Lee', 'locale' => 'en', 'birth_date' => '1990-01-01', 'payout_iban' => 'AT483200000012345864']);
        $claims = app(ExpenseClaims::class);
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        Settings::set('organisation_iban', 'DE89370400440532013000'); // the bank account of the SEPA file
        $claim = $claims->submit($kim, ['date' => '2027-06-01', 'amount_cents' => 1250, 'purpose' => 'Paper']);
        // Q43: approving needs approvals:decide for every token – also one without the switch for AI assistants.
        foreach ([false, true] as $ai) {
            $this->withToken($this->token(['finance:read', 'finance:write'], $ai))->postJson("/api/v1/expense-claims/{$claim->id}/approve")->assertForbidden()
                ->assertJsonPath('message', 'Releasing money needs the scope approvals:decide in addition to finance:write: approving an expense claim.');
        }
        $decider = $this->token(['finance:read', 'finance:write', 'approvals:decide']);
        $this->assertSameDecision($decider, 'approve_expense_claim', ['id' => $claim->id], 200);
        $claims->approve($claim, $this->admin);
        // Paying out from the bank: without finance:sepa only recorded, with it the answer has the file – alike on both ways.
        $pay = ['claims' => [$claim->id], 'account' => 'bank', 'date' => '2027-06-15'];
        $this->assertSameDecision($decider, 'pay_expense_claims', $pay, 200);
        $withFile = $this->token(['finance:read', 'finance:write', 'approvals:decide', 'finance:sepa']);
        $this->assertSameDecision($withFile, 'pay_expense_claims', $pay, 200);
        // way (0.41): sepa needs finance:sepa; without it and without way the payout counts as already transferred (a day up
        // to today); transferred and cash need no finance:sepa – alike on both ways.
        $this->assertSameDecision($decider, 'pay_expense_claims', [...$pay, 'way' => 'sepa'], 403);
        $this->assertSameDecision($decider, 'pay_expense_claims', [...$pay, 'date' => '2027-06-20'], 422);
        $this->assertSameDecision($withFile, 'pay_expense_claims', [...$pay, 'date' => '2027-06-20'], 200);
        $this->assertSameDecision($decider, 'pay_expense_claims', [...$pay, 'way' => 'transferred'], 200);
        $this->assertSameDecision($decider, 'pay_expense_claims', [...$pay, 'account' => 'cash', 'way' => 'cash'], 200);
        $this->inner = [];
        $answer = $this->withToken($withFile)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'pay_expense_claims', 'arguments' => $pay]])->assertOk();
        $this->assertStringContainsString('sepa_xml', (string) $answer->json('result.content.0.text'));
        $this->assertSame('paid', ExpenseClaim::query()->findOrFail($claim->id)->status);
    }

    public function test_use_accounting_also_with_finance_write(): void
    {
        // Q47: as treasurers in the admin interface, finance:write switches "Use accounting"; everything else needs settings:write.
        Settings::set('ai_processing', 'non_confidential');
        foreach ([false, true] as $ai) {
            $finance = $this->token(['finance:read', 'finance:write'], $ai);
            $this->withToken($finance)->patchJson('/api/v1/settings', ['use_accounting' => false])->assertOk()->assertJsonPath('data.use_accounting', '0');
            $this->withToken($finance)->patchJson('/api/v1/settings', ['use_accounting' => true])->assertOk()->assertJsonPath('data.use_accounting', '1');
            $this->withToken($finance)->patchJson('/api/v1/settings', ['use_accounting' => true, 'organisation_name' => 'Other'])->assertForbidden();
            $this->withToken($finance)->patchJson('/api/v1/settings', [])->assertForbidden();
            $this->withToken($finance)->getJson('/api/v1/settings')->assertForbidden();
            $this->withToken($this->token(['finance:read'], $ai))->patchJson('/api/v1/settings', ['use_accounting' => false])->assertForbidden();
        }
        $finance = $this->token(['finance:read', 'finance:write']);
        $this->assertArrayHasKey('update_settings', $this->listed($finance));
        $this->assertSameDecision($finance, 'update_settings', ['use_accounting' => false], 200);
        $this->assertSameDecision($finance, 'update_settings', ['organisation_name' => 'Other'], 403);
    }

    public function test_the_tools_of_0_42_decide_alike_and_booking_deposits_needs_approvals_decide(): void
    {
        // Q36 and PA2 (Felix): booking the deposits of a cancelled event into the result is a decision about money – like
        // releasing money it needs approvals:decide in addition to finance:write, for every token and on both ways; also
        // write_off_deferrals. Q38 and Q45 alike on both ways.
        Settings::set('ai_processing', 'non_confidential');
        Settings::set('use_cost_centers', '0');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $series = EventSeries::query()->create(['name' => 'Summer camps']);
        $other = EventSeries::query()->create(['name' => 'Weekend trips']);
        $camp = KasminEvent::query()->create(['title' => 'Summer camp 2028', 'starts_at' => '2028-07-17 10:00', 'ends_at' => '2028-07-24 16:00', 'event_series_id' => $series->id, 'status' => 'open']);
        $draft = app(Invoices::class)->single(Person::factory()->create(), [['description' => 'Deposit camp 2028', 'amount_cents' => 40000,
            'revenue_account_id' => Account::system('event_income')->id]]);
        $draft->update(['event_id' => $camp->id]);
        app(Invoices::class)->issue($draft);
        $deposits = ['event' => $camp->public_id, 'deposits_into_result' => ['all'], 'date' => '2027-06-15', 'reason' => 'Camp cancelled', 'confirm' => true];
        $writeOff = ['event' => $camp->public_id, 'date' => '2027-06-15', 'reason' => 'Camp cancelled'];

        $events = $this->token(['events:read', 'events:write']);
        $this->assertSameDecision($events, 'cancel_event', ['event' => $camp->public_id], 422); // feedback 02e: confirm is required
        $this->assertSameDecision($events, 'cancel_event', ['event' => $camp->public_id, 'dry_run' => true], 200);
        $this->assertSameDecision($events, 'cancel_event', ['event' => $camp->public_id, 'confirm' => true], 200);
        $this->assertSameDecision($events, 'cancel_event', $deposits, 403);
        $scopes = ['events:read', 'events:write', 'finance:read', 'finance:write'];
        foreach ([false, true] as $ai) {
            $finance = $this->token($scopes, $ai);
            if ($ai) {
                $this->assertSameDecision($finance, 'cancel_event', $deposits, 403);
                $this->assertArrayNotHasKey('write_off_deferrals', $this->listed($finance), 'not offered without approvals:decide');
            }
            $this->withToken($finance)->postJson("/api/v1/events/{$camp->public_id}/cancel", $deposits)->assertForbidden()
                ->assertJsonPath('message', 'Releasing money needs the scope approvals:decide in addition to finance:write: booking deposits into the result.');
            $this->withToken($finance)->postJson("/api/v1/accounting/deferrals/{$camp->public_id}/write-off", $writeOff)->assertForbidden();
            $this->reset();
        }
        $finance = $this->token($scopes);
        $this->assertSameDecision($finance, 'cancel_event', ['event' => $camp->public_id, 'confirm' => true], 200);
        $decider = $this->token([...$scopes, 'approvals:decide']);
        $this->assertSameDecision($decider, 'cancel_event', $deposits, 200);
        $this->assertSameDecision($decider, 'cancel_event', [...$deposits, 'reason' => ''], 422);
        $this->assertSameDecision($decider, 'write_off_deferrals', $writeOff, 201);
        $this->assertSame(0, JournalEntry::query()->where('kind', 'deferral_manual')->count(), 'every call above was rolled back or refused');

        $this->assertSameDecision($events, 'preview_event_series_deletion', ['series' => $series->id, 'into' => $other->id], 200);
        $this->assertSameDecision($events, 'delete_event_series', ['series' => $series->id, 'into' => $series->id], 422);
        $this->assertSameDecision($events, 'delete_event_series', ['series' => $series->id, 'into' => $other->id], 200);

        // N5: a switch of the accounting settings – settings:write or finance:write; with neither the tool is not offered and REST refuses as well.
        $this->assertArrayHasKey('switch_on_cost_centers', $this->listed($finance));
        $reader = $this->token(['finance:read']);
        $this->assertArrayNotHasKey('switch_on_cost_centers', $this->listed($reader));
        $this->withToken($reader)->postJson('/api/v1/accounting/cost-centers/switch-on')->assertForbidden();
        $settings = $this->token(['settings:write']);
        $this->assertSameDecision($settings, 'cost_centers_switch_on_preview', ['create' => [$series->id]], 200);
        $this->assertSameDecision($settings, 'switch_on_cost_centers', ['create' => [$series->id, $other->id]], 200);
        Settings::set('use_cost_centers', '1');
        $this->assertSameDecision($settings, 'switch_on_cost_centers', [], 409);
    }

    public function test_more_ways_of_money_need_approvals_decide_on_both_ways(): void
    {
        // PA2 (package 08): handing out an advance, writing off its rest, marking a refund as done and booking an outgoing line
        // as a refund or as money paid too much need approvals:decide in addition to finance:write – for every token, alike via
        // REST and MCP. Recording a return and settling without a write-off stay finance:write.
        Settings::set('ai_processing', 'non_confidential');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $sam = Person::factory()->create(['first_name' => 'Sam', 'last_name' => 'Example', 'locale' => 'en', 'birth_date' => '1990-01-01']);
        $advance = ['person' => $sam->public_id, 'amount' => 30, 'account' => 'cash', 'date' => '2027-06-15'];
        foreach ([false, true] as $ai) {
            $finance = $this->token(['finance:read', 'finance:write'], $ai);
            $this->withToken($finance)->postJson('/api/v1/advances', $advance)->assertForbidden()
                ->assertJsonPath('message', 'Releasing money needs the scope approvals:decide in addition to finance:write: handing out an advance.');
            $this->withToken($finance)->postJson('/api/v1/refunds/1/done', ['date' => '2027-06-15'])->assertForbidden();
            foreach (['refund', 'overpaid'] as $kind) {
                $this->withToken($finance)->postJson('/api/v1/accounting/outgoing-payments/1/book', ['kind' => $kind, 'refund' => 1, 'person' => $sam->public_id])->assertForbidden();
            }
            $this->reset();
        }
        $finance = $this->token(['finance:read', 'finance:write']);
        $listed = $this->listed($finance);
        $this->assertArrayNotHasKey('create_advance', $listed, 'not offered without approvals:decide');
        $this->assertArrayNotHasKey('mark_refund_done', $listed);
        $this->assertArrayHasKey('settle_advance', $listed, 'settling without a write-off needs finance:write only');

        $decider = $this->token(['finance:read', 'finance:write', 'approvals:decide']);
        $this->assertSameDecision($decider, 'create_advance', $advance, 201);
        $id = $this->withToken($decider)->postJson('/api/v1/advances', $advance)->assertCreated()->json('data.id');
        $this->assertIsInt($id);
        $writeOff = ['id' => $id, 'returned' => 10, 'account' => 'cash', 'date' => '2027-06-20', 'write_off_reason' => 'Receipt lost'];
        $this->assertSameDecision($finance, 'settle_advance', $writeOff, 403);
        $this->assertSameDecision($finance, 'settle_advance', ['id' => $id, 'returned' => 30, 'account' => 'cash', 'date' => '2027-06-20'], 200);
        $this->assertSameDecision($decider, 'settle_advance', $writeOff, 200);
        $this->assertSameDecision($finance, 'book_outgoing_payment', ['line' => 1, 'kind' => 'overpaid', 'person' => $sam->public_id], 403);
        $this->assertSameDecision($decider, 'book_outgoing_payment', ['line' => 1, 'kind' => 'overpaid', 'person' => $sam->public_id], 404);
    }

    public function test_settings_that_delete_something_are_interface_only(): void
    {
        // Q42: the retention periods (and the other settings of the list) are read only for REST and MCP.
        Settings::set('ai_processing', 'non_confidential');
        $token = $this->token(['settings:write']);
        foreach (['retention_receipt_years' => 2, 'retention_iban_days' => 0] as $key => $value) {
            $this->assertSameDecision($token, 'update_settings', [$key => $value], 422);
            $this->withToken($token)->patchJson('/api/v1/settings', [$key => $value])->assertStatus(422)->assertJsonPath('interface_only', [$key])
                ->assertJsonPath('message', "These settings are changed only in the admin interface: {$key}.");
        }
        // 02g: the reverse proxy decides which addresses the limits and the audit log see.
        $this->assertSameDecision($token, 'update_settings', ['proxy_type' => 'cloudflare'], 422);
        foreach (['ai_processing' => 'all', 'organisation_iban' => 'AT483200000012345864', 'retention_audit_years' => 1, 'backup_keep' => 1,
            'proxy_enabled' => true, 'proxy_type' => 'nginx', 'proxy_addresses' => '0.0.0.0/0'] as $key => $value) {
            $this->withToken($token)->patchJson('/api/v1/settings', [$key => $value])->assertStatus(422)->assertJsonPath('interface_only', [$key]);
        }
        $this->withToken($token)->getJson('/api/v1/settings')->assertOk()->assertJsonPath('data.retention_receipt_years', 7)->assertJsonPath('data.retention_iban_days', 60);
        $this->assertSame([null, '0'], [DB::table('system_meta')->where('key', 'retention_receipt_years')->value('value'), Settings::get('expense_four_eyes')]);
        $this->assertSame(0, DB::table('system_meta')->whereIn('key', ['proxy_enabled', 'proxy_type', 'proxy_addresses'])->count());
    }

    public function test_the_migration_keeps_what_existing_tokens_could_do(): void
    {
        $make = (fn (array $scopes, bool $ai): int => ApiToken::issue($this->admin, 'old', array_values($scopes), $ai)['token']->id);
        $restHealth = $make(['people:read', 'health:read', 'finance:write'], false);
        $aiHealth = $make(['people:read', 'health:read', 'finance:write'], true);
        $plain = $make(['people:read'], false);
        $robin = Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Birch', 'locale' => 'en', 'birth_date' => '1990-01-01']);
        foreach (['non_confidential', 'all'] as $setting) {
            Schema::table('api_tokens', fn (Blueprint $table) => $table->dropColumn('safety_data'));
            foreach ([$restHealth, $aiHealth] as $id) {
                DB::table('api_tokens')->where('id', $id)->update(['scopes' => json_encode(['people:read', 'health:read', 'finance:write'])]);
            }
            DB::table('system_meta')->updateOrInsert(['key' => 'ai_processing'], ['value' => $setting]);
            (require database_path('migrations/2027_08_10_000100_token_rights_for_api_parity.php'))->up();
            (require database_path('migrations/2027_08_10_000100_token_rights_for_api_parity.php'))->up(); // runs once
            $tokens = ApiToken::query()->whereIn('id', [$restHealth, $aiHealth, $plain])->get()->keyBy('id')->all();
            // A token without the switch for AI assistants keeps health data and SEPA files (as before via REST).
            $this->assertTrue($tokens[$restHealth]->safety_data);
            $this->assertEquals(['people:read', 'health:read', 'finance:write', 'finance:sepa'], $tokens[$restHealth]->scopes);
            // A token for AI assistants keeps what it could do via MCP: health data while the setting is "All data" – also when
            // it is changed to "All data" only after the update –, never SEPA files.
            $this->assertTrue($tokens[$aiHealth]->safety_data, $setting);
            $this->assertEquals(['people:read', 'health:read', 'finance:write'], $tokens[$aiHealth]->scopes);
            $this->assertEquals([false, ['people:read']], [$tokens[$plain]->safety_data, $tokens[$plain]->scopes]);
        }
        // The AI token with health:read reads health and safety data exactly while the setting is "All data".
        DB::table('api_tokens')->where('id', $aiHealth)->update(['token_hash' => hash('sha256', 'kas_old-assistant')]);
        foreach (['non_confidential' => 403, 'all' => 200] as $setting => $status) {
            Settings::set('ai_processing', $setting);
            $this->withToken('kas_old-assistant')->getJson("/api/v1/people/{$robin->public_id}/emergency-contacts")->assertStatus($status);
        }
    }
}

<?php

namespace Tests\Feature\Auth;

use App\Filament\Resources\People\Pages\EditPerson;
use App\Filament\Resources\People\Pages\ViewPerson;
use App\Mail\LoginLinkMail;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\ContactPoint;
use App\Models\Group;
use App\Models\GroupRoleAssignment;
use App\Models\LoginToken;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Models\Role;
use App\Support\Api\ApiContext;
use App\Support\Auth\LoginLinks;
use App\Support\Auth\LoginLock;
use App\Support\Auth\Logins;
use App\Support\Auth\Permissions;
use App\Support\Auth\PersonGuard;
use App\Support\Auth\PersonProvider;
use App\Support\Automations\Approvals;
use App\Support\Events\PublicForms;
use App\Support\Install\Defaults;
use App\Support\Mail\Composer;
use App\Support\Mail\MailLinks;
use App\Support\People\Children;
use App\Support\People\Duplicates;
use App\Support\People\Guardians;
use App\Support\People\Guardianships;
use App\Support\People\Overview;
use App\Support\Privacy\DataExport;
use App\Support\Privacy\Privacy;
use App\Support\Settings;
use Filament\Actions\Action;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * The person is the login (0.34, R26/V17): who may log in, the confirmation of the address, one person per address, the
 * emergency lock of administrators and the early login of a child. Security-critical: the guard, the provider, the
 * links, the tokens and the sessions.
 */
class PersonLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
    }

    private function person(string $first, ?string $email = null, ?string $born = '1990-01-01', bool $confirmed = true): Person
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Example', 'birth_date' => $born]);

        return $email !== null ? self::loginAddress($person, $email, $confirmed, young: false) : $person;
    }

    private function admin(string $first = 'Ada', ?string $email = null): Person
    {
        $person = $this->person($first, $email ?? strtolower($first).'@example.org');
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);

        return $person;
    }

    private function role(Person $person, string $role): Person
    {
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return $person;
    }

    /** Requests a login mail and returns the code and the link of it (null: no mail). */
    private function loginMail(string $email): ?LoginLinkMail
    {
        if (Auth::check()) {
            Auth::logout();
        }
        Mail::fake();
        $this->post('/login', ['email' => $email])->assertRedirect('/login/code');
        $sent = null;
        Mail::assertSent(LoginLinkMail::class, function (LoginLinkMail $mail) use (&$sent) {
            $sent = $mail;

            return true;
        });

        return $sent;
    }

    private function freshRequest(): void
    {
        Auth::forgetGuards(); // the next request finds the person again (the provider), as a new request would
    }

    public function test_every_person_with_a_login_address_may_log_in_and_nobody_else(): void
    {
        $robin = $this->person('Robin', 'robin@example.org');
        $this->assertTrue($robin->mayLogIn());
        $this->assertSame('robin@example.org', $robin->loginEmail());

        // An address without the purpose "login" (e.g. only for invoices) is no login.
        $sam = $this->person('Sam');
        $sam->contactPoints()->create(['type' => 'email', 'value' => 'sam@example.org', 'purposes' => ['invoices']]);
        $this->assertFalse($sam->mayLogIn());
        $this->assertSame('no_address', Logins::refusal($sam));
        Mail::fake();
        $this->post('/login', ['email' => 'sam@example.org'])->assertRedirect('/login/code');
        Mail::assertNothingSent();

        $mail = $this->loginMail('Robin@Example.org');
        $this->assertNotNull($mail);
        $this->post('/login/code', ['email' => 'robin@example.org', 'code' => $mail->code])->assertRedirect('/portal');
        $this->assertAuthenticatedAs($robin);
        $this->assertNotNull($robin->refresh()->last_login_at);
        $this->assertDatabaseHas('audit_events', ['action' => 'login.succeeded', 'actor_type' => 'person', 'actor_id' => $robin->id]);
        $this->assertFalse(AuditEvent::query()->where('action', 'Person.updated')->where('subject_id', $robin->id)->exists(), 'the login is no change of the person');
    }

    public function test_the_rule_of_the_guard_and_the_explanation_agree(): void
    {
        Settings::set('min_login_age', '14');
        $people = [
            'adult' => $this->person('Adult', 'adult@example.org'),
            'no_address' => $this->person('None'),
            'child' => $this->person('Child', 'child@example.org', now()->subYears(10)->toDateString()),
            'young_allowed' => $this->person('Young', 'young@example.org', now()->subYears(9)->toDateString()),
            'fourteen' => $this->person('Fourteen', 'fourteen@example.org', now()->subYears(14)->toDateString()),
            'unknown_age' => $this->person('Unknown', 'unknown@example.org', null),
            'locked' => $this->person('Locked', 'locked@example.org'),
            'anonymised' => $this->person('Gone', 'gone@example.org'),
        ];
        $people['young_allowed']->forceFill(['early_login_allowed_at' => now()])->save();
        $people['locked']->forceFill(['login_locked_at' => now(), 'login_locked_reason' => 'test'])->save();
        $people['anonymised']->forceFill(['anonymised_at' => now()])->save();
        $expected = ['adult' => null, 'no_address' => 'no_address', 'child' => 'too_young', 'young_allowed' => null, 'fourteen' => null, 'unknown_age' => null, 'locked' => 'locked', 'anonymised' => 'anonymised'];
        $allowed = Person::query()->mayLogIn()->pluck('id')->all();
        foreach ($people as $key => $person) {
            $person->refresh();
            $this->assertSame($expected[$key], Logins::refusal($person), $key);
            $this->assertSame($expected[$key] === null, in_array($person->id, $allowed, true), $key.' (scope)');
            $this->assertSame($expected[$key] === null, $person->mayLogIn(), $key.' (mayLogIn)');
        }

        // Without children and legal guardians (V6), there is no minimum age.
        Children::set(false, 'test');
        $this->assertTrue($people['child']->mayLogIn());
    }

    public function test_the_first_login_with_a_code_confirms_an_address_the_administration_entered(): void
    {
        $kim = $this->person('Kim', 'kim@example.org', confirmed: false);
        $point = $kim->contactPoints()->sole();
        $this->assertNull($point->getAttribute('verified_at'));
        $this->assertTrue($kim->mayLogIn(), 'the code goes only to that address, so it may be asked for');

        // A link in another mail (invoice, newsletter) can be forwarded: it confirms nothing.
        $link = app(LoginLinks::class)->issue($kim, 'mail_link', 'limited');
        $this->post('/login/link/'.$link['token'])->assertRedirect();
        $this->assertNull($point->refresh()->getAttribute('verified_at'));
        $this->post('/logout');

        $mail = $this->loginMail('kim@example.org');
        $this->assertNotNull($mail);
        $this->post('/login/code', ['email' => 'kim@example.org', 'code' => $mail->code])->assertRedirect('/portal');
        $this->assertNotNull($point->refresh()->getAttribute('verified_at'));
        $this->assertDatabaseHas('audit_events', ['action' => 'address.confirmed_by_login', 'subject_id' => $kim->id]);
    }

    public function test_an_address_is_the_login_of_one_person_only(): void
    {
        $this->person('Robin', 'robin@example.org');
        $sam = $this->person('Sam');
        try {
            $sam->contactPoints()->create(['type' => 'email', 'value' => 'Robin@Example.org', 'purposes' => ['login', 'information']]);
            $this->fail('a second login with the address');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Another person already logs in with robin@example.org', $e->getMessage());
        }
        // As information address it is fine (families share addresses).
        $sam->contactPoints()->create(['type' => 'email', 'value' => 'robin@example.org', 'purposes' => ['information']]);
        $this->assertSame(['information'], Logins::purposesFor('robin@example.org', $sam->id, ['information']));
        $this->assertSame(['information', 'invoices'], Logins::purposesFor('robin@example.org', $sam->id, ['login', 'information', 'invoices']));
        $this->assertSame('Robin', Logins::find('robin@example.org')?->first_name);
        $point = $sam->contactPoints()->sole();
        $this->expectException(ValidationException::class);
        $point->forceFill(['purposes' => ['information', 'login']])->save();
    }

    public function test_sessions_and_remembered_devices_of_the_versions_before_are_not_a_login(): void
    {
        $robin = $this->person('Robin', 'robin@example.org');
        // Up to 0.33 the session held the number of an account (users.id) under the name of Laravel's guard.
        $this->withSession(['login_web_'.sha1(SessionGuard::class) => $robin->id])->get('/portal')->assertRedirect('/login');
        $this->assertGuest();
        $guard = Auth::guard();
        $this->assertInstanceOf(PersonGuard::class, $guard);
        $this->assertNotSame('login_web_'.sha1(SessionGuard::class), $guard->getName());
        $this->assertNotSame('remember_web_'.sha1(SessionGuard::class), $guard->getRecallerName());
    }

    public function test_the_provider_finds_only_people_who_may_log_in(): void
    {
        $robin = $this->person('Robin', 'robin@example.org');
        $robin->forceFill(['remember_token' => 'remember-me'])->saveQuietly();
        $provider = Auth::createUserProvider('people');
        $this->assertInstanceOf(PersonProvider::class, $provider);
        $this->assertTrue($provider->retrieveById($robin->id)?->is($robin));
        $this->assertTrue($provider->retrieveByToken($robin->id, 'remember-me')?->is($robin));
        $this->assertNull($provider->retrieveByToken($robin->id, 'wrong'));
        $this->assertNull($provider->retrieveByToken($robin->id, ''));
        $this->assertFalse($provider->validateCredentials($robin, ['password' => '']), 'no passwords, no credentials');
        $this->assertNull($provider->retrieveById('1 or 1=1'));

        $robin->forceFill(['login_locked_at' => now()])->save();
        $this->assertNull($provider->retrieveById($robin->id));
        $this->assertNull($provider->retrieveByToken($robin->id, 'remember-me'));
    }

    public function test_only_administrators_see_and_use_the_emergency_lock(): void
    {
        $ada = $this->admin();
        $board = $this->role($this->person('Bo', 'bo@example.org'), 'board');
        $robin = $this->person('Robin', 'robin@example.org');

        Livewire::actingAs($board)->test(ViewPerson::class, ['record' => $robin->id])->assertActionHidden('lock_login')->assertActionVisible('login_link');
        try {
            app(LoginLock::class)->lock($robin, $board, 'no');
            $this->fail('the board locked a login');
        } catch (AuthorizationException) {
            $this->assertNull($robin->refresh()->login_locked_at);
        }

        Livewire::actingAs($ada)->test(ViewPerson::class, ['record' => $ada->id])->assertActionHidden('lock_login'); // not the own login
        Livewire::actingAs($ada)->test(ViewPerson::class, ['record' => $robin->id])->assertActionVisible('lock_login')
            ->callAction('lock_login', data: ['reason' => ''])->assertHasActionErrors(['reason' => 'required']);
        Livewire::actingAs($ada)->test(ViewPerson::class, ['record' => $robin->id])
            ->callAction('lock_login', data: ['reason' => 'Mailbox taken over'])->assertHasNoActionErrors()->assertNotified();
        $robin->refresh();
        $this->assertNotNull($robin->login_locked_at);
        $this->assertSame('Mailbox taken over', $robin->login_locked_reason);
        $this->assertSame($ada->id, $robin->login_locked_by_id);
        $this->assertSame('locked', Logins::refusal($robin));
        $audit = AuditEvent::query()->where('action', 'login.locked')->sole();
        $this->assertSame('Mailbox taken over', $audit->meta['reason'] ?? null);
        $this->assertSame($ada->id, $audit->getAttribute('actor_id'));

        // The board sees that the login is locked, not why.
        $login = Overview::login($robin, $board);
        $this->assertSame('locked', $login['refusal']);
        $this->assertNull($login['locked']['reason'] ?? null);

        Livewire::actingAs($board)->test(ViewPerson::class, ['record' => $robin->id])->assertActionHidden('unlock_login');
        Livewire::actingAs($ada)->test(ViewPerson::class, ['record' => $robin->id])->assertActionHidden('lock_login')
            ->callAction('unlock_login', data: ['note' => 'New mailbox'])->assertHasNoActionErrors();
        $this->assertNull($robin->refresh()->login_locked_at);
        $this->assertTrue($robin->mayLogIn());
        $this->assertSame('New mailbox', AuditEvent::query()->where('action', 'login.unlocked')->sole()->meta['note'] ?? null);
    }

    public function test_a_lock_ends_everything_at_once(): void
    {
        config(['session.driver' => 'database']);
        $ada = $this->admin();
        $robin = $this->admin('Robin'); // also an administrator: its API token goes too
        $robin->forceFill(['remember_token' => 'remember-me'])->saveQuietly();
        $other = $this->person('Sam', 'sam@example.org');
        foreach ([[$robin, 'phone'], [$robin, 'laptop'], [$other, 'other']] as [$who, $id]) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $who->id, 'payload' => '', 'last_activity' => now()->timestamp]);
        }
        $links = app(LoginLinks::class);
        $links->issue($robin);
        $links->issue($robin, 'mail_link', 'limited');
        $links->issue($other);
        $token = ApiToken::issue($robin, 'sync', ['people:read']);
        $this->withToken($token['plain'])->getJson('/api/v1/me')->assertOk();
        DB::table('email_changes')->insert(['person_id' => $robin->id, 'token_hash' => str_repeat('a', 64), 'email' => encrypt('evil@example.org'), 'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now()]);

        app(LoginLock::class)->lock($robin, $ada, 'Token leaked');

        $this->assertSame(['other'], DB::table('sessions')->pluck('id')->all());
        $this->assertNotSame('remember-me', $robin->refresh()->getRememberToken());
        $this->assertSame(0, LoginToken::query()->where('person_id', $robin->id)->count());
        $this->assertSame(1, LoginToken::query()->where('person_id', $other->id)->count());
        $this->assertNotNull($token['token']->refresh()->revoked_at);
        $this->assertSame(0, DB::table('email_changes')->where('person_id', $robin->id)->count(), 'a pending change of the address cannot be confirmed');
        $this->app['auth']->forgetGuards();
        $this->withToken($token['plain'])->getJson('/api/v1/me')->assertUnauthorized();
        $this->assertEquals(['sessions' => 2, 'links' => 2, 'approval_links' => 0, 'api_tokens' => 1], array_intersect_key(AuditEvent::query()->where('action', 'login.locked')->sole()->meta ?? [], array_flip(['sessions', 'links', 'approval_links', 'api_tokens'])));

        // No new login mail, no link in mails: the person is not told anything different (no enumeration).
        Mail::fake();
        $this->post('/login', ['email' => 'robin@example.org'])->assertRedirect('/login/code')->assertSessionHas('status');
        Mail::assertNothingSent();
        $mail = app(Composer::class)->queueRaw('robin@example.org', 'Robin', 'Invoice', '<p><a href="'.MailLinks::placeholder().'">Portal</a></p>', 'en', 'invoice', $robin->id);
        $this->assertStringNotContainsString('/login/link/', str_replace(MailLinks::placeholder(), '', MailLinks::resolve($mail)['html']));
        $this->assertStringContainsString(route('login'), MailLinks::resolve($mail)['html']);
    }

    public function test_a_logged_in_person_is_logged_out_at_the_next_request_after_the_lock(): void
    {
        $ada = $this->admin();
        $robin = $this->person('Robin', 'robin@example.org');
        $mail = $this->loginMail('robin@example.org');
        $this->assertNotNull($mail);
        $this->post('/login/code', ['email' => 'robin@example.org', 'code' => $mail->code])->assertRedirect('/portal');
        $this->freshRequest();
        $this->get('/portal')->assertOk();

        app(LoginLock::class)->lock($robin, $ada, 'Misuse');
        $this->freshRequest();
        $this->get('/portal')->assertRedirect('/login');
        $this->assertGuest();

        // A link of an older login mail does not log in either.
        $old = app(LoginLinks::class)->issue($robin->refresh());
        $this->post('/login/link/'.$old['token'])->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_administrators_cannot_lock_themselves_and_the_last_one_stays(): void
    {
        $ada = $this->admin();
        $bea = $this->admin('Bea');
        try {
            app(LoginLock::class)->lock($ada, $ada, 'self');
            $this->fail('locked the own login');
        } catch (AuthorizationException $e) {
            $this->assertSame('You cannot lock your own login.', $e->getMessage());
        }
        try {
            app(LoginLock::class)->lock($ada, $bea, '   ');
            $this->fail('locked without a reason');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }
        // Bea locks Ada: Bea stays as an administrator who can log in.
        app(LoginLock::class)->lock($ada, $bea, 'Mailbox taken over');
        $this->assertSame([$bea->id], Permissions::administrators(), 'a locked administrator does not count');
        // Ada cannot act while she is locked; Bea is now the last one: nobody can lock her.
        try {
            app(LoginLock::class)->lock($bea, $ada->refresh(), 'revenge');
            $this->fail('a locked administrator locked somebody');
        } catch (AuthorizationException $e) {
            $this->assertSame(__('roles.only_administrators'), $e->getMessage());
        }
        $this->assertNull($bea->refresh()->login_locked_at);
        // The check itself, whoever asks: the last administrator who can log in stays.
        $this->assertTrue(LoginLock::leavesNoAdministrator($bea));
        $this->assertFalse(LoginLock::leavesNoAdministrator($ada), 'Ada is no longer counted');
        app(LoginLock::class)->unlock($ada, $bea, 'back');
        $this->assertEqualsCanonicalizing([$ada->id, $bea->id], Permissions::administrators());
    }

    public function test_the_lock_over_rest_needs_the_scope_and_via_mcp_also_approvals(): void
    {
        $ada = $this->admin();
        $robin = $this->person('Robin', 'robin@example.org');
        $read = ApiToken::issue($ada, 'read', ['people:read'])['plain'];
        $write = ApiToken::issue($ada, 'lock', ['people:read', 'logins:write'])['plain'];

        $this->withToken($read)->getJson("/api/v1/people/{$robin->public_id}/login")->assertOk()
            ->assertJsonPath('data.may_log_in', true)->assertJsonPath('data.addresses.0.address', 'robin@example.org')->assertJsonPath('data.addresses.0.confirmed', true)
            ->assertJsonPath('data.locked', null);
        $this->withToken($read)->postJson("/api/v1/people/{$robin->public_id}/login/lock", ['reason' => 'x'])->assertForbidden();
        $this->withToken($write)->postJson("/api/v1/people/{$robin->public_id}/login/lock", [])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->withToken($write)->postJson("/api/v1/people/{$ada->public_id}/login/lock", ['reason' => 'self'])->assertForbidden();
        $this->withToken($write)->postJson("/api/v1/people/{$robin->public_id}/login/lock", ['reason' => 'Phishing'])->assertOk()
            ->assertJsonPath('data.may_log_in', false)->assertJsonPath('data.refusal', 'locked')->assertJsonPath('data.locked.reason', 'Phishing')->assertJsonPath('data.locked.by', 'Ada Example');
        $this->withToken($write)->postJson("/api/v1/people/{$robin->public_id}/login/lock", ['reason' => 'again'])->assertUnprocessable();
        $this->assertSame('api', AuditEvent::query()->where('action', 'login.locked')->sole()->getAttribute('actor_type'));
        $this->withToken($write)->postJson("/api/v1/people/{$robin->public_id}/login/unlock", ['note' => 'ok'])->assertOk()->assertJsonPath('data.may_log_in', true);
        $this->withToken($write)->postJson("/api/v1/people/{$robin->public_id}/login/unlock")->assertUnprocessable();

        // MCP: lock and unlock need logins:write and approvals:decide; reading the login people:read.
        Settings::set('ai_processing', 'non_confidential');
        $mcp = fn (array $scopes) => ApiToken::issue($ada, 'assistant', array_values(array_map('strval', $scopes)), true)['plain'];
        $call = function (string $token, string $tool, array $arguments) {
            $this->app['auth']->forgetGuards();

            return $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
                ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $arguments]]);
        };
        $this->assertStringContainsString('"may_log_in":true', (string) $call($mcp(['people:read']), 'get_login', ['person' => $robin->public_id])->json('result.content.0.text'));
        $this->assertStringContainsString('Tool [lock_login] not found', (string) $call($mcp(['logins:write']), 'lock_login', ['person' => $robin->public_id, 'reason' => 'x'])->getContent());
        $this->assertNull($robin->refresh()->login_locked_at, 'without approvals:decide the tool is not there');
        $call($mcp(['logins:write', 'approvals:decide']), 'lock_login', ['person' => $robin->public_id, 'reason' => 'Asked by the human']);
        $this->assertNotNull($robin->refresh()->login_locked_at);
        $this->assertSame('mcp', AuditEvent::query()->where('action', 'login.locked')->latest('id')->firstOrFail()->getAttribute('actor_type'));
        $call($mcp(['logins:write', 'approvals:decide']), 'unlock_login', ['person' => $robin->public_id]);
        $this->assertNull($robin->refresh()->login_locked_at);
    }

    public function test_api_tokens_need_an_administrator_who_may_log_in(): void
    {
        $ada = $this->admin();
        $token = ApiToken::issue($ada, 'sync', ['people:read']);
        $this->withToken($token['plain'])->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.person.id', $ada->public_id)->assertJsonPath('data.person.name', 'Ada Example');
        // Without a login address the token stops (the lock revokes it anyway).
        $ada->contactPoints()->update(['purposes' => json_encode(['information'])]);
        $this->app['auth']->forgetGuards();
        $this->withToken($token['plain'])->getJson('/api/v1/me')->assertUnauthorized();
        $this->assertNull($token['token']->refresh()->revoked_at);
    }

    public function test_a_child_logs_in_from_the_minimum_age_or_with_the_permission_of_the_administration(): void
    {
        Settings::set('min_login_age', '14');
        $board = $this->role($this->person('Bo', 'bo@example.org'), 'board');
        $leader = $this->role($this->person('Lee', 'lee@example.org'), 'treasurer'); // sees people, does not change them
        $kim = $this->person('Kim', 'kim@example.org', now()->subYears(11)->toDateString());
        $this->assertSame('too_young', Logins::refusal($kim));
        Mail::fake();
        $this->post('/login', ['email' => 'kim@example.org']);
        Mail::assertNothingSent();

        Livewire::actingAs($leader)->test(ViewPerson::class, ['record' => $kim->id])->assertActionHidden('early_login');
        try {
            Logins::allowEarly($kim, $leader);
            $this->fail('a camp leader allowed it');
        } catch (AuthorizationException) {
        }
        Livewire::actingAs($board)->test(ViewPerson::class, ['record' => $kim->id])->assertActionVisible('early_login')
            ->assertActionExists('early_login', fn (Action $action) => str_contains(strip_tags((string) json_encode($action->getModalDescription())), 'This differs from the global setting'))
            ->callAction('early_login')->assertHasNoActionErrors();
        $this->assertTrue($kim->refresh()->mayLogIn());
        $this->assertDatabaseHas('audit_events', ['action' => 'login.early_allowed', 'subject_id' => $kim->id]);
        $this->assertNotNull($this->loginMail('kim@example.org'));

        $admin = $this->admin();
        $token = ApiToken::issue($admin, 'people', ['people:read', 'people:write'])['plain'];
        $this->withToken($token)->postJson("/api/v1/people/{$kim->public_id}/login/early", ['allowed' => false])->assertOk()->assertJsonPath('data.refusal', 'too_young');
        $this->assertFalse($kim->refresh()->mayLogIn());
        $this->withToken($token)->postJson("/api/v1/people/{$kim->public_id}/login/early", ['allowed' => true])->assertOk()->assertJsonPath('data.may_log_in', true);
        $adult = $this->person('Adult', 'adult@example.org');
        $this->withToken($token)->postJson("/api/v1/people/{$adult->public_id}/login/early", ['allowed' => true])->assertUnprocessable();
        $read = ApiToken::issue($admin, 'r', ['people:read'])['plain'];
        $this->withToken($read)->postJson("/api/v1/people/{$kim->public_id}/login/early", ['allowed' => false])->assertForbidden();
    }

    public function test_anonymising_ends_the_login_and_empties_its_fields(): void
    {
        config(['session.driver' => 'database']);
        $robin = $this->person('Robin', 'robin@example.org');
        $robin->forceFill(['remember_token' => 'x', 'two_factor_secret' => 'SECRET', 'two_factor_confirmed_at' => now(), 'last_login_at' => now()])->saveQuietly();
        DB::table('sessions')->insert(['id' => 'robin', 'user_id' => $robin->id, 'payload' => '', 'last_activity' => now()->timestamp]);
        app(LoginLinks::class)->issue($robin);
        app(Privacy::class)->anonymise($robin, 'asked by letter');
        $robin->refresh();
        $this->assertNull(DB::table('people')->where('id', $robin->id)->value('remember_token'));
        $this->assertNull($robin->two_factor_secret);
        $this->assertNull($robin->last_login_at);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $robin->id)->count());
        $this->assertSame(0, LoginToken::query()->where('person_id', $robin->id)->count());
        $this->assertFalse($robin->mayLogIn());
        $this->assertNull(Logins::find('robin@example.org'));
    }

    public function test_the_secrets_of_the_login_never_leave_the_person(): void
    {
        $robin = $this->person('Robin', 'robin@example.org');
        $robin->forceFill(['remember_token' => 'remember-secret', 'two_factor_secret' => 'TOTPSECRET', 'two_factor_confirmed_at' => now()])->saveQuietly();
        $array = $robin->refresh()->toArray();
        $this->assertArrayNotHasKey('remember_token', $array);
        $this->assertArrayNotHasKey('two_factor_secret', $array);
        $this->assertNotSame('TOTPSECRET', DB::table('people')->where('id', $robin->id)->value('two_factor_secret'), 'stored encrypted');
        // Never filled from input: the fields of the login are guarded.
        $robin->update(['first_name' => 'Rob', 'login_locked_at' => null, 'remember_token' => 'mine', 'early_login_allowed_at' => now()]);
        $robin->refresh();
        $this->assertSame('remember-secret', $robin->getRememberToken());
        $this->assertNull($robin->early_login_allowed_at);
        $this->assertStringNotContainsString('remember-secret', (string) json_encode(AuditEvent::query()->get()->toArray()));
        $export = json_encode(app(DataExport::class)->for($robin));
        $this->assertStringNotContainsString('remember-secret', (string) $export);
        $this->assertStringNotContainsString('TOTPSECRET', (string) $export);
        $this->assertStringContainsString('"second_factor":true', (string) $export);
    }

    public function test_a_person_asks_for_the_deletion_in_the_portal(): void
    {
        $robin = $this->person('Robin', 'robin@example.org');
        $this->actingAs($robin)->withSession(['login_scope' => 'full'])->get('/portal/profile')->assertOk()->assertSee('data-deletion-form', false)->assertSee('Copy of my data');
        $this->actingAs($robin)->withSession(['login_scope' => 'full'])->post(route('portal.profile.deletion'), [])->assertSessionHasErrors('confirm');
        $this->actingAs($robin)->withSession(['login_scope' => 'full'])->post(route('portal.profile.deletion'), ['confirm' => '1'])->assertRedirect()->assertSessionHas('status');
        $this->actingAs($robin)->withSession(['login_scope' => 'full'])->post(route('portal.profile.deletion'), ['confirm' => '1'])->assertRedirect();
        $this->assertSame(1, DB::table('consents')->where('person_id', $robin->id)->where('kind', 'deletion_request')->where('source', 'portal')->count(), 'asked once until it is done');
        $this->assertTrue(app(Privacy::class)->openRequests()->contains('id', $robin->id));
        $this->assertDatabaseHas('audit_events', ['action' => 'privacy.deletion_requested', 'subject_id' => $robin->id]);
        $this->actingAs($robin)->withSession(['login_scope' => 'full'])->get('/portal/profile')->assertSee('data-deletion-requested', false)->assertDontSee('data-deletion-form', false);
        // A link from a mail is not enough (limited session).
        $sam = $this->person('Sam', 'sam@example.org');
        $this->actingAs($sam)->withSession(['login_scope' => 'limited'])->post(route('portal.profile.deletion'), ['confirm' => '1'])->assertRedirect(route('step-up'));
        $this->assertSame(0, DB::table('consents')->where('person_id', $sam->id)->count());
    }

    public function test_an_approval_link_of_a_locked_approver_decides_nothing(): void
    {
        $ada = $this->admin();
        $bo = $this->role($this->person('Bo', 'bo@example.org'), 'board');
        $run = AutomationRun::query()->create(['automation_id' => Automation::query()->value('id'), 'trigger' => 'manual', 'status' => 'pending_approval', 'plan' => [], 'expires_at' => now()->addDay()]);
        $link = app(Approvals::class)->link($run, $bo);
        $token = basename($link);
        app(LoginLock::class)->lock($bo, $ada, 'Mailbox');
        $this->post('/approvals/'.$token, ['decision' => 'approve'])->assertRedirect();
        $this->assertSame('pending_approval', $run->refresh()->status);
        $this->assertSame(0, DB::table('automation_approval_tokens')->where('person_id', $bo->id)->count(), 'the lock ended the link');
    }

    public function test_the_login_page_shows_the_same_answer_for_every_address(): void
    {
        $this->person('Robin', 'robin@example.org');
        $locked = $this->person('Lock', 'lock@example.org');
        $locked->forceFill(['login_locked_at' => now()])->save();
        $answers = [];
        foreach (['robin@example.org', 'lock@example.org', 'nobody@example.org'] as $email) {
            Mail::fake();
            $response = $this->post('/login', ['email' => $email]);
            $answers[] = [$response->getStatusCode(), $response->headers->get('Location'), session('status')];
        }
        $this->assertCount(1, array_unique(array_map('serialize', $answers)));
        $this->assertSame(0, OutgoingMail::query()->count());
        $this->assertFalse(ContactPoint::query()->where('value', 'nobody@example.org')->exists());
    }

    public function test_merging_duplicates_ends_the_login_of_the_duplicate_and_keeps_a_lock(): void
    {
        config(['session.driver' => 'database']);
        $ada = $this->admin();
        $keep = $this->person('Robin', 'robin@example.org');
        $double = $this->person('Robin', 'robin.old@example.org');
        $double->forceFill(['two_factor_secret' => 'DUPLICATESECRET', 'two_factor_confirmed_at' => now(), 'last_login_at' => now()->addMinute(),
            'login_locked_at' => now(), 'login_locked_reason' => 'Old mailbox taken over', 'login_locked_by_id' => $ada->id, 'remember_token' => 'old'])->saveQuietly();
        DB::table('sessions')->insert(['id' => 'double', 'user_id' => $double->id, 'payload' => '', 'last_activity' => now()->timestamp]);
        app(LoginLinks::class)->issue($double, 'mail_link', 'limited');
        $this->actingAs($ada);
        app(Duplicates::class)->merge($keep, $double);

        $keep->refresh();
        $this->assertSame('DUPLICATESECRET', $keep->two_factor_secret, 'the kept person had no second factor');
        $this->assertNotNull($keep->login_locked_at, 'a lock of either stays');
        $this->assertSame('Old mailbox taken over', $keep->login_locked_reason);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $double->id)->count());
        $this->assertSame(0, LoginToken::query()->count());
        // The address moved, but not as a login: a record somebody else made must never become a way into the kept person.
        $this->assertTrue($keep->contactPoints()->where('value', 'robin.old@example.org')->exists());
        $this->assertNull(Logins::find('robin.old@example.org'));
        $this->assertSame('robin@example.org', $keep->loginEmail());
        $this->assertFalse($keep->mayLogIn(), 'locked');
    }

    public function test_administrators_replace_a_confirmed_login_address_only_while_the_login_is_locked(): void
    {
        $ada = $this->admin();
        $robin = $this->person('Robin', 'robin@example.org');
        Livewire::actingAs($ada)->test(EditPerson::class, ['record' => $robin->getRouteKey()])
            ->set('data.contactPoints', [])->call('save')->assertHasFormErrors(['contactPoints']);
        $this->assertSame(1, $robin->contactPoints()->count());

        app(LoginLock::class)->lock($robin, $ada, 'Mailbox taken over');
        Livewire::actingAs($ada)->test(EditPerson::class, ['record' => $robin->getRouteKey()])
            ->set('data.contactPoints', [])->call('save')->assertHasNoFormErrors();
        $this->assertSame(0, $robin->contactPoints()->count());
        // Via REST never (the person changes it in the portal; after a lock, an administrator in the admin interface).
        $sam = $this->person('Sam', 'sam@example.org');
        $token = ApiToken::issue($ada, 'p', ['people:read', 'people:write'])['plain'];
        $this->withToken($token)->deleteJson("/api/v1/people/{$sam->public_id}/contact-points/{$sam->contactPoints()->value('id')}")->assertUnprocessable();
    }

    public function test_the_session_is_renewed_at_the_login_and_administrators_need_their_second_factor(): void
    {
        config(['kasmin.second_factor' => true]);
        $ada = $this->admin();
        $mail = $this->loginMail('ada@example.org');
        $this->assertNotNull($mail);
        $before = session()->getId();
        $this->post('/login/code', ['email' => 'ada@example.org', 'code' => $mail->code])->assertRedirect(route('two-factor'));
        $this->assertNotSame($before, session()->getId(), 'no session fixation');
        $this->assertEmpty($ada->refresh()->getRememberToken(), 'administrative roles are not remembered');
        $this->freshRequest();
        $this->get('/admin')->assertRedirect(route('two-factor'));
        // The secret of the authenticator app is a field of the person, never shown again.
        $this->get(route('two-factor'))->assertOk();
        $secret = (string) session('two_factor_setup_secret');
        $this->post(route('two-factor.verify'), ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertRedirect('/admin');
        $this->assertSame($secret, $ada->refresh()->two_factor_secret);
        $this->assertDatabaseHas('audit_events', ['action' => 'two_factor.enabled', 'subject_id' => $ada->id]);
        $this->assertFalse(AuditEvent::query()->where('action', 'Person.updated')->where('subject_id', $ada->id)->exists(), 'the secret is not in the log');
    }

    public function test_a_token_never_gives_an_administrator_a_new_login_address(): void
    {
        $ada = $this->admin();
        $bea = $this->admin('Bea');
        $robin = $this->person('Robin', 'robin@example.org');
        $token = ApiToken::issue($ada, 'people', ['people:read', 'people:write'])['plain'];
        $this->withToken($token)->postJson("/api/v1/people/{$bea->public_id}/contact-points", ['type' => 'email', 'value' => 'attacker@example.org', 'purposes' => ['login'], 'is_primary' => true])->assertForbidden();
        $this->assertNull(Logins::find('attacker@example.org'));
        $this->withToken($token)->postJson("/api/v1/people/{$bea->public_id}/contact-points", ['type' => 'email', 'value' => 'bea.info@example.org', 'purposes' => ['information']])->assertCreated();
        // For people without a role for the admin interface a token may.
        $this->withToken($token)->postJson("/api/v1/people/{$robin->public_id}/contact-points", ['type' => 'email', 'value' => 'robin.new@example.org', 'purposes' => ['login']])->assertCreated();
        $this->assertTrue(in_array('login', ContactPoint::query()->where('value', 'robin.new@example.org')->sole()->purposes ?? [], true));
        $this->assertNull(Logins::find('robin.new@example.org'), 'Robin has a confirmed address: a further one counts once Robin confirmed it');
        // 0.34.1: neither for somebody whose role for the admin interface – directly or through a group – begins later.
        $soon = $this->person('Sol', 'sol@example.org');
        $soon->roleAssignments()->create(['role_id' => Role::query()->where('key', 'board')->value('id'), 'starts_on' => now()->addMonth()->toDateString()]);
        $later = $this->person('Lee', 'lee@example.org');
        $team = Group::query()->create(['name' => 'Board 2028', 'kind' => 'manual']);
        GroupRoleAssignment::query()->create(['group_id' => $team->id, 'role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        DB::table('group_memberships')->insert(['group_id' => $team->id, 'person_id' => $later->id, 'starts_on' => now()->addMonth()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
        foreach ([$soon, $later] as $future) {
            $this->assertFalse(Permissions::administrative($future), 'not today');
            $this->withToken($token)->postJson("/api/v1/people/{$future->public_id}/contact-points", ['type' => 'email', 'value' => 'attacker.'.$future->first_name.'@example.org', 'purposes' => ['login']])->assertForbidden();
        }
        // An import through the API gives such an address without "login".

        ApiContext::set(ApiToken::query()->firstOrFail());
        $this->assertSame(['information'], Logins::purposesFor('other@example.org', $bea->id, ['login', 'information']));
        $this->assertSame(['login', 'information'], Logins::purposesFor('other@example.org', $robin->id, ['login', 'information']));
        ApiContext::set(null);
        // In the admin interface an administrator may.
        $this->actingAs($ada);
        $bea->contactPoints()->create(['type' => 'email', 'value' => 'bea.second@example.org', 'purposes' => ['login']]);
        $this->assertTrue(in_array('login', ContactPoint::query()->where('value', 'bea.second@example.org')->sole()->purposes ?? [], true));
        // The address confirmed first stays the one for mails about the login.
        $this->assertSame('bea@example.org', $bea->refresh()->loginEmail());
    }

    public function test_a_session_from_before_the_lock_stays_ended_after_the_lock_is_lifted(): void
    {
        $ada = $this->admin();
        $robin = $this->person('Robin', 'robin@example.org');
        $mail = $this->loginMail('robin@example.org');
        $this->assertNotNull($mail);
        $this->post('/login/code', ['email' => 'robin@example.org', 'code' => $mail->code])->assertRedirect('/portal');
        // A store Kasmin cannot empty (files, Redis): the session itself survives the lock.
        $session = session()->all();
        $this->travel(5)->seconds();
        app(LoginLock::class)->lock($robin, $ada, 'Mailbox');
        $this->travel(5)->seconds();
        app(LoginLock::class)->unlock($robin->refresh(), $ada, 'New mailbox');
        $this->assertTrue($robin->refresh()->mayLogIn());
        $this->freshRequest();
        $this->withSession($session)->get('/portal')->assertRedirect('/login');
        $this->assertGuest();
        // A new login works.
        $this->travel(5)->seconds();
        $mail = $this->loginMail('robin@example.org');
        $this->assertNotNull($mail);
        $this->post('/login/code', ['email' => 'robin@example.org', 'code' => $mail->code])->assertRedirect('/portal');
        $this->freshRequest();
        $this->get('/portal')->assertOk();
    }

    public function test_a_lock_ends_the_invitations_of_further_legal_guardians_and_removed_addresses_their_links(): void
    {
        $ada = $this->admin();
        $gil = $this->person('Gil', 'gil@example.org');
        $kid = Person::factory()->create(['birth_date' => now()->subYears(8)->toDateString()]);
        app(Guardianships::class)->add($kid, $gil, 'test');
        Mail::fake();
        app(Guardians::class)->invite($gil, ['first_name' => 'Eve', 'last_name' => 'Intruder', 'email' => 'eve@example.org']);
        $this->assertSame(1, DB::table('guardian_invitations')->whereNull('used_at')->where('expires_at', '>', now())->count());
        app(LoginLock::class)->lock($gil, $ada, 'Mailbox taken over');
        $this->assertSame(0, DB::table('guardian_invitations')->whereNull('used_at')->where('expires_at', '>', now())->count());

        // A link sent to an address ends when the address is removed or changed.
        $sam = $this->person('Sam', 'sam@example.org');
        $sam->contactPoints()->create(['type' => 'email', 'value' => 'sam.old@example.org', 'purposes' => ['login']]);
        $old = app(LoginLinks::class)->issue($sam, sentTo: 'sam.old@example.org');
        $other = app(LoginLinks::class)->issue($sam, sentTo: 'sam@example.org');
        $this->actingAs($ada);
        $sam->contactPoints()->where('value', 'sam.old@example.org')->firstOrFail()->delete();
        $this->assertNull($old['model']->fresh());
        $this->assertNotNull($other['model']->fresh());
    }

    public function test_the_reason_of_a_lock_stays_with_administrators_and_the_person(): void
    {
        $ada = $this->admin();
        $gil = $this->person('Gil', 'gil@example.org');
        $kim = $this->person('Kim', 'kim@example.org', now()->subYears(16)->toDateString());
        app(Guardianships::class)->add($kim, $gil, 'test');
        app(LoginLock::class)->lock($kim, $ada, 'Secret reason');
        $export = (string) json_encode(app(DataExport::class)->for($gil));
        $this->assertStringNotContainsString('Secret reason', $export, 'not in the copy of a legal guardian');
        $this->assertStringContainsString('Secret reason', (string) json_encode(app(DataExport::class)->for($kim->refresh())));
        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($ada, 'assistant', ['people:read'], true)['plain'];
        $answer = (string) $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'get_login', 'arguments' => ['person' => $kim->public_id]]])->json('result.content.0.text');
        $this->assertStringContainsString('"refusal":"locked"', $answer);
        $this->assertStringNotContainsString('Secret reason', $answer, 'not to AI assistants');
    }

    public function test_a_further_login_address_from_somebody_else_opens_no_confirmed_login(): void
    {
        $ada = $this->admin();
        $board = $this->role($this->person('Bo', 'bo@example.org'), 'board'); // people (edit), not an administrator
        $robin = $this->person('Robin', 'robin@example.org'); // a legal guardian who logged in before: address confirmed
        // Somebody who may edit people gives Robin a second login address of their own (admin interface, API or import) …
        $this->actingAs($board);
        $robin->contactPoints()->create(['type' => 'email', 'value' => 'bo.private@example.org', 'purposes' => ['login', 'information']]);
        Auth::logout();
        $token = ApiToken::issue($ada, 'people', ['people:read', 'people:write'])['plain'];
        $this->withToken($token)->postJson("/api/v1/people/{$robin->public_id}/contact-points", ['type' => 'email', 'value' => 'ai.inbox@example.org', 'purposes' => ['login']])->assertCreated();
        $this->freshRequest();
        // … but it opens no login as Robin: no mail, no code.
        foreach (['bo.private@example.org', 'ai.inbox@example.org'] as $address) {
            $this->assertNull(Logins::find($address), $address);
            Mail::fake();
            $this->post('/login', ['email' => $address])->assertRedirect('/login/code');
            Mail::assertNothingSent();
        }
        $this->assertSame('robin@example.org', $robin->refresh()->loginEmail());
        $this->assertTrue($robin->mayLogIn());
        // Once the person confirmed it (portal: change of the address), it is a login address like the first one.
        $robin->contactPoints()->where('value', 'bo.private@example.org')->firstOrFail()->forceFill(['verified_at' => now()])->save();
        $this->assertTrue(Logins::find('bo.private@example.org')?->is($robin));
        // A person without a confirmed address still logs in with an address the administration entered (the first login confirms it).
        $kim = $this->person('Kim', 'kim@example.org', confirmed: false);
        $this->assertTrue(Logins::find('kim@example.org')?->is($kim));
    }

    public function test_a_changed_address_is_no_longer_confirmed(): void
    {
        $robin = $this->person('Robin', 'robin@example.org');
        $point = $robin->contactPoints()->sole();
        $this->assertNotNull($point->getAttribute('verified_at'));
        $point->update(['value' => 'robin.new@example.org']);
        $this->assertNull($point->refresh()->getAttribute('verified_at'), 'the new address was never confirmed');
        // A confirmation sets both at once.
        $point->update(['value' => 'robin.third@example.org', 'verified_at' => now()]);
        $this->assertNotNull($point->refresh()->getAttribute('verified_at'));
    }

    public function test_a_remembered_device_does_not_log_in_somebody_who_got_a_role_for_the_admin_interface(): void
    {
        $robin = $this->person('Robin', 'robin@example.org');
        $robin->forceFill(['remember_token' => 'remember-me'])->saveQuietly();
        $remembered = function () use ($robin): ?Person {
            Auth::forgetGuards();
            /** @var PersonGuard $guard */
            $guard = Auth::guard();
            $request = Request::create('/portal');
            $request->cookies->set($guard->getRecallerName(), $robin->id.'|remember-me|'.$guard->hashPasswordForCookie(''));
            $guard->setRequest($request);
            $person = $guard->user();
            Auth::forgetGuards();
            session()->flush();

            return $person instanceof Person ? $person : null;
        };
        $this->assertTrue($remembered()?->is($robin), 'the portal remembers the device');
        // Robin joins the board: every login to the admin interface is reported (LG02), so the device is not enough any more.
        $this->role($robin, 'board');
        $this->assertNull($remembered());
    }

    public function test_a_login_link_is_used_once_also_by_two_requests_at_the_same_moment(): void
    {
        $robin = $this->person('Robin', 'robin@example.org');
        $id = app(LoginLinks::class)->issue($robin)['model']->id;
        // Both requests found the link unused before either of them used it.
        $first = LoginToken::query()->findOrFail($id);
        $second = LoginToken::query()->findOrFail($id);
        $this->assertNotNull(app(LoginLinks::class)->consume($first));
        $this->assertNull(app(LoginLinks::class)->consume($second), 'the second request gets no login');
    }

    public function test_a_public_form_never_confirms_a_login_address_somebody_else_gave_a_person(): void
    {
        $board = $this->role($this->person('Bo', 'bo@example.org'), 'board');
        $robin = $this->person('Robin', 'robin@example.org');
        $this->actingAs($board);
        $robin->contactPoints()->create(['type' => 'email', 'value' => 'bo.private@example.org', 'purposes' => ['login']]);
        $robin->contactPoints()->create(['type' => 'email', 'value' => 'bo.other@example.org', 'purposes' => ['information']]);
        Auth::logout();
        // Bo fills in a public form (or accepts an invitation) with Robin's name and the own mailbox and opens the link.
        foreach (['bo.private@example.org', 'bo.other@example.org'] as $address) {
            $this->assertTrue(app(PublicForms::class)->person(['email' => $address, 'first_name' => 'Robin', 'last_name' => 'Example'])->is($robin));
        }
        $this->assertNull($robin->contactPoints()->where('value', 'bo.private@example.org')->value('verified_at'), 'not confirmed as a login');
        $this->assertNull(Logins::find('bo.private@example.org'));
        // An address confirmed for information that becomes a login address later counts as a login only once confirmed again.
        $this->assertNotNull($robin->contactPoints()->where('value', 'bo.other@example.org')->value('verified_at'));
        $this->actingAs($board);
        $robin->contactPoints()->where('value', 'bo.other@example.org')->firstOrFail()->update(['purposes' => ['information', 'login']]);
        Auth::logout();
        $this->assertNull($robin->contactPoints()->where('value', 'bo.other@example.org')->value('verified_at'));
        $this->assertNull(Logins::find('bo.other@example.org'));
        $this->assertSame(['robin@example.org'], Logins::confirmedAddresses($robin));
    }

    public function test_a_link_in_a_mail_opens_the_portal_only_from_a_login_address(): void
    {
        $robin = $this->person('Robin', 'robin@example.org');
        $robin->contactPoints()->create(['type' => 'email', 'value' => 'accounting@example.org', 'purposes' => ['invoices']]);
        $link = fn (string $to) => MailLinks::resolve(app(Composer::class)->queueRaw($to, 'Robin', 'Invoice', '<p><a href="'.MailLinks::placeholder().'">Portal</a></p>', 'en', 'invoice', $robin->id))['html'];
        $this->assertStringContainsString('/login/link/', $link('robin@example.org'));
        $this->assertStringNotContainsString('/login/link/', $link('accounting@example.org'), 'an address only for invoices opens no portal');
    }
}

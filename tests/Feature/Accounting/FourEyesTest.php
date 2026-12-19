<?php

namespace Tests\Feature\Accounting;

use App\Filament\Pages\AccountingSettingsPage;
use App\Filament\Pages\InvoiceSettingsPage;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\SystemNotification;
use App\Support\Accounting\FourEyes;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\WholeAccounting;
use Tests\TestCase;

/**
 * R34: the four-eyes principle of expense claims is switched on only while at least two people can approve them
 * (administrators and roles with Finance – Edit); when fewer remain, the administrators get a system notification.
 * The examples of docs/admin/expenses.md, section 1.
 */
class FourEyesTest extends TestCase
{
    use RefreshDatabase;
    use WholeAccounting;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
    }

    /** @param  array<string, mixed>  $assignment */
    private function person(string $role, string $first, array $assignment = []): Person
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Lee', 'birth_date' => '1990-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')] + $assignment);

        return $person;
    }

    /** @param  array<string, mixed>  $assignment */
    private function user(string $role, string $first, array $assignment = []): Person
    {
        $person = $this->person($role, $first, $assignment);

        return self::loginAddress($person->id, strtolower($first).'@example.org');
    }

    /**
     * @return list<string>
     *
     * @phpstan-impure
     */
    private function approvers(): array
    {
        return array_values(FourEyes::approvers()->map(fn (Person $user) => (string) $user->first_name)->sort()->values()->all());
    }

    /** @phpstan-impure */
    private function notification(): ?SystemNotification
    {
        return SystemNotification::query()->where('key', FourEyes::NOTIFICATION)->whereNull('resolved_at')->first();
    }

    public function test_who_can_approve_expense_claims(): void
    {
        $this->user('treasurer', 'Toni');
        $this->user('counsellor', 'Cara');
        $this->user('auditor', 'Audrey'); // Finance – View only
        $this->assertSame(['Toni'], $this->approvers());

        $this->user('board', 'Bo');
        $this->user('administrator', 'Ada');
        $this->assertSame(['Ada', 'Bo', 'Toni'], $this->approvers());

        // An ended role, a role that starts later, a person without a login, an anonymised person and a role that
        // counts only for the own events do not count.
        $this->user('treasurer', 'Ended', ['ends_on' => now()->subDay()->toDateString()]);
        $this->user('treasurer', 'Later', ['starts_on' => now()->addDay()->toDateString()]);
        $this->person('treasurer', 'Nologin');
        $gone = $this->user('treasurer', 'Gone');
        $gone->forceFill(['anonymised_at' => now()])->save();
        $own = Role::query()->create(['key' => 'own_cashier', 'name' => 'Camp cashier', 'is_admin' => true, 'scope' => 'own', 'permissions' => ['finance' => 'edit']]);
        $owen = Person::factory()->create(['first_name' => 'Owen']);
        $owen->roleAssignments()->create(['role_id' => $own->id]);
        self::loginAddress($owen->id, 'owen@example.org');
        $this->assertSame(['Ada', 'Bo', 'Toni'], $this->approvers());

        // A role of one's own with Finance – Edit counts.
        $cashier = Role::query()->create(['key' => 'own_cash', 'name' => 'Cash desk', 'is_admin' => true, 'permissions' => ['finance' => 'edit', 'people' => 'view']]);
        $cleo = Person::factory()->create(['first_name' => 'Cleo', 'last_name' => 'Lee']);
        $cleo->roleAssignments()->create(['role_id' => $cashier->id]);
        self::loginAddress($cleo->id, 'cleo@example.org');
        $this->assertSame(['Ada', 'Bo', 'Cleo', 'Toni'], $this->approvers());
    }

    public function test_it_is_switched_on_in_the_accounting_settings_only_with_two_approvers(): void
    {
        $toni = $this->user('treasurer', 'Toni');
        $this->user('board', 'Bo', ['starts_on' => now()->addDay()->toDateString()]); // from tomorrow on
        $this->actingAs($toni)->withSession(['two_factor_passed' => true]);
        $this->get('/admin/settings/accounting')->assertOk()->assertSee('Approval by a second person')->assertSee('Toni Lee');
        // 0.51: the page carries the search index of all settings pages, so only its form is checked
        $this->get('/admin/settings/invoices')->assertOk();
        Livewire::test(InvoiceSettingsPage::class)->assertFormFieldDoesNotExist(FourEyes::SETTING);

        Livewire::test(AccountingSettingsPage::class)->set('data.'.FourEyes::SETTING, true)->assertNotified(__('switches.refused'))
            ->assertSet('data.'.FourEyes::SETTING, false);
        $this->assertStringContainsString('At the moment only Toni Lee can', (string) FourEyes::whyNot());
        $this->assertFalse(FourEyes::on());

        $this->travel(1)->days();
        Livewire::test(AccountingSettingsPage::class)->assertSee('Bo Lee, Toni Lee')->set('data.'.FourEyes::SETTING, true)->assertNotified(__('switches.saved_on'));
        $this->assertTrue(FourEyes::on());
        $this->assertNull($this->notification());

        // The other settings pages keep working, and the invoice settings no longer save the switch.
        Livewire::test(InvoiceSettingsPage::class)->call('save')->assertHasNoFormErrors();
        $this->assertTrue(FourEyes::on());

        // Only finance roles that may edit open the page.
        $this->app['auth']->forgetGuards();
        $auditor = $this->user('auditor', 'Audrey');
        $counsellor = $this->user('counsellor', 'Cara');
        $this->actingAs($auditor)->withSession(['two_factor_passed' => true])->get('/admin/settings/accounting')->assertForbidden();
        $this->actingAs($counsellor)->withSession(['two_factor_passed' => true])->get('/admin/settings/accounting')->assertForbidden();
    }

    public function test_the_rest_api_and_mcp_follow_the_same_rule(): void
    {
        $ada = $this->user('administrator', 'Ada');
        $token = ApiToken::issue($ada, 'test', ['settings:write'])['plain'];
        $this->withToken($token)->patchJson('/api/v1/settings', ['expense_four_eyes' => true])->assertStatus(422)
            ->assertJsonPath('errors.expense_four_eyes.0', fn (string $message) => str_contains($message, 'only Ada Lee'));
        $this->assertFalse(FourEyes::on());

        $this->user('treasurer', 'Toni');
        $this->withToken($token)->patchJson('/api/v1/settings', ['expense_four_eyes' => true])->assertOk()->assertJsonPath('data.expense_four_eyes', '1');
        $this->assertTrue(FourEyes::on());

        // An AI assistant needs approvals:decide to change it, as for the approval of mailings.
        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($ada, 'assistant', ['settings:write'], true)['plain'];
        $call = fn (string $plain) => $this->withToken($plain)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'update_settings', 'arguments' => ['expense_four_eyes' => false]]]);
        $this->assertStringContainsString('approvals:decide', (string) $call($mcp)->json('result.content.0.text'));
        $this->assertTrue(FourEyes::on());
        $decider = ApiToken::issue($ada, 'decider', ['settings:write', 'approvals:decide'], true)['plain'];
        $this->assertFalse((bool) $call($decider)->json('result.isError'));
        $this->assertFalse(FourEyes::on());
        // Sent again unchanged (e.g. all settings echoed back) it is no change: also without approvals:decide.
        $this->assertSame('0', Settings::get(FourEyes::SETTING));
        $this->assertFalse((bool) $call($mcp)->json('result.isError'), (string) $call($mcp)->json('result.content.0.text'));
        $this->assertFalse(FourEyes::on());
    }

    public function test_switching_is_in_the_audit_log_with_the_old_and_the_new_value(): void
    {
        $ada = $this->user('administrator', 'Ada');
        $toni = $this->user('treasurer', 'Toni');
        $changes = fn () => AuditEvent::query()->where('action', 'accounting.four_eyes_changed')->orderBy('id')->get()
            ->map(fn (AuditEvent $e) => [$e->changes[FourEyes::SETTING] ?? null, $e->meta['section'] ?? null])->all();

        $this->actingAs($toni)->withSession(['two_factor_passed' => true]);
        Livewire::test(AccountingSettingsPage::class)->set('data.'.FourEyes::SETTING, true)->assertNotified(__('switches.saved_on'));
        Livewire::test(AccountingSettingsPage::class)->set('data.'.FourEyes::SETTING, true); // unchanged: no entry
        $this->assertEquals([[['old' => false, 'new' => true], 'accounting']], $changes()); // MySQL keeps JSON keys in its own order

        $token = ApiToken::issue($ada, 'test', ['settings:write'])['plain'];
        $this->withToken($token)->patchJson('/api/v1/settings', ['expense_four_eyes' => false])->assertOk();
        $this->assertEquals([[['old' => false, 'new' => true], 'accounting'], [['old' => true, 'new' => false], 'api']], $changes());
    }

    public function test_fewer_than_two_approvers_raise_a_system_notification_until_it_is_fixed(): void
    {
        Http::fake(); // the system check also looks for releases
        $ada = $this->user('administrator', 'Ada');
        $toni = $this->user('treasurer', 'Toni');
        Settings::set(FourEyes::SETTING, '1');

        // The role of the treasurer is removed: only Ada can approve.
        RoleAssignment::query()->where('person_id', $toni->id)->sole()->delete();
        $notification = $this->notification();
        $this->assertNotNull($notification);
        $this->assertStringContainsString('only Ada Lee can still approve them', $notification->text('message', 'en'));
        $this->assertStringContainsString('nur noch Ada Lee kann sie freigeben', $notification->text('message', 'de'));
        $this->assertSame(1, OutgoingMail::query()->where('to_address', 'ada@example.org')->where('subject', 'like', '%second approval%')->count(), 'mailed to the administrators once');

        // A second person gets a role with Finance – Edit: resolved.
        $bo = $this->user('board', 'Bo', ['ends_on' => now()->toDateString()]);
        $this->assertNull($this->notification());

        // Bo's role ends by its date: nothing is saved, the hourly system check finds it.
        $this->travel(1)->days();
        $this->assertNull($this->notification());
        $this->assertSame(0, Artisan::call('kasmin:system:check'));
        $this->assertNotNull($this->notification());

        // Removing a login counts too.
        RoleAssignment::query()->where('person_id', $bo->id)->update(['ends_on' => null]);
        FourEyes::check();
        $this->assertNull($this->notification());
        $bo->delete();
        $this->assertSame('warning', $this->notification()?->level);

        // Nobody at all: the text says so.
        RoleAssignment::query()->where('person_id', $ada->id)->update(['ends_on' => now()->subDay()->toDateString()]);
        FourEyes::check();
        $this->assertStringContainsString('nobody can approve them any more', (string) $this->notification()?->text('message', 'en'));

        // Switched off: resolved, and it stays off (an existing principle is never switched off by Kasmin itself).
        RoleAssignment::query()->where('person_id', $ada->id)->update(['ends_on' => null]);
        $this->actingAs($ada)->withSession(['two_factor_passed' => true]);
        Livewire::test(AccountingSettingsPage::class)->assertFormSet([FourEyes::SETTING => true]);
        $this->assertTrue(FourEyes::on(), 'a principle that is on already stays on with one approver');
        $this->assertNotNull($this->notification());
        Livewire::test(AccountingSettingsPage::class)->set('data.'.FourEyes::SETTING, false)->assertActionMounted('confirmSwitch')->callMountedAction()->assertNotified(__('switches.saved_off'));
        $this->assertFalse(FourEyes::on());
        $this->assertNull($this->notification());
    }
}

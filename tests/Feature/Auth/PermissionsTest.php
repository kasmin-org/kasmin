<?php

namespace Tests\Feature\Auth;

use App\Filament\Pages\InvoiceSettingsPage;
use App\Filament\Resources\Accounts\Pages\EditChartOfAccounts;
use App\Filament\Resources\Automations\Pages\ListAutomations;
use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\Events\RelationManagers\ParticipationsRelationManager;
use App\Filament\Resources\ImportBatches\Pages\ListImportBatches;
use App\Filament\Resources\OutgoingMails\Pages\ListOutgoingMails;
use App\Filament\Resources\People\Pages\EditPerson;
use App\Filament\Resources\People\RelationManagers\RolesRelationManager;
use App\Filament\Resources\Roles\Pages\ManageRoles;
use App\Models\Account;
use App\Models\Automation;
use App\Models\Event;
use App\Models\ImportBatch;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Support\Auth\Permissions;
use App\Support\Install\Defaults;
use App\Support\People\Duplicates;
use App\Support\Settings;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class PermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
    }

    private function user(string $role, ?string $mail = null): Person
    {
        auth()->forgetUser(); // roles are assigned by the system here
        $person = Person::factory()->create(['locale' => 'en', 'first_name' => 'Role', 'last_name' => ucfirst($role), 'birth_date' => '1980-01-01']); // an adult: may log in
        $person->contactPoints()->create(['type' => 'email', 'value' => $mail ?? $role.'@example.org', 'purposes' => ['login'], 'is_primary' => true]);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return Person::query()->find($person->id) ?? self::loginAddress($person->id, $mail ?? $role.'@example.org');
    }

    /** @return array<string, array{0: string, 1: list<string>}> */
    public static function pages(): array
    {
        $all = ['people', 'people/create', 'groups', 'membership-types', 'duplicates', 'import/people', 'events', 'events/create', 'event-series', 'event-templates', 'lists', 'forms', 'forms/create', 'public-forms', 'public-submissions',
            'invoices', 'payments', 'refunds', 'mailings', 'mail-templates', 'outgoing-mails', 'mail-accounts/create', 'automations', 'automation-runs', 'settings/organisation', 'settings/invoices', 'settings/global', 'privacy', 'consents', 'audit-events', 'api-tokens', 'webhooks', 'roles', 'reports', 'system', 'backups', 'updates'];

        return [
            'administrator' => ['administrator', $all],
            'board' => ['board', array_values(array_diff($all, ['mail-accounts/create', 'audit-events', 'api-tokens', 'webhooks', 'roles', 'system', 'backups', 'updates', 'settings/global']))],
            'treasurer' => ['treasurer', ['people', 'groups', 'membership-types', 'events', 'invoices', 'payments', 'refunds', 'settings/invoices', 'reports']],
            'safety_officer' => ['safety_officer', ['people', 'groups', 'events', 'event-series', 'event-templates', 'lists', 'reports']],
            'camp_leader' => ['camp_leader', []], // without own events; with own events: OwnEventsTest
            'auditor' => ['auditor', ['events', 'invoices', 'payments', 'refunds', 'reports']], // the accounting only: no consents, no audit log (0.33)
        ];
    }

    /** @param list<string> $allowed */
    #[DataProvider('pages')]
    public function test_every_page_by_role(string $role, array $allowed): void
    {
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs($this->user($role));
        $this->get('/admin')->assertOk();
        foreach (self::pages()['administrator'][1] as $page) {
            $response = $this->get('/admin/'.$page);
            $this->assertSame(in_array($page, $allowed, true) ? 200 : 403, $response->getStatusCode(), $role.' '.$page);
        }
    }

    public function test_nobody_but_administrators_changes_the_login_of_an_administrator(): void
    {
        $admin = $this->user('administrator');
        $board = $this->user('board');
        $this->actingAs($board);
        foreach ([fn () => $admin->contactPoints()->create(['type' => 'email', 'value' => 'attacker@example.org', 'purposes' => ['login']]),
            fn () => $admin->contactPoints()->firstOrFail()->update(['value' => 'attacker@example.org']),
            fn () => $admin->contactPoints()->firstOrFail()->delete(),
            fn () => $admin->contactPoints()->create(['type' => 'phone', 'value' => '1'])->update(['type' => 'email', 'value' => 'attacker@example.org']),
            fn () => $board->contactPoints()->firstOrFail()->forceFill(['person_id' => $admin->id])->save(),
            $admin->delete(...)] as $i => $attempt) {
            try {
                $attempt();
                $this->fail('attempt '.$i);
            } catch (AuthorizationException) {
                $this->assertSame(['administrator@example.org'], $admin->contactPoints()->where('type', 'email')->pluck('value')->all());
            }
        }
        $double = Person::factory()->create(['first_name' => 'Role', 'last_name' => 'Administrator']);
        $double->contactPoints()->create(['type' => 'email', 'value' => 'attacker@example.org', 'purposes' => ['login']]);
        try {
            app(Duplicates::class)->merge($admin, $double);
            $this->fail('merged');
        } catch (RuntimeException) {
            $this->assertNotNull($double->fresh());
        }
        // Unchanged contacts do not get in the way of other changes, and the own address may be changed.
        Livewire::test(EditPerson::class, ['record' => $admin->id])->fillForm(['first_name' => 'New'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('New', $admin->refresh()->first_name);
        $board->contactPoints()->firstOrFail()->update(['value' => 'mine@example.org']);
        $this->actingAs($this->user('administrator', 'second@example.org'));
        $admin->contactPoints()->firstOrFail()->update(['value' => 'new@example.org']);
        $this->assertSame('new@example.org', $admin->contactPoints()->where('type', 'email')->value('value'));
    }

    public function test_only_administrators_assign_roles_and_one_always_remains(): void
    {
        $admin = $this->user('administrator');
        $person = Person::factory()->create(['locale' => 'en']);
        $person->contactPoints()->create(['type' => 'email', 'value' => 'Treasurer.New@example.org', 'is_primary' => true]);
        $this->actingAs($this->user('board'));
        $this->assertFalse(RolesRelationManager::canViewForRecord($person, EditPerson::class));
        try {
            $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
            $this->fail('assigned');
        } catch (AuthorizationException) {
            $this->assertSame([], $person->activeRoleKeys());
        }

        $this->actingAs($admin);
        Livewire::test(RolesRelationManager::class, ['ownerRecord' => $person, 'pageClass' => EditPerson::class])
            ->callTableAction('create', data: ['role_id' => Role::query()->where('key', 'treasurer')->value('id'), 'starts_on' => now()->toDateString()])->assertHasNoTableActionErrors();
        $this->assertSame(['treasurer'], $person->activeRoleKeys());
        $this->assertSame('treasurer.new@example.org', $person->loginEmail(), 'gets a login address');

        $own = RoleAssignment::query()->where('person_id', $admin->id)->sole();
        Livewire::test(RolesRelationManager::class, ['ownerRecord' => $admin, 'pageClass' => EditPerson::class])->callTableAction('delete', $own);
        $this->assertNotNull($own->fresh(), 'the last administrator stays');
        foreach ([['ends_on' => now()->subDay()], ['starts_on' => now()->addDay()], ['role_id' => Role::query()->where('key', 'board')->value('id')]] as $change) {
            try {
                $own->refresh()->update($change);
                $this->fail('changed');
            } catch (AuthorizationException) {
                $this->assertContains('administrator', $admin->activeRoleKeys());
            }
        }
        $this->user('administrator', 'second@example.org');
        $own->refresh()->delete();
        $this->assertNull($own->fresh());
    }

    /** P40: the camp leader reads the category "Events and registrations" of the audit log; the update limits existing roles to it. */
    public function test_the_camp_leader_has_the_audit_log_of_events_and_the_update_limits_it(): void
    {
        $role = Role::query()->where('key', 'camp_leader')->firstOrFail();
        $this->assertSame('view', Permissions::ofRole($role)['audit'] ?? null);
        $this->assertSame(['events'], $role->auditCategories());

        $migration = require database_path('migrations/2028_01_30_000100_camp_leader_audit_of_events.php');
        if (! is_object($migration) || ! method_exists($migration, 'up')) {
            $this->fail('no migration');
        }
        $role->forceFill(['audit_categories' => null])->save();
        $migration->up();
        $this->assertSame(['events'], $role->refresh()->auditCategories());
        // Changed by hand: stays as it is.
        $role->forceFill(['permissions' => ['events' => 'edit'], 'audit_categories' => null])->save();
        $migration->up();
        $this->assertNull($role->refresh()->auditCategories());
    }

    public function test_permissions_of_a_role_can_be_changed(): void
    {
        $leader = $this->user('camp_leader');
        $this->assertFalse(Permissions::allows($leader, 'mailings', 'edit'));
        $this->actingAs($this->user('administrator'));
        $role = Role::query()->where('key', 'camp_leader')->firstOrFail();
        Livewire::test(ManageRoles::class)->callTableAction('edit', $role, data: ['name' => 'Camp leader', 'is_admin' => true, 'scope' => 'all', 'permissions' => ['mailings' => 'edit', 'events' => 'view']])->assertHasNoTableActionErrors();
        $this->assertTrue(Permissions::allows($leader, 'mailings', 'edit'));
        $this->assertTrue(Permissions::allows($leader, 'events'));
        $this->assertFalse(Permissions::allows($leader, 'events', 'edit'));
        $admin = Role::query()->where('key', 'administrator')->firstOrFail();
        $admin->update(['permissions' => ['people' => 'view']]);
        $this->assertSame('edit', Permissions::ofRole($admin)['settings'], 'administrators always have everything');
        $this->assertSame([], Permissions::ofRole(Role::query()->where('key', 'counsellor')->firstOrFail()));
    }

    public function test_treasurer_changes_prices_but_not_the_event_and_invoice_data_but_not_the_system(): void
    {
        $event = Event::query()->create(['title' => 'Camp', 'starts_at' => now()->addMonths(3), 'ends_at' => now()->addMonths(3)->addWeek(), 'status' => 'open']);
        $event->roles()->create(['role_key' => 'child', 'capacity' => 5]);
        $p = Participation::query()->create(['event_id' => $event->id, 'person_id' => Person::factory()->create()->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);
        Settings::set('public_url', 'https://real.example.org');
        $this->actingAs($this->user('treasurer'));
        Livewire::test(EditEvent::class, ['record' => $event->id])->fillForm(['title' => 'Hacked', 'cancellation_fee_cents' => '15'])->call('save')->assertHasNoFormErrors();
        $event->refresh();
        $this->assertSame(['Camp', 1500], [$event->title, $event->cancellation_fee_cents]);
        $this->assertSame(1, $event->roles()->count());
        Livewire::test(ParticipationsRelationManager::class, ['ownerRecord' => $event, 'pageClass' => EditEvent::class])
            ->assertTableActionHidden('cancel', $p)->assertTableActionHidden('edit', $p)->assertTableActionVisible('price', $p);
        // The treasurer has the invoice settings, not the organisation or the global settings (B11).
        $this->get('/admin/settings/organisation')->assertForbidden();
        $this->get('/admin/settings/global')->assertForbidden();
        Livewire::test(InvoiceSettingsPage::class)->set('data.public_url', 'https://attacker.example.org')->set('data.ai_processing', 'all')->fillForm(['organisation_bank' => 'Our bank'])->call('save')->assertHasNoFormErrors();
        $this->assertSame(['https://real.example.org', 'Our bank', 'none'], [Settings::get('public_url'), Settings::get('organisation_bank'), Settings::get('ai_processing')]);
    }

    public function test_view_permission_allows_no_actions(): void
    {
        Role::query()->where('key', 'auditor')->firstOrFail()->update(['permissions' => ['mailings' => 'view', 'automations' => 'view', 'people' => 'view']]);
        $mail = OutgoingMail::query()->create(['to_address' => 'a@example.org', 'subject' => 'S', 'html' => 'x', 'text' => 'x', 'status' => 'sent']);
        $batch = ImportBatch::query()->create(['source' => 's', 'kind' => 'people', 'status' => 'imported']);
        $automation = Automation::query()->where('key', 'payment_reminders')->firstOrFail();
        $this->actingAs($this->user('auditor'));
        Livewire::test(ListOutgoingMails::class)->assertTableActionHidden('resend', $mail);
        Livewire::test(ListAutomations::class)->assertTableActionHidden('run_now', $automation);
        Livewire::test(ListImportBatches::class)->assertTableActionHidden('rollback', $batch);
        $this->actingAs($this->user('administrator'));
        Livewire::test(ListOutgoingMails::class)->assertTableActionVisible('resend', $mail);
        Livewire::test(ListAutomations::class)->assertTableActionVisible('run_now', $automation);
        Livewire::test(ListImportBatches::class)->assertTableActionVisible('rollback', $batch);
    }

    /** Filament's delete buttons follow canDelete() of the resource (AreaAccess), not only the edit permission of the page. */
    public function test_delete_buttons_need_the_permission_to_delete(): void
    {
        $this->withoutMiddleware(AuthenticateSession::class);
        $event = Event::query()->create(['title' => 'Camp', 'starts_at' => now()->addMonth(), 'ends_at' => now()->addMonth()->addWeek(), 'status' => 'open']);
        $unused = Account::query()->create(['name' => 'Unused', 'type' => 'expense']);
        // The treasurer may change the prices of an event, but not delete it; it may delete an unused account.
        $this->actingAs($this->user('treasurer'))->withSession(['two_factor_passed' => true]);
        Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()])->assertActionHidden('delete');
        Livewire::test(EditChartOfAccounts::class)->assertActionVisible(TestAction::make('deleteAccount')->arguments(['account' => $unused->id]));
        // Who may only view deletes nothing: the view to edit the chart (package 19) does not open.
        $this->actingAs($this->user('auditor'));
        $this->get('/admin/accounts/edit')->assertForbidden();
        $this->assertTrue($event->exists() && $unused->exists());
    }
}

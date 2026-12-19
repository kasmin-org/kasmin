<?php

namespace Tests\Feature\System;

use App\Filament\Pages\AccountingSettingsPage;
use App\Filament\Pages\GlobalSettingsPage;
use App\Filament\Pages\InvoiceSettingsPage;
use App\Filament\Pages\NewsletterSettingsPage;
use App\Filament\Resources\Automations\Pages\ListAutomations;
use App\Filament\Resources\Organisations\Pages\ManageOrganisations;
use App\Filament\Resources\PersonFields\Pages\ManagePersonFields;
use App\Filament\Resources\PublicForms\Pages\ListPublicForms;
use App\Filament\Resources\Webhooks\Pages\ListWebhooks;
use App\Filament\Resources\Webhooks\WebhookResource;
use App\Filament\Support\Switches\SwitchColumn;
use App\Filament\Support\Switches\TimedNotification;
use App\Filament\Support\Switches\Undo;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Automation;
use App\Models\CostCenter;
use App\Models\Organisation;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PublicForm;
use App\Models\PublicSubmission;
use App\Models\Role;
use App\Models\Webhook;
use App\Support\Accounting\Accounting;
use App\Support\Install\Defaults;
use App\Support\Mail\Newsletter;
use App\Support\People\Children;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Package N5: one rule for settings – switches take effect at once ("Saved" with "Undo", a dialog for consequences or
 * values), sections of fields have their own "Save", the accounting switches are in one place, switches that hide parts
 * rebuild the menu and the parts are gone also by address and REST, and the column "Active" of lists is a switch.
 */
class InstantSwitchesTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->admin = $this->person('administrator', 'ada@example.org');
    }

    private function person(string $role, string $email): Person
    {
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return self::loginAddress($person->id, $email);
    }

    private function login(Person $person): void
    {
        $this->actingAs($person)->withSession(['two_factor_passed' => true]);
    }

    /** The token of the last "Undo" offered in this session. */
    private function undoToken(): string
    {
        $tokens = array_keys((array) session('kasmin.undo', []));

        return (string) end($tokens);
    }

    public function test_a_switch_is_saved_at_once_and_undo_switches_it_back_through_the_same_checks(): void
    {
        $this->login($this->person('treasurer', 'toni@example.org'));
        $this->assertFalse(Accounting::budgets());
        $page = Livewire::test(AccountingSettingsPage::class);
        $page->set('data.'.Accounting::BUDGETS, true)->assertNotified(__('switches.saved_on'))
            ->assertRedirect(AccountingSettingsPage::getUrl()); // N5: the menu (budget report) is built again at once
        $this->assertTrue(Accounting::budgets());
        $this->assertSame(1, AuditEvent::query()->where('action', 'accounting.budgets_changed')->count());

        // Undo: once, only by this page, through the same service (logged again).
        $token = $this->undoToken();
        Livewire::test(InvoiceSettingsPage::class)->call('undoSwitch', $token);
        $this->assertTrue(Accounting::budgets(), 'another page cannot undo it');
        $page->call('undoSwitch', $token)->assertNotified(__('switches.undone'));
        $this->assertFalse(Accounting::budgets());
        $this->assertSame(2, AuditEvent::query()->where('action', 'accounting.budgets_changed')->count());
        $page->call('undoSwitch', $token);
        $this->assertFalse(Accounting::budgets(), 'a token undoes once');
        $page->call('undoSwitch', 'made-up');
        $this->assertFalse(Accounting::budgets());

        // A token kept in the session is no permission: without the right to the page an undo is refused.
        Livewire::test(AccountingSettingsPage::class)->set('data.'.Accounting::BUDGETS, true);
        $token = $this->undoToken();
        Accounting::set(false, 'test');
        $this->assertNull(Undo::take(GlobalSettingsPage::class, $token), 'kept for its page only');
    }

    public function test_switches_with_consequences_ask_first_and_cancelling_lets_them_spring_back(): void
    {
        $this->login($this->admin);
        $this->assertTrue(Accounting::used());
        Livewire::test(AccountingSettingsPage::class)->set('data.use_accounting', false)->assertActionMounted('confirmSwitch')
            ->unmountAction()->assertSet('data.use_accounting', true)->assertNotNotified();
        $this->assertTrue(Accounting::used());
        $this->assertSame(0, AuditEvent::query()->where('action', 'accounting.use_changed')->count());

        // Children and legal guardians: asked in both directions; the menu is built again.
        Livewire::test(GlobalSettingsPage::class)->set('data.'.Children::SETTING, false)->assertActionMounted('confirmSwitch')
            ->callMountedAction()->assertRedirect(GlobalSettingsPage::getUrl());
        $this->assertFalse(Children::used());
    }

    public function test_a_switch_that_asks_first_moves_only_after_the_answer_and_never_counts_as_unsaved(): void
    {
        // G1: while the dialog asks, the switch shows what is stored – and the floating "Save" leaves switches out.
        $this->login($this->admin);
        $page = Livewire::test(GlobalSettingsPage::class)->set('data.'.Children::SETTING, false)->assertActionMounted('confirmSwitch')
            ->assertSet('data.'.Children::SETTING, true);
        $instance = $page->instance();
        $this->assertInstanceOf(GlobalSettingsPage::class, $instance);
        $this->assertContains(Children::SETTING, $instance->instantSwitchKeys);
        $this->assertSame(md5((string) str((string) json_encode($instance->data, JSON_UNESCAPED_UNICODE))->replace('\\', '')), $instance->savedDataHash, 'nothing unsaved');
        $this->assertStringContainsString('instantSwitchKeys', (string) file_get_contents(resource_path('views/filament/floating-save.blade.php')));
        $page->callMountedAction()->assertRedirect(GlobalSettingsPage::getUrl());
        $this->assertFalse(Children::used());
    }

    public function test_a_switch_that_depends_on_another_is_locked_with_a_hint_while_that_is_off(): void
    {
        // G10: "Ask on other public forms" needs the newsletter.
        $this->login($this->admin);
        Settings::set('newsletter_ask', '0');
        Livewire::test(NewsletterSettingsPage::class)->assertFormFieldIsDisabled('newsletter_ask')->assertSee(__('newsletter.ask_needs_newsletter'))
            ->set('data.newsletter_ask', true);
        $this->assertFalse(Settings::bool('newsletter_ask'));

        $news = PublicForm::query()->create(['slug' => 'news', 'kind' => 'newsletter', 'title' => 'News', 'active' => true]);
        Newsletter::configure(true, $news->id, 'test');
        Livewire::test(NewsletterSettingsPage::class)->assertFormFieldIsEnabled('newsletter_ask')->assertDontSee(__('newsletter.ask_needs_newsletter'))
            ->set('data.newsletter_ask', true)->assertNotified(__('switches.saved_on'));
        $this->assertTrue(Settings::bool('newsletter_ask'));
    }

    public function test_the_automatic_updates_show_off_and_why_in_docker(): void
    {
        // G31: a locked switch shows "off" and says what to do instead, whatever is stored.
        $this->login($this->admin);
        Settings::set('auto_update', '1');
        config(['kasmin.runtime' => 'docker']);
        Livewire::test(GlobalSettingsPage::class)->assertSet('data.auto_update', false)->assertFormFieldIsDisabled('auto_update')
            ->assertSee(__('system.auto_update.docker'));
    }

    public function test_the_notifications_stay_five_seconds_and_errors_until_closed(): void
    {
        $this->assertInstanceOf(TimedNotification::class, Notification::make());
        $this->assertSame(5000, Notification::make()->title('Saved')->success()->getDuration());
        $this->assertSame('persistent', Notification::make()->title('Not changed')->danger()->getDuration());
    }

    public function test_every_section_saves_on_its_own_and_the_warning_knows_what_is_saved(): void
    {
        $this->login($this->admin);
        Settings::set('backup_keep', '14');
        $page = Livewire::test(GlobalSettingsPage::class);
        $page->set('data.backup_keep', 999) // invalid, in the section System – not saved now
            ->set('data.backup_remote_user', 'backup-user');
        // Section "Remote backup" (the third section with fields) is saved alone; System with its invalid value stays as it was.
        $page->call('save', 'section-2')->assertHasNoFormErrors()->assertNotified(__('admin.settings.saved'));
        Settings::flush();
        $this->assertSame(['backup-user', '14'], [Settings::get('backup_remote_user'), Settings::get('backup_keep')]);
        $page->call('save', 'section-0')->assertHasFormErrors(['backup_keep']);

        // The warning about unsaved changes compares with what is saved: the saved section and a saved switch count as saved.
        $instance = $page->instance();
        $this->assertInstanceOf(GlobalSettingsPage::class, $instance);
        $this->assertSame('backup-user', $instance->savedData['backup_remote_user'] ?? null);
        $this->assertEquals('14', $instance->savedData['backup_keep'] ?? null, 'the unsaved value still warns');
        $page->set('data.auto_update', ! Settings::bool('auto_update'));
        $instance = $page->instance();
        $this->assertInstanceOf(GlobalSettingsPage::class, $instance);
        $this->assertSame(md5((string) str((string) json_encode($instance->savedData, JSON_UNESCAPED_UNICODE))->replace('\\', '')), $instance->savedDataHash);
        Livewire::test(GlobalSettingsPage::class)->call('save', 'made-up')->assertStatus(404);
    }

    public function test_cost_centres_funds_and_budgets_are_switched_in_the_accounting_settings(): void
    {
        // The global settings have them no more, only the way there.
        $this->login($this->admin);
        Livewire::test(GlobalSettingsPage::class)->assertFormFieldDoesNotExist('use_cost_centers')->assertFormFieldDoesNotExist('use_funds')
            ->assertFormFieldDoesNotExist(Accounting::BUDGETS)->assertSeeHtml('data-function="cost_centers"')->assertSeeHtml('href="'.AccountingSettingsPage::getUrl().'"');

        // Those who may edit the accounting settings switch them (before: administrators only), also over REST with finance:write.
        $treasurer = $this->person('treasurer', 'toni@example.org');
        $this->login($treasurer);
        Livewire::test(AccountingSettingsPage::class)->assertFormFieldVisible('use_cost_centers')->assertFormFieldVisible('use_funds')
            ->assertFormFieldVisible(Accounting::BUDGETS);
        $token = ApiToken::issue($this->admin, 'test', ['finance:read', 'finance:write'])['plain'];
        $this->withToken($token)->patchJson('/api/v1/settings', [Accounting::BUDGETS => true])->assertOk();
        $this->assertTrue(Accounting::budgets());
        $this->withToken($token)->patchJson('/api/v1/settings', [Accounting::BUDGETS => false, 'digest_time' => '07:00'])->assertForbidden();

        // A role that may only view the finance does not see the page.
        $this->login($this->person('auditor', 'audi@example.org'));
        $this->get(AccountingSettingsPage::getUrl())->assertForbidden();
    }

    public function test_switched_off_parts_are_gone_by_address_and_rest_too(): void
    {
        $this->login($this->admin);
        $token = ApiToken::issue($this->admin, 'test', ['finance:read', 'finance:write', 'settings:write', 'people:read', 'people:write', 'mail:write'])['plain'];

        // Cost centres and funds on: pages and endpoints there.
        Settings::set('use_cost_centers', '1');
        Settings::set('use_funds', '1');
        $this->get('/admin/cost-centers')->assertOk();
        $this->get('/admin/funds')->assertOk();
        $this->withToken($token)->getJson('/api/v1/accounting/cost-centers')->assertOk();
        $this->withToken($token)->getJson('/api/v1/accounting/funds')->assertOk();

        // Funds off: their page and endpoints are gone, cost centres stay.
        Livewire::test(AccountingSettingsPage::class)->set('data.use_funds', false)->assertRedirect(AccountingSettingsPage::getUrl());
        $this->get('/admin/funds')->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/accounting/funds')->assertStatus(409)->assertJsonPath('message', __('switches.off_api.funds'));
        $this->withToken($token)->postJson('/api/v1/accounting/funds', ['name' => 'Tents'])->assertStatus(409);
        $this->get('/admin/cost-centers')->assertOk();

        // Cost centres off (one cost centre that carries its result): gone as well; switching on stays open.
        $this->assertSame(1, CostCenter::query()->count());
        Livewire::test(AccountingSettingsPage::class)->set('data.use_cost_centers', false)->assertActionMounted('confirmSwitch')->callMountedAction()
            ->assertRedirect(AccountingSettingsPage::getUrl());
        $this->assertFalse(Accounting::costCenters());
        $this->get('/admin/cost-centers')->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/accounting/cost-centers')->assertStatus(409)->assertJsonPath('message', __('switches.off_api.cost_centers'));
        $this->withToken($token)->getJson('/api/v1/accounting/cost-centers/switch-on')->assertOk();

        // Budgets off: the endpoints answer 409 (0.39).
        Accounting::setBudgets(false, 'test');
        $this->withToken($token)->getJson('/api/v1/accounting/reports/budget')->assertStatus(409);

        // The accounting off: every page and endpoint of the accounting is gone (0.33).
        Accounting::set(false, 'test');
        $this->get('/admin/journal-entries')->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/accounting/periods')->assertStatus(409);

        // Children and legal guardians off: no legal guardian is linked, in the admin interface nor over REST.
        Children::set(false, 'test');
        $child = Person::factory()->create();
        $guardian = Person::factory()->create();
        $this->withToken($token)->postJson('/api/v1/people/'.$child->public_id.'/guardians', ['guardian' => $guardian->public_id])->assertStatus(422);
        $this->assertSame(0, $child->guardians()->count());

        // The newsletter off: no mailing as a newsletter.
        $this->assertFalse(Newsletter::enabled());
        $this->withToken($token)->postJson('/api/v1/mailings', ['subject' => 'News', 'body' => 'Hello', 'newsletter' => true])->assertStatus(422);
    }

    public function test_the_column_active_is_a_switch_for_those_who_may_edit(): void
    {
        $form = PublicForm::query()->create(['slug' => 'team', 'kind' => 'application', 'title' => 'Join the team', 'active' => true]);
        $this->login($this->admin);
        Livewire::test(ListPublicForms::class)->call('updateTableColumnState', 'active', (string) $form->id, false)
            ->assertNotified(__('switches.column.off', ['name' => 'Join the team']));
        $this->assertFalse($form->refresh()->active);
        $this->assertTrue(AuditEvent::query()->where('subject_type', $form->getMorphClass())->where('subject_id', $form->id)->exists(), 'in the audit log');

        // Undo switches it on again.
        Livewire::test(ListPublicForms::class)->call('undoSwitchColumn', $this->undoToken())->assertNotified(__('switches.undone'));
        $this->assertTrue($form->refresh()->active);

        // With open submissions, switching off asks first.
        PublicSubmission::query()->create(['public_form_id' => $form->id, 'token_hash' => hash('sha256', 'x'), 'status' => 'pending', 'expires_at' => now()->addDay(),
            'data' => ['first_name' => 'Ben', 'last_name' => 'Birch', 'email' => 'ben@example.org', 'values' => []]]);
        Livewire::test(ListPublicForms::class)->call('updateTableColumnState', 'active', (string) $form->id, false)->assertActionMounted('confirmSwitchOff');
        $this->assertTrue($form->refresh()->active, 'not before the answer');
        Livewire::test(ListPublicForms::class)->mountAction('confirmSwitchOff', ['record' => $form->id])->callMountedAction();
        $this->assertFalse($form->refresh()->active);

        // The rules of the model hold: the sign-up form of the newsletter stays active while the newsletter is on.
        $news = PublicForm::query()->create(['slug' => 'news', 'kind' => 'newsletter', 'title' => 'News', 'active' => true]);
        Newsletter::configure(true, $news->id, 'test');
        Livewire::test(ListPublicForms::class)->call('updateTableColumnState', 'active', (string) $news->id, false)->assertNotified(__('switches.refused'));
        $this->assertTrue($news->refresh()->active);

        // A role that may only view: the switch is locked, and refused on the server.
        $this->login($this->person('auditor', 'audi@example.org'));
        Livewire::test(ListPublicForms::class)->call('updateTableColumnState', 'active', (string) $news->id, false);
        $this->assertTrue($news->refresh()->active);
    }

    public function test_the_other_lists_switch_active_and_required_with_one_click(): void
    {
        $this->login($this->admin);
        $hook = Webhook::query()->create(['name' => 'x', 'url' => 'https://example.org/hook', 'secret' => 's', 'events' => ['form.confirmed'], 'active' => true]);
        Livewire::test(ListWebhooks::class)->call('updateTableColumnState', 'active', (string) $hook->id, false);
        $this->assertFalse($hook->refresh()->active);

        $supplier = Organisation::query()->create(['name' => 'Hillside', 'is_supplier' => true, 'active' => true]);
        Livewire::test(ManageOrganisations::class)->call('updateTableColumnState', 'active', (string) $supplier->id, false);
        $this->assertFalse($supplier->refresh()->active);

        $automation = Automation::query()->create(['key' => 'own_test', 'name' => 'Own test', 'action' => 'custom', 'trigger' => 'daily', 'active' => false, 'config' => []]);
        Livewire::test(ListAutomations::class)->call('updateTableColumnState', 'active', (string) $automation->id, true);
        $this->assertTrue($automation->refresh()->active);

        $field = PersonField::query()->create(['name' => 'Shirt size', 'type' => 'text']);
        Livewire::test(ManagePersonFields::class)->call('updateTableColumnState', 'required', (string) $field->id, true)
            ->assertNotified(__('switches.column.required_on', ['name' => 'Shirt size']));
        $this->assertTrue($field->refresh()->required);
        Livewire::test(ManagePersonFields::class)->call('updateTableColumnState', 'active', (string) $field->id, false);
        $this->assertFalse($field->refresh()->active);
        // Automatic numbers are never required (Kasmin gives them).
        $number = PersonField::query()->create(['name' => 'Member number', 'type' => 'auto_number', 'auto_assign' => 'manual']);
        Livewire::test(ManagePersonFields::class)->call('updateTableColumnState', 'required', (string) $number->id, true);
        $this->assertFalse($number->refresh()->required);
    }

    public function test_the_number_format_is_checked_against_the_stored_switch_numbers_per_year(): void
    {
        $this->login($this->admin);
        Settings::set('invoice_number_per_year', '1');
        Settings::set('invoice_number_format', '{year}-{number}');
        // The switch is saved at once, not with the section: a browser that says "off" (its dialog still open) does not let a
        // format without {year} in.
        Livewire::test(InvoiceSettingsPage::class)->set('data.invoice_number_per_year', false)
            ->set('data.invoice_number_format', 'R-{number}')->call('save', 'section-1');
        Settings::flush();
        $this->assertSame('{year}-{number}', Settings::get('invoice_number_format'));
        $this->assertTrue(Settings::bool('invoice_number_per_year'));
    }

    public function test_only_administrators_switch_webhooks(): void
    {
        $hook = Webhook::query()->create(['name' => 'x', 'url' => 'https://example.org/hook', 'secret' => 's', 'events' => ['form.confirmed'], 'active' => true]);
        $this->login($this->person('treasurer', 'tara@example.org'));
        $this->assertFalse(SwitchColumn::mayEdit(WebhookResource::class, $hook));
        $this->login($this->admin);
        $this->assertTrue(SwitchColumn::mayEdit(WebhookResource::class, $hook));
    }
}

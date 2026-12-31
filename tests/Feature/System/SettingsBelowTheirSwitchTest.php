<?php

namespace Tests\Feature\System;

use App\Filament\Pages\AccountingSettingsPage;
use App\Filament\Pages\GlobalSettingsPage;
use App\Filament\Pages\InvoiceSettingsPage;
use App\Filament\Pages\OrganisationSettingsPage;
use App\Filament\Resources\Automations\AutomationResource;
use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\PublicForms\Pages\ListPublicForms;
use App\Filament\Support\SettingsPage;
use App\Filament\Support\SettingsSearch;
use App\Models\Automation;
use App\Models\Event;
use App\Models\ExpenseClaim;
use App\Models\Person;
use App\Models\PublicForm;
use App\Models\Role;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\FourEyes;
use App\Support\Backup\RemoteBackup;
use App\Support\Install\Defaults;
use App\Support\Mail\Letters;
use App\Support\Mail\Newsletter;
use App\Support\People\Children;
use App\Support\Settings;
use App\Support\System\AutoUpdate;
use App\Support\System\SystemStatus;
use App\Support\System\Updater;
use Filament\Actions\Testing\TestAction;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * A switch stands directly above its own settings, and they are shown only while it is on: they appear and disappear as soon as it is flipped,
 * what is stored stays, what is typed elsewhere on the page stays as well, and a hidden field never stops the page from being saved.
 */
class SettingsBelowTheirSwitchTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('public_url', 'https://club.example.org');
        $this->partialMock(Updater::class, fn (MockInterface $mock) => $mock->shouldReceive('available')->andReturn(true)); // The tests may run in a container
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'ada@example.org');
        $this->actingAs($this->admin);
    }

    /** @param  Testable<GlobalSettingsPage>|Testable<AccountingSettingsPage>  $page */
    private function unsaved(Testable $page): bool
    {
        // As in the browser (floating "Save"): the data against the hash of what is saved.
        return md5((string) str((string) json_encode($page->get('data'), JSON_UNESCAPED_UNICODE))->replace('\\', '')) !== $page->get('savedDataHash');
    }

    /**
     * @param  class-string<GlobalSettingsPage|AccountingSettingsPage|OrganisationSettingsPage>  $class
     * @return list<string> the headings of the sections that are shown, in their order
     */
    private function sections(string $class): array
    {
        $page = Livewire::test($class)->instance();
        $this->assertInstanceOf(SettingsPage::class, $page);
        $headings = [];
        foreach ($page->form->getComponents() as $section) {
            $heading = $section instanceof Section ? $section->getHeading() : null;
            $headings[] = is_string($heading) ? $heading : '';
        }

        return $headings;
    }

    public function test_the_sections_are_in_their_order(): void
    {
        $this->assertSame(['On and off', 'Children and legal guardians', 'Further functions', 'System', 'Notifications and approvals', 'Automatic updates', 'Backups', 'AI assistants', 'Technical'],
            $this->sections(GlobalSettingsPage::class));
        $this->assertSame(['Use accounting', 'Expense claims', 'Retention of receipts'], $this->sections(AccountingSettingsPage::class));
        $this->assertSame(['Organisation', 'Logo and colour', 'Own events', 'Retention'], $this->sections(OrganisationSettingsPage::class));
    }

    public function test_the_days_and_the_time_of_the_updates_come_and_go_with_the_switch(): void
    {
        Settings::set('auto_update', '1');
        Settings::set('auto_update_days', '7');
        Settings::set('auto_update_time', '04:30');
        $page = Livewire::test(GlobalSettingsPage::class)->assertFormFieldIsVisible('auto_update_days')->assertFormFieldIsVisible('auto_update_time')
            ->assertSee('at 04:30 once it has been out for 7 days'); // the real values, not "this number of days"
        $page->set('data.auto_update', false)->assertNotified(__('switches.saved_off'))
            ->assertFormFieldIsHidden('auto_update_days')->assertFormFieldIsHidden('auto_update_time')->assertSee('shortly before 04:30')->assertNoRedirect();
        $this->assertSame(['0', '7', '04:30'], [Settings::get('auto_update'), Settings::get('auto_update_days'), Settings::get('auto_update_time')]);
        $page->set('data.auto_update', true)->assertFormFieldIsVisible('auto_update_days')->assertFormSet(['auto_update_days' => '7', 'auto_update_time' => '04:30']);
        $this->assertFalse($this->unsaved($page));
    }

    public function test_the_daily_look_for_new_versions_keeps_its_time_while_the_updates_are_off(): void
    {
        Settings::set('auto_update_time', '22:15');
        Livewire::test(GlobalSettingsPage::class)->set('data.auto_update', false)->call('save')->assertHasNoFormErrors();
        $this->assertSame('22:15', Settings::get('auto_update_time'));
        $this->assertSame([22, 15], AutoUpdate::timeOfDay());
    }

    public function test_what_is_typed_elsewhere_stays_and_what_was_typed_below_the_switch_is_forgotten(): void
    {
        Settings::set('auto_update', '1');
        $page = Livewire::test(GlobalSettingsPage::class)->set('data.approval_days', '9')->set('data.auto_update_days', 'nonsense')
            ->set('data.auto_update', false)->assertSet('data.approval_days', '9')->assertSet('data.auto_update_days', Settings::get('auto_update_days'));
        $this->assertTrue($this->unsaved($page), 'the approval days still wait for "Save"');
        $this->assertNull(Settings::get('approval_days'), 'flipping a switch saves nothing else');
        // The hidden field holds nothing invalid: the page can be saved.
        $page->call('save')->assertHasNoFormErrors();
        $this->assertSame(['9', '10'], [Settings::get('approval_days'), Settings::get('auto_update_days')]);
        $this->assertFalse($this->unsaved($page));
    }

    public function test_a_switch_that_changes_the_menu_waits_with_it_for_unsaved_fields(): void
    {
        $page = Livewire::test(GlobalSettingsPage::class)->set('data.approval_days', '9')
            ->set('data.'.Letters::SETTING, true)->assertSet('data.approval_days', '9')->assertSet('menuOutdated', true);
        $page->assertNoRedirect();
        $this->assertTrue(Letters::used());
        $page->set('data.auto_update', ! Settings::bool('auto_update'))->assertSet('menuOutdated', true); // another switch does not forget it
        $page->call('save', 'section-0')->assertNoRedirect(); // another section: something is still unsaved
        $page->call('save')->assertHasNoFormErrors()->assertRedirect(GlobalSettingsPage::getUrl());
        $this->assertSame('9', Settings::get('approval_days'));

        // Nothing unsaved: at once, as before.
        Livewire::test(GlobalSettingsPage::class)->set('data.'.Letters::SETTING, false)->assertActionMounted('confirmSwitch')->callMountedAction()->assertRedirect(GlobalSettingsPage::getUrl());
    }

    public function test_a_section_has_save_only_while_it_shows_a_field(): void
    {
        Settings::set('auto_update', '1');
        $key = fn (Testable $page): string => $this->saveOf($page, 'Automatic updates');
        $page = Livewire::test(GlobalSettingsPage::class);
        $save = $key($page);
        $this->assertStringContainsString($save, $page->html());
        $page->set('data.auto_update', false);
        $this->assertStringNotContainsString($save, $page->html());
        $this->assertStringContainsString($this->saveOf($page, 'Backups'), $page->html());
    }

    /**
     * The name of the "Save" of a section, as it stands in the page.
     *
     * @param  Testable<GlobalSettingsPage>  $page
     */
    private function saveOf(Testable $page, string $heading): string
    {
        $instance = $page->instance();
        $this->assertInstanceOf(SettingsPage::class, $instance);
        $section = collect($instance->form->getComponents())->first(fn (mixed $c): bool => $c instanceof Section && $c->getHeading() === $heading);
        $this->assertInstanceOf(Section::class, $section);

        return 'save_'.$section->getKey(isAbsolute: false);
    }

    public function test_the_age_of_the_own_login_is_saved_by_administrators_only(): void
    {
        Livewire::test(GlobalSettingsPage::class)->set('data.min_login_age', 12)->call('save')->assertHasNoFormErrors();
        $this->assertSame('12', Settings::get('min_login_age'));

        // The board edits the organisation, not the age (before, it was on that page).
        $board = Person::factory()->create();
        $board->roleAssignments()->create(['role_id' => Role::query()->where('key', 'board')->value('id')]);
        $this->actingAs(self::loginAddress($board->id, 'board@example.org'));
        Livewire::test(OrganisationSettingsPage::class)->set('data.min_login_age', 6)->call('save')->assertHasNoFormErrors();
        $this->assertSame('12', Settings::get('min_login_age'));
        $this->get(GlobalSettingsPage::getUrl())->assertForbidden();
    }

    public function test_switched_off_children_hide_the_age_and_keep_it(): void
    {
        Settings::set('min_login_age', '13');
        Settings::set(Children::SETTING, '0');
        $page = Livewire::test(GlobalSettingsPage::class)->assertFormFieldIsHidden('min_login_age')->assertDontSee(__('people.children_content.action'));
        $page->set('data.approval_days', '5')->call('save')->assertHasNoFormErrors();
        $this->assertSame('13', Settings::get('min_login_age'));
    }

    public function test_the_copy_outside_the_server_needs_a_passphrase_and_says_so(): void
    {
        // Off: only the number of backups and the passphrase, which also encrypts a download.
        $page = Livewire::test(GlobalSettingsPage::class)->assertFormFieldIsHidden('backup_remote_url')->assertFormFieldIsHidden('backup_remote_password')
            ->assertFormFieldIsVisible('backup_passphrase')->assertFormFieldIsVisible('backup_keep')->assertDontSee(__('system.backup.remote_incomplete'));
        $page->set('data.'.RemoteBackup::ENABLED, true)->assertFormFieldIsVisible('backup_remote_url')->assertSee(__('system.backup.remote_incomplete'));
        $this->assertTrue(RemoteBackup::enabled());
        $this->assertFalse(RemoteBackup::configured(), 'on, but nothing to send it to');
        $this->assertSame(__('system.backup.remote_incomplete_elsewhere'), $this->remoteCheck()['detail'] ?? null);

        // An address alone is refused with the field that is missing.
        $page->set('data.backup_remote_url', 'https://storage.example.org/dav')->call('save')->assertHasFormErrors(['backup_passphrase' => 'required']);
        $this->assertSame('', RemoteBackup::url());
        $page->set('data.backup_passphrase', 'correct horse battery')->call('save')->assertHasNoFormErrors()->assertDontSee(__('system.backup.remote_incomplete'));
        $this->assertTrue(RemoteBackup::configured());
        // The secret is not kept in the page; empty, it stays as it is.
        $page->assertSet('data.backup_passphrase', null)->set('data.backup_remote_user', 'camp')->call('save')->assertHasNoFormErrors();
        $this->assertSame('correct horse battery', RemoteBackup::secret('backup_passphrase'));

        // Off again: asked first, nothing is forgotten, no copy is sent.
        $page->set('data.'.RemoteBackup::ENABLED, false)->assertActionMounted('confirmSwitch')->callMountedAction()->assertFormFieldIsHidden('backup_remote_url');
        $this->assertFalse(RemoteBackup::configured());
        $this->assertSame(['https://storage.example.org/dav', 'correct horse battery'], [RemoteBackup::url(), RemoteBackup::secret('backup_passphrase')]);
        $page->set('data.'.RemoteBackup::ENABLED, true);
        $this->assertTrue(RemoteBackup::configured(), 'complete: it works again at once');
    }

    public function test_an_address_without_a_passphrase_from_before_is_named(): void
    {
        Settings::set('backup_remote_url', 'https://storage.example.org/dav');
        Settings::set(RemoteBackup::ENABLED, '0');
        Livewire::test(GlobalSettingsPage::class)->assertSee(__('system.backup.remote_no_passphrase'))->assertFormFieldIsHidden('backup_remote_url');
        $this->get('/admin/backups')->assertOk()->assertSee(__('system.backup.remote_no_passphrase_elsewhere'));
        $check = $this->remoteCheck();
        $this->assertSame(['warning', __('system.backup.remote_no_passphrase_elsewhere')], [$check['status'] ?? null, $check['detail'] ?? null]);
    }

    public function test_a_passphrase_entered_after_the_update_leads_to_a_copy_only_with_a_yes(): void
    {
        // As the update leaves it: an address, no passphrase, the copy off. The report names both steps.
        Settings::set('backup_remote_url', 'https://storage.example.org/dav');
        Settings::set(RemoteBackup::ENABLED, '0');
        foreach (['de' => ['„Kopie außerhalb des Servers“ einschalten', 'Passphrase eintragen'], 'en' => ['switch on “Copy outside the server”', 'enter a passphrase']] as $locale => $steps) {
            foreach ($steps as $step) {
                $this->assertStringContainsString($step, (string) __('system.upgrade_report.backup_remote_without_passphrase', [], $locale));
            }
        }

        // Only the passphrase entered: Kasmin asks, with the address. "No": still off, and the page, the backups and the status say so.
        $page = Livewire::test(GlobalSettingsPage::class)->set('data.backup_passphrase', 'correct horse battery')->call('save')
            ->assertActionMounted('offerRemoteBackup');
        $page->assertHasNoErrors();
        $this->assertStringContainsString('https://storage.example.org/dav', (string) __('system.backup.remote_offer_text', ['url' => RemoteBackup::url()]));
        $this->assertFalse(RemoteBackup::enabled(), 'never by itself');
        $page->unmountAction()->assertSee(__('system.backup.remote_ready'))->assertDontSee(__('system.backup.remote_no_passphrase'));
        $this->assertFalse(RemoteBackup::configured());
        $this->get('/admin/backups')->assertOk()->assertSee(__('system.backup.remote_ready_elsewhere'));
        $this->assertSame(__('system.backup.remote_ready_elsewhere'), $this->remoteCheck()['detail'] ?? null);

        // "Yes", also with the "Save" of the section: a working copy.
        $page = Livewire::test(GlobalSettingsPage::class)->set('data.backup_passphrase', 'another horse battery')
            ->callAction(TestAction::make('save_section-4')->schemaComponent('section-4'))->assertActionMounted('offerRemoteBackup')->callMountedAction()
            ->assertSet('data.'.RemoteBackup::ENABLED, true)->assertDontSee(__('system.backup.remote_ready'));
        $this->assertTrue(RemoteBackup::configured());
        $this->assertFalse($this->unsaved($page));

        // Without an address the passphrase is only for downloads, and with the copy on there is nothing to ask.
        Livewire::test(GlobalSettingsPage::class)->set('data.backup_passphrase', 'a third horse battery')->call('save')->assertActionNotMounted('offerRemoteBackup');
        Settings::set(RemoteBackup::ENABLED, '0');
        Settings::set('backup_remote_url', '');
        Livewire::test(GlobalSettingsPage::class)->set('data.backup_passphrase', 'a third horse battery')->call('save')->assertActionNotMounted('offerRemoteBackup')
            ->assertDontSee(__('system.backup.remote_ready'));
    }

    public function test_undo_does_not_promise_a_change_of_the_menu_that_is_right_already(): void
    {
        $token = fn (): string => (string) array_key_last((array) session('kasmin.undo', []));
        $page = Livewire::test(GlobalSettingsPage::class)->set('data.approval_days', '9')->set('data.'.Letters::SETTING, true)->assertSet('menuOutdated', true);
        $page->call('undoSwitch', $token())->assertNotified(Notification::make()->title(__('switches.undone'))->success())->assertSet('menuOutdated', false);
        $page->call('save')->assertHasNoFormErrors()->assertNoRedirect();

        // The page was loaded with the new menu, and something is typed before "Undo": then the menu does change.
        Settings::set(Letters::SETTING, '0');
        Livewire::test(GlobalSettingsPage::class)->set('data.'.Letters::SETTING, true)->assertRedirect(GlobalSettingsPage::getUrl());
        $undo = $token();
        Livewire::test(GlobalSettingsPage::class)->set('data.approval_days', '8')->call('undoSwitch', $undo)
            ->assertNotified(Notification::make()->title(__('switches.undone'))->body(__('switches.menu_later'))->success())->assertSet('menuOutdated', true);
    }

    /** @return array<string, mixed> */
    private function remoteCheck(): array
    {
        return (array) collect(app(SystemStatus::class)->checks())->firstWhere('key', 'backup_remote');
    }

    public function test_expense_claims_have_their_settings_below_them(): void
    {
        $page = Livewire::test(AccountingSettingsPage::class)->assertFormFieldIsVisible(Accounting::EXPENSES)
            ->assertFormFieldIsHidden(FourEyes::SETTING)->assertFormFieldIsHidden('retention_ibans')->assertFormFieldIsVisible('retention_receipts');
        Accounting::setExpenses(true, 'test');
        Livewire::test(AccountingSettingsPage::class)->assertFormFieldIsVisible(FourEyes::SETTING)->assertFormFieldIsVisible('retention_ibans');
        // Off again, but an IBAN copy of a paid claim is still there: the nightly run deletes it, so its switch stays to be seen.
        Accounting::setExpenses(false, 'test');
        ExpenseClaim::query()->create(['person_id' => $this->admin->id, 'date' => '2027-01-05', 'amount_cents' => 1200, 'purpose' => 'Paper', 'status' => 'paid', 'iban' => 'AT483200000012345864', 'paid_at' => now()]);
        Livewire::test(AccountingSettingsPage::class)->assertFormFieldIsHidden(FourEyes::SETTING)->assertFormFieldIsVisible('retention_ibans');
        $page->assertOk();
    }

    public function test_funds_appear_with_the_cost_centres_that_name_them(): void
    {
        $this->assertFalse(Accounting::costCenters());
        Livewire::test(AccountingSettingsPage::class)->assertFormFieldIsHidden('use_funds')->assertSee(__('accounting.switch.cost_centers_funds'));
        Accounting::setCostCenters(true, 'test');
        Livewire::test(AccountingSettingsPage::class)->assertFormFieldIsVisible('use_funds');
    }

    public function test_the_invoice_settings_say_what_sends_the_reminders(): void
    {
        $automation = Automation::query()->where('action', 'payment_reminders')->sole();
        $link = 'href="'.AutomationResource::getUrl('edit', ['record' => $automation]).'"';
        $text = fn (string $state): string => (string) __('admin.settings.reminders_by.'.$state, ['name' => $automation->label()]);
        Livewire::test(InvoiceSettingsPage::class)->assertSee($text('confirm'))->assertSeeHtml($link);
        $automation->update(['mode' => 'automatic']);
        Livewire::test(InvoiceSettingsPage::class)->assertSee($text('automatic'));
        $automation->update(['active' => false]);
        Livewire::test(InvoiceSettingsPage::class)->assertSee($text('off'));

        // Who may not see the automations gets the state without a link to a page that is closed.
        $treasurer = Person::factory()->create();
        $treasurer->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        $this->actingAs(self::loginAddress($treasurer->id, 'toni@example.org'));
        $page = Livewire::test(InvoiceSettingsPage::class)->assertSee($text('off'));
        $this->assertSame(AutomationResource::canAccess(), str_contains($page->html(), __('admin.settings.reminders_by.link')));
        $automation->delete();
        Livewire::test(InvoiceSettingsPage::class)->assertOk();
    }

    public function test_a_public_form_asks_for_the_newsletter_only_where_that_has_an_effect(): void
    {
        $form = PublicForm::query()->create(['slug' => 'join', 'kind' => 'application', 'title' => 'Join', 'active' => true, 'ask_newsletter' => true]);
        $edit = fn () => Livewire::test(ListPublicForms::class)->mountTableAction('edit', $form);
        $edit()->assertFormFieldIsHidden('ask_newsletter');
        $edit()->setTableActionData(['title' => 'Join us'])->callMountedTableAction()->assertHasNoTableActionErrors();
        $this->assertTrue($form->refresh()->ask_newsletter, 'what is stored stays');

        $news = PublicForm::query()->create(['slug' => 'news', 'kind' => 'newsletter', 'title' => 'News', 'active' => true]);
        Newsletter::configure(true, $news->id, 'test');
        $this->assertTrue(Newsletter::asks($form));
        $edit()->assertFormFieldIsVisible('ask_newsletter');
        Settings::set('newsletter_ask', '0');
        $edit()->assertFormFieldIsHidden('ask_newsletter');
    }

    public function test_a_sibling_discount_says_that_it_does_nothing_without_children(): void
    {
        $event = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-07-01', 'ends_at' => '2027-07-08', 'status' => 'open', 'sibling_mode' => 'staggered', 'sibling_amount_cents' => 2500]);
        $hint = __('admin.finance.sibling_no_effect');
        Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()])->assertDontSee($hint);
        Settings::set(Children::SETTING, '0');
        Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()])->assertSee($hint)->assertFormFieldIsVisible('sibling_amount_cents');
    }

    public function test_the_search_offers_only_what_is_shown(): void
    {
        $fields = fn (): array => array_column(SettingsSearch::index(), 'field');
        Settings::set('auto_update', '0');
        $before = $fields();
        $this->assertContains(__('system.backup.remote'), $before);
        foreach (['system.auto_update.time', 'system.backup.url', 'newsletter.ask', 'accounting.switch.funds', 'accounting.expenses.settings.four_eyes'] as $hidden) {
            $this->assertNotContains(__($hidden), $before, $hidden);
        }
        Settings::set('auto_update', '1');
        Settings::set(RemoteBackup::ENABLED, '1');
        Settings::set(Newsletter::ENABLED, '1');
        Settings::set('use_cost_centers', '1');
        Settings::set(Accounting::EXPENSES, '1');
        $after = $fields();
        foreach (['system.auto_update.time', 'system.backup.url', 'newsletter.ask', 'accounting.switch.funds', 'accounting.expenses.settings.four_eyes'] as $shown) {
            $this->assertContains(__($shown), $after, $shown);
        }
        // Every link into the settings names a section that is there.
        $sections = array_column(SettingsSearch::index(), 'section');
        parse_str((string) parse_url(RemoteBackup::settingsUrl(), PHP_URL_FRAGMENT), $fragment);
        $this->assertContains($fragment['in'] ?? null, $sections);
        $this->assertContains($fragment['find'] ?? null, $after);
    }
}

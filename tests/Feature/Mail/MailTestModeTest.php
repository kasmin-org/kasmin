<?php

namespace Tests\Feature\Mail;

use App\Filament\Pages\GlobalSettingsPage;
use App\Filament\Resources\MailAccounts\Pages\EditMailAccount;
use App\Models\AuditEvent;
use App\Models\MailAccount;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\Mail\Sender;
use App\Support\Settings;
use App\Support\System\SystemStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Feedback round 02e, item 6: the mail test mode moved from the global settings to the page "Mail sending" (mail account)
 * and is a toggle; the address appears only while it is on, and is then required and a valid address. An address stored
 * before is the test mode switched on with that address; the yellow bar and the system status stay.
 */
class MailTestModeTest extends TestCase
{
    use RefreshDatabase;

    private MailAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($person->id, 'admin@example.org'))->withSession(['two_factor_passed' => true]);
        $this->account = MailAccount::query()->create(['name' => 'Standard', 'is_default' => true, 'delivery' => 'smtp', 'smtp_host' => 'smtp.example.org', 'smtp_port' => 465, 'smtp_encryption' => 'ssl']);
    }

    private function page(): mixed
    {
        return Livewire::test(EditMailAccount::class, ['record' => $this->account->id])
            ->fillForm(['from_name' => 'Example Camp', 'from_address' => 'office@example.org']);
    }

    public function test_the_toggle_shows_the_address_and_needs_a_valid_one(): void
    {
        // N5: on the mail page a switch that takes effect at once, with the address in its dialog.
        $page = Livewire::test(EditMailAccount::class, ['record' => $this->account->id])->assertFormSet(['mail_test_mode' => false])->assertFormFieldDoesNotExist('mail_test_address')
            ->set('data.mail_test_mode', true)->assertActionMounted('switchValues');
        $page->setActionData(['mail_test_address' => null])->callMountedAction()->assertHasActionErrors(['mail_test_address' => 'required'])
            ->setActionData(['mail_test_address' => 'not an address'])->callMountedAction()->assertHasActionErrors(['mail_test_address' => 'email']);
        $this->assertNull(Sender::testAddress());
        $page->setActionData(['mail_test_address' => 'test@example.org'])->callMountedAction()->assertHasNoActionErrors()->assertNotified(__('switches.saved_on'))
            ->assertSee('everything to test@example.org');
        $this->assertSame('test@example.org', Sender::testAddress());
        $this->assertSame(1, AuditEvent::query()->where('action', 'settings.updated')->where('meta->section', 'mail')->count());

        // While it is on: the yellow bar on every page and the warning in the system status.
        $this->get('/admin')->assertSee('Test mode: all mails go to test@example.org.');
        $this->assertSame(['warning', 'test@example.org'], collect(app(SystemStatus::class)->checks())->where('key', 'test_mode')->map(fn ($c) => [$c['status'], $c['detail']])->first());

        // Off (after a short question): the address is no longer used (only remembered for switching it on again, 46B), no bar, no warning.
        Livewire::test(EditMailAccount::class, ['record' => $this->account->id])->assertFormSet(['mail_test_mode' => true])
            ->set('data.mail_test_mode', false)->assertActionMounted('confirmSwitch')->callMountedAction()->assertNotified(__('switches.saved_off'));
        $this->assertNull(Sender::testAddress());
        $this->assertSame('', Settings::get('mail_test_address'));
        $this->get('/admin')->assertDontSee('Test mode: all mails go to');
        $this->assertNull(collect(app(SystemStatus::class)->checks())->firstWhere('key', 'test_mode'));

        // Saving the rest of the page leaves the test mode as it is.
        $this->page()->call('save')->assertHasNoFormErrors();
        $this->assertNull(Sender::testAddress());
    }

    /** 46B: switched off, the address is remembered: switching on again offers it; it is not used while off. */
    public function test_the_address_is_remembered_when_the_test_mode_is_switched_off(): void
    {
        $on = function (?string $address = null): void {
            $page = Livewire::test(EditMailAccount::class, ['record' => $this->account->id])->set('data.mail_test_mode', true)->assertActionMounted('switchValues');
            if ($address !== null) {
                $page->setActionData(['mail_test_address' => $address]);
            }
            $page->callMountedAction()->assertHasNoActionErrors();
        };
        $off = fn () => Livewire::test(EditMailAccount::class, ['record' => $this->account->id])->set('data.mail_test_mode', false)->callMountedAction();
        $on('test@example.org');
        $off();
        $this->assertNull(Sender::testAddress());
        $this->get('/admin')->assertDontSee('Test mode: all mails go to');

        Livewire::test(EditMailAccount::class, ['record' => $this->account->id])->assertFormSet(['mail_test_mode' => false])
            ->set('data.mail_test_mode', true)->assertActionDataSet(['mail_test_address' => 'test@example.org']);
        $on();
        $this->assertSame('test@example.org', Sender::testAddress());

        // Another address ("change" while on) is the one remembered next time.
        Livewire::test(EditMailAccount::class, ['record' => $this->account->id])->mountAction('switchValues', ['key' => 'mail_test_mode'])
            ->setActionData(['mail_test_address' => 'other@example.org'])->callMountedAction()->assertHasNoActionErrors();
        $off();
        Livewire::test(EditMailAccount::class, ['record' => $this->account->id])->set('data.mail_test_mode', true)->assertActionDataSet(['mail_test_address' => 'other@example.org']);
        $this->assertNull(Sender::testAddress());
    }

    public function test_an_address_stored_before_is_the_toggle_switched_on(): void
    {
        Settings::set('mail_test_address', 'old@example.org');
        Livewire::test(EditMailAccount::class, ['record' => $this->account->id])->assertFormSet(['mail_test_mode' => true])->assertSee('everything to old@example.org');
        $this->assertSame('old@example.org', Sender::testAddress());
    }

    public function test_the_global_settings_no_longer_have_the_field(): void
    {
        Settings::set('mail_test_address', 'old@example.org');
        Livewire::test(GlobalSettingsPage::class)->assertFormFieldDoesNotExist('mail_test_address')->call('save')->assertHasNoFormErrors();
        $this->assertSame('old@example.org', Sender::testAddress(), 'saving the global settings keeps the test mode');
    }

    public function test_only_administrators_see_and_change_it(): void
    {
        Settings::set('mail_test_address', 'old@example.org');
        $role = Role::query()->create(['key' => 'mail_admin', 'name' => 'Mail settings', 'is_admin' => true, 'permissions' => ['mail_settings' => 'edit']]);
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => $role->id]);
        $this->actingAs(self::loginAddress($person->id, 'mail@example.org'))->withSession(['two_factor_passed' => true]);
        Livewire::test(EditMailAccount::class, ['record' => $this->account->id])->assertFormFieldHidden('mail_test_mode')
            ->fillForm(['from_name' => 'Example Camp', 'from_address' => 'office@example.org'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('old@example.org', Sender::testAddress());
    }

    public function test_the_address_never_reaches_the_page_of_somebody_else(): void
    {
        Settings::set('mail_test_address', 'old@example.org');
        $role = Role::query()->create(['key' => 'mail_admin', 'name' => 'Mail settings', 'is_admin' => true, 'permissions' => ['mail_settings' => 'edit']]);
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => $role->id]);
        $this->actingAs(self::loginAddress($person->id, 'mail@example.org'))->withSession(['two_factor_passed' => true]);
        // The state of the form goes to the browser (Livewire), also for a hidden section.
        $page = Livewire::test(EditMailAccount::class, ['record' => $this->account->id]);
        $this->assertEmpty($page->instance()->data['mail_test_address'] ?? null);
        $this->assertEmpty($page->instance()->data['mail_test_mode'] ?? null);
        $this->assertStringNotContainsString('old@example.org', $page->html());
    }
}

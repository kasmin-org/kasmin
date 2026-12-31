<?php

namespace Tests\Feature\System;

use App\Filament\Pages\GlobalSettingsPage;
use App\Filament\Pages\InvoiceSettingsPage;
use App\Filament\Pages\OrganisationSettingsPage;
use App\Filament\Resources\ApiTokens\Pages\ListApiTokens;
use App\Filament\Resources\Events\Pages\CreateEvent;
use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\People\Pages\ViewPerson;
use App\Filament\Resources\People\RelationManagers\RolesRelationManager;
use App\Filament\Resources\PublicForms\Pages\ListPublicForms;
use App\Filament\Support\FieldChecks;
use App\Filament\Support\SettingsPage;
use App\Models\ApiToken;
use App\Models\Event;
use App\Models\Person;
use App\Models\PublicForm;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Support\Automations\Approvals;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\TextInput;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\MessageBag;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Where an end is optional there is a tick beside the value: without it "no end" is stored, whatever stands in the
 * hidden field, and the value comes back when it is ticked again; with it the value is required.
 */
class OptionalEndTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'admin@example.org');
    }

    public function test_a_token_without_a_tick_has_no_end_and_with_a_tick_needs_one(): void
    {
        $this->actingAs($this->admin);
        $data = ['name' => 'Script', 'scopes' => ['people:read']];

        $page = Livewire::test(ListApiTokens::class)->mountAction('create')
            ->assertSet('mountedActions.0.data.expires_at_limited', true)
            ->setActionData($data + ['expires_at_limited' => true, 'expires_at' => null])->callMountedAction()->assertHasActionErrors(['expires_at' => 'required']);
        $page->setActionData(['expires_at' => '2030-01-01', 'expires_at_limited' => false])->assertMountedActionModalSee(__('api.no_end'))
            ->assertSet('mountedActions.0.data.expires_at', '2030-01-01')->callMountedAction()->assertHasNoActionErrors();

        $this->assertNull(ApiToken::query()->sole()->expires_at);
    }

    public function test_the_box_for_ai_assistants_is_locked_while_no_ai_may_work(): void
    {
        $this->actingAs($this->admin);
        Settings::set('ai_processing', 'none');

        Livewire::test(ListApiTokens::class)->mountAction('create')->assertFormFieldDisabled('mcp')->assertMountedActionModalSee(__('api.mcp_off'))
            ->setActionData(['name' => 'Script', 'scopes' => ['people:read'], 'mcp' => true])->callMountedAction()->assertHasNoActionErrors();
        $this->assertFalse(ApiToken::query()->sole()->mcp);
    }

    public function test_a_role_has_no_end_until_one_is_ticked(): void
    {
        $this->actingAs($this->admin);
        $person = Person::factory()->create();
        $role = Role::query()->where('key', 'board')->sole();
        $page = ['ownerRecord' => $person, 'pageClass' => ViewPerson::class];

        Livewire::test(RolesRelationManager::class, $page)->mountTableAction('create')
            ->assertSet('mountedActions.0.data.ends_on_limited', false)->assertMountedActionModalSee(__('roles.no_end'))
            ->setTableActionData(['role_id' => $role->id, 'ends_on' => '2030-01-01'])->callMountedTableAction()->assertHasNoTableActionErrors();
        $assignment = RoleAssignment::query()->where('person_id', $person->id)->sole();
        $this->assertNull($assignment->ends_on);

        Livewire::test(RolesRelationManager::class, $page)->callTableAction('edit', $assignment, data: ['ends_on_limited' => true, 'ends_on' => '2030-01-01'])
            ->assertHasNoTableActionErrors();
        $this->assertSame(1, DB::table('role_assignments')->where('id', $assignment->id)->whereDate('ends_on', '2030-01-01')->count());
        Livewire::test(RolesRelationManager::class, $page)->mountTableAction('edit', $assignment)
            ->assertSet('mountedActions.0.data.ends_on_limited', true)
            ->setTableActionData(['ends_on_limited' => false])->callMountedTableAction()->assertHasNoTableActionErrors();
        $this->assertNull($assignment->refresh()->ends_on);
    }

    public function test_the_times_of_an_event_that_are_not_chosen_are_not_stored_and_not_checked(): void
    {
        $this->actingAs($this->admin);
        $form = Livewire::test(CreateEvent::class)->fillForm(['title' => 'Trip', 'starts_at' => '2027-06-05 09:00', 'ends_at' => '2027-06-05 18:00', 'roles' => []]);
        // Both hidden values would be refused (the end before the opening): neither counts.
        $form->set('data.registration_opens_at', '2027-07-01 08:00')->set('data.registration_closes_at', '2027-01-01 08:00')
            ->set('data.answers_until', '2027-06-01')->call('create')->assertHasNoFormErrors();
        $event = Event::query()->where('title', 'Trip')->sole();
        $this->assertNull($event->registration_opens_at);
        $this->assertNull($event->answers_until);
        $this->assertEquals($event->starts_at, $event->registration_closes_at);

        $edit = Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()])
            ->assertSet('data.registration_opens_at_limited', false)->assertSet('data.registration_closes_at_limited', '0')->assertSet('data.answers_until_limited', '0');
        $edit->set('data.registration_opens_at_limited', true)->call('save')->assertHasFormErrors(['registration_opens_at' => 'required']);
        // Opening after the start, while the registration closes with the start.
        $edit->set('data.registration_opens_at', '2027-07-01 08:00')->call('save')->assertHasFormErrors(['registration_opens_at']);
        $edit->set('data.registration_opens_at', '2027-03-01 08:00')->set('data.registration_closes_at_limited', '1')->set('data.registration_closes_at', '2027-02-01 08:00')
            ->call('save')->assertHasFormErrors(['registration_closes_at']);
        $edit->set('data.registration_closes_at', '2027-05-01 08:00')->set('data.answers_until_limited', '1')->set('data.answers_until', '2027-05-20')->call('save')->assertHasNoFormErrors();
        $this->assertSame('2027-05-20', $event->refresh()->answers_until?->toDateString());
        $edit->set('data.answers_until_limited', '0')->assertSet('data.answers_until', '2027-05-20')->call('save')->assertHasNoFormErrors();
        $this->assertNull($event->refresh()->answers_until);
    }

    public function test_a_price_keeps_its_days_only_with_their_tick(): void
    {
        $this->actingAs($this->admin);
        $event = Event::query()->create(['title' => 'Trip', 'starts_at' => '2027-06-05 09:00', 'ends_at' => '2027-06-05 18:00']);
        $event->roles()->create(['role_key' => 'kid', 'name' => 'Kid', 'kind' => 'participant', 'registered_by' => 'self']);
        $price = $event->prices()->create(['role_key' => 'kid', 'price_cents' => 900, 'until_date' => '2027-03-01']);
        $item = 'data.prices.record-'.$price->id;

        Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()])
            ->assertSet($item.'.from_date_limited', false)->assertSet($item.'.until_date_limited', true)
            ->set($item.'.until_date_limited', false)->call('save')->assertHasNoFormErrors();
        $this->assertNull($price->refresh()->until_date);
    }

    /** 0 days is a limit of its own – the day the event begins – and not "always", unlike the periods of the settings. */
    public function test_an_instalment_is_always_refundable_without_the_tick(): void
    {
        $this->actingAs($this->admin);
        $event = Event::query()->create(['title' => 'Trip', 'starts_at' => '2027-06-05 09:00', 'ends_at' => '2027-06-05 18:00']);
        [$always, $limited] = array_map(fn (?int $days) => $event->installments()->create(['key' => 'i'.$days, 'label' => 'Part '.$days, 'kind' => 'fixed', 'amount_cents' => 100, 'refundable' => true, 'refund_until_days' => $days]), [null, 0]);
        $path = fn (int $id): string => 'data.installments.record-'.$id.'.refund_until_days';

        $page = Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()])->assertSet($path($always->id).'_limited', false)->assertSet($path($limited->id).'_limited', true);
        $page->set($path($always->id).'_limited', true)->call('save')->assertHasFormErrors(['installments.record-'.$always->id.'.refund_until_days' => 'required']);
        $page->set($path($always->id), '14')->set($path($limited->id).'_limited', false)->call('save')->assertHasNoFormErrors();
        $this->assertSame([14, null], [$always->refresh()->refund_until_days, $limited->refresh()->refund_until_days]);
    }

    public function test_a_public_form_compares_its_two_days_only_when_both_are_ticked(): void
    {
        $this->actingAs($this->admin);
        $data = ['kind' => 'signup', 'title' => 'Join', 'slug' => 'join', 'min_age' => 18, 'opens_at' => '2027-07-01 08:00', 'closes_at' => '2027-03-01 08:00'];

        Livewire::test(ListPublicForms::class)->callAction('create', data: $data + ['opens_at_limited' => true, 'closes_at_limited' => true])
            ->assertHasActionErrors(['closes_at']);
        Livewire::test(ListPublicForms::class)->callAction('create', data: $data + ['closes_at_limited' => true])->assertHasNoActionErrors();
        $form = PublicForm::query()->where('slug', 'join')->sole();
        $this->assertNull($form->opens_at);
        $this->assertNotNull($form->closes_at);
    }

    public function test_never_is_stored_as_nought_and_shown_as_no_tick(): void
    {
        $this->actingAs($this->admin);
        Settings::set('retention_mail_years', '0');

        Livewire::test(OrganisationSettingsPage::class)->assertSet('data.retention_mail_years_limited', false)->assertSee(__('admin.settings.mail_never'))
            ->assertSet('data.audit_ip_days_limited', true)
            ->set('data.audit_ip_days_limited', false)->set('data.retention_mail_years_limited', true)->set('data.retention_mail_years', '3')
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame(['3', '0'], [Settings::get('retention_mail_years'), Settings::get('audit_ip_days')]);

        Livewire::test(OrganisationSettingsPage::class)->set('data.retention_mail_years', '')->call('save')->assertHasFormErrors(['retention_mail_years' => 'required']);
    }

    public function test_the_summary_of_approvals_and_the_reminders_can_be_switched_off_and_stay_off(): void
    {
        $this->actingAs($this->admin);
        Settings::set('public_url', 'https://club.example.org');

        Livewire::test(GlobalSettingsPage::class)->assertSet('data.approval_summary_time_limited', true)
            ->set('data.approval_summary_time_limited', false)->call('save')->assertHasNoFormErrors();
        $this->assertSame('', Settings::get('approval_summary_time'));
        $this->assertSame([], Approvals::summaryTimes());
        Livewire::test(GlobalSettingsPage::class)->assertSet('data.approval_summary_time_limited', false)->assertSee(__('admin.settings.approval_summary_off'));

        Livewire::test(InvoiceSettingsPage::class)->set('data.invoice_reminder_days_before_limited', false)->set('data.invoice_overdue_days_limited', false)
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame(['0', ''], [Settings::get('invoice_reminder_days_before'), Settings::get('invoice_overdue_days')]);
        $this->assertSame([], Settings::intList('invoice_overdue_days'));
    }

    public function test_a_tick_with_day_0_is_refused_and_says_what_to_do(): void
    {
        $this->actingAs($this->admin);
        foreach (['0', '0, 0', '0,7'] as $days) {
            Livewire::test(InvoiceSettingsPage::class)->set('data.invoice_overdue_days', $days)->call('save')->assertHasFormErrors(['invoice_overdue_days'])->assertSee(__('admin.settings.overdue_zero'));
        }
        $this->assertSame([7, 21], Settings::intList('invoice_overdue_days'), 'as before');
        Livewire::test(InvoiceSettingsPage::class)->set('data.invoice_reminder_days_before', '0')->call('save')->assertHasFormErrors(['invoice_reminder_days_before' => 'min'])
            ->assertSee(__('admin.optional.min', ['field' => __('admin.settings.reminder_before'), 'min' => 1]));
        // Without the tick, what stands in the field does not matter; 10 and 20 are no zero.
        Livewire::test(InvoiceSettingsPage::class)->set('data.invoice_overdue_days', '0')->set('data.invoice_overdue_days_limited', false)->call('save')->assertHasNoFormErrors();
        Livewire::test(InvoiceSettingsPage::class)->set('data.invoice_overdue_days_limited', true)->set('data.invoice_overdue_days', '10, 20')->call('save')->assertHasNoFormErrors();
        $this->assertSame([10, 20], Settings::intList('invoice_overdue_days'));
    }

    /** The messages a field has already stay beside those of the tick, on the server and in the browser. */
    public function test_the_messages_of_the_field_stay(): void
    {
        $this->actingAs($this->admin);
        $said = [__('check.days'), __('admin.settings.overdue_zero'), __('admin.optional.required', ['field' => __('admin.settings.overdue_days')])];
        foreach (['7;21' => $said[0], '0,7' => $said[1], '' => $said[2]] as $days => $message) {
            $page = Livewire::test(InvoiceSettingsPage::class)->set('data.invoice_overdue_days', $days)->call('save');
            $this->assertInstanceOf(MessageBag::class, $errors = $page->errors());
            $this->assertSame([$message], $errors->get('data.invoice_overdue_days'), $days);
        }
        $checks = $this->checks(InvoiceSettingsPage::class, 'invoice_overdue_days');
        $this->assertEqualsCanonicalizing($said, array_column($checks, 2));
        $this->assertContains(__('check.times'), array_column($this->checks(GlobalSettingsPage::class, 'approval_summary_time'), 2));
        $page = Livewire::test(GlobalSettingsPage::class)->set('data.approval_summary_time_limited', true)->set('data.approval_summary_time', '25:00')->call('save');
        $this->assertInstanceOf(MessageBag::class, $errors = $page->errors());
        $this->assertSame([__('check.times')], $errors->get('data.approval_summary_time'));
        // The browser says the smallest number and what to do without one.
        $this->assertContains(['min', '1', __('admin.optional.min', ['field' => __('admin.settings.reminder_before'), 'min' => ':min'])], $this->checks(InvoiceSettingsPage::class, 'invoice_reminder_days_before'));
    }

    /**
     * What the browser checks at the field.
     *
     * @param  class-string<SettingsPage>  $page
     * @return list<array<int, mixed>>
     */
    private function checks(string $page, string $field): array
    {
        $live = Livewire::test($page)->instance();
        $this->assertInstanceOf(SettingsPage::class, $live);
        $input = collect($live->form->getFlatFields(withHidden: true))->first(fn (Field $input): bool => $input instanceof TextInput && $input->getName() === $field);
        $this->assertInstanceOf(Field::class, $input);

        return FieldChecks::of($input)['r'] ?? [];
    }

    public function test_emptying_them_over_rest_switches_them_off(): void
    {
        $this->withToken(ApiToken::issue($this->admin, 'test', ['settings:write'])['plain'])->patchJson('/api/v1/settings', ['approval_summary_time' => null, 'invoice_reminder_days_before' => null, 'invoice_overdue_days' => null])
            ->assertOk()->assertJsonPath('data.approval_summary_time', '')->assertJsonPath('data.invoice_overdue_days', '')->assertJsonPath('data.invoice_reminder_days_before', '0');
        $this->assertSame([], Approvals::summaryTimes());
        $this->assertSame(0, Settings::int('invoice_reminder_days_before'));
    }
}

<?php

namespace Tests\Feature\Reports;

use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\Refunds\RefundResource;
use App\Livewire\SystemNotificationsPopup;
use App\Models\Event;
use App\Models\Person;
use App\Models\PublicForm;
use App\Models\PublicSubmission;
use App\Models\Role;
use App\Support\Events\Registrations;
use App\Support\Install\Defaults;
use App\Support\Reports\DashboardData;
use App\Support\System\SystemNotifications;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Package N9b (GUI review 12/2026): the dashboard shows what is to do today (G25) with the warnings first, no empty tiles
 * (G15), no abbreviations (G22) and links to the registrations (G26); the system notices are one line on the other pages
 * and come back after "Remind me later" (G24); numbers in the menu say what they count (G23); the tabs of a section of the
 * finance stand below the title (G21).
 */
class DashboardTodayTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $admin = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($admin->id, 'alex@example.org');
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        Cache::put('kasmin.system_check', true, 600); // the checks of the system are not part of this test
    }

    public function test_only_what_is_to_do_today_with_the_warnings_first(): void
    {
        $this->get('/admin')->assertOk()->assertSee('To do today')->assertSee('All done – nothing is waiting.')
            ->assertDontSee('Registrations of the last 7 days')->assertDontSee('Forms for events');

        $form = PublicForm::query()->where('kind', 'signup')->sole();
        PublicSubmission::query()->create(['public_form_id' => $form->id, 'token_hash' => hash('sha256', 'x'), 'status' => 'pending', 'expires_at' => now()->addDay(),
            'data' => ['first_name' => 'Ben', 'last_name' => 'Birch', 'email' => 'ben@example.org', 'values' => []]]);
        $event = Event::query()->create(['title' => 'Camp 2027', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open',
            'registration_closes_at' => '2027-03-04 18:00']);
        $event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 20]);
        $this->assertSame([['text' => 'Registration closes in 3 days: Camp 2027', 'event' => $event->id]], app(DashboardData::class)->warnings());

        $html = (string) $this->get('/admin')->assertOk()->assertSee('Submissions to review')->assertSee('Everything else is done.')
            ->assertDontSee('All done – nothing is waiting.')->assertDontSee('Possible duplicate entries')->getContent();
        $this->assertLessThan(strpos($html, 'data-todo="submissions"'), strpos($html, 'data-warning'), 'the warning comes first');
        $this->assertStringContainsString(EventResource::getUrl('registrations', ['record' => $event]), $html);

        // G15, G22, G26: the tile of the event – no dash for no registration, the roles written out, the way to the registrations.
        $this->get('/admin')->assertSee('No registration yet.');
        $child = Person::factory()->create(['first_name' => 'Ann', 'last_name' => 'Ash', 'birth_date' => '2016-05-01']);
        app(Registrations::class)->register($event, $child, 'child');
        $event->roles()->create(['role_key' => 'team', 'name' => 'Team']);
        $this->get('/admin')->assertSee('Child: 1 of 20 places')->assertSee('Team: 0')->assertDontSee('1/20')->assertSeeHtml('data-registrations-link');
    }

    public function test_system_notices_are_one_line_outside_the_dashboard_and_come_back_after_remind_me_later(): void
    {
        $service = app(SystemNotifications::class);
        $cron = $service->raise('cron_missing', 'danger', ['en' => 'Cron job not configured', 'de' => 'Cronjob fehlt'], ['en' => 'No cron job.', 'de' => 'Kein Cronjob.']);
        Livewire::test(SystemNotificationsPopup::class)->assertSeeHtml('data-system-notifications-compact')->assertSee('1 system notice open')->assertSee('System status');
        Livewire::test(SystemNotificationsPopup::class, ['dashboard' => true])->assertDontSeeHtml('data-system-notifications-compact')->assertSee('Cron job not configured')
            ->assertSee('Remind me later');

        $service->dismiss($cron, $this->admin);
        $this->assertFalse($service->openFor($this->admin)->contains('key', 'cron_missing'));
        $this->travel(SystemNotifications::REMIND_AFTER_DAYS + 1)->days();
        $this->assertTrue($service->openFor($this->admin)->contains('key', 'cron_missing'), 'back after a week while the cause is not fixed');
    }

    public function test_numbers_in_the_menu_say_what_they_count_and_the_finance_tabs_stand_below_the_title(): void
    {
        $this->assertNull(PaymentResource::getNavigationBadgeTooltip());
        $this->assertSame('3 payments to assign', trans_choice('admin.badges.payments', 3, ['count' => 3]));
        $this->assertSame('1 refund is waiting', trans_choice('admin.badges.refunds', 1, ['count' => 1]));
        $this->assertNull(RefundResource::getNavigationBadgeTooltip());

        $html = (string) $this->get(PaymentResource::getUrl('index'))->assertOk()->getContent();
        $this->assertGreaterThan(strpos($html, 'fi-header-heading'), strpos($html, 'data-finance-tabs'), 'below the title, like normal tabs');
    }
}

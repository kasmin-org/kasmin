<?php

namespace Tests\Feature\Accounting;

use App\Filament\Pages\AccountingReportsPage;
use App\Filament\Resources\Accounts\Pages\ChartOfAccounts;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\ActivePeriod;
use App\Support\Accounting\Periods;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Package 19b: the booking period people work in stands at the top of the menu of the accounting; another one is chosen for the
 * session, the overview, the reports and the bookings open with it, and a period in the past is marked with a warning.
 */
class ActivePeriodTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-15 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        Cache::put('kasmin.system_check', true, 600);
    }

    private function person(string $role): Person
    {
        $person = Person::factory()->create(['locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return self::loginAddress($person->id, $role.'@example.org');
    }

    private function login(string $role): Person
    {
        $person = $this->person($role);
        $this->actingAs($person)->withSession(['two_factor_passed' => true]);

        return $person;
    }

    /** @return array{0: Period, 1: Period} */
    private function periods(): array
    {
        return [app(Periods::class)->create('2026', '2026-01-01', '2026-12-31'), app(Periods::class)->create('2027', '2027-01-01', '2027-12-31')];
    }

    /** Follow-up N1 (180): the standard is the earliest period that is not closed – the year still to be finished comes first. */
    public function test_the_menu_shows_the_earliest_period_not_closed(): void
    {
        [$old] = $this->periods();
        $this->login('administrator');
        $this->get('/admin/journal-entries')->assertOk()->assertSeeHtml('data-period-name>2026<')->assertSeeHtml('data-period-past')
            ->assertSee('To the current period 2027');
        $old->forceFill(['status' => 'closed'])->save();
        $this->get('/admin/journal-entries')->assertOk()->assertSeeHtml('data-active-period')->assertSee('Booking period')
            ->assertSeeHtml('data-period-name>2027<')->assertDontSeeHtml('data-period-past');
        // All closed: the latest one.
        Period::query()->update(['status' => 'closed']);
        $this->assertSame('2027', ActivePeriod::standard()?->name);
        // Only in the area Accounting.
        $this->get('/admin/people')->assertOk()->assertDontSeeHtml('data-active-period');
    }

    public function test_a_period_in_the_past_is_marked_and_the_pages_open_with_it(): void
    {
        [$old, $current] = $this->periods();
        $old->forceFill(['status' => 'closed'])->save(); // the standard is 2027 (N1, 180)
        $this->login('treasurer');
        $this->from('/admin/accounts')->post('/admin/accounting/active-period/'.$old->id)->assertRedirect('/admin/accounts');
        $this->assertSame($old->id, session(ActivePeriod::SESSION));
        $this->get('/admin/accounts')->assertOk()->assertSeeHtml('data-period-name>2026<')->assertSeeHtml('data-period-past')
            ->assertSee('This period is over (until '.Carbon::parse('2026-12-31')->isoFormat('L').')')->assertSee('To the current period 2027');

        Livewire::test(ChartOfAccounts::class)->assertSet('period', $old->id);
        // The reports end on the last day of a period in the past.
        Livewire::test(AccountingReportsPage::class)->assertSet('period', $old->id)->assertSet('from', '2026-01-01')->assertSet('to', '2026-12-31')->assertSet('day', '2026-12-31');

        // Back to the current one: the session forgets the choice.
        $this->from('/admin/accounts')->post('/admin/accounting/active-period/'.$current->id)->assertRedirect('/admin/accounts');
        $this->assertNull(session(ActivePeriod::SESSION));
        $this->get('/admin/accounts')->assertOk()->assertSeeHtml('data-period-name>2027<')->assertDontSeeHtml('data-period-past');
    }

    public function test_only_roles_of_the_finance_switch_the_period(): void
    {
        [$old] = $this->periods();
        $old->forceFill(['status' => 'closed'])->save(); // not the standard (N1, 180)
        $auditor = $this->person('auditor');
        $this->login('camp_leader');
        $this->post('/admin/accounting/active-period/'.$old->id)->assertForbidden();
        $this->assertNull(session(ActivePeriod::SESSION));

        $this->actingAs($auditor); // reading is enough: the choice only changes what is shown
        $this->post('/admin/accounting/active-period/'.$old->id)->assertRedirect();
        $this->assertSame($old->id, session(ActivePeriod::SESSION));
        $this->post('/admin/accounting/active-period/999999')->assertNotFound();
    }

    public function test_without_a_period_for_today_the_menu_says_so(): void
    {
        app(Periods::class)->create('2026', '2026-01-01', '2026-12-31');
        $auditor = $this->person('auditor');
        $this->login('administrator');
        $this->get('/admin/accounts')->assertOk()->assertSeeHtml('data-period-name>2026<')->assertSeeHtml('data-period-past')
            ->assertSee('There is no period for today yet')->assertSee('Create period')->assertSeeHtml('/admin/periods?action=create');

        $this->actingAs($auditor); // may not create one: no link
        $this->get('/admin/accounts')->assertOk()->assertSee('There is no period for today yet')->assertDontSee('Create period');
    }

    public function test_without_any_period_and_without_accounting(): void
    {
        $this->login('administrator');
        $this->get('/admin/invoices')->assertOk()->assertSeeHtml('data-period-none')->assertSee('There is no booking period yet');

        Settings::set('use_accounting', '0');
        $this->get('/admin/invoices')->assertOk()->assertDontSeeHtml('data-active-period');
    }

    /** Review of package 19b: a period that has not begun yet opened the reports up to today – before its first day, so they were empty. */
    public function test_review_p19b_a_period_that_has_not_begun_opens_the_reports_with_its_whole_time(): void
    {
        $this->periods();
        $next = app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        $this->login('treasurer');
        $this->post('/admin/accounting/active-period/'.$next->id)->assertRedirect();
        Livewire::test(AccountingReportsPage::class)->assertSet('period', $next->id)->assertSet('from', '2028-01-01')->assertSet('to', '2028-12-31')
            ->assertSet('day', '2028-12-31');
        $this->get('/admin/accounts')->assertOk()->assertSeeHtml('data-period-name>2028<')->assertDontSeeHtml('data-period-past');
    }
}

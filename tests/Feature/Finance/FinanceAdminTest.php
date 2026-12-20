<?php

namespace Tests\Feature\Finance;

use App\Filament\Pages\InvoiceSettingsPage;
use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\Events\RelationManagers\ParticipationsRelationManager;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\MembershipTypes\Pages\ManageMembershipTypes;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Filament\Resources\Refunds\Pages\ListRefunds;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\MembershipType;
use App\Models\Participation;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Refund;
use App\Models\Role;
use App\Support\Events\Registrations;
use App\Support\Finance\Billing;
use App\Support\Finance\Invoices;
use App\Support\Finance\Reminders;
use App\Support\Install\Defaults;
use App\Support\People\Guardianships;
use App\Support\Settings;
use App\Support\System\CronTasks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class FinanceAdminTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    private Person $guardian;

    private Participation $participation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-01-15 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->event = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open',
            'cancellation_fee_cents' => 1500, 'cancellation_text' => 'Our conditions']);
        $this->event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 40, 'price_cents' => 45000]);
        $this->event->installments()->create(['key' => 'deposit', 'label' => 'Deposit', 'kind' => 'fixed', 'amount_cents' => 10000, 'due_days' => 14, 'refundable' => false, 'sort' => 1]);
        $this->event->installments()->create(['key' => 'balance', 'label' => 'Balance', 'kind' => 'rest', 'due_date' => '2027-06-01', 'refundable' => true, 'refund_until_days' => 30, 'sort' => 2]);
        $this->guardian = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash', 'birth_date' => '1985-01-01']);
        $this->guardian->contactPoints()->create(['type' => 'email', 'value' => 'alex@example.org']);
        $child = Person::factory()->create(['first_name' => 'Ann', 'last_name' => 'Ash', 'birth_date' => '2015-01-01']);
        app(Guardianships::class)->add($child, $this->guardian, 'admin');
        $this->participation = app(Registrations::class)->register($this->event, $child, 'child');
    }

    private function actAs(string $role): Person
    {
        auth()->forgetUser(); // roles are assigned by the system here
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);
        $user = self::loginAddress($person->id, $role.'@example.org');
        $this->actingAs($user);

        return $user;
    }

    private function issued(string $key): Invoice
    {
        $installment = $this->event->installments()->where('key', $key)->firstOrFail();
        app(Invoices::class)->draftRun($this->event->fresh() ?? $this->event, $installment);

        return app(Invoices::class)->issue(Invoice::query()->where('installment_key', $key)->where('status', 'draft')->firstOrFail());
    }

    public function test_pages_are_open_for_finance_roles_only(): void
    {
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actAs('treasurer');
        foreach (['/admin/refunds', '/admin/membership-types', '/admin/events/'.$this->event->id.'/edit', '/admin/payments'] as $page) {
            $this->withSession(['two_factor_passed' => true])->get($page)->assertOk();
        }
    }

    public function test_pages_are_closed_for_leaders(): void
    {
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actAs('leader');
        $this->withSession(['two_factor_passed' => true])->get('/admin')->assertOk();
        foreach (['/admin/refunds', '/admin/membership-types', '/admin/payments'] as $page) {
            $this->get($page)->assertForbidden();
        }
    }

    public function test_reduced_place_is_for_finance_roles_and_changes_the_price(): void
    {
        $component = fn () => Livewire::test(ParticipationsRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class]);
        $this->actAs('treasurer');
        $component()->callTableAction('price', $this->participation, data: ['price' => '50', 'reason' => 'social reasons'])->assertHasNoTableActionErrors();
        $fresh = $this->participation->fresh() ?? $this->participation;
        $this->assertSame(5000, $fresh->price_cents);
        $this->assertSame(5000, app(Billing::class)->price($this->event, $fresh));

        $component()->callTableAction('price', $this->participation, data: ['price' => '50', 'reason' => null])->assertHasTableActionErrors(['reason']);
        $component()->callTableAction('price', $this->participation, data: ['price' => '', 'reason' => ''])->assertHasNoTableActionErrors();
        $this->assertNull($this->participation->fresh()?->price_cents);

        $this->actAs('leader');
        $component()->assertTableActionHidden('price', $this->participation);
    }

    /** Follow-up N1 (175B): an amount with three decimal places is refused in the forms, as over REST – not rounded. */
    public function test_n1_ambiguous_amounts_are_refused_in_the_forms(): void
    {
        $component = fn () => Livewire::test(ParticipationsRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class]);
        $this->actAs('treasurer');
        $component()->callTableAction('price', $this->participation, data: ['price' => '0.125', 'reason' => 'social reasons'])->assertHasTableActionErrors(['price']);
        $this->assertNull($this->participation->fresh()?->price_cents);
        $invoice = $this->issued('deposit');
        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])->callAction('payment', data: ['amount' => '12.345', 'paid_on' => '2027-01-15', 'method' => 'bank'])
            ->assertHasActionErrors(['amount']);
        $this->assertSame(0, $invoice->refresh()->paid_cents);
        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])->callAction('payment', data: ['amount' => '12.30', 'paid_on' => '2027-01-15', 'method' => 'bank'])
            ->assertHasNoActionErrors();
        $this->assertSame(1230, $invoice->refresh()->paid_cents);
    }

    public function test_cancelling_needs_a_reason_and_is_not_possible_through_the_status_form(): void
    {
        $this->actAs('administrator');
        $component = fn () => Livewire::test(ParticipationsRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class]);
        $component()->callTableAction('edit', $this->participation, data: ['status' => 'cancelled'])->assertHasTableActionErrors(['status']);
        $component()->callTableAction('cancel', $this->participation, data: ['reason' => ''])->assertHasTableActionErrors(['reason']);
        $component()->callTableAction('cancel', $this->participation, data: ['reason' => 'moved away'])->assertHasNoTableActionErrors();
        $fresh = $this->participation->fresh();
        $this->assertSame('cancelled', $fresh?->status);
        $this->assertSame('moved away', $fresh->cancel_reason);
        $this->assertNotNull($fresh->cancelled_at);
    }

    public function test_split_credit_and_refund_through_the_admin_interface(): void
    {
        $this->actAs('treasurer');
        $deposit = $this->issued('deposit');
        $balance = $this->issued('balance');
        $payment = Payment::query()->create(['amount_cents' => 46000, 'paid_on' => '2027-01-14', 'method' => 'bank', 'match' => 'unmatched', 'payer_name' => 'Alex Ash', 'iban' => 'DE89370400440532013000']);

        Livewire::test(ListPayments::class)->callTableAction('split', $payment, data: ['parts' => [
            ['invoice_id' => $deposit->id, 'amount' => '100'], ['invoice_id' => $balance->id, 'amount' => '350'],
        ]])->assertHasNoTableActionErrors();
        $this->assertSame('paid', $deposit->fresh()?->status);
        $this->assertSame('paid', $balance->fresh()?->status);
        $rest = Payment::query()->whereNull('invoice_id')->sole();
        $this->assertSame(1000, $rest->amount_cents);
        $this->assertSame(46000, (int) Payment::query()->sum('amount_cents'));

        Livewire::test(ListPayments::class)->callTableAction('refund', $rest, data: ['reason' => 'too much'])->assertHasNoTableActionErrors();
        $refund = Refund::query()->sole();
        $this->assertSame('DE89370400440532013000', $refund->iban);
        Livewire::test(ListRefunds::class)->assertCanSeeTableRecords([$refund])->callTableAction('done', $refund, data: ['on' => '2027-01-15'])->assertHasNoTableActionErrors();
        $this->assertSame('done', $refund->fresh()?->status);
        $this->assertSame('refunded', $rest->fresh()?->match);
    }

    public function test_auditor_sees_refunds_but_cannot_change_them(): void
    {
        $credit = Payment::query()->create(['amount_cents' => 1000, 'paid_on' => '2027-01-14', 'method' => 'bank', 'match' => 'credit']);
        $refund = Refund::query()->create(['payment_id' => $credit->id, 'amount_cents' => 1000, 'reason' => 'x']);
        $this->actAs('auditor');
        Livewire::test(ListRefunds::class)->assertCanSeeTableRecords([$refund])->assertTableActionHidden('done', $refund)->assertTableActionHidden('keep', $refund);
        Livewire::test(ListPayments::class)->assertTableActionHidden('refund', $credit)->assertTableActionHidden('use_credit', $credit);
    }

    public function test_membership_type_fee(): void
    {
        $this->actAs('treasurer');
        $type = MembershipType::query()->create(['key' => 'club', 'name' => 'Club', 'pays_fee' => true, 'sort' => 50]);
        Livewire::test(ManageMembershipTypes::class)->callTableAction('edit', $type, data: ['fee_cents' => '25.50', 'pays_fee' => true, 'name' => 'Club'])->assertHasNoTableActionErrors();
        $this->assertSame(2550, $type->fresh()?->fee_cents);
    }

    public function test_numbers_per_year_need_the_year_in_the_format(): void
    {
        $this->actAs('treasurer');
        Settings::set('invoice_number_format', 'R{number}');
        // N5: a switch with a value – switching on opens the dialog with a format proposed that has {year}.
        $page = Livewire::test(InvoiceSettingsPage::class)->set('data.invoice_number_per_year', true)->assertActionMounted('switchValues')
            ->assertActionDataSet(['invoice_number_format' => '{year}-R{number}'])
            ->setActionData(['invoice_number_format' => 'R{number}'])->callMountedAction()->assertHasActionErrors(['invoice_number_format']);
        $this->assertFalse(Settings::bool('invoice_number_per_year'));
        $page->setActionData(['invoice_number_format' => '{year}-{number}'])->callMountedAction()->assertHasNoActionErrors()->assertSet('data.invoice_number_format', '{year}-{number}');
        $this->assertTrue(Settings::bool('invoice_number_per_year'));
        // The form below keeps the rule: with numbers per year the format needs {year}.
        $page->set('data.invoice_number_format', 'R{number}')->call('save', 'section-1')->assertHasFormErrors(['invoice_number_format']);
        $this->assertSame('2027-1', $this->issued('deposit')->number);
    }

    public function test_reminder_fee_is_off_by_default_and_an_own_invoice_otherwise(): void
    {
        Settings::set('invoice_overdue_days', '7,21');
        $invoice = $this->issued('deposit');
        $reminders = app(Reminders::class);
        $this->travelTo(Carbon::parse('2027-02-06 12:00'));
        $this->assertTrue($reminders->send($invoice, 'overdue', -7));
        $this->assertSame(1, Invoice::query()->count());

        Settings::set('invoice_overdue_fees', '0;5,50');
        $this->assertSame(0, $reminders->feeCents(7));
        $this->assertSame(550, $reminders->feeCents(21));
        $this->assertTrue($reminders->send($invoice, 'overdue', -21));
        $fee = Invoice::query()->where('fee_for_id', $invoice->id)->sole();
        $this->assertSame([550, 'issued'], [$fee->total_cents, $fee->status]);
        $this->assertFalse($reminders->send($invoice, 'overdue', -21), 'each reminder only once');
        $this->assertTrue($reminders->send($fee, 'overdue', -21));
        $this->assertSame(2, Invoice::query()->count(), 'no fee on a fee');
        $this->assertSame(10000, $invoice->fresh()?->total_cents);
    }

    /** The fees belong to the days as they were entered, whatever their order: 21 first means the first fee is the one after 21 days. */
    public function test_a_reminder_fee_belongs_to_the_day_at_the_same_place_of_the_list(): void
    {
        Settings::set('invoice_overdue_days', '21, 7');
        Settings::set('invoice_overdue_fees', '0;5');
        $reminders = app(Reminders::class);
        $this->assertSame([500, 0], [$reminders->feeCents(7), $reminders->feeCents(21)], '21 → 0, 7 → 5.00');
        Settings::set('invoice_overdue_days', '0,7,21');
        Settings::set('invoice_overdue_fees', '1;2;3');
        $this->assertSame([200, 300, 0], [$reminders->feeCents(7), $reminders->feeCents(21), $reminders->feeCents(14)], 'a day that is no reminder keeps its place in the list');
        Settings::set('invoice_overdue_fees', '1');
        $this->assertSame(0, $reminders->feeCents(21), 'no fee entered for it');
    }

    /** What kasmin:invoices:remind really does, and its description says so: nothing calls it, and it asks nobody. */
    public function test_the_command_for_reminders_queues_at_once_and_is_no_part_of_the_cron_job(): void
    {
        Settings::set('invoice_overdue_days', '7,21');
        $invoice = $this->issued('deposit');
        $this->travelTo(Carbon::parse('2027-02-20 12:00'));
        $this->assertSame(0, Artisan::call('kasmin:invoices:remind'));
        $this->assertStringContainsString('Reminders queued: 1', Artisan::output());
        $this->assertSame(1, DB::table('invoice_reminders')->where('invoice_id', $invoice->id)->count(), 'queued without an approval');
        $this->assertNull(CronTasks::find('kasmin:invoices:remind'));
        $description = Artisan::all()['kasmin:invoices:remind']->getDescription();
        $this->assertStringContainsString('without an approval', $description);
        $this->assertStringNotContainsString('scheduler', $description);
    }

    public function test_no_reminders_while_the_event_is_cancelled(): void
    {
        Settings::set('invoice_overdue_days', '7,21');
        Settings::set('invoice_overdue_fees', '0;5,50');
        $invoice = $this->issued('deposit');
        $reminders = app(Reminders::class);
        $this->travelTo(Carbon::parse('2027-02-20 12:00'));
        $this->assertCount(1, $reminders->pending());

        // Cancelled: the dialog names the open invoice, and neither reminders nor reminder fees go out; the invoice stays.
        $this->actAs('board');
        Livewire::test(EditEvent::class, ['record' => $this->event->getRouteKey()])->mountAction('cancel_event')->assertMountedActionModalSee('one open invoice')
            ->setActionData(['confirm' => 'cancel'])->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame('cancelled', $this->event->refresh()->status);
        $this->assertSame([], $reminders->pending());
        $this->assertFalse($reminders->send($invoice->refresh(), 'overdue', -21));
        $this->assertSame(1, Invoice::query()->count(), 'no reminder fee');
        $this->assertSame('issued', $invoice->refresh()->status);

        // It takes place after all: the reminders go on.
        Livewire::test(EditEvent::class, ['record' => $this->event->getRouteKey()])->callAction('reinstate_event', data: ['status' => 'open'])->assertHasNoActionErrors();
        $this->assertCount(1, $reminders->pending());
        $this->assertTrue($reminders->send($invoice->refresh(), 'overdue', -21));
    }

    public function test_portal_shows_the_cancellation_conditions_before_cancelling(): void
    {
        $user = self::loginAddress($this->guardian->id, 'alex@example.org');
        $child = $this->participation->person ?? $this->guardian;
        $this->actingAs($user)->get(route('portal.child', $child->public_id))->assertOk()
            ->assertSee('Our conditions')->assertSee('Deposit: not refundable.')->assertSee('Balance: refundable until 2 July 2027.')->assertSee('Cancellation fee: '.Invoice::money(1500));
        $this->travelTo(Carbon::parse('2027-07-03 12:00'));
        $this->actingAs($user)->get(route('portal.child', $child->public_id))->assertSee('Balance: no longer refundable.');
    }
}

<?php

namespace Tests\Feature\Finance;

use App\Models\Automation;
use App\Models\Event;
use App\Models\Group;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\MembershipType;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Refund;
use App\Models\Role;
use App\Support\Automations\Engine;
use App\Support\Events\Registrations;
use App\Support\Finance\Billing;
use App\Support\Finance\Corrections;
use App\Support\Finance\Credits;
use App\Support\Finance\Invoices;
use App\Support\Finance\MembershipFees;
use App\Support\Finance\Payments;
use App\Support\Install\Defaults;
use App\Support\People\Guardianships;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/** Price 450, deposit 100 (not refundable), balance 350 with sibling discount 20 per position (cap 3). */
class FinanceRulesTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    private Person $guardian;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-01-15 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->event = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open',
            'sibling_mode' => 'staggered', 'sibling_amount_cents' => 2000, 'sibling_cap_position' => 3]);
        $this->event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 40, 'price_cents' => 45000]);
        $this->event->installments()->create(['key' => 'deposit', 'label' => 'Deposit', 'kind' => 'fixed', 'amount_cents' => 10000, 'due_days' => 14, 'refundable' => false, 'discounts_apply' => false, 'sort' => 1]);
        $this->event->installments()->create(['key' => 'balance', 'label' => 'Balance', 'kind' => 'rest', 'due_date' => '2027-06-01', 'refundable' => true, 'refund_until_days' => 30, 'discounts_apply' => true, 'sort' => 2]);
        $this->guardian = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash', 'birth_date' => '1985-01-01']);
        $this->guardian->contactPoints()->create(['type' => 'email', 'value' => 'alex@example.org']);
    }

    private function child(string $name, string $birth): Participation
    {
        $child = Person::factory()->create(['first_name' => $name, 'last_name' => 'Ash', 'birth_date' => $birth]);
        app(Guardianships::class)->add($child, $this->guardian, 'admin');

        return Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $child->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);
    }

    private function invoice(string $installment): Invoice
    {
        $event = Event::query()->findOrFail($this->event->id);
        app(Invoices::class)->draftRun($event, $event->installments()->where('key', $installment)->firstOrFail());

        return app(Invoices::class)->issue(Invoice::query()->where('installment_key', $installment)->where('status', 'draft')->firstOrFail());
    }

    private function corrected(Invoice $invoice): ?Invoice
    {
        return app(Corrections::class)->correct(Event::query()->findOrFail($this->event->id), $invoice, 'changed');
    }

    private function cents(Invoice $invoice): int
    {
        return (int) Invoice::query()->whereKey($invoice->id)->value('paid_cents');
    }

    private function state(Invoice $invoice): string
    {
        return (string) Invoice::query()->whereKey($invoice->id)->value('status');
    }

    public function test_prices_by_age_and_date_and_reduced_places(): void
    {
        $this->event->prices()->create(['role_key' => 'child', 'max_age' => 9, 'price_cents' => 40000, 'sort' => 1]);
        $this->event->prices()->create(['role_key' => 'child', 'until_date' => '2027-01-31', 'price_cents' => 43000, 'sort' => 2]);
        $young = $this->child('Ann', '2018-08-02'); // 8 at the start
        $early = $this->child('Ben', '2015-01-01');
        $late = $this->child('Cat', '2014-01-01');
        $late->forceFill(['registered_at' => '2027-03-01'])->save();
        $free = $this->child('Dan', '2013-01-01');
        $free->forceFill(['price_cents' => 6000, 'price_reason' => 'social'])->save();
        $event = Event::query()->with('roles', 'installments', 'prices')->findOrFail($this->event->id);
        $billing = app(Billing::class);
        $this->assertSame([40000, 43000, 45000, 6000], array_map(fn ($p) => $billing->price($event, $p->load('person')), [$young, $early, $late, $free]));

        // The reduced place (60) never costs more than 60 in total: deposit 60, balance 0.
        $base = fn (string $key) => $billing->base($event, $event->installments->firstWhere('key', $key) ?? throw new RuntimeException, $free);
        $this->assertSame([6000, 0], [$base('deposit'), $base('balance')]);
    }

    /** Found by the replay of two real years: the team got deposit invoices although it takes part for free. */
    public function test_who_takes_part_for_free_gets_no_invoice_and_free_places_no_invoice_over_zero(): void
    {
        $this->event->roles()->create(['role_key' => 'staff', 'name' => 'Team', 'kind' => 'team', 'capacity' => null, 'registered_by' => 'admin']);
        $team = Person::factory()->create(['first_name' => 'Toby', 'last_name' => 'Team', 'birth_date' => '1995-01-01']);
        $team->contactPoints()->create(['type' => 'email', 'value' => 'toby@example.org']);
        $staff = Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $team->id, 'role_key' => 'staff', 'status' => 'registered', 'registered_at' => now()]);
        $paying = $this->child('Ann', '2016-01-01');
        $free = $this->child('Ben', '2015-01-01');
        $free->forceFill(['price_cents' => 0, 'price_reason' => 'social'])->save();

        $event = Event::query()->with('roles', 'installments', 'prices')->findOrFail($this->event->id);
        $deposit = $event->installments->firstWhere('key', 'deposit') ?? throw new RuntimeException;
        $this->assertSame(0, app(Billing::class)->base($event, $deposit, $staff->load('person')));

        foreach (['deposit', 'balance'] as $key) {
            app(Invoices::class)->draftRun($event, $event->installments->firstWhere('key', $key) ?? throw new RuntimeException);
        }
        $invoices = Invoice::query()->with('lines')->get();
        $this->assertCount(2, $invoices, 'only the paying legal guardian, nothing for the team');
        $this->assertSame(0, $invoices->filter(fn (Invoice $i) => $i->lines->contains('person_id', $team->id))->count());
        $lines = $invoices->firstWhere('installment_key', 'deposit')->lines ?? collect();
        $this->assertSame([10000, 0], [$lines->firstWhere('person_id', $paying->person_id)?->amount_cents, $lines->firstWhere('person_id', $free->person_id)?->amount_cents], 'the free place stays visible with 0');

        // A payer whose only child has a free place gets no invoice over 0.
        $paying->update(['status' => 'cancelled']);
        Invoice::query()->get()->each(fn (Invoice $i) => $i->lines()->delete() && $i->delete());
        $this->assertSame(0, app(Invoices::class)->draftRun($event, $deposit));
    }

    public function test_issued_invoices_cannot_be_changed_or_deleted(): void
    {
        $this->child('Ann', '2016-01-01');
        $invoice = $this->invoice('deposit');
        foreach ([
            fn () => $invoice->forceFill(['total_cents' => 1])->save(),
            fn () => Invoice::query()->findOrFail($invoice->id)->lines()->firstOrFail()->forceFill(['amount_cents' => 1])->save(),
            fn () => Invoice::query()->findOrFail($invoice->id)->delete(),
        ] as $change) {
            try {
                $change();
                $this->fail('an issued invoice was changed');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('cannot', $e->getMessage());
            }
        }
        $this->assertSame(10000, (int) Invoice::query()->whereKey($invoice->id)->value('total_cents'));
    }

    public function test_overpayment_becomes_a_credit_with_refund_proposal(): void
    {
        $this->child('Ann', '2016-01-01');
        $invoice = $this->invoice('deposit');
        app(Payments::class)->record($invoice, 13000, Carbon::now());
        $this->assertSame(['paid', 10000], [$this->state($invoice), $this->cents($invoice)]);
        $credit = Payment::query()->where('match', 'credit')->firstOrFail();
        $this->assertSame([3000, $this->guardian->id], [$credit->amount_cents, $credit->payer_id], 'the credit belongs to the payer of the invoice (R22)');
        $refund = Refund::query()->firstOrFail();
        $this->assertSame([3000, 'proposed', $this->guardian->id], [$refund->amount_cents, $refund->status, $refund->payer_id]);
        $this->assertSame(13000, (int) Payment::query()->sum('amount_cents'), 'no money appears or disappears');

        // Used for the next invoice: the proposal is gone.
        $balance = $this->invoice('balance');
        app(Credits::class)->useFor($credit, $balance);
        $this->assertSame(['partially_paid', 3000], [$this->state($balance), $this->cents($balance)]);
        $this->assertSame('declined', $refund->refresh()->status);
        $this->expectException(RuntimeException::class);
        app(Credits::class)->markRefunded($refund, Carbon::now());
    }

    public function test_one_transfer_for_several_invoices(): void
    {
        $this->child('Ann', '2016-01-01');
        $deposit = $this->invoice('deposit');
        $balance = $this->invoice('balance');
        $csv = (string) tempnam(sys_get_temp_dir(), 'bank');
        file_put_contents($csv, "Date;Amount;Text\n15.01.2027;450,00;{$deposit->reference} und {$balance->reference}\n");
        $mapping = ['date' => 0, 'amount' => 1, 'reference' => 2];
        $result = app(Payments::class)->import($csv, 'bank.csv', $mapping);
        $this->assertSame(1, $result['matched']);
        $this->assertSame(['paid', 'paid'], [$this->state($deposit), $this->state($balance)]);
        $this->assertSame(45000, (int) Payment::query()->sum('amount_cents'));
        $this->assertSame(1, app(Payments::class)->import($csv, 'bank.csv', $mapping)['duplicates'], 'the split transfer is still recognised');
        unlink($csv);
    }

    public function test_invoice_number_is_not_found_inside_a_longer_number(): void
    {
        $this->child('Ann', '2016-01-01');
        $invoice = $this->invoice('deposit');
        $payment = Payment::query()->create(['amount_cents' => 10000, 'paid_on' => now(), 'reference' => 'invoice R12', 'match' => 'unmatched']);
        $this->assertNull(app(Payments::class)->match($payment)[0]);
        $payment->forceFill(['reference' => 'Rechnung '.$invoice->number.' danke'])->save();
        $this->assertTrue(app(Payments::class)->match($payment)[1]);
    }

    /** The days of the reminder before the due date are the setting of the invoices: an event has none of its own. */
    public function test_an_event_has_no_reminder_days_of_its_own(): void
    {
        $this->assertFalse(Schema::hasColumn('events', 'reminder_days_before'));
    }

    /** The payment confirms the place; what follows (the groups) is an own automation on the status "confirmed". */
    public function test_payment_confirms_the_place_and_an_own_automation_changes_groups(): void
    {
        $applications = Group::query()->create(['name' => 'Applications', 'kind' => 'manual']);
        $camp = Group::query()->create(['name' => 'Camp 2027', 'kind' => 'manual']);
        $this->event->installments()->where('key', 'deposit')->firstOrFail()->update(['confirms_place' => true]);
        Automation::query()->create(['name' => 'Confirmed to camp', 'action' => 'custom', 'trigger' => 'on_status', 'trigger_config' => ['statuses' => ['confirmed']], 'mode' => 'automatic', 'active' => true,
            'config' => ['target' => ['source' => 'subject'], 'steps' => [['type' => 'add_group', 'group_id' => $camp->id], ['type' => 'remove_group', 'group_id' => $applications->id]]]]);
        $ann = $this->child('Ann', '2016-01-01');
        $person = Person::query()->findOrFail($ann->person_id);
        $person->groups()->attach($applications->id);
        $invoice = $this->invoice('deposit');
        app(Payments::class)->record($invoice, 4000, Carbon::now());
        $this->assertSame('registered', Participation::query()->whereKey($ann->id)->value('status'));
        app(Payments::class)->record($invoice, 6000, Carbon::now());
        $this->assertSame('confirmed', Participation::query()->whereKey($ann->id)->value('status'));
        $this->assertSame(['Camp 2027'], $person->groups()->pluck('name')->all());
    }

    public function test_cancelled_sibling_is_corrected_with_credit_note_new_invoice_and_refund(): void
    {
        $this->child('Ann', '2014-01-01');
        $ben = $this->child('Ben', '2016-01-01');
        $this->child('Cat', '2017-01-01');
        $deposit = $this->invoice('deposit');
        $balance = $this->invoice('balance');
        $this->assertSame([30000, 99000], [$deposit->total_cents, $balance->total_cents], '350 + 330 + 310');
        app(Payments::class)->record($balance, 99000, Carbon::now());

        app(Registrations::class)->cancel($ben->load('event'), 'ill'); // 198 days before: balance refundable, deposit not
        $proposals = app(Corrections::class)->proposals(Event::query()->findOrFail($this->event->id));
        $this->assertSame([[$balance->id, 99000, 68000]], array_map(fn ($p) => [$p['invoice']->id, $p['old'], $p['new']], $proposals), '350 + 330; the deposit stays');
        $this->assertSame('paid', $this->state($balance), 'nothing changes without a decision');

        $new = $this->corrected($balance);
        $this->assertNotNull($new);
        $this->assertSame([68000, 68000, 'paid'], [$new->total_cents, $new->paid_cents, $new->status]);
        $this->assertSame('corrected', $this->state($balance));
        $credit = Invoice::query()->where('type', 'credit_note')->firstOrFail();
        $this->assertSame([-99000, $balance->id], [$credit->total_cents, $credit->corrects_id]);
        $refund = Refund::query()->firstOrFail();
        $this->assertSame(31000, $refund->amount_cents, '990 - 680');
        $this->assertSame(99000, (int) Payment::query()->sum('amount_cents'));
        $this->assertSame(1, OutgoingMail::query()->where('subject', 'like', 'Payment received%')->count(), 'no second confirmation');

        app(Credits::class)->markRefunded($refund, Carbon::now());
        $this->assertSame('refunded', Payment::query()->whereKey($refund->payment_id)->value('match'));
        $this->assertSame([], app(Corrections::class)->proposals(Event::query()->findOrFail($this->event->id)), 'nothing left to correct');
    }

    public function test_late_cancellation_and_cancellation_fee(): void
    {
        $ann = $this->child('Ann', '2014-01-01');
        $balance = $this->invoice('balance');
        $this->travelTo(Carbon::parse('2027-07-10')); // 22 days before the start
        app(Registrations::class)->cancel($ann->load('event'));
        $this->assertSame([], app(Corrections::class)->proposals(Event::query()->findOrFail($this->event->id)), 'too late for a refund');

        $this->travelTo(Carbon::parse('2027-06-20')); // 42 days before
        $ben = $this->child('Ben', '2016-01-01');
        $this->event->update(['cancellation_fee_cents' => 2500]);
        $new = $this->corrected($balance) ?? throw new RuntimeException; // Ann (kept) + Ben (second child: cancelled siblings do not count for the discount)
        $this->assertSame(70000, $new->total_cents);
        app(Registrations::class)->cancel($ben->load('event'));
        $again = $this->corrected($new);
        $this->assertSame(37500, $again?->total_cents, '350 + fee 25');
    }

    public function test_everything_cancelled_gives_a_credit_note_and_refund_without_new_invoice(): void
    {
        $ann = $this->child('Ann', '2014-01-01');
        $balance = $this->invoice('balance');
        app(Payments::class)->record($balance, 10000, Carbon::now());
        app(Registrations::class)->cancel($ann->load('event'));
        $this->assertNull($this->corrected($balance));
        $this->assertSame('cancelled', $this->state($balance));
        $this->assertSame(10000, Refund::query()->firstOrFail()->amount_cents);
    }

    public function test_new_sibling_after_the_invoice_is_proposed(): void
    {
        $this->child('Ann', '2014-01-01');
        $deposit = $this->invoice('deposit');
        $this->child('Ben', '2016-01-01');
        $event = Event::query()->findOrFail($this->event->id);
        $this->assertSame(0, app(Invoices::class)->draftRun($event, $event->installments()->where('key', 'deposit')->firstOrFail()), 'one invoice per payer and instalment: no second one');
        $proposals = app(Corrections::class)->proposals(Event::query()->findOrFail($this->event->id));
        $this->assertSame([[$deposit->id, 10000, 20000]], array_map(fn ($p) => [$p['invoice']->id, $p['old'], $p['new']], $proposals));
    }

    public function test_membership_fee_once_per_year_also_as_deposit(): void
    {
        $type = MembershipType::query()->where('key', 'associate')->firstOrFail();
        $type->update(['fee_cents' => 5000]);
        $ann = $this->child('Ann', '2014-01-01');
        $ben = $this->child('Ben', '2016-01-01');
        foreach ([$ann, $ben] as $p) {
            Person::query()->findOrFail($p->person_id)->memberships()->create(['membership_type_id' => $type->id, 'starts_on' => '2027-01-01']);
        }
        $fees = app(MembershipFees::class);
        $this->assertCount(1, $fees->pending(2027), 'one paying legal guardian');
        $invoice = app(Invoices::class)->issue($fees->draft(2027, $fees->pending(2027)->first() ?? collect()) ?? throw new RuntimeException('nothing owed'));
        $this->assertSame([10000, 2], [$invoice->total_cents, $invoice->lines()->count()]);
        $this->assertCount(0, $fees->pending(2027));
        $this->assertCount(1, $fees->pending(2028));

        // As deposit of an event of the same year it is not charged again, but counts for the balance.
        $this->event->installments()->create(['key' => 'fee', 'label' => 'Fee', 'kind' => 'member', 'membership_type_id' => $type->id, 'sort' => 0, 'discounts_apply' => false]);
        $event = Event::query()->with('installments', 'roles', 'prices')->findOrFail($this->event->id);
        $lines = app(Billing::class)->lines($event, $event->installments->firstWhere('key', 'fee') ?? throw new RuntimeException, collect([$ann, $ben]), 'en');
        $this->assertSame([], $lines);
        $this->assertSame(30000, app(Billing::class)->base($event, $event->installments->firstWhere('key', 'balance') ?? throw new RuntimeException, $ann), '450 - 50 - 100');
    }

    /** A membership fee waived counts as paid – also for the instalment "membership fee" of an event. */
    public function test_review_p18_a_waived_membership_fee_is_not_charged_again_as_a_deposit(): void
    {
        $type = MembershipType::query()->where('key', 'associate')->firstOrFail();
        $type->update(['fee_cents' => 5000]);
        $ann = $this->child('Ann', '2014-01-01');
        Person::query()->findOrFail($ann->person_id)->memberships()->create(['membership_type_id' => $type->id, 'starts_on' => '2027-01-01']);
        $fees = app(MembershipFees::class);
        $invoices = app(Invoices::class);
        $this->event->installments()->create(['key' => 'fee', 'label' => 'Fee', 'kind' => 'member', 'membership_type_id' => $type->id, 'sort' => 0, 'discounts_apply' => false]);
        $event = Event::query()->with('installments', 'roles', 'prices')->findOrFail($this->event->id);
        $installment = $event->installments->firstWhere('key', 'fee') ?? throw new RuntimeException;

        // Cancelled to be invoiced again: the deposit charges the fee.
        $first = $invoices->issue($fees->draft(2027, $fees->pending(2027)->firstOrFail()) ?? throw new RuntimeException('nothing owed'));
        $invoices->cancel($first, 'wrong amount');
        $this->assertCount(1, app(Billing::class)->lines($event, $installment, collect([$ann]), 'en'));
        // Waived: the year counts as paid – neither the yearly run nor the deposit charges it.
        $second = $invoices->issue($fees->draft(2027, $fees->pending(2027)->firstOrFail()));
        $invoices->cancel($second, 'hardship', waive: true);
        $this->assertCount(0, $fees->pending(2027));
        $this->assertSame([], app(Billing::class)->lines($event, $installment, collect([$ann]), 'en'));
    }

    public function test_an_invoice_run_started_twice_at_the_same_time_invoices_once(): void
    {
        $this->child('Ann', '2014-01-01');
        $this->child('Ben', '2016-01-01');
        $event = Event::query()->findOrFail($this->event->id);
        $deposit = $event->installments()->where('key', 'deposit')->firstOrFail();
        $invoices = app(Invoices::class);
        // Both runs found the same paying person before either of them invoiced.
        [$first, $second] = [$invoices->pendingGroups($event, $deposit), $invoices->pendingGroups($event, $deposit)];
        foreach ($first as $group) {
            $this->assertNotNull($invoices->draftFor($event, $deposit, $group));
        }
        foreach ($second as $group) {
            $this->assertNull($invoices->draftFor($event, $deposit, $group), 'one invoice per paying person and instalment');
        }
        $this->assertSame(1, Invoice::query()->count());
        $this->assertSame(2, InvoiceLine::query()->whereNotNull('participation_id')->count());
    }

    public function test_the_sibling_discount_counts_the_family_on_the_first_day_of_the_event(): void
    {
        // Kim, Sam and Lou are children of Alex: one family of three children.
        $this->child('Kim', '2014-01-01');
        $sam = $this->child('Sam', '2015-01-01');
        $this->child('Lou', '2016-01-01');
        $robin = Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Ash', 'birth_date' => '1984-01-01']);
        $event = Event::query()->findOrFail($this->event->id);
        $balance = $event->installments()->where('key', 'balance')->firstOrFail();
        $sum = fn (Person $payer) => array_sum(array_column(app(Billing::class)->lines($event, $balance, app(Invoices::class)->pendingGroups($event, $balance)->get('payer:'.$payer->id) ?? throw new RuntimeException('no group'), 'en'), 'amount_cents'));
        $this->assertSame(35000 + 33000 + 31000, $sum($this->guardian), 'Sam the 2nd, Lou the 3rd child: 20.00 and 40.00 off');
        // After the camp began, the administration changes Sam's legal guardian to Robin (e.g. by a decision of the court):
        // the next invoice of Sam goes to Robin, and the discounts stay as on the first day of the camp.
        $this->travelTo(Carbon::parse('2027-08-03 10:00'));
        app(Guardianships::class)->change($sam->person ?? throw new RuntimeException, $robin, 'admin');
        $this->travelTo(Carbon::parse('2027-08-20 10:00'));
        $this->assertSame(35000 + 31000, $sum($this->guardian), 'Lou stays the third child');
        $this->assertSame(33000, $sum($robin), 'Sam stays the second child, on Robin\'s invoice');
    }

    public function test_numbers_per_year(): void
    {
        Settings::set('invoice_number_per_year', '1');
        Settings::set('invoice_number_format', '{year}-{number}');
        $this->child('Ann', '2014-01-01');
        $first = $this->invoice('deposit');
        $second = $this->invoice('balance');
        $this->travelTo(Carbon::parse('2028-01-02'));
        $this->assertSame(['2027-1', '2027-2'], [$first->number, $second->number]);
        $fresh = Invoice::query()->create(['payer_name' => 'x', 'total_cents' => 100]);
        $this->assertSame('2028-1', app(Invoices::class)->issue($fresh)->number);
    }

    public function test_reminders_and_corrections_wait_for_approval(): void
    {
        $board = Person::factory()->create();
        $board->roleAssignments()->create(['role_id' => Role::query()->where('key', 'board')->value('id')]);
        $user = self::loginAddress($board->id, 'b@example.org');
        $ann = $this->child('Ann', '2014-01-01');
        $deposit = $this->invoice('deposit'); // due 29 January
        $engine = app(Engine::class);
        $this->travelTo(Carbon::parse('2027-01-27 10:00'));
        $engine->tick();
        $reminders = Automation::query()->where('key', 'payment_reminders')->firstOrFail();
        $run = $reminders->runs()->firstOrFail();
        $this->assertSame('pending_approval', $run->status);
        $sent = fn () => OutgoingMail::query()->where('subject', 'like', 'Friendly reminder%')->count();
        $this->assertSame(0, $sent());
        $engine->decide($run, $user, true);
        $this->assertSame(1, $sent());

        app(Registrations::class)->cancel($ann->load('event'));
        $this->event->installments()->where('key', 'deposit')->firstOrFail()->update(['refundable' => true]);
        $this->travelTo(Carbon::parse('2027-01-28 10:00'));
        $engine->tick();
        $correction = Automation::query()->where('key', 'invoice_corrections')->firstOrFail()->runs()->firstOrFail();
        $this->assertSame(['pending_approval', 'issued'], [$correction->status, $this->state($deposit)]);
        $engine->decide($correction, $user, true);
        $this->assertSame('cancelled', $this->state($deposit));
    }
}

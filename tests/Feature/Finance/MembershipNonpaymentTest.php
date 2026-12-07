<?php

namespace Tests\Feature\Finance;

use App\Filament\Resources\Automations\Pages\EditAutomation;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\MembershipTypes\Pages\ManageMembershipTypes;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\MailTemplate;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\NotificationEvent;
use App\Models\OutgoingMail;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\Periods;
use App\Support\Automations\Engine;
use App\Support\Finance\FeePeriod;
use App\Support\Finance\Invoices;
use App\Support\Finance\MembershipFees;
use App\Support\Finance\NonPayment;
use App\Support\Finance\Payments;
use App\Support\Finance\Reminders;
use App\Support\Install\AfterMigrations;
use App\Support\Install\Defaults;
use App\Support\People\Guardianships;
use App\Support\People\MembershipOverlaps;
use App\Support\People\Memberships;
use App\Support\Settings;
use Filament\Forms\Components\Select;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * Package 18: a membership whose fee is not paid ends some days after the last reminder (days per membership type) – on the last
 * day of the last period paid, never paid at all on the day before its first day; later unpaid fee invoices are cancelled with a
 * credit note. Always after an approval (one click for all, single ones left out), a mail to the member or its legal guardians, a
 * summary to the administrators, an audit entry; partial payments, moved due dates and cancelled invoices are not affected; the
 * fee runs never invoice the ended membership again; the same over REST and MCP.
 */
class MembershipNonpaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-01-05 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('invoice_due_days', '14');
        Settings::set('invoice_overdue_days', '7,21');
    }

    /** @param  array<string, mixed>  $attributes */
    private function type(string $name, array $attributes = []): MembershipType
    {
        return MembershipType::query()->create($attributes + ['name' => $name, 'pays_fee' => true, 'fee_cents' => 6000, 'nonpayment_end_days' => 14]);
    }

    private function person(string $first, string $birth = '1980-01-01'): Person
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Example', 'birth_date' => $birth, 'locale' => 'en']);
        $person->contactPoints()->create(['type' => 'email', 'value' => strtolower($first).'@example.org', 'is_primary' => true]);

        return $person;
    }

    private function member(string $first, MembershipType $type, string $startsOn): Membership
    {
        return Memberships::add($this->person($first), $type->fresh() ?? $type, $startsOn);
    }

    /** The invoices of the yearly run of $year, issued. */
    private function yearRun(int $year): void
    {
        $fees = app(MembershipFees::class);
        foreach ($fees->pending($year) as $group) {
            app(Invoices::class)->issue($fees->draft($year, $group) ?? throw new RuntimeException('nothing owed'));
        }
    }

    /** The invoices of the types that invoice by themselves, issued. */
    private function periodRun(): void
    {
        $fees = app(MembershipFees::class);
        foreach ($fees->pendingPeriods() as $key => $group) {
            $period = FeePeriod::fromKey(explode('|', $key)[0]) ?? throw new RuntimeException('period');
            app(Invoices::class)->issue($fees->draft($period, $group) ?? throw new RuntimeException('nothing owed'));
        }
    }

    /** The invoice of $key of a membership, or of a paying person. */
    private function invoiceOf(Membership|Person $of, string $key): Invoice
    {
        return Invoice::query()->where('type', 'invoice')->where('installment_key', $key)
            ->when($of instanceof Membership, fn ($q) => $q->whereHas('lines', fn ($q) => $q->where('person_id', $of instanceof Membership ? $of->person_id : 0)), fn ($q) => $q->where('payer_id', $of->id))
            ->latest('id')->firstOrFail();
    }

    /** The last reminder (here after 21 days) on its day. */
    private function remind(Invoice $invoice, int $days = 21): void
    {
        $this->travelTo(($invoice->due_on ?? throw new RuntimeException('due'))->copy()->addDays($days)->setTime(9, 0));
        $this->assertTrue(app(Reminders::class)->send($invoice->fresh() ?? $invoice, 'overdue', -$days));
    }

    private function board(): Person
    {
        $board = Person::factory()->create(['first_name' => 'Bo', 'last_name' => 'Board']);
        $board->roleAssignments()->create(['role_id' => Role::query()->where('key', 'board')->value('id')]);

        return $board;
    }

    /** Runs the automation once as a person who may approve and returns the result of the first item. */
    private function runNow(Person $by): string
    {
        $automation = Automation::query()->where('key', 'membership_nonpayment')->firstOrFail();
        $run = app(Engine::class)->trigger($automation, 'manual', null, null, $by) ?? throw new RuntimeException('nothing to do');

        $first = array_values($run->result ?? [])[0] ?? '';

        return is_string($first) ? $first : '';
    }

    private function endsOn(Membership $membership): ?string
    {
        $day = $membership->fresh()?->getAttribute('ends_on');

        return $day instanceof \DateTimeInterface ? $day->format('Y-m-d') : null;
    }

    /**
     * The first names of the memberships of a run.
     *
     * @param  Collection<string, Collection<int, Membership>>  $groups
     * @return list<string|null>
     */
    private function firstNames(Collection $groups): array
    {
        return array_values($groups->flatMap(fn ($group) => $group->map(fn (Membership $m) => $m->person?->first_name))->all());
    }

    /** @return list<string> */
    private function names(): array
    {
        return array_map(fn (array $c) => $c['membership']->person?->first_name.' '.$c['ends_on'], app(NonPayment::class)->pending());
    }

    public function test_a_yearly_fee_not_paid_ends_the_membership_on_31_december_after_approval(): void
    {
        $type = $this->type('Member');
        $kim = $this->member('Kim', $type, '2025-03-01');
        $lou = $this->member('Lou', $type, '2025-03-01');
        $this->yearRun(2027);
        $invoice = $this->invoiceOf($kim, 'membership-2027');
        $paid = $this->invoiceOf($lou, 'membership-2027');
        app(Payments::class)->record($paid, 6000, Carbon::parse('2027-01-10'));
        $this->assertSame('2027-01-19', $invoice->due_on?->toDateString());

        $this->remind($invoice); // 9 February
        $this->travelTo(Carbon::parse('2027-02-22 12:00'));
        $this->assertSame([], $this->names(), '13 days after the last reminder: not yet');
        $this->travelTo(Carbon::parse('2027-02-23 08:00'));
        $this->assertSame(['Kim 2026-12-31'], $this->names(), '14 days after it: the end of the last year paid');

        // The automation asks for the approval, like the payment reminders.
        $automation = Automation::query()->where('key', 'membership_nonpayment')->firstOrFail();
        $this->assertSame(['membership_nonpayment', 'daily', 'confirm', true], [$automation->action, $automation->trigger, $automation->mode, $automation->active]);
        $board = $this->board();
        $engine = app(Engine::class);
        $this->travelTo(Carbon::parse('2027-02-23 10:00'));
        $engine->tick();
        $run = AutomationRun::query()->where('automation_id', $automation->id)->sole();
        $this->assertSame('pending_approval', $run->status);
        $this->assertSame('membership:'.$kim->id.':2026-12-31', $run->plan[0]['key']);
        $this->assertSame('Kim Example – Member', $run->plan[0]['label']);
        $this->assertStringContainsString('Ends '.Carbon::parse('2026-12-31')->isoFormat('L').' · invoice '.$invoice->number.' ('.Invoice::money(6000).') unpaid, last reminder or due date '.Carbon::parse('2027-02-09')->isoFormat('L'), $run->plan[0]['details'] ?? '');
        $this->assertStringContainsString('cancelled: '.$invoice->number, $run->plan[0]['details'] ?? '');
        $this->assertNull($this->endsOn($kim), 'nothing before the approval');
        $this->assertSame('issued', $invoice->fresh()?->status);

        $engine->decide($run, $board, true);
        $this->assertSame('done', $run->fresh()?->status);
        $this->assertSame('2026-12-31', $this->endsOn($kim));
        $this->assertNull($lou->fresh()?->getAttribute('ends_on'), 'who paid stays');
        $this->assertSame('cancelled', $invoice->refresh()->status);
        $credit = Invoice::query()->where('type', 'credit_note')->where('corrects_id', $invoice->id)->sole();
        $this->assertSame(-6000, $credit->total_cents);
        $this->assertStringContainsString('Membership ended on non-payment on', $credit->lines()->firstOrFail()->description);

        // The mail to the member, an audit entry, the summary for the administrators.
        $mail = OutgoingMail::query()->where('mail_template_id', MailTemplate::query()->where('key', 'membership_ended_nonpayment')->value('id'))->sole();
        $this->assertSame(['kim@example.org', 'Membership ended: Kim Example'], [$mail->to_address, $mail->subject]);
        $this->assertStringContainsString('your membership', $mail->html);
        $this->assertStringContainsString('31 December 2026', $mail->html);
        $this->assertStringContainsString('We have cancelled these open invoices; you no longer need to pay them: '.$invoice->number, $mail->html);
        $this->assertStringNotContainsString('has not come into effect', $mail->html);
        $audit = AuditEvent::query()->where('action', 'membership.ended_on_nonpayment')->sole();
        $this->assertEquals(['ends_on' => [null, '2026-12-31']], $audit->changes);
        $this->assertSame([$invoice->number], $audit->meta['cancelled'] ?? null);
        $summary = NotificationEvent::query()->where('topic', 'membership_ends')->sole();
        $this->assertStringContainsString('1 membership ended on non-payment: Kim Example (Member) on '.Carbon::parse('2026-12-31')->isoFormat('L').', cancelled: '.$invoice->number, $summary->summary);
        $this->assertStringEndsWith('/admin/automation-runs/'.$run->id, (string) $summary->url);

        // The yearly runs never invoice the ended membership again; nothing more to end.
        $fees = app(MembershipFees::class);
        $this->assertSame([], $this->firstNames($fees->pending(2027)));
        $this->assertSame(['Lou'], $this->firstNames($fees->pending(2028)));
        $this->travelTo(Carbon::parse('2027-02-24 10:00'));
        $engine->tick();
        $this->assertSame(1, AutomationRun::query()->where('automation_id', $automation->id)->count());
    }

    public function test_a_monthly_fee_ends_at_the_end_of_the_last_month_paid_and_cancels_the_later_months(): void
    {
        Settings::set('invoice_overdue_days', '7');
        $type = $this->type('Monthly', ['fee_interval' => 'month', 'fee_run' => 'start', 'fee_cents' => 1000, 'nonpayment_end_days' => 5]);
        $mia = $this->member('Mia', $type, '2026-11-01');
        $this->travelTo(Carbon::parse('2027-01-01 07:00'));
        $this->periodRun();
        app(Payments::class)->record($this->invoiceOf($mia, 'membership-2027-01'), 1000, Carbon::parse('2027-01-03'));
        $this->travelTo(Carbon::parse('2027-02-01 07:00'));
        $this->periodRun();
        $february = $this->invoiceOf($mia, 'membership-2027-02');
        $this->remind($february, 7); // 22 February
        // The list of 27 February names February; March, invoiced before the approval, is cancelled with it.
        $this->travelTo(Carbon::parse('2027-02-26 10:00'));
        $this->assertSame([], $this->names(), '4 of 5 days');
        $this->travelTo(Carbon::parse('2027-02-27 10:00'));
        $this->assertSame(['Mia 2027-01-31'], $this->names());
        $engine = app(Engine::class);
        $engine->tick();
        $run = AutomationRun::query()->whereHas('automation', fn ($q) => $q->where('key', 'membership_nonpayment'))->sole();
        $this->assertStringEndsWith('cancelled: '.$february->number, $run->plan[0]['details'] ?? '');
        $this->travelTo(Carbon::parse('2027-03-01 07:00'));
        $this->periodRun();
        $march = $this->invoiceOf($mia, 'membership-2027-03');
        $engine->decide($run, $this->board(), true);
        $this->assertSame('2027-01-31', $this->endsOn($mia));
        $this->assertSame(['cancelled', 'cancelled', 'paid'], [$february->refresh()->status, $march->refresh()->status, $this->invoiceOf($mia, 'membership-2027-01')->status]);
        $this->assertSame('ended on 2027-01-31, cancelled '.$february->number.', '.$march->number.', 1 mail(s)', array_values($run->refresh()->result ?? [])[0] ?? null);

        // The automation "Membership fees per period" never invoices the ended membership again.
        $this->travelTo(Carbon::parse('2027-04-01 07:00'));
        $this->assertTrue(app(MembershipFees::class)->pendingPeriods()->isEmpty());
        $periods = Automation::query()->where('key', 'membership_period_invoices')->firstOrFail();
        $this->assertSame([], app(Engine::class)->preview($periods));
    }

    public function test_never_paid_ends_on_the_day_before_the_first_day_with_the_joining_fee(): void
    {
        Settings::set('invoice_overdue_days', '7');
        $type = $this->type('Monthly', ['fee_interval' => 'month', 'fee_run' => 'start', 'fee_cents' => 1000, 'joining_fee_cents' => 2000, 'nonpayment_end_days' => 5]);
        $this->travelTo(Carbon::parse('2027-01-15 07:00'));
        $noah = $this->member('Noah', $type, '2027-01-15');
        $joining = $this->invoiceOf($noah, 'joining-fee');
        $this->periodRun();
        $january = $this->invoiceOf($noah, 'membership-2027-01');
        $this->remind($january, 7); // 5 February
        $this->travelTo(Carbon::parse('2027-02-10 08:00'));
        $this->assertSame(['Noah 2027-01-14'], $this->names(), 'never paid: the day before the first day');
        $this->assertSame('ended on 2027-01-14, cancelled '.implode(', ', [$joining->number, $january->number]).', 1 mail(s)',
            $this->runNow($this->board()));
        $this->assertSame(['cancelled', 'cancelled'], [$joining->fresh()?->status, $january->fresh()?->status]);
        $mail = OutgoingMail::query()->where('person_id', $noah->person_id)->where('subject', 'Membership ended: Noah Example')->sole();
        $this->assertStringContainsString('has not come into effect', $mail->html);

        // It never began: no fee, no joining fee, no overlap – Noah can join again, also from an earlier day.
        $fees = app(MembershipFees::class);
        $this->travelTo(Carbon::parse('2027-03-01 07:00'));
        $this->assertTrue($fees->pendingPeriods()->isEmpty());
        $this->assertTrue($fees->joiningPending()->isEmpty());
        $this->assertSame([], app(NonPayment::class)->pending());
        $person = $noah->person ?? throw new RuntimeException('person');
        $this->assertFalse(Memberships::isMemberFrom($person, '2026-12-01'));
        $other = $this->type('Supporter', ['fee_cents' => 0, 'pays_fee' => false]);
        Memberships::add($person, $other, '2026-12-01');
        $this->assertSame([], MembershipOverlaps::personIds());
    }

    /** Follow-up N1 (164B): a joining fee paid counts as a payment – listed with a hint, never cancelled; a human decides. */
    public function test_n1_a_joining_fee_paid_is_named_in_the_list_and_stays(): void
    {
        Settings::set('invoice_overdue_days', '7');
        $type = $this->type('Monthly', ['fee_interval' => 'month', 'fee_run' => 'start', 'fee_cents' => 1000, 'joining_fee_cents' => 2000, 'nonpayment_end_days' => 5]);
        $this->travelTo(Carbon::parse('2027-01-15 07:00'));
        $noah = $this->member('Noah', $type, '2027-01-15');
        $joining = $this->invoiceOf($noah, 'joining-fee');
        app(Payments::class)->record($joining, 2000, Carbon::parse('2027-01-20'));
        $this->periodRun();
        $january = $this->invoiceOf($noah, 'membership-2027-01');
        $this->remind($january, 7);
        $this->travelTo(Carbon::parse('2027-02-10 08:00'));
        $this->assertSame(['Noah 2027-01-14'], $this->names(), 'still listed');
        $automation = Automation::query()->where('key', 'membership_nonpayment')->firstOrFail();
        $details = (string) (app(Engine::class)->preview($automation)[0]['details'] ?? '');
        $this->assertStringContainsString('joining fee '.$joining->number.' paid – it counts as a payment', $details);
        $this->assertStringNotContainsString('cancelled: '.$joining->number, $details);

        // Approved by a human: only the fee is cancelled, the joining fee paid stays.
        $this->assertSame('ended on 2027-01-14, cancelled '.$january->number.', 1 mail(s)', $this->runNow($this->board()));
        $this->assertSame(['paid', 'cancelled'], [$joining->fresh()?->status, $january->fresh()?->status]);
    }

    public function test_partial_payments_moved_due_dates_and_cancelled_invoices_are_not_affected(): void
    {
        $type = $this->type('Member');
        $ana = $this->member('Ana', $type, '2025-01-01');
        $ben = $this->member('Ben', $type, '2025-01-01');
        $cleo = $this->member('Cleo', $type, '2025-01-01');
        $dan = $this->member('Dan', $type, '2025-01-01');
        $this->yearRun(2027);
        $invoices = array_map(fn (Membership $m) => $this->invoiceOf($m, 'membership-2027'), [$ana, $ben, $cleo, $dan]);
        foreach ($invoices as $invoice) {
            $this->remind($invoice);
        }
        // Ana pays a part; Ben's due date is moved (instalment plan); Cleo's fee is waived (cancelled); Dan pays nothing.
        app(Payments::class)->record($invoices[0], 1000, Carbon::parse('2027-02-10'));
        $invoices[1]->forceFill(['due_on' => '2027-03-31'])->save();
        app(Invoices::class)->cancel($invoices[2], 'waived', proposeRefund: false);
        $this->travelTo(Carbon::parse('2027-02-23 08:00'));
        $this->assertSame(['Dan 2026-12-31'], $this->names());
        // The moved due date counts: 21 days after it and 14 more.
        $this->travelTo(Carbon::parse('2027-05-04 08:00'));
        $this->assertSame(['Dan 2026-12-31'], $this->names(), 'Ben: due 31 March + 21 days = 21 April, + 14 days = 5 May');
        $this->travelTo(Carbon::parse('2027-05-05 08:00'));
        $this->assertSame(['Ben 2026-12-31', 'Dan 2026-12-31'], $this->names());

        // Without a reminder of the last level there is nothing to count from; without levels the due date counts.
        Settings::set('invoice_overdue_days', '7,21,35');
        $this->assertSame([], $this->names());
        Settings::set('invoice_overdue_days', '');
        $this->assertSame(['Ben 2026-12-31', 'Dan 2026-12-31'], $this->names());
        $this->travelTo(Carbon::parse('2027-04-13 08:00'));
        $this->assertSame(['Dan 2026-12-31'], $this->names(), 'Ben: due 31 March + 14 days');

        // Switched off for the type (empty or 0): nothing.
        $type->update(['nonpayment_end_days' => 0]);
        $this->assertNull($type->fresh()?->nonpayment_end_days);
        $this->assertSame([], $this->names());
    }

    public function test_a_payment_on_a_later_period_leaves_it_to_a_human(): void
    {
        Settings::set('invoice_overdue_days', '7');
        $type = $this->type('Monthly', ['fee_interval' => 'month', 'fee_run' => 'start', 'fee_cents' => 1000, 'nonpayment_end_days' => 3]);
        $eva = $this->member('Eva', $type, '2027-01-01');
        $this->travelTo(Carbon::parse('2027-01-01 07:00'));
        $this->periodRun();
        $this->travelTo(Carbon::parse('2027-02-01 07:00'));
        $this->periodRun();
        $this->remind($this->invoiceOf($eva, 'membership-2027-01'), 7);
        app(Payments::class)->record($this->invoiceOf($eva, 'membership-2027-02'), 1000, Carbon::parse('2027-02-05'));
        $this->travelTo(Carbon::parse('2027-03-01 06:00'));
        $this->assertSame([], $this->names());
    }

    public function test_children_on_one_invoice_of_their_legal_guardian_end_together_or_one_is_left_out(): void
    {
        $type = $this->type('Youth', ['fee_cents' => 3000]);
        $guardian = $this->person('Gil');
        $children = [];
        foreach (['Ivy', 'Jon', 'Kai'] as $name) {
            $child = $this->person($name, '2015-05-01');
            app(Guardianships::class)->add($child, $guardian, 'admin');
            $children[] = Memberships::add($child, $type, '2025-01-01');
        }
        $this->yearRun(2027);
        $invoice = $this->invoiceOf($guardian, 'membership-2027');
        $this->assertSame([$guardian->id, 9000, 3], [$invoice->payer_id, $invoice->total_cents, $invoice->lines()->count()]);
        $this->remind($invoice);
        $this->travelTo(Carbon::parse('2027-02-23 10:00'));
        $this->assertSame(['Ivy 2026-12-31', 'Jon 2026-12-31', 'Kai 2026-12-31'], $this->names());

        $engine = app(Engine::class);
        $engine->tick();
        $run = AutomationRun::query()->whereHas('automation', fn ($q) => $q->where('key', 'membership_nonpayment'))->sole();
        $this->assertStringContainsString('also on these invoices: Jon Example, Kai Example', $run->plan[0]['details'] ?? '');
        // One click for all but Kai: Ivy and Jon end, the invoice is cancelled once, Kai's fee is owed again.
        $engine->decide($run, $this->board(), true, ['membership:'.$children[2]->id.':2026-12-31']);
        $this->assertSame(['2026-12-31', '2026-12-31', null], array_map($this->endsOn(...), $children));
        $this->assertSame('cancelled', $invoice->fresh()?->status);
        $this->assertSame(1, Invoice::query()->where('type', 'credit_note')->count());
        $this->assertSame(['ended on 2026-12-31, cancelled '.$invoice->number.', 1 mail(s)', 'ended on 2026-12-31, cancelled '.$invoice->number.', 1 mail(s)'], array_values($run->fresh()->result ?? []));
        $mails = OutgoingMail::query()->where('to_address', 'gil@example.org')->where('subject', 'like', 'Membership ended:%')->orderBy('id')->get();
        $this->assertSame(['Membership ended: Ivy Example', 'Membership ended: Jon Example'], $mails->pluck('subject')->all());
        $this->assertStringContainsString('the membership of Ivy Example', (string) $mails->first()?->html);
        $this->assertSame(['Kai'], $this->firstNames(app(MembershipFees::class)->pending(2027)));
        $this->assertSame([], $this->names(), 'Kai has no unpaid invoice now');
    }

    public function test_a_payment_after_the_list_was_made_ends_nothing(): void
    {
        $type = $this->type('Member');
        $kim = $this->member('Kim', $type, '2025-03-01');
        $this->yearRun(2027);
        $invoice = $this->invoiceOf($kim, 'membership-2027');
        $this->remind($invoice);
        $this->travelTo(Carbon::parse('2027-02-23 10:00'));
        $engine = app(Engine::class);
        $engine->tick();
        $run = AutomationRun::query()->whereHas('automation', fn ($q) => $q->where('key', 'membership_nonpayment'))->sole();
        app(Payments::class)->record($invoice, 6000, Carbon::parse('2027-02-23'));
        $engine->decide($run, $this->board(), true);
        $this->assertSame(['skipped: changed meanwhile'], array_values($run->fresh()->result ?? []));
        $this->assertNull($kim->fresh()?->getAttribute('ends_on'));
        $this->assertSame('paid', $invoice->fresh()?->status);
        $this->assertSame(0, NotificationEvent::query()->where('topic', 'membership_ends')->count());
    }

    public function test_it_never_runs_without_an_approval(): void
    {
        $type = $this->type('Member');
        $kim = $this->member('Kim', $type, '2025-03-01');
        $this->yearRun(2027);
        $this->remind($this->invoiceOf($kim, 'membership-2027'));
        $automation = Automation::query()->where('key', 'membership_nonpayment')->firstOrFail();
        $automation->forceFill(['mode' => 'automatic'])->save();
        $this->travelTo(Carbon::parse('2027-02-23 10:00'));
        app(Engine::class)->tick();
        $this->assertSame('pending_approval', AutomationRun::query()->where('automation_id', $automation->id)->sole()->status);
        $this->assertNull($kim->fresh()?->getAttribute('ends_on'));

        // Neither the admin interface nor REST offer "automatic" for it.
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $user = self::loginAddress($admin->id, 'admin@example.org');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs($user)->withSession(['two_factor_passed' => true]);
        $automation->forceFill(['mode' => 'confirm'])->save();
        Livewire::test(EditAutomation::class, ['record' => $automation->getRouteKey()])
            ->assertFormFieldExists('mode', fn (Select $field) => ! array_key_exists('automatic', $field->getOptions()) && array_key_exists('confirm', $field->getOptions()));
        $token = ApiToken::issue($user, 'rest', ['automations:read', 'automations:write', 'approvals:decide'])['plain'];
        $this->withToken($token)->patchJson('/api/v1/automations/'.$automation->id, ['mode' => 'automatic'])->assertUnprocessable()->assertJsonValidationErrors('mode');
        $this->withToken($token)->patchJson('/api/v1/automations/'.$automation->id, ['mode' => 'manual'])->assertOk();
        // Review of package 18: MCP passes the refusal through.
        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($user, 'assistant', ['automations:read', 'automations:write', 'approvals:decide'], true)['plain'];
        $answer = $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'update_automation', 'arguments' => ['automation' => (string) $automation->id, 'mode' => 'automatic']]])->assertOk();
        $this->assertTrue((bool) $answer->json('result.isError'));
        $this->assertSame('manual', $automation->fresh()?->mode);
    }

    public function test_the_credit_note_is_booked_like_every_cancellation(): void
    {
        Settings::set('use_accounting', '1');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $type = $this->type('Member');
        $kim = $this->member('Kim', $type, '2025-03-01');
        $this->yearRun(2027);
        $invoice = $this->invoiceOf($kim, 'membership-2027');
        $this->remind($invoice);
        $this->travelTo(Carbon::parse('2027-02-23 10:00'));
        $this->runNow($this->board());
        $credit = Invoice::query()->where('type', 'credit_note')->where('corrects_id', $invoice->id)->sole();
        $this->assertSame(1, JournalEntry::query()->where('source_type', $credit->getMorphClass())->where('source_id', $credit->id)->where('kind', 'credit_note')->count());
    }

    public function test_the_membership_type_form_rest_and_mcp(): void
    {
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $user = self::loginAddress($admin->id, 'admin@example.org');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs($user)->withSession(['two_factor_passed' => true]);

        // 14 is the suggestion of a new type; only with a membership fee.
        Livewire::test(ManageMembershipTypes::class)->mountAction('create')->fillForm(['pays_fee' => true])->assertSchemaStateSet(['nonpayment_end_days' => 14])
            ->assertFormFieldVisible('nonpayment_end_days')->fillForm(['pays_fee' => false])->assertFormFieldHidden('nonpayment_end_days');
        Livewire::test(ManageMembershipTypes::class)->callAction('create', data: ['name' => 'Form', 'pays_fee' => true, 'fee_cents' => '10', 'nonpayment_end_days' => 21])->assertHasNoActionErrors();
        $this->assertSame(['Form', 21], [MembershipType::query()->orderByDesc('id')->firstOrFail()->label(), MembershipType::query()->orderByDesc('id')->firstOrFail()->nonpayment_end_days]);

        $token = ApiToken::issue($user, 'rest', ['people:read', 'people:write'])['plain'];
        $id = $this->withToken($token)->postJson('/api/v1/membership-types', ['name' => 'Rest', 'pays_fee' => true, 'fee' => 30, 'nonpayment_end_days' => 14])
            ->assertCreated()->assertJsonPath('data.nonpayment_end_days', 14)->json('data.id');
        $this->assertIsInt($id);
        $this->withToken($token)->postJson('/api/v1/membership-types', ['name' => 'Off', 'pays_fee' => true, 'fee' => 30])->assertCreated()->assertJsonPath('data.nonpayment_end_days', null);
        $this->withToken($token)->patchJson('/api/v1/membership-types/'.$id, ['nonpayment_end_days' => 400])->assertUnprocessable()->assertJsonValidationErrors('nonpayment_end_days');
        $this->withToken($token)->patchJson('/api/v1/membership-types/'.$id, ['nonpayment_end_days' => 0])->assertOk()->assertJsonPath('data.nonpayment_end_days', null);
        $this->withToken($token)->patchJson('/api/v1/membership-types/'.$id, ['nonpayment_end_days' => 30])->assertOk()->assertJsonPath('data.nonpayment_end_days', 30);
        $this->withToken($token)->patchJson('/api/v1/membership-types/'.$id, ['pays_fee' => false])->assertOk()->assertJsonPath('data.nonpayment_end_days', null);

        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($user, 'assistant', ['people:read', 'people:write'], true)['plain'];
        $call = fn (string $name, array $arguments) => $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]])->assertOk();
        $text = fn (TestResponse $response): string => is_string($t = $response->json('result.content.0.text')) ? $t : '';
        $answer = $call('update_membership_type', ['type' => 'Off', 'nonpayment_end_days' => 10]);
        $this->assertSame(10, data_get(json_decode($text($answer), true), 'data.nonpayment_end_days'));
        $answer = $call('update_membership_type', ['type' => 'Off', 'nonpayment_end_days' => 0]);
        $this->assertNull(data_get(json_decode($text($answer), true), 'data.nonpayment_end_days'));
    }

    public function test_the_list_and_the_approval_over_rest_and_mcp(): void
    {
        $type = $this->type('Member');
        $kim = $this->member('Kim', $type, '2025-03-01');
        $lia = $this->member('Lia', $type, '2025-03-01');
        $this->yearRun(2027);
        $this->remind($this->invoiceOf($kim, 'membership-2027'));
        $this->remind($this->invoiceOf($lia, 'membership-2027'), 21);
        $this->travelTo(Carbon::parse('2027-02-23 10:00'));
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $user = self::loginAddress($admin->id, 'admin@example.org');

        $rest = ApiToken::issue($user, 'rest', ['automations:read', 'automations:run'])['plain'];
        $decider = ApiToken::issue($user, 'decider', ['automations:read', 'approvals:decide'])['plain'];
        $preview = $this->withToken($rest)->postJson('/api/v1/automations/membership_nonpayment/preview')->assertOk()->assertJsonCount(2, 'data')->json('data');
        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($user, 'assistant', ['automations:read', 'automations:run'], true)['plain'];
        $answer = $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'preview_automation', 'arguments' => ['automation' => 'membership_nonpayment']]])->assertOk();
        $this->assertEquals($preview, data_get(json_decode(is_string($t = $answer->json('result.content.0.text')) ? $t : '', true), 'data'), 'MCP passes the same list through');

        // Started over REST, the approvers decide; one membership is left out.
        $run = $this->withToken($rest)->postJson('/api/v1/automations/membership_nonpayment/run')->assertCreated()->assertJsonPath('data.status', 'pending_approval')->json('data.id');
        $this->assertIsInt($run);
        $this->withToken($decider)->postJson('/api/v1/automation-runs/'.$run.'/decision', ['decision' => 'approve', 'excluded' => ['membership:'.$lia->id.':2026-12-31']])
            ->assertOk()->assertJsonPath('data.status', 'done');
        $this->assertSame(['2026-12-31', null], [$this->endsOn($kim), $this->endsOn($lia)]);
    }

    public function test_the_update_switches_nothing_on(): void
    {
        $type = MembershipType::query()->create(['name' => 'Old', 'pays_fee' => true, 'fee_cents' => 6000]);
        $kim = $this->member('Kim', $type, '2025-03-01');
        $this->yearRun(2027);
        $this->remind($this->invoiceOf($kim, 'membership-2027'));
        Automation::query()->where('key', 'membership_nonpayment')->delete();
        MailTemplate::query()->where('key', 'membership_ended_nonpayment')->delete();
        Schema::table('membership_types', fn (Blueprint $table) => $table->dropColumn('nonpayment_end_days'));
        $migration = require database_path('migrations/2028_03_10_000100_end_memberships_on_nonpayment.php');
        $migration->up(); // @phpstan-ignore method.nonObject
        $migration->up(); // @phpstan-ignore method.nonObject
        AfterMigrations::run();
        $this->assertNull($type->fresh()?->nonpayment_end_days);
        $this->assertTrue(Automation::query()->where('key', 'membership_nonpayment')->where('active', true)->where('mode', 'confirm')->exists());
        $this->assertTrue(MailTemplate::query()->where('key', 'membership_ended_nonpayment')->exists());
        $this->travelTo(Carbon::parse('2027-06-01 10:00'));
        app(Engine::class)->tick();
        $this->assertSame(0, AutomationRun::query()->whereHas('automation', fn ($q) => $q->where('key', 'membership_nonpayment'))->count(), 'nothing ends after the update');
    }

    /** 152B: a membership left out of the list is not proposed again day after day – until something changes. */
    public function test_a_membership_left_out_is_not_proposed_again(): void
    {
        $type = $this->type('Member');
        $kim = $this->member('Kim', $type, '2025-03-01');
        $lou = $this->member('Lou', $type, '2025-03-01');
        $this->yearRun(2027);
        $this->remind($this->invoiceOf($kim, 'membership-2027'));
        $this->remind($this->invoiceOf($lou, 'membership-2027'));
        $this->travelTo(Carbon::parse('2027-02-23 10:00'));
        $engine = app(Engine::class);
        $engine->tick();
        $run = AutomationRun::query()->whereHas('automation', fn ($q) => $q->where('key', 'membership_nonpayment'))->sole();
        $engine->decide($run, $this->board(), true, ['membership:'.$lou->id.':2026-12-31']);
        $this->assertNull($this->endsOn($lou));
        $this->travelTo(Carbon::parse('2027-02-24 10:00'));
        $engine->tick();
        $this->assertSame(1, AutomationRun::query()->whereHas('automation', fn ($q) => $q->where('key', 'membership_nonpayment'))->count(), 'Lou is not proposed again');
        $this->assertSame(['Lou 2026-12-31'], $this->names(), 'the service still knows it; only the automation leaves it out');
    }

    /** Follow-up N1 (163B): "Propose the ones left out again" – in the admin interface, over REST and over MCP. */
    public function test_n1_the_ones_left_out_can_be_proposed_again(): void
    {
        $type = $this->type('Member');
        $kim = $this->member('Kim', $type, '2025-03-01');
        $lou = $this->member('Lou', $type, '2025-03-01');
        $this->yearRun(2027);
        $this->remind($this->invoiceOf($kim, 'membership-2027'));
        $this->remind($this->invoiceOf($lou, 'membership-2027'));
        $this->travelTo(Carbon::parse('2027-02-23 10:00'));
        $engine = app(Engine::class);
        $automation = Automation::query()->where('key', 'membership_nonpayment')->firstOrFail();
        $leaveOut = function () use ($engine, $lou): void {
            $engine->tick();
            $run = AutomationRun::query()->whereHas('automation', fn ($q) => $q->where('key', 'membership_nonpayment'))->where('status', 'pending_approval')->sole();
            $engine->decide($run, $this->board(), true, ['membership:'.$lou->id.':2026-12-31']);
        };
        $leaveOut();
        $this->assertSame(1, $engine->leftOutCount($automation));
        $this->assertSame([], $engine->preview($automation));
        $this->assertSame(0, $engine->leftOutCount(Automation::query()->where('key', 'payment_reminders')->firstOrFail()), 'only approval automations remember');

        // Admin interface: the button with the number, then Lou is in the list again.
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $user = self::loginAddress($admin->id, 'admin@example.org');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs($user)->withSession(['two_factor_passed' => true]);
        Livewire::test(EditAutomation::class, ['record' => $automation->id])->assertActionVisible('propose_left_out_again')
            ->callAction('propose_left_out_again')->assertHasNoActionErrors();
        $this->assertSame(0, $engine->leftOutCount($automation));
        $this->assertSame(['membership:'.$lou->id.':2026-12-31'], array_column($engine->preview($automation), 'key'));
        $this->assertSame(1, AuditEvent::query()->where('action', 'automation.left_out_proposed_again')->count());
        Livewire::test(EditAutomation::class, ['record' => $automation->id])->assertActionHidden('propose_left_out_again');

        // REST: the number in the automation, the button as an endpoint (automations:write).
        $this->travelTo(Carbon::parse('2027-02-24 10:00'));
        $leaveOut();
        $read = ApiToken::issue($user, 'read', ['automations:read'])['plain'];
        $write = ApiToken::issue($user, 'write', ['automations:read', 'automations:write'])['plain'];
        $this->withToken($read)->getJson('/api/v1/automations/membership_nonpayment')->assertOk()->assertJsonPath('data.left_out', 1);
        $this->withToken($read)->postJson('/api/v1/automations/membership_nonpayment/left-out/propose-again')->assertForbidden();
        $this->withToken($write)->postJson('/api/v1/automations/membership_nonpayment/left-out/propose-again')->assertOk()
            ->assertJsonPath('data.proposed_again', 1)->assertJsonPath('data.automation.left_out', 0);

        // MCP passes the same through.
        $this->travelTo(Carbon::parse('2027-02-25 10:00'));
        $leaveOut();
        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($user, 'assistant', ['automations:read', 'automations:write'], true)['plain'];
        $answer = $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'propose_left_out_again', 'arguments' => ['automation' => 'membership_nonpayment']]])->assertOk();
        $this->assertSame(1, data_get(json_decode(is_string($t = $answer->json('result.content.0.text')) ? $t : '', true), 'data.proposed_again'));
        $this->assertSame(0, $engine->leftOutCount($automation));
    }

    /** 152B: cancelling an invoice of membership fees invoices the fee again – or waives it, and the period counts as paid. */
    public function test_cancelling_a_fee_invoice_invoices_it_again_or_waives_it(): void
    {
        $type = $this->type('Monthly', ['fee_interval' => 'month', 'fee_run' => 'start', 'fee_cents' => 1000, 'fee_approval' => false]);
        $mia = $this->member('Mia', $type, '2027-01-01');
        $ned = $this->member('Ned', $type, '2027-01-01');
        $this->travelTo(Carbon::parse('2027-01-01 07:00'));
        $fees = app(MembershipFees::class);
        foreach ($fees->pendingPeriods() as $key => $group) {
            app(Invoices::class)->issue($fees->draft(FeePeriod::fromKey(explode('|', $key)[0]) ?? throw new RuntimeException('period'), $group) ?? throw new RuntimeException('owed'));
        }
        app(Invoices::class)->cancel($this->invoiceOf($mia, 'membership-2027-01'), 'wrong amount');
        app(Invoices::class)->cancel($this->invoiceOf($ned, 'membership-2027-01'), 'hardship', waive: true);
        $this->assertSame(['Mia'], $this->firstNames($fees->pendingPeriods()), 'Mia is invoiced again, the January of Ned is waived');
        $this->assertTrue($this->invoiceOf($ned, 'membership-2027-01')->fee_waived);

        // REST and MCP: waive only an invoice of membership fees.
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $user = self::loginAddress($admin->id, 'admin@example.org');
        $token = ApiToken::issue($user, 'rest', ['finance:read', 'finance:write'])['plain'];
        $single = app(Invoices::class)->issue(app(Invoices::class)->single($mia->person ?? throw new RuntimeException('person'), [['description' => 'Book', 'amount_cents' => 500]]));
        $this->withToken($token)->postJson('/api/v1/invoices/'.$single->id.'/cancel', ['reason' => 'x', 'waive' => true])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/v1/invoices/'.$this->invoiceOf($mia, 'membership-2027-01')->id.'/cancel', ['reason' => 'x'])->assertUnprocessable();
        $this->travelTo(Carbon::parse('2027-02-01 07:00'));
        app(Engine::class)->tick();
        $february = $this->invoiceOf($mia, 'membership-2027-02');
        $this->withToken($token)->postJson('/api/v1/invoices/'.$february->id.'/cancel', ['reason' => 'moves away', 'waive' => true])->assertCreated()->assertJsonPath('cancelled.fee_waived', true);
        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($user, 'assistant', ['finance:read', 'finance:write'], true)['plain'];
        $this->travelTo(Carbon::parse('2027-03-01 07:00'));
        app(Engine::class)->tick();
        $march = $this->invoiceOf($ned, 'membership-2027-03');
        $answer = $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'cancel_invoice', 'arguments' => ['id' => $march->id, 'reason' => 'waived', 'waive' => true]]])->assertOk();
        $this->assertFalse((bool) $answer->json('result.isError'));
        $this->assertTrue($march->refresh()->fee_waived);
        // In the admin interface: the choice only for invoices of membership fees.
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs($user)->withSession(['two_factor_passed' => true]);
        Livewire::test(ViewInvoice::class, ['record' => $single->id])->mountAction('cancel')->assertFormFieldHidden('fee');
        $miaMarch = $this->invoiceOf($mia, 'membership-2027-03');
        Livewire::test(ViewInvoice::class, ['record' => $miaMarch->id])->mountAction('cancel')->assertFormFieldVisible('fee')
            ->fillForm(['reason' => 'in the interface', 'fee' => 'waive'])->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame(['cancelled', true], [$miaMarch->refresh()->status, $miaMarch->fee_waived]);
        $this->assertSame([], $this->firstNames($fees->pendingPeriods()), 'January of Mia invoiced again; the waived months are done');
    }

    /** 153B: in January the last period of the previous year, for memberships added in the last 31 days only. */
    public function test_in_january_the_last_period_of_last_year_for_new_memberships(): void
    {
        $type = $this->type('Monthly', ['fee_interval' => 'month', 'fee_run' => 'start', 'fee_cents' => 1000]);
        $this->travelTo(Carbon::parse('2027-11-20 10:00'));
        $old = $this->member('Old', $type, '2027-12-01'); // added in November, its December was due on 1 December
        $this->travelTo(Carbon::parse('2028-01-05 07:00'));
        $new = $this->member('New', $type, '2027-12-20'); // joined in December, entered in January
        $fees = app(MembershipFees::class);
        $keys = $fees->pendingPeriods()->keys()->all();
        $this->assertContains('2027-12|type:'.$type->id.'|payer:'.$new->person_id.'|late', $keys);
        $this->assertNotContains('2027-12|type:'.$type->id.'|payer:'.$old->person_id.'|late', $keys, 'added more than 31 days ago: left to a human');
        $this->assertContains('2028-01|type:'.$type->id.'|payer:'.$old->person_id, $keys);
        $this->travelTo(Carbon::parse('2028-02-01 07:00'));
        $this->assertNotContains('2027-12|type:'.$type->id.'|payer:'.$new->person_id.'|late', $fees->pendingPeriods()->keys()->all(), 'only in January');
    }

    /** Review of package 18: a membership that has ended already is not ended again – its claims stay, a human decides. */
    public function test_review_p18_a_membership_ended_already_is_not_ended_again(): void
    {
        $type = $this->type('Member');
        $kim = $this->member('Kim', $type, '2025-03-01');
        $lou = $this->member('Lou', $type, '2025-03-01');
        $this->yearRun(2027);
        $this->remind($this->invoiceOf($kim, 'membership-2027'));
        $this->remind($this->invoiceOf($lou, 'membership-2027'));
        $kim->update(['ends_on' => '2027-01-31']); // resigned at the end of January, the fee of 2027 is still owed
        $lou->update(['ends_on' => '2027-12-31']); // resigned for the end of the year
        $this->travelTo(Carbon::parse('2027-02-23 08:00'));
        $this->assertSame(['Lou 2026-12-31'], $this->names(), 'Kim has ended already: neither moved back nor her invoice cancelled');
        $this->assertSame('issued', $this->invoiceOf($kim, 'membership-2027')->status);
    }

    /** Review of package 18: an unclear payment of the bank import suggested for the invoice holds the end until it is cleared. */
    public function test_review_p18_an_unclear_payment_suggested_for_the_invoice_holds_the_end(): void
    {
        $type = $this->type('Member');
        $kim = $this->member('Kim', $type, '2025-03-01');
        $this->yearRun(2027);
        $invoice = $this->invoiceOf($kim, 'membership-2027');
        $this->remind($invoice);
        $payment = Payment::query()->create(['amount_cents' => 5000, 'paid_on' => '2027-02-20', 'method' => 'bank', 'reference' => (string) $invoice->number,
            'match' => 'suggested', 'suggested_invoice_id' => $invoice->id]);
        $this->travelTo(Carbon::parse('2027-02-23 10:00'));
        $this->assertSame([], $this->names(), 'the payment may be the fee');
        // On the list already, then the import brings the payment: the approval ends nothing.
        $payment->forceFill(['match' => 'unmatched', 'suggested_invoice_id' => null])->save();
        $engine = app(Engine::class);
        $engine->tick();
        $run = AutomationRun::query()->whereHas('automation', fn ($q) => $q->where('key', 'membership_nonpayment'))->sole();
        $payment->forceFill(['match' => 'suggested', 'suggested_invoice_id' => $invoice->id])->save();
        $engine->decide($run, $this->board(), true);
        $this->assertSame(['skipped: changed meanwhile'], array_values($run->fresh()->result ?? []));
        $this->assertNull($this->endsOn($kim));
        $this->assertSame('issued', $invoice->fresh()?->status);
        // Booked elsewhere (not the fee): the next list names Kim again.
        $payment->forceFill(['match' => 'other', 'suggested_invoice_id' => null])->save();
        $this->assertSame(['Kim 2026-12-31'], $this->names());
    }

    /** Review of package 18 (152B): an item left out comes again when it changes – here another child of the paying person. */
    public function test_review_p18_an_item_left_out_comes_again_when_it_changes(): void
    {
        $type = $this->type('Monthly', ['fee_interval' => 'month', 'fee_run' => 'start', 'fee_cents' => 1000]);
        $guardian = $this->person('Gil');
        $ivy = $this->person('Ivy', '2015-05-01');
        app(Guardianships::class)->add($ivy, $guardian, 'admin');
        Memberships::add($ivy, $type, '2027-01-01');
        $automation = Automation::query()->where('key', 'membership_period_invoices')->firstOrFail();
        $engine = app(Engine::class);
        $this->travelTo(Carbon::parse('2027-01-01 07:00'));
        $engine->tick();
        $run = AutomationRun::query()->where('automation_id', $automation->id)->where('status', 'pending_approval')->sole();
        $this->assertSame(['Ivy Example'], array_column($run->plan, 'label'));
        $engine->decide($run, $this->board(), true, [$run->plan[0]['key']]); // January of Ivy is not invoiced
        $this->travelTo(Carbon::parse('2027-01-02 07:00'));
        $engine->tick();
        $this->assertSame(0, AutomationRun::query()->where('automation_id', $automation->id)->where('status', 'pending_approval')->count(), 'left out: not again');

        // Jon joins: the group of Gil for January is another one now – it is proposed again, with both.
        $jon = $this->person('Jon', '2017-05-01');
        app(Guardianships::class)->add($jon, $guardian, 'admin');
        Memberships::add($jon, $type, '2027-01-02');
        $this->travelTo(Carbon::parse('2027-01-03 07:00'));
        $engine->tick();
        $again = AutomationRun::query()->where('automation_id', $automation->id)->where('status', 'pending_approval')->sole();
        $this->assertSame(['Ivy Example, Jon Example'], array_column($again->plan, 'label'));
        $this->assertSame($run->plan[0]['key'], $again->plan[0]['key']);
    }

    /**
     * Review of package 18 (153B): the last period of the previous year only for memberships that began in it – members imported
     * in January (joined years ago) are not invoiced for December, also not with a new member of the same paying person.
     */
    public function test_review_p18_in_january_only_memberships_begun_in_the_last_period_of_last_year(): void
    {
        $type = $this->type('Monthly', ['fee_interval' => 'month', 'fee_run' => 'start', 'fee_cents' => 1000, 'fee_approval' => false]);
        $this->travelTo(Carbon::parse('2028-01-05 07:00'));
        $guardian = $this->person('Gil');
        $children = [];
        foreach (['Ivy' => '2020-03-01', 'Jon' => '2027-12-20'] as $name => $starts) { // Ivy imported now, Jon joined in December
            $child = $this->person($name, '2016-05-01');
            app(Guardianships::class)->add($child, $guardian, 'admin');
            $children[] = Memberships::add($child, $type, $starts);
        }
        $old = $this->member('Old', $type, '2019-01-01'); // imported now
        $fees = app(MembershipFees::class);
        $late = $fees->pendingPeriods()->filter(fn ($group, string $key) => str_starts_with($key, '2027-12|'));
        $this->assertSame(['2027-12|type:'.$type->id.'|payer:'.$guardian->id.'|late'], $late->keys()->all());
        $this->assertSame(['Jon'], $this->firstNames($late));

        // The automation invoices December for Jon only, January for all three.
        app(Engine::class)->tick();
        $december = Invoice::query()->where('installment_key', 'membership-2027-12')->sole();
        $this->assertSame([$children[1]->person_id], $december->lines()->pluck('person_id')->all());
        $this->assertSame(3, Invoice::query()->where('installment_key', 'membership-2028-01')->get()->sum(fn (Invoice $i) => $i->lines()->count()));
        $this->assertSame(0, Invoice::query()->where('installment_key', 'membership-2027-12')->whereHas('lines', fn ($q) => $q->where('person_id', $old->person_id))->count());
    }

    /**
     * Follow-up N1 (162B): *Extend deadline* resets the reminders after the due date – they come again from the new date, ending
     * counts from a real new last reminder, and a reminder fee invoiced already is not invoiced twice.
     */
    public function test_n1_extending_the_due_date_resets_the_reminders(): void
    {
        Settings::set('invoice_overdue_fees', '0;5');
        $type = $this->type('Member');
        $ben = $this->member('Ben', $type, '2025-01-01');
        $this->yearRun(2027);
        $invoice = $this->invoiceOf($ben, 'membership-2027');
        $this->remind($invoice, 7);
        $this->remind($invoice, 21);
        $fees = fn () => Invoice::query()->where('fee_for_id', $invoice->id)->count();
        $this->assertSame(1, $fees(), 'the fee of the second reminder');

        $was = $invoice->due_on?->toDateString();
        app(Invoices::class)->extendDue($invoice, '2027-03-31');
        $this->assertSame(0, DB::table('invoice_reminders')->where('invoice_id', $invoice->id)->where('kind', 'overdue')->count());
        $this->assertSame([$was, '2027-03-31'], AuditEvent::query()->where('action', 'invoice.due_extended')->sole()->changes['due_on'] ?? null);
        // Without a new last reminder nothing ends – also long after the new due date + 21 + 14 days.
        $this->travelTo(Carbon::parse('2027-05-10 08:00'));
        $this->assertSame([], $this->names());
        // The reminders come again from the new due date; the fee of the second one is not invoiced twice.
        $this->travelTo(Carbon::parse('2027-04-07 08:00'));
        $pending = array_filter(app(Reminders::class)->pending(), fn (array $r) => $r['invoice']->id === $invoice->id);
        $this->assertSame([['overdue', -7]], array_values(array_map(fn (array $r) => [$r['kind'], $r['days']], $pending)));
        $this->remind($invoice->refresh(), 7);
        $this->remind($invoice, 21);
        $this->assertSame(1, $fees());
        $this->travelTo(Carbon::parse('2027-05-05 08:00'));
        $this->assertSame(['Ben 2026-12-31'], $this->names(), '21 April + 14 days');

        // An earlier date keeps the reminders; a paid or cancelled invoice cannot be changed.
        app(Invoices::class)->extendDue($invoice, '2027-03-30');
        $this->assertSame(2, DB::table('invoice_reminders')->where('invoice_id', $invoice->id)->where('kind', 'overdue')->count());
        app(Invoices::class)->cancel($invoice, 'waived', proposeRefund: false);
        $this->expectException(RuntimeException::class);
        app(Invoices::class)->extendDue($invoice->refresh(), '2027-06-30');
    }
}

<?php

namespace Tests\Feature\Finance;

use App\Filament\Resources\MembershipTypes\Pages\ManageMembershipTypes;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\Closing;
use App\Support\Accounting\Deferrals;
use App\Support\Accounting\Periods;
use App\Support\Automations\Engine;
use App\Support\Finance\FeePeriod;
use App\Support\Finance\Invoices;
use App\Support\Finance\MembershipFees;
use App\Support\Install\AfterMigrations;
use App\Support\Install\Defaults;
use App\Support\People\Memberships;
use App\Support\Settings;
use Filament\Forms\Components\Select;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * Package 17: the fee interval of a membership type (monthly, quarterly, half-yearly, yearly), one invoice per period, when
 * Kasmin makes them (by hand for a year, on the first day of the period, some days before – with an approval like the payment
 * reminders), joining in the middle of a period, the joining fee with its own switch and its invoice at once, the payment terms
 * per type, never invoicing a day twice (also after a change of the interval or the type), the deferral of a fee for a later
 * accounting period, and the same in the admin interface, REST and MCP.
 */
class MembershipFeeIntervalsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-02-01 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('invoice_due_days', '14');
    }

    /** @param  array<string, mixed>  $attributes */
    private function type(string $name, array $attributes = []): MembershipType
    {
        return MembershipType::query()->create($attributes + ['name' => $name, 'pays_fee' => true, 'fee_cents' => 3000]);
    }

    private function member(string $first, MembershipType $type, string $startsOn, ?string $endsOn = null): Membership
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Example', 'birth_date' => '1980-01-01', 'locale' => 'en']);
        $person->contactPoints()->create(['type' => 'email', 'value' => strtolower($first).'@example.org', 'is_primary' => true]);

        return Memberships::add($person, $type->fresh() ?? $type, $startsOn, $endsOn);
    }

    /**
     * Issues what the types that invoice by themselves owe today.
     *
     * @return list<array{string, int, string}> period key, amount and text of the lines of the fee
     */
    private function periodRun(): array
    {
        $fees = app(MembershipFees::class);
        $lines = [];
        foreach ($fees->pendingPeriods() as $key => $group) {
            $period = FeePeriod::fromKey(explode('|', $key)[0]) ?? throw new RuntimeException('period');
            $invoice = app(Invoices::class)->issue($fees->draft($period, $group) ?? throw new RuntimeException('nothing owed'));
            foreach ($invoice->lines()->orderBy('sort')->get() as $line) {
                $lines[] = [$period->key(), $line->amount_cents, $line->description];
            }
        }
        // The groups come by their key – "payer:10" before "payer:9" on MariaDB/MySQL, whose ids go on from test to test.
        sort($lines);

        return $lines;
    }

    private function board(): Person
    {
        $board = Person::factory()->create(['first_name' => 'Bo', 'last_name' => 'Board']);
        $board->roleAssignments()->create(['role_id' => Role::query()->where('key', 'board')->value('id')]);

        return $board;
    }

    public function test_periods_follow_the_calendar(): void
    {
        $march = FeePeriod::containing('month', '2027-03-15');
        $this->assertSame(['2027-03-01', '2027-03-31', '2027-03', 'March 2027'], [$march->start->toDateString(), $march->end->toDateString(), $march->key(), $march->label('en')]);
        $q = FeePeriod::containing('quarter', '2027-05-15');
        $this->assertSame(['2027-04-01', '2027-06-30', '2027-Q2', 'quarter 2 2027', 3], [$q->start->toDateString(), $q->end->toDateString(), $q->key(), $q->label('en'), $q->months()]);
        $this->assertSame('2. Quartal 2027', $q->label('de'));
        $h = FeePeriod::containing('half_year', '2027-12-31');
        $this->assertSame(['2027-07-01', '2027-12-31', '2027-H2', '2028-H1'], [$h->start->toDateString(), $h->end->toDateString(), $h->key(), $h->next()->key()]);
        $y = FeePeriod::ofYear(2027);
        $this->assertSame(['2027', 'membership-2027', '2027-12-31'], [$y->key(), $y->invoiceKey(), $y->end->toDateString()], 'the yearly key stays as before');
        $this->assertSame(['2028-02-01', '2028-02-29'], [FeePeriod::containing('month', '2028-02-10')->start->toDateString(), FeePeriod::containing('month', '2028-02-10')->end->toDateString()]);
        foreach (['2027', '2027-H1', '2027-Q3', '2027-11'] as $key) {
            $this->assertSame($key, FeePeriod::fromKey($key)?->key());
        }
        $this->assertNull(FeePeriod::fromKey('2027-13'));
        $this->assertSame(['2027-05', '2027-06'], $q->monthKeys(Carbon::parse('2027-05-20')));
        $this->assertTrue($q->runs('2027-06-30', null));
        $this->assertFalse($q->runs('2027-07-01', null));
        $this->assertFalse($q->runs('2026-01-01', '2027-03-31'));
    }

    public function test_one_invoice_per_period_and_joining_in_the_middle_of_a_period(): void
    {
        $monthly = $this->type('Monthly', ['fee_interval' => 'month', 'fee_run' => 'start', 'fee_cents' => 1000]);
        $quarterly = $this->type('Quarterly', ['fee_interval' => 'quarter', 'fee_run' => 'start', 'fee_cents' => 3000]);
        $this->member('Alex', $monthly, '2026-05-01');
        $this->member('Bea', $quarterly, '2027-02-15'); // in the middle of the first quarter: February and March

        // 1 February 2027: the months January and February of Alex, the first quarter of Bea (2 of 3 months).
        $this->assertSame([
            ['2027-01', 1000, 'Membership fee January 2027 – Alex Example'],
            ['2027-02', 1000, 'Membership fee February 2027 – Alex Example'],
            ['2027-Q1', 2000, 'Membership fee quarter 1 2027 – Bea Example (2 of 3 months)'],
        ], $this->periodRun());
        $this->assertSame([], $this->periodRun(), 'never twice');
        $this->assertSame(['membership-2027-01', 'membership-2027-02', 'membership-2027-Q1'], Invoice::query()->orderBy('installment_key')->pluck('installment_key')->all(), 'one invoice per period');
        $line = InvoiceLine::query()->where('description', 'like', '%quarter 1%')->sole();
        $this->assertSame([2027, '2027-01-01', '2027-03-31'], [$line->period, $line->period_starts_on?->toDateString(), $line->period_ends_on?->toDateString()]);

        // March: one month more. A monthly member who joins on 20 March pays March in full.
        $this->travelTo(Carbon::parse('2027-03-01 08:00'));
        $this->member('Cleo', $monthly, '2027-03-20');
        $this->assertSame([['2027-03', 1000, 'Membership fee March 2027 – Alex Example'], ['2027-03', 1000, 'Membership fee March 2027 – Cleo Example']], $this->periodRun());
        // Alex ends on 10 April: April is owed in full (a fee is per started period), May no more.
        Memberships::end(Membership::query()->whereHas('person', fn ($q) => $q->where('first_name', 'Alex'))->firstOrFail(), '2027-04-10');
        $this->travelTo(Carbon::parse('2027-05-01 08:00'));
        $this->assertSame([
            ['2027-04', 1000, 'Membership fee April 2027 – Alex Example'],
            ['2027-04', 1000, 'Membership fee April 2027 – Cleo Example'],
            ['2027-05', 1000, 'Membership fee May 2027 – Cleo Example'],
            ['2027-Q2', 3000, 'Membership fee quarter 2 2027 – Bea Example'],
        ], $this->periodRun());
    }

    public function test_when_the_invoices_are_made_and_the_yearly_run_by_hand(): void
    {
        $start = $this->type('On the first', ['fee_interval' => 'half_year', 'fee_run' => 'start']);
        $before = $this->type('Before', ['fee_interval' => 'year', 'fee_run' => 'before', 'fee_run_days' => 30]);
        $manual = $this->type('By hand', ['fee_cents' => 4000]);
        $this->assertSame([], MembershipFees::duePeriods($manual, Carbon::parse('2027-12-31')), 'by hand: never by itself');
        $keys = fn (MembershipType $t, string $day) => array_map(fn (FeePeriod $p) => $p->key(), MembershipFees::duePeriods($t, Carbon::parse($day)));
        $this->assertSame(['2027-H1'], $keys($start, '2027-06-30'));
        $this->assertSame(['2027-H1', '2027-H2'], $keys($start, '2027-07-01'), 'on the first day');
        $this->assertSame(['2027'], $keys($before, '2027-12-01'));
        $this->assertSame(['2027', '2028'], $keys($before, '2027-12-02'), '30 days before 1 January');
        $this->assertSame(['2028'], $keys($before, '2028-01-15'), 'never the years before the current one');

        $this->member('Dana', $before, '2026-03-01');
        $this->member('Eli', $manual, '2026-03-01');
        $this->travelTo(Carbon::parse('2027-12-02 07:00'));
        // The run of 2 December invoices the year 2028 for Dana: it counts the period, not the day of the run.
        $this->assertContains(['2028', 3000, 'Membership fee 2028 – Dana Example'], $this->periodRun());
        $this->assertSame('membership-2028', Invoice::query()->whereHas('lines', fn ($q) => $q->where('period', 2028))->value('installment_key'));
        // The yearly run by hand for a chosen year (here the prepayment of 2028 in autumn) still works for every yearly type.
        $fees = app(MembershipFees::class);
        $this->assertSame(['Eli Example'], $fees->pending(2028)->flatMap(fn ($group) => $group->map(fn (Membership $m) => $m->person?->fullName()))->values()->all(), 'Dana is invoiced already');
        // A monthly type is never in the run of a year.
        $monthly = $this->type('Monthly', ['fee_interval' => 'month', 'fee_run' => 'start']);
        $this->member('Fin', $monthly, '2027-01-01');
        $this->assertNotContains('Fin Example', $fees->pending(2027)->flatMap(fn ($group) => $group->map(fn (Membership $m) => $m->person?->fullName()))->all());
    }

    public function test_the_automation_asks_for_the_approval_like_the_payment_reminders(): void
    {
        $monthly = $this->type('Monthly', ['fee_interval' => 'month', 'fee_run' => 'start', 'fee_cents' => 1200]);
        $this->member('Gus', $monthly, '2027-02-01');
        $automation = Automation::query()->where('key', 'membership_period_invoices')->firstOrFail();
        // 148B (package 17b): the automation runs "automatic", the switch of the type asks for the approval (on by default).
        $this->assertSame(['membership_period_invoices', 'daily', 'automatic', true, true], [$automation->action, $automation->trigger, $automation->mode, $automation->active, $monthly->fresh()?->fee_approval]);
        $board = $this->board();

        $engine = app(Engine::class);
        $this->travelTo(Carbon::parse('2027-02-01 07:00'));
        $engine->tick();
        $run = AutomationRun::query()->where('automation_id', $automation->id)->sole();
        $this->assertSame('pending_approval', $run->status);
        $this->assertSame([['key' => 'group:2027-02|type:'.$monthly->id.'|payer:'.Membership::query()->sole()->person_id, 'label' => 'Gus Example', 'details' => 'Membership fee February 2027']], $run->plan);
        $this->assertSame(0, Invoice::query()->count(), 'nothing before the approval');
        $engine->tick();
        $this->assertSame(1, AutomationRun::query()->where('automation_id', $automation->id)->count(), 'one open request');
        $engine->decide($run, $board, true);
        $invoice = Invoice::query()->sole();
        $this->assertSame(['issued', 1200, 'membership-2027-02'], [$invoice->status, $invoice->total_cents, $invoice->installment_key]);

        // Approved twice or run again on the same day: nothing more.
        $this->travelTo(Carbon::parse('2027-02-02 07:00'));
        $engine->tick();
        $this->assertSame(1, AutomationRun::query()->where('automation_id', $automation->id)->count(), 'nothing left to approve');
        // Without approval: the switch of the type is off (148B).
        $monthly->update(['fee_approval' => false]);
        $this->travelTo(Carbon::parse('2027-03-01 07:00'));
        $engine->tick();
        $this->assertSame(['membership-2027-02', 'membership-2027-03'], Invoice::query()->orderBy('id')->pluck('installment_key')->all());
    }

    public function test_the_joining_fee_is_invoiced_at_once_with_its_own_payment_term(): void
    {
        $type = $this->type('Member', ['fee_cents' => 6000, 'joining_fee_cents' => 30000, 'joining_fee_installments' => 3, 'joining_fee_due_days' => 30, 'fee_due_days' => 10]);
        $automation = Automation::query()->where('key', 'joining_fee_invoices')->firstOrFail();
        $this->assertSame(['joining_fee_invoices', 'on_membership_added', 'automatic', true], [$automation->action, $automation->trigger, $automation->mode, $automation->active]);

        $membership = $this->member('Hana', $type, '2027-02-01');
        $joining = Invoice::query()->where('installment_key', 'joining-fee')->sole();
        $this->assertSame(['issued', 10000, '2027-03-03'], [$joining->status, $joining->total_cents, $joining->due_on?->toDateString()], 'the first instalment at once, due after 30 days');
        $this->assertSame([['joining_fee', 2027, 'Joining fee – Hana Example (instalment 1 of 3)']], $joining->lines->map(fn (InvoiceLine $l) => [$l->kind, $l->period, $l->description])->all());
        $this->assertSame(1, AutomationRun::query()->where('automation_id', $automation->id)->where('status', 'done')->count());

        // The yearly run of 2027 charges the fee only, due after the 10 days of the membership fee; 2028 the second instalment.
        $fees = app(MembershipFees::class);
        foreach ($fees->pending(2027) as $group) {
            $invoice = app(Invoices::class)->issue($fees->draft(2027, $group) ?? throw new RuntimeException('nothing owed'));
            $this->assertSame([[null, 6000]], $invoice->lines->map(fn (InvoiceLine $l) => [$l->kind, $l->amount_cents])->all());
            $this->assertSame('2027-02-11', $invoice->due_on?->toDateString());
        }
        $this->assertTrue($fees->joiningPending()->isEmpty());
        $this->assertSame([[null, 6000], ['joining_fee', 10000]], array_map(fn (array $l) => [$l['kind'], $l['amount_cents']], $fees->lines($membership->fresh() ?? $membership, 2028)));

        // Without the payment terms of the type: the setting of the invoices.
        $type->update(['joining_fee_due_days' => null]);
        $this->member('Ida', $type, '2027-02-01');
        $this->assertSame('2027-02-15', Invoice::query()->where('installment_key', 'joining-fee')->latest('id')->firstOrFail()->due_on?->toDateString());

        // A change of the type owes none; a joining fee of a type without membership fee is invoiced as well.
        $honorary = $this->type('Honorary', ['pays_fee' => false, 'fee_cents' => 0, 'joining_fee_cents' => 5000]);
        Memberships::add($membership->person ?? throw new RuntimeException, $honorary, '2027-06-01');
        $this->assertSame(2, Invoice::query()->where('installment_key', 'joining-fee')->count());
        $this->member('Jo', $honorary, '2027-02-01');
        $this->assertSame([5000], Invoice::query()->where('installment_key', 'joining-fee')->latest('id')->firstOrFail()->lines->pluck('amount_cents')->all());

        // Switched off: the yearly run charges the first instalment, as before package 17.
        $automation->update(['active' => false]);
        $late = $this->member('Kai', $type, '2027-02-01');
        $this->assertSame(3, Invoice::query()->where('installment_key', 'joining-fee')->count());
        $this->assertSame([[null, 6000], ['joining_fee', 10000]], array_map(fn (array $l) => [$l['kind'], $l['amount_cents']], $fees->lines($late, 2027)));
        // The button lists the memberships whose first instalment is still open, and invoices it once.
        $this->assertSame(['Kai Example'], array_column(app(Engine::class)->preview($automation), 'label'));
        $this->assertNotNull(app(Engine::class)->trigger($automation, 'manual', null, null, $this->board()));
        $this->assertSame([], app(Engine::class)->preview($automation));
    }

    public function test_rest_adds_a_membership_and_the_joining_fee_is_invoiced(): void
    {
        $type = $this->type('Member', ['joining_fee_cents' => 2000]);
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $admin = self::loginAddress($admin->id, 'admin@example.org');
        $token = ApiToken::issue($admin, 'rest', ['people:read', 'people:write'])['plain'];
        $person = Person::factory()->create(['first_name' => 'Lou', 'last_name' => 'Example']);
        $this->withToken($token)->postJson('/api/v1/people/'.$person->public_id.'/memberships', ['type' => $type->label(), 'starts_on' => '2027-03-01'])->assertCreated();
        $joining = Invoice::query()->where('installment_key', 'joining-fee')->sole();
        $this->assertSame([$person->id, 2000], [$joining->payer_id, $joining->total_cents]);
    }

    public function test_no_day_is_invoiced_twice(): void
    {
        $member = $this->type('Member', ['fee_cents' => 6000]);
        $alex = $this->member('Alex', $member, '2020-01-01');
        // The yearly fee of 2027 was invoiced before package 17 (a line of the year without days).
        $fees = app(MembershipFees::class);
        foreach ($fees->pending(2027) as $group) {
            app(Invoices::class)->issue($fees->draft(2027, $group) ?? throw new RuntimeException);
        }
        InvoiceLine::query()->update(['period_starts_on' => null, 'period_ends_on' => null]);
        // The type changes to monthly in March: 2027 is paid, the months begin in 2028.
        $member->update(['fee_interval' => 'month', 'fee_run' => 'start', 'fee_cents' => 500]);
        $this->travelTo(Carbon::parse('2027-03-01 08:00'));
        $this->assertSame([], $this->periodRun());
        $this->travelTo(Carbon::parse('2028-01-01 08:00'));
        $this->assertSame([['2028-01', 500, 'Membership fee January 2028 – Alex Example']], $this->periodRun());

        // A change of the type in the middle of the year: Bo is a yearly Member until 31 March, monthly Junior from 1 April.
        $yearly = $this->type('Yearly', ['fee_cents' => 6000]);
        $junior = $this->type('Junior', ['fee_interval' => 'month', 'fee_run' => 'start', 'fee_cents' => 500]);
        $bo = $this->member('Bo', $yearly, '2025-01-01');
        Memberships::add($bo->person ?? throw new RuntimeException, $junior, '2028-04-01');
        $this->travelTo(Carbon::parse('2028-04-01 08:00'));
        $this->assertNotContains('Bo Example', array_map(fn (array $l) => substr($l[2], -10), $this->periodRun()), 'the yearly membership that began first pays 2028');
        $this->assertSame([[null, 6000]], array_map(fn (array $l) => [$l['kind'], $l['amount_cents']], $fees->lines($bo->fresh() ?? $bo, 2028)));
        $this->travelTo(Carbon::parse('2029-01-01 08:00'));
        $this->assertContains(['2029-01', 500, 'Membership fee January 2029 – Bo Example'], $this->periodRun());

        // The other way: monthly Cleo until 15 May, yearly from 16 May – the year owes the months that are left (June to December).
        $cleo = $this->member('Cleo', $junior, '2029-01-01');
        Memberships::add($cleo->person ?? throw new RuntimeException, $yearly, '2029-05-16');
        $this->travelTo(Carbon::parse('2029-05-01 08:00'));
        $this->periodRun();
        $yearlyCleo = Membership::query()->where('person_id', $cleo->person_id)->where('membership_type_id', $yearly->id)->sole();
        $this->assertSame([[null, 3500, 'Membership fee 2029 – Cleo Example (7 of 12 months)']], array_map(fn (array $l) => [$l['kind'], $l['amount_cents'], $l['description']], $fees->lines($yearlyCleo, 2029)));
        $this->assertSame([], array_values(array_filter($this->periodRun(), fn (array $l) => str_contains($l[2], 'Cleo'))), 'Cleo owes no month after May');

        // A cancelled invoice makes its period due again.
        $this->travelTo(Carbon::parse('2029-06-01 08:00'));
        $invoice = Invoice::query()->where('installment_key', 'membership-2029-01')->whereHas('lines', fn ($q) => $q->where('person_id', $cleo->person_id))->sole();
        app(Invoices::class)->cancel($invoice, 'mistake');
        $this->assertContains(['2029-01', 500, 'Membership fee January 2029 – Cleo Example'], $this->periodRun());
        $this->assertSame($alex->person_id, Invoice::query()->where('installment_key', 'membership-2028-01')->value('payer_id'));
    }

    public function test_the_year_of_joining_and_no_fee_in_it(): void
    {
        $none = $this->type('Member', ['fee_cents' => 6000, 'first_year' => 'none']);
        $membership = $this->member('Max', $none, '2027-03-15');
        $fees = app(MembershipFees::class);
        $this->assertSame([], $fees->lines($membership, 2027), 'nothing in the year of joining');
        $this->assertSame([[null, 6000]], array_map(fn (array $l) => [$l['kind'], $l['amount_cents']], $fees->lines($membership, 2028)));
        $monthly = $this->type('By months', ['fee_cents' => 6000, 'first_year' => 'monthly']);
        $this->assertSame([[null, 5000, 'Membership fee 2027 – Nia Example (10 of 12 months)']],
            array_map(fn (array $l) => [$l['kind'], $l['amount_cents'], $l['description']], $fees->lines($this->member('Nia', $monthly, '2027-03-15'), 2027)));
    }

    public function test_a_fee_for_a_later_accounting_period_waits_on_deferred_income(): void
    {
        Settings::set('use_accounting', '1');
        $periods = app(Periods::class);
        $periods->create('2027', '2027-01-01', '2027-12-31');
        $monthly = $this->type('Monthly', ['fee_interval' => 'month', 'fee_run' => 'before', 'fee_run_days' => 10, 'fee_cents' => 1000]);
        $this->member('Ola', $monthly, '2027-11-01');
        $this->travelTo(Carbon::parse('2027-12-25 08:00'));
        $this->periodRun(); // November, December and January 2028
        $january = Invoice::query()->where('installment_key', 'membership-2028-01')->sole();
        $entry = JournalEntry::query()->where('source_type', $january->getMorphClass())->where('source_id', $january->id)->where('kind', 'invoice')->with('lines')->sole();
        $deferred = Account::system('deferred_income');
        $fees = Account::system('membership_fees');
        $this->assertEqualsCanonicalizing([[Account::system('receivables')->id, 1000, 0, null], [$deferred->id, 0, 1000, '2028-01-01']],
            $entry->lines->map(fn (JournalLine $l) => [$l->account_id, $l->debit_cents, $l->credit_cents, $l->deferred_until?->toDateString()])->all());
        $this->assertSame($fees->id, $entry->lines->firstWhere('account_id', $deferred->id)?->deferred_account_id);
        // December's fee is income of 2027 at once.
        $december = Invoice::query()->where('installment_key', 'membership-2027-12')->sole();
        $this->assertTrue(JournalLine::query()->whereHas('entry', fn ($q) => $q->where('source_id', $december->id)->where('kind', 'invoice'))->where('account_id', $fees->id)->exists());

        // Nothing moves before the accounting period 2028 exists and has begun.
        $deferrals = app(Deferrals::class);
        $this->assertSame(0, $deferrals->runPeriods());
        $periods->create('2028', '2028-01-01', '2028-12-31');
        $this->assertSame(0, $deferrals->runPeriods(), 'still December');
        $this->travelTo(Carbon::parse('2028-01-02 03:00'));
        $this->assertSame(1, $deferrals->run());
        $move = JournalEntry::query()->where('kind', 'deferral')->with('lines')->sole();
        $this->assertSame('2028-01-01', $move->date->toDateString());
        $this->assertEqualsCanonicalizing([[$deferred->id, 1000, 0], [$fees->id, 0, 1000]], $move->lines->map(fn (JournalLine $l) => [$l->account_id, $l->debit_cents, $l->credit_cents])->all());
        $this->assertSame(0, $deferrals->run(), 'once');
        $this->assertSame([], $deferrals->periodBalances()->all());
    }

    /** 154B (package 19): deferred membership fees are a row of their own on the page "Deposits", in the closing and in REST. */
    public function test_154b_deferred_fees_show_on_the_page_deposits_in_the_closing_and_in_rest(): void
    {
        Settings::set('use_accounting', '1');
        $periods = app(Periods::class);
        $year = $periods->create('2027', '2027-01-01', '2027-12-31');
        $monthly = $this->type('Monthly', ['fee_interval' => 'month', 'fee_run' => 'before', 'fee_run_days' => 10, 'fee_cents' => 1000]);
        $this->member('Ola', $monthly, '2027-11-01');
        $this->travelTo(Carbon::parse('2027-12-25 08:00'));
        $this->periodRun(); // November, December and January 2028: January waits on "Deferred income"

        $rows = app(Deferrals::class)->feeOverview();
        $this->assertCount(1, $rows);
        $this->assertSame(['2028-01-01', null, 0, 1000], [$rows[0]['day']->toDateString(), $rows[0]['due'], $rows[0]['prepaid'], $rows[0]['deferred_income']]);
        // The closing of 2027 carries them into the next year.
        $preview = app(Closing::class)->preview($year);
        $this->assertSame(1000, $preview['deferrals']['fees'][0]['deferred_income'] ?? null);
        $this->assertStringContainsString('Membership fees from 01/01/2028', view('filament.accounting.closing-preview', ['preview' => $preview])->render());

        $admin = Person::factory()->create(['locale' => 'en']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs(self::loginAddress($admin->id, 'admin@example.org'))->withSession(['two_factor_passed' => true]);
        $this->get('/admin/accounting/deposits')->assertOk()->assertSee('Membership fees from 01/01/2028')->assertSeeHtml('data-deferred-fees="2028-01-01"');

        // REST (and MCP through it): the fees next to the events.
        $token = ApiToken::issue($admin, 'test', ['finance:read'])['plain'];
        $this->withToken($token)->getJson('/api/v1/accounting/deferrals')->assertOk()
            ->assertJsonPath('membership_fees.0.period_starts_on', '2028-01-01')->assertJsonPath('membership_fees.0.moves_on', null)
            ->assertJsonPath('membership_fees.0.deferred_income', 10);
        // Once the period 2028 exists, the row names the day they are moved.
        $periods->create('2028', '2028-01-01', '2028-12-31');
        $this->assertSame('2028-01-01', app(Deferrals::class)->feeOverview()[0]['due']?->toDateString());
        $this->withToken($token)->getJson('/api/v1/accounting/periods/2027/closing')->assertOk()->assertJsonPath('data.deferrals.membership_fees.0.moves_on', '2028-01-01');
    }

    public function test_a_credit_note_before_the_period_takes_the_deferral_back(): void
    {
        Settings::set('use_accounting', '1');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $before = $this->type('Member', ['fee_run' => 'before', 'fee_run_days' => 30, 'fee_cents' => 6000]);
        $this->member('Pia', $before, '2026-01-01');
        $this->travelTo(Carbon::parse('2027-12-10 08:00'));
        $this->periodRun();
        $invoice = Invoice::query()->where('installment_key', 'membership-2028')->sole();
        app(Invoices::class)->cancel($invoice, 'left');
        $deferred = Account::system('deferred_income')->id;
        $this->assertSame(0, (int) JournalLine::query()->where('account_id', $deferred)->sum('credit_cents') - (int) JournalLine::query()->where('account_id', $deferred)->sum('debit_cents'));
        $this->assertSame(2, JournalLine::query()->where('account_id', $deferred)->whereDate('deferred_until', '2028-01-01')->count(), 'the credit note is deferred as well');
        $this->assertSame([], app(Deferrals::class)->periodBalances()->all(), 'nothing left to move');
    }

    public function test_the_form_of_the_membership_type(): void
    {
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $user = self::loginAddress($admin->id, 'admin@example.org');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs($user)->withSession(['two_factor_passed' => true]);

        Livewire::test(ManageMembershipTypes::class)->mountAction('create')->fillForm(['pays_fee' => true])
            ->assertSchemaStateSet(['fee_interval' => 'year', 'fee_run' => 'manual', 'fee_due_days' => 14])
            ->assertFormFieldExists('first_year', fn (Select $field) => array_key_exists('none', $field->getOptions()))
            ->assertFormFieldVisible('first_year')->assertFormFieldHidden('joining_fee_cents')
            ->fillForm(['fee_interval' => 'month'])->assertFormFieldHidden('first_year')->assertSchemaStateSet(['fee_run' => 'start'])
            ->assertFormFieldExists('fee_run', fn (Select $field) => ! array_key_exists('manual', $field->getOptions()))
            ->fillForm(['name' => 'Monthly', 'fee_cents' => '12.50', 'fee_run' => 'before', 'fee_run_days' => 5, 'has_joining_fee' => true, 'joining_fee_cents' => '100', 'joining_fee_due_days' => 30])
            ->assertFormFieldVisible('joining_fee_cents')->callMountedAction()->assertHasNoActionErrors();
        $type = MembershipType::query()->orderByDesc('id')->firstOrFail();
        $this->assertSame('Monthly', $type->label());
        $this->assertSame(['month', 'before', 5, 1250, 10000, 14, 30], [$type->fee_interval, $type->fee_run, $type->fee_run_days, $type->fee_cents, $type->joining_fee_cents, $type->fee_due_days, $type->joining_fee_due_days]);

        // The joining fee switched off saves 0; it needs no membership fee.
        Livewire::test(ManageMembershipTypes::class)->callTableAction('edit', $type, data: ['has_joining_fee' => false])->assertHasNoTableActionErrors();
        $this->assertSame(0, $type->fresh()?->joining_fee_cents);
        Livewire::test(ManageMembershipTypes::class)->callAction('create', data: ['name' => 'Joining only', 'pays_fee' => false, 'has_joining_fee' => true, 'joining_fee_cents' => '50'])->assertHasNoActionErrors();
        $only = MembershipType::query()->orderByDesc('id')->firstOrFail();
        $this->assertSame(['Joining only', false, 5000], [$only->label(), (bool) $only->getAttribute('pays_fee'), $only->joining_fee_cents]);
        $this->get('/admin/membership-types')->assertOk()->assertSee('Fee interval')->assertSee('monthly');
    }

    public function test_rest_and_mcp_alike(): void
    {
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $admin = self::loginAddress($admin->id, 'admin@example.org');
        $token = ApiToken::issue($admin, 'rest', ['people:read', 'people:write'])['plain'];

        $id = $this->withToken($token)->postJson('/api/v1/membership-types', ['name' => 'Quarterly', 'pays_fee' => true, 'fee' => 30, 'fee_interval' => 'quarter',
            'fee_run' => 'before', 'fee_run_days' => 14, 'fee_due_days' => 21, 'joining_fee' => 50, 'joining_fee_due_days' => 7])->assertCreated()
            ->assertJsonPath('data.fee_interval', 'quarter')->assertJsonPath('data.fee_run', 'before')->assertJsonPath('data.fee_run_days', 14)
            ->assertJsonPath('data.fee_due_days', 21)->assertJsonPath('data.joining_fee_due_days', 7)->json('data.id');
        $this->assertIsInt($id);
        $this->withToken($token)->patchJson('/api/v1/membership-types/'.$id, ['fee_run' => 'manual'])->assertUnprocessable()->assertJsonValidationErrors('fee_run');
        $this->withToken($token)->patchJson('/api/v1/membership-types/'.$id, ['fee_interval' => 'weekly'])->assertUnprocessable()->assertJsonValidationErrors('fee_interval');
        $this->withToken($token)->patchJson('/api/v1/membership-types/'.$id, ['first_year' => 'none'])->assertOk()->assertJsonPath('data.first_year', 'none');
        $this->withToken($token)->postJson('/api/v1/membership-types', ['name' => 'Before without days', 'fee_run' => 'before'])->assertUnprocessable()->assertJsonValidationErrors('fee_run_days');
        $this->withToken($token)->patchJson('/api/v1/membership-types/'.$id, ['fee_due_days' => null])->assertOk()->assertJsonPath('data.fee_due_days', null);
        $this->withToken($token)->getJson('/api/v1/membership-types')->assertOk()->assertJsonFragment(['name' => 'Quarterly', 'fee_interval' => 'quarter', 'fee_run' => 'before']);

        // MCP passes the same through and gets the same answers.
        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($admin, 'assistant', ['people:read', 'people:write'], true)['plain'];
        $call = fn (string $name, array $arguments) => $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]])->assertOk();
        $text = fn (TestResponse $response): string => is_string($t = $response->json('result.content.0.text')) ? $t : '';
        $answer = $call('create_membership_type', ['name' => 'Monthly by MCP', 'pays_fee' => true, 'fee' => 5, 'fee_interval' => 'month', 'fee_due_days' => 3]);
        $this->assertFalse((bool) $answer->json('result.isError'), $text($answer));
        $this->assertSame(['month', 'start', 3], [data_get(json_decode($text($answer), true), 'data.fee_interval'), data_get(json_decode($text($answer), true), 'data.fee_run'), data_get(json_decode($text($answer), true), 'data.fee_due_days')]);
        $refused = $call('update_membership_type', ['type' => 'Monthly by MCP', 'fee_run' => 'manual']);
        $this->assertTrue((bool) $refused->json('result.isError'));
        $this->assertStringContainsString('By hand works only with the yearly interval', $text($refused));
    }

    public function test_the_update_keeps_existing_types_yearly_and_by_hand(): void
    {
        $type = $this->type('Old');
        $stale = $this->type('Stale', ['pays_fee' => false, 'joining_fee_cents' => 9900]);
        Automation::query()->whereIn('key', ['membership_period_invoices', 'joining_fee_invoices'])->delete();
        // As before the update: without the new columns.
        Schema::table('membership_types', fn (Blueprint $table) => $table->dropColumn(['fee_interval', 'fee_run', 'fee_run_days', 'fee_due_days', 'joining_fee_due_days']));
        Schema::table('invoice_lines', fn (Blueprint $table) => $table->dropColumn(['period_starts_on', 'period_ends_on']));
        Schema::table('journal_lines', fn (Blueprint $table) => $table->dropColumn('deferred_until'));
        $migration = require database_path('migrations/2028_03_01_000100_membership_fee_intervals.php');
        $migration->up(); // @phpstan-ignore method.nonObject
        $migration->up(); // @phpstan-ignore method.nonObject
        AfterMigrations::run();
        $this->assertSame(['year', 'manual', null], [$type->fresh()?->fee_interval, $type->fresh()?->fee_run, $type->fresh()?->fee_due_days]);
        $this->assertSame(0, $stale->fresh()?->joining_fee_cents, 'no joining fee was charged without membership fee before');
        $this->assertSame(2, Automation::query()->whereIn('key', ['membership_period_invoices', 'joining_fee_invoices'])->where('active', true)->count());
    }

    /**
     * Review of package 17: memberships of a type without membership fee keep a joining fee of their own (from when the type
     * still had a fee, or typed in). Before package 17 nothing of it was charged – after the update no run charges it either.
     */
    public function test_review_p17_memberships_of_a_type_without_fee_owe_no_joining_fee_after_the_update(): void
    {
        $stale = $this->type('Stale', ['pays_fee' => false]);
        $paying = $this->type('Paying', ['joining_fee_cents' => 3000]);
        $una = Person::factory()->create(['first_name' => 'Una', 'last_name' => 'Example']);
        $unpaid = $una->memberships()->create(['membership_type_id' => $stale->id, 'starts_on' => '2025-03-01', 'joining_fee_cents' => 4000]);
        $vic = Person::factory()->create(['first_name' => 'Vic', 'last_name' => 'Example']);
        $partly = $vic->memberships()->create(['membership_type_id' => $stale->id, 'starts_on' => '2025-03-01', 'joining_fee_cents' => 3000, 'joining_fee_installments' => 3]);
        $invoice = Invoice::query()->create(['type' => 'invoice', 'payer_id' => $vic->id, 'installment_key' => 'membership-2025']);
        $invoice->lines()->create(['person_id' => $vic->id, 'membership_type_id' => $stale->id, 'period' => 2025, 'kind' => 'joining_fee', 'amount_cents' => 1000,
            'description' => 'Joining fee (instalment 1 of 3)', 'sort' => 0, 'discount_cents' => 0]);
        $invoice->forceFill(['status' => 'issued', 'total_cents' => 1000])->save();
        $wil = Person::factory()->create(['first_name' => 'Wil', 'last_name' => 'Example']);
        $kept = $wil->memberships()->create(['membership_type_id' => $paying->id, 'starts_on' => '2025-03-01', 'joining_fee_cents' => 3000]);

        // As before the update: without the new columns of the types.
        Schema::table('membership_types', fn (Blueprint $table) => $table->dropColumn(['fee_interval', 'fee_run', 'fee_run_days', 'fee_due_days', 'joining_fee_due_days']));
        $migration = require database_path('migrations/2028_03_01_000100_membership_fee_intervals.php');
        $migration->up(); // @phpstan-ignore method.nonObject

        $this->assertSame([0, 1], [$unpaid->fresh()?->joining_fee_cents, $unpaid->fresh()?->joining_fee_installments], 'nothing was charged: none');
        $this->assertSame([3000, 1], [$partly->fresh()?->joining_fee_cents, $partly->fresh()?->joining_fee_installments], 'one instalment was charged: no further one');
        $this->assertSame([3000, 1], [$kept->fresh()?->joining_fee_cents, $kept->fresh()?->joining_fee_installments], 'a type with membership fee is left alone');
        $fees = app(MembershipFees::class);
        $this->assertSame([], $fees->lines($unpaid->fresh() ?? $unpaid, 2027));
        $this->assertSame([], $fees->lines($partly->fresh() ?? $partly, 2027));
        $this->assertSame([$kept->id], $fees->joiningPending()->pluck('id')->all(), 'the button of "Joining fee invoice" lists only what was owed before');
    }

    /**
     * Review of package 17: an item of "Membership fees per period" planned in December and approved after the turn of the year
     * still invoices its period – duePeriods() begins with the current year and no longer names December.
     */
    public function test_review_p17_an_item_approved_after_the_turn_of_the_year_still_invoices_its_period(): void
    {
        $monthly = $this->type('Monthly', ['fee_interval' => 'month', 'fee_run' => 'start', 'fee_cents' => 1000]);
        $this->travelTo(Carbon::parse('2027-12-28 07:00'));
        $this->member('Xen', $monthly, '2027-12-27'); // joined between the holidays: December is owed
        $engine = app(Engine::class);
        $engine->tick();
        $key = 'group:2027-12|type:'.$monthly->id.'|payer:'.Membership::query()->sole()->person_id;
        $run = AutomationRun::query()->where('status', 'pending_approval')->sole();
        $this->assertSame([$key], array_column($run->plan, 'key'));

        $this->travelTo(Carbon::parse('2028-01-03 09:00'));
        $engine->decide($run, $this->board(), true);
        $this->assertSame(['membership-2027-12'], Invoice::query()->pluck('installment_key')->all(), 'December is invoiced, not lost');
        $result = $run->fresh()?->result;
        $this->assertIsArray($result);
        $this->assertStringStartsWith('invoice ', is_string($result[$key] ?? null) ? $result[$key] : '');
        // Never twice; never a period of another interval, of a year before the previous one, or before its day.
        $fees = app(MembershipFees::class);
        $this->assertTrue($fees->pendingPeriods(null, '2027-12')->isEmpty());
        $this->assertTrue($fees->pendingPeriods(null, '2027-Q4')->isEmpty());
        $this->assertTrue($fees->pendingPeriods(null, '2026-12')->isEmpty());
        $this->assertTrue($fees->pendingPeriods(null, '2028-02')->isEmpty());
    }

    /**
     * Review of package 17: the fee as an instalment of an event is invoiced once as the fee of the whole year. A type in such an
     * instalment of an event that has not ended stays yearly – a monthly fee would cover the year with the fee of one month.
     */
    public function test_review_p17_a_type_whose_fee_is_an_event_instalment_stays_yearly(): void
    {
        $type = $this->type('Member', ['fee_cents' => 6000]);
        $event = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open']);
        $event->installments()->create(['key' => 'fee', 'label' => ['en' => 'Fee'], 'kind' => 'member', 'membership_type_id' => $type->id, 'sort' => 0, 'discounts_apply' => false]);
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $user = self::loginAddress($admin->id, 'admin@example.org');
        $token = ApiToken::issue($user, 'rest', ['people:read', 'people:write'])['plain'];

        $this->withToken($token)->patchJson('/api/v1/membership-types/'.$type->id, ['fee_interval' => 'month'])->assertUnprocessable()
            ->assertJsonValidationErrors('fee_interval')->assertJsonPath('errors.fee_interval.0', fn (string $message) => str_contains($message, 'Camp'));
        $this->withToken($token)->patchJson('/api/v1/membership-types/'.$type->id, ['fee_interval' => 'year', 'fee' => 65])->assertOk();
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs($user)->withSession(['two_factor_passed' => true]);
        Livewire::test(ManageMembershipTypes::class)->callTableAction('edit', $type, data: ['fee_interval' => 'quarter'])->assertHasTableActionErrors(['fee_interval']);
        $this->assertSame('year', $type->fresh()?->fee_interval);

        // Once the event has ended, the type can change its interval.
        $this->travelTo(Carbon::parse('2027-08-09 08:00'));
        $this->withToken($token)->patchJson('/api/v1/membership-types/'.$type->id, ['fee_interval' => 'month'])->assertOk()->assertJsonPath('data.fee_interval', 'month');
    }
}

<?php

namespace Tests\Feature\Finance;

use App\Filament\Resources\MembershipTypes\MembershipTypeResource;
use App\Filament\Resources\MembershipTypes\Pages\ManageMembershipTypes;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\JournalEntry;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\Periods;
use App\Support\Automations\Engine;
use App\Support\Finance\Billing;
use App\Support\Finance\FirstYearFees;
use App\Support\Finance\Invoices;
use App\Support\Finance\MembershipFees;
use App\Support\Install\Defaults;
use App\Support\People\Guardianships;
use App\Support\People\Memberships;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * Joining fee in yearly instalments and the fee of the year of joining (V18).
 */
class JoiningFeesTest extends TestCase
{
    use RefreshDatabase;

    private MembershipType $type;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-02-01 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->type = MembershipType::query()->create(['name' => 'Member', 'pays_fee' => true, 'fee_cents' => 6000]);
        // Package 17: the joining fee is invoiced at once by the automation "Joining fee invoice". These tests check the yearly
        // run, which charges an instalment that is not invoiced yet (e.g. with that automation switched off); the invoice at
        // once is tested in MembershipFeeIntervalsTest.
        Automation::query()->where('key', 'joining_fee_invoices')->update(['active' => false]);
    }

    private function member(string $first, string $startsOn): Membership
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Example', 'birth_date' => '1980-01-01', 'locale' => 'en']);
        $person->contactPoints()->create(['type' => 'email', 'value' => strtolower($first).'@example.org', 'is_primary' => true]);

        return Memberships::add($person, $this->type->fresh() ?? $this->type, $startsOn);
    }

    /** @return list<array{string|null, int, string}> kind, amount and text of the lines of the run of $year */
    private function yearlyRun(int $year): array
    {
        $fees = app(MembershipFees::class);
        $lines = [];
        foreach ($fees->pending($year) as $group) {
            $invoice = app(Invoices::class)->issue($fees->draft($year, $group) ?? throw new RuntimeException('nothing owed'));
            foreach ($invoice->lines()->orderBy('sort')->get() as $line) {
                $lines[] = [$line->kind, $line->amount_cents, $line->description];
            }
        }

        return $lines;
    }

    public function test_two_runs_at_the_same_time_and_an_approval_sent_twice_invoice_once(): void
    {
        $this->member('Alex', '2026-01-01');
        $fees = app(MembershipFees::class);
        // Two runs computed what is owed before either of them invoiced.
        [$first, $second] = [$fees->pending(2027), $fees->pending(2027)];
        foreach ($first as $group) {
            $this->assertNotNull($fees->draft(2027, $group));
        }
        foreach ($second as $group) {
            $this->assertNull($fees->draft(2027, $group), 'invoiced meanwhile: no second invoice, none over 0.00');
        }
        $this->assertSame(1, Invoice::query()->count());

        // The approval form sent twice (or two approvers at the same moment): the run invoices once.
        $this->member('Bea', '2026-01-01');
        $board = Person::factory()->create(['first_name' => 'Bo']);
        $board->roleAssignments()->create(['role_id' => Role::query()->where('key', 'board')->value('id')]);
        $automation = Automation::query()->where('key', 'membership_invoices')->firstOrFail();
        $engine = app(Engine::class);
        $run = $automation->runs()->create(['trigger' => 'manual', 'plan' => $engine->preview($automation), 'status' => 'pending_approval', 'expires_at' => now()->addDay()]);
        [$one, $two] = [AutomationRun::query()->findOrFail($run->id), AutomationRun::query()->findOrFail($run->id)];
        $engine->decide($one, $board, true);
        $refused = null;
        try {
            $engine->decide($two, $board, true);
        } catch (RuntimeException $e) {
            $refused = $e->getMessage();
        }
        $this->assertSame(__('automations.errors.decided'), $refused, 'decided once');
        $this->assertSame(2, Invoice::query()->count(), 'Alex and Bea, each once');
    }

    public function test_a_membership_without_a_yearly_fee_never_hides_the_fee_of_another_type(): void
    {
        $lifetime = MembershipType::query()->create(['name' => 'Lifetime', 'pays_fee' => true, 'fee_cents' => 0, 'joining_fee_cents' => 50000]);
        $tennis = MembershipType::query()->create(['name' => 'Tennis', 'pays_fee' => true, 'fee_cents' => 8000]);
        $person = Person::factory()->create(['first_name' => 'Kai', 'last_name' => 'Example', 'birth_date' => '1980-01-01', 'locale' => 'en']);
        Memberships::add($person, $lifetime, '2027-01-01');
        Memberships::add($person, $tennis, '2027-01-15');
        $this->assertSame([['joining_fee', 50000], [null, 8000]], array_map(fn (array $l) => [$l[0], $l[1]], $this->yearlyRun(2027)));
        $this->assertSame([], $this->yearlyRun(2027), 'nothing twice');
        $this->travelTo(Carbon::parse('2028-02-01 10:00'));
        $this->assertSame([[null, 8000]], array_map(fn (array $l) => [$l[0], $l[1]], $this->yearlyRun(2028)), 'the lifetime membership owes nothing any more');
        // Two types with a yearly fee: one fee per year, the one that began first.
        $other = MembershipType::query()->create(['name' => 'Choir', 'pays_fee' => true, 'fee_cents' => 3000]);
        Memberships::add($person, $other, '2028-01-20');
        $this->assertSame([], $this->yearlyRun(2028));
    }

    public function test_rules_for_the_year_of_joining(): void
    {
        $type = new MembershipType(['fee_cents' => 6000, 'first_year' => 'full']);
        $this->assertSame(6000, FirstYearFees::fee($type, Carbon::parse('2027-11-30'), 2027)['amount']);

        $type->forceFill(['first_year' => 'cutoff', 'first_year_from' => '07-01', 'first_year_percent' => 50]);
        $this->assertSame(['amount' => 6000, 'share' => null], FirstYearFees::fee($type, Carbon::parse('2027-06-30'), 2027));
        $this->assertSame(3000, FirstYearFees::fee($type, Carbon::parse('2027-07-01'), 2027)['amount'], 'on the day');
        $this->assertSame(3000, FirstYearFees::fee($type, Carbon::parse('2027-12-31'), 2027)['amount']);
        $this->assertSame(6000, FirstYearFees::fee($type, Carbon::parse('2027-07-01'), 2028)['amount'], 'the next year in full');
        $type->forceFill(['first_year_from' => '10-01', 'first_year_percent' => 0]);
        $this->assertSame(0, FirstYearFees::fee($type, Carbon::parse('2027-10-15'), 2027)['amount'], 'free from October');

        $type->forceFill(['first_year' => 'monthly']);
        $this->assertSame(6000, FirstYearFees::fee($type, Carbon::parse('2027-01-20'), 2027)['amount']);
        $this->assertSame(['amount' => 5000, 'share' => '10 of 12 months'], FirstYearFees::fee($type, Carbon::parse('2027-03-15'), 2027));
        $this->assertSame(500, FirstYearFees::fee($type, Carbon::parse('2027-12-01'), 2027)['amount']);
        $type->forceFill(['fee_cents' => 5000]);
        $this->assertSame(1250, FirstYearFees::fee($type, Carbon::parse('2027-10-01'), 2027)['amount'], '3/12 of 50.00');
        $this->assertSame(4167, FirstYearFees::fee($type, Carbon::parse('2027-03-01'), 2027)['amount'], '10/12 of 50.00, rounded');
    }

    public function test_instalments_put_the_cents_that_do_not_divide_first(): void
    {
        $this->assertSame([83334, 83333, 83333], FirstYearFees::instalments(250000, 3));
        $this->assertSame([10000], FirstYearFees::instalments(10000, 1));
        $this->assertSame(250000, array_sum(FirstYearFees::instalments(250000, 7)));
    }

    public function test_half_the_fee_from_the_first_of_july(): void
    {
        $this->type->update(['first_year' => 'cutoff', 'first_year_from' => '07-01', 'first_year_percent' => 50]);
        $this->member('Early', '2027-03-01');
        $this->member('Late', '2027-08-15');
        $lines = $this->yearlyRun(2027);
        $this->assertContains([null, 6000, 'Membership fee 2027 – Early Example'], $lines);
        $this->assertContains([null, 3000, 'Membership fee 2027 – Late Example (50 % from 1 July)'], $lines);
        $this->assertSame([], $this->yearlyRun(2027), 'once per year');
        $this->assertSame([[null, 6000, 'Membership fee 2028 – Early Example'], [null, 6000, 'Membership fee 2028 – Late Example']], $this->yearlyRun(2028));
    }

    public function test_joining_fee_in_three_yearly_instalments_on_the_income_account_of_the_type(): void
    {
        $account = Account::query()->create(['number' => '4100', 'name' => 'Joining fees and dues', 'type' => 'income']);
        $this->type->update(['joining_fee_cents' => 250000, 'joining_fee_installments' => 3, 'revenue_account_id' => $account->id]);
        $old = $this->member('Old', '2010-01-01');
        $old->update(['joining_fee_cents' => 0]); // members from before owe nothing (like the migration)
        $new = $this->member('New', '2027-04-01');
        $this->assertSame([250000, 3], [$new->joining_fee_cents, $new->joining_fee_installments]);

        $this->assertSame([[null, 6000, 'Membership fee 2027 – Old Example'], [null, 6000, 'Membership fee 2027 – New Example'],
            ['joining_fee', 83334, 'Joining fee – New Example (instalment 1 of 3)']], $this->yearlyRun(2027));
        $line = InvoiceLine::query()->where('kind', 'joining_fee')->firstOrFail();
        $this->assertSame([$this->type->id, 2027, $new->person_id], [$line->membership_type_id, $line->period, $line->person_id]);
        $this->assertSame([], $this->yearlyRun(2027));
        // The type changes later: the membership keeps what it owes.
        $this->type->update(['joining_fee_cents' => 100000, 'joining_fee_installments' => 1]);
        $this->assertContains(['joining_fee', 83333, 'Joining fee – New Example (instalment 2 of 3)'], $this->yearlyRun(2028));
        // A cancelled invoice: the instalment is due again.
        $invoice = Invoice::query()->whereHas('lines', fn ($q) => $q->where('kind', 'joining_fee')->where('period', 2028))->firstOrFail();
        app(Invoices::class)->cancel($invoice, 'mistake');
        $this->assertContains(['joining_fee', 83333, 'Joining fee – New Example (instalment 2 of 3)'], $this->yearlyRun(2028));
        $this->assertContains(['joining_fee', 83333, 'Joining fee – New Example (instalment 3 of 3)'], $this->yearlyRun(2029));
        $this->assertSame([[null, 6000, 'Membership fee 2030 – Old Example'], [null, 6000, 'Membership fee 2030 – New Example']], $this->yearlyRun(2030), 'paid off');
        $this->assertSame(250000, (int) InvoiceLine::query()->where('kind', 'joining_fee')->whereHas('invoice', fn ($q) => $q->where('type', 'invoice')->whereNotIn('status', ['cancelled', 'corrected']))->sum('amount_cents'));
    }

    public function test_booked_on_the_income_account_of_the_type_as_a_line_of_its_own(): void
    {
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $account = Account::query()->create(['number' => '4100', 'name' => 'Joining fees and dues', 'type' => 'income']);
        $this->type->update(['joining_fee_cents' => 30000, 'joining_fee_installments' => 2, 'revenue_account_id' => $account->id]);
        $this->member('Booked', '2027-01-10');
        $this->yearlyRun(2027);
        $invoice = Invoice::query()->whereHas('lines', fn ($q) => $q->where('kind', 'joining_fee'))->firstOrFail();
        $entry = JournalEntry::query()->where('source_type', $invoice->getMorphClass())->where('source_id', $invoice->id)->where('kind', 'invoice')->with('lines')->sole();
        $this->assertEqualsCanonicalizing([[$account->id, 0, 6000], [$account->id, 0, 15000], [Account::system('receivables')->id, 21000, 0]],
            $entry->lines->map(fn ($l) => [(int) $l->account_id, (int) $l->debit_cents, (int) $l->credit_cents])->all());
    }

    public function test_only_a_joining_fee_without_yearly_fee_and_waived_fees(): void
    {
        $this->type->update(['fee_cents' => 0, 'joining_fee_cents' => 10000]);
        $this->member('Pays', '2027-01-10');
        $waived = $this->member('Again', '2027-01-10');
        $waived->update(['joining_fee_cents' => 0]); // joins again: waived on the person page
        $this->assertSame([['joining_fee', 10000, 'Joining fee – Pays Example']], $this->yearlyRun(2027));
        $this->assertSame([], $this->yearlyRun(2028));
    }

    public function test_a_joining_fee_is_no_yearly_fee_for_the_deposit_of_an_event(): void
    {
        $this->type->update(['joining_fee_cents' => 10000]);
        $membership = $this->member('Camper', '2027-01-10');
        $this->assertSame([[null, 6000, 'Membership fee 2027 – Camper Example'], ['joining_fee', 10000, 'Joining fee – Camper Example']], $this->yearlyRun(2027));
        InvoiceLine::query()->whereNull('kind')->delete(); // as if only the joining fee had been invoiced
        $event = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open']);
        $event->roles()->create(['role_key' => 'child', 'capacity' => 40, 'price_cents' => 45000]);
        $event->installments()->create(['key' => 'fee', 'label' => ['en' => 'Fee'], 'kind' => 'member', 'membership_type_id' => $this->type->id, 'sort' => 0, 'discounts_apply' => false]);
        $p = Participation::query()->create(['event_id' => $event->id, 'person_id' => $membership->person_id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);
        $event = Event::query()->with('installments', 'roles', 'prices')->findOrFail($event->id);
        $lines = app(Billing::class)->lines($event, $event->installments->firstWhere('key', 'fee') ?? throw new RuntimeException, collect([$p]), 'en');
        $this->assertSame([6000], array_column($lines, 'amount_cents'), 'the yearly fee is still due');
    }

    public function test_imported_members_owe_no_joining_fee(): void
    {
        $this->type->update(['joining_fee_cents' => 10000]);
        $person = Person::factory()->create(['first_name' => 'Imported', 'last_name' => 'Example']);
        $membership = $person->memberships()->create(['membership_type_id' => $this->type->id, 'starts_on' => '2015-01-01', 'joining_fee_cents' => 0]);
        $this->assertSame(0, $membership->fresh()?->joining_fee_cents);
        $free = MembershipType::query()->create(['name' => 'Honorary', 'pays_fee' => false, 'joining_fee_cents' => 5000]);
        // Package 17: the joining fee has its own switch, independent of the membership fee.
        $this->assertSame(0, Memberships::add($person, $free, '2027-01-01')->joining_fee_cents, 'a change of the type owes none');
        $new = Person::factory()->create(['first_name' => 'New', 'last_name' => 'Example']);
        $this->assertSame(5000, Memberships::add($new, $free, '2027-01-01')->joining_fee_cents, 'a type without membership fee can charge a joining fee');
    }

    public function test_the_fees_of_children_are_on_the_invoice_of_their_legal_guardian(): void
    {
        // Robin is the legal guardian of Kim, Alex of Sam: each pays for its child (P38 with V18).
        $this->type->update(['joining_fee_cents' => 10000]);
        $alex = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Example', 'birth_date' => '1980-01-01', 'street' => 'Main street 1', 'postal_code' => '1010', 'city' => 'Vienna']);
        $robin = Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Example', 'birth_date' => '1981-01-01', 'street' => 'Side street 2', 'postal_code' => '8010', 'city' => 'Graz']);
        $guardianships = app(Guardianships::class);
        $children = [];
        foreach (['Kim' => '2027-04-01', 'Sam' => '2027-01-10'] as $first => $startsOn) {
            $child = Person::factory()->create(['first_name' => $first, 'last_name' => 'Example', 'birth_date' => '2015-05-05']);
            $guardianships->add($child, $first === 'Kim' ? $robin : $alex, 'admin');
            Memberships::add($child, $this->type->fresh() ?? $this->type, $startsOn);
            $children[$first] = $child;
        }

        $fees = app(MembershipFees::class);
        $this->assertCount(2, $fees->pending(2027), 'one invoice per paying person');
        $this->yearlyRun(2027);
        $invoices = Invoice::query()->where('installment_key', 'membership-2027')->with('lines')->get()
            ->map(fn (Invoice $i) => [$i->payer_id, $i->payer_address, $i->total_cents, $i->lines->sortBy('sort')->map(fn (InvoiceLine $l) => [$l->person_id, $l->kind])->values()->all()])
            ->sortBy(fn (array $row) => $row[0])->values()->all();
        $this->assertSame([
            [$alex->id, "Main street 1\n1010 Vienna", 16000, [[$children['Sam']->id, null], [$children['Sam']->id, 'joining_fee']]],
            [$robin->id, "Side street 2\n8010 Graz", 16000, [[$children['Kim']->id, null], [$children['Kim']->id, 'joining_fee']]],
        ], $invoices);
        $this->assertCount(0, $fees->pending(2027));
    }

    public function test_admin_interface_and_api(): void
    {
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']);
        $user = self::loginAddress($person->id, 'ada@example.org');
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs($user)->withSession(['two_factor_passed' => true]);

        Livewire::test(ManageMembershipTypes::class)->callTableAction('edit', $this->type, data: [
            'first_year' => 'cutoff', 'first_year_from' => '1.7.', 'first_year_percent' => 50, 'has_joining_fee' => true, 'joining_fee_cents' => '2500.00', 'joining_fee_installments' => 3,
        ])->assertHasNoTableActionErrors();
        $type = $this->type->fresh() ?? $this->type;
        $this->assertSame(['cutoff', '07-01', 50, 250000, 3], [$type->first_year, $type->first_year_from, $type->first_year_percent, $type->joining_fee_cents, $type->joining_fee_installments]);
        Livewire::test(ManageMembershipTypes::class)->callTableAction('edit', $this->type, data: ['first_year' => 'cutoff', 'first_year_from' => '31.2'])
            ->assertHasTableActionErrors(['first_year_from']);
        $this->assertSame('07-01', MembershipTypeResource::dayOfYear('01.07'));

        $token = ApiToken::issue($user, 'test', ['people:read', 'people:write'])['plain'];
        $this->withToken($token)->patchJson('/api/v1/membership-types/'.$this->type->id, ['first_year' => 'monthly', 'joining_fee' => 100, 'joining_fee_installments' => 2])->assertOk()
            ->assertJsonPath('data.first_year', 'monthly')->assertJsonPath('data.joining_fee', 100)->assertJsonPath('data.joining_fee_installments', 2);
        $this->withToken($token)->patchJson('/api/v1/membership-types/'.$this->type->id, ['first_year' => 'weekly'])->assertUnprocessable()->assertJsonValidationErrors('first_year');
        $this->withToken($token)->patchJson('/api/v1/membership-types/'.$this->type->id, ['first_year_from' => '7/1'])->assertUnprocessable()->assertJsonValidationErrors('first_year_from');
        $other = Person::factory()->create(['first_name' => 'Waived', 'last_name' => 'Example']);
        $this->withToken($token)->postJson('/api/v1/people/'.$other->public_id.'/memberships', ['type' => 'Member', 'joining_fee' => 0])->assertCreated()->assertJsonPath('data.0.joining_fee', 0);
        $this->withToken($token)->postJson('/api/v1/people/'.$person->public_id.'/memberships', ['type' => 'Member'])->assertCreated()
            ->assertJsonPath('data.0.joining_fee', 100)->assertJsonPath('data.0.joining_fee_installments', 2);
    }
}

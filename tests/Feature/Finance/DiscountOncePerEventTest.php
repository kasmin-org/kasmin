<?php

namespace Tests\Feature\Finance;

use App\Models\ApiToken;
use App\Models\Event;
use App\Models\EventInstallment;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\MembershipType;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\Periods;
use App\Support\Events\Registrations;
use App\Support\Finance\Billing;
use App\Support\Finance\Corrections;
use App\Support\Finance\Invoices;
use App\Support\Install\Defaults;
use App\Support\People\Guardianships;
use App\Support\People\Memberships;
use App\Support\Reports\Statistics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * The sibling discount and the member discount are one amount per person for the whole event. Instalments that take discounts
 * share it in their order: a later one takes only what the earlier ones could not hold. Child 420.00, sibling discount 25.00
 * per place, members 10 % (42.00), deposit 50.00 and balance, both with discounts.
 */
class DiscountOncePerEventTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    private MembershipType $member;

    private Person $guardian;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-01-15 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $this->member = MembershipType::query()->create(['name' => 'Club member', 'pays_fee' => true, 'fee_cents' => 3000]);
        $this->event = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open',
            'sibling_mode' => 'staggered', 'sibling_amount_cents' => 2500, 'sibling_cap_position' => 3]);
        $this->event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'price_cents' => 42000, 'member_discount_percent' => 10]);
        $this->event->installments()->create(['key' => 'deposit', 'label' => 'Deposit', 'kind' => 'fixed', 'amount_cents' => 5000, 'due_days' => 14, 'discounts_apply' => true, 'refundable' => false, 'sort' => 1]);
        $this->event->installments()->create(['key' => 'balance', 'label' => 'Balance', 'kind' => 'rest', 'due_date' => '2027-06-01', 'discounts_apply' => true, 'refundable' => true, 'sort' => 2]);
        $this->guardian = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash', 'birth_date' => '1985-01-01']);
    }

    private function join(string $first, string $birth, bool $member = false): Participation
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Ash', 'birth_date' => $birth]);
        app(Guardianships::class)->add($person, $this->guardian, 'admin');
        if ($member) {
            Memberships::add($person, $this->member, '2026-01-01');
        }

        return Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $person->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now(),
            'registered_by_id' => $this->guardian->id]);
    }

    private function event(): Event
    {
        return Event::query()->findOrFail($this->event->id);
    }

    /**
     * What Kasmin would invoice now, per child and instalment.
     *
     * @return array<string, array<string, array{0: int, 1: int, 2: int}>> first name => instalment => [to pay, sibling discount, member discount]
     */
    private function owed(): array
    {
        $event = $this->event();
        $participations = Participation::query()->where('event_id', $event->id)->with('person')->orderBy('id')->get()->each(fn (Participation $p) => $p->setRelation('event', $event))->toBase();
        $result = [];
        foreach ($event->installments as $installment) {
            foreach (app(Billing::class)->lines($event, $installment, $participations, 'en') as $line) {
                $name = (string) $participations->firstWhere('person_id', $line['person_id'])?->person?->first_name;
                $result[$name][$installment->key] = [$line['amount_cents'], $line['discount_cents'], $line['member_discount_cents']];
            }
        }

        return $result;
    }

    private function draft(string $key): void
    {
        $event = $this->event();
        app(Invoices::class)->draftRun($event, $event->installments()->where('key', $key)->firstOrFail());
    }

    private function issue(string $key): Invoice
    {
        $this->draft($key);

        return app(Invoices::class)->issue(Invoice::query()->where('installment_key', $key)->where('status', 'draft')->sole());
    }

    /** @return array<string, array{0: int, 1: int}> first name => [sibling discount, member discount] over the valid invoices of all instalments */
    private function invoicedDiscounts(): array
    {
        $result = [];
        $lines = InvoiceLine::query()->whereHas('invoice', fn ($q) => $q->where('type', 'invoice')->whereNotIn('status', ['cancelled', 'corrected']))->with('participation.person')->get();
        foreach ($lines as $line) {
            $name = (string) $line->participation?->person?->first_name;
            $result[$name] = [($result[$name][0] ?? 0) + $line->discount_cents, ($result[$name][1] ?? 0) + $line->member_discount_cents];
        }
        ksort($result);

        return $result;
    }

    public function test_two_instalments_with_discounts_take_each_discount_off_once(): void
    {
        $this->join('Ann', '2014-01-01');
        $this->join('Ben', '2016-01-01', member: true);
        $owed = $this->owed();
        $this->assertSame(['deposit' => [5000, 0, 0], 'balance' => [37000, 0, 0]], $owed['Ann'], 'the oldest child pays the full price');
        $this->assertSame([0, 2500, 2500], $owed['Ben']['deposit'], 'the deposit holds the sibling discount and a part of the member discount');
        $this->assertSame([35300, 0, 1700], $owed['Ben']['balance'], 'the balance takes only what the deposit could not hold');
        $this->assertSame(42000 - 2500 - 4200, $owed['Ben']['deposit'][0] + $owed['Ben']['balance'][0], 'the price less each discount once');
    }

    public function test_an_instalment_without_discounts_in_between_takes_nothing_and_the_order_of_the_plan_counts(): void
    {
        $this->event->installments()->where('key', 'deposit')->update(['amount_cents' => 1000]);
        $this->event->installments()->where('key', 'balance')->update(['sort' => 3]);
        $this->event->installments()->create(['key' => 'second', 'label' => 'Second', 'kind' => 'fixed', 'amount_cents' => 10000, 'due_days' => 30, 'discounts_apply' => false, 'sort' => 2]);
        $this->join('Ann', '2014-01-01');
        $this->join('Ben', '2016-01-01');
        $this->assertSame(['deposit' => [0, 1000, 0], 'second' => [10000, 0, 0], 'balance' => [29500, 1500, 0]], $this->owed()['Ben'], '10 of the 25 on the deposit, the other 15 on the balance');

        // The balance first: it holds everything, the later instalments take nothing.
        $this->event->installments()->where('key', 'balance')->update(['sort' => 0]);
        $this->assertSame(['balance' => [28500, 2500, 0], 'deposit' => [1000, 0, 0], 'second' => [10000, 0, 0]], $this->owed()['Ben']);
    }

    public function test_a_reduced_place_has_no_discount_in_any_instalment(): void
    {
        $this->join('Ann', '2014-01-01');
        $this->join('Ben', '2016-01-01', member: true)->forceFill(['price_cents' => 20000, 'price_reason' => 'fund'])->save();
        $this->assertSame(['deposit' => [5000, 0, 0], 'balance' => [15000, 0, 0]], $this->owed()['Ben']);
    }

    public function test_drafts_follow_a_new_sibling_and_each_child_keeps_one_discount(): void
    {
        $this->join('Ann', '2014-01-01');
        $ben = $this->join('Ben', '2016-01-01');
        $this->assertSame([10000 - 2500, 74000], [$this->previewTotal('deposit'), $this->previewTotal('balance')], 'the preview of a run: the discount on the deposit only');
        $this->draft('deposit');
        $this->draft('balance');
        $this->assertSame(['Ann' => [0, 0], 'Ben' => [2500, 0]], $this->invoicedDiscounts());

        // Cat is older than Ben: she is the second child now, Ben the third.
        $this->join('Cat', '2015-01-01');
        app(Corrections::class)->refreshDrafts($this->event());
        $this->assertSame(['Ann' => [0, 0], 'Ben' => [5000, 0], 'Cat' => [2500, 0]], $this->invoicedDiscounts());
        $this->assertSame([5000 + 2500, 3 * 37000], [$this->drafted('deposit'), $this->drafted('balance')]);

        app(Registrations::class)->cancel($ben->load('event'), 'ill');
        app(Corrections::class)->refreshDrafts($this->event());
        $this->assertSame(['Ann' => [0, 0], 'Ben' => [5000, 0], 'Cat' => [2500, 0]], $this->invoicedDiscounts(), 'the deposit is not paid back and keeps his line; Cat stays the second child');
        $this->assertSame(2 * 37000, $this->drafted('balance'));
    }

    /** The tick is on wherever an instalment is created: in the form, in the database, and so through REST and MCP. */
    public function test_a_new_instalment_takes_discounts_unless_it_says_otherwise(): void
    {
        $made = $this->event->installments()->create(['key' => 'extra', 'label' => 'Extra', 'kind' => 'fixed', 'amount_cents' => 1000, 'sort' => 5]);
        $this->assertTrue($made->discounts_apply, 'known before it is read again');
        $this->assertTrue($made->refresh()->discounts_apply);

        $admin = Person::factory()->create(['birth_date' => '1980-01-01']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $token = ApiToken::issue(self::loginAddress($admin, 'admin@example.org'), 'test', ['events:read', 'events:write'])['plain'];
        $this->withToken($token)->patchJson('/api/v1/events/'.$this->event->public_id, ['installments' => [
            ['label' => 'Deposit', 'discounts_apply' => false], ['label' => 'Price', 'kind' => 'rest', 'due_days' => 14],
        ]])->assertOk()->assertJsonPath('data.installments.0.discounts_apply', false)->assertJsonPath('data.installments.1.discounts_apply', true);

        $this->join('Ann', '2014-01-01');
        $this->join('Ben', '2016-01-01');
        $this->assertSame(['deposit' => [5000, 0, 0], 'price' => [34500, 2500, 0]], $this->owed()['Ben'], 'the sibling discount that is set up is given');
    }

    private function drafted(string $key): int
    {
        return Invoice::query()->where('installment_key', $key)->firstOrFail()->total_cents;
    }

    private function previewTotal(string $key): int
    {
        $event = $this->event();
        $installment = $event->installments->firstWhere('key', $key);
        $this->assertInstanceOf(EventInstallment::class, $installment);

        return app(Invoices::class)->pendingGroups($event, $installment)->sum(fn ($group) => array_sum(array_column(app(Billing::class)->lines($event, $installment, $group, 'en'), 'amount_cents')));
    }

    public function test_issued_invoices_are_corrected_to_one_discount_per_child_and_the_credit_note_mirrors_the_old_invoice(): void
    {
        $this->join('Ann', '2014-01-01');
        $ben = $this->join('Ben', '2016-01-01', member: true);
        [$deposit, $balance] = [$this->issue('deposit'), $this->issue('balance')];
        $this->assertSame([5000, 37000 + 35300], [$deposit->total_cents, $balance->total_cents]);
        $this->assertSame(['Ann' => [0, 0], 'Ben' => [2500, 4200]], $this->invoicedDiscounts());
        $this->assertSame([], app(Corrections::class)->proposals($this->event()), 'issued as it is owed');
        $statistics = app(Statistics::class)->discounts($this->event());
        $this->assertSame([[2 => ['count' => 1, 'cents' => 2500]], ['count' => 1, 'cents' => 4200]], [$statistics['sibling'], $statistics['member']], 'a discount on two invoices is one child');

        // Cat is older than Ben: Ben is the third child, 50.00, all of it on the deposit; his member discount moves to the balance.
        $this->join('Cat', '2015-01-01');
        $proposals = collect(app(Corrections::class)->proposals($this->event()))->keyBy(fn (array $p): string => (string) $p['invoice']->installment_key);
        $this->assertSame([5000 + 2500, 37000 + 37000 + 37000 - 4200], [$proposals['deposit']['new'], $proposals['balance']['new']]);
        foreach ([$deposit, $balance] as $invoice) {
            app(Corrections::class)->correct($this->event(), $invoice->refresh(), 'a sibling');
        }
        $this->assertSame(['Ann' => [0, 0], 'Ben' => [5000, 4200], 'Cat' => [2500, 0]], $this->invoicedDiscounts());
        $this->assertSame([], app(Corrections::class)->proposals($this->event()));
        $credit = Invoice::query()->where('type', 'credit_note')->where('corrects_id', $deposit->id)->sole();
        $this->assertSame([-5000, -2500, -2500], [$credit->total_cents, (int) $credit->lines()->sum('discount_cents'), (int) $credit->lines()->sum('member_discount_cents')]);

        // Ben is cancelled: the deposit is not paid back and stays as invoiced, the balance goes; Cat stays the second child.
        app(Registrations::class)->cancel($ben->load('event'), 'ill');
        $proposals = collect(app(Corrections::class)->proposals($this->event()))->keyBy(fn (array $p): string => (string) $p['invoice']->installment_key);
        $this->assertSame(['balance'], $proposals->keys()->all());
        $this->assertSame(37000 + 37000, $proposals['balance']['new']);
        app(Corrections::class)->correct($this->event(), $proposals['balance']['invoice'], 'ill');
        $this->assertSame(['Ann' => [0, 0], 'Ben' => [5000, 0], 'Cat' => [2500, 0]], $this->invoicedDiscounts());
        $this->assertSame([], app(Corrections::class)->proposals($this->event()));
    }
}

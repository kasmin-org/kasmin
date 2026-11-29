<?php

namespace Tests\Feature\Finance;

use App\Models\Event;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\MembershipType;
use App\Models\Participation;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Refund;
use App\Support\Events\Registrations;
use App\Support\Finance\Corrections;
use App\Support\Finance\Invoices;
use App\Support\Finance\MembershipFees;
use App\Support\Finance\Payments;
use App\Support\Install\Defaults;
use App\Support\People\Children;
use App\Support\People\Guardianships;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * R2 (0.34): one invoice per paying person and instalment, the sibling discount counts the whole family (everybody linked
 * through legal guardians), whoever pays. Price 450, deposit 100 (not refundable), balance 350 (refundable until 30 days
 * before) with a sibling discount of 20 per position (cap 3).
 */
class PayersTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    private Person $alex;

    private Person $robin;

    private Person $jo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-01-15 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->event = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open',
            'sibling_mode' => 'staggered', 'sibling_amount_cents' => 2000, 'sibling_cap_position' => 3]);
        $this->event->roles()->create(['role_key' => 'child', 'capacity' => 40, 'price_cents' => 45000]);
        $this->event->roles()->create(['role_key' => 'helper', 'capacity' => 10, 'price_cents' => 20000, 'counts_as_sibling' => false]);
        $this->event->installments()->create(['key' => 'deposit', 'label' => ['en' => 'Deposit'], 'kind' => 'fixed', 'amount_cents' => 10000, 'due_days' => 14, 'refundable' => false, 'discounts_apply' => false, 'sort' => 1]);
        $this->event->installments()->create(['key' => 'balance', 'label' => ['en' => 'Balance'], 'kind' => 'rest', 'due_date' => '2027-06-01', 'refundable' => true, 'refund_until_days' => 30, 'discounts_apply' => true, 'sort' => 2]);
        $this->alex = $this->adult('Alex', 'Ash', ['street' => 'Main street 1', 'postal_code' => '1010', 'city' => 'Vienna', 'country' => 'AT']);
        $this->robin = $this->adult('Robin', 'Birch', ['street' => 'Side street 2', 'postal_code' => '8010', 'city' => 'Graz', 'country' => 'AT']);
        $this->jo = $this->adult('Jo', 'Cedar', []);
    }

    /** @param  array<string, string>  $address */
    private function adult(string $first, string $last, array $address): Person
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => $last, 'birth_date' => '1985-01-01', 'locale' => 'en'] + $address);
        $person->contactPoints()->create(['type' => 'email', 'value' => strtolower($first).'@example.org', 'is_primary' => true]);

        return $person;
    }

    /**
     * A child registered by the administration; the legal guardian linked first pays (R2).
     *
     * @param  list<Person>  $guardians
     */
    private function child(string $name, string $birth, array $guardians, bool $register = true): Person
    {
        $child = Person::factory()->create(['first_name' => $name, 'last_name' => 'Ash', 'birth_date' => $birth, 'locale' => 'en']);
        foreach ($guardians as $guardian) {
            app(Guardianships::class)->add($child, $guardian, 'admin');
        }
        if ($register) {
            $this->register($child);
        }

        return $child;
    }

    private function register(Person $person, string $role = 'child'): Participation
    {
        return Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $person->id, 'role_key' => $role, 'status' => 'registered', 'registered_at' => now()]);
    }

    private function fresh(): Event
    {
        return Event::query()->findOrFail($this->event->id);
    }

    private function invoiceRun(string $installment): int
    {
        $event = $this->fresh();

        return app(Invoices::class)->draftRun($event, $event->installments()->where('key', $installment)->firstOrFail());
    }

    private function issueAll(string $installment): void
    {
        foreach (Invoice::query()->where('installment_key', $installment)->where('status', 'draft')->orderBy('id')->get() as $invoice) {
            app(Invoices::class)->issue($invoice);
        }
    }

    /** The valid invoice of a payer for an instalment. */
    private function invoiceOf(Person $payer, string $installment): ?Invoice
    {
        return Invoice::query()->where('type', 'invoice')->where('installment_key', $installment)->where('payer_id', $payer->id)
            ->whereNotIn('status', ['cancelled', 'corrected'])->with('lines')->first();
    }

    /**
     * What the valid invoices of an instalment say, by payer: the person of each line (by name) with its amount.
     *
     * @return array<string, array<string, int>>
     */
    private function billed(string $installment): array
    {
        $result = [];
        $invoices = Invoice::query()->where('type', 'invoice')->where('installment_key', $installment)->whereNotIn('status', ['cancelled', 'corrected'])
            ->with('lines', 'payer')->orderBy('id')->get();
        foreach ($invoices as $invoice) {
            foreach ($invoice->lines->sortBy('sort') as $line) {
                $result[(string) $invoice->payer?->first_name][(string) Person::query()->whereKey($line->person_id)->value('first_name')] = $line->amount_cents;
            }
        }
        array_walk($result, fn (array &$lines) => ksort($lines));

        return $result;
    }

    /** @return list<array{0: int, 1: int, 2: int}> invoice, old and new total of every proposed correction */
    private function proposals(): array
    {
        return array_map(fn ($p) => [$p['invoice']->id, $p['old'], $p['new']], app(Corrections::class)->proposals($this->fresh()));
    }

    public function test_children_of_the_same_payer_share_one_invoice_per_instalment(): void
    {
        $kim = $this->child('Kim', '2014-01-01', [$this->alex]);
        $sam = $this->child('Sam', '2016-01-01', [$this->alex, $this->robin]); // Robin is a legal guardian too, but Alex pays
        $this->register($this->alex, 'helper'); // what Alex pays for himself is on the same invoice

        $this->assertSame(1, $this->invoiceRun('deposit'));
        $this->assertSame(1, $this->invoiceRun('balance'));
        $this->assertSame(0, $this->invoiceRun('deposit'), 'run is idempotent');
        $this->assertSame([
            'deposit' => ['Alex' => ['Alex' => 10000, 'Kim' => 10000, 'Sam' => 10000]],
            'balance' => ['Alex' => ['Alex' => 10000, 'Kim' => 35000, 'Sam' => 33000]],
        ], ['deposit' => $this->billed('deposit'), 'balance' => $this->billed('balance')]);

        $deposit = $this->invoiceOf($this->alex, 'deposit') ?? throw new RuntimeException('no invoice');
        $this->assertSame([30000, 'Alex Ash', "Main street 1\n1010 Vienna"], [$deposit->total_cents, $deposit->payer_name, $deposit->payer_address]);
        $this->assertNull($this->invoiceOf($this->robin, 'deposit'), 'a legal guardian who does not pay gets no invoice');
        $this->assertEqualsCanonicalizing([$kim->id, $sam->id, $this->alex->id], $deposit->lines->pluck('person_id')->all());
    }

    /** @return array<string, array{0: string}> */
    public static function families(): array
    {
        return ['Sam is a child of Alex and Robin' => ['child of both'], 'half siblings through Jo' => ['half siblings']];
    }

    #[DataProvider('families')]
    public function test_different_payers_in_one_family_get_own_invoices_and_the_sibling_discount_counts_the_whole_family(string $family): void
    {
        if ($family === 'child of both') {
            $kim = $this->child('Kim', '2014-01-01', [$this->alex]);
            $sam = $this->child('Sam', '2016-01-01', [$this->alex, $this->robin]);
            app(Guardianships::class)->setPayer($sam, $this->robin, 'admin');
        } else {
            $kim = $this->child('Kim', '2014-01-01', [$this->alex, $this->jo]);
            $sam = $this->child('Sam', '2016-01-01', [$this->robin, $this->jo]);
        }
        $this->assertSame([$this->alex->id, $this->robin->id], [Guardianships::payerOf($kim)?->id, Guardianships::payerOf($sam)?->id]);

        $this->assertSame(2, $this->invoiceRun('deposit'));
        $this->assertSame(2, $this->invoiceRun('balance'));
        $this->assertSame(['Alex' => ['Kim' => 10000], 'Robin' => ['Sam' => 10000]], $this->billed('deposit'));
        // Kim is the oldest child of the family and pays the full price; Sam gets the discount of the 2nd child on Robin's invoice.
        $this->assertSame(['Alex' => ['Kim' => 35000], 'Robin' => ['Sam' => 33000]], $this->billed('balance'));
        $robins = $this->invoiceOf($this->robin, 'balance') ?? throw new RuntimeException('no invoice');
        $line = $robins->lines->sole();
        $this->assertSame([2000, 'sibling', 2], [$line->discount_cents, $line->discount_kind, $line->discount_position]);
        $this->assertSame("Side street 2\n8010 Graz", $robins->payer_address, 'the address of the payer');

        // Kim cancels: Sam is the first child now – the correction is proposed for the other payer's invoice too.
        $this->issueAll('balance');
        $alex = $this->invoiceOf($this->alex, 'balance') ?? throw new RuntimeException('no invoice');
        $robin = $this->invoiceOf($this->robin, 'balance') ?? throw new RuntimeException('no invoice');
        app(Registrations::class)->cancel(Participation::query()->where('person_id', $kim->id)->firstOrFail()->load('event'));
        $proposals = $this->proposals();
        sort($proposals);
        $this->assertSame([[$alex->id, 35000, 0], [$robin->id, 33000, 35000]], $proposals);
    }

    public function test_a_child_whose_payer_changes_after_the_invoice_is_not_invoiced_twice(): void
    {
        $this->child('Kim', '2014-01-01', [$this->alex]);
        $sam = $this->child('Sam', '2016-01-01', [$this->alex, $this->robin]);
        $this->invoiceRun('deposit');
        $this->issueAll('deposit');
        $deposit = $this->invoiceOf($this->alex, 'deposit') ?? throw new RuntimeException('no invoice');

        app(Guardianships::class)->setPayer($sam, $this->robin, 'admin');
        $this->assertSame(0, $this->invoiceRun('deposit'), 'Sam is on a valid invoice of the instalment already');
        $this->assertSame([], $this->proposals(), 'no change of the invoice that was sent: no splitting');

        // Robin gets an invoice for a child of his own – Sam does not move over to it.
        $this->child('Lou', '2017-01-01', [$this->robin]);
        $this->assertSame(1, $this->invoiceRun('deposit'));
        $this->issueAll('deposit');
        $this->assertSame([], $this->proposals());
        $this->assertSame(['Alex' => ['Kim' => 10000, 'Sam' => 10000], 'Robin' => ['Lou' => 10000]], $this->billed('deposit'));
        $this->assertSame(1, InvoiceLine::query()->where('person_id', $sam->id)->whereHas('invoice', fn ($q) => $q->where('installment_key', 'deposit')->where('type', 'invoice'))->count());
        $this->assertSame('issued', Invoice::query()->whereKey($deposit->id)->value('status'));

        // The next instalment follows the new payer; the family is still one for the discount (Kim 1st, Sam 2nd, Lou 3rd).
        $this->assertSame(2, $this->invoiceRun('balance'));
        $this->assertSame(['Alex' => ['Kim' => 35000], 'Robin' => ['Lou' => 31000, 'Sam' => 33000]], $this->billed('balance'));
    }

    public function test_a_newcomer_for_a_payer_with_an_invoice_is_added_by_a_correction(): void
    {
        $this->child('Kim', '2014-01-01', [$this->alex]);
        $this->invoiceRun('deposit');
        $this->issueAll('deposit');
        $deposit = $this->invoiceOf($this->alex, 'deposit') ?? throw new RuntimeException('no invoice');
        app(Payments::class)->record($deposit, 10000, Carbon::now());

        $this->child('Sam', '2016-01-01', [$this->alex]);
        $this->assertSame(0, $this->invoiceRun('deposit'), 'no second invoice for Alex');
        $this->assertSame([[$deposit->id, 10000, 20000]], $this->proposals());

        $new = app(Corrections::class)->correct($this->fresh(), $deposit, 'Sam registered') ?? throw new RuntimeException('no new invoice');
        $this->assertSame([$this->alex->id, 20000, 10000, 'partially_paid'], [$new->payer_id, $new->total_cents, $new->paid_cents, $new->status], 'the payment moved over');
        $this->assertSame('corrected', Invoice::query()->whereKey($deposit->id)->value('status'));
        $this->assertSame(['Alex' => ['Kim' => 10000, 'Sam' => 10000]], $this->billed('deposit'));
        $this->assertSame([], $this->proposals());
    }

    public function test_without_children_and_legal_guardians_there_is_no_sibling_discount(): void
    {
        $this->child('Kim', '2014-01-01', [$this->alex]);
        $this->child('Sam', '2016-01-01', [$this->alex]);
        try {
            Children::set(false, 'test');
            $this->fail('switched off while legal guardians are linked');
        } catch (RuntimeException) {
            $this->assertTrue(Children::used());
        }
        // Set directly (V6): even with links left from before, nobody is a sibling while the switch is off.
        Settings::set('use_children', '0');

        $this->assertSame(1, $this->invoiceRun('balance'));
        $this->assertSame(['Alex' => ['Kim' => 35000, 'Sam' => 35000]], $this->billed('balance'));
        $this->assertSame(0, (int) InvoiceLine::query()->sum('discount_cents'));

        // Switched on again, the draft gets the discount of the 2nd child.
        Settings::set('use_children', '1');
        $this->assertSame(1, app(Corrections::class)->refreshDrafts($this->fresh()));
        $this->assertSame(['Alex' => ['Kim' => 35000, 'Sam' => 33000]], $this->billed('balance'));
    }

    public function test_a_credit_after_a_cancellation_belongs_to_the_payer_of_the_invoice(): void
    {
        $this->child('Kim', '2014-01-01', [$this->alex]);
        $sam = $this->child('Sam', '2016-01-01', [$this->alex, $this->robin]);
        $this->invoiceRun('balance');
        $this->issueAll('balance');
        $balance = $this->invoiceOf($this->alex, 'balance') ?? throw new RuntimeException('no invoice');
        $this->assertSame(68000, $balance->total_cents);
        app(Payments::class)->record($balance, 68000, Carbon::now());
        $this->assertSame([$this->alex->id], Payment::query()->pluck('payer_id')->all());

        // Robin pays for Sam from now on; Sam cancels. What Alex paid for Sam is Alex's credit.
        app(Guardianships::class)->setPayer($sam, $this->robin, 'admin');
        app(Registrations::class)->cancel(Participation::query()->where('person_id', $sam->id)->firstOrFail()->load('event'), 'ill');
        $new = app(Corrections::class)->correct($this->fresh(), $balance, 'Sam cancelled') ?? throw new RuntimeException('no new invoice');
        $this->assertSame([$this->alex->id, 35000, 'paid'], [$new->payer_id, $new->total_cents, $new->status]);
        $credit = Payment::query()->where('match', 'credit')->sole();
        $refund = Refund::query()->sole();
        $this->assertSame([33000, $this->alex->id], [$credit->amount_cents, $credit->payer_id]);
        $this->assertSame([33000, $this->alex->id, $credit->id], [$refund->amount_cents, $refund->payer_id, $refund->payment_id]);
        $this->assertSame(68000, (int) Payment::query()->sum('amount_cents'), 'no money appears or disappears');

        // Cancelled as a whole: everything paid is a credit of the payer of the invoice.
        app(Invoices::class)->cancel($new->refresh(), 'Camp cancelled');
        $this->assertSame([[35000, $this->alex->id], [33000, $this->alex->id]], Payment::query()->where('match', 'credit')->orderByDesc('amount_cents')->get()->map(fn (Payment $p) => [$p->amount_cents, $p->payer_id])->all());
        $this->assertSame([$this->alex->id], Refund::query()->pluck('payer_id')->unique()->values()->all());
    }

    public function test_membership_fees_are_one_invoice_per_payer(): void
    {
        $type = MembershipType::query()->where('key', 'child')->firstOrFail();
        $type->update(['fee_cents' => 5000]);
        $kim = $this->child('Kim', '2014-01-01', [$this->alex], register: false);
        $sam = $this->child('Sam', '2016-01-01', [$this->alex, $this->robin], register: false);
        $lou = $this->child('Lou', '2017-01-01', [$this->robin], register: false);
        $max = $this->adult('Max', 'Dale', []); // a member without legal guardians pays himself
        foreach ([$kim, $sam, $lou, $max] as $member) {
            $member->memberships()->create(['membership_type_id' => $type->id, 'starts_on' => '2027-01-01']);
        }

        $fees = app(MembershipFees::class);
        $pending = $fees->pending(2027);
        $this->assertCount(3, $pending, 'Alex, Robin and Max');
        foreach ($pending as $group) {
            $fees->draft(2027, $group);
        }
        $invoices = Invoice::query()->where('installment_key', 'membership-2027')->with('lines')->orderBy('id')->get();
        $this->assertSame([
            [$this->alex->id, 10000, [$kim->id, $sam->id], "Main street 1\n1010 Vienna"],
            [$this->robin->id, 5000, [$lou->id], "Side street 2\n8010 Graz"],
            [$max->id, 5000, [$max->id], null],
        ], $invoices->map(fn (Invoice $i) => [$i->payer_id, $i->total_cents, $i->lines->sortBy('sort')->pluck('person_id')->all(), $i->payer_address])->sortBy(fn ($row) => $row[0])->values()->all());
        $this->assertCount(0, $fees->pending(2027));
    }
}

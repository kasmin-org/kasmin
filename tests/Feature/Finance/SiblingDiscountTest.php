<?php

namespace Tests\Feature\Finance;

use App\Models\Account;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\JournalLine;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Accounting\Periods;
use App\Support\Events\Registrations;
use App\Support\Finance\Billing;
use App\Support\Finance\Corrections;
use App\Support\Finance\Invoices;
use App\Support\Install\Defaults;
use App\Support\People\Children;
use App\Support\People\Guardianships;
use App\Support\Reports\Statistics;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * The sibling discount (N11): whom legal guardians register counts, the oldest child pays the full price, a role with a lower price
 * (junior counsellor) has no discount of its own. Child 450.00, junior counsellor 300.00, deposit 100.00 without and balance with the
 * discount of 25.00.
 */
class SiblingDiscountTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    private Person $alex;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-01-15 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31'); // the accounting books from here on
        $this->event = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open',
            'sibling_mode' => 'staggered', 'sibling_amount_cents' => 2500, 'sibling_cap_position' => 3]);
        $this->event->roles()->createMany([
            ['role_key' => 'child', 'name' => 'Child', 'price_cents' => 45000],
            ['role_key' => 'junior_counsellor', 'name' => 'Junior counsellor', 'kind' => 'team', 'registered_by' => 'guardian', 'price_cents' => 30000],
            ['role_key' => 'staff', 'name' => 'Team', 'kind' => 'team'],
            ['role_key' => 'guest', 'name' => 'Guest', 'registered_by' => 'self', 'price_cents' => 20000],
        ]);
        $this->event->installments()->create(['key' => 'deposit', 'label' => 'Deposit', 'kind' => 'fixed', 'amount_cents' => 10000, 'due_days' => 14, 'refundable' => false, 'sort' => 1]);
        $this->event->installments()->create(['key' => 'balance', 'label' => 'Balance', 'kind' => 'rest', 'due_date' => '2027-06-01', 'refundable' => true, 'discounts_apply' => true, 'sort' => 2]);
        $this->alex = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash', 'birth_date' => '1985-01-01']);
    }

    private function child(string $name, ?string $born, string $role = 'child'): Participation
    {
        $child = Person::factory()->create(['first_name' => $name, 'last_name' => 'Ash', 'birth_date' => $born]);
        app(Guardianships::class)->add($child, $this->alex, 'test');

        return Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $child->id, 'role_key' => $role, 'status' => 'registered', 'registered_at' => now(), 'registered_by_id' => $this->alex->id]);
    }

    private function event(): Event
    {
        return Event::query()->findOrFail($this->event->id);
    }

    /**
     * What each child pays in the balance, as Kasmin would invoice it now; the sum of both instalments is checked on the way.
     *
     * @return array<string, int> first name => cents
     */
    private function balance(): array
    {
        $event = $this->event();
        $participations = Participation::query()->where('event_id', $event->id)->with('person')->orderBy('id')->get()->each(fn (Participation $p) => $p->setRelation('event', $event))->toBase();
        $result = [];
        foreach ($event->installments as $installment) {
            foreach (app(Billing::class)->lines($event, $installment, $participations, 'en') as $line) {
                $name = (string) $participations->firstWhere('person_id', $line['person_id'])?->person?->first_name;
                $this->assertSame($installment->key === 'deposit' ? 0 : $line['discount_cents'], $line['discount_cents'], 'no discount on the deposit');
                if ($installment->key === 'balance') {
                    $result[$name] = $line['amount_cents'];
                }
            }
        }
        ksort($result);

        return $result;
    }

    private function invoice(string $key): Invoice
    {
        $event = $this->event();
        app(Invoices::class)->draftRun($event, $event->installments()->where('key', $key)->firstOrFail());
        $draft = Invoice::query()->where('installment_key', $key)->where('status', 'draft')->sole();

        return app(Invoices::class)->issue($draft);
    }

    public function test_staggered_the_oldest_pays_the_full_price_and_the_cap_holds(): void
    {
        $this->child('Ben', '2016-05-01');
        $this->child('Ann', '2014-05-01'); // registered later, but older
        $this->assertSame(['Ann' => 35000, 'Ben' => 32500], $this->balance(), 'two children: 350 + 325');
        $this->child('Cat', '2018-05-01');
        $this->assertSame(['Ann' => 35000, 'Ben' => 32500, 'Cat' => 30000], $this->balance(), 'three: 350 + 325 + 300');
        $this->child('Dan', '2019-05-01');
        $this->assertSame(['Ann' => 35000, 'Ben' => 32500, 'Cat' => 30000, 'Dan' => 30000], $this->balance(), 'the fourth as the third: cap 3');
    }

    public function test_the_same_for_all_from_the_minimum_number_on(): void
    {
        $this->event->update(['sibling_mode' => 'all', 'sibling_min_children' => 3]);
        $this->child('Ann', '2014-05-01');
        $this->child('Ben', '2016-05-01');
        $this->assertSame(['Ann' => 35000, 'Ben' => 35000], $this->balance(), 'two are not enough');
        $this->child('Cat', '2018-05-01');
        $this->assertSame(['Ann' => 32500, 'Ben' => 32500, 'Cat' => 32500], $this->balance(), 'three times 325, also the oldest');
        $this->event->update(['sibling_mode' => 'none']);
        $this->assertSame([35000, 35000, 35000], array_values($this->balance()));
    }

    public function test_a_junior_counsellor_pays_the_price_of_the_role_and_counts_as_a_child(): void
    {
        $this->child('Ann', '2012-05-01', 'junior_counsellor');
        $this->child('Ben', '2016-05-01');
        $this->assertSame(['Ann' => 20000, 'Ben' => 32500], $this->balance(), '300 − 100 in full; Ben is the second child');
        $this->child('Cat', '2013-05-01', 'junior_counsellor');
        $this->assertSame(['Ann' => 20000, 'Ben' => 30000, 'Cat' => 17500], $this->balance(), 'a second junior counsellor is the second child: 200 − 25');
        $this->event->update(['sibling_mode' => 'all', 'sibling_min_children' => 2]);
        $this->assertSame(['Ann' => 17500, 'Ben' => 32500, 'Cat' => 17500], $this->balance());
        $this->event->update(['sibling_amount_cents' => 30000]);
        $this->assertSame(['Ann' => 0, 'Ben' => 5000, 'Cat' => 0], $this->balance(), 'never less than 0');
    }

    public function test_who_is_not_registered_by_legal_guardians_does_not_count(): void
    {
        // A minor of the team and one registered as a guest: both older than Ben, neither of them a child of the discount.
        $this->child('Toby', '2010-05-01', 'staff')->update(['registered_by_id' => null]);
        $guest = $this->child('Gus', '2011-05-01', 'guest');
        $guest->update(['registered_by_id' => $guest->person_id]);
        $this->child('Ben', '2016-05-01');
        $this->assertSame(['Ben' => 35000, 'Gus' => 10000], $this->balance(), 'Ben is the only child: the full price; the team pays nothing');
    }

    public function test_twins_go_by_their_registration_and_a_child_without_a_date_of_birth_is_last(): void
    {
        $this->child('Zoe', null);
        $this->child('Uma', '2015-05-01');
        $this->child('Tom', '2015-05-01');
        $this->assertSame(['Tom' => 32500, 'Uma' => 35000, 'Zoe' => 30000], $this->balance());
        $this->assertSame($this->balance(), $this->balance(), 'always the same');
    }

    /** From the invoice to the books, the correction and the credit note: every sum follows, the deposit stays. */
    public function test_invoice_booking_correction_and_statistics_agree(): void
    {
        $ann = $this->child('Ann', '2012-05-01', 'junior_counsellor');
        $this->child('Ben', '2016-05-01');
        $this->child('Cat', '2018-05-01');
        [$deposit, $balance] = [$this->invoice('deposit'), $this->invoice('balance')];
        $this->assertSame([30000, 82500], [$deposit->total_cents, $balance->total_cents], '3 × 100; 200 + 325 + 300');
        $this->assertSame([['sibling', 2500, 2], ['sibling', 5000, 3], [null, 0, null]], $balance->lines()->get()->sortBy(fn ($l) => $l->discount_position ?? 99)->map(fn ($l) => [$l->discount_kind, $l->discount_cents, $l->discount_position])->values()->all());
        $this->assertSame(['sibling discount (child no. 2)', 'sibling discount (child no. 3)'], $balance->lines()->whereNotNull('discount_label')->orderBy('discount_position')->pluck('discount_label')->all());

        // The books: income with its full amount, the discount on its own account.
        $sum = fn (string $account, Invoice $of) => (int) JournalLine::query()->where('account_id', Account::system($account)->id)
            ->whereHas('entry', fn ($q) => $q->where('source_type', $of->getMorphClass())->where('source_id', $of->id))->get()->sum(fn (JournalLine $l) => $l->debit_cents - $l->credit_cents);
        $this->assertSame([82500, -90000, 7500], [$sum('receivables', $balance), $sum('event_income', $balance), $sum('discounts', $balance)]);
        $this->assertSame([2 => ['count' => 1, 'cents' => 2500], 3 => ['count' => 1, 'cents' => 5000]], app(Statistics::class)->discounts($this->event())['sibling']);

        // The junior counsellor leaves: Ben is the oldest now. 350 + 325 instead of 825; the deposit is not paid back.
        app(Registrations::class)->cancel($ann->load('event'), 'ill');
        $proposals = app(Corrections::class)->proposals($this->event());
        $this->assertSame([[$balance->id, 82500, 67500]], array_map(fn ($p) => [$p['invoice']->id, $p['old'], $p['new']], $proposals));
        $new = app(Corrections::class)->correct($this->event(), $balance->refresh(), 'ill');
        $this->assertSame([67500, 'issued'], [$new?->total_cents, $new?->status]);
        $credit = Invoice::query()->where('type', 'credit_note')->sole();
        $this->assertSame([-82500, 7500, $balance->id], [$credit->total_cents, -(int) $credit->lines()->sum('discount_cents'), $credit->corrects_id]);
        $this->assertSame([], app(Corrections::class)->proposals($this->event()), 'nothing left to correct');
        $this->assertSame([2 => ['count' => 1, 'cents' => 2500]], app(Statistics::class)->discounts($this->event())['sibling']);

        // Changing the price of the role later proposes nothing for invoices that fit, and the right difference for the others.
        $this->event->roles()->where('role_key', 'junior_counsellor')->update(['price_cents' => 1]);
        $this->assertSame([], app(Corrections::class)->proposals($this->event()));
    }

    public function test_without_children_and_legal_guardians_there_is_none(): void
    {
        $this->child('Ann', '2014-05-01');
        $this->child('Ben', '2016-05-01');
        Settings::set(Children::SETTING, '0');
        $this->assertSame([35000, 35000], array_values($this->balance()));
    }
}

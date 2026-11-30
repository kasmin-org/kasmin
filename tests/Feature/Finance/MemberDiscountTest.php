<?php

namespace Tests\Feature\Finance;

use App\Filament\Resources\Events\Pages\EditEvent;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\MembershipType;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\Periods;
use App\Support\Finance\Billing;
use App\Support\Finance\Corrections;
use App\Support\Finance\InvoicePdf;
use App\Support\Finance\Invoices;
use App\Support\Install\Defaults;
use App\Support\People\Guardianships;
use App\Support\People\Memberships;
use App\Support\Reports\Statistics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Member discount per event and role (V5): for members of a yearly type on the day of the registration, an amount or a
 * percentage of the price, a position of its own on the invoice – also together with the sibling discount. The examples of
 * the documentation.
 */
class MemberDiscountTest extends TestCase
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
        $this->member = MembershipType::query()->create(['name' => 'Club member', 'pays_fee' => true, 'fee_cents' => 3000]);
        $this->event = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open',
            'sibling_mode' => 'staggered', 'sibling_amount_cents' => 2500, 'sibling_cap_position' => 3]);
        $this->event->roles()->create(['role_key' => 'child', 'price_cents' => 42000, 'member_discount_percent' => 10]);
        $this->event->roles()->create(['name' => 'Vision seekers', 'registered_by' => 'self', 'counts_as_sibling' => false, 'price_cents' => 45000, 'member_discount_cents' => 2000]);
        $this->event->installments()->create(['key' => 'deposit', 'label' => 'Deposit', 'kind' => 'fixed', 'amount_cents' => 10000, 'due_days' => 14, 'discounts_apply' => false, 'sort' => 1]);
        $this->event->installments()->create(['key' => 'balance', 'label' => 'Balance', 'kind' => 'rest', 'due_date' => '2027-06-01', 'discounts_apply' => true, 'sort' => 2]);
        $this->guardian = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash', 'birth_date' => '1985-01-01', 'locale' => 'en']);
    }

    private function join(string $first, string $birth, string $role = 'child', bool $member = false): Participation
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Ash', 'birth_date' => $birth, 'locale' => 'en']);
        if ($role === 'child') {
            app(Guardianships::class)->add($person, $this->guardian, 'admin');
        }
        if ($member) {
            Memberships::add($person, $this->member, '2026-01-01');
        }

        return Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $person->id, 'role_key' => $role, 'status' => 'registered', 'registered_at' => now(),
            'registered_by_id' => $role === 'child' ? $this->guardian->id : $person->id]);
    }

    private function invoice(string $installment, ?Person $payer = null): Invoice
    {
        $event = Event::query()->findOrFail($this->event->id);
        app(Invoices::class)->draftRun($event, $event->installments()->where('key', $installment)->firstOrFail());

        return Invoice::query()->where('installment_key', $installment)->where('payer_id', ($payer ?? $this->guardian)->id)->where('status', 'draft')->with('lines')->sole();
    }

    /** @return list<string> the positions as on the invoice */
    private function positions(Invoice $invoice): array
    {
        $rows = [];
        foreach ($invoice->lines()->orderBy('sort')->get() as $line) {
            $rows[] = $line->description.' '.$line->grossCents();
            if ($line->hasOwnDiscountLine()) {
                $rows[] = $line->discount_label.' −'.$line->discount_cents;
            }
            if ($line->hasMemberDiscountLine()) {
                $rows[] = $line->member_discount_label.' −'.$line->member_discount_cents;
            }
        }

        return $rows;
    }

    public function test_an_amount_for_members_of_a_yearly_type_on_the_balance(): void
    {
        $seeker = $this->join('Sky', '1990-01-01', 'vision_seekers', member: true);
        $other = $this->join('Rain', '1991-01-01', 'vision_seekers');
        $this->assertSame(['Deposit – Sky Ash 10000'], $this->positions($this->invoice('deposit', $seeker->person)), 'not on an instalment without discounts');
        $balance = $this->invoice('balance', $seeker->person);
        $this->assertSame(['Balance – Sky Ash 35000', 'Member discount −2000'], $this->positions($balance));
        $this->assertSame(33000, $balance->total_cents, '450 − 100 − 20');
        $this->assertSame(35000, $this->invoice('balance', $other->person)->total_cents, 'no member: no discount');
    }

    public function test_a_percentage_together_with_the_sibling_discount_each_its_own_position(): void
    {
        $this->join('Ann', '2014-01-01');
        $this->join('Ben', '2016-01-01', member: true);
        $balance = $this->invoice('balance');
        $this->assertSame(['Balance – Ann Ash 32000', 'Balance – Ben Ash 32000', 'sibling discount (child no. 2) −2500', 'Member discount (10 %) −4200'], $this->positions($balance));
        $this->assertSame(32000 + 32000 - 2500 - 4200, $balance->total_cents);

        $html = view('pdf.invoice', ['invoice' => $balance, 'paid' => false, 'qr' => null, 'org' => InvoicePdf::organisation(), 'locale' => 'en'])->render();
        $this->assertStringContainsString('Member discount (10 %)', $html);
        $this->assertStringContainsString('−'.Invoice::money(4200), $html);

        // Booked: the income before the discounts, both discounts on the account of the discounts; the credit note mirrors it.
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $issued = app(Invoices::class)->issue($balance);
        $entry = JournalEntry::query()->where('source_id', $issued->id)->where('kind', 'invoice')->with('lines')->sole();
        $this->assertSame(6700, (int) $entry->lines->where('account_id', Account::system('discounts')->id)->sum('debit_cents'));
        $credit = app(Invoices::class)->cancel($issued, 'wrong');
        $this->assertSame(-4200, (int) $credit->lines()->where('member_discount_cents', '!=', 0)->value('member_discount_cents'));
        $this->assertSame(-$issued->total_cents, $credit->total_cents);
    }

    public function test_the_day_of_the_registration_counts_and_members_for_the_duration_of_an_event_get_none(): void
    {
        $late = $this->join('Late', '1990-01-01', 'vision_seekers');
        Memberships::add($late->person ?? $this->fail(), $this->member, '2027-02-01');
        $this->assertSame(35000, $this->invoice('balance', $late->person)->total_cents, 'no member on the day of the registration');

        $quest = MembershipType::query()->create(['name' => 'For the quest', 'validity' => 'event', 'pays_fee' => false]);
        $guest = $this->join('Guest', '1990-01-01', 'vision_seekers');
        Memberships::add(Person::factory()->create(), $this->member); // somebody else
        $guest->person?->memberships()->create(['membership_type_id' => $quest->id, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31']);
        $this->assertSame(35000, $this->invoice('balance', $guest->person)->total_cents, 'a membership for the duration of an event is no membership of a yearly type');

        $reduced = $this->join('Reduced', '1990-01-01', 'vision_seekers', member: true);
        $reduced->forceFill(['price_cents' => 20000, 'price_reason' => 'fund'])->save();
        $this->assertSame(10000, $this->invoice('balance', $reduced->person)->total_cents, 'a reduced place keeps its price');
    }

    public function test_never_more_than_is_left_and_counted_in_the_statistics(): void
    {
        $this->event->roles()->where('role_key', 'vision_seekers')->update(['member_discount_cents' => 50000]);
        $seeker = $this->join('Sky', '1990-01-01', 'vision_seekers', member: true);
        $event = Event::query()->with('roles', 'installments', 'prices')->findOrFail($this->event->id);
        $lines = app(Billing::class)->lines($event, $event->installments->firstWhere('key', 'balance') ?? $this->fail(), collect([$seeker]), 'en');
        $this->assertSame([0, 35000], [$lines[0]['amount_cents'], $lines[0]['member_discount_cents']], 'at most what is left of the instalment');

        $this->event->roles()->where('role_key', 'vision_seekers')->update(['member_discount_cents' => 2000]);
        app(Invoices::class)->issue($this->invoice('balance', $seeker->person));
        $this->assertSame(['count' => 1, 'cents' => 2000], app(Statistics::class)->discounts($this->event)['member']);
        $this->assertSame(2000, app(Statistics::class)->costs($this->event)['discounts']);
    }

    public function test_rest_and_the_event_form_take_an_amount_or_a_percentage(): void
    {
        $admin = Person::factory()->create(['birth_date' => '1980-01-01']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $admin = self::loginAddress($admin, 'admin@example.org');
        $token = ApiToken::issue($admin, 'test', ['events:read', 'events:write', 'finance:read'])['plain'];
        $url = '/api/v1/events/'.$this->event->public_id;
        $this->withToken($token)->patchJson($url, ['roles' => [['role' => 'child', 'member_discount' => 15, 'member_discount_percent' => 5], ['name' => 'Vision seekers']]])
            ->assertUnprocessable()->assertJsonValidationErrors('roles.0.member_discount');
        $this->withToken($token)->patchJson($url, ['roles' => [['role' => 'child', 'member_discount' => 15, 'member_discount_percent' => 0], ['name' => 'Vision seekers']]])->assertOk()
            ->assertJsonPath('data.roles.0.member_discount', 15)->assertJsonPath('data.roles.0.member_discount_percent', 0)->assertJsonPath('data.roles.1.member_discount', 20);

        $this->join('Ben', '2016-01-01', member: true);
        $balance = app(Invoices::class)->issue($this->invoice('balance'));
        $this->withToken($token)->getJson('/api/v1/invoices/'.$balance->id)->assertOk()->assertJsonPath('data.lines.0.member_discount', 15)
            ->assertJsonPath('data.lines.0.member_discount_label', 'Member discount')->assertJsonPath('data.lines.0.gross', 320);

        $this->actingAs($admin);
        $page = Livewire::test(EditEvent::class, ['record' => $this->event->getRouteKey()]);
        $roles = $page->get('data.roles');
        $first = array_key_first($roles);
        $page->set("data.roles.{$first}.member_discount_percent", 10)->call('save')->assertHasFormErrors();
        $page->set("data.roles.{$first}.member_discount_cents", '0')->call('save')->assertHasNoFormErrors();
        $this->assertSame([0, 10], [(int) $this->event->roles()->where('role_key', 'child')->value('member_discount_cents'), (int) $this->event->roles()->where('role_key', 'child')->value('member_discount_percent')]);
    }

    /**
     * An amount or a percentage, never both (0.39.1): a role that has one gets the other through REST – the new one replaces
     * it, as the form asks to empty the other field; null empties a discount (update_event: "null empties a field").
     */
    public function test_rest_replaces_the_other_kind_of_member_discount(): void
    {
        $admin = Person::factory()->create(['birth_date' => '1980-01-01']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $token = ApiToken::issue(self::loginAddress($admin, 'admin@example.org'), 'test', ['events:read', 'events:write'])['plain'];
        $url = '/api/v1/events/'.$this->event->public_id;
        $role = $this->event->roles()->where('role_key', 'child')->firstOrFail();
        $role->update(['member_discount_cents' => 0, 'member_discount_percent' => 10]);

        $this->withToken($token)->patchJson($url, ['roles' => [['id' => $role->id, 'member_discount' => 5]]])->assertOk();
        $this->assertSame([500, 0], [(int) $role->refresh()->member_discount_cents, (int) $role->member_discount_percent]);
        $this->withToken($token)->patchJson($url, ['roles' => [['id' => $role->id, 'member_discount_percent' => 20]]])->assertOk();
        $this->assertSame([0, 20], [(int) $role->refresh()->member_discount_cents, (int) $role->member_discount_percent]);
        $this->withToken($token)->patchJson($url, ['roles' => [['id' => $role->id, 'member_discount_percent' => null]]])->assertOk();
        $this->assertSame([0, 0], [(int) $role->refresh()->member_discount_cents, (int) $role->member_discount_percent]);
    }

    /**
     * A run of the invoices looks up the membership type of a role once (0.39.1): 300 registrations made 1 400 queries of
     * roles and membership types each time.
     */
    public function test_a_run_of_the_invoices_looks_up_the_type_of_a_role_once(): void
    {
        $quest = MembershipType::query()->create(['name' => 'Quest member', 'validity' => 'event', 'pays_fee' => true, 'fee_cents' => 500]);
        $this->event->roles()->where('role_key', 'child')->update(['event_membership_type_id' => $quest->id]);
        foreach (['Ben', 'Cleo', 'Dan', 'Eli', 'Fay', 'Gus'] as $i => $name) {
            $this->join($name, '201'.$i.'-03-01', member: $i % 2 === 0);
        }
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        $balance = $this->invoice('balance');
        $this->assertNotEmpty($balance->lines);
        $types = count(array_filter($queries, fn (string $sql) => preg_match('/^select \* from \W?membership_types\W/', $sql) === 1));
        $this->assertLessThanOrEqual(2, $types, 'the type of the role once, not for every registration and step');
        app(Corrections::class)->refreshDrafts(Event::query()->findOrFail($this->event->id));
    }
}

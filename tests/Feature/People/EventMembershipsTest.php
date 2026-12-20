<?php

namespace Tests\Feature\People;

use App\Filament\Resources\Events\Pages\EditEvent;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PublicForm;
use App\Models\PublicSubmission;
use App\Models\Role;
use App\Support\Accounting\Periods;
use App\Support\Events\PublicForms;
use App\Support\Events\Registrations;
use App\Support\Finance\Corrections;
use App\Support\Finance\Invoices;
use App\Support\Finance\MembershipFees;
use App\Support\Import\PeopleImporter;
use App\Support\Install\Defaults;
use App\Support\Lists\EventLists;
use App\Support\People\EventMemberships;
use App\Support\People\Memberships;
use App\Support\People\PersonFields;
use App\Support\Privacy\DataExport;
use App\Support\Privacy\Privacy;
use App\Support\Reports\Statistics;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Membership for the duration of an event (V3/P2, decisions a–d): the example of the documentation, a vision quest of four
 * days for 150.00 with a membership of 5.00 for whoever is no member.
 */
class EventMembershipsTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    private MembershipType $type;

    private MembershipType $member;

    private Account $account;

    private CostCenter $club;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-01-15 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Mail::fake();
        $this->account = Account::query()->create(['number' => '4150', 'name' => 'Extraordinary members', 'type' => 'income']);
        $this->club = CostCenter::query()->create(['name' => 'Club']);
        // The type has a yearly fee and a joining fee for who is a member for good: a membership for the duration owes neither.
        $this->type = MembershipType::query()->create(['name' => 'Extraordinary member', 'pays_fee' => true, 'fee_cents' => 4000,
            'revenue_account_id' => $this->account->id, 'cost_center_id' => $this->club->id, 'joining_fee_cents' => 9900]);
        $this->member = MembershipType::query()->create(['name' => 'Tribe member', 'pays_fee' => true, 'fee_cents' => 3000]);
        $camp = CostCenter::query()->create(['name' => 'Vision quest', 'carries' => true]);
        $series = EventSeries::query()->create(['name' => 'Vision quests', 'cost_center_id' => $camp->id]);
        $this->event = Event::query()->create(['title' => 'Vision quest 2027', 'starts_at' => '2027-06-10 10:00', 'ends_at' => '2027-06-13 16:00', 'status' => 'open', 'event_series_id' => $series->id]);
        $this->event->roles()->create(['name' => 'Vision seekers', 'registered_by' => 'self', 'price_cents' => 15000, 'capacity' => 2, 'event_membership_type_id' => $this->type->id, 'event_membership_fee_cents' => 500]);
        $this->event->roles()->create(['name' => 'Team', 'kind' => 'team', 'registered_by' => 'admin']);
        $this->event->installments()->create(['label' => 'Deposit', 'kind' => 'fixed', 'amount_cents' => 5000, 'due_days' => 14, 'refundable' => false, 'discounts_apply' => false, 'sort' => 1]);
        $this->event->installments()->create(['label' => 'Balance', 'kind' => 'rest', 'due_date' => '2027-05-01', 'refundable' => true, 'discounts_apply' => true, 'sort' => 2]);
    }

    private function adult(string $first): Person
    {
        return Person::factory()->create(['first_name' => $first, 'last_name' => 'Quest', 'birth_date' => '1990-04-01']);
    }

    private function register(Person $person, string $role = 'vision_seekers'): Participation
    {
        return app(Registrations::class)->register($this->event, $person, $role, $person, true);
    }

    /** @return list<string> description: amount of the invoice of an instalment */
    private function invoice(string $installment, Person $payer): array
    {
        $event = Event::query()->findOrFail($this->event->id);
        $plan = $event->installments()->get()->first(fn ($i) => $i->labelText() === $installment) ?? $this->fail('no instalment '.$installment);
        app(Invoices::class)->draftRun($event, $plan);
        $invoice = Invoice::query()->where('payer_id', $payer->id)->where('installment_id', $plan->id)->sole();

        return array_values($invoice->lines()->orderBy('sort')->get()->map(fn ($l) => $l->description.': '.$l->amount_cents)->all());
    }

    public function test_the_membership_comes_with_the_accepted_registration_and_runs_from_the_first_to_the_last_day(): void
    {
        $robin = $this->adult('Robin');
        $p = $this->register($robin);
        $m = EventMemberships::of($p);
        $this->assertNotNull($m);
        $this->assertSame([$this->type->id, '2027-06-10', '2027-06-13', 0], [(int) $m->membership_type_id, $m->getAttribute('starts_on')->toDateString(), $m->getAttribute('ends_on')->toDateString(), $m->joining_fee_cents]);
        $this->assertSame('future', Memberships::status($m), 'it applies only from the first day');
        $this->assertFalse(EventMemberships::isMember($robin, Carbon::parse('2027-06-11')), 'a membership for the duration does not make a member of a yearly type');

        // Waitlist, offer and an open request make none; the confirmation of the request does.
        $this->register($this->adult('Sam'));
        $waiting = $this->register($this->adult('Wil'));
        $this->assertSame('waitlist', $waiting->status);
        $this->assertNull(EventMemberships::of($waiting));
        $waiting->update(['status' => 'offered']);
        $this->assertNull(EventMemberships::of($waiting));
        $this->event->update(['registration_binding' => false]);
        $this->event->roles()->where('role_key', 'vision_seekers')->update(['capacity' => null]);
        $request = $this->register($this->adult('Ria'));
        $this->assertSame('requested', $request->status);
        $this->assertNull(EventMemberships::of($request));
        $request->update(['status' => 'confirmed']);
        $this->assertNotNull(EventMemberships::of($request));
        // The team role names no membership type.
        $this->assertNull(EventMemberships::of($this->register($this->adult('Tea'), 'staff')), 'the key of the template Team');
    }

    public function test_members_get_none_and_every_event_makes_its_own(): void
    {
        $ann = $this->adult('Ann');
        Memberships::add($ann, $this->member, '2026-01-01');
        $this->assertNull(EventMemberships::of($this->register($ann)), 'a member on the first day');

        $robin = $this->adult('Robin');
        $this->register($robin);
        $evening = Event::query()->create(['title' => 'Open evening', 'starts_at' => '2027-09-01 18:00', 'ends_at' => '2027-09-01 21:00', 'status' => 'open']);
        $evening->roles()->create(['name' => 'Guests', 'registered_by' => 'self', 'price_cents' => 500, 'event_membership_type_id' => $this->type->id, 'event_membership_fee_cents' => 500]);
        app(Registrations::class)->register($evening, $robin, 'guests', $robin, true);
        $this->assertSame(['2027-06-10', '2027-09-01'], $robin->memberships()->oldest('starts_on')->get()->map(fn (Membership $m) => $m->getAttribute('starts_on')->toDateString())->all());

        // Who joins as a member before the event needs the membership for the duration no more.
        Memberships::add($robin, $this->member, '2027-03-01');
        $this->assertSame(['2027-03-01'], $robin->memberships()->get()->map(fn (Membership $m) => $m->getAttribute('starts_on')->toDateString())->all());
    }

    public function test_cancelled_before_the_start_it_is_deleted_later_it_ends_on_the_day_of_the_cancellation(): void
    {
        $early = $this->register($this->adult('Early'));
        $late = $this->register($this->adult('Late'));
        $registrations = app(Registrations::class);
        $registrations->cancel($early);
        $this->assertNull(EventMemberships::of($early));
        $this->assertSame(1, Membership::query()->count());

        $this->travelTo(Carbon::parse('2027-06-11 09:00'));
        $registrations->cancel($late->refresh());
        $this->assertSame('2027-06-11', EventMemberships::of($late)?->getAttribute('ends_on')->toDateString());
    }

    /**
     * RL7: cancelled before the first day, the membership is deleted and its fee goes with it – also from the deposit that is
     * not paid back; the deposit itself stays. Cancelled on or after the first day the fee stays (the membership applied).
     */
    public function test_cancelled_before_the_start_the_fee_goes_from_the_deposit_that_stays(): void
    {
        $early = $this->adult('Early');
        $late = $this->adult('Late');
        $this->register($early);
        $this->register($late);
        $event = Event::query()->findOrFail($this->event->id);
        $deposit = $event->installments()->get()->first(fn ($i) => $i->labelText() === 'Deposit') ?? $this->fail('no deposit');
        app(Invoices::class)->draftRun($event, $deposit);
        foreach (Invoice::query()->where('installment_id', $deposit->id)->get() as $invoice) {
            app(Invoices::class)->issue($invoice);
        }
        $registrations = app(Registrations::class);

        $registrations->cancel(Participation::query()->where('person_id', $early->id)->sole());
        $proposals = app(Corrections::class)->proposals(Event::query()->findOrFail($this->event->id));
        $this->assertCount(1, $proposals);
        $this->assertSame($early->id, $proposals[0]['invoice']->payer_id);
        $this->assertSame([5500, 5000], [$proposals[0]['old'], $proposals[0]['new']], 'the deposit stays, the fee of 5.00 goes');
        $this->assertSame(['Deposit – Early Quest'], array_column($proposals[0]['lines'], 'description'));

        $this->travelTo(Carbon::parse('2027-06-10 09:00'));
        $registrations->cancel(Participation::query()->where('person_id', $late->id)->sole());
        $this->assertSame([$early->id], array_map(fn (array $p) => $p['invoice']->payer_id, app(Corrections::class)->proposals(Event::query()->findOrFail($this->event->id))),
            'cancelled on the first day: the membership applied, its fee stays');
    }

    public function test_moving_the_event_moves_the_membership(): void
    {
        $p = $this->register($this->adult('Robin'));
        $this->event->update(['starts_at' => '2027-07-01 10:00', 'ends_at' => '2027-07-05 16:00']);
        $m = EventMemberships::of($p);
        $this->assertSame(['2027-07-01', '2027-07-05'], [$m?->getAttribute('starts_on')->toDateString(), $m?->getAttribute('ends_on')->toDateString()]);
    }

    public function test_the_fee_is_a_line_of_the_first_instalment_part_of_the_price_or_extra(): void
    {
        $robin = $this->adult('Robin');
        $this->register($robin);
        $this->assertSame(['Deposit – Robin Quest: 5000', 'Membership fee for the duration of the event (Extraordinary member) – Robin Quest: 500'], $this->invoice('Deposit', $robin));
        $this->assertSame(['Balance – Robin Quest: 9500'], $this->invoice('Balance', $robin), '150 − 5 − 50: the fee is part of the price');

        $this->event->update(['membership_fee' => 'extra']);
        $sam = $this->adult('Sam');
        $this->register($sam);
        $this->assertSame(['Deposit – Sam Quest: 5000', 'Membership fee for the duration of the event (Extraordinary member) – Sam Quest: 500'], $this->invoice('Deposit', $sam));
        $this->assertSame(['Balance – Sam Quest: 10000'], $this->invoice('Balance', $sam), '150 − 50: the fee is in addition');
    }

    public function test_a_fee_that_is_part_of_the_price_is_never_more_than_the_price(): void
    {
        // A reduced place of 3.00 (e.g. a fund pays the rest) with a fee of 5.00: 3.00 in all, all of it the fee.
        $robin = $this->adult('Robin');
        $this->register($robin)->forceFill(['price_cents' => 300, 'price_reason' => 'fund'])->save();
        $this->assertSame(['Deposit – Robin Quest: 0', 'Membership fee for the duration of the event (Extraordinary member) – Robin Quest: 300'], $this->invoice('Deposit', $robin));

        // In addition to the price it stays the fee of the type.
        $this->event->update(['membership_fee' => 'extra']);
        $sam = $this->adult('Sam');
        $this->register($sam)->forceFill(['price_cents' => 300, 'price_reason' => 'fund'])->save();
        $this->assertSame(['Deposit – Sam Quest: 300', 'Membership fee for the duration of the event (Extraordinary member) – Sam Quest: 500'], $this->invoice('Deposit', $sam));
    }

    public function test_no_line_for_members_and_for_a_place_of_nothing(): void
    {
        $this->event->roles()->where('role_key', 'vision_seekers')->update(['capacity' => null]);
        $ann = $this->adult('Ann');
        Memberships::add($ann, $this->member, '2026-01-01');
        $this->register($ann);
        $this->assertSame(['Deposit – Ann Quest: 5000'], $this->invoice('Deposit', $ann));
        $this->assertSame(['Balance – Ann Quest: 10000'], $this->invoice('Balance', $ann));

        $kid = $this->adult('Kim');
        $free = $this->register($kid);
        $free->forceFill(['price_cents' => 0, 'price_reason' => 'fund'])->save();
        $this->assertNotNull(EventMemberships::of($free), 'a member for the duration all the same');
        $event = Event::query()->findOrFail($this->event->id);
        app(Invoices::class)->draftRun($event, $event->installments()->orderBy('sort')->firstOrFail());
        $this->assertSame(0, Invoice::query()->where('payer_id', $kid->id)->count(), 'nothing to pay: no line, no invoice over 0');
    }

    public function test_the_fee_is_booked_on_the_account_and_cost_centre_of_the_type(): void
    {
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $robin = $this->adult('Robin');
        $this->register($robin);
        $event = Event::query()->findOrFail($this->event->id);
        app(Invoices::class)->draftRun($event, $event->installments()->orderBy('sort')->firstOrFail());
        $invoice = app(Invoices::class)->issue(Invoice::query()->where('status', 'draft')->sole());
        $this->assertSame(5500, $invoice->total_cents);
        $entry = JournalEntry::query()->where('source_id', $invoice->id)->where('kind', 'invoice')->with('lines')->sole();
        $fee = $entry->lines->first(fn (JournalLine $l) => $l->account_id === $this->account->id);
        $this->assertSame([500, $this->club->id], [(int) $fee?->credit_cents, (int) $fee?->cost_center_id]);
    }

    public function test_the_yearly_run_and_the_member_number_leave_memberships_for_the_duration_out(): void
    {
        $field = PersonField::query()->create(['name' => 'Member number', 'type' => 'auto_number', 'number_format' => 'M-{number:3}', 'auto_assign' => 'year_membership', 'next_number' => 1, 'view_area' => 'people', 'edit_area' => 'people']);
        $robin = $this->adult('Robin');
        $this->register($robin);
        $this->assertSame(1, $robin->memberships()->count());
        $this->assertTrue(app(MembershipFees::class)->pending(2027)->isEmpty(), 'never in the yearly run of the fees');
        $this->assertArrayNotHasKey($field->id, app(PersonFields::class)->values($robin), 'no member number');
        $this->assertSame(0, $robin->memberships()->sole()->joining_fee_cents, 'no joining fee although the type has one');
        $this->assertTrue(app(MembershipFees::class)->joiningPending()->isEmpty());
        $this->assertSame(9900, $this->type->refresh()->joining_fee_cents, 'the type keeps it for who joins for good');

        Memberships::add($robin, $this->member, '2027-02-01');
        $this->assertSame('M-001', app(PersonFields::class)->values($robin)[$field->id] ?? null, 'the first membership of a yearly type');
        $this->assertCount(1, app(MembershipFees::class)->pending(2027));
    }

    public function test_the_copy_of_the_data_holds_the_consent_and_anonymising_keeps_it_like_other_consents(): void
    {
        $robin = $this->adult('Robin');
        $p = $this->register($robin);
        EventMemberships::recordConsent($p, $this->type->consentText(), $robin, Carbon::parse('2027-01-15 12:00'));

        $consents = collect((array) app(DataExport::class)->for($robin)['person']['consents'])->where('kind', 'event_membership')->values();
        $this->assertCount(1, $consents);
        $this->assertSame(['self', 'Vision quest 2027', $this->type->consentText()], [$consents[0]['source'], $consents[0]['event'], $consents[0]['text']]);
        $this->assertSame('2027-01-15T12:00:00+00:00', $consents[0]['at']);

        $privacy = app(Privacy::class);
        $this->assertSame(1, $privacy->plan($robin)['keep']['consents']['count'] ?? null, 'the review names what is kept');
        $privacy->anonymise($robin, 'request');
        $kept = $p->refresh();
        $this->assertSame([$this->type->consentText(), '2027-01-15 12:00', $robin->id], [$kept->membership_consent_text, $kept->membership_consent_at?->format('Y-m-d H:i'), (int) $kept->membership_consent_by_id]);
    }

    /** One type is enough: the same type is held for good – then with its yearly fee and joining fee – or for one event. */
    public function test_the_same_type_is_held_for_good_or_for_the_duration_of_an_event(): void
    {
        $robin = $this->adult('Robin');
        $forEvent = EventMemberships::of($this->register($robin));
        $this->assertNotNull($forEvent);
        $this->assertTrue($forEvent->isForEvent());
        $this->assertFalse(EventMemberships::isMember($robin, Carbon::parse('2027-06-11')), 'a member for the duration is no member of the club');
        $this->assertFalse(Memberships::isMemberFrom($robin, '2027-06-11'));

        $ann = $this->adult('Ann');
        $lasting = Memberships::add($ann, $this->type, '2027-02-01');
        $this->assertFalse($lasting->isForEvent());
        $this->assertSame(9900, $lasting->joining_fee_cents, 'who joins for good owes the joining fee of the type');
        $this->assertTrue(EventMemberships::isMember($ann, Carbon::parse('2027-06-10')));
        $this->assertNull(EventMemberships::of($this->register($ann)), 'a member of the same type for good needs none for the duration');
        $fees = app(MembershipFees::class)->pending(2027);
        $this->assertSame([$ann->id], $fees->flatMap(fn (Collection $group): array => $group->map(fn (Membership $m): int => $m->person_id)->all())->values()->all(), 'only the lasting membership owes the yearly fee');
        $this->assertSame([], app(MembershipFees::class)->lines($forEvent->refresh(), 2027), 'no fee of the year and no joining fee for the duration of an event');
        $this->assertNotSame([], app(MembershipFees::class)->lines($lasting->refresh(), 2027));
        $this->assertSame([$forEvent->id], Membership::query()->forEvent()->pluck('id')->all());
        $this->assertSame([$lasting->id], Membership::query()->lasting()->pluck('id')->all());

        // Robin joins for good during the event, with the same type: the membership for the duration ends the day before.
        $this->travelTo(Carbon::parse('2027-06-11 12:00'));
        $joined = Memberships::add($robin, $this->type, '2027-06-12');
        $this->assertTrue(Membership::query()->whereKey($forEvent->id)->whereDate('ends_on', '2027-06-11')->exists());
        $this->assertSame(9900, $joined->joining_fee_cents, 'a member for the duration has not joined before');

        // An application form and an import can name the type: they make lasting memberships.
        $form = PublicForm::query()->create(['slug' => 'join', 'kind' => 'application', 'title' => 'Join', 'membership_type_id' => $this->type->id, 'needs_approval' => false, 'active' => true]);
        $data = ['first_name' => 'Fran', 'last_name' => 'Free', 'email' => 'fran@example.org', 'birth_date' => '1991-01-01', 'privacy' => '1', 'website' => ''];
        $this->post(route('public.form.store', $form->slug), $data)->assertRedirect();
        app(PublicForms::class)->confirm(PublicSubmission::query()->sole());
        $fran = Person::query()->where('first_name', 'Fran')->sole();
        $this->assertSame([[$this->type->id, null]], $fran->memberships()->get()->map(fn (Membership $m) => [$m->membership_type_id, $m->participation_id])->all());
        $plan = app(PeopleImporter::class)->plan([['source_id' => '1', 'first_name' => 'Ivo', 'last_name' => 'Import', 'email' => 'ivo@example.org', 'membership_type' => 'Extraordinary member']], 'old');
        $this->assertSame([], $plan['rows'][0]['messages']);
    }

    public function test_the_consent_is_required_in_the_portal_and_kept_with_the_registration(): void
    {
        $admin = Person::factory()->create(['birth_date' => '1980-01-01']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $robin = self::loginAddress($this->adult('Robin'), 'robin@example.org');
        $this->actingAs($robin);
        $url = route('portal.child.register', $robin->public_id);
        $this->post($url, ['event' => $this->event->public_id, 'role' => 'vision_seekers'])->assertSessionHasErrors('membership_consent');
        $this->assertSame(0, Participation::query()->count());
        $this->get(route('portal.child.register.form', [$robin->public_id, $this->event->public_id, 'vision_seekers']))->assertOk()
            ->assertSee('By registering I am a member of the club for the duration of the event (Extraordinary member).')->assertSee(Invoice::money(500));
        $this->post($url, ['event' => $this->event->public_id, 'role' => 'vision_seekers', 'membership_consent' => '1'])->assertRedirect();
        $p = Participation::query()->sole();
        $this->assertSame([$robin->id, '2027-01-15'], [(int) $p->membership_consent_by_id, $p->membership_consent_at?->toDateString()]);
        $this->assertStringContainsString('for the duration of the event', (string) $p->membership_consent_text);

        $login = self::loginAddress($admin, 'admin@example.org');
        $this->actingAs($login);
        $list = app(EventLists::class)->build($this->event, 'event_members');
        $this->assertSame(['1', 'Robin Quest', 'Vision seekers', 'Extraordinary member, '.Carbon::parse('2027-06-10')->isoFormat('L').' – '.Carbon::parse('2027-06-13')->isoFormat('L')], array_slice($list->rows[0], 0, 4));
        $this->assertSame('Robin Quest', $list->rows[0][5]);

        // RL8: a membership without a consent (here: the team confirms a registration made without the tick) is marked.
        $p->forceFill(['membership_consent_at' => null, 'membership_consent_by_id' => null, 'membership_consent_text' => null])->save();
        $this->assertSame(['Consent missing', '–'], array_slice(app(EventLists::class)->build($this->event, 'event_members')->rows[0], 4, 2));
        // Given later (e.g. on paper): recorded at the registration, in the admin interface or via REST/MCP.
        $token = ApiToken::issue($login, 'test', ['events:write'])['plain'];
        $this->withToken($token)->patchJson('/api/v1/participations/'.$p->id, ['membership_consent' => true])->assertOk();
        $this->assertNotNull($p->refresh()->membership_consent_at);
        $this->assertSame($login->id, (int) $p->membership_consent_by_id);
        $this->withToken($token)->patchJson('/api/v1/participations/'.$p->id, ['membership_consent' => true])->assertStatus(422);
    }

    public function test_a_public_form_asks_for_the_consent_and_keeps_it_with_the_time_it_was_sent(): void
    {
        $form = PublicForm::query()->create(['slug' => 'quest', 'kind' => 'event', 'title' => 'Vision quest', 'event_id' => $this->event->id, 'role_key' => 'vision_seekers', 'active' => true]);
        $this->get(route('public.form', 'quest'))->assertOk()->assertSeeHtml('name="membership_consent"');
        $data = ['first_name' => 'Fran', 'last_name' => 'Free', 'email' => 'fran@example.org', 'birth_date' => '1991-01-01', 'privacy' => '1', 'website' => ''];
        $this->post(route('public.form.store', 'quest'), $data)->assertSessionHasErrors('membership_consent');
        $this->post(route('public.form.store', 'quest'), $data + ['membership_consent' => '1'])->assertRedirect();
        $submission = PublicSubmission::query()->sole();
        $this->travel(1)->hours();
        app(PublicForms::class)->confirm($submission);
        $p = Participation::query()->sole();
        $this->assertSame('2027-01-15 12:00', $p->membership_consent_at?->format('Y-m-d H:i'), 'when the form was sent');
        $this->assertNotNull(EventMemberships::of($p));
        $this->assertSame($form->event_id, $p->event_id);
    }

    public function test_rest_and_mcp_for_types_roles_memberships_lists_and_figures(): void
    {
        $admin = Person::factory()->create(['birth_date' => '1980-01-01']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $token = ApiToken::issue(self::loginAddress($admin, 'admin@example.org'), 'test', ['people:read', 'people:write', 'events:read', 'events:write'])['plain'];

        $type = $this->withToken($token)->postJson('/api/v1/membership-types', ['name' => 'Evening member', 'pays_fee' => true, 'fee' => 40, 'joining_fee' => 10])->assertCreated()
            ->assertJsonMissingPath('data.validity')->assertJsonPath('data.joining_fee', 10)->assertJsonPath('data.consent', 'By registering I am a member of the club for the duration of the event (Evening member). I have received the statutes.')->json('data');

        $url = '/api/v1/events/'.$this->event->public_id;
        $this->withToken($token)->patchJson($url, ['membership_fee' => 'extra', 'roles' => [['name' => 'Vision seekers', 'event_membership_type' => 'Evening member', 'event_membership_fee' => 7.5], ['name' => 'Team']]])->assertOk()
            ->assertJsonPath('data.membership_fee', 'extra')->assertJsonPath('data.roles.0.event_membership_type', $type['id'])->assertJsonPath('data.roles.0.event_membership_fee', 7.5);
        // Any type can be named, also one others hold for good; without the type the fee goes as well.
        $this->withToken($token)->patchJson($url, ['roles' => [['name' => 'Vision seekers', 'event_membership_type' => 'Tribe member'], ['name' => 'Team', 'event_membership_fee' => 3]]])->assertOk()
            ->assertJsonPath('data.roles.0.event_membership_type', $this->member->id)->assertJsonPath('data.roles.0.event_membership_fee', 7.5)->assertJsonPath('data.roles.1.event_membership_fee', 0);
        $this->withToken($token)->patchJson($url, ['roles' => [['name' => 'Vision seekers', 'event_membership_type' => 'Evening member'], ['name' => 'Team']]])->assertOk();

        $robin = $this->adult('Robin');
        $this->withToken($token)->postJson($url.'/registrations', ['person' => $robin->public_id, 'role' => 'Vision seekers', 'membership_consent' => true])->assertCreated()
            ->assertJsonPath('data.membership_consent_at', fn ($v) => is_string($v));
        $this->withToken($token)->getJson('/api/v1/people/'.$robin->public_id.'/memberships')->assertOk()->assertJsonMissingPath('data.0.validity')
            ->assertJsonPath('data.0.participation', Participation::query()->sole()->id)->assertJsonPath('data.0.event', $this->event->public_id)->assertJsonPath('data.0.starts_on', '2027-06-10');
        $this->withToken($token)->getJson($url.'/lists/event_members')->assertOk()->assertJsonPath('data.rows.0.1', 'Robin Quest');

        $this->travelTo(Carbon::parse('2027-06-11'));
        Memberships::add($this->adult('Ann'), $this->member, '2027-01-01');
        $this->withToken($token)->getJson('/api/v1/statistics?event='.$this->event->public_id)->assertOk()->assertJsonPath('data.members.total', 1)->assertJsonPath('data.members.event_only', 0)
            ->assertJsonCount(1, 'data.members.types');
        $this->withToken($token)->getJson('/api/v1/statistics?event='.$this->event->public_id.'&event_members=1')->assertOk()->assertJsonPath('data.members.total', 1)->assertJsonPath('data.members.event_only', 1)
            ->assertJsonPath('data.members.types.1', ['type' => 'Evening member', 'for_event' => true, 'count' => 1]);
        $this->assertSame([1, 1], array_values(array_intersect_key(app(Statistics::class)->members(Carbon::parse('2027-06-11'), true), ['total' => 0, 'event_only' => 0])));
    }

    /** The membership for the duration is a function of the form that is added; the list is there only for an event with such a role. */
    public function test_it_is_added_to_an_event_and_nothing_about_it_is_shown_without(): void
    {
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $admin = self::loginAddress($admin->id, 'admin@example.org');
        $this->actingAs($admin);
        $form = fn () => Livewire::test(EditEvent::class, ['record' => $this->event->refresh()->getRouteKey()]);
        $section = 'data-function="event_membership"';
        $button = 'data-add-function="event_membership"';
        $form()->assertSeeHtml($section)->assertSee(__('event_memberships.fee_mode'))->assertSee(__('event_memberships.fee'));
        $this->assertContains('event_members', EventLists::keysFor($admin, $this->event));
        $other = Event::query()->create(['title' => 'Assembly', 'starts_at' => '2027-07-01 18:00', 'ends_at' => '2027-07-01 20:00']);
        $this->assertNotContains('event_members', EventLists::keysFor($admin, $other), 'no role of this event makes people members');

        // Entered with the prices for every role, stored with the role; the fee is the one of the role, not of the type.
        $page = $form();
        [$seekers, $team] = array_keys((array) $page->get('data.roles'));
        $page->assertSet("data.roles.{$seekers}.event_membership_fee_cents", '5.00')
            ->set("data.roles.{$seekers}.event_membership_fee_cents", '7.50')->set("data.roles.{$team}.event_membership_type_id", $this->member->id)->set('data.membership_fee', 'extra')
            ->call('save')->assertHasNoFormErrors();
        $roles = fn (): array => $this->event->roles()->orderBy('sort')->orderBy('id')->get()->map(fn ($role) => [$role->role_key, $role->event_membership_type_id, $role->event_membership_fee_cents])->all();
        $this->assertSame([['vision_seekers', $this->type->id, 750], ['staff', $this->member->id, 0]], $roles());
        $this->assertSame('extra', $this->event->refresh()->membership_fee);

        // Removed: no role names a type, no fee is left behind, and the event charges nothing for it.
        $form()->callAction(TestAction::make('remove_event_membership')->schemaComponent(schema: 'form'))->call('save')->assertHasNoFormErrors();
        $this->assertSame([['vision_seekers', null, 0], ['staff', null, 0]], $roles());
        $this->assertSame('included', $this->event->refresh()->membership_fee);
        $form()->assertDontSeeHtml($section)->assertSeeHtml($button)->assertDontSee(__('event_memberships.fee_mode'));
        $this->assertNotContains('event_members', EventLists::keysFor($admin, $this->event->refresh()));
        $token = ApiToken::issue($admin, 'app', ['events:read'])['plain'];
        $this->withToken($token)->getJson('/api/v1/events/'.$this->event->public_id.'/lists/event_members')->assertNotFound();

        // Without a membership type nobody can become a member: the function is not offered.
        Membership::query()->delete();
        MembershipType::query()->delete();
        $form()->assertDontSeeHtml($button)->call('save')->assertHasNoFormErrors();
    }
}

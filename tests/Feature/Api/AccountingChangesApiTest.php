<?php

namespace Tests\Feature\Api;

use App\Filament\Pages\AccountingReportsPage;
use App\Filament\Resources\ExpenseClaims\Pages\ManageExpenseClaims;
use App\Filament\Resources\JournalEntries\Pages\ManageJournalEntries;
use App\Filament\Resources\SupplierInvoices\Pages\ManageSupplierInvoices;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\ExpenseClaim;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\JournalLineChange;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Models\SupplierInvoice;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\AnnualReports;
use App\Support\Accounting\Closing;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Periods;
use App\Support\Accounting\Reports;
use App\Support\Accounting\SupplierInvoices;
use App\Support\Finance\Organisations;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\Support\WholeAccounting;
use Tests\TestCase;

/**
 * The simple booking and "Change several" of bookings, expense claims and supplier invoices over REST and MCP: the same
 * support code as the admin interface, so the same lines, the same refusals with the same reasons, the same limits.
 */
class AccountingChangesApiTest extends TestCase
{
    use RefreshDatabase;
    use WholeAccounting;

    private Person $owner;

    private Person $treasurer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-07-15 10:00');
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('use_cost_centers', '1');
        Settings::set('ai_processing', 'non_confidential');
        app(Periods::class)->create('2026', '2026-01-01', '2026-12-31');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $owner = Person::factory()->create(['first_name' => 'Olive', 'last_name' => 'Oak', 'birth_date' => '1980-01-01']);
        $owner->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->owner = self::loginAddress($owner->id, 'owner@example.org');
        $treasurer = Person::factory()->create(['first_name' => 'Toni', 'last_name' => 'Example']);
        $treasurer->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        $this->treasurer = self::loginAddress($treasurer->id, 'toni@example.org');
        $this->withoutMiddleware(AuthenticateSession::class);
    }

    /** @param  list<string>  $scopes */
    private function token(array $scopes = ['finance:read', 'finance:write'], bool $mcp = false): string
    {
        return ApiToken::issue($this->owner, 'test', $scopes, $mcp)['plain'];
    }

    /**
     * @param  array<string, mixed>  $body
     * @return TestResponse<JsonResponse>
     */
    private function send(string $token, string $path, array $body): TestResponse
    {
        return $this->withToken($token)->postJson('/api/v1'.$path, $body);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function tool(string $token, string $name, array $arguments): array
    {
        $response = $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]])->assertOk();
        $text = $response->json('result.content.0.text');
        $this->assertIsString($text);
        $this->assertFalse((bool) $response->json('result.isError'), $text);

        return self::strings(json_decode($text, true));
    }

    /**
     * A JSON object as an array with its keys as strings.
     *
     * @return array<string, mixed>
     */
    private static function strings(mixed $json): array
    {
        $out = [];
        foreach (is_array($json) ? $json : [] as $key => $value) {
            $out[(string) $key] = $value;
        }

        return $out;
    }

    /**
     * The answer of a change of several: changed, refused (reason => ids or numbers), dry_run.
     *
     * @param  TestResponse<JsonResponse>|array<string, mixed>  $response
     * @return array{changed: int, refused: array<string, list<int>>, dry_run: bool}
     */
    private function changed(TestResponse|array $response): array
    {
        $json = is_array($response) ? $response : self::strings($response->assertOk()->json());
        $refused = [];
        foreach (self::strings($json['refused'] ?? []) as $reason => $ids) {
            $refused[$reason] = array_values(array_map(fn (mixed $id): int => is_int($id) ? $id : -1, is_array($ids) ? $ids : []));
        }

        return ['changed' => is_int($json['changed'] ?? null) ? $json['changed'] : -1, 'refused' => $refused, 'dry_run' => ($json['dry_run'] ?? null) === true];
    }

    /**
     * The record in "data" of an answer of a tool.
     *
     * @param  array<string, mixed>  $answer
     * @return array<string, mixed>
     */
    private static function data(array $answer): array
    {
        return self::strings($answer['data'] ?? []);
    }

    private function account(string $name): Account
    {
        return Account::query()->where('name', $name)->firstOrFail();
    }

    /** @return list<string> "account: +debit/-credit [cost centre]" of a booking */
    private function lines(JournalEntry $entry): array
    {
        return array_values($entry->lines()->with('account', 'costCenter')->orderBy('id')->get()
            ->map(fn (JournalLine $l) => $l->account?->name.': '.($l->debit_cents > 0 ? '+'.$l->debit_cents : '-'.$l->credit_cents).($l->costCenter !== null ? ' ['.$l->costCenter->name.']' : ''))->all());
    }

    public function test_a_simple_booking_makes_the_same_two_lines_as_the_admin_interface(): void
    {
        $camp = CostCenter::query()->create(['name' => 'Summer camp']);
        $token = $this->token();
        $cases = [
            ['kind' => 'income', 'amount' => '50.00', 'account' => 'Donations', 'money' => 'cash', 'cost_center' => null, 'text' => 'Donation at the summer party'],
            ['kind' => 'expense', 'amount' => '42.50', 'account' => 'Food', 'money' => 'bank', 'cost_center' => 'Summer camp', 'text' => 'Bread'],
            ['kind' => 'transfer', 'amount' => '300', 'account' => 'Cash', 'money' => 'bank', 'cost_center' => null, 'text' => 'For the cash box'],
        ];
        foreach ($cases as $case) {
            $this->actingAs($this->treasurer);
            Livewire::test(ManageJournalEntries::class)->callAction('simple', [
                'kind' => $case['kind'], 'amount' => $case['amount'], 'account' => $this->account($case['account'])->id, 'money' => Account::system($case['money'])->id,
                'cost_center' => $case['cost_center'] !== null ? $camp->id : null, 'date' => '2027-03-01', 'text' => $case['text'], 'receipt' => 'R-1',
            ])->assertHasNoActionErrors();
            $byInterface = JournalEntry::query()->latest('id')->firstOrFail();

            $answer = $this->send($token, '/accounting/bookings/simple', [
                'kind' => $case['kind'], 'amount' => $case['amount'], 'account' => $case['account'], 'money_account' => $case['money'],
                'cost_center' => $case['cost_center'], 'date' => '2027-03-01', 'text' => $case['text'], 'receipt' => 'R-1',
            ])->assertCreated();
            $byApi = JournalEntry::query()->whereKey($answer->json('data.id'))->firstOrFail();
            $this->assertSame($this->lines($byInterface), $this->lines($byApi), $case['kind']);
            $this->assertSame([$byInterface->text, $byInterface->receipt, $byInterface->date->toDateString(), 'manual'], [$byApi->text, $byApi->receipt, $byApi->date->toDateString(), $byApi->kind]);
        }
        $this->assertSame(['Food: +4250 [Summer camp]', 'Bank: -4250'], $this->lines(JournalEntry::query()->where('text', 'Bread')->latest('id')->firstOrFail()));
        $this->assertSame(['Cash: +30000', 'Bank: -30000'], $this->lines(JournalEntry::query()->where('text', 'For the cash box')->latest('id')->firstOrFail()));
        $this->assertSame((int) JournalLine::query()->sum('debit_cents'), (int) JournalLine::query()->sum('credit_cents'), 'debit = credit');

        // Over MCP the same, logged as MCP; amounts as numbers.
        $mcp = $this->token(['finance:read', 'finance:write'], true);
        $booked = $this->tool($mcp, 'create_simple_booking', ['kind' => 'income', 'amount' => 120, 'account' => 'Donations', 'money_account' => 'bank', 'date' => '2027-03-02', 'text' => 'Donation by transfer']);
        $booking = self::data($booked);
        $this->assertSame([120, 'manual'], [$booking['total'] ?? null, $booking['kind'] ?? null]);
        $this->assertSame(['Bank: +12000', 'Donations: -12000 [General]'], $this->lines(JournalEntry::query()->whereKey($booking['id'] ?? 0)->firstOrFail()));
        $this->assertSame('mcp', AuditEvent::query()->where('action', 'journal.posted')->latest('id')->firstOrFail()->actor_type);
    }

    public function test_a_simple_booking_is_refused_as_in_the_admin_interface(): void
    {
        $token = $this->token();
        $valid = ['kind' => 'expense', 'amount' => 10, 'account' => 'Food', 'money_account' => 'bank', 'date' => '2027-03-01', 'text' => 'Bread'];
        $before = JournalEntry::query()->count();
        foreach ([
            ['kind' => 'gift'] + $valid,
            ['amount' => 0] + $valid,
            ['amount' => 0.125] + $valid, // never rounded
            ['amount' => 100000000.01] + $valid,
            ['account' => 'Donations'] + $valid, // an income account as an expense
            ['account' => 'Bank'] + $valid, // a money account as "what for"
            ['account' => 'Depreciation'] + $valid, // Kasmin keeps it itself
            ['kind' => 'income', 'account' => 'Discounts given'] + $valid,
            ['money_account' => 'Donations'] + $valid, // not cash or bank
            ['kind' => 'transfer', 'account' => 'Food'] + $valid, // a transfer only between money accounts
            ['kind' => 'transfer', 'account' => 'Bank'] + $valid, // to itself
            ['kind' => 'transfer', 'account' => 'Cash', 'cost_center' => 'General'] + $valid, // a transfer has no cost centre
            ['cost_center' => 'Nowhere'] + $valid,
            ['date' => '2025-06-01'] + $valid, // no period
        ] as $body) {
            $this->send($token, '/accounting/bookings/simple', $body)->assertUnprocessable();
        }
        $this->send($token, '/accounting/bookings/simple', ['account' => 'Donations'] + $valid)->assertJsonValidationErrors('account');
        $this->send($token, '/accounting/bookings/simple', ['money_account' => 'Donations'] + $valid)->assertJsonValidationErrors('money_account');
        // An inactive cost centre: refused by the rules of a typed-in booking.
        CostCenter::query()->create(['name' => 'Old', 'active' => false]);
        $this->send($token, '/accounting/bookings/simple', ['cost_center' => 'Old'] + $valid)->assertUnprocessable()->assertJsonPath('message', fn (string $m) => str_contains($m, 'Old'));
        // A closed period.
        app(Closing::class)->close(Period::query()->where('name', '2026')->firstOrFail());
        $this->send($token, '/accounting/bookings/simple', ['date' => '2026-06-01'] + $valid)->assertUnprocessable();
        $this->assertSame($before, JournalEntry::query()->count(), 'nothing booked');

        // Rights and switches as in the interface.
        $this->send($this->token(['finance:read']), '/accounting/bookings/simple', $valid)->assertForbidden();
        Settings::set('use_cost_centers', '0');
        $this->send($token, '/accounting/bookings/simple', ['cost_center' => 'General'] + $valid)->assertStatus(409);
        $this->send($token, '/accounting/bookings/simple', $valid)->assertCreated();
        Settings::set('use_accounting', '0');
        $this->send($token, '/accounting/bookings/simple', $valid)->assertStatus(409);
    }

    /** @return array{0: JournalEntry, 1: JournalEntry, 2: JournalEntry} a booking on Material, one on Food, one in the closed period */
    private function bookings(): array
    {
        $journal = app(Journal::class);
        $material = $journal->post(['date' => '2027-03-14', 'text' => 'Craft material'], [['account' => $this->account('Material')->id, 'debit' => 6170], ['account' => 'bank', 'credit' => 6170]]);
        $food = $journal->post(['date' => '2027-03-15', 'text' => 'Bread'], [['account' => $this->account('Food')->id, 'debit' => 990], ['account' => 'cash', 'credit' => 990]]);
        $old = $journal->post(['date' => '2026-11-02', 'text' => 'Paint'], [['account' => $this->account('Material')->id, 'debit' => 2500], ['account' => 'bank', 'credit' => 2500]]);
        app(Closing::class)->close(Period::query()->where('name', '2026')->firstOrFail());

        return [$material, $food, $old];
    }

    public function test_bookings_change_their_cost_centre_and_account_as_in_the_admin_interface(): void
    {
        $camp = CostCenter::query()->create(['name' => 'Summer camp']);
        [$material, $food, $old] = $this->bookings();
        $token = $this->token();
        $ids = [$material->id, $food->id, $old->id];
        $change = ['bookings' => $ids, 'cost_center' => 'Summer camp', 'account_from' => 'Material', 'account_to' => 'Food', 'reason' => 'wrong account'];

        // The interface says what will happen (its list shows the bookings of the period chosen: 2027) …
        $this->actingAs($this->treasurer);
        Livewire::test(ManageJournalEntries::class)->mountTableBulkAction('bulk_edit', [$material, $food])
            ->setTableBulkActionData(['change_cost_center' => true, 'cost_center' => $camp->id, 'change_account' => true, 'account_from' => $this->account('Material')->id,
                'account_to' => $this->account('Food')->id, 'reason' => 'wrong account'])
            ->assertMountedActionModalSee(['1 changes.', 'No. '.$food->number.' – no line on the account Material']);
        // … and the dry run over REST says the same, with the numbers of the bookings per reason; nothing changes.
        $preview = $this->changed($this->send($token, '/accounting/bookings/change', $change + ['dry_run' => true]));
        $this->assertSame([1, true], [$preview['changed'], $preview['dry_run']]);
        $this->assertSame([[$food->number], [$old->number]], array_values($preview['refused']));
        $reasons = array_keys($preview['refused']);
        $this->assertStringContainsString('no line on the account Material', $reasons[0] ?? '');
        $this->assertStringContainsString('2026', $reasons[1] ?? '', 'closed period');
        $this->assertSame(0, JournalLineChange::query()->count());
        $this->assertSame(['Material: +6170', 'Bank: -6170'], array_map(fn (string $l) => preg_replace('/ \[General\]$/', '', $l), $this->lines($material)));

        // Changed: only the income and expense line, amount, date and money side stay; the note keeps the reason.
        $done = $this->changed($this->send($token, '/accounting/bookings/change', $change));
        $this->assertSame([1, false], [$done['changed'], $done['dry_run']]);
        $this->assertSame(['Food: +6170 [Summer camp]', 'Bank: -6170'], $this->lines($material->refresh()));
        $this->assertSame(['2027-03-14', 'Craft material'], [$material->date->toDateString(), $material->text]);
        $this->assertSame(['Material: +2500 [General]', 'Bank: -2500'], $this->lines($old), 'closed period: unchanged');
        $notes = JournalLineChange::query()->where('journal_entry_id', $material->id)->get();
        $this->assertSame([['account', 'wrong account'], ['cost_center', 'wrong account']], $notes->map(fn (JournalLineChange $n) => [$n->field, $n->reason])->sortBy(0)->values()->all());
        $this->assertSame($this->owner->id, $notes->first()?->changed_by_id);
        $this->assertSame((int) JournalLine::query()->sum('debit_cents'), (int) JournalLine::query()->sum('credit_cents'), 'debit = credit');

        // Over MCP: the dry run first, then the change.
        $mcp = $this->token(['finance:read', 'finance:write'], true);
        $dry = $this->tool($mcp, 'change_bookings', ['bookings' => [$food->id], 'cost_center' => 'Summer camp', 'reason' => 'camp food', 'dry_run' => true]);
        $this->assertSame([1, true], [$dry['changed'] ?? null, $dry['dry_run'] ?? null]);
        $this->assertSame(['Food: +990 [General]', 'Cash: -990'], $this->lines($food));
        $this->assertSame(1, $this->tool($mcp, 'change_bookings', ['bookings' => [$food->id], 'cost_center' => 'Summer camp', 'reason' => 'camp food'])['changed'] ?? null);
        $this->assertSame(['Food: +990 [Summer camp]', 'Cash: -990'], $this->lines($food->refresh()));
    }

    public function test_a_change_of_bookings_needs_a_reason_stays_within_its_limits_and_rechecks_under_the_locks(): void
    {
        [$material] = $this->bookings();
        $token = $this->token();
        $change = ['bookings' => [$material->id], 'account_from' => 'Material', 'account_to' => 'Food', 'reason' => 'wrong account'];
        $this->send($token, '/accounting/bookings/change', ['reason' => ''] + $change)->assertJsonValidationErrors('reason');
        $this->send($token, '/accounting/bookings/change', array_diff_key($change, ['reason' => 1]))->assertJsonValidationErrors('reason');
        $this->send($token, '/accounting/bookings/change', ['bookings' => range(1, 501)] + $change)->assertJsonValidationErrors('bookings');
        $this->send($token, '/accounting/bookings/change', ['bookings' => [$material->id, 99999]] + $change)->assertNotFound();
        $this->send($token, '/accounting/bookings/change', ['account_to' => null] + $change)->assertJsonValidationErrors('account_to');
        // Nothing to change, an account of another type or one with a meaning of its own: refused with the reason of the interface.
        $this->send($token, '/accounting/bookings/change', ['bookings' => [$material->id], 'reason' => 'x'])->assertUnprocessable()
            ->assertJsonPath('message', 'Choose what is changed: the cost centre or an account.');
        $this->send($token, '/accounting/bookings/change', ['account_to' => 'Donations'] + $change)->assertUnprocessable()->assertJsonPath('message', fn (string $m) => str_contains($m, 'same type'));
        $this->send($token, '/accounting/bookings/change', ['account_to' => 'Depreciation'] + $change)->assertUnprocessable();
        CostCenter::query()->create(['name' => 'Old', 'active' => false]);
        $this->send($token, '/accounting/bookings/change', ['bookings' => [$material->id], 'cost_center' => 'Old', 'reason' => 'x'])->assertUnprocessable()
            ->assertJsonPath('message', 'Choose an active cost centre.');

        // Between the dry run and the change the period is closed: the change reads it again under its locks and refuses.
        $this->assertSame(1, $this->send($token, '/accounting/bookings/change', $change + ['dry_run' => true])->json('changed'));
        app(Closing::class)->close(Period::query()->where('name', '2027')->firstOrFail());
        $done = $this->changed($this->send($token, '/accounting/bookings/change', $change));
        $this->assertSame([0, [[$material->number]]], [$done['changed'], array_values($done['refused'])]);
        $this->assertSame(0, JournalLineChange::query()->count());

        // Rights and switches.
        $this->send($this->token(['finance:read']), '/accounting/bookings/change', $change)->assertForbidden();
        Settings::set('use_cost_centers', '0');
        $this->send($token, '/accounting/bookings/change', ['bookings' => [$material->id], 'cost_center' => 'General', 'reason' => 'x'])->assertStatus(409);
    }

    public function test_expense_claims_change_as_in_the_admin_interface_and_one_at_a_time(): void
    {
        $camp = CostCenter::query()->create(['name' => 'Summer camp']);
        $weekend = CostCenter::query()->create(['name' => 'Weekend']);
        $series = EventSeries::query()->create(['name' => 'Camps', 'cost_center_id' => $camp->id]);
        $event = Event::query()->create(['title' => 'Holiday camp 2027', 'starts_at' => '2027-08-01 10:00', 'ends_at' => '2027-08-08 16:00', 'event_series_id' => $series->id]);
        $food = $this->account('Food');
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Kale']);
        $claims = app(ExpenseClaims::class);
        $glue = $claims->submit($kim, ['date' => '2027-07-02', 'amount_cents' => 1990, 'purpose' => 'Glue'], $this->treasurer);
        $paper = $claims->submit($kim, ['date' => '2027-07-03', 'amount_cents' => 990, 'purpose' => 'Paper'], $this->treasurer);
        $tape = $claims->approve($claims->submit($kim, ['date' => '2027-07-04', 'amount_cents' => 490, 'purpose' => 'Tape'], $this->treasurer), $this->treasurer);
        $token = $this->token();
        $change = ['claims' => [$glue->id, $paper->id, $tape->id], 'account' => $food->id, 'cost_center' => $weekend->id];

        // The interface and the dry run name the same claim for the same reason; nothing changes.
        $this->actingAs($this->treasurer);
        Livewire::test(ManageExpenseClaims::class)->mountTableBulkAction('bulk_edit', [$glue, $paper, $tape])
            ->setTableBulkActionData(['change_account' => true, 'account_id' => $food->id, 'change_cost_center' => true, 'cost_center_id' => $weekend->id])
            ->assertMountedActionModalSee(['2 change.', '1 does not: Kim Kale – Tape – decided already (approved)']);
        $preview = $this->changed($this->send($token, '/expense-claims/change', $change + ['dry_run' => true]));
        $this->assertSame([2, ['decided already (approved)' => [$tape->id]]], [$preview['changed'], $preview['refused']]);
        $this->assertNotSame($food->id, $glue->refresh()->account_id);

        $done = $this->changed($this->send($token, '/expense-claims/change', $change));
        $this->assertSame([2, false], [$done['changed'], $done['dry_run']]);
        $this->assertSame([$food->id, $weekend->id], [$glue->refresh()->account_id, $glue->cost_center_id]);
        $this->assertNotSame($food->id, $tape->refresh()->account_id, 'decided: unchanged');
        $this->assertSame(0, JournalEntry::query()->where('kind', 'expense_claim')->where('source_id', $glue->id)->count(), 'nothing booked');

        // One claim: the event brings the cost centre of its series, as when a claim is entered.
        $this->withToken($token)->patchJson('/api/v1/expense-claims/'.$paper->id, ['event' => $event->public_id])->assertOk()
            ->assertJsonPath('data.cost_center', $camp->id)->assertJsonPath('data.event', $event->public_id);
        $this->withToken($token)->patchJson('/api/v1/expense-claims/'.$paper->id, ['event' => null])->assertOk()->assertJsonPath('data.event', null);
        // Removing the event and choosing a cost centre in one change: the chosen one, not the series of the event that went.
        $this->withToken($token)->patchJson('/api/v1/expense-claims/'.$paper->id, ['event' => $event->public_id])->assertOk()->assertJsonPath('data.cost_center', $camp->id);
        $this->withToken($token)->patchJson('/api/v1/expense-claims/'.$paper->id, ['event' => null, 'cost_center' => $weekend->id])->assertOk()
            ->assertJsonPath('data.event', null)->assertJsonPath('data.cost_center', $weekend->id);
        $this->withToken($token)->patchJson('/api/v1/expense-claims/'.$tape->id, ['account' => $food->id])->assertUnprocessable();
        $this->withToken($token)->patchJson('/api/v1/expense-claims/'.$paper->id, [])->assertJsonValidationErrors('account');
        $this->withToken($token)->patchJson('/api/v1/expense-claims/'.$paper->id, ['account' => $this->account('Donations')->id])->assertUnprocessable();
        CostCenter::query()->create(['name' => 'Old', 'active' => false]);
        $this->send($token, '/expense-claims/change', ['claims' => [$glue->id], 'cost_center' => CostCenter::query()->where('name', 'Old')->value('id')])->assertUnprocessable()
            ->assertJsonPath('message', 'Choose an active cost centre.');
        $this->send($token, '/expense-claims/change', ['claims' => range(1, 501), 'account' => $food->id])->assertJsonValidationErrors('claims');
        $this->send($token, '/expense-claims/change', ['claims' => [$glue->id, 99999], 'account' => $food->id])->assertNotFound();

        // Over MCP.
        $mcp = $this->token(['finance:read', 'finance:write'], true);
        $this->assertSame(1, $this->tool($mcp, 'change_expense_claims', ['claims' => [$glue->id], 'event' => $event->public_id])['changed'] ?? null);
        $this->assertSame([$event->id, $camp->id], [$glue->refresh()->event_id, $glue->cost_center_id]);
        $cleared = self::data($this->tool($mcp, 'update_expense_claim', ['id' => $glue->id, 'clear' => ['event']]));
        $this->assertArrayHasKey('event', $cleared);
        $this->assertNull($cleared['event']);
        $this->assertNull($glue->refresh()->event_id);
        $this->assertSame($weekend->id, self::data($this->tool($mcp, 'update_expense_claim', ['id' => $glue->id, 'cost_center' => $weekend->id]))['cost_center'] ?? null);

        // Rights and switches.
        $this->send($this->token(['finance:read']), '/expense-claims/change', $change)->assertForbidden();
        $this->withToken($this->token(['finance:read']))->patchJson('/api/v1/expense-claims/'.$glue->id, ['account' => $food->id])->assertForbidden();
        Settings::set('use_cost_centers', '0');
        $this->send($token, '/expense-claims/change', ['claims' => [$glue->id], 'cost_center' => $weekend->id])->assertStatus(409);
        Settings::set('use_expenses', '0');
        $this->send($token, '/expense-claims/change', ['claims' => [$glue->id], 'account' => $food->id])->assertStatus(409);
    }

    public function test_supplier_invoices_get_a_due_date_as_in_the_admin_interface_and_one_at_a_time(): void
    {
        $supplier = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Hillside Lodge']);
        $enter = fn (string $number, string $issued) => app(SupplierInvoices::class)->enter($supplier, ['number' => $number, 'issued_on' => $issued, 'amount_cents' => 10000, 'text' => 'Tents']);
        $a = $enter('H-1', '2027-07-01');
        $b = $enter('H-2', '2027-07-14');
        $paid = $enter('H-3', '2027-07-01');
        app(SupplierInvoices::class)->pay([$paid], Account::system('bank'), '2027-07-02', false);
        $token = $this->token();
        $change = ['invoices' => [$a->id, $b->id, $paid->id], 'due_on' => '2027-07-12'];

        // The interface (its list shows the open invoices) and the dry run refuse the same for the same reason.
        $this->actingAs($this->treasurer);
        Livewire::test(ManageSupplierInvoices::class)->mountTableBulkAction('bulk_edit', [$a, $b])->setTableBulkActionData(['change_due_on' => true, 'due_on' => '2027-07-12'])
            ->assertMountedActionModalSee(['1 changes.', 'Hillside Lodge H-2 – The due date cannot be before the invoice date.']);
        $preview = $this->changed($this->send($token, '/accounting/supplier-invoices/change', $change + ['dry_run' => true]));
        $this->assertSame([1, ['The due date cannot be before the invoice date.' => [$b->id], 'paid or cancelled' => [$paid->id]]], [$preview['changed'], $preview['refused']]);
        $this->assertNotSame('2027-07-12', $a->refresh()->due_on?->toDateString());

        $this->assertSame(1, $this->send($token, '/accounting/supplier-invoices/change', $change)->assertOk()->json('changed'));
        $this->assertSame(['2027-07-12', '2027-07-14'], [$a->refresh()->due_on?->toDateString(), $b->refresh()->due_on?->toDateString()]);
        $this->assertSame(0, JournalEntry::query()->where('kind', 'supplier_invoice')->where('date', '2027-07-12')->count(), 'nothing booked');

        // One invoice, as Edit in the interface.
        $this->withToken($token)->patchJson('/api/v1/accounting/supplier-invoices/'.$b->id, ['due_on' => '2027-08-01'])->assertOk()->assertJsonPath('data.due_on', '2027-08-01');
        $this->withToken($token)->patchJson('/api/v1/accounting/supplier-invoices/'.$b->id, ['due_on' => '2027-07-01'])->assertUnprocessable();
        $this->withToken($token)->patchJson('/api/v1/accounting/supplier-invoices/'.$b->id, [])->assertJsonValidationErrors('due_on');
        $this->send($token, '/accounting/supplier-invoices/change', ['invoices' => range(1, 501), 'due_on' => '2027-08-01'])->assertJsonValidationErrors('invoices');
        $this->send($token, '/accounting/supplier-invoices/change', ['invoices' => [$a->id, 99999], 'due_on' => '2027-08-01'])->assertNotFound();

        // Over MCP.
        $mcp = $this->token(['finance:read', 'finance:write'], true);
        $this->assertSame('2027-09-01', self::data($this->tool($mcp, 'update_supplier_invoice', ['invoice' => $a->id, 'due_on' => '2027-09-01']))['due_on'] ?? null);
        $dry = $this->tool($mcp, 'change_supplier_invoices', ['invoices' => [$a->id, $b->id], 'due_on' => '2027-09-15', 'dry_run' => true]);
        $this->assertSame([2, true], [$dry['changed'] ?? null, $dry['dry_run'] ?? null]);
        $this->assertSame(2, $this->tool($mcp, 'change_supplier_invoices', ['invoices' => [$a->id, $b->id], 'due_on' => '2027-09-15'])['changed'] ?? null);
        $this->assertSame(['2027-09-15', '2027-09-15'], [SupplierInvoice::query()->findOrFail($a->id)->due_on?->toDateString(), SupplierInvoice::query()->findOrFail($b->id)->due_on?->toDateString()]);

        $this->send($this->token(['finance:read']), '/accounting/supplier-invoices/change', $change)->assertForbidden();
        $this->withToken($this->token(['finance:read']))->patchJson('/api/v1/accounting/supplier-invoices/'.$a->id, ['due_on' => '2027-08-01'])->assertForbidden();
    }

    public function test_reports_of_parts_that_are_switched_off_answer_409_as_the_page_hides_them(): void
    {
        $token = $this->token(['finance:read']);
        $mcp = $this->token(['finance:read'], true);
        Settings::set(Accounting::BALANCE_SHEET, '0');
        Settings::set('use_funds', '0');
        Settings::set('use_budgets', '0');
        Settings::set('use_cost_centers', '0');
        $this->actingAs($this->treasurer);
        $offered = array_keys($this->reportsPage()->reports());
        foreach (['balance', 'income', 'fixed_assets', 'cost_centers', 'budget', 'funds'] as $report) {
            $this->assertNotContains($report, $offered);
            $this->withToken($token)->getJson('/api/v1/accounting/reports/'.$report.'?period=2027')->assertStatus(409)->assertJsonPath('message', Reports::switchedOff($report));
        }
        $this->assertStringContainsString('balance sheet', (string) Reports::switchedOff('income'));
        foreach (['cash', 'assets', 'journal', 'open_items', 'payables'] as $report) {
            $this->assertContains($report, $offered);
            $this->withToken($token)->getJson('/api/v1/accounting/reports/'.$report.'?period=2027')->assertOk();
        }
        $this->withToken($token)->getJson('/api/v1/accounting/reports/ledger?account=Bank')->assertOk();

        // Switched on, the same reports are there on the page and over REST and MCP.
        Settings::set(Accounting::BALANCE_SHEET, '1');
        Settings::set('use_funds', '1');
        Settings::set('use_budgets', '1');
        Settings::set('use_cost_centers', '1');
        $this->assertSame(array_keys((array) __('accounting.reports.kinds')), array_keys($this->reportsPage()->reports()));
        foreach (['balance', 'income', 'fixed_assets', 'cost_centers', 'budget', 'funds'] as $report) {
            $this->withToken($token)->getJson('/api/v1/accounting/reports/'.$report.'?period=2027')->assertOk();
        }
        $this->assertSame(['Account', 'Amount'], self::data($this->tool($mcp, 'get_report', ['report' => 'income', 'period' => '2027']))['headers'] ?? null);
    }

    public function test_the_journal_comes_in_pages_with_what_they_bring_and_carry_forward_as_on_the_page(): void
    {
        AnnualReports::$bookingsPerPage = 2;
        try {
            $journal = app(Journal::class);
            foreach ([1000, 2000, 3000, 4000, 5000] as $i => $cents) {
                $journal->post(['date' => '2027-03-0'.($i + 1), 'text' => 'Donation '.($i + 1)], [['account' => 'bank', 'debit' => $cents], ['account' => $this->account('Donations')->id, 'credit' => $cents]]);
            }
            $token = $this->token(['finance:read']);
            $first = $this->withToken($token)->getJson('/api/v1/accounting/reports/journal?period=2027')->assertOk();
            $this->assertSame(['page' => 1, 'last_page' => 3], $first->json('meta'));
            $rows = (array) $first->json('data.rows');
            $this->assertCount(5, $rows, 'two bookings of two lines and what is carried forward');
            $this->assertSame(['Carried forward to the next page', '30,00 €', '30,00 €'], self::sums($rows));

            // The second page starts with what the first one carries forward, as the page of the admin interface does.
            $this->actingAs($this->treasurer);
            $page = $this->reportsPage(['report' => 'journal', 'period' => Period::query()->where('name', '2027')->value('id')]);
            $screen = $page->table(2);
            $second = $this->withToken($token)->getJson('/api/v1/accounting/reports/journal?period=2027&page=2')->assertOk();
            $this->assertSame($screen?->rows, $second->json('data.rows'));
            $this->assertSame(['Brought forward from the pages before', '30,00 €', '30,00 €'], self::sums([((array) $second->json('data.rows'))[0] ?? []]));
            $last = $this->withToken($token)->getJson('/api/v1/accounting/reports/journal?period=2027&page=9')->assertOk();
            $this->assertSame(['page' => 3, 'last_page' => 3], $last->json('meta'), 'a page after the last one is the last one');
            $this->assertSame(['Total', '150,00 €', '150,00 €'], self::sums((array) $last->json('data.rows')));
            $this->withToken($token)->getJson('/api/v1/accounting/reports/journal?period=2027&page=0')->assertJsonValidationErrors('page');

            // The files have all bookings; over MCP the pages are the same.
            $csv = (string) $this->withToken($token)->get('/api/v1/accounting/reports/journal?period=2027&format=csv')->assertOk()->getContent();
            $this->assertStringContainsString('Donation 1', $csv);
            $this->assertStringContainsString('Donation 5', $csv);
            $this->assertStringNotContainsString('Carried forward', $csv);
            $mcp = $this->tool($this->token(['finance:read'], true), 'get_report', ['report' => 'journal', 'period' => '2027', 'page' => 2]);
            $this->assertSame(['page' => 2, 'last_page' => 3], $mcp['meta'] ?? null);
            $this->assertSame($second->json('data.rows'), self::data($mcp)['rows'] ?? null);
        } finally {
            AnnualReports::$bookingsPerPage = 100;
        }
    }

    /** @param  array<string, mixed>  $set */
    private function reportsPage(array $set = []): AccountingReportsPage
    {
        $test = Livewire::test(AccountingReportsPage::class);
        foreach ($set as $name => $value) {
            $test->set($name, $value);
        }
        $page = $test->instance();
        $this->assertInstanceOf(AccountingReportsPage::class, $page);

        return $page;
    }

    /**
     * Label, debit and credit of the last row (the sums).
     *
     * @param  array<mixed>  $rows
     * @return list<mixed>
     */
    private static function sums(array $rows): array
    {
        $row = end($rows);
        $row = is_array($row) ? array_values($row) : [];

        return [$row[0] ?? null, $row[5] ?? null, $row[6] ?? null];
    }

    public function test_the_admin_interface_names_a_claim_that_was_decided_while_the_window_was_open(): void
    {
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Kale']);
        $claims = app(ExpenseClaims::class);
        $glue = $claims->submit($kim, ['date' => '2027-07-02', 'amount_cents' => 1990, 'purpose' => 'Glue'], $this->treasurer);
        $this->assertSame(['changed' => 1, 'refused' => []], $claims->changeMany([$glue->id], ['account_id' => $this->account('Food')->id], $this->treasurer, dryRun: true));
        $claims->approve($glue, $this->treasurer);
        $this->assertSame(['changed' => 0, 'refused' => ['decided already (approved)' => [$glue->id]]], $claims->changeMany([$glue->id], ['account_id' => $this->account('Food')->id], $this->treasurer));
        $this->assertInstanceOf(ExpenseClaim::class, $glue->refresh());
    }
}

<?php

namespace Tests\Feature\Accounting;

use App\Filament\Resources\ExpenseClaims\Pages\ManageExpenseClaims;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\ExpenseClaim;
use App\Models\JournalEntry;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Balances;
use App\Support\Accounting\Deferrals;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\Periods;
use App\Support\Accounting\SeriesCostCenter;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Corrections of expense claims (package 08): taking back an approval (BH4) and a cash payout recorded by mistake (BK8),
 * a payout that came back for several claims of one transfer (BK6). The numbers are those of docs/admin/expenses.md.
 */
class ExpenseCorrectionsTest extends TestCase
{
    use RefreshDatabase;

    private ExpenseClaims $claims;

    private Person $kim;

    private Person $toni;

    private Person $bo;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('organisation_name', 'Example camp');
        Settings::set('organisation_iban', 'AT611904300234573201');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->travelTo('2027-07-15 10:00');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $this->claims = app(ExpenseClaims::class);
        $this->kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Kale', 'locale' => 'en', 'birth_date' => '1990-01-01', 'payout_iban' => 'AT483200000012345864']);
        $this->toni = $this->user('treasurer', 'Toni');
        $this->bo = $this->user('board', 'Bo');
    }

    private function user(string $role, string $first): Person
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Example', 'locale' => 'en', 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return self::loginAddress($person->id, strtolower($first).'@example.org');
    }

    private function balance(string $key): int
    {
        return app(Balances::class)->account(Account::system($key), today()->addYear());
    }

    private function claim(int $cents = 6170, string $purpose = 'Craft material', ?Person $by = null): ExpenseClaim
    {
        return $this->claims->submit($this->kim, ['date' => '2027-07-02', 'amount_cents' => $cents, 'purpose' => $purpose, 'account_id' => Account::query()->where('name', 'Material')->firstOrFail()->id], $by ?? $this->toni);
    }

    /** The balance of an expense account, by name. */
    private function expense(string $name): int
    {
        return app(Balances::class)->account(Account::query()->where('name', $name)->firstOrFail(), today()->addYear());
    }

    public function test_an_approval_is_taken_back_while_the_claim_is_not_paid_out(): void
    {
        // BH4: Kim's claim of 61.70 was approved on "Material" by mistake (it was food). Taking the approval back books the
        // expense the other way round today and the claim is submitted again; approved anew on "Food".
        $claim = $this->claim();
        $this->claims->approve($claim, $this->bo);
        $this->assertSame([6170, -6170], [$this->expense('Material'), $this->balance('open_expenses')]);

        $this->claims->cancelApproval($claim, $this->bo, 'wrong account');
        $this->assertSame('submitted', $claim->refresh()->status);
        $this->assertNull($claim->decided_by_id);
        $this->assertSame([0, 0], [$this->expense('Material'), $this->balance('open_expenses')]);
        $reversal = JournalEntry::query()->where('kind', 'expense')->whereNotNull('reverses_id')->sole();
        $this->assertSame(['2027-07-15', 'Cancelled: approval of the expense claim Kim Kale: Craft material (booking 1)'], [$reversal->date->toDateString(), $reversal->text]);
        $this->assertEquals(['booking' => 1, 'reason' => 'wrong account', 'by' => $this->bo->id],
            AuditEvent::query()->where('action', 'expense_claim.approval_cancelled')->sole()->meta);

        // Approved anew on the right account: booked again (the first booking is reversed, so it is no duplicate).
        $this->claims->approve($claim->refresh(), $this->bo, Account::query()->where('name', 'Food')->value('id'));
        $this->assertSame([0, 6170, -6170], [$this->expense('Material'), $this->expense('Food'), $this->balance('open_expenses')]);
        $this->assertSame(3, JournalEntry::query()->where('kind', 'expense')->count());

        // Not for the rest of an advance: it comes from the settlement.
        $rest = $this->claim(500, 'Rest');
        $this->claims->approve($rest, $this->bo);
        $rest->forceFill(['advance_rest' => true])->save();
        $this->assertThrows(fn () => $this->claims->cancelApproval($rest, $this->bo), AccountingException::class, 'comes from its settlement');

        // Not once it is paid out (then: Payout came back, or Cancel cash payout).
        $this->claims->payOut([$claim->refresh()], Account::system('bank'), '2027-07-15', 'transferred', false, $this->bo);
        $this->assertThrows(fn () => $this->claims->cancelApproval($claim->refresh(), $this->bo), AccountingException::class);
    }

    public function test_the_four_eyes_principle_and_a_double_click(): void
    {
        // As approving: with the four-eyes principle on, not by the one who entered it (Toni) or whose it is.
        Settings::set('expense_four_eyes', '1');
        $claim = $this->claim();
        $this->claims->approve($claim, $this->bo);
        try {
            $this->claims->cancelApproval($claim, $this->toni);
            $this->fail('the one who entered the claim took its approval back');
        } catch (AccountingException $e) {
            $this->assertSame('A second person approves this expense claim: not the one who entered it and not the person it is for.', $e->getMessage());
        }
        $this->actingAs($this->toni)->withSession(['two_factor_passed' => true]);
        Livewire::test(ManageExpenseClaims::class)->assertTableActionHidden('cancel_approval', $claim);

        // Bo, twice at once (a double click or two browsers): one reversal; the second is refused with the new status.
        $stale = ExpenseClaim::query()->findOrFail($claim->id);
        $this->actingAs($this->bo)->withSession(['two_factor_passed' => true]);
        Livewire::test(ManageExpenseClaims::class)->callTableAction('cancel_approval', $claim, ['reason' => ''])->assertHasNoTableActionErrors()
            ->assertNotified('The approval was cancelled. The claim is submitted again.');
        $this->assertThrows(fn () => $this->claims->cancelApproval($stale, $this->bo), AccountingException::class, 'is submitted');
        $this->assertSame(1, JournalEntry::query()->whereNotNull('reverses_id')->count());
        $this->assertSame(0, $this->balance('open_expenses'));
    }

    public function test_rest_and_mcp_need_approvals_decide_as_approving(): void
    {
        Settings::set('ai_processing', 'non_confidential');
        $admin = $this->user('administrator', 'Alex'); // tokens are for administrators
        $claim = $this->claim();
        $this->claims->approve($claim, $this->bo);
        $finance = ApiToken::issue($admin, 'finance', ['finance:read', 'finance:write'])['plain'];
        $decider = ApiToken::issue($admin, 'decider', ['finance:read', 'finance:write', 'approvals:decide'])['plain'];
        $url = "/api/v1/expense-claims/{$claim->id}/cancel-approval";
        $this->withToken($finance)->postJson($url)->assertForbidden()
            ->assertJsonPath('message', 'Releasing money needs the scope approvals:decide in addition to finance:write: cancelling the approval of an expense claim.');
        $this->withToken($decider)->postJson($url, ['reason' => 'approved twice'])->assertOk()->assertJsonPath('data.status', 'submitted');
        $this->withToken($decider)->postJson($url)->assertUnprocessable();

        $this->claims->approve($claim->refresh(), $this->bo);
        $mcp = ApiToken::issue($admin, 'mcp', ['finance:read', 'finance:write', 'approvals:decide'], mcp: true)['plain'];
        $answer = (string) $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'cancel_expense_claim_approval', 'arguments' => ['id' => $claim->id]]])->getContent();
        $this->assertStringContainsString('\"status\":\"submitted\"', $answer);
        $this->assertSame(2, JournalEntry::query()->whereNotNull('reverses_id')->count());
    }

    public function test_a_cash_payout_recorded_by_mistake_is_cancelled(): void
    {
        // BK8: Kim's claim of 61.70 was ticked as paid in cash on 14 July, but the money was never handed over. Cancelling
        // books the payout back today; the claim is open (approved) again and is paid out anew.
        $claim = $this->claim();
        $this->claims->approve($claim, $this->bo);
        $this->claims->payOut([$claim->refresh()], Account::system('cash'), '2027-07-14', 'cash', false, $this->toni);
        $this->assertSame([-6170, 0], [$this->balance('cash'), $this->balance('open_expenses')]);

        $this->claims->cancelCashPayout($claim->refresh(), $this->bo, 'no money handed over');
        $claim->refresh();
        $this->assertSame(['approved', null, null], [$claim->status, $claim->paid_on, $claim->paid_from_account_id]);
        $this->assertSame([0, -6170], [$this->balance('cash'), $this->balance('open_expenses')]);
        $reversal = JournalEntry::query()->where('kind', 'expense_payout')->whereNotNull('reverses_id')->sole();
        $this->assertSame(['2027-07-15', 'Cancelled: cash payout to Kim Kale: Craft material (booking 2)'], [$reversal->date->toDateString(), $reversal->text]);
        $this->assertEquals(['booking' => 2, 'reason' => 'no money handed over', 'by' => $this->bo->id], AuditEvent::query()->where('action', 'expense_claim.cash_payout_cancelled')->sole()->meta);

        // Paid out anew: a new payout booking (the cancelled one does not count as booked).
        $this->claims->payOut([$claim], Account::system('cash'), '2027-07-15', 'cash', false, $this->toni);
        $this->assertSame([-6170, 0], [$this->balance('cash'), $this->balance('open_expenses')]);

        // A payout from a bank account is no cash payout: Payout came back.
        $bank = $this->claim(1250, 'Stamps');
        $this->claims->approve($bank, $this->bo);
        $this->claims->payOut([$bank->refresh()], Account::system('bank'), '2027-07-15', 'transferred', false, $this->toni);
        $this->assertThrows(fn () => $this->claims->cancelCashPayout($bank->refresh(), $this->bo), AccountingException::class, 'use Payout came back');
    }

    public function test_after_taking_back_an_approval_a_claim_of_an_event_follows_its_series(): void
    {
        // 78B (package 12c): Kim's claim for the alumni weekend was approved while its series had no cost centre ("General").
        // The series got "Alumni" since; the approval is taken back – the new approval books on "Alumni", not on "General" again.
        // A claim without an event keeps the cost centre of its first approval.
        Settings::set('use_cost_centers', '1');
        $series = EventSeries::query()->create(['name' => 'Alumni weekend']);
        $event = Event::query()->create(['title' => 'Alumni weekend 2027', 'starts_at' => '2027-07-03 10:00', 'ends_at' => '2027-07-04 16:00', 'event_series_id' => $series->id]);
        $claim = $this->claims->submit($this->kim, ['date' => '2027-07-02', 'amount_cents' => 6170, 'purpose' => 'Craft material', 'event_id' => $event->id,
            'account_id' => Account::query()->where('name', 'Material')->firstOrFail()->id], $this->toni);
        $plain = $this->claim(1250, 'Stamps');
        $this->claims->approve($claim, $this->bo);
        $this->claims->approve($plain, $this->bo);
        $general = CostCenter::default();
        $this->assertSame([$general->id, $general->id], [$claim->refresh()->cost_center_id, $plain->refresh()->cost_center_id]);

        $alumni = CostCenter::query()->create(['name' => 'Alumni', 'carries' => true]);
        $series->forceFill(['cost_center_id' => $alumni->id])->save();
        $this->claims->cancelApproval($claim, $this->bo);
        $this->claims->cancelApproval($plain, $this->bo);
        $this->assertSame([null, $general->id], [$claim->refresh()->cost_center_id, $plain->refresh()->cost_center_id]);
        $this->assertSame(Account::query()->where('name', 'Material')->value('id'), $claim->account_id, 'the account stays');

        // The form of the approval proposes no cost centre; approved without one, the claim follows the series.
        $this->actingAs($this->bo)->withSession(['two_factor_passed' => true]);
        Livewire::test(ManageExpenseClaims::class)->removeTableFilters()->mountTableAction('approve', $claim)->assertTableActionDataSet(['cost_center_id' => null]);
        $this->claims->approve($claim->refresh(), $this->bo);
        $this->claims->approve($plain->refresh(), $this->bo);
        $this->assertSame([$alumni->id, $general->id], [$claim->refresh()->cost_center_id, $plain->refresh()->cost_center_id]);
        $line = JournalEntry::query()->where('kind', 'expense')->where('source_id', $claim->id)->whereNull('reverses_id')->whereDoesntHave('reversal')->sole()
            ->lines()->where('debit_cents', 6170)->sole();
        $this->assertSame($alumni->id, $line->cost_center_id);
    }

    public function test_a_claim_of_an_event_without_a_cost_centre_of_its_series_keeps_the_one_chosen(): void
    {
        // Review of package 12c (78B): the series of the event has no cost centre, so the claim was entered on "Workshop" by hand.
        // Nothing for the new approval to follow – after Cancel approval the claim keeps "Workshop" instead of falling back to
        // the standard cost centre.
        Settings::set('use_cost_centers', '1');
        $series = EventSeries::query()->create(['name' => 'Workshops']);
        $event = Event::query()->create(['title' => 'Workshop 2027', 'starts_at' => '2027-07-03 10:00', 'ends_at' => '2027-07-03 16:00', 'event_series_id' => $series->id]);
        $workshop = CostCenter::query()->create(['name' => 'Workshop', 'carries' => true]);
        $claim = $this->claims->submit($this->kim, ['date' => '2027-07-02', 'amount_cents' => 2400, 'purpose' => 'Paper', 'event_id' => $event->id,
            'cost_center_id' => $workshop->id, 'account_id' => Account::query()->where('name', 'Material')->firstOrFail()->id], $this->toni);
        $this->claims->approve($claim, $this->bo);
        $center = fn (): mixed => ExpenseClaim::query()->whereKey($claim->id)->value('cost_center_id');
        $this->assertEquals($workshop->id, $center());

        $this->claims->cancelApproval($claim, $this->bo);
        $this->assertEquals($workshop->id, $center(), 'kept after Cancel approval');
        $this->claims->approve($claim->refresh(), $this->bo);
        $this->assertEquals($workshop->id, $center(), 'approved again on it');
    }

    public function test_an_approval_taken_back_after_its_series_moved_its_lines_leaves_no_rest_on_the_old_cost_centre(): void
    {
        // Review of package 12c (78B with PR2/73B): Kim's claim was approved on "General" while the series had no cost centre; the
        // series then got "Alumni" through the preview, which moved the line onto "Alumni". Taking the approval back must reverse
        // it where it is now ("Alumni") – reversed on "General", the new approval (on "Alumni", 78B) left General at -61.70 and
        // Alumni at 123.40.
        Settings::set('use_cost_centers', '1');
        $series = EventSeries::query()->create(['name' => 'Alumni weekend']);
        $event = Event::query()->create(['title' => 'Alumni weekend 2027', 'starts_at' => '2027-07-03 10:00', 'ends_at' => '2027-07-04 16:00', 'event_series_id' => $series->id]);
        $claim = $this->claims->submit($this->kim, ['date' => '2027-07-02', 'amount_cents' => 6170, 'purpose' => 'Craft material', 'event_id' => $event->id,
            'account_id' => Account::query()->where('name', 'Material')->firstOrFail()->id], $this->toni);
        $this->claims->approve($claim, $this->bo);
        $general = CostCenter::default();
        $alumni = CostCenter::query()->create(['name' => 'Alumni', 'carries' => true]);
        $this->assertSame(1, app(SeriesCostCenter::class)->assign($series, $alumni, true, $this->bo)['lines']);

        $this->claims->cancelApproval($claim->refresh(), $this->bo);
        $this->claims->approve($claim->refresh(), $this->bo);
        $material = Account::query()->where('name', 'Material')->value('id');
        $on = function (CostCenter $center) use ($material): int {
            $lines = DB::table('journal_lines')->where('account_id', $material)->where('cost_center_id', $center->id);

            return (int) (clone $lines)->sum('debit_cents') - (int) (clone $lines)->sum('credit_cents');
        };
        $this->assertSame([0, 6170], [$on($general), $on($alumni)]);
    }

    public function test_an_approval_on_the_cost_centre_a_series_moves_onto_is_taken_back_there(): void
    {
        // Review after 0.62.0: the series "Camp" books on "Camp A". Kim's claim of 61.70 was approved on "Camp B" by hand, Toni's
        // claim of 20.00 on "Camp A". The series changes to "Camp B" (73B): the move takes Toni's 20.00 from A onto B – Kim's line
        // was on B already and does not move. Taking Kim's approval back must reverse it on B, not follow the move "back" to A.
        Settings::set('use_cost_centers', '1');
        $a = CostCenter::query()->create(['name' => 'Camp A', 'carries' => true]);
        $b = CostCenter::query()->create(['name' => 'Camp B', 'carries' => true]);
        $series = EventSeries::query()->create(['name' => 'Camp', 'cost_center_id' => $a->id]);
        $event = Event::query()->create(['title' => 'Camp 2027', 'starts_at' => '2027-07-03 10:00', 'ends_at' => '2027-07-10 16:00', 'event_series_id' => $series->id]);
        $material = Account::query()->where('name', 'Material')->firstOrFail();
        $kims = $this->claims->submit($this->kim, ['date' => '2027-07-02', 'amount_cents' => 6170, 'purpose' => 'Craft material', 'event_id' => $event->id, 'account_id' => $material->id], $this->toni);
        $tonis = $this->claims->submit($this->toni, ['date' => '2027-07-02', 'amount_cents' => 2000, 'purpose' => 'Glue', 'event_id' => $event->id, 'account_id' => $material->id], $this->kim);
        $this->claims->approve($kims, $this->bo, null, $b->id);
        $this->claims->approve($tonis, $this->bo);
        $this->assertSame(1, app(SeriesCostCenter::class)->assign($series, $b, true, $this->bo)['lines']);

        $on = function (CostCenter $center) use ($material): int {
            $lines = DB::table('journal_lines')->where('account_id', $material->id)->where('cost_center_id', $center->id);

            return (int) (clone $lines)->sum('debit_cents') - (int) (clone $lines)->sum('credit_cents');
        };
        $this->claims->cancelApproval($kims->refresh(), $this->bo);
        $this->assertSame([0, 2000], [$on($a), $on($b)], 'reversed on B');
        $this->claims->approve($kims->refresh(), $this->bo);
        $this->assertSame([0, 8170], [$on($a), $on($b)]);
    }

    public function test_a_deposit_moved_into_the_result_and_then_onto_another_cost_centre_is_taken_back_there(): void
    {
        // Review after 0.62.0: Kim's claim for the camp of 2028 was approved in 2027 on "Camp A" – a deposit (Prepaid expenses).
        // The camp begins, the deposit moves into the result of 2028 (still "Camp A"); then the series changes to "Camp B" (73B),
        // which moves the expense of 2028 onto B. Taking the approval back must reverse it on B.
        Settings::set('use_cost_centers', '1');
        app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        $a = CostCenter::query()->create(['name' => 'Camp A', 'carries' => true]);
        $b = CostCenter::query()->create(['name' => 'Camp B', 'carries' => true]);
        $series = EventSeries::query()->create(['name' => 'Camp', 'cost_center_id' => $a->id]);
        $event = Event::query()->create(['title' => 'Camp 2028', 'starts_at' => '2028-07-03 10:00', 'ends_at' => '2028-07-10 16:00', 'event_series_id' => $series->id]);
        $material = Account::query()->where('name', 'Material')->firstOrFail();
        $claim = $this->claims->submit($this->kim, ['date' => '2027-07-02', 'amount_cents' => 6170, 'purpose' => 'Craft material', 'event_id' => $event->id, 'account_id' => $material->id], $this->toni);
        $this->claims->approve($claim, $this->bo);
        $this->assertNotNull(DB::table('journal_lines')->where('deferred_account_id', $material->id)->value('id'), 'a deposit');
        $this->travelTo('2028-07-04 10:00');
        app(Deferrals::class)->run();
        app(SeriesCostCenter::class)->assign($series->refresh(), $b, true, $this->bo);

        $on = function (CostCenter $center) use ($material): int {
            $lines = DB::table('journal_lines')->where('account_id', $material->id)->where('cost_center_id', $center->id);

            return (int) (clone $lines)->sum('debit_cents') - (int) (clone $lines)->sum('credit_cents');
        };
        $this->assertSame([0, 6170], [$on($a), $on($b)], 'in the result of 2028 on B');
        $this->claims->cancelApproval($claim->refresh(), $this->bo);
        $this->assertSame([0, 0], [$on($a), $on($b)]);
    }

    public function test_an_approval_taken_back_twice_follows_a_chain_of_moves(): void
    {
        // Review after 0.62.0: approved on A; the series moves A → B → A; taken back (on A), approved again (A); the series moves
        // A → C; taken back again (on C) and approved again – every cost centre but C ends at zero.
        Settings::set('use_cost_centers', '1');
        [$a, $b, $c] = array_map(fn (string $n) => CostCenter::query()->create(['name' => $n, 'carries' => true]), ['Camp A', 'Camp B', 'Camp C']);
        $series = EventSeries::query()->create(['name' => 'Camp', 'cost_center_id' => $a->id]);
        $event = Event::query()->create(['title' => 'Camp 2027', 'starts_at' => '2027-07-03 10:00', 'ends_at' => '2027-07-10 16:00', 'event_series_id' => $series->id]);
        $material = Account::query()->where('name', 'Material')->firstOrFail();
        $claim = $this->claims->submit($this->kim, ['date' => '2027-07-02', 'amount_cents' => 6170, 'purpose' => 'Craft material', 'event_id' => $event->id, 'account_id' => $material->id], $this->toni);
        $on = function () use ($material, $a, $b, $c): array {
            return array_map(function (CostCenter $center) use ($material): int {
                $lines = DB::table('journal_lines')->where('account_id', $material->id)->where('cost_center_id', $center->id);

                return (int) (clone $lines)->sum('debit_cents') - (int) (clone $lines)->sum('credit_cents');
            }, [$a, $b, $c]);
        };
        $assign = app(SeriesCostCenter::class);
        $this->claims->approve($claim, $this->bo);
        $assign->assign($series, $b, true, $this->bo);
        $assign->assign($series->refresh(), $a, true, $this->bo);
        $this->claims->cancelApproval($claim->refresh(), $this->bo);
        $this->assertSame([0, 0, 0], $on());
        $this->claims->approve($claim->refresh(), $this->bo);
        $assign->assign($series->refresh(), $c, true, $this->bo);
        $this->assertSame([0, 0, 6170], $on());
        $this->claims->cancelApproval($claim->refresh(), $this->bo);
        $this->assertSame([0, 0, 0], $on());
        $this->claims->approve($claim->refresh(), $this->bo);
        $this->assertSame([0, 0, 6170], $on());
    }

    public function test_the_person_gets_a_short_mail_when_an_approval_or_a_cash_payout_is_cancelled(): void
    {
        // 74B (package 12c): Kim was told "approved" and "paid back"; a cancellation is told as well – without the reason.
        self::loginAddress($this->kim->id, 'kim@example.org');
        $claim = $this->claim();
        $this->claims->approve($claim, $this->bo);
        $this->claims->cancelApproval($claim, $this->bo, 'wrong account – internal note');
        $mail = OutgoingMail::query()->where('to_address', 'kim@example.org')->latest('id')->firstOrFail();
        $this->assertSame('Your expense claim is being checked again', $mail->subject);
        $this->assertStringContainsString('The approval of your expense claim of 02/07/2027 over 61,70 € (Craft material) has been taken back.', $mail->text);
        $this->assertStringNotContainsString('internal note', $mail->html);

        $this->claims->approve($claim->refresh(), $this->bo);
        $this->claims->payOut([$claim->refresh()], Account::system('cash'), '2027-07-14', 'cash', false, $this->toni);
        $this->claims->cancelCashPayout($claim->refresh(), $this->bo, 'no money handed over');
        $mail = OutgoingMail::query()->where('to_address', 'kim@example.org')->latest('id')->firstOrFail();
        $this->assertSame('Your cash payout has been cancelled', $mail->subject);
        $this->assertStringContainsString('The cash payout of 61,70 € for your expense claim of 02/07/2027 (Craft material) has been cancelled.', $mail->text);
        $this->assertStringNotContainsString('handed over', $mail->html);
        $this->assertStringNotContainsString('AT48', $mail->html, 'no IBAN');

        // A refused cancellation (twice: the second finds the claim approved again) sends nothing.
        $count = OutgoingMail::query()->count();
        $this->assertThrows(fn () => $this->claims->cancelCashPayout($claim->refresh(), $this->bo), AccountingException::class);
        $this->assertSame($count, OutgoingMail::query()->count());
    }

    public function test_cancelling_a_cash_payout_needs_a_second_person_and_happens_once(): void
    {
        Settings::set('expense_four_eyes', '1');
        $claim = $this->claim(4000, 'Bus tickets');
        $this->claims->approve($claim, $this->bo);
        $this->claims->payOut([$claim->refresh()], Account::system('cash'), '2027-07-14', 'cash', false, $this->toni);
        // Toni recorded the payout: not Toni (nobody undoes their own payout to be paid twice); the button is not shown.
        $this->assertThrows(fn () => $this->claims->cancelCashPayout($claim->refresh(), $this->toni), AccountingException::class,
            'A second person cancels this payout: not the person the claim is for and not the one who recorded the payout.');
        $this->actingAs($this->toni)->withSession(['two_factor_passed' => true]);
        Livewire::test(ManageExpenseClaims::class)->removeTableFilters()->assertTableActionHidden('cancel_cash_payout', $claim)->assertTableActionHidden('payout_return', $claim);

        $stale = ExpenseClaim::query()->findOrFail($claim->id); // a second browser still shows it as paid
        $this->actingAs($this->bo)->withSession(['two_factor_passed' => true]);
        Livewire::test(ManageExpenseClaims::class)->removeTableFilters()->assertTableActionVisible('cancel_cash_payout', $claim)
            ->callTableAction('cancel_cash_payout', $claim, ['reason' => ''])->assertHasNoTableActionErrors()->assertNotified('The cash payout was cancelled. The claim is open again.');
        $this->assertThrows(fn () => $this->claims->cancelCashPayout($stale, $this->bo), AccountingException::class, 'is approved');
        $this->assertSame(1, JournalEntry::query()->where('kind', 'expense_payout')->whereNotNull('reverses_id')->count());

        // REST and MCP: as paying out, approvals:decide in addition to finance:write.
        Settings::set('ai_processing', 'non_confidential');
        $this->claims->payOut([$claim->refresh()], Account::system('cash'), '2027-07-15', 'cash', false, $this->toni);
        auth()->logout();
        $admin = $this->user('administrator', 'Alex');
        $url = "/api/v1/expense-claims/{$claim->id}/cancel-cash-payout";
        $this->withToken(ApiToken::issue($admin, 'f', ['finance:read', 'finance:write'])['plain'])->postJson($url)->assertForbidden();
        $mcp = ApiToken::issue($admin, 'mcp', ['finance:read', 'finance:write', 'approvals:decide'], mcp: true)['plain'];
        $answer = (string) $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'cancel_cash_payout', 'arguments' => ['id' => $claim->id, 'reason' => 'typo']]])->getContent();
        $this->assertStringContainsString('\"status\":\"approved\"', $answer);
        $this->withToken(ApiToken::issue($admin, 'd', ['finance:read', 'finance:write', 'approvals:decide'])['plain'])->postJson($url)->assertUnprocessable();
    }
}

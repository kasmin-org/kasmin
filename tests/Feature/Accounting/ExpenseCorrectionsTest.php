<?php

namespace Tests\Feature\Accounting;

use App\Filament\Resources\ExpenseClaims\Pages\ManageExpenseClaims;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\ExpenseClaim;
use App\Models\JournalEntry;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Balances;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\Periods;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}

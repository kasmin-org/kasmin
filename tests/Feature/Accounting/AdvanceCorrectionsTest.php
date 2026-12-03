<?php

namespace Tests\Feature\Accounting;

use App\Filament\Resources\Advances\Pages\ManageAdvances;
use App\Models\Account;
use App\Models\Advance;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\CostCenter;
use App\Models\JournalEntry;
use App\Models\OutgoingPayment;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Advances;
use App\Support\Accounting\Balances;
use App\Support\Accounting\BankReconciliation;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\FourEyes;
use App\Support\Accounting\Money;
use App\Support\Accounting\Periods;
use App\Support\Accounting\ReportPack;
use App\Support\Accounting\Reports;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Q15 (0.39): correcting mistakes with advances – a return or a write-off recorded by mistake is cancelled with a
 * counter-booking today (the advance is open again), and money paid too much to a person becomes an advance from the bank
 * reconciliation. The examples of docs/admin/correcting-mistakes.md.
 */
class AdvanceCorrectionsTest extends TestCase
{
    use RefreshDatabase;

    private Advances $advances;

    private ExpenseClaims $claims;

    private Person $treasurer;

    private Person $sam;

    private CostCenter $camp;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->travelTo('2027-07-10 10:00');
        app(Periods::class)->create('2026/27', '2026-10-19', '2027-10-18');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->advances = app(Advances::class);
        $this->claims = app(ExpenseClaims::class);
        $this->camp = CostCenter::query()->create(['name' => 'Summer camp', 'carries' => true]);
        $this->treasurer = $this->login('treasurer', 'Toni');
        $this->sam = Person::factory()->create(['first_name' => 'Sam', 'last_name' => 'Stone', 'locale' => 'en']);
    }

    private function login(string $role, string $first): Person
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Teller', 'locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return self::loginAddress($person->id, strtolower($first).'@example.org');
    }

    private function balance(string $key): int
    {
        return app(Balances::class)->account(Account::system($key), now()->addYear());
    }

    /** 300.00 in cash on 1 July, receipts of 227.50 approved: 72.50 are open. */
    private function advance(): Advance
    {
        $advance = $this->advances->handOut($this->sam, 30000, Account::system('cash'), '2027-07-01', 'Camp shopping', $this->treasurer);
        $receipt = $this->claims->submit($this->sam, ['date' => '2027-07-08', 'amount_cents' => 22750, 'purpose' => 'Food', 'advance_id' => $advance->id, 'cost_center_id' => $this->camp->id]);
        $this->claims->approve($receipt, $this->treasurer);
        $this->assertSame(7250, $advance->refresh()->openCents());

        return $advance;
    }

    public function test_a_return_recorded_by_mistake_is_cancelled_and_the_advance_is_open_again(): void
    {
        $advance = $this->advance();
        // 12 July: 50.00 recorded as given back – but it was another person's money.
        $this->advances->giveBack($advance, 5000, Account::system('cash'), '2027-07-12', $this->treasurer, 'K-17');
        $return = $advance->returns()->sole();
        $this->assertSame([2250, 2250], [$advance->refresh()->openCents(), $this->balance('advances')]);

        // 15 July: cancelled – a counter-booking today, the original stays in the books.
        $this->travelTo('2027-07-15 10:00');
        $this->advances->cancelReturn($advance, $return, $this->treasurer);
        $counter = JournalEntry::query()->where('reverses_id', $return->id)->with('lines')->sole();
        $this->assertSame(['advance_return', '2027-07-15', 5000], [$counter->kind, $counter->date->toDateString(), (int) $counter->lines->firstWhere('account_id', Account::system('advances')->id)?->debit_cents]);
        $this->assertSame([7250, 0, 7250], [$advance->refresh()->openCents(), $advance->returned_cents, $this->balance('advances')]);
        $this->assertSame(-30000, $this->balance('cash'), 'the 50.00 are out of the cash again');
        $this->assertCount(0, $advance->returns());
        $this->assertEquals(['booking' => $return->number, 'amount' => '50,00 €', 'was_settled' => false],
            AuditEvent::query()->where('action', 'accounting.advance_return_cancelled')->sole()->meta);
        try {
            $this->advances->cancelReturn($advance, $return, $this->treasurer);
            $this->fail('cancelled twice');
        } catch (AccountingException $e) {
            $this->assertSame(__('accounting.errors.advance_cancel_none'), $e->getMessage());
        }
        // The same receipt number can be recorded again now – it is the real return.
        $this->advances->giveBack($advance, 5000, Account::system('cash'), '2027-07-15', $this->treasurer, 'K-17');
        $this->assertSame(2250, $advance->refresh()->openCents());

        // A settled advance is open again after its last return is cancelled.
        $this->advances->settle($advance, 2250, Account::system('cash'), '2027-07-16', $this->treasurer);
        $this->assertTrue($advance->refresh()->isSettled());
        $this->advances->cancelReturn($advance, $advance->returns()->last() ?? 0, $this->treasurer);
        $this->assertFalse($advance->refresh()->isSettled());
        $this->assertSame(2250, $advance->openCents());
    }

    public function test_a_write_off_is_cancelled_with_the_four_eyes_principle_as_when_it_was_made(): void
    {
        $advance = $this->advance();
        $bo = $this->login('board', 'Bo');
        Settings::set(FourEyes::SETTING, '1');
        $this->advances->settle($advance, 5000, Account::system('cash'), '2027-07-20', $bo, ['reason' => 'Receipt lost', 'cost_center_id' => $this->camp->id]);
        $this->assertSame([2250, 0], [$advance->refresh()->written_off_cents, $advance->openCents()]);
        $result = fn () => app(Balances::class)->results(Period::query()->sole())[$this->camp->id] ?? 0;
        $this->assertSame(-25000, $result(), 'receipts 227.50 and the write-off 22.50');

        // The receipt is found: the treasurer handed the advance out, so a second person cancels the write-off.
        try {
            $this->advances->cancelWriteOff($advance, $this->treasurer);
            $this->fail('the one who handed it out cancelled the write-off');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('second person', $e->getMessage());
        }
        $this->travelTo('2027-07-25 10:00');
        $this->advances->cancelWriteOff($advance, $bo);
        $this->assertSame([0, null, null, 2250], [$advance->refresh()->written_off_cents, $advance->write_off_reason, $advance->settled_on, $advance->openCents()]);
        $this->assertSame(-22750, $result(), 'the write-off is out of the result again');
        $this->assertSame(2250, $this->balance('advances'));
        $this->assertSame('2027-07-25', JournalEntry::query()->where('kind', 'write_off')->whereNotNull('reverses_id')->sole()->date->toDateString());
        $this->assertSame(1, AuditEvent::query()->where('action', 'accounting.advance_write_off_cancelled')->count());

        // Settled anew with the receipt that was found.
        $receipt = $this->claims->submit($this->sam, ['date' => '2027-07-08', 'amount_cents' => 2250, 'purpose' => 'Drinks', 'advance_id' => $advance->id, 'cost_center_id' => $this->camp->id]);
        $this->claims->approve($receipt, $bo);
        $this->advances->settle($advance, 0, null, '2027-07-26', $bo);
        $this->assertTrue($advance->refresh()->isSettled());
    }

    /** A write-off cancelled and written off again (e.g. the receipt found was another one) is booked again. */
    public function test_a_cancelled_write_off_can_be_written_off_again(): void
    {
        $advance = $this->advance();
        $this->advances->settle($advance, 0, null, '2027-07-20', $this->treasurer, ['reason' => 'Receipt lost', 'cost_center_id' => $this->camp->id]);
        $this->travelTo('2027-07-25 10:00');
        $this->advances->cancelWriteOff($advance, $this->treasurer);
        $this->assertSame([7250, 7250], [$advance->refresh()->openCents(), $this->balance('advances')]);

        $this->advances->settle($advance, 2000, Account::system('cash'), '2027-07-25', $this->treasurer, ['reason' => 'Rest lost', 'cost_center_id' => $this->camp->id]);
        $this->assertSame([5250, 0, 0], [$advance->refresh()->written_off_cents, $advance->openCents(), $this->balance('advances')], 'the advance and the books agree');
        $entry = $advance->writeOffEntry();
        $this->assertNotNull($entry);
        $this->assertSame(['2027-07-25', 5250, null], [$entry->date->toDateString(), $entry->totalCents(), $entry->reverses_id]);
        $this->assertSame(3, JournalEntry::query()->where('kind', 'write_off')->count(), 'the write-off, its counter-booking and the new one');
    }

    /**
     * A settled advance with a write-off is open again when a return is cancelled; settled anew, the second write-off is
     * booked and added to the first – cancelling the last one takes back only that one.
     */
    public function test_a_second_write_off_after_a_cancelled_return(): void
    {
        $advance = $this->advance(); // 72.50 open
        $this->advances->settle($advance, 5000, Account::system('cash'), '2027-07-20', $this->treasurer, ['reason' => 'Receipt lost', 'cost_center_id' => $this->camp->id]);
        $this->assertSame([2250, 0], [$advance->refresh()->written_off_cents, $this->balance('advances')]);
        $this->travelTo('2027-07-25 10:00');
        $this->advances->cancelReturn($advance, $advance->returns()->sole(), $this->treasurer); // the 50.00 never came back
        $this->assertSame([5000, 5000], [$advance->refresh()->openCents(), $this->balance('advances')]);

        $this->advances->settle($advance, 0, null, '2027-07-25', $this->treasurer, ['reason' => 'Not given back', 'cost_center_id' => $this->camp->id]);
        $this->assertSame([7250, 0, 0], [$advance->refresh()->written_off_cents, $advance->openCents(), $this->balance('advances')]);
        $this->assertSame(2, JournalEntry::query()->where('kind', 'write_off')->whereNull('reverses_id')->count());

        $this->advances->cancelWriteOff($advance, $this->treasurer);
        $this->assertSame([2250, 'Receipt lost', 5000, 5000], [$advance->refresh()->written_off_cents, $advance->write_off_reason, $advance->openCents(), $this->balance('advances')]);
        $this->assertSame('accounting.advance_write_off_cancelled', AuditEvent::query()->latest('id')->value('action'));
        $this->assertSame(Money::format(5000), AuditEvent::query()->where('action', 'accounting.advance_write_off_cancelled')->sole()->meta['amount'] ?? null);
    }

    /** F8: with the four-eyes principle on, a return is cancelled by a second person – not the one who has the advance or recorded it. */
    public function test_cancelling_a_return_with_the_four_eyes_principle(): void
    {
        $advance = $this->advance();
        $this->advances->giveBack($advance, 5000, Account::system('cash'), '2027-07-12', $this->treasurer);
        $return = $advance->returns()->sole();
        Settings::set(FourEyes::SETTING, '1');
        $this->sam->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        foreach ([$this->treasurer, $this->sam, null] as $who) {
            try {
                $this->advances->cancelReturn($advance, $return, $who);
                $this->fail('cancelled by '.($who->first_name ?? 'nobody'));
            } catch (AccountingException $e) {
                $this->assertSame(__('accounting.errors.four_eyes_cancel_return'), $e->getMessage());
            }
        }
        $this->assertSame(2250, $advance->refresh()->openCents());
        $this->advances->cancelReturn($advance, $return, $this->login('board', 'Bo'));
        $this->assertSame(7250, $advance->refresh()->openCents());
    }

    /** F6: an open rest claim of the person (the receipts were more) – the return is cancelled only when confirmed. */
    public function test_cancelling_a_return_while_a_rest_claim_is_open_needs_a_confirmation(): void
    {
        $advance = $this->advance(); // 72.50 open
        $this->advances->giveBack($advance, 5000, Account::system('cash'), '2027-07-12', $this->treasurer);
        $receipt = $this->claims->submit($this->sam, ['date' => '2027-07-09', 'amount_cents' => 4000, 'purpose' => 'Gas', 'advance_id' => $advance->id, 'cost_center_id' => $this->camp->id]);
        $this->claims->approve($receipt, $this->treasurer);
        $this->advances->settle($advance->refresh(), 0, null, '2027-07-14', $this->treasurer); // receipts 17.50 more: a rest claim
        $this->assertSame(1750, Advances::openRest($advance));
        $return = $advance->returns()->sole();
        $admin = $this->login('administrator', 'Ada');
        try {
            $this->advances->cancelReturn($advance, $return, $this->treasurer);
            $this->fail('cancelled without confirmation');
        } catch (AccountingException $e) {
            $this->assertStringContainsString(Money::format(1750), $e->getMessage());
        }
        $this->assertTrue($advance->refresh()->isSettled());

        // The admin interface says it and needs the box; REST and MCP need confirm.
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        Livewire::test(ManageAdvances::class)->removeTableFilter('settled')->mountTableAction('cancel_return', $advance)
            ->setTableActionData(['return' => $return->id])->callMountedTableAction()->assertHasTableActionErrors(['confirm']);
        $token = ApiToken::issue($admin, 'test', ['finance:read', 'finance:write'])['plain'];
        $this->withToken($token)->postJson("/api/v1/advances/{$advance->id}/returns/{$return->id}/cancel")->assertStatus(422)
            ->assertJsonPath('message', fn (string $m) => str_contains($m, Money::format(1750)));
        $this->withToken($token)->postJson("/api/v1/advances/{$advance->id}/returns/{$return->id}/cancel", ['confirm' => true])->assertOk()->assertJsonPath('data.open', 50);
        $this->assertSame([5000, null], [$advance->refresh()->openCents(), $advance->settled_on]);
    }

    /** F7: an advance handed out by mistake – here "paid too much" for the wrong person – is cancelled; the bank line is open again. */
    public function test_an_advance_handed_out_by_mistake_is_cancelled(): void
    {
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Lee', 'locale' => 'en']);
        $admin = $this->login('administrator', 'Ada');
        $line = OutgoingPayment::query()->create(['account_id' => Account::system('bank')->id, 'booked_on' => '2027-07-08', 'amount_cents' => 3000,
            'name' => 'Kim Lee', 'hash' => 'kim-1', 'status' => 'unmatched', 'auto_match' => true]);
        app(BankReconciliation::class)->book($line, ['kind' => 'overpaid', 'person_id' => $this->sam->id, 'text' => 'wrong person'], $this->treasurer);
        $advance = Advance::query()->where('person_id', $this->sam->id)->sole();
        $this->assertSame('matched', $line->refresh()->status);

        $this->travelTo('2027-07-12 10:00');
        $this->advances->cancel($advance, $this->treasurer);
        $this->assertSame(['2027-07-12', '2027-07-12', 0], [$advance->refresh()->cancelled_on?->toDateString(), $advance->settled_on?->toDateString(), $advance->openCents()]);
        $this->assertSame([0, -3000, 3000], [$this->balance('advances'), $this->balance('bank'), $this->balance('suspense')], 'the money did leave: the line waits on Unclear payments again (Q29)');
        $this->assertSame('unmatched', $line->refresh()->status, 'the line is open again');
        $this->assertSame(1, AuditEvent::query()->where('action', 'accounting.advance_cancelled')->count());
        try {
            $this->advances->cancel($advance, $this->treasurer);
            $this->fail('cancelled twice');
        } catch (AccountingException) {
        }
        try {
            $this->claims->submit($this->sam, ['date' => '2027-07-11', 'amount_cents' => 1000, 'purpose' => 'x', 'advance_id' => $advance->id]);
            $this->fail('a receipt against a cancelled advance');
        } catch (AccountingException) {
        }
        // Now booked for Kim, the right person.
        app(BankReconciliation::class)->book($line->refresh(), ['kind' => 'overpaid', 'person_id' => $kim->id], $this->treasurer);
        $this->assertSame([3000, 'matched'], [$this->balance('advances'), $line->refresh()->status]);

        // Not with receipts or returns; REST and MCP; the button only while it can be cancelled.
        $used = $this->advance();
        try {
            $this->advances->cancel($used, $this->treasurer);
            $this->fail('cancelled with receipts');
        } catch (AccountingException $e) {
            $this->assertSame(__('accounting.errors.advance_cancel_used'), $e->getMessage());
        }
        $fresh = $this->advances->handOut($kim, 1000, Account::system('cash'), '2027-07-12', 'Stamps', $this->treasurer);
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        Livewire::test(ManageAdvances::class)->assertTableActionHidden('cancel_advance', $used)->callTableAction('cancel_advance', $fresh)->assertHasNoTableActionErrors();
        $this->assertNotNull($fresh->refresh()->cancelled_on);
        Settings::set('ai_processing', 'non_confidential');
        $token = ApiToken::issue($admin, 'test', ['finance:read', 'finance:write'])['plain'];
        $this->withToken($token)->postJson("/api/v1/advances/{$used->id}/cancel")->assertStatus(422);
        $other = $this->advances->handOut($kim, 500, Account::system('cash'), '2027-07-12', 'Bus', $this->treasurer);
        $mcp = ApiToken::issue($admin, 'assistant', ['finance:read', 'finance:write'], true)['plain'];
        $answer = $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'cancel_advance', 'arguments' => ['id' => $other->id]]])->assertOk();
        $this->assertFalse((bool) $answer->json('result.isError'), (string) $answer->json('result.content.0.text'));
        $this->assertSame('2027-07-12', $other->refresh()->cancelled_on?->toDateString());
    }

    public function test_the_buttons_in_the_admin_interface(): void
    {
        $advance = $this->advance();
        $auditor = $this->login('auditor', 'Ari');
        $this->advances->giveBack($advance, 5000, Account::system('cash'), '2027-07-12', $this->treasurer);
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        Livewire::test(ManageAdvances::class)->assertTableActionVisible('cancel_return', $advance)->assertTableActionHidden('cancel_write_off', $advance)
            ->callTableAction('cancel_return', $advance, ['return' => $advance->returns()->sole()->id])->assertHasNoTableActionErrors();
        $this->assertSame(7250, $advance->refresh()->openCents());
        Livewire::test(ManageAdvances::class)->assertTableActionHidden('cancel_return', $advance);

        $this->advances->settle($advance, 0, null, '2027-07-20', $this->treasurer, ['reason' => 'Lost']);
        Livewire::test(ManageAdvances::class)->removeTableFilter('settled')->callTableAction('cancel_write_off', $advance)->assertHasNoTableActionErrors();
        $this->assertSame([7250, null], [Advance::query()->findOrFail($advance->id)->openCents(), Advance::query()->findOrFail($advance->id)->settled_on]);

        // Read only: no buttons.
        $this->actingAs($auditor);
        $this->advances->giveBack($advance, 1000, Account::system('cash'), '2027-07-20', $this->treasurer);
        Livewire::test(ManageAdvances::class)->assertTableActionHidden('cancel_return', $advance);
    }

    public function test_rest_and_mcp_cancel_returns_and_write_offs(): void
    {
        $advance = $this->advance();
        $this->advances->giveBack($advance, 5000, Account::system('cash'), '2027-07-12', $this->treasurer);
        $admin = $this->login('administrator', 'Ada');
        Settings::set('ai_processing', 'non_confidential');
        $token = ApiToken::issue($admin, 'test', ['finance:read', 'finance:write'])['plain'];
        $read = ApiToken::issue($admin, 'read', ['finance:read'])['plain'];
        $entry = $this->withToken($token)->getJson('/api/v1/advances')->assertOk()->json('data.0.returns.0.id');
        $this->withToken($read)->postJson("/api/v1/advances/{$advance->id}/returns/{$entry}/cancel")->assertForbidden();
        $this->withToken($token)->postJson("/api/v1/advances/{$advance->id}/returns/999999/cancel")->assertStatus(422);
        $this->withToken($token)->postJson("/api/v1/advances/{$advance->id}/returns/{$entry}/cancel")->assertOk()->assertJsonPath('data.open', 72.5)->assertJsonPath('data.returns', []);

        $this->advances->settle($advance, 7250, Account::system('cash'), '2027-07-20', $this->treasurer);
        $this->withToken($token)->postJson("/api/v1/advances/{$advance->id}/write-off/cancel")->assertStatus(422); // nothing written off
        $other = $this->advance();
        $this->advances->settle($other, 0, null, '2027-07-20', $this->treasurer, ['reason' => 'Lost']);
        $mcp = ApiToken::issue($admin, 'assistant', ['finance:read', 'finance:write'], true)['plain'];
        $answer = $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'cancel_advance_write_off', 'arguments' => ['id' => $other->id]]])->assertOk();
        $this->assertFalse((bool) $answer->json('result.isError'), (string) $answer->json('result.content.0.text'));
        $this->assertSame(7250, $other->refresh()->openCents());
    }

    public function test_money_paid_too_much_becomes_an_advance_from_the_bank_reconciliation(): void
    {
        // Kim's claim of 50.00 is paid out by bank – but 80.00 were typed into the online banking.
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Lee', 'locale' => 'en']);
        $kim->forceFill(['payout_iban' => 'AT611904300234573201'])->save();
        Settings::set('organisation_iban', 'AT611904300234573201');
        $claim = $this->claims->submit($kim, ['date' => '2027-07-05', 'amount_cents' => 5000, 'purpose' => 'Craft material', 'cost_center_id' => $this->camp->id]);
        $this->claims->approve($claim, $this->treasurer);
        $this->claims->pay([$claim->refresh()], Account::system('bank'), '2027-07-10', false, $this->treasurer);
        $payout = JournalEntry::query()->where('kind', 'expense_payout')->sole();
        $this->travelTo('2027-07-12 10:00'); // the statement of 11 July is imported
        $line = OutgoingPayment::query()->create(['account_id' => Account::system('bank')->id, 'booked_on' => '2027-07-11', 'amount_cents' => 8000,
            'name' => 'Kim Lee', 'hash' => 'kim-1', 'status' => 'unmatched', 'auto_match' => true]);
        $bank = app(BankReconciliation::class);
        try {
            $bank->match($line, [$payout->id]);
            $this->fail('80.00 matched with 50.00');
        } catch (AccountingException) {
        }

        // The payout and the difference of 30.00 as an advance to Kim, on the day of the line.
        $bank->book($line, ['kind' => 'overpaid', 'person_id' => $kim->id, 'entry_ids' => [$payout->id], 'text' => 'typo in the online banking'], $this->treasurer);
        $advance = Advance::query()->where('person_id', $kim->id)->sole();
        $this->assertSame([3000, '2027-07-11', Account::system('bank')->id], [$advance->amount_cents, $advance->paid_on->toDateString(), $advance->account_id]);
        $this->assertStringContainsString('typo in the online banking', (string) $advance->purpose);
        $this->assertSame('matched', $line->refresh()->status);
        $this->assertEqualsCanonicalizing([$payout->id, JournalEntry::query()->where('kind', 'advance')->where('source_id', $advance->id)->value('id')], $line->entries()->pluck('journal_entries.id')->all());
        $this->assertSame([-8000, 3000], [$this->balance('bank'), $this->balance('advances')]);

        // Kim gives it back – or brings the next receipt; here 20.00 back and a receipt of 10.00.
        $this->travelTo('2027-07-22 10:00');
        $this->advances->giveBack($advance, 2000, Account::system('bank'), '2027-07-20', $this->treasurer);
        $receipt = $this->claims->submit($kim, ['date' => '2027-07-21', 'amount_cents' => 1000, 'purpose' => 'Glue', 'advance_id' => $advance->id, 'cost_center_id' => $this->camp->id]);
        $this->claims->approve($receipt, $this->treasurer);
        $this->advances->settle($advance, 0, null, '2027-07-22', $this->treasurer);
        $this->assertSame([0, 0], [$advance->refresh()->openCents(), $this->balance('advances')]);

        // Refused: nothing left over, nobody chosen.
        $second = OutgoingPayment::query()->create(['account_id' => Account::system('bank')->id, 'booked_on' => '2027-07-12', 'amount_cents' => 1000,
            'name' => 'Kim Lee', 'hash' => 'kim-2', 'status' => 'unmatched', 'auto_match' => true]);
        foreach ([['person_id' => 0], ['person_id' => $kim->id, 'entry_ids' => [JournalEntry::query()->where('kind', 'advance_return')->value('id')]]] as $data) {
            try {
                $bank->book($second, ['kind' => 'overpaid'] + $data, $this->treasurer);
                $this->fail('booked: '.json_encode($data));
            } catch (AccountingException) {
            }
        }

        // REST: the same with the public id of the person; MCP names the kind.
        $admin = $this->login('administrator', 'Ada');
        // PA2: booking money paid too much as an advance hands money out – approvals:decide in addition to finance:write.
        $plain = ApiToken::issue($admin, 'plain', ['finance:read', 'finance:write'])['plain'];
        $this->withToken($plain)->postJson("/api/v1/accounting/outgoing-payments/{$second->id}/book", ['kind' => 'overpaid', 'person' => $kim->public_id])->assertForbidden()
            ->assertJsonPath('message', 'Releasing money needs the scope approvals:decide in addition to finance:write: booking an outgoing line as money paid too much (an advance).');
        $token = ApiToken::issue($admin, 'test', ['finance:read', 'finance:write', 'approvals:decide'])['plain'];
        $this->withToken($token)->postJson("/api/v1/accounting/outgoing-payments/{$second->id}/book", ['kind' => 'overpaid'])->assertUnprocessable()->assertJsonValidationErrors('person');
        $this->withToken($token)->postJson("/api/v1/accounting/outgoing-payments/{$second->id}/book", ['kind' => 'overpaid', 'person' => $kim->public_id, 'text' => 'twice'])
            ->assertOk()->assertJsonPath('data.status', 'matched');
        $this->assertSame(2, Advance::query()->where('person_id', $kim->id)->count());
    }

    /** 0.39: the report "Open advances on a day" – from the books, also in the report pack and through REST and MCP. */
    public function test_the_report_of_the_advances_open_on_a_day(): void
    {
        $advance = $this->advance(); // 300.00 on 1 July, receipts 227.50 approved on 10 July
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Lee', 'locale' => 'en']);
        $settled = $this->advances->handOut($kim, 2000, Account::system('cash'), '2027-07-02', 'Stamps', $this->treasurer);
        $this->travelTo('2027-07-20 10:00');
        $this->advances->giveBack($advance, 5000, Account::system('cash'), '2027-07-12', $this->treasurer);
        $this->advances->settle($settled, 2000, Account::system('cash'), '2027-07-15', $this->treasurer);

        $rows = fn (string $day) => app(Reports::class)->advances(Carbon::parse($day))->rows;
        $this->assertSame([['Total open', '', '', '', Money::format(0)]], $rows('2027-06-30'));
        $this->assertSame([
            ['Sam Stone', Carbon::parse('2027-07-01')->isoFormat('L'), 'Camp shopping', Money::format(30000), Money::format(30000)],
            ['Kim Lee', Carbon::parse('2027-07-02')->isoFormat('L'), 'Stamps', Money::format(2000), Money::format(2000)],
            ['Total open', '', '', '', Money::format(32000)],
        ], $rows('2027-07-05'));
        $this->assertSame([
            ['Sam Stone', Carbon::parse('2027-07-01')->isoFormat('L'), 'Camp shopping', Money::format(30000), Money::format(2250)],
            ['Total open', '', '', '', Money::format(2250)],
        ], $rows('2027-07-31'), 'receipts 227.50 and the return 50.00; Kim gave everything back');
        $this->assertTrue(app(Reports::class)->advances(Carbon::parse('2027-07-31'))->confidential);

        // In the report pack of the period (open on its last day) and through REST and MCP.
        $this->assertArrayHasKey('advances', app(ReportPack::class)->build(Period::query()->sole())['tables']);
        $admin = $this->login('administrator', 'Ada');
        Settings::set('ai_processing', 'all');
        $token = ApiToken::issue($admin, 'test', ['finance:read'])['plain'];
        $this->withToken($token)->getJson('/api/v1/accounting/reports/advances?date=2027-07-31')->assertOk()->assertJsonPath('data.rows.0.4', Money::format(2250));
        $mcp = ApiToken::issue($admin, 'assistant', ['finance:read'], true)['plain'];
        $text = (string) $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'get_report', 'arguments' => ['report' => 'advances', 'date' => '2027-07-31']]])
            ->assertOk()->json('result.content.0.text');
        $this->assertStringContainsString('Sam Stone', $text);
        $this->actingAs($admin)->withSession(['two_factor_passed' => true]);
        $this->get('/admin/accounting/reports?report=advances')->assertOk()->assertSee('Open advances');
    }
}

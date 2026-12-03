<?php

namespace Tests\Feature\Accounting;

use App\Filament\Resources\Advances\Pages\ManageAdvances;
use App\Models\Account;
use App\Models\Advance;
use App\Models\ApiToken;
use App\Models\CostCenter;
use App\Models\JournalEntry;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Advances;
use App\Support\Accounting\Balances;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\FourEyes;
use App\Support\Accounting\Periods;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Advances (R37): the rest comes back in parts, the settlement takes less than the rest, and what does not come back is
 * written off as an expense with a reason. The numbers are those of section 8 of docs/admin/expenses.md.
 */
class AdvancesTest extends TestCase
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
        $person = Person::factory()->create(['first_name' => 'Toni', 'last_name' => 'Teller', 'locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        $this->treasurer = self::loginAddress($person->id, 'toni@example.org');
        $this->sam = Person::factory()->create(['first_name' => 'Sam', 'last_name' => 'Stone', 'locale' => 'en']);
    }

    private function balance(string $key): int
    {
        return app(Balances::class)->account(Account::system($key), now()->addYear());
    }

    private function account(string $name): Account
    {
        return Account::query()->where('name', $name)->firstOrFail();
    }

    /** 300.00 in cash, receipts for food (184.50) and bus tickets (43.00) approved: 72.50 are open. */
    private function advanceWithReceipts(): Advance
    {
        $advance = $this->advances->handOut($this->sam, 30000, Account::system('cash'), '2027-07-01', 'Camp shopping', $this->treasurer);
        foreach ([[18450, 'Food', 'Food'], [4300, 'Bus tickets', 'Travel']] as [$cents, $purpose, $account]) {
            $receipt = $this->claims->submit($this->sam, ['date' => '2027-07-08', 'amount_cents' => $cents, 'purpose' => $purpose, 'advance_id' => $advance->id,
                'cost_center_id' => $this->camp->id, 'account_id' => $this->account($account)->id]);
            $this->claims->approve($receipt, $this->treasurer);
        }
        $this->assertSame(7250, $advance->refresh()->openCents());

        return $advance;
    }

    public function test_the_rest_comes_back_in_parts_and_the_last_part_settles(): void
    {
        $advance = $this->advanceWithReceipts();

        // 20 July: Sam brings 50.00 back. The advance stays open with 22.50.
        $this->advances->giveBack($advance, 5000, Account::system('cash'), '2027-07-20', $this->treasurer);
        $this->assertFalse($advance->refresh()->isSettled());
        $this->assertSame([5000, 2250], [$advance->returned_cents, $advance->openCents()]);
        $this->assertSame(2250, $this->balance('advances'));
        try {
            $this->advances->giveBack($advance, 3000, Account::system('cash'), '2027-07-21');
            $this->fail('more than is open came back');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('at most 22,50', $e->getMessage());
        }

        // 27 July: the remaining 22.50 – settling with them closes the advance.
        $this->advances->settle($advance, 2250, Account::system('cash'), '2027-07-27', $this->treasurer);
        $this->assertTrue($advance->refresh()->isSettled());
        $this->assertSame([7250, 0, 0], [$advance->returned_cents, $advance->written_off_cents, $advance->openCents()]);
        $this->assertSame(['2027-07-20', '2027-07-27'], $advance->returns()->map(fn (JournalEntry $e) => $e->date->toDateString())->all());
        $this->assertSame([5000, 2250], $advance->returns()->map(fn (JournalEntry $e) => $e->totalCents())->all());
        $this->assertSame(0, $this->balance('advances'));
        $this->assertSame(-30000 + 5000 + 2250, $this->balance('cash'));
        $this->assertSame(-22750, app(Balances::class)->results(Period::query()->sole())[$this->camp->id]);

        // A settled advance takes no more returns.
        $this->expectException(AccountingException::class);
        $this->advances->giveBack($advance, 100, Account::system('cash'), '2027-07-28');
    }

    public function test_a_rest_that_does_not_come_back_is_written_off_with_a_reason(): void
    {
        $advance = $this->advanceWithReceipts();
        $this->advances->giveBack($advance, 5000, Account::system('cash'), '2027-07-20', $this->treasurer);

        // Settling with less than the rest needs a write-off, and a write-off needs a reason.
        foreach ([null, ['reason' => '  ']] as $writeOff) {
            try {
                $this->advances->settle($advance, 0, null, '2027-07-27', $this->treasurer, $writeOff);
                $this->fail('settled with 22.50 open');
            } catch (AccountingException $e) {
                $this->assertStringContainsString('22,50', $e->getMessage());
            }
        }
        $this->assertFalse($advance->refresh()->isSettled());

        // The receipt for drinks of 22.50 was lost: written off on "Other expenses" in the cost centre of the receipts.
        $this->advances->settle($advance, 0, null, '2027-07-27', $this->treasurer, ['reason' => 'Receipt for drinks lost']);
        $this->assertTrue($advance->refresh()->isSettled());
        $this->assertSame([5000, 2250, 'Receipt for drinks lost', 0], [$advance->returned_cents, $advance->written_off_cents, $advance->write_off_reason, $advance->openCents()]);
        $entry = JournalEntry::query()->where('kind', 'write_off')->sole();
        $this->assertSame('2027-07-27', $entry->date->toDateString());
        $this->assertSame('Write-off of the advance of Sam Stone: Receipt for drinks lost', $entry->text);
        $expense = $entry->lines->firstWhere('debit_cents', 2250);
        $this->assertSame([$this->account('Other expenses')->id, $this->camp->id], [$expense?->account_id, $expense?->cost_center_id]);
        $this->assertSame($this->sam->id, $entry->lines->firstWhere('credit_cents', 2250)?->person_id);
        $this->assertSame(0, $this->balance('advances'));
        $this->assertSame(-30000 + 5000, $this->balance('cash'));
        $this->assertSame(-25000, app(Balances::class)->results(Period::query()->sole())[$this->camp->id], '184.50 + 43.00 + 22.50');
    }

    public function test_the_whole_rest_written_off_on_a_chosen_account_and_cost_centre(): void
    {
        $advance = $this->advanceWithReceipts();
        // Part of it comes back at the settlement, the rest is written off on Food in the standard cost centre.
        $this->advances->settle($advance, 7000, Account::system('cash'), '2027-07-27', $this->treasurer,
            ['reason' => 'Coins lost', 'account_id' => $this->account('Food')->id, 'cost_center_id' => CostCenter::default()->id]);
        $line = JournalEntry::query()->where('kind', 'write_off')->sole()->lines->firstWhere('debit_cents', 250);
        $this->assertSame([$this->account('Food')->id, CostCenter::default()->id], [$line?->account_id, $line?->cost_center_id]);
        $this->assertSame([7000, 250, 0], [$advance->refresh()->returned_cents, $advance->written_off_cents, $advance->openCents()]);

        // Only expense accounts that a claim may use.
        $other = $this->advanceWithReceipts();
        $this->expectException(AccountingException::class);
        $this->advances->settle($other, 0, null, '2027-07-27', $this->treasurer, ['reason' => 'x', 'account_id' => Account::system('bank')->id]);
    }

    public function test_with_the_four_eyes_principle_a_second_person_writes_off(): void
    {
        $advance = $this->advanceWithReceipts(); // handed out by Toni
        $bo = $this->financeLogin('board', 'Bo');
        $holder = self::loginAddress($this->sam->id, 'sam@example.org');
        $this->sam->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        Settings::set(FourEyes::SETTING, '1');

        // Not the one who handed it out, not the person who has it – even with finance rights.
        foreach ([$this->treasurer, $holder] as $user) {
            try {
                $this->advances->settle($advance, 0, null, '2027-07-27', $user, ['reason' => 'Receipt for drinks lost']);
                $this->fail($user->fullName().' wrote off');
            } catch (AccountingException $e) {
                $this->assertStringContainsString('A second person writes off the rest of this advance', $e->getMessage());
            }
        }
        $this->assertFalse($advance->refresh()->isSettled());
        $this->assertSame(0, JournalEntry::query()->where('kind', 'write_off')->count());
        // A return and a settlement without a write-off need no second person.
        $this->advances->giveBack($advance, 5000, Account::system('cash'), '2027-07-20', $this->treasurer);
        // A second person writes off.
        $this->advances->settle($advance, 0, null, '2027-07-27', $bo, ['reason' => 'Receipt for drinks lost']);
        $this->assertSame(2250, $advance->refresh()->written_off_cents);

        // REST: the owner of the token handed out this advance.
        $admin = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $ada = self::loginAddress($admin->id, 'ada@example.org');
        // PA2: handing out an advance and writing off its rest need approvals:decide in addition to finance:write.
        $plain = ApiToken::issue($ada, 'plain', ['finance:read', 'finance:write'])['plain'];
        $this->withToken($plain)->postJson('/api/v1/advances', ['person' => $this->sam->public_id, 'amount' => 20, 'account' => 'cash', 'date' => '2027-07-25'])->assertForbidden()
            ->assertJsonPath('message', 'Releasing money needs the scope approvals:decide in addition to finance:write: handing out an advance.');
        $token = ApiToken::issue($ada, 'test', ['finance:read', 'finance:write', 'approvals:decide'])['plain'];
        $id = $this->withToken($token)->postJson('/api/v1/advances', ['person' => $this->sam->public_id, 'amount' => 20, 'account' => 'cash', 'date' => '2027-07-25'])->assertCreated()->json('data.id');
        $advanceId = is_int($id) ? $id : 0;
        $this->withToken($plain)->postJson('/api/v1/advances/'.$advanceId.'/settle', ['returned' => 5, 'account' => 'cash', 'date' => '2027-07-27', 'write_off_reason' => 'Lost'])
            ->assertForbidden()->assertJsonPath('message', 'Releasing money needs the scope approvals:decide in addition to finance:write: writing off the rest of an advance.');
        $this->withToken($token)->postJson("/api/v1/advances/{$id}/settle", ['returned' => 5, 'account' => 'cash', 'date' => '2027-07-27', 'write_off_reason' => 'Lost'])
            ->assertStatus(422)->assertJsonPath('message', fn (string $m) => str_contains($m, 'second person'));
        $this->withToken($token)->postJson("/api/v1/advances/{$id}/settle", ['returned' => 20, 'account' => 'cash', 'date' => '2027-07-27'])->assertOk()->assertJsonPath('data.open', 0);

        // Without the principle the one who handed it out may write off.
        Settings::set(FourEyes::SETTING, '0');
        $other = $this->advanceWithReceipts();
        $this->advances->settle($other, 0, null, '2027-07-27', $this->treasurer, ['reason' => 'Lost']);
        $this->assertTrue($other->refresh()->isSettled());
    }

    public function test_a_reference_books_a_return_once(): void
    {
        $advance = $this->advanceWithReceipts();
        foreach ([1, 2] as $try) { // the same return sent twice, e.g. a double click or a repeated request
            $this->advances->giveBack($advance, 5000, Account::system('cash'), '2027-07-20', $this->treasurer, 'Cash book 17');
        }
        $this->assertSame([5000, 2250], [$advance->refresh()->returned_cents, $advance->openCents()]);
        $this->assertSame(['Cash book 17'], $advance->returns()->pluck('receipt')->all());
        try {
            $this->advances->giveBack($advance, 1000, Account::system('cash'), '2027-07-21', $this->treasurer, 'Cash book 17');
            $this->fail('the same reference with another amount');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('“Cash book 17” is used already, for a return of 50,00', $e->getMessage());
        }
        // Without a reference every call is a return of its own.
        $this->advances->giveBack($advance, 1000, Account::system('cash'), '2027-07-21', $this->treasurer);
        $this->assertSame(1250, $advance->refresh()->openCents());

        // REST and MCP: the same reference again books nothing a second time.
        $admin = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $ada = self::loginAddress($admin->id, 'ada@example.org');
        $token = ApiToken::issue($ada, 'test', ['finance:read', 'finance:write'])['plain']; // recording a return needs no approvals:decide (PA2)
        foreach ([1, 2] as $try) {
            $this->withToken($token)->postJson("/api/v1/advances/{$advance->id}/returns", ['amount' => 5, 'account' => 'cash', 'date' => '2027-07-22', 'reference' => 'Cash book 18'])
                ->assertCreated()->assertJsonPath('data.open', 7.5)->assertJsonPath('data.returns.2.reference', 'Cash book 18');
        }
        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($ada, 'assistant', ['finance:read', 'finance:write'], true)['plain'];
        foreach ([1, 2] as $try) {
            $answer = $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
                ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'record_advance_return',
                    'arguments' => ['id' => $advance->id, 'amount' => 2.5, 'account' => 'cash', 'date' => '2027-07-23', 'reference' => 'Cash book 19']]])->assertOk();
            $this->assertFalse((bool) $answer->json('result.isError'), (string) $answer->json('result.content.0.text'));
        }
        $this->assertSame([500, 4], [$advance->refresh()->openCents(), $advance->returns()->count()]);
    }

    private function financeLogin(string $role, string $first): Person
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Lee', 'locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return self::loginAddress($person->id, strtolower($first).'@example.org');
    }

    public function test_returns_and_the_write_off_in_the_admin_interface(): void
    {
        $advance = $this->advanceWithReceipts();
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        Livewire::test(ManageAdvances::class)->assertTableActionVisible('give_back', $advance)
            ->callTableAction('give_back', $advance, ['amount' => '50.00', 'account_id' => Account::system('cash')->id, 'date' => '2027-07-20'])
            ->assertHasNoTableActionErrors();
        $this->assertSame(2250, $advance->refresh()->openCents());

        // Less than the rest without a reason: the form asks for it.
        Livewire::test(ManageAdvances::class)->callTableAction('settle', $advance, ['returned' => '0', 'date' => '2027-07-27'])
            ->assertHasTableActionErrors(['write_off_reason']);
        $this->assertFalse($advance->refresh()->isSettled());
        Livewire::test(ManageAdvances::class)->mountTableAction('settle', $advance)
            ->assertTableActionDataSet(['returned' => '22.50', 'write_off_account_id' => $this->account('Other expenses')->id, 'write_off_cost_center_id' => $this->camp->id])
            ->setTableActionData(['returned' => '0', 'write_off_reason' => 'Receipt for drinks lost', 'date' => '2027-07-27'])
            ->callMountedTableAction()->assertHasNoTableActionErrors();
        $this->assertTrue($advance->refresh()->isSettled());
        $this->assertSame([5000, 2250], [$advance->returned_cents, $advance->written_off_cents]);
        Livewire::test(ManageAdvances::class)->filterTable('settled', true)->assertCanSeeTableRecords([$advance])->assertSee('written off: 22,50 €');

        // The portal shows the person what happened (everybody with an advance has the page).
        $sam = self::loginAddress($this->sam->id, 'sam@example.org');
        $this->actingAs($sam)->get('/portal/expenses')->assertOk()->assertSee('given back 50,00 €')
            ->assertSee('written off 22,50 €: Receipt for drinks lost')->assertSee('settled on');
    }

    public function test_rest_and_mcp_book_returns_and_write_offs(): void
    {
        $advance = $this->advanceWithReceipts();
        $admin = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $ada = self::loginAddress($admin->id, 'ada@example.org');
        $token = ApiToken::issue($ada, 'test', ['finance:read', 'finance:write', 'approvals:decide'])['plain']; // PA2: the write-off below

        $this->withToken($token)->postJson("/api/v1/advances/{$advance->id}/returns", ['amount' => 100, 'account' => 'cash', 'date' => '2027-07-20'])->assertStatus(422);
        $this->withToken($token)->postJson("/api/v1/advances/{$advance->id}/returns", ['amount' => 50, 'account' => 'cash', 'date' => '2027-07-20'])->assertCreated()
            ->assertJsonPath('data.open', 22.5)->assertJsonPath('data.returned', 50)->assertJsonPath('data.returns.0.amount', 50)->assertJsonPath('data.settled_on', null);
        $this->withToken($token)->postJson("/api/v1/advances/{$advance->id}/settle", ['returned' => 0, 'date' => '2027-07-27'])->assertStatus(422)
            ->assertJsonPath('message', fn (string $m) => str_contains($m, '22,50'));
        $this->withToken($token)->postJson("/api/v1/advances/{$advance->id}/settle", ['returned' => 0, 'date' => '2027-07-27', 'write_off_reason' => 'Lost', 'write_off_account' => 'Bank'])
            ->assertStatus(422)->assertJsonValidationErrors('write_off_account');
        $this->withToken($token)->postJson("/api/v1/advances/{$advance->id}/settle", ['returned' => 0, 'date' => '2027-07-27', 'write_off_reason' => 'Receipt for drinks lost',
            'write_off_account' => 'Food', 'write_off_cost_center' => 'Summer camp'])->assertOk()
            ->assertJsonPath('data.written_off', 22.5)->assertJsonPath('data.write_off_reason', 'Receipt for drinks lost')->assertJsonPath('data.open', 0)
            ->assertJsonPath('data.receipts', 227.5)->assertJsonPath('data.settled_on', '2027-07-27');
        $this->assertSame($this->account('Food')->id, JournalEntry::query()->where('kind', 'write_off')->sole()->lines->firstWhere('debit_cents', 2250)?->account_id);
        $this->withToken($token)->getJson('/api/v1/accounting/bookings?kind=write_off')->assertOk()->assertJsonPath('meta.total', 1);

        // The MCP tool books a return as well.
        Settings::set('ai_processing', 'non_confidential');
        $other = $this->advances->handOut($this->sam, 2000, Account::system('cash'), '2027-07-25');
        $mcp = ApiToken::issue($ada, 'assistant', ['finance:read', 'finance:write'], true)['plain'];
        $answer = $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'record_advance_return', 'arguments' => ['id' => $other->id, 'amount' => 15, 'account' => 'cash', 'date' => '2027-07-26']]])
            ->assertOk();
        $this->assertFalse((bool) $answer->json('result.isError'), (string) $answer->json('result.content.0.text'));
        $this->assertSame(500, $other->refresh()->openCents());
    }
}

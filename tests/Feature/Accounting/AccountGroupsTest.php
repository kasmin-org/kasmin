<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Models\AccountGroup;
use App\Models\ApiToken;
use App\Models\Event;
use App\Models\MembershipType;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\AccountingDefaults;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Chart;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Periods;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Package 19: the groups of the chart of accounts, their order, the switch "Use account numbers" and the lock of the type (145B). */
class AccountGroupsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
    }

    public function test_every_account_of_a_new_installation_is_in_its_standard_group(): void
    {
        $this->assertSame(0, Account::query()->whereNull('account_group_id')->count());
        $this->assertSame('Cash and bank', Account::system('bank')->group?->name);
        $this->assertSame('Cash and bank', Account::system('cash')->group?->name);
        $this->assertSame('Current assets', Account::system('receivables')->group?->name);
        $this->assertSame('Fixed assets', Account::system('fixed_assets')->group?->name);
        $this->assertSame('Funds and equity', Account::system('funds')->group?->name);
        $this->assertSame('Events', Account::query()->where('name', 'Food')->firstOrFail()->group?->name);
        $this->assertSame('expense', Account::query()->where('name', 'Food')->firstOrFail()->group->type);
        foreach (Account::query()->with('group')->get() as $account) {
            $this->assertSame($account->type, $account->group?->type, $account->name);
        }
        // The sort numbers follow the chart: types, groups, accounts.
        $order = Chart::groups()->flatMap(fn (AccountGroup $g) => $g->accounts->pluck('id'))->all();
        $this->assertSame($order, Account::query()->orderBy('sort')->pluck('id')->all());
        $this->assertSame(['asset', 'liability', 'equity', 'income', 'expense'], Chart::groups()->pluck('type')->unique()->values()->all());
    }

    public function test_an_update_puts_own_accounts_into_a_group_general_and_keeps_the_order(): void
    {
        // As before package 19: no groups yet, an own account of the user.
        Account::query()->update(['account_group_id' => null]);
        AccountGroup::query()->delete();
        DB::table('accounts')->insert(['name' => 'Rent of the hut', 'type' => 'expense', 'sort' => 5, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        AccountingDefaults::install();
        $own = Account::query()->where('name', 'Rent of the hut')->firstOrFail();
        $this->assertSame('General', $own->group?->name);
        $this->assertSame('expense', $own->group->type);
        $this->assertSame('Cash and bank', Account::system('bank')->group?->name);
        $this->assertSame(0, Account::query()->whereNull('account_group_id')->count());
        // A second run changes nothing.
        $groups = AccountGroup::query()->count();
        AccountingDefaults::install();
        $this->assertSame($groups, AccountGroup::query()->count());
    }

    /**
     * Review of package 19: the migration on an existing German installation – standard names in German, own accounts (one with
     * an account number, one with the name of a suggestion), no groups yet. The accounts of Kasmin go into the German standard
     * groups, own ones into "Allgemein", the order stays, "Use account numbers" is switched on; a second run changes nothing; an
     * installation without numbers keeps the switch off.
     */
    public function test_review_p19_the_migration_on_an_existing_german_installation_and_a_second_run(): void
    {
        Settings::set('default_locale', 'de');
        app()->setLocale('de');
        AccountingDefaults::rename();
        Account::query()->update(['account_group_id' => null]);
        AccountGroup::query()->delete();
        DB::table('system_meta')->where('key', Chart::NUMBERS)->delete();
        DB::table('accounts')->insert(['name' => 'Hüttenmiete', 'number' => '7100', 'type' => 'expense', 'sort' => 5, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('accounts')->insert(['name' => 'Sponsoring', 'type' => 'income', 'sort' => 1000, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $order = Chart::ids(Account::query()->orderBy('sort')->orderBy('id')->pluck('id')->all());
        $migration = require base_path('database/migrations/2028_03_20_000100_create_account_groups.php');
        $this->assertTrue(is_object($migration) && method_exists($migration, 'up'));
        $migration->up();

        $group = fn (string $name): ?string => Account::query()->where('name', $name)->firstOrFail()->group?->name;
        $this->assertSame(['Flüssige Mittel', 'Veranstaltungen', 'Allgemein', 'Allgemein'], [$group('Bank'), $group('Unterkunft'), $group('Hüttenmiete'), $group('Sponsoring')]);
        $this->assertSame(['expense', 'income'], [Account::query()->where('name', 'Hüttenmiete')->firstOrFail()->group?->type, Account::query()->where('name', 'Sponsoring')->firstOrFail()->group?->type]);
        $this->assertSame(0, Account::query()->whereNull('account_group_id')->count());
        $this->assertSame(0, Account::query()->join('account_groups', 'account_groups.id', '=', 'accounts.account_group_id')->whereColumn('account_groups.type', '!=', 'accounts.type')->count());
        $this->assertSame('1', DB::table('system_meta')->where('key', Chart::NUMBERS)->value('value'), 'numbers in use: switched on');
        $this->assertSame(Account::query()->count(), Account::query()->distinct()->count('sort'), 'numbered through the whole chart');
        foreach (AccountGroup::query()->get() as $g) {
            $now = Chart::ids(Account::query()->where('account_group_id', $g->id)->orderBy('sort')->pluck('id')->all());
            $this->assertSame(array_values(array_intersect($order, $now)), $now, 'the order within '.$g->name.' stays');
        }

        // A second run changes nothing.
        $groups = AccountGroup::query()->orderBy('id')->get(['id', 'type', 'name', 'sort'])->toArray();
        $accounts = Account::query()->orderBy('id')->get(['id', 'account_group_id', 'sort'])->toArray();
        $migration->up();
        $this->assertEquals($groups, AccountGroup::query()->orderBy('id')->get(['id', 'type', 'name', 'sort'])->toArray());
        $this->assertEquals($accounts, Account::query()->orderBy('id')->get(['id', 'account_group_id', 'sort'])->toArray());

        // An installation without account numbers keeps the switch off.
        DB::table('system_meta')->where('key', Chart::NUMBERS)->delete();
        Account::query()->update(['number' => null, 'account_group_id' => null]);
        AccountGroup::query()->delete();
        $migration->up();
        $this->assertSame('0', DB::table('system_meta')->where('key', Chart::NUMBERS)->value('value'));
        $this->assertSame(0, Account::query()->whereNull('account_group_id')->count());
    }

    public function test_a_new_account_goes_to_the_end_of_its_group_or_the_first_group_of_its_type(): void
    {
        $events = AccountGroup::query()->where('type', 'expense')->where('system_key', 'events')->firstOrFail();
        $account = Account::query()->create(['name' => 'Bus', 'type' => 'expense', 'account_group_id' => $events->id]);
        $this->assertSame($account->id, $events->accounts()->orderByDesc('sort')->value('id'));
        $other = Account::query()->create(['name' => 'Gifts', 'type' => 'expense']);
        $this->assertSame(AccountGroup::query()->where('type', 'expense')->orderBy('sort')->value('id'), $other->account_group_id);
        // A group of another type is not taken: the account goes into a group of its own type.
        $wrong = Account::query()->create(['name' => 'Savings', 'type' => 'asset', 'account_group_id' => $events->id]);
        $this->assertSame('asset', $wrong->group?->type);
        // A change of the type takes it into a group of the new type.
        $other->update(['type' => 'income']);
        $this->assertSame('income', $other->refresh()->group?->type);
    }

    public function test_sorting_by_drag_and_drop_and_by_steps(): void
    {
        $events = AccountGroup::query()->where('system_key', 'events')->where('type', 'expense')->firstOrFail();
        $admin = AccountGroup::query()->where('system_key', 'administration')->firstOrFail();
        $ids = Chart::ids($events->accounts()->orderBy('sort')->pluck('id')->all());
        $reversed = array_reverse($ids);
        Chart::arrange($events, $reversed);
        $this->assertSame($reversed, $events->accounts()->orderBy('sort')->pluck('id')->all());
        // Into another group of the same type, at the place given.
        $postage = Account::query()->where('name', 'Postage')->firstOrFail();
        Chart::arrange($events, [$postage->id, ...$reversed]);
        $this->assertSame($events->id, $postage->refresh()->account_group_id);
        $this->assertSame($postage->id, $events->accounts()->orderBy('sort')->value('id'));
        $this->assertNotContains($postage->id, $admin->accounts()->pluck('id')->all());
        // Never into a group of another type.
        try {
            Chart::arrange($events, [Account::system('bank')->id]);
            $this->fail('a bank account went into a group of expenses');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('a group holds only accounts of its type', $e->getMessage());
        }
        $this->assertSame('asset', Account::system('bank')->group?->type);
        // One step up at the top of a group: into the group before, at its end.
        $first = Account::query()->whereKey($events->accounts()->orderBy('sort')->value('id'))->firstOrFail();
        $administration = AccountGroup::query()->where('system_key', 'administration')->firstOrFail();
        Chart::moveGroup($administration, -1);
        $this->assertSame([$administration->id, $events->id], AccountGroup::query()->where('type', 'expense')->whereIn('id', [$events->id, $administration->id])->orderBy('sort')->pluck('id')->all());
        Chart::moveAccount($first, -1);
        $this->assertSame($administration->id, $first->refresh()->account_group_id);
        $this->assertSame($first->id, $administration->accounts()->orderByDesc('sort')->value('id'));
        Chart::moveAccount($first, 1);
        $this->assertSame($events->id, $first->refresh()->account_group_id);
        // The sort numbers still follow the chart.
        $order = Chart::groups()->flatMap(fn (AccountGroup $g) => $g->accounts->pluck('id'))->all();
        $this->assertSame($order, Account::query()->orderBy('sort')->pluck('id')->all());
    }

    public function test_a_group_is_deleted_only_when_empty_and_not_the_last_of_its_type(): void
    {
        $equity = AccountGroup::query()->where('type', 'equity')->sole();
        $this->assertStringContainsString('still holds an account', (string) Chart::whyGroupStays($equity));
        $empty = AccountGroup::query()->create(['type' => 'equity', 'name' => 'Reserves']);
        $this->assertNull(Chart::whyGroupStays($empty));
        $empty->delete();
        Account::system('funds')->update(['account_group_id' => null]); // as a broken state: back into the first group
        $this->assertSame($equity->id, Account::system('funds')->account_group_id);
        $lonely = AccountGroup::query()->create(['type' => 'equity', 'name' => 'Lonely']);
        $this->assertNull(Chart::whyGroupStays($lonely));
        Chart::arrange($lonely, [Account::system('funds')->id]);
        $this->assertNull(Chart::whyGroupStays($equity));
        $equity->delete();
        // The last group of a type stays, even when it is empty (here only by a change in the database).
        DB::table('accounts')->where('account_group_id', $lonely->id)->update(['account_group_id' => null]);
        $this->assertSame('Every type keeps at least one group.', Chart::whyGroupStays($lonely));
    }

    public function test_numbers_are_shown_only_while_the_switch_is_on(): void
    {
        $bank = Account::system('bank');
        $bank->update(['number' => '2800']);
        $this->assertFalse(Chart::numbers());
        $this->assertSame('Bank', $bank->refresh()->label());
        Chart::setNumbers(true, 'test');
        $this->assertSame('2800 Bank', $bank->label());
        $this->assertDatabaseHas('audit_events', ['action' => 'accounting.numbers_changed']);
        Settings::set(Chart::NUMBERS, '0');
        $this->assertSame('Bank', $bank->label());
        $this->assertSame('2800', $bank->refresh()->number, 'the number is kept');
    }

    public function test_145b_the_type_stays_while_a_membership_type_or_an_instalment_uses_the_account(): void
    {
        $account = Account::query()->create(['name' => 'Fees of the youth group', 'type' => 'income']);
        $this->assertNull(Chart::whyTypeLocked($account));
        $type = MembershipType::query()->create(['name' => 'Youth', 'revenue_account_id' => $account->id]);
        $this->assertStringContainsString('membership types book their fees on this account (Youth)', (string) Chart::whyTypeLocked($account));
        $type->update(['revenue_account_id' => MembershipType::defaultRevenueAccountId()]);
        $this->assertNull(Chart::whyTypeLocked($account));
        $event = Event::query()->create(['title' => 'Summer camp', 'starts_at' => '2027-07-01 10:00', 'ends_at' => '2027-07-10 10:00']);
        $event->installments()->create(['key' => 'deposit', 'kind' => 'fixed', 'amount_cents' => 5000, 'label' => 'Deposit', 'revenue_account_id' => $account->id]);
        $this->assertStringContainsString('instalments of events book on this account (Summer camp)', (string) Chart::whyTypeLocked($account));
        $this->assertSame('The type of system accounts and of accounts with bookings cannot change.', Chart::whyTypeLocked(Account::system('bank')));
    }

    /**
     * Review of package 19 (145B): an own bank account without bookings keeps its type while a line of a bank statement not matched
     * yet names it – turned into an expense account, matching the line would book the bank side on an expense account.
     */
    public function test_review_p19_145b_the_type_stays_while_a_bank_statement_line_names_the_account(): void
    {
        $account = Account::query()->create(['name' => 'Second bank', 'type' => 'asset', 'money' => 'bank']);
        $this->assertNull(Chart::whyTypeLocked($account));
        DB::table('outgoing_payments')->insert(['account_id' => $account->id, 'booked_on' => '2027-03-01', 'amount_cents' => 2500, 'hash' => str_repeat('a', 64),
            'status' => 'unmatched', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('The type cannot change while an outgoing line of a bank statement names this account.', Chart::whyTypeLocked($account));
        $person = Person::factory()->create(['locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $token = ApiToken::issue(self::loginAddress($person->id, 'admin@example.org'), 'write', ['finance:read', 'finance:write'])['plain'];
        $this->withToken($token)->patchJson('/api/v1/accounting/accounts/'.$account->id, ['type' => 'expense'])->assertUnprocessable()
            ->assertJsonPath('errors.type.0', 'The type cannot change while an outgoing line of a bank statement names this account.');
        $this->assertSame('asset', $account->refresh()->type);
    }

    public function test_rest_and_mcp_read_create_change_and_delete_groups(): void
    {
        $person = Person::factory()->create(['locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $person = self::loginAddress($person->id, 'admin@example.org');
        $token = ApiToken::issue($person, 'test', ['finance:read', 'finance:write'])['plain'];
        $read = ApiToken::issue($person, 'read', ['finance:read'])['plain'];
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        app(Journal::class)->post(['date' => '2027-03-01', 'text' => 'Shop'], [['account' => Account::query()->where('name', 'Food')->firstOrFail(), 'debit' => 4250], ['account' => 'cash', 'credit' => 4250]]);

        $list = $this->withToken($read)->getJson('/api/v1/accounting/account-groups?type=expense&period=2027')->assertOk();
        $this->assertSame('Events', $list->json('data.0.name'));
        $this->assertSame([42.5, 'Food'], [$list->json('data.0.total'), $list->json('data.0.accounts.1.name')]);
        $this->assertSame(42.5, $list->json('data.0.accounts.1.balance'));
        $this->withToken($read)->postJson('/api/v1/accounting/account-groups', ['type' => 'expense', 'name' => 'Projects'])->assertForbidden();

        $created = Chart::int($this->withToken($token)->postJson('/api/v1/accounting/account-groups', ['type' => 'expense', 'name' => 'Projects'])->assertCreated()->json('data.id'));
        $this->withToken($token)->postJson('/api/v1/accounting/account-groups', ['type' => 'expense', 'name' => 'Projects'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->withToken($token)->postJson('/api/v1/accounting/account-groups', ['type' => 'income', 'name' => 'Projects'])->assertCreated(); // another type: fine
        // An account into the group by its id; by the name only with the type (two groups of that name).
        $this->withToken($token)->postJson('/api/v1/accounting/accounts', ['name' => 'Bus', 'group' => $created])->assertCreated()
            ->assertJsonPath('data.type', 'expense')->assertJsonPath('data.group.name', 'Projects');
        $this->withToken($token)->postJson('/api/v1/accounting/accounts', ['name' => 'Ferry', 'group' => 'Projects'])->assertUnprocessable()->assertJsonValidationErrors('group');
        $this->withToken($token)->postJson('/api/v1/accounting/accounts', ['name' => 'Ferry', 'group' => 'Projects', 'type' => 'expense'])->assertCreated()->assertJsonPath('data.group.id', $created);
        $this->withToken($token)->postJson('/api/v1/accounting/accounts', ['name' => 'Train', 'group' => $created, 'type' => 'asset'])->assertUnprocessable()->assertJsonValidationErrors('group');
        // The order of the accounts, an account of another group moving in, never one of another type.
        $food = Account::query()->where('name', 'Food')->firstOrFail();
        $this->withToken($token)->patchJson('/api/v1/accounting/account-groups/'.$created, ['name' => 'Youth projects', 'sort' => 1, 'accounts' => ['Ferry', 'Bus', $food->id]])->assertOk()
            ->assertJsonPath('data.name', 'Youth projects')->assertJsonPath('data.accounts.0.name', 'Ferry')->assertJsonPath('data.accounts.2.name', 'Food');
        $this->assertSame($created, AccountGroup::query()->where('type', 'expense')->orderBy('sort')->value('id'), 'first of its type');
        $this->withToken($token)->patchJson('/api/v1/accounting/account-groups/'.$created, ['accounts' => ['Bank']])->assertUnprocessable()->assertJsonValidationErrors('accounts');
        $this->withToken($token)->patchJson('/api/v1/accounting/account-groups/'.$created, ['type' => 'income'])->assertUnprocessable();
        $this->withToken($token)->deleteJson('/api/v1/accounting/account-groups/'.$created)->assertUnprocessable();
        $empty = Chart::int($this->withToken($token)->postJson('/api/v1/accounting/account-groups', ['type' => 'asset', 'name' => 'Spare'])->json('data.id'));
        $this->withToken($token)->deleteJson('/api/v1/accounting/account-groups/'.$empty)->assertOk();
        // The account shows its group; the type of the account follows a new group.
        $this->withToken($token)->patchJson('/api/v1/accounting/accounts/Bus', ['group' => AccountGroup::query()->where('system_key', 'current_assets')->value('id')])->assertOk()
            ->assertJsonPath('data.type', 'asset')->assertJsonPath('data.group.name', 'Current assets');

        // "Use account numbers" also with finance:write, in the audit log.
        $this->withToken($token)->patchJson('/api/v1/settings', ['use_account_numbers' => true])->assertOk()->assertJsonPath('data.use_account_numbers', '1');
        $this->assertTrue(Chart::numbers());

        // MCP passes through: the same answer as REST.
        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($person, 'assistant', ['finance:read', 'finance:write'], true)['plain'];
        $text = $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'list_account_groups', 'arguments' => ['type' => 'equity']]])->assertOk()->json('result.content.0.text');
        $answer = json_decode(is_string($text) ? $text : '', true);
        $this->assertSame($this->withToken($read)->getJson('/api/v1/accounting/account-groups?type=equity')->json('data'), is_array($answer) ? $answer['data'] ?? null : null);
    }
}

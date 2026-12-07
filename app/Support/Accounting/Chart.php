<?php

namespace App\Support\Accounting;

use App\Models\Account;
use App\Models\AccountGroup;
use App\Models\Event;
use App\Models\MembershipType;
use App\Support\Audit\Audit;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The order of the chart of accounts (package 19): the five types in a fixed order, under each its groups, in each group its
 * accounts. The order is kept in the sort numbers of the groups and the accounts: after every change the accounts are numbered
 * again through the whole chart (10, 20, 30 …), so every list that sorts accounts by their sort number (reports, choices of an
 * account, exports) follows the chart. Moving an account into another group keeps its type: groups of another type are refused.
 * Also the switch "Use account numbers" and why the type of an account cannot change (145B).
 */
final class Chart
{
    /** The setting of "Use account numbers" (package 19): off, the numbers are kept but not shown. */
    public const string NUMBERS = 'use_account_numbers';

    /** The types in the order of the chart: the balance sheet first, then the income statement. */
    public const array TYPES = ['asset', 'liability', 'equity', 'income', 'expense'];

    /** While > 0, saving an account does not number the chart again (arrange() does it once at its end). */
    private static int $holding = 0;

    public static function holding(): bool
    {
        return self::$holding > 0;
    }

    public static function numbers(): bool
    {
        return Settings::bool(self::NUMBERS);
    }

    /** Switches "Use account numbers", with the old and the new value in the audit log. */
    public static function setNumbers(bool $on, string $section): void
    {
        $before = self::numbers();
        Settings::set(self::NUMBERS, $on ? '1' : '0');
        if ($before !== $on) {
            Audit::record('accounting.numbers_changed', null, [self::NUMBERS => ['old' => $before, 'new' => $on]], ['section' => $section]);
        }
    }

    /**
     * The groups of a type (or of all types) in the order of the chart, with their accounts in order.
     *
     * @return Collection<int, AccountGroup>
     */
    public static function groups(?string $type = null): Collection
    {
        $groups = AccountGroup::query()->when($type !== null, fn ($query) => $query->where('type', $type))
            ->with(['accounts' => fn ($query) => $query->orderBy('sort')->orderBy('id')])->orderBy('sort')->orderBy('id')->get();

        return $groups->sortBy(fn (AccountGroup $g) => [array_search($g->type, self::TYPES, true), $g->sort, $g->id])->values();
    }

    /**
     * Numbers the groups (per type) and the accounts (through the whole chart) again in steps of 10, in the order they have
     * now. One update per table, only for the rows whose number changes.
     */
    public static function renumber(): void
    {
        if (! AccountGroup::ready()) {
            return;
        }
        $groups = AccountGroup::query()->get(['id', 'type', 'sort'])
            ->sortBy(fn (AccountGroup $g) => [array_search($g->type, self::TYPES, true), $g->sort, $g->id])->values();
        $groupSort = [];
        $position = [];
        foreach ($groups->groupBy('type') as $list) {
            foreach ($list->values() as $i => $group) {
                $groupSort[$group->id] = ($i + 1) * 10;
            }
        }
        foreach ($groups as $i => $group) {
            $position[$group->id] = $i;
        }
        self::update('account_groups', $groups->mapWithKeys(fn (AccountGroup $g) => [$g->id => [$g->sort, $groupSort[$g->id]]])->all());
        $accounts = Account::query()->get(['id', 'type', 'account_group_id', 'sort'])
            ->sortBy(fn (Account $a) => [array_search($a->type, self::TYPES, true), $position[$a->account_group_id] ?? PHP_INT_MAX, $a->sort, $a->id])->values();
        self::update('accounts', $accounts->mapWithKeys(fn (Account $a, int $i) => [$a->id => [$a->sort, ($i + 1) * 10]])->all());
    }

    /**
     * Puts the accounts into the group in the order given (drag and drop): accounts of another type are refused, accounts of the
     * group that are not named keep their place after the named ones.
     *
     * @param  list<int>  $accountIds
     */
    public static function arrange(AccountGroup $group, array $accountIds): void
    {
        self::$holding++;
        try {
            DB::transaction(function () use ($group, $accountIds) {
                self::place($group, $accountIds);
                self::renumber();
            });
        } finally {
            self::$holding--;
        }
    }

    /** @param  list<int>  $accountIds */
    private static function place(AccountGroup $group, array $accountIds): void
    {
        $accounts = Account::query()->whereIn('id', $accountIds)->lockForUpdate()->get()->keyBy('id');
        foreach ($accounts as $account) {
            if ($account->type !== $group->type) {
                throw new AccountingException((string) __('chart.errors.group_type', ['account' => $account->name, 'group' => $group->name]));
            }
        }
        $order = 0;
        foreach ($accountIds as $id) {
            $account = $accounts->get($id);
            if ($account === null) {
                continue;
            }
            $order += 10;
            if ($account->account_group_id !== $group->id) {
                $account->update(['account_group_id' => $group->id, 'sort' => $order]); // a move into another group is in the audit log
            } else {
                Account::query()->whereKey($id)->update(['sort' => $order]);
            }
        }
        $rest = Account::query()->where('account_group_id', $group->id)->whereNotIn('id', $accountIds)->orderBy('sort')->orderBy('id')->pluck('id');
        foreach ($rest as $id) {
            $order += 10;
            Account::query()->whereKey($id)->update(['sort' => $order]);
        }
    }

    /**
     * Puts the groups of a type in the order given (drag and drop); groups of other types are left out.
     *
     * @param  list<int>  $groupIds
     */
    public static function arrangeGroups(string $type, array $groupIds): void
    {
        DB::transaction(function () use ($type, $groupIds) {
            $order = 0;
            $named = AccountGroup::query()->where('type', $type)->whereIn('id', $groupIds)->pluck('id')->all();
            foreach ($groupIds as $id) {
                if (in_array($id, $named, true)) {
                    $order += 10;
                    AccountGroup::query()->whereKey($id)->update(['sort' => $order]);
                }
            }
            foreach (AccountGroup::query()->where('type', $type)->whereNotIn('id', $named)->orderBy('sort')->orderBy('id')->pluck('id') as $id) {
                $order += 10;
                AccountGroup::query()->whereKey($id)->update(['sort' => $order]);
            }
            self::renumber();
        });
    }

    /**
     * One step up (-1) or down (+1), the way without a mouse: inside the group, and at its first or last place into the group
     * before or after (of the same type) – at its end or its start.
     */
    public static function moveAccount(Account $account, int $direction): void
    {
        $groups = self::groups($account->type)->values()->all();
        $index = null;
        foreach ($groups as $i => $g) {
            if ($g->id === $account->account_group_id) {
                $index = $i;
            }
        }
        if ($index === null) {
            return;
        }
        $group = $groups[$index];
        $ids = self::ids($group->accounts->pluck('id')->all());
        $at = array_search($account->id, $ids, true);
        $to = $at === false ? -1 : $at + ($direction < 0 ? -1 : 1);
        if ($at !== false && $to >= 0 && $to < count($ids)) {
            [$ids[$at], $ids[$to]] = [$ids[$to], $ids[$at]];
            self::arrange($group, array_values($ids));

            return;
        }
        $next = $groups[$index + ($direction < 0 ? -1 : 1)] ?? null;
        if ($next === null) {
            return; // first or last of its type
        }
        $target = self::ids($next->accounts->pluck('id')->all());
        self::arrange($next, $direction < 0 ? [...$target, $account->id] : [$account->id, ...$target]);
    }

    /** One step up (-1) or down (+1) among the groups of its type. */
    public static function moveGroup(AccountGroup $group, int $direction): void
    {
        $ids = self::ids(AccountGroup::query()->where('type', $group->type)->orderBy('sort')->orderBy('id')->pluck('id')->all());
        $at = array_search($group->id, $ids, true);
        $to = $at === false ? -1 : $at + ($direction < 0 ? -1 : 1);
        if ($at === false || $to < 0 || $to >= count($ids)) {
            return;
        }
        [$ids[$at], $ids[$to]] = [$ids[$to], $ids[$at]];
        self::arrangeGroups($group->type, array_values($ids));
    }

    /**
     * Ids as a list of integers.
     *
     * @param  array<mixed>  $values
     * @return list<int>
     */
    public static function ids(array $values): array
    {
        return array_values(array_map(fn (mixed $v): int => is_numeric($v) ? (int) $v : 0, $values));
    }

    /** A number read from the database (a sum, a maximum), 0 for null. */
    public static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /** Why the group cannot be deleted, or null: it has accounts, or it is the last group of its type. */
    public static function whyGroupStays(AccountGroup $group): ?string
    {
        $accounts = $group->accounts()->count();
        if ($accounts > 0) {
            return trans_choice('chart.errors.group_has_accounts', $accounts, ['count' => $accounts]);
        }
        if (AccountGroup::query()->where('type', $group->type)->count() <= 1) {
            return (string) __('chart.errors.last_group');
        }

        return null;
    }

    /**
     * 145B and the rules before: why the type of the account cannot change, or null. System accounts and accounts with bookings
     * keep their type; so does an account that a membership type, an instalment of an event, a flat rate, a budget or a document
     * not booked yet names – they would book on an account of the wrong type.
     */
    public static function whyTypeLocked(Account $account): ?string
    {
        if ($account->system_key !== null || $account->lines()->exists()) {
            return (string) __('accounting.type_locked');
        }
        $types = MembershipType::query()->where('revenue_account_id', $account->id)->orderBy('name')->pluck('name');
        if ($types->isNotEmpty()) {
            return (string) __('chart.errors.type_used_by_membership', ['names' => $types->implode(', ')]);
        }
        $events = Event::query()->whereIn('id', DB::table('event_installments')->where('revenue_account_id', $account->id)->select('event_id'))->orderBy('id')->limit(5)->get();
        if ($events->isNotEmpty()) {
            return (string) __('chart.errors.type_used_by_installment', ['names' => $events->map(fn (Event $e) => $e->title)->implode(', ')]);
        }
        // Review of package 19: also the bank or cash account of a line of a bank statement not matched yet, of a SEPA file, an
        // advance, a payment of a supplier invoice and the account an expense claim is paid from – a bank account turned into an
        // expense account would book them on the wrong side.
        $uses = [
            'event_flat_rates' => ['account_id'], 'budgets' => ['account_id'], 'invoice_lines' => ['revenue_account_id'], 'expense_claims' => ['account_id', 'paid_from_account_id'],
            'supplier_invoices' => ['account_id'], 'fixed_assets' => ['account_id', 'depreciation_account_id', 'disposal_account_id'],
            'outgoing_payments' => ['account_id'], 'transfer_batches' => ['account_id'], 'advances' => ['account_id'], 'supplier_payments' => ['account_id'],
        ];
        foreach ($uses as $table => $columns) {
            $query = DB::table($table)->where(function (Builder $query) use ($columns, $account) {
                foreach ($columns as $column) {
                    $query->orWhere($column, $account->id);
                }
            });
            if ($query->exists()) {
                return (string) __('chart.errors.type_used', ['what' => __('chart.uses.'.$table)]);
            }
        }

        return null;
    }

    /**
     * Updates the sort numbers that change: id => [old, new].
     *
     * @param  array<int, array{0: int, 1: int}>  $sorts
     */
    private static function update(string $table, array $sorts): void
    {
        foreach (array_filter($sorts, fn (array $s) => $s[0] !== $s[1]) as $id => [, $new]) {
            DB::table($table)->where('id', $id)->update(['sort' => $new]);
        }
    }
}

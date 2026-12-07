<?php

namespace App\Support\Accounting;

use App\Models\Account;
use App\Models\AccountGroup;
use App\Models\CostCenter;
use App\Models\Fund;
use App\Support\Settings;

/**
 * The standard chart of accounts, the cost centre "General" and the "General fund" (E1). Every installation gets them;
 * the names are in the language of the installation and can be changed. System accounts (receivables, open expenses,
 * unclear payments, funds, allocations …) are known to the code by an internal key that is never shown.
 */
class AccountingDefaults
{
    /** key => [type, money, system] in the order of the chart */
    public const ACCOUNTS = [
        'bank' => ['asset', 'bank', true], 'cash' => ['asset', 'cash', true], 'receivables' => ['asset', null, true], 'advances' => ['asset', null, true],
        'other_receivables' => ['asset', null, true], // BH5: money others owe back that is no invoice (e.g. paid twice to a supplier)
        'fixed_assets' => ['asset', null, true], 'prepaid_expenses' => ['asset', null, true],
        'open_expenses' => ['liability', null, true], 'credits' => ['liability', null, true], 'suspense' => ['liability', null, true], 'supplier_payables' => ['liability', null, true],
        'deferred_income' => ['liability', null, true],
        'payables' => ['liability', null, false],
        'funds' => ['equity', null, true],
        'membership_fees' => ['income', null, true], 'event_income' => ['income', null, true], 'donations' => ['income', null, true],
        'reminder_fees' => ['income', null, true], 'cancellation_fees' => ['income', null, true], 'interest' => ['income', null, false],
        'other_income' => ['income', null, true], 'asset_sales' => ['income', null, true], 'discounts' => ['income', null, true],
        'accommodation' => ['expense', null, false], 'food' => ['expense', null, false], 'travel' => ['expense', null, false],
        'material' => ['expense', null, false], 'activities' => ['expense', null, false], 'team' => ['expense', null, false],
        'advertising' => ['expense', null, false], 'insurance' => ['expense', null, false], 'software' => ['expense', null, false],
        'postage' => ['expense', null, false], 'bank_fees' => ['expense', null, false], 'other_expenses' => ['expense', null, false],
        'depreciation' => ['expense', null, true], 'asset_disposals' => ['expense', null, true], 'allocations' => ['expense', null, true],
    ];

    /**
     * The standard groups of the chart (package 19): key => [type, accounts of Kasmin in it], in the order of the chart. Own
     * accounts that are in none of them go into a group "General" of their type.
     */
    public const GROUPS = [
        'money' => ['asset', ['bank', 'cash']],
        'current_assets' => ['asset', ['receivables', 'advances', 'other_receivables', 'prepaid_expenses']],
        'fixed_assets' => ['asset', ['fixed_assets']],
        'current_liabilities' => ['liability', ['supplier_payables', 'payables', 'open_expenses', 'credits']],
        'clearing' => ['liability', ['deferred_income', 'suspense']],
        'equity' => ['equity', ['funds']],
        'members' => ['income', ['membership_fees', 'donations']],
        'event_income' => ['income', ['event_income', 'cancellation_fees', 'discounts']],
        'other_income' => ['income', ['reminder_fees', 'interest', 'other_income', 'asset_sales']],
        'events' => ['expense', ['accommodation', 'food', 'travel', 'material', 'activities', 'team']],
        'administration' => ['expense', ['advertising', 'insurance', 'software', 'postage', 'bank_fees', 'other_expenses']],
        'depreciation' => ['expense', ['depreciation', 'asset_disposals', 'allocations']],
    ];

    /**
     * Creates what is missing; names in the language of the installation. Safe to call again. In an existing chart a system
     * account that is missing is first looked for among the own accounts: one with its standard name (in either language)
     * and its type becomes the system account (e.g. an own "Prepaid expenses" before 0.33), so no second one is made.
     */
    public static function install(): void
    {
        $previous = app()->getLocale();
        $locale = Settings::get('default_locale');
        if (in_array($locale, ['de', 'en'], true)) {
            app()->setLocale($locale);
        }
        try {
            $fund = Fund::query()->where('is_default', true)->first()
                ?? Fund::query()->create(['name' => self::free(Fund::class, __('accounting.defaults.fund')), 'is_default' => true]);
            if (! CostCenter::query()->where('is_default', true)->exists()) {
                CostCenter::query()->create(['name' => self::free(CostCenter::class, __('accounting.defaults.cost_center')), 'is_default' => true, 'carries' => true, 'fund_id' => $fund->id]);
            }
            // A new chart gets all suggestions; an existing one only the system accounts it misses.
            $fresh = ! Account::query()->exists();
            // Package 19: the groups first, so that every new account goes into its standard group.
            $groups = AccountGroup::ready() ? self::standardGroups() : [];
            $keyOf = self::groupKeys();
            $sort = 0;
            foreach (self::ACCOUNTS as $key => [$type, $money, $system]) {
                $sort += 10;
                if (Account::query()->where('system_key', $key)->exists() || (! $system && ! $fresh) || ($system && ! $fresh && self::adopt($key, $type))) {
                    continue;
                }
                Account::query()->create(['name' => self::free(Account::class, __('accounting.defaults.accounts.'.$key)), 'type' => $type, 'money' => $money, 'system_key' => $system ? $key : null, 'sort' => $sort]
                    + ($groups !== [] ? ['account_group_id' => ($groups[$keyOf[$key] ?? ''] ?? null)?->id] : []));
            }
            if (AccountGroup::ready()) {
                self::groups();
            }
        } finally {
            app()->setLocale($previous);
        }
    }

    /**
     * Package 19: the groups of the chart. A type without any group gets the standard groups; every account without a group goes
     * into the standard group of its key (a system account, or an account of Kasmin by its standard name in either language),
     * else into a group "General" of its type (an own account of an existing installation). Safe to call again: a type that
     * has groups gets no new standard ones (a deleted one stays deleted).
     */
    public static function groups(): void
    {
        $standard = self::standardGroups();
        $keyOf = self::groupKeys();
        $names = [];
        foreach (array_keys(self::ACCOUNTS) as $key) {
            foreach (['de', 'en'] as $locale) {
                $names[mb_strtolower(trans('accounting.defaults.accounts.'.$key, [], $locale))] ??= $key;
            }
        }
        foreach (Account::query()->whereNull('account_group_id')->orderBy('sort')->orderBy('id')->get() as $account) {
            $key = $account->system_key ?? $names[mb_strtolower($account->name)] ?? null;
            $group = $key !== null && isset($keyOf[$key]) ? ($standard[$keyOf[$key]] ?? null) : null;
            if ($group === null || $group->type !== $account->type) {
                $group = AccountGroup::query()->where('type', $account->type)->where('system_key', 'general')->first()
                    ?? AccountGroup::query()->create(['type' => $account->type, 'name' => self::freeGroupName($account->type, self::groupName('general')),
                        'sort' => Chart::int(AccountGroup::query()->where('type', $account->type)->max('sort')) + 10, 'system_key' => 'general']);
            }
            // Without the hooks of the model: the order of the accounts stays as it was, numbered once at the end.
            Account::query()->whereKey($account->id)->update(['account_group_id' => $group->id]);
        }
        Chart::renumber();
    }

    /** @return array<string, string> account key => key of its standard group */
    private static function groupKeys(): array
    {
        $keyOf = [];
        foreach (self::GROUPS as $group => [, $keys]) {
            foreach ($keys as $key) {
                $keyOf[$key] = $group;
            }
        }

        return $keyOf;
    }

    /**
     * The standard groups there are: a type without any group gets all of its standard groups.
     *
     * @return array<string, AccountGroup>
     */
    private static function standardGroups(): array
    {
        $standard = [];
        foreach (Chart::TYPES as $type) {
            $fresh = ! AccountGroup::query()->where('type', $type)->exists();
            $sort = 0;
            foreach (self::GROUPS as $key => [$groupType]) {
                if ($groupType !== $type) {
                    continue;
                }
                $sort += 10;
                $group = AccountGroup::query()->where('type', $type)->where('system_key', $key)->first();
                if ($group === null && $fresh) {
                    $group = AccountGroup::query()->create(['type' => $type, 'name' => self::freeGroupName($type, self::groupName($key)), 'sort' => $sort, 'system_key' => $key]);
                }
                if ($group !== null) {
                    $standard[$key] = $group;
                }
            }
        }

        return $standard;
    }

    /** The standard name of a group in the language shown (install() sets the language of the installation). */
    public static function groupName(string $key): string
    {
        return (string) __('chart.groups.'.$key);
    }

    /** A name of a group that is not taken yet in its type (names are unique per type). */
    public static function freeGroupName(string $type, string $name): string
    {
        $candidate = $name;
        for ($n = 2; AccountGroup::query()->where('type', $type)->where('name', $candidate)->exists(); $n++) {
            $candidate = $name.' '.$n;
        }

        return $candidate;
    }

    /** An own account with the standard name (in either language) and the type becomes the system account; false if none. */
    private static function adopt(string $key, string $type): bool
    {
        $names = [trans('accounting.defaults.accounts.'.$key, [], 'de'), trans('accounting.defaults.accounts.'.$key, [], 'en')];
        $id = Account::query()->whereNull('system_key')->where('type', $type)->whereNull('money')->whereIn('name', $names)->orderBy('id')->value('id');
        if ($id === null) {
            return false;
        }
        Account::query()->whereKey($id)->update(['system_key' => $key, 'updated_at' => now()]);

        return true;
    }

    /** While only the standard records exist, their names follow the language chosen at the installation. */
    public static function rename(): void
    {
        foreach (self::ACCOUNTS as $key => $definition) {
            foreach (['de', 'en'] as $from) {
                $old = trans('accounting.defaults.accounts.'.$key, [], $from);
                Account::query()->where('name', $old)->where('id', '>', 0)->update(['name' => __('accounting.defaults.accounts.'.$key)]);
            }
        }
        if (AccountGroup::ready()) {
            foreach ([...array_keys(self::GROUPS), 'general'] as $key) {
                foreach (['de', 'en'] as $from) {
                    AccountGroup::query()->where('system_key', $key)->where('name', trans('chart.groups.'.$key, [], $from))->update(['name' => self::groupName($key)]);
                }
            }
        }
        foreach ([[Fund::class, 'fund'], [CostCenter::class, 'cost_center']] as [$class, $text]) {
            foreach (['de', 'en'] as $from) {
                $class::query()->where('name', trans('accounting.defaults.'.$text, [], $from))->update(['name' => __('accounting.defaults.'.$text)]);
            }
        }
    }

    /** A name that is not taken yet (names are unique). */
    private static function free(string $class, string $name): string
    {
        $candidate = $name;
        for ($n = 2; $class::query()->where('name', $candidate)->exists(); $n++) {
            $candidate = $name.' '.$n;
        }

        return $candidate;
    }
}

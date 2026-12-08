<?php

namespace App\Filament\Resources\Accounts;

use App\Filament\Resources\Accounts\Pages\ChartOfAccounts;
use App\Filament\Resources\Accounts\Pages\EditChartOfAccounts;
use App\Filament\Support\AreaAccess;
use App\Filament\Support\Areas;
use App\Filament\Support\InArea;
use App\Models\Account;
use App\Models\AccountGroup;
use App\Models\CostCenter;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Chart;
use App\Support\Auth\Permissions;
use BackedEnum;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Chart of accounts (E1): what is booked. Package 19: an overview with the balances of a period, grouped (ChartOfAccounts), and
 * a view to edit it – groups and accounts sorted by drag and drop or by steps, switched on and off, created and changed
 * (EditChartOfAccounts). System accounts (receivables, open expenses, funds …) keep their type.
 */
class AccountResource extends Resource
{
    use AreaAccess;
    use InArea;

    protected static ?string $model = Account::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    public static function area(): string
    {
        return 'finance';
    }

    public static function getModelLabel(): string
    {
        return __('accounting.account');
    }

    public static function getPluralModelLabel(): string
    {
        return __('accounting.chart');
    }

    public static function canDelete(Model $record): bool
    {
        // Never parent::canDelete() (see AreaAccess): only roles that may edit the accounting delete.
        return Permissions::current(static::area(), 'edit') && ! Areas::withoutAccounting(static::class)
            && $record instanceof Account && $record->system_key === null && ! $record->lines()->exists();
    }

    /**
     * The fields of an account in the editing view. The type comes from the group: an account whose type cannot change (145B,
     * Chart::whyTypeLocked) is offered only the groups of its type.
     *
     * @return list<Field>
     */
    public static function fields(?Account $record): array
    {
        $locked = $record !== null ? Chart::whyTypeLocked($record) : null;
        $lockedType = $locked !== null ? $record->type : null; // only the groups of its type while it cannot change
        $typeOf = function (mixed $group): ?string {
            $type = is_numeric($group) ? AccountGroup::query()->whereKey((int) $group)->value('type') : null;

            return is_string($type) ? $type : null;
        };

        return [
            TextInput::make('name')->label(__('admin.form.name'))->required()->maxLength(120)
                ->rule(Rule::unique('accounts', 'name')->ignore($record?->id)),
            TextInput::make('number')->label(__('accounting.number'))->maxLength(20)->visible(fn () => Chart::numbers()),
            Select::make('account_group_id')->label(__('chart.group'))->required()->live()
                ->options(function () use ($lockedType) {
                    $options = [];
                    foreach (Chart::groups($lockedType) as $group) {
                        $options[(string) __('accounting.types.'.$group->type)][$group->id] = $group->name;
                    }

                    return $options;
                })
                ->helperText($locked ?? __('chart.edit.group_select_hint')),
            Select::make('money')->label(__('accounting.money'))->options(__('accounting.money_kinds'))->placeholder(__('accounting.money_none'))
                ->visible(fn (Get $get) => $typeOf($get('account_group_id')) === 'asset')->live(),
            TextInput::make('iban')->label('IBAN')->maxLength(42)->visible(fn (Get $get) => $typeOf($get('account_group_id')) === 'asset' && $get('money') === 'bank')
                ->dehydrateStateUsing(fn (?string $state) => $state !== null ? strtoupper(str_replace(' ', '', $state)) : null),
            Select::make('default_cost_center_id')->searchable()->label(__('accounting.default_cost_center'))->options(fn () => CostCenter::query()->orderBy('name')->pluck('name', 'id')->all())
                ->visible(fn (Get $get) => Accounting::costCenters() && in_array($typeOf($get('account_group_id')), ['income', 'expense'], true))->helperText(__('accounting.default_cost_center_hint')),
            Checkbox::make('active')->label(__('admin.form.active'))->default(true),
        ];
    }

    /**
     * What the form gives, made consistent: the type of the group (refused when it cannot change), money and IBAN only for
     * assets, a standard cost centre only for income and expenses.
     *
     * @param  array<mixed>  $data
     * @return array<string, mixed>
     */
    public static function prepare(array $data, ?Account $record): array
    {
        $group = AccountGroup::query()->findOrFail(Chart::int($data['account_group_id'] ?? null));
        $data['type'] = $group->type;
        if ($record !== null && $record->type !== $group->type && ($why = Chart::whyTypeLocked($record)) !== null) {
            throw new AccountingException($why);
        }
        if ($group->type !== 'asset') {
            $data['money'] = null;
        }
        if (($data['money'] ?? null) !== 'bank') {
            $data['iban'] = null;
        }
        if (! in_array($group->type, ['income', 'expense'], true)) {
            $data['default_cost_center_id'] = null;
        }
        $fields = [];
        foreach ($data as $key => $value) {
            $fields[(string) $key] = $value;
        }

        return $fields;
    }

    public static function getPages(): array
    {
        return [
            'index' => ChartOfAccounts::route('/'),
            'edit-chart' => EditChartOfAccounts::route('/edit'),
        ];
    }
}

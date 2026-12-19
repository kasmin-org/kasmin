<?php

namespace App\Filament\Resources\Accounts\Pages;

use App\Filament\Resources\Accounts\AccountResource;
use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Models\Account;
use App\Models\AccountGroup;
use App\Models\JournalLine;
use App\Support\Accounting\Chart;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Illuminate\Validation\Rule;

/**
 * Package 19: the view to edit the chart of accounts – per type its groups with their accounts. Groups and accounts are sorted by
 * drag and drop (an account also into another group of its type) or with the arrows (keyboard, phone); each account can be
 * switched on and off and shows how many bookings it has; "Create account" at the end of each group asks only for the name
 * (the type is that of the group), "Group" adds a group to a type. Only roles that may edit the accounting open it.
 */
class EditChartOfAccounts extends Page
{
    protected static string $resource = AccountResource::class;

    protected string $view = 'filament.accounting.chart-edit';

    /** Hide inactive accounts. */
    public bool $onlyActive = false;

    public static function canAccess(array $parameters = []): bool
    {
        return AccountResource::canCreate();
    }

    public function getTitle(): string
    {
        return __('chart.edit.title');
    }

    /** @return list<Action> */
    protected function getHeaderActions(): array
    {
        return [Action::make('back')->label(__('chart.edit.back'))->icon('heroicon-o-arrow-left')->color('gray')->url(fn () => AccountResource::getUrl('index'))];
    }

    /** Switches an account on or off; an inactive account is hidden in the overview and in the choices of an account. */
    public function toggleActive(int $account): void
    {
        $this->authorizeEdit();
        $model = Account::query()->findOrFail($account);
        $model->update(['active' => ! $model->active]);
        Notification::make()->title(__($model->active ? 'chart.edit.activated' : 'chart.edit.deactivated', ['name' => $model->name]))->success()->send();
    }

    public function moveAccount(int $account, int $direction): void
    {
        $this->authorizeEdit();
        CostCenterResource::attempt(fn () => Chart::moveAccount(Account::query()->findOrFail($account), $direction));
    }

    public function moveGroup(int $group, int $direction): void
    {
        $this->authorizeEdit();
        Chart::moveGroup(AccountGroup::query()->findOrFail($group), $direction);
    }

    /**
     * Drag and drop of accounts: the accounts of the group as they are now, in their order (one dropped from another group of
     * the same type included).
     *
     * @param  list<int|string>  $accounts
     */
    public function dropAccounts(int $group, array $accounts): void
    {
        $this->authorizeEdit();
        $done = CostCenterResource::attempt(function () use ($group, $accounts) {
            Chart::arrange(AccountGroup::query()->findOrFail($group), Chart::ids($accounts));

            return true;
        });
        if ($done !== null) {
            Notification::make()->title(__('chart.edit.moved'))->success()->send();
        }
    }

    /** @param  list<int|string>  $groups */
    public function dropGroups(string $type, array $groups): void
    {
        $this->authorizeEdit();
        abort_unless(in_array($type, Chart::TYPES, true), 404);
        Chart::arrangeGroups($type, Chart::ids($groups));
        Notification::make()->title(__('chart.edit.moved'))->success()->send();
    }

    public function createAccountAction(): Action
    {
        return Action::make('createAccount')->label(__('chart.edit.add_account'))->icon('heroicon-o-plus')->link()->size('sm')
            ->modalHeading(__('chart.edit.add_account'))->modalDescription(__('chart.edit.account_hint'))
            ->schema(fn () => [
                TextInput::make('name')->label(__('admin.form.name'))->required()->maxLength(120)->rule(Rule::unique('accounts', 'name')),
                TextInput::make('number')->label(__('accounting.number'))->maxLength(20)->visible(fn () => Chart::numbers()),
            ])
            ->action(function (array $data, array $arguments) {
                $this->authorizeEdit();
                $group = $this->group($arguments);
                Account::query()->create(['name' => trim(self::text($data['name'] ?? '')), 'number' => filled($data['number'] ?? null) ? trim(self::text($data['number'])) : null,
                    'type' => $group->type, 'account_group_id' => $group->id, 'active' => true]);
                Notification::make()->title(__('chart.edit.saved'))->success()->send();
            });
    }

    public function editAccountAction(): Action
    {
        return Action::make('editAccount')->label(__('chart.edit.edit_account'))->modalSubmitActionLabel(__('filament-actions::edit.single.modal.actions.save.label'))->icon('heroicon-o-pencil-square')->iconButton()->color('gray')
            ->modalHeading(fn (array $arguments) => $this->account($arguments)->name)
            ->fillForm(fn (array $arguments) => $this->account($arguments)->only(['name', 'number', 'account_group_id', 'money', 'iban', 'default_cost_center_id', 'active']))
            ->schema(fn (array $arguments) => AccountResource::fields($this->account($arguments)))
            ->action(function (array $data, array $arguments) {
                $this->authorizeEdit();
                $account = $this->account($arguments);
                CostCenterResource::attemptOrStay(fn () => $account->update(AccountResource::prepare($data, $account)));
                Notification::make()->title(__('chart.edit.saved'))->success()->send();
            });
    }

    public function deleteAccountAction(): Action
    {
        return Action::make('deleteAccount')->label(__('chart.edit.delete_account'))->icon('heroicon-o-trash')->iconButton()->color('danger')->requiresConfirmation()
            ->modalHeading(fn (array $arguments) => __('chart.edit.delete_account').': '.$this->account($arguments)->name)
            ->visible(fn (array $arguments) => AccountResource::canDelete($this->account($arguments)))
            ->action(function (array $arguments) {
                $account = $this->account($arguments);
                abort_unless(AccountResource::canDelete($account), 403);
                $account->delete();
                Chart::renumber();
                Notification::make()->title(__('chart.edit.deleted'))->success()->send();
            });
    }

    public function createGroupAction(): Action
    {
        return Action::make('createGroup')->label(__('chart.edit.add_group'))->modalSubmitActionLabel(__('admin.do.group'))->icon('heroicon-o-plus')->size('sm')->color('gray')
            ->modalHeading(fn (array $arguments) => __('chart.edit.add_group_label', ['type' => __('accounting.types.'.self::type($arguments))]))
            ->modalDescription(fn (array $arguments) => __('chart.edit.group_hint', ['type' => __('accounting.types.'.self::type($arguments))]))
            ->schema(fn (array $arguments) => [$this->groupName(self::type($arguments), null)])
            ->action(function (array $data, array $arguments) {
                $this->authorizeEdit();
                $type = self::type($arguments);
                AccountGroup::query()->create(['type' => $type, 'name' => trim(self::text($data['name'] ?? '')), 'sort' => Chart::int(AccountGroup::query()->where('type', $type)->max('sort')) + 10]);
                Chart::renumber();
                Notification::make()->title(__('chart.edit.saved'))->success()->send();
            });
    }

    public function editGroupAction(): Action
    {
        return Action::make('editGroup')->label(__('chart.edit.edit_group'))->modalSubmitActionLabel(__('filament-actions::edit.single.modal.actions.save.label'))->icon('heroicon-o-pencil-square')->iconButton()->color('gray')
            ->modalHeading(__('chart.edit.edit_group'))
            ->fillForm(fn (array $arguments) => ['name' => $this->group($arguments)->name])
            ->schema(fn (array $arguments) => [$this->groupName($this->group($arguments)->type, $this->group($arguments))])
            ->action(function (array $data, array $arguments) {
                $this->authorizeEdit();
                $this->group($arguments)->update(['name' => trim(self::text($data['name'] ?? ''))]);
                Notification::make()->title(__('chart.edit.saved'))->success()->send();
            });
    }

    public function deleteGroupAction(): Action
    {
        return Action::make('deleteGroup')->label(__('chart.edit.delete_group'))->icon('heroicon-o-trash')->iconButton()->color('danger')->requiresConfirmation()
            ->modalHeading(fn (array $arguments) => __('chart.edit.delete_group').': '.$this->group($arguments)->name)
            ->visible(fn (array $arguments) => Chart::whyGroupStays($this->group($arguments)) === null)
            ->action(function (array $arguments) {
                $this->authorizeEdit();
                $group = $this->group($arguments);
                if (($why = Chart::whyGroupStays($group)) !== null) {
                    Notification::make()->title($why)->danger()->send();

                    return;
                }
                $group->delete();
                Notification::make()->title(__('chart.edit.deleted'))->success()->send();
            });
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $bookings = JournalLine::query()->groupBy('account_id')->selectRaw('account_id, COUNT(DISTINCT journal_entry_id) AS bookings')
            ->pluck('bookings', 'account_id')->map(fn (mixed $n) => Chart::int($n))->all();
        $groups = Chart::groups();

        return [
            'types' => array_map(fn (string $type) => ['type' => $type, 'groups' => $groups->where('type', $type)->values()], Chart::TYPES),
            'bookings' => $bookings,
            'numbers' => Chart::numbers(),
        ];
    }

    private function groupName(string $type, ?AccountGroup $group): TextInput
    {
        return TextInput::make('name')->label(__('admin.form.name'))->required()->maxLength(120)
            ->rule(Rule::unique('account_groups', 'name')->where('type', $type)->ignore($group?->id))
            ->validationMessages(['unique' => __('chart.errors.group_name_taken')]);
    }

    private function authorizeEdit(): void
    {
        abort_unless(AccountResource::canCreate(), 403);
    }

    /** @param  array<mixed>  $arguments */
    private function account(array $arguments): Account
    {
        return Account::query()->findOrFail(Chart::int($arguments['account'] ?? null));
    }

    /** @param  array<mixed>  $arguments */
    private function group(array $arguments): AccountGroup
    {
        return AccountGroup::query()->findOrFail(Chart::int($arguments['group'] ?? null));
    }

    /**
     * The type an action is for; anything but one of the five types is refused.
     *
     * @param  array<mixed>  $arguments
     */
    private static function type(array $arguments): string
    {
        $type = $arguments['type'] ?? null;
        abort_unless(is_string($type) && in_array($type, Chart::TYPES, true), 404);

        return $type;
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}

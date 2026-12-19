<?php

namespace App\Filament\Resources\Periods;

use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Filament\Resources\Periods\Pages\ManagePeriods;
use App\Filament\Support\AreaAccess;
use App\Filament\Support\InArea;
use App\Filament\Support\Money as MoneyInput;
use App\Models\Account;
use App\Models\AllocationRule;
use App\Models\CostCenter;
use App\Models\Period;
use App\Models\Person;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Allocation;
use App\Support\Accounting\Budgets;
use App\Support\Accounting\Closing;
use App\Support\Accounting\Money;
use App\Support\Accounting\Periods;
use App\Support\LocalTime;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Livewire\Component;

/**
 * Periods of the accounting (E1d.1, E1f, E1g, E1h): dates (changeable while open – bookings move along), allocation
 * keys, closing with a preview, and reopening, which also reopens all later periods.
 */
class PeriodResource extends Resource
{
    use AreaAccess;
    use InArea;

    protected static ?string $model = Period::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    public static function area(): string
    {
        return 'finance';
    }

    public static function getModelLabel(): string
    {
        return __('accounting.period');
    }

    public static function getPluralModelLabel(): string
    {
        return __('accounting.periods.plural');
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('starts_on', 'desc')->columns([
            TextColumn::make('name')->label(__('admin.form.name')),
            TextColumn::make('starts_on')->label(__('accounting.periods.from'))->date(),
            TextColumn::make('ends_on')->label(__('accounting.periods.to'))->date(),
            TextColumn::make('status')->label(__('admin.event.status'))->badge()->formatStateUsing(fn (string $state) => __('accounting.periods.statuses.'.$state))
                ->color(fn (string $state) => $state === 'closed' ? 'gray' : 'success'),
        ])->recordActions([self::detailsAction(), self::moveAction(), self::keysAction(), self::budgetAction(), self::copyBudgetAction(), self::closeAction(), self::reopenAction()]);
    }

    /** First period, or the next one after the last. */
    public static function createAction(): Action
    {
        $last = fn () => Period::query()->latest('ends_on')->first();

        return Action::make('create')->label(__('accounting.periods.create'))->modalSubmitActionLabel(__('admin.do.period'))->icon('heroicon-o-plus')->visible(fn () => self::canCreate())
            ->schema(fn () => [
                TextInput::make('name')->label(__('admin.form.name'))->required()->maxLength(80)->default(fn () => (string) (($last()?->ends_on->year ?? LocalTime::now()->year) + ($last() !== null ? 1 : 0))),
                DatePicker::make('starts_on')->label(__('accounting.periods.from'))->required()->default(fn () => $last()?->ends_on->copy()->addDay())->disabled(fn () => $last() !== null)->dehydrated(),
                DatePicker::make('ends_on')->label(__('accounting.periods.to'))->required()->default(fn () => $last()?->ends_on->copy()->addYear())->afterOrEqual('starts_on'),
                Text::make(fn () => $last() === null ? __('accounting.periods.first_hint') : __('accounting.periods.next_hint')),
                // A new period starts with no budget (Q3); only when asked it takes over the one of the period before.
                Checkbox::make('copy_budgets')->label(__('accounting.periods.copy_budgets'))->default(false)->visible(fn () => $last() !== null && Accounting::budgets())
                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('accounting.periods.copy_budgets_hint')),
            ])
            ->action(function (array $data, Component $livewire): void {
                CostCenterResource::attempt(fn () => app(Periods::class)->create($data['name'], $data['starts_on'], $data['ends_on'], (bool) ($data['copy_budgets'] ?? false)));
                $livewire->dispatch('backfill-changed'); // the documents of its days are booked now: the band at the top shows how far
            });
    }

    private static function moveAction(): Action
    {
        return Action::make('move')->label(__('accounting.periods.move'))->modalSubmitActionLabel(__('filament-actions::edit.single.modal.actions.save.label'))->icon('heroicon-o-calendar')->color('gray')
            ->visible(fn (Period $record) => self::canCreate() && ! $record->isClosed())
            ->fillForm(fn (Period $record) => ['name' => $record->name, 'starts_on' => $record->starts_on, 'ends_on' => $record->ends_on])
            ->schema([
                TextInput::make('name')->label(__('admin.form.name'))->required()->maxLength(80),
                DatePicker::make('starts_on')->label(__('accounting.periods.from'))->required()->live(),
                DatePicker::make('ends_on')->label(__('accounting.periods.to'))->required()->live(),
                Text::make(fn (Period $record, $get) => filled($get('starts_on')) && filled($get('ends_on'))
                    ? trans_choice('accounting.periods.moving', $n = app(Periods::class)->movingEntries($record, Carbon::parse($get('starts_on')), Carbon::parse($get('ends_on')))->count(), ['count' => $n]) : ''),
            ])
            ->action(function (Period $record, array $data, Component $livewire) {
                $result = CostCenterResource::attempt(fn () => app(Periods::class)->move($record, $data['starts_on'], $data['ends_on']));
                $livewire->dispatch('backfill-changed');
                if ($result !== null) {
                    $record->update(['name' => $data['name']]); // only when the dates could be changed
                    Notification::make()->title(trans_choice('accounting.periods.moved', $result['moved'], ['count' => $result['moved']]))->success()->send();
                }
            });
    }

    /** Allocation key per cost centre that is allocated (E1d.8). */
    private static function keysAction(): Action
    {
        $sources = fn () => CostCenter::query()->where('carries', false)->orderBy('name')->get();

        return Action::make('keys')->label(__('accounting.periods.keys'))->icon('heroicon-o-scale')->color('gray')
            ->modalSubmitActionLabel(__('filament-actions::edit.single.modal.actions.save.label'))
            ->visible(fn (Period $record) => self::canCreate() && ! $record->isClosed() && $sources()->isNotEmpty())
            ->fillForm(fn (Period $record) => $sources()->mapWithKeys(fn (CostCenter $s) => ['k'.$s->id => $record->allocationRules()->where('source_cost_center_id', $s->id)->get()
                ->map(fn (AllocationRule $r) => ['target' => $r->target_cost_center_id, 'kind' => $r->kind, 'amount' => $r->kind === 'fixed' ? $r->value : null, 'percent' => $r->kind === 'percent' ? $r->value / 100 : null])->all()])->all())
            ->schema(fn () => [
                Text::make(__('accounting.periods.keys_hint')),
                ...$sources()->map(fn (CostCenter $s) => Section::make(__('accounting.periods.key_of', ['name' => $s->name]))->schema([
                    Repeater::make('k'.$s->id)->hiddenLabel()->addActionLabel(__('accounting.periods.add_target'))->columns(['md' => 3])->schema([
                        Select::make('target')->searchable()->label(__('accounting.cost_center'))->required()
                            ->options(fn () => CostCenter::query()->where('carries', true)->orderBy('name')->pluck('name', 'id')->all()),
                        Select::make('kind')->label(__('accounting.periods.kind'))->required()->live()->options(__('accounting.periods.kinds')),
                        MoneyInput::input('amount', __('accounting.amount'))->visible(fn ($get) => $get('kind') === 'fixed'),
                        TextInput::make('percent')->label('%')->numeric()->minValue(0)->maxValue(100)->step('0.01')->visible(fn ($get) => $get('kind') === 'percent'),
                    ]),
                ]))->all(),
            ])
            ->action(function (Period $record, array $data) use ($sources) {
                foreach ($sources() as $source) {
                    $rules = [];
                    foreach (array_values((array) ($data['k'.$source->id] ?? [])) as $r) {
                        $rules[] = ['target' => (int) $r['target'], 'kind' => (string) $r['kind'], 'value' => match ($r['kind']) {
                            'fixed' => (int) ($r['amount'] ?? 0), 'percent' => (int) round(((float) ($r['percent'] ?? 0)) * 100), default => 0,
                        }];
                    }
                    $problems = Allocation::validate($rules);
                    if ($problems !== []) {
                        Notification::make()->title($source->name.': '.implode(' ', array_map(fn (string $p) => __('accounting.'.$p), $problems)))->danger()->persistent()->send();

                        continue;
                    }
                    AllocationRule::query()->where('period_id', $record->id)->where('source_cost_center_id', $source->id)->delete();
                    foreach ($rules as $rule) {
                        AllocationRule::query()->create(['period_id' => $record->id, 'source_cost_center_id' => $source->id, 'target_cost_center_id' => $rule['target'], 'kind' => $rule['kind'], 'value' => $rule['value']]);
                    }
                }
            });
    }

    /**
     * The budget of every cost centre that is active in the period (R41): the planned result typed in, or a budget per
     * account – then the planned result is their sum (planned income minus planned costs). A closed period shows its
     * budget read only (P30): to correct it, reopen the period.
     */
    private static function budgetAction(): Action
    {
        $centers = fn (Period $record) => $record->costCenters()->orderBy('sort')->orderBy('name')->get();

        return Action::make('budget')->label(__('accounting.periods.budget'))->icon('heroicon-o-chart-bar')->color('gray')
            ->modalWidth('3xl')
            ->modalSubmitActionLabel(__('filament-actions::edit.single.modal.actions.save.label'))
            ->visible(fn () => self::canCreate() && Accounting::budgets()) // 0.39: "Use budgets"
            ->disabledSchema(fn (Period $record) => $record->isClosed())->modalSubmitAction(fn (Period $record) => $record->isClosed() ? false : null)
            ->fillForm(function (Period $record) {
                $budgets = app(Budgets::class);
                $data = [];
                $shown = [];
                foreach ($budgets->accounts($record) as $center => $amounts) {
                    foreach ($amounts as $account => $cents) {
                        $data['a'.$center][] = ['account' => $account, 'amount' => $cents];
                        $shown[] = $center.':'.$account;
                    }
                }
                foreach ($budgets->of($record) as $center => $cents) {
                    if (! isset($data['a'.$center])) {
                        $data['c'.$center] = $cents;
                    }
                }
                // What the dialog showed: only these rows are removed when taken out – a budget saved meanwhile elsewhere stays.
                $data['shown'] = implode(',', $shown);

                return $data;
            })
            ->schema(fn (Period $record) => [
                Hidden::make('shown'),
                Text::make(__('accounting.periods.budget_closed', ['period' => $record->name]))->visible($record->isClosed()),
                Text::make(__('accounting.periods.budget_accounts_hint')),
                ...$centers($record)->map(fn (CostCenter $center) => Section::make(Accounting::costCenters() ? $center->name : null)->compact()->schema([
                    Repeater::make('a'.$center->id)->label(__('accounting.periods.budget_per_account'))->addActionLabel(__('accounting.periods.budget_add_account'))
                        ->defaultItems(0)->reorderable(false)->columns(['md' => 2])->live()->schema([
                            Select::make('account')->label(__('accounting.account'))->required()->searchable()->distinct()->live()->options(fn () => self::budgetAccounts()),
                            MoneyInput::input('amount', __('accounting.periods.planned_amount'))->required()->minValue(-1000000)->maxValue(1000000)->live(onBlur: true),
                        ]),
                    MoneyInput::input('c'.$center->id, __('accounting.periods.planned_result'))->minValue(-1000000)->maxValue(1000000)
                        ->visible(fn ($get) => blank($get('a'.$center->id))),
                    Text::make(fn ($get) => __('accounting.periods.budget_sum', ['amount' => Money::format(self::plannedSum((array) $get('a'.$center->id)))]))
                        ->visible(fn ($get) => filled($get('a'.$center->id))),
                ]))->all(),
            ])
            ->action(function (Period $record, array $data) use ($centers) {
                $budgets = app(Budgets::class);
                $shown = [];
                foreach (array_filter(explode(',', (string) ($data['shown'] ?? ''))) as $pair) {
                    [$center, $account] = array_map(intval(...), explode(':', $pair, 2) + [1 => 0]);
                    $shown[$center][] = $account;
                }
                $results = [];
                $accounts = [];
                foreach ($centers($record) as $center) {
                    // A row the dialog showed and that was taken out is 0, so it is removed.
                    $amounts = array_fill_keys($shown[$center->id] ?? [], 0);
                    foreach (array_values((array) ($data['a'.$center->id] ?? [])) as $row) {
                        if (filled($row['account'] ?? null)) {
                            $amounts[(int) $row['account']] = (int) ($row['amount'] ?? 0);
                        }
                    }
                    $accounts[$center->id] = $amounts;
                    if (array_filter($amounts) === []) {
                        $results[$center->id] = (int) ($data['c'.$center->id] ?? 0);
                    }
                }
                try {
                    $budgets->save($record, $results, $accounts);
                } catch (AccountingException $e) {
                    Notification::make()->title($e->getMessage())->danger()->persistent()->send();

                    return;
                }
                Notification::make()->title(__('accounting.periods.budget_saved'))->success()->send();
            });
    }

    /**
     * Takes over the budget of the period before (Q3): at once while that overwrites no value; otherwise after the dialog
     * that lists the values that change (P31: up to five directly, the others behind "… and N more", which opens on a tap
     * – no hover, it works on the phone) and the box "Yes, I want to overwrite N values" (N = the values that change). Not
     * for a closed period.
     */
    private static function copyBudgetAction(): Action
    {
        $changes = fn (Period $record) => app(Budgets::class)->changes($record);
        $from = fn (Period $record) => (string) Budgets::previous($record)?->name;

        return Action::make('copy_budget')->label(__('accounting.periods.budget_copy'))->icon('heroicon-o-document-duplicate')->color('gray')
            ->visible(fn (Period $record) => self::canCreate() && Accounting::budgets() && ! $record->isClosed() && Budgets::previous($record) !== null)
            ->modalHidden(fn (Period $record) => $changes($record) === [])
            ->modalHeading(fn (Period $record) => __('accounting.periods.budget_copy_heading', ['from' => $from($record)]))
            ->modalSubmitActionLabel(__('accounting.periods.budget_copy'))
            ->schema(function (Period $record) use ($changes, $from) {
                $list = $changes($record);
                if ($list === []) {
                    return [];
                }

                return [
                    Text::make(trans_choice('accounting.periods.budget_copy_changes', count($list), ['period' => $record->name, 'count' => count($list), 'from' => $from($record)])),
                    Text::make(self::changeList($list)),
                    Checkbox::make('confirm_overwrite')->label(trans_choice('accounting.periods.budget_copy_confirm', count($list), ['count' => count($list)]))->accepted(),
                ];
            })
            ->action(function (Period $record, array $data) {
                try {
                    $copy = app(Budgets::class)->copyFromPrevious($record, (bool) ($data['confirm_overwrite'] ?? false));
                } catch (AccountingException $e) {
                    Notification::make()->title($e->getMessage())->danger()->persistent()->send();

                    return;
                }
                Notification::make()->title(trans_choice('accounting.periods.budget_copied', $copy['copied'], ['count' => $copy['copied'], 'from' => $copy['from']->name]))->success()->send();
            });
    }

    /** How many changes the dialog lists directly; the others open with "… and N more". */
    public const int CHANGES_SHOWN = 5;

    /**
     * The values that change, as "cost centre / account: old → new" (P31): the first five as a list, the others in a
     * details element that opens on a tap.
     *
     * @param  list<array{cost_center: string, account: string|null, old: int, new: int|null}>  $changes
     */
    private static function changeList(array $changes): HtmlString
    {
        $item = self::changeItem(...);
        $first = array_slice($changes, 0, self::CHANGES_SHOWN);
        $rest = array_slice($changes, self::CHANGES_SHOWN);
        $html = '<ul class="list-disc ps-5">'.implode('', array_map($item, $first)).'</ul>';
        if ($rest !== []) {
            $html .= '<details><summary class="cursor-pointer underline">'.e(trans_choice('accounting.periods.budget_change_more', count($rest), ['count' => count($rest)])).'</summary>'
                .'<ul class="list-disc ps-5">'.implode('', array_map($item, $rest)).'</ul></details>';
        }

        return new HtmlString($html);
    }

    /** @param  array{cost_center: string, account: string|null, old: int, new: int|null}  $change */
    private static function changeItem(array $change): string
    {
        return '<li>'.e(__('accounting.periods.budget_change', ['cost_center' => $change['cost_center'],
            'account' => $change['account'] ?? (string) __('accounting.periods.planned_result'), 'old' => Money::format($change['old']),
            'new' => $change['new'] !== null ? Money::format($change['new']) : (string) __('accounting.periods.budget_change_removed')])).'</li>';
    }

    /**
     * Income and expense accounts for a budget, by type.
     *
     * @return array<string, array<int, string>>
     */
    private static function budgetAccounts(): array
    {
        $options = [];
        foreach (Account::query()->whereIn('type', ['income', 'expense'])->orderBy('sort')->orderBy('name')->get() as $account) {
            $options[(string) __('accounting.types.'.$account->type)][$account->id] = $account->label();
        }

        return $options;
    }

    /**
     * The planned result of the rows of the form: planned income minus planned costs.
     *
     * @param  array<array-key, mixed>  $rows
     */
    private static function plannedSum(array $rows): int
    {
        $types = Account::query()->whereIn('id', array_filter(array_map(fn ($row) => is_array($row) ? ($row['account'] ?? null) : null, $rows)))->pluck('type', 'id');
        $sum = 0;
        foreach ($rows as $row) {
            if (is_array($row) && filled($row['account'] ?? null) && filled($row['amount'] ?? null)) {
                $cents = MoneyInput::toCents($row['amount']);
                $sum += $types->get((int) $row['account']) === 'expense' ? -$cents : $cents;
            }
        }

        return $sum;
    }

    private static function closeAction(): Action
    {
        return Action::make('close')->label(__('accounting.periods.close'))->icon('heroicon-o-lock-closed')->color('warning')
            ->visible(fn (Period $record) => self::canCreate() && ! $record->isClosed())
            ->modalHeading(fn (Period $record) => __('accounting.periods.close_heading', ['name' => $record->name]))
            ->modalWidth('5xl')
            ->modalContent(fn (Period $record) => view('filament.accounting.closing-preview', ['preview' => app(Closing::class)->preview($record)]))
            ->modalSubmitActionLabel(__('accounting.periods.close_confirm'))
            ->action(fn (Period $record) => CostCenterResource::attempt(fn () => app(Closing::class)->close($record)) !== null
                ? Notification::make()->title(__('accounting.periods.closed', ['name' => $record->name]))->success()->send() : null);
    }

    private static function reopenAction(): Action
    {
        return Action::make('reopen')->label(__('accounting.periods.reopen'))->icon('heroicon-o-lock-open')->color('danger')
            ->visible(fn (Period $record) => self::canCreate() && $record->isClosed())
            ->schema(fn (Period $record) => [
                Text::make(new HtmlString(e(__('accounting.periods.reopen_list')).'<ul class="list-disc ps-5">'.app(Periods::class)->reopening($record)->map(fn (Period $p) => '<li>'.e($p->name).'</li>')->implode('').'</ul>'.e(__('accounting.periods.reopen_hint')))),
                Textarea::make('reason')->label(__('accounting.periods.reason'))->required()->maxLength(500),
            ])
            ->action(function (Period $record, array $data, Component $livewire): void {
                app(Periods::class)->reopen($record, $data['reason']);
                $livewire->dispatch('backfill-changed'); // what waited for the period is booked now
            });
    }

    public static function getPages(): array
    {
        return ['index' => ManagePeriods::route('/')];
    }

    /**
     * Everything about a period for everyone who may read the accounting – also auditors: dates, status, who closed it
     * and why it was reopened, the active cost centres, the allocation keys and, while it is open, what a closing would
     * book now.
     */
    private static function detailsAction(): Action
    {
        return Action::make('details')->label(__('statements.period.details'))->icon('heroicon-o-eye')->color('gray')
            ->modalSubmitAction(false)->modalWidth('5xl')->modalHeading(fn (Period $record) => $record->name)
            ->modalContent(function (Period $record) {
                $centers = CostCenter::query()->get()->keyBy('id');
                $kinds = (array) __('accounting.periods.kinds');
                $keys = [];
                foreach ($record->allocationRules()->orderBy('id')->get() as $rule) {
                    $what = ($kinds[$rule->kind] ?? $rule->kind).match ($rule->kind) {
                        'fixed' => ' '.Money::format((int) $rule->value), 'percent' => ' '.number_format($rule->value / 100, 2, ',', '.').' %', default => '',
                    };
                    $keys[(string) $centers->get($rule->source_cost_center_id)?->name][] = (string) __('statements.period.rule', ['target' => (string) $centers->get($rule->target_cost_center_id)?->name, 'what' => $what]);
                }

                return view('filament.accounting.period', [
                    'period' => $record, 'closedBy' => Person::query()->find($record->closed_by_id)?->fullName(), 'keys' => $keys,
                    'centers' => Accounting::costCenters() ? $record->costCenters()->orderBy('sort')->orderBy('name')->pluck('name')->all() : [],
                    'preview' => $record->isClosed() ? null : app(Closing::class)->preview($record),
                ]);
            });
    }
}

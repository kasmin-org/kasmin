<?php

namespace App\Filament\Support;

use App\Models\FieldChoice;
use App\Support\Fields\ChoiceList;
use App\Support\Fields\ReadyChoices;
use App\Support\Records\Records;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Size;
use Illuminate\Support\Collection;

/**
 * The editor for the choices of a field (N11, 47) – the same for questions of forms and for custom fields:
 *
 *   ⠿  [Keine            ]  [ ] mit Textfeld   [x] nichts zu melden   🗑
 *   ⠿  [Ja, und zwar:    ]  [x]                [ ]                    🗑
 *      [Vegan            ]  grey: no longer offered                   ↺
 *   [+ Möglichkeit] [Ja/Nein einfügen] [Krankenversicherungen einfügen ▾]
 *
 * A choice with answers is not taken out but moved to the end, no longer offered, at once and not only after saving: what happens is seen while it
 * can still be undone. Its rows are handed to the model as "choices" and saved by ChoiceList.
 */
final class ChoicesEditor
{
    /**
     * @param  Closure(Get): bool  $visible
     * @param  (Closure(Get): bool)|null  $needed  whether at least one choice is needed, always without it
     */
    public static function make(Closure $visible, ?Closure $needed = null): Repeater
    {
        $retired = fn (Get $get): bool => $get('active') === false;

        return Repeater::make('choices')->label(__('fields.choices'))->belowLabel(__('fields.choices_hint'))->columnSpanFull()->visible($visible)
            ->extraAttributes(['class' => 'kasmin-choices'])->defaultItems(0)->maxItems(ChoiceList::MAX)
            ->required($needed ?? true)->validationMessages(['required' => __('fields.errors.needed')])
            ->table([
                TableColumn::make(__('fields.label'))->markAsRequired(),
                TableColumn::make(__('fields.with_text'))->width('9rem'),
                TableColumn::make(__('fields.means_none'))->width('11rem'),
            ])
            ->schema([
                Hidden::make('id'),
                Hidden::make('active')->default(true),
                TextInput::make('label')->label(__('fields.label'))->required()->maxLength(ChoiceList::MAX_LABEL)
                    ->disabled($retired)->dehydrated()->helperText(fn (Get $get): ?string => $retired($get) ? (string) __('fields.retired') : null),
                Checkbox::make('with_text')->label(__('fields.with_text'))->disabled($retired)->dehydrated(),
                Checkbox::make('means_none')->label(__('fields.means_none'))->disabled($retired)->dehydrated(),
            ])
            ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $needed): void {
                $problem = self::problem(is_array($value) ? array_values($value) : [], $needed === null || $needed($get));
                if ($problem !== null) {
                    $fail($problem);
                }
            })
            ->deleteAction(fn (Action $action): Action => $action
                ->visible(fn (array $arguments, Repeater $component): bool => (self::row($component, $arguments)['active'] ?? true) !== false)
                ->action(fn (array $arguments, Repeater $component) => self::takeOut($component, $arguments)))
            ->extraItemActions([
                Action::make('offer_again')->label(__('fields.offer_again'))->icon('heroicon-m-arrow-uturn-left')->color('gray')->iconButton()->size(Size::Small)->tooltip(__('fields.offer_again'))
                    ->visible(fn (array $arguments, Repeater $component): bool => (self::row($component, $arguments)['active'] ?? true) === false)
                    ->action(fn (array $arguments, Repeater $component) => self::offerAgain($component, $arguments)),
            ])
            ->addable(false) // its button stands alone; here are three side by side
            ->belowContent([
                self::button('add_choice', __('fields.add'), fn (): array => [['label' => '']])->icon('heroicon-m-plus'),
                self::button('add_yes_no', __('fields.add_yes_no'), ReadyChoices::yesNo(...)),
                ActionGroup::make(array_map(
                    fn (string $country, string $name): Action => self::button('add_insurances_'.strtolower($country), $name, fn (): array => ReadyChoices::insurances($country), inMenu: true),
                    array_keys(ReadyChoices::insuranceCountries()), ReadyChoices::insuranceCountries(),
                ))->label(__('fields.add_insurances'))->color('gray')->button()->size(Size::Small)->icon('heroicon-m-chevron-down')->iconPosition('after'),
            ]);
    }

    /**
     * The choices as rows of the editor, the ones no longer offered at the end.
     *
     * @param  Collection<int, FieldChoice>  $choices
     * @return list<array<string, mixed>>
     */
    public static function rows(Collection $choices): array
    {
        return array_values($choices->sortBy(fn (FieldChoice $choice): int => $choice->active ? 0 : 1)->map(fn (FieldChoice $choice): array => $choice->only(['id', 'label', 'with_text', 'means_none', 'active']))->all());
    }

    /**
     * The rows for another field: choices of their own, never the ids of the first one; those that are no longer offered stay behind.
     *
     * @return array<array-key, array<string, mixed>>
     */
    public static function copied(mixed $rows): array
    {
        $copied = [];
        foreach (is_array($rows) ? $rows : [] as $key => $row) {
            if (is_array($row) && ($row['active'] ?? true) !== false) {
                $copied[$key] = ['id' => null, 'label' => $row['label'] ?? '', 'with_text' => $row['with_text'] ?? false, 'means_none' => $row['means_none'] ?? false, 'active' => true];
            }
        }

        return $copied;
    }

    /**
     * Puts choices into the rows: only those that are not there yet; one that is no longer offered comes back.
     *
     * @param  array<array-key, mixed>  $rows
     * @param  list<array<string, mixed>>  $new
     * @param  Closure(): string  $key
     * @return array<array-key, mixed>
     */
    public static function added(array $rows, array $new, Closure $key): array
    {
        foreach ($new as $choice) {
            $label = self::normal($choice);
            foreach ($rows as $at => $row) {
                if ($label !== '' && self::normal($row) === $label) {
                    $rows[$at] = ['active' => true] + (is_array($row) ? $row : []);

                    continue 2;
                }
            }
            $rows[$key()] = $choice + ['id' => null, 'label' => '', 'with_text' => false, 'means_none' => false, 'active' => true];
        }

        return self::retiredLast($rows);
    }

    /** @param  list<mixed>  $rows */
    private static function problem(array $rows, bool $needed): ?string
    {
        $isOffered = fn (mixed $row): bool => is_array($row) && ($row['active'] ?? true) !== false;
        $offered = array_values(array_filter($rows, $isOffered));
        if ($offered === []) {
            return $needed ? (string) __('fields.errors.needed') : null;
        }
        $labels = array_map(self::normal(...), $offered);
        $double = array_filter(array_count_values($labels), fn (int $times): bool => $times > 1);
        if ($double !== []) {
            return (string) __('fields.errors.double', ['labels' => implode(', ', array_keys($double))]);
        }
        // A new choice with the label of one that is no longer offered brings that one back; another choice cannot take its label.
        $retired = array_map(self::normal(...), array_filter($rows, fn (mixed $row): bool => ! $isOffered($row)));
        foreach ($offered as $row) {
            if (is_array($row) && filled($row['id'] ?? null) && in_array(self::normal($row), $retired, true)) {
                return (string) __('fields.errors.taken', ['label' => is_scalar($row['label'] ?? null) ? (string) $row['label'] : '']);
            }
        }

        return null;
    }

    /** @param  Closure(): list<array<string, mixed>>  $choices */
    private static function button(string $name, string $label, Closure $choices, bool $inMenu = false): Action
    {
        $action = Action::make($name)->label($label)->color('gray')
            ->action(function (Action $action) use ($choices): void {
                $list = $action->getSchemaContainer()?->getParentComponent();
                if ($list instanceof Repeater) {
                    self::change($list, fn (array $rows): array => self::added($rows, $choices(), fn (): string => (string) $list->generateUuid()));
                }
            });

        return $inMenu ? $action : $action->button()->size(Size::Small);
    }

    /** @param  array<array-key, mixed>  $arguments */
    private static function takeOut(Repeater $component, array $arguments): void
    {
        $key = self::key($arguments);
        $id = self::row($component, $arguments)['id'] ?? null;
        $choice = is_numeric($id) ? FieldChoice::query()->find((int) $id) : null;
        self::change($component, function (array $rows) use ($key, $choice): array {
            if ($choice === null || ! ChoiceList::keeps($choice)) {
                unset($rows[$key]);

                return $rows;
            }
            $rows[$key] = ['label' => $choice->label, 'active' => false] + (is_array($rows[$key] ?? null) ? $rows[$key] : []);

            return self::retiredLast($rows);
        });
    }

    /** @param  array<array-key, mixed>  $arguments */
    private static function offerAgain(Repeater $component, array $arguments): void
    {
        $key = self::key($arguments);
        self::change($component, function (array $rows) use ($key): array {
            $rows[$key] = ['active' => true] + (is_array($rows[$key] ?? null) ? $rows[$key] : []);

            return self::retiredLast($rows);
        });
    }

    /** @param  Closure(array<array-key, mixed>): array<array-key, mixed>  $change */
    private static function change(Repeater $component, Closure $change): void
    {
        $rows = $component->getRawState();
        $component->rawState($change(is_array($rows) ? $rows : []));
        $component->callAfterStateUpdated();
    }

    /**
     * @param  array<array-key, mixed>  $rows
     * @return array<array-key, mixed>
     */
    private static function retiredLast(array $rows): array
    {
        $retired = fn (mixed $row): bool => is_array($row) && ($row['active'] ?? true) === false;

        return array_filter($rows, fn (mixed $row): bool => ! $retired($row)) + array_filter($rows, $retired);
    }

    /**
     * @param  array<array-key, mixed>  $arguments
     * @return array<array-key, mixed>
     */
    private static function row(Repeater $component, array $arguments): array
    {
        $rows = $component->getRawState();
        $row = is_array($rows) ? ($rows[self::key($arguments)] ?? null) : null;

        return is_array($row) ? $row : [];
    }

    /** @param  array<array-key, mixed>  $arguments */
    private static function key(array $arguments): string
    {
        return is_scalar($arguments['item'] ?? null) ? (string) $arguments['item'] : '';
    }

    private static function normal(mixed $row): string
    {
        $label = is_array($row) ? ($row['label'] ?? '') : '';

        return Records::normalise(is_scalar($label) ? (string) $label : '');
    }
}

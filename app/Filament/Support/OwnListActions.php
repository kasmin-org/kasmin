<?php

namespace App\Filament\Support;

use App\Models\Event;
use App\Models\OwnList;
use App\Models\OwnListColumn;
use App\Models\Person;
use App\Support\Lists\EventLists;
use App\Support\Lists\ListColumns;
use App\Support\Lists\OwnLists;
use App\Support\Records\UniqueName;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;

/**
 * Own lists are made where they are used (N11, S1): at the top of the tab "Lists" of an event, in a dialog – name, who is on it, the columns in their
 * order, and whether it is confidential. Everything is checked and saved by OwnLists, as for REST and MCP.
 */
final class OwnListActions
{
    /**
     * @param  Closure(): (OwnList|null)  $list  the own list the page shows
     * @param  Closure(OwnList|null): void  $show  shows this list, or the first one
     * @return list<Action|ActionGroup>
     */
    public static function make(Event $event, Closure $list, Closure $show): array
    {
        return [
            Action::make('editOwnList')->label(__('lists.own.edit'))->icon('heroicon-o-pencil-square')->color('gray')
                ->visible(fn (): bool => $list() !== null && OwnLists::mayManage())
                ->modalHeading(fn (): string => (string) __('lists.own.edit_heading', ['name' => $list()?->name]))->modalSubmitActionLabel(__('filament-actions::edit.single.modal.actions.save.label'))
                ->fillForm(fn (): array => self::state($list()))
                ->schema(fn (): array => self::schema($list()))
                ->action(fn (array $data) => self::save($event, $show, $list() ?? abort(404), $data)),
            Action::make('createOwnList')->label(__('lists.own.create'))->icon('heroicon-o-plus')->color('gray')
                ->visible(fn (): bool => OwnLists::mayManage())
                ->modalDescription(__('lists.own.intro'))
                ->fillForm(fn (): array => self::state(null))
                ->schema(fn (): array => self::schema(null))
                ->action(fn (array $data) => self::save($event, $show, null, $data)),
            ActionGroup::make([
                Action::make('deleteOwnList')->label(__('lists.own.delete'))->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                    ->visible(fn (): bool => $list() !== null && OwnLists::mayManage())
                    ->modalHeading(fn (): string => (string) __('lists.own.delete_heading', ['name' => $list()?->name]))->modalDescription(__('lists.own.delete_hint'))
                    ->action(function () use ($list, $show): void {
                        abort_unless(OwnLists::mayManage(), 403);
                        $own = $list() ?? abort(404);
                        $own->delete();
                        $show(null);
                        Notification::make()->title(__('lists.own.deleted', ['name' => $own->name]))->success()->send();
                    }),
            ])->label(__('admin.more_actions'))->icon('heroicon-m-ellipsis-vertical')->button()->color('gray'),
        ];
    }

    /** @return array<string, mixed> */
    private static function state(?OwnList $list): array
    {
        return [
            'name' => $list?->name, 'kind' => $list->kind ?? 'all', 'only_filled' => $list->only_filled ?? false, 'confidential' => $list->confidential ?? false, 'automatic' => true,
            'columns' => $list === null ? ListColumns::NAMES : $list->columns->map(fn (OwnListColumn $column): string => $column->key())->all(),
        ];
    }

    /** @return list<Component> */
    private static function schema(?OwnList $list): array
    {
        $choices = OwnLists::choices($list);
        $chosen = fn (Get $get): array => self::columns($get('columns'));
        $because = fn (Get $get): array => OwnLists::confidential($chosen($get));
        $asks = fn (Get $get): bool => array_diff($chosen($get), array_keys(ListColumns::fixed())) !== [];

        return [
            TextInput::make('name')->label(__('lists.own.name'))->placeholder(__('lists.own.name_example'))->required()->maxLength(100)->rule(new UniqueName(OwnList::query(), $list?->id)),
            Repeater::make('columns')->label(__('lists.own.columns'))->belowLabel(__('lists.own.columns_hint'))->addActionLabel(__('lists.own.add_column'))
                ->reorderableWithButtons()->required()->minItems(1)->maxItems(OwnLists::MAX_COLUMNS)->live()
                ->simple(Select::make('column')->label(__('lists.own.column'))->placeholder(__('lists.own.choose_column'))->options($choices)->searchable()->required()->distinct()->live()),
            Select::make('kind')->label(__('lists.own.kind'))->options(array_combine(OwnList::KINDS, array_map(fn (string $kind): string => (string) __('lists.own.kinds.'.$kind), OwnList::KINDS)))->selectablePlaceholder(false)->required(),
            Checkbox::make('only_filled')->label(__('lists.own.only_filled'))->helperText(__('lists.own.only_filled_hint'))->visible($asks),
            Checkbox::make('confidential')->label(__('lists.own.confidential'))->helperText(__('lists.own.confidential_hint'))->visible(fn (Get $get): bool => $because($get) === []),
            // Confidential by itself: ticked, not to be taken away, with the reason.
            Checkbox::make('automatic')->label(__('lists.own.confidential'))->disabled()->dehydrated(false)->visible(fn (Get $get): bool => $because($get) !== [])
                ->helperText(fn (Get $get): string => __('lists.own.confidential_because', ['columns' => implode(', ', $because($get))]).' '.__('lists.own.confidential_hint')),
        ];
    }

    /**
     * The chosen columns in their order, from the state of the editor: rows of one field each, or the keys alone.
     *
     * @return list<string>
     */
    private static function columns(mixed $rows): array
    {
        $keys = array_map(fn (mixed $row): mixed => is_array($row) ? ($row['column'] ?? null) : $row, is_array($rows) ? array_values($rows) : []);

        return array_values(array_filter($keys, fn (mixed $key): bool => is_string($key) && $key !== ''));
    }

    /**
     * @param  Closure(OwnList|null): void  $show
     * @param  array<array-key, mixed>  $data
     */
    private static function save(Event $event, Closure $show, ?OwnList $list, array $data): void
    {
        abort_unless(OwnLists::mayManage(), 403);
        $saved = OwnLists::save($list, ['columns' => self::columns($data['columns'] ?? null)] + array_intersect_key($data, ['name' => 1, 'kind' => 1, 'only_filled' => 1, 'confidential' => 1]));
        $person = auth()->user();
        $sees = $person instanceof Person && EventLists::mayView($person, (string) $saved->id, $event->id);
        $show($sees ? $saved : null);
        $done = $list === null ? (string) __('lists.own.created', ['name' => $saved->name]) : (string) __('filament-actions::edit.single.notifications.saved.title');
        Notification::make()->title($done)->body($sees ? null : (string) __('lists.own.not_for_you'))->success()->send();
    }
}

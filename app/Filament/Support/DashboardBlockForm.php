<?php

namespace App\Filament\Support;

use App\Models\Group;
use App\Support\Auth\Permissions;
use App\Support\Dashboard\Block;
use App\Support\Dashboard\BlockTypes;
use App\Support\People\GroupTree;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;

/**
 * The dialog of a block of the dashboard. What is entered is checked by BlockTypes::settings(), as for REST and MCP.
 */
final class DashboardBlockForm
{
    /** @return list<Component> */
    public static function fields(string $type): array
    {
        $number = fn (string $name, int $most, int $default): TextInput => TextInput::make($name)->label(__('dashboard.fields.'.$name))->integer()->minValue(1)->maxValue($most)->placeholder((string) $default);
        $groups = Permissions::current('people'); // as BlockTypes: a role for its own events does not choose among the groups
        $group = fn (): Select => Select::make('group')->label(__('dashboard.fields.group'))->searchable()->options(fn (): array => GroupTree::options());
        /** @var array<string, string> $counts */
        $counts = __('dashboard.counts');

        return [
            TextInput::make('title')->label(__('dashboard.fields.title'))->maxLength(BlockTypes::MAX_TITLE)->placeholder(__('dashboard.blocks.'.$type.'.name'))->helperText(__('dashboard.title_hint')),
            ...match ($type) {
                'text' => [RichEditor::make('html')->label(__('dashboard.fields.html'))->helperText(__('dashboard.html_hint'))
                    ->toolbarButtons([['bold', 'italic', 'underline', 'link'], ['h2', 'h3'], ['bulletList', 'orderedList'], ['undo', 'redo']])],
                'links' => [Repeater::make('items')->label(__('dashboard.fields.links'))->maxItems(BlockTypes::MAX_LINKS)->defaultItems(1)->columns(['md' => 2])->addActionLabel(__('dashboard.add_link'))->schema([
                    TextInput::make('label')->label(__('dashboard.fields.label'))->required()->maxLength(100),
                    TextInput::make('url')->label(__('dashboard.fields.url'))->required()->maxLength(500)->placeholder('https://')->regex(BlockTypes::URL)->validationMessages(['regex' => __('dashboard.url_invalid')])->helperText(__('dashboard.url_hint')),
                ])],
                'birthdays' => [...($groups ? [$group()->placeholder(__('dashboard.everybody'))] : []), $number('days', 366, 30), $number('limit', 50, 10)],
                'calendar' => [$number('days', 366, 60), $number('limit', 50, 8)],
                'registrations' => [$number('days', 90, 7), $number('limit', 50, 6)],
                'news' => [$number('limit', 10, 3)],
                'counter' => [
                    Select::make('count')->label(__('dashboard.fields.count'))->options($groups ? $counts : array_diff_key($counts, ['group' => true]))->selectablePlaceholder(false)->required()->live(),
                    $group()->placeholder(__('dashboard.choose_group'))->required()->visible(fn (Get $get): bool => $get('count') === 'group'),
                    Checkbox::make('subgroups')->label(__('dashboard.fields.subgroups'))->visible(fn (Get $get): bool => $get('count') === 'group'),
                ],
                default => [],
            },
        ];
    }

    /** @return array<string, mixed> */
    public static function fill(Block $block): array
    {
        // A group that was deleted is chosen anew; the rest of the dialog can be saved without it.
        $group = $block->settings['group'] ?? null;
        $gone = $group !== null && ! Group::query()->whereKey($group)->exists() ? ['group' => null] : [];

        // A list without links begins with an empty row to fill in.
        return $gone + ($block->type === 'links' && $block->items() !== [] ? ['items' => $block->items()] : []) + array_diff_key($block->settings, ['items' => true]) + ['title' => null, 'count' => 'members', 'subgroups' => true] + ($block->type === 'links' ? ['items' => [['label' => null, 'url' => null]]] : []);
    }

    /**
     * What the dialog gives, as it is stored; what it does not show stays (Dashboards::configure()).
     *
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public static function settings(array $data): array
    {
        if (is_array($data['html'] ?? null)) {
            $data['html'] = RichContentRenderer::make(array_filter($data['html'], is_string(...), ARRAY_FILTER_USE_KEY))->toUnsafeHtml(); // made safe by BlockText
        }

        return $data;
    }
}

<?php

namespace App\Filament\Support;

use App\Models\Person;
use App\Models\SavedView;
use App\Support\Audit\Audit;
use App\Support\Lists\ListExport;
use App\Support\Lists\ListTable;
use App\Support\LocalTime;
use App\Support\RequestMemo;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export of what the table shows (AD13) and saved views (AD11) for list pages.
 */
trait ListTools
{
    private const EXPORT_LIMIT = 5000;

    private const PDF_LIMIT = 1000;

    /** @return list<ActionGroup> */
    protected function listTools(): array
    {
        $views = [];
        foreach ($this->savedViews() as $view) {
            $views[] = Action::make('view_'.$view->id)->label($view->name)->icon($view->shared ? 'heroicon-o-users' : 'heroicon-o-bookmark')
                ->action(fn () => $this->applySavedView($view->id));
        }

        return [
            ActionGroup::make([
                ...$views,
                Action::make('save_view')->label(__('lists.save_view'))->icon('heroicon-o-plus')
                    ->schema([
                        TextInput::make('name')->label(__('lists.name'))->required()->maxLength(80),
                        Checkbox::make('shared')->label(__('lists.share_view')),
                    ])
                    ->action(fn (array $data) => $this->saveView(is_scalar($data['name'] ?? null) ? (string) $data['name'] : '', (bool) ($data['shared'] ?? false))),
                Action::make('delete_view')->label(__('lists.delete_view'))->icon('heroicon-o-trash')->color('danger')
                    ->visible(fn () => $this->deletableViews() !== [])
                    ->schema([Select::make('view')->label(__('lists.view'))->options(fn () => $this->deletableViews())->required()])
                    ->action(function (array $data) {
                        $id = is_numeric($data['view'] ?? null) ? (int) $data['view'] : 0;
                        SavedView::query()->whereKey(array_key_exists($id, $this->deletableViews()) ? $id : 0)->delete();
                    }),
            ])->label(__('lists.views'))->icon('heroicon-o-bookmark')->color('gray')->button(),
            ActionGroup::make(array_map(
                fn (string $format) => Action::make('export_'.$format)->label(strtoupper($format))->action(fn () => $this->exportTable($format)),
                ['xlsx', 'csv', 'pdf'],
            ))->label(__('lists.export'))->icon('heroicon-o-arrow-down-tray')->color('gray')->button(),
        ];
    }

    private function viewPage(): string
    {
        return class_basename(static::class);
    }

    private function viewUser(): Person
    {
        $person = auth()->user();

        return $person instanceof Person ? $person : abort(403);
    }

    /** @return iterable<SavedView> */
    private function savedViews(): iterable
    {
        return $this->allViews()->take(30);
    }

    /** @return Collection<int, SavedView> every view the person sees on this page; the buttons of the list ask several times */
    private function allViews(): Collection
    {
        $person = $this->viewUser();

        return RequestMemo::remember('saved_views|'.$person->id.'|'.$this->viewPage(), fn (): Collection => SavedView::visibleTo($person, $this->viewPage())->get());
    }

    /** @return array<int, string> own views; administrators may also delete shared ones */
    private function deletableViews(): array
    {
        $person = $this->viewUser();
        $admin = $person->isAdministrator();

        $views = [];
        foreach ($this->allViews() as $view) {
            if ($view->person_id === $person->id || $admin) {
                $views[$view->id] = $view->name;
            }
        }

        return $views;
    }

    private function saveView(string $name, bool $shared): void
    {
        $columns = [];
        foreach ($this->tableColumns as $column) {
            $columns[$column['name']] = $column['isToggled'];
        }
        SavedView::query()->updateOrCreate(
            ['person_id' => $this->viewUser()->id, 'page' => $this->viewPage(), 'name' => $name],
            ['shared' => $shared, 'state' => ['filters' => $this->tableFilters, 'sort' => $this->tableSort, 'search' => $this->tableSearch, 'columns' => $columns]],
        );
        Notification::make()->title(__('lists.view_saved'))->success()->send();
    }

    private function applySavedView(int $id): void
    {
        $view = SavedView::visibleTo($this->viewUser(), $this->viewPage())->find($id);
        if ($view === null) {
            return;
        }
        $state = $view->state;
        $filters = null;
        if (is_array($state['filters'] ?? null)) {
            $filters = [];
            foreach ($state['filters'] as $key => $value) {
                $filters[(string) $key] = $value;
            }
        }
        $this->tableFilters = $filters;
        $this->tableDeferredFilters = $filters;
        $this->getTableFiltersForm()->fill($filters);
        $this->tableSort = is_string($state['sort'] ?? null) ? $state['sort'] : null;
        $this->tableSearch = is_string($state['search'] ?? null) ? $state['search'] : '';
        $columns = is_array($state['columns'] ?? null) ? $state['columns'] : [];
        foreach ($this->tableColumns as $i => $column) {
            if ($column['isToggleable'] && array_key_exists($column['name'], $columns)) {
                $this->tableColumns[$i]['isToggled'] = (bool) $columns[$column['name']];
            }
        }
        $this->resetPage();
    }

    protected function exportTable(string $format): ?StreamedResponse
    {
        $query = $this->getFilteredSortedTableQuery();
        if ($query === null) {
            return null;
        }
        $limit = $format === 'pdf' ? self::PDF_LIMIT : self::EXPORT_LIMIT;
        $count = (clone $query)->count();
        if ($count > $limit) {
            Notification::make()->title(__('lists.too_many', ['count' => $count, 'limit' => $limit]))->danger()->send();

            return null;
        }
        // A column only for phones (hiddenFrom, G32) repeats what the columns of a computer show: not in the export.
        $shown = $this->getTable()->getVisibleColumns();
        $columns = array_values(array_filter($this->getTable()->getColumns(), fn (Column $c) => (in_array($c, $shown, true) && ($c instanceof TextColumn || $c instanceof IconColumn) && $c->getHiddenFrom() === null)
            || ($c instanceof ExportableColumn && $c->isOnlyInExport())));
        $rows = [];
        foreach ($query->get() as $record) {
            $rows[] = array_map(fn (Column $column) => $this->exportValue($column, $record), $columns);
        }
        $title = self::plain($this->getTitle());
        $list = new ListTable($title, array_map(fn (Column $c) => self::plain($c->getLabel()), $columns), $rows);
        // The area of the page gives the entry its category (Q6): an export of the invoices belongs to the finance.
        $area = self::areaOf(static::getResource());
        Audit::record('table.exported', null, null, ['page' => $this->viewPage(), 'format' => $format, 'rows' => count($rows)] + ($area !== null ? ['area' => $area] : []));
        $content = app(ListExport::class)->render($list, $format);

        return response()->streamDownload(function () use ($content) {
            echo $content;
        }, ListExport::fileName($title.'-'.LocalTime::now()->format('Y-m-d'), $format), ['Content-Type' => ListExport::TYPES[$format], 'Cache-Control' => 'private, no-store']);
    }

    /** The area of the permissions of a resource (AreaAccess), for the category of an export in the audit log (Q6). */
    private static function areaOf(string $resource): ?string
    {
        $area = method_exists($resource, 'area') ? $resource::area() : null;

        return is_string($area) ? $area : null;
    }

    private static function plain(string|Htmlable|null $text): string
    {
        return trim(html_entity_decode(strip_tags($text instanceof Htmlable ? $text->toHtml() : (string) $text), ENT_QUOTES));
    }

    /** A value of a cell as text: a string, a number, HTML as its text; anything else is empty. */
    private static function text(mixed $value): string
    {
        return match (true) {
            $value instanceof Htmlable => $value->toHtml(),
            is_scalar($value), $value instanceof \Stringable => (string) $value,
            default => '',
        };
    }

    private function exportValue(Column $column, Model $record): string
    {
        if ($column instanceof ExportableColumn && ($plain = $column->exportValue($record)) !== null) {
            return $plain; // package 19b: plain text instead of the links shown on the page
        }
        $column->record($record);
        $column->clearCachedState();
        $state = $column->getState();
        if ($column instanceof IconColumn) {
            return (string) __((bool) $state ? 'forms.yes' : 'forms.no');
        }
        $values = [];
        foreach (is_iterable($state) ? $state : [$state] as $item) {
            if ($item !== null && $item !== '') {
                $values[] = html_entity_decode(strip_tags(self::text($column instanceof TextColumn ? $column->formatState($item) : $item)), ENT_QUOTES);
            }
        }

        return trim(implode(', ', array_unique($values)));
    }
}

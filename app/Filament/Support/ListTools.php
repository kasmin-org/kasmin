<?php

namespace App\Filament\Support;

use App\Support\Audit\Audit;
use App\Support\Lists\ListExport;
use App\Support\Lists\ListTable;
use App\Support\LocalTime;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export of what the table shows, for list pages.
 */
trait ListTools
{
    private const EXPORT_LIMIT = 5000;

    private const PDF_LIMIT = 1000;

    /** @return list<ActionGroup> */
    protected function listTools(): array
    {
        return [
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
        // A column only for phones (hiddenFrom) repeats what the columns of a computer show: not in the export.
        $shown = $this->getTable()->getVisibleColumns();
        $columns = array_values(array_filter($this->getTable()->getColumns(), fn (Column $c) => (in_array($c, $shown, true) && ($c instanceof TextColumn || $c instanceof IconColumn) && $c->getHiddenFrom() === null)
            || ($c instanceof ExportableColumn && $c->isOnlyInExport())));
        $rows = [];
        foreach ($query->get() as $record) {
            $rows[] = array_map(fn (Column $column) => $this->exportValue($column, $record), $columns);
        }
        $title = self::plain($this->getTitle());
        $list = new ListTable($title, array_map(fn (Column $c) => self::plain($c->getLabel()), $columns), $rows);
        // The area of the page gives the entry its category: an export of the invoices belongs to the finance.
        $area = self::areaOf(static::getResource());
        Audit::record('table.exported', null, null, ['page' => $this->viewPage(), 'format' => $format, 'rows' => count($rows)] + ($area !== null ? ['area' => $area] : []));
        $content = app(ListExport::class)->render($list, $format);

        return response()->streamDownload(function () use ($content) {
            echo $content;
        }, ListExport::fileName($title.'-'.LocalTime::now()->format('Y-m-d'), $format), ['Content-Type' => ListExport::TYPES[$format], 'Cache-Control' => 'private, no-store']);
    }

    /** The area of the permissions of a resource (AreaAccess), for the category of an export in the audit log. */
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
            return $plain; // Plain text instead of the links shown on the page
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

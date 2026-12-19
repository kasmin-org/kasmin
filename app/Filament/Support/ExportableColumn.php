<?php

namespace App\Filament\Support;

use Closure;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;

/**
 * Package 19b: a text column that shows HTML on the page (links, a list to unfold) and gives plain text to the export of the
 * list (ListTools), e.g. the accounts of a booking as "Bank, Cash" instead of the text of the links.
 */
class ExportableColumn extends TextColumn
{
    protected ?Closure $exportUsing = null;

    protected bool $onlyInExport = false;

    public function exportUsing(Closure $callback): static
    {
        $this->exportUsing = $callback;

        return $this;
    }

    /** Not on the page, but in the export: what the page shows in another way, e.g. the indentation of the groups (N11). */
    public function onlyInExport(): static
    {
        $this->onlyInExport = true;

        return $this->hidden();
    }

    public function isOnlyInExport(): bool
    {
        return $this->onlyInExport;
    }

    /** The text of the export for a record, null for the usual one (the state as shown, without HTML). */
    public function exportValue(Model $record): ?string
    {
        if ($this->exportUsing === null) {
            return null;
        }
        $value = $this->evaluate($this->exportUsing, ['record' => $record], [Model::class => $record, $record::class => $record]);

        return is_scalar($value) ? (string) $value : null;
    }
}

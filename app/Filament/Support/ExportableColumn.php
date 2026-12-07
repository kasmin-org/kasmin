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

    public function exportUsing(Closure $callback): static
    {
        $this->exportUsing = $callback;

        return $this;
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

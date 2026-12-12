<?php

namespace App\Filament\Support\Switches;

use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\On;

/**
 * Package N5: "Undo" of a switch in a column of this list (SwitchColumn). The token names what is undone, kept on the
 * server; undone through the same checks as a click (may edit the record, the rules of the model).
 */
trait UndoesSwitchColumns
{
    #[On('kasmin-undo')]
    public function undoSwitchColumn(string $token): void
    {
        $entry = Undo::take(static::class, $token);
        $model = $entry['model'] ?? null;
        $resource = $entry['resource'] ?? null;
        $column = $entry['column'] ?? null;
        if (! is_string($model) || ! is_subclass_of($model, Model::class) || ! is_string($resource) || ! is_subclass_of($resource, Resource::class) || ! is_string($column)) {
            return;
        }
        // N7: a resource whose list shows more than the model's own query (the fixed fields of the person fields) names it.
        $query = method_exists($resource, 'switchQuery') ? $resource::switchQuery() : null;
        $record = ($query instanceof Builder ? $query : $model::query())->find($entry['id'] ?? null);
        if ($record instanceof Model) {
            SwitchColumn::apply($resource, $record, $column, ($entry['on'] ?? false) === true, null, ($entry['kind'] ?? null) === 'required' ? 'required' : 'active', undo: true);
        }
    }
}

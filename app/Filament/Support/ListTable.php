<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Every list of the administration (bound in the container, ListDefaults): an empty one says why it is empty (N11). "No person yet",
 * with the button to add the first one, only when there is none – not when the search or the filters leave nobody over; then it says
 * so, and one click shows everything again.
 */
class ListTable extends Table
{
    private ?bool $hidesEverything = null;

    /** Whether there are records that the search or the filters leave out. Asked only for an empty list. */
    private function hidesEverything(): bool
    {
        return $this->hidesEverything ??= $this->getQuery()?->exists() ?? false;
    }

    public function getEmptyStateHeading(): string|Htmlable
    {
        return $this->hidesEverything() ? (string) __('lists.nothing_fits') : parent::getEmptyStateHeading();
    }

    public function getEmptyStateDescription(): string|Htmlable|null
    {
        return $this->hidesEverything() ? null : parent::getEmptyStateDescription();
    }

    /** @return array<Action|ActionGroup> */
    public function getEmptyStateActions(): array
    {
        return $this->hidesEverything()
            ? [Action::make('show_all')->label(__('lists.show_all'))->color('gray')->alpineClickHandler('$wire.removeTableFilters()')->table($this)]
            : parent::getEmptyStateActions();
    }
}

<?php

namespace App\Filament\Support;

use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\HtmlString;

/**
 * A yes/no column where "no" is the normal case (G30, package N9c): "yes" is a neutral grey badge, "no" leaves the cell empty.
 * Filament's boolean icon column showed a red X in every row – the colour of an error for a normal state, and the meaning only
 * by colour and symbol. The empty cell still says "No" to screen readers (and to the export, which takes the text), so a
 * clickable row has no link without a name.
 */
final class FlagColumn
{
    /** @param  string|null  $badge  the text of the badge; default "Yes" */
    public static function make(string $name, string $label, ?string $badge = null): TextColumn
    {
        return TextColumn::make($name)->label($label)
            ->formatStateUsing(fn (mixed $state) => (bool) $state
                ? ($badge ?? (string) __('forms.yes'))
                : new HtmlString('<span class="sr-only">'.e((string) __('forms.no')).'</span>'))
            ->badge(fn (mixed $state) => (bool) $state)
            ->color('gray');
    }
}

<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Support\Enums\Width;
use Filament\Tables\Table;
use Illuminate\Support\Js;

use function Filament\Support\get_model_label;

/**
 * What every list of the administration does the same way:
 *
 * - Search, filters and sorting stay for the session – after reloading the page or coming back to the list.
 * - "Reset" of the filters is neutral grey, not red like a deletion; the number at the filter button only shows while
 *   filters are on (the theme hides it at 0, `data-active-filters`).
 * - The button of the bulk actions names how many records are selected ("Actions for 3 people"), and its menu is wide
 *   enough for the longest entry (24 rem; the theme lets an entry wrap instead of cutting it off).
 */
final class ListDefaults
{
    public static function configure(): void
    {
        app()->bind(Table::class, ListTable::class); // An empty list says whether search and filters hide everything
        Table::configureUsing(fn (Table $table) => self::table($table));
        BulkActionGroup::configureUsing(fn (BulkActionGroup $group) => self::bulkGroup($group));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->persistSearchInSession()
            ->persistFiltersInSession()
            ->persistSortInSession()
            ->filtersResetAction(fn (Action $action) => $action->color('gray'))
            ->filtersTriggerAction(fn (Action $action) => $action->extraAttributes(
                fn (): array => ['data-active-filters' => (string) $table->getActiveFiltersCount()],
                merge: true,
            ));
    }

    public static function bulkGroup(BulkActionGroup $group): BulkActionGroup
    {
        return $group->extraAttributes(fn (?Table $table) => self::bulkAttributes($table), merge: true)
            ->dropdownWidth(Width::Small);
    }

    /**
     * "Actions for 3 people": the browser counts the selection (Filament's table keeps it there), so Alpine writes the label
     * into the button (its text, else its name) whenever the selection changes; before that it says "Bulk actions". The text
     * goes in as text (textContent), never as HTML.
     *
     * @return array<string, string>
     */
    public static function bulkAttributes(?Table $table): array
    {
        $pattern = self::bulkPattern($table);
        $locale = str_replace('_', '-', app()->getLocale());
        $label = 'getSelectedRecordsCountLabel('.Js::from($pattern)->toHtml().', '.Js::from($locale)->toHtml().')';

        return [
            // Filament prints the extra attributes of a group as they are: the pattern escaped here, the script only with Js::from.
            'data-bulk-label' => e($pattern),
            // Again when the selection changes ($effect) and when Livewire puts back the text of the server (sorting, paging).
            'x-init' => 'const apply = () => { if (! getSelectedRecordsCount()) { return } const label = '.$label.'; '
                .'if ($el.getAttribute(\'aria-label\') !== label) { $el.setAttribute(\'aria-label\', label) } '
                .'const text = [...$el.childNodes].find((node) => node.nodeType === 3 && node.textContent.trim() !== \'\'); '
                .'if (text && text.textContent !== label) { text.textContent = label } }; '
                .'$el._kasminBulkLabel = apply; new MutationObserver(apply).observe($el, { childList: true, characterData: true, subtree: true, attributes: true, attributeFilter: [\'aria-label\'] })',
            'x-effect' => '$el._kasminBulkLabel && $el._kasminBulkLabel()',
        ];
    }

    /**
     * A button that names the number of the selection, e.g. "Change 3" from the pattern "Change 1|Change :count": the
     * same counting as the group of the bulk actions.
     *
     * @return array<string, string>
     */
    public static function countingAttributes(string $pattern): array
    {
        $locale = str_replace('_', '-', app()->getLocale());
        $label = 'getSelectedRecordsCountLabel('.Js::from($pattern)->toHtml().', '.Js::from($locale)->toHtml().')';

        return [
            'data-bulk-label' => e($pattern),
            'x-init' => 'const apply = () => { if (! getSelectedRecordsCount()) { return } const label = '.$label.'; '
                .'if ($el.getAttribute(\'aria-label\') !== label) { $el.setAttribute(\'aria-label\', label) } '
                .'const text = [...$el.querySelectorAll(\'span\'), $el].flatMap((n) => [...n.childNodes]).find((node) => node.nodeType === 3 && node.textContent.trim() !== \'\'); '
                .'if (text && text.textContent.trim() !== label) { text.textContent = label } }; '
                .'$el._kasminBulkLabel = apply; new MutationObserver(apply).observe($el, { childList: true, characterData: true, subtree: true, attributes: true, attributeFilter: [\'aria-label\'] })',
            'x-effect' => '$el._kasminBulkLabel && $el._kasminBulkLabel()',
        ];
    }

    /** The pattern of the label, e.g. "Actions for 1 person|Actions for :count people" (:count is filled in by the browser). */
    public static function bulkPattern(?Table $table): string
    {
        // A table without a label of its own (Filament takes the English class name) counts "entries".
        $model = $table?->getModel();
        $named = $table !== null && ($model === null || $table->getModelLabel() !== get_model_label($model));
        $one = $named ? self::inSentence($table->getModelLabel()) : (string) __('lists.bulk_record');
        $many = $named ? self::inSentence($table->getPluralModelLabel()) : (string) __('lists.bulk_records');

        return (string) __('lists.bulk_actions_for', ['one' => $one, 'many' => $many]);
    }

    /** A label as a word in a sentence: English nouns small ("3 people"), German ones and abbreviations ("API token") as they are. */
    private static function inSentence(string $label): string
    {
        if (app()->getLocale() !== 'en' || preg_match('/^\p{Lu}{2}/u', $label) === 1) {
            return $label;
        }

        return mb_strtolower(mb_substr($label, 0, 1)).mb_substr($label, 1);
    }
}

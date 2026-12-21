<?php

namespace App\Filament\Support;

use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Size;
use Livewire\Component as Livewire;

/**
 * Functions of a form that few records need come with a button below the form; what is filled in is always shown.
 *
 *   Add more functions            ┌ Bus ───────────── Remove ┐
 *   [+ Bus]             ──────►   │ Seats on the bus [ 50 ]  │   ──────►   Remove empties the fields (and asks before, when
 *                                 └──────────────────────────┘             something is entered); saving stores them as empty
 *
 * Which functions are open is known to the form only: in the database a function is there when its fields are filled. So templates
 * and copies show theirs by themselves, and a hidden field never holds anything – it could not be seen, and could not be corrected.
 */
final class MoreFunctions
{
    /**
     * @param  string  $name  name of the field that holds the open functions; never saved
     * @param  list<FormFunction>  $functions
     * @param  Closure  $mayEdit  whether the person may change them, with the utilities of a field; a function can have its own rule
     * @return list<Component>
     */
    public static function make(string $name, array $functions, Closure $mayEdit): array
    {
        $available = fn (FormFunction $function, Component $component): bool => $function->available === null || ($function->available)(self::reader($component));
        // Added with the button, a function stays open while the form has a basis for it (the fee it belongs to is switched off: it closes);
        // what is filled in is always shown.
        $open = fn (FormFunction $function, Component $component): bool => (in_array($function->key, self::opened($name, self::reader($component)), true) && $available($function, $component))
            || self::filled($function, self::reader($component));
        $may = fn (FormFunction $function, ?Component $component): bool => $component?->evaluate($function->mayEdit ?? $mayEdit) === true;
        $offered = fn (FormFunction $function, ?Component $component): bool => $component !== null && ! $open($function, $component) && $available($function, $component) && $may($function, $component);
        $components = [];
        foreach ($functions as $function) {
            // A list in a function (prices) is saved also while the function is closed: removing the function emptied it, and saving takes its lines out.
            $components[] = Section::make($function->label)->extraAttributes(['data-function' => $function->key])->columnSpanFull()->columns(['md' => 2])->saveRelationshipsWhenHidden()
                ->visible(fn (Section $component): bool => $open($function, $component))->disabled(fn (Section $component): bool => ! $may($function, $component))
                ->headerActions([self::remove($name, $function)->visible(fn (Action $action): bool => $may($function, $action->getSchemaComponent()))])
                ->schema($function->fields);
            foreach ($function->empty as $field => $value) {
                // Not open: stored as empty, without the rules of the field – only by who may change it.
                $components[] = Hidden::make($field)->visible(fn (Hidden $component): bool => ! $open($function, $component))->dehydrated(fn (Hidden $component): bool => $may($function, $component))
                    ->dehydrateStateUsing(fn () => $value);
            }
        }
        $components[] = Section::make(__('admin.functions.add'))->extraAttributes(['data-more-functions' => true])->columnSpanFull()->compact()->secondary()
            ->visible(fn (Section $component): bool => array_filter($functions, fn (FormFunction $function): bool => $offered($function, $component)) !== [])
            ->schema([Actions::make(array_map(fn (FormFunction $function): Action => self::add($name, $function)->visible(fn (Action $action): bool => $offered($function, $action->getSchemaComponent())), $functions))]);
        // Last, when the other fields have their values: what is filled stays open, also while a field is emptied to type something else.
        $components[] = Hidden::make($name)->dehydrated(false)->afterStateHydrated(fn (Hidden $component) => $component->state(self::keys($functions, fn (FormFunction $function): bool => self::filled($function, self::reader($component)))));

        return $components;
    }

    /**
     * Reads the fields next to a component as they stand in the form. Whether a function is open is asked hundreds of times while a page is
     * drawn, for every field and every check of it: Get would search all fields of the form each time.
     *
     * @return Closure(string): mixed
     */
    private static function reader(Component $component): Closure
    {
        return fn (string $field): mixed => data_get($component->getLivewire(), $component->resolveRelativeStatePath($field));
    }

    private static function add(string $name, FormFunction $function): Action
    {
        return Action::make('add_'.$function->key)->label($function->label)->icon('heroicon-m-plus')->color('gray')->button()
            ->extraAttributes(['aria-label' => __('admin.functions.add_one', ['name' => $function->label]), 'data-add-function' => $function->key])
            ->action(function (Get $get, Set $set, Livewire $livewire) use ($name, $function): void {
                foreach ($function->start as $field => $value) {
                    $set($field, $value);
                }
                $set($name, array_values(array_unique([...self::opened($name, $get), $function->key])));
                self::focus($livewire, "[data-function=\"{$function->key}\"]");
            });
    }

    private static function remove(string $name, FormFunction $function): Action
    {
        return Action::make('remove_'.$function->key)->label(__('admin.functions.remove'))->icon('heroicon-m-x-mark')->color('gray')->button()->size(Size::Small)
            ->extraAttributes(['aria-label' => __('admin.functions.remove_one', ['name' => $function->label])])
            ->requiresConfirmation(fn (Get $get): bool => self::filled($function, $get))
            ->modalHeading(__('admin.functions.remove_heading', ['name' => $function->label]))->modalDescription(__('admin.functions.remove_hint'))
            ->action(function (Get $get, Set $set, Livewire $livewire) use ($name, $function): void {
                foreach ($function->empty as $field => $value) {
                    $set($field, is_string($value) ? $value : null);
                }
                if ($function->clear !== null) {
                    ($function->clear)($get, $set);
                }
                $set($name, array_values(array_diff(self::opened($name, $get), [$function->key])));
                self::focus($livewire, "[data-add-function=\"{$function->key}\"]", self: true);
            });
    }

    /** @return list<string> the keys of the functions that are open */
    private static function opened(string $name, callable $get): array
    {
        $open = $get($name);

        return is_array($open) ? array_values(array_filter($open, is_string(...))) : [];
    }

    /** Whether something is entered for the function: one of its fields is not as it is without the function. */
    private static function filled(FormFunction $function, callable $get): bool
    {
        if ($function->filled !== null) {
            return ($function->filled)($get);
        }
        foreach ($function->empty as $field => $value) {
            $state = $get($field);
            if (filled($state) && $state !== $value && (! is_numeric($state) || (float) $state !== (float) $value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<FormFunction>  $functions
     * @param  callable(FormFunction): bool  $filter
     * @return list<string>
     */
    private static function keys(array $functions, callable $filter): array
    {
        return array_values(array_map(fn (FormFunction $function): string => $function->key, array_filter($functions, $filter)));
    }

    /** The keyboard goes on where something has changed: to the first field of the function, or to the button that adds it again. */
    private static function focus(Livewire $livewire, string $selector, bool $self = false): void
    {
        $target = $self ? $selector : $selector.' :is(input, select, textarea):not([type="hidden"])';
        $livewire->js('requestAnimationFrame(() => setTimeout(() => document.querySelector('.json_encode($target, JSON_THROW_ON_ERROR).')?.focus(), 50))');
    }
}

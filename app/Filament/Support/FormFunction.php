<?php

namespace App\Filament\Support;

use Closure;
use Filament\Schemas\Components\Component;

/** One function of a form that few records need (MoreFunctions), e.g. the bus of an event. */
final readonly class FormFunction
{
    /**
     * @param  list<Component>  $fields
     * @param  array<string, int|string|null>  $empty  the fields with what is stored without the function; the function is filled when one of them has something else
     * @param  array<string, int|string|null>  $start  what the fields begin with when the function is added
     * @param  (Closure(callable): bool)|null  $available  whether the form has a basis for the function; gets a reader of its fields; asked often, so no query here that is not remembered
     * @param  (Closure(callable): bool)|null  $filled  for fields elsewhere in the form, in place of $empty; gets a reader of its fields, asked often as well
     * @param  (Closure(callable, callable): void)|null  $clear  empties such fields; gets $get and $set
     * @param  Closure|null  $mayEdit  who may change it, when that is not who may change the functions next to it (MoreFunctions::make())
     */
    public function __construct(
        public string $key,
        public string $label,
        public array $fields,
        public array $empty = [],
        public array $start = [],
        public ?Closure $available = null,
        public ?Closure $filled = null,
        public ?Closure $clear = null,
        public ?Closure $mayEdit = null,
    ) {}
}

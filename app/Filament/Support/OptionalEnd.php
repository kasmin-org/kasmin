<?php

namespace App\Filament\Support;

use Closure;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/**
 * Something that may or may not end (or happen): a check box, its value to the right of it (below it on a phone) and,
 * without the tick, one sentence about what holds instead – an empty field never stands for something on its own.
 *
 * What is stored does not change: without the tick the value of "no end" (null, '0' or '') is saved, whatever still stands
 * in the hidden field; ticking it again in the open form brings the typed value back. With the tick the value is required.
 * The tick itself is not saved, it is read from the value when the form is filled.
 */
final class OptionalEnd
{
    /** The state of the tick beside the field $name. */
    public static function flag(string $name): string
    {
        return $name.'_limited';
    }

    public static function ticked(Get $get, string $name): bool
    {
        return filter_var($get(self::flag($name)), FILTER_VALIDATE_BOOL);
    }

    /**
     * @param  Field  $value  the date, time or number, with its rules
     * @param  string  $label  of the check box; also names the value in messages
     * @param  string  $without  what holds without the tick
     * @param  string|null  $none  what is stored without the tick
     * @param  mixed  $proposal  what the field offers when it is ticked and nothing was stored (settings)
     * @param  (Closure(mixed): bool)|null  $isSet  whether a stored value is an end; default: neither empty nor 0
     * @param  bool  $warn  the sentence in the colour of warnings: access without an end
     * @param  array{0: string, 1: string}|null  $hint  icon and text of a hint at the check box
     */
    public static function make(Field $value, string $label, string $without, ?string $none = null, mixed $proposal = null, ?Closure $isSet = null, bool $warn = false, ?array $hint = null): Group
    {
        $name = $value->getName();
        $box = Checkbox::make(self::flag($name))->label($label)->live()->dehydrated(false)
            ->extraFieldWrapperAttributes(['style' => 'padding-block:.5rem'], merge: true);
        if ($hint !== null) {
            $box->hintIcon($hint[0], tooltip: $hint[1]);
        }
        $sentence = Text::make($without)->visible(fn (Get $get): bool => ! self::ticked($get, $name))
            ->extraAttributes(['data-without-end' => $name, 'style' => 'padding-block:.5rem'.($warn ? ';color:var(--kasmin-warn);font-weight:600' : '')]);

        return self::build($box, $value, $label, $sentence, $none, $proposal, $isSet);
    }

    /**
     * The same as a choice of two, where without a value another rule applies that is worth naming as a choice: "until the
     * start of the event" or "until another time", with the value beside it.
     *
     * @param  Field  $value  the date or time, with its rules
     * @param  (Closure(mixed, Get): bool)|null  $isSet  whether the stored value differs from the rule
     */
    public static function choice(Field $value, string $label, string $rule, string $other, ?Closure $isSet = null): Group
    {
        $name = $value->getName();
        $choice = Radio::make(self::flag($name))->label($label)->options(['0' => $rule, '1' => $other])->live()->dehydrated(false);

        return self::build($choice, $value, $label, null, null, null, $isSet, radio: true);
    }

    private static function build(Field $box, Field $value, string $label, ?Component $sentence, ?string $none, mixed $proposal, ?Closure $isSet, bool $radio = false): Group
    {
        $name = $value->getName();
        // The messages the field has already, as they were given: some need the record, which is not there yet.
        /** @var array<string, string|Closure> $own */
        $own = (fn (): array => $this->validationMessages)->call($value);
        $value->label($label)->hiddenLabel()
            ->visible(fn (Get $get): bool => self::ticked($get, $name))
            ->required(fn (Get $get): bool => self::ticked($get, $name))
            ->validationMessages(['min' => (string) __('admin.optional.min', ['field' => $label]), ...$own,
                'required' => (string) __($radio ? 'admin.optional.required_choice' : 'admin.optional.required', ['field' => $label])])
            ->extraFieldWrapperAttributes(['style' => 'width:16rem;max-width:100%'.($radio ? ';align-self:flex-end' : '')], merge: true);
        // Stands for the value while it is hidden: the same state, saved as "no end". The typed value stays in the form.
        $without = Hidden::make($name)->key($name.'-without-end')->visible(fn (Get $get): bool => ! self::ticked($get, $name))
            ->dehydrateStateUsing(fn (): ?string => $none);

        return Group::make([
            Flex::make([$box->grow(false), $value->grow(false), ...($sentence === null ? [] : [$sentence])])->from('sm'),
            $without,
        ])->columnSpanFull()->afterStateHydrated(function (Get $get, Set $set) use ($name, $proposal, $isSet, $radio): void {
            $stored = $get($name);
            $has = $isSet !== null ? (bool) app()->call($isSet, ['value' => $stored, 'get' => $get]) : filled($stored) && trim(is_scalar($stored) ? (string) $stored : 'x') !== '0';
            $set(self::flag($name), $radio ? ($has ? '1' : '0') : $has);
            if (! $has && $proposal !== null) {
                $set($name, $proposal);
            }
        });
    }
}

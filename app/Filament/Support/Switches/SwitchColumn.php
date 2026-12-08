<?php

namespace App\Filament\Support\Switches;

use Closure;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\ToggleColumn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Package N5: a column "Active" (or "Required") of a list as a switch – one click, saved at once, "Saved" with "Undo".
 * Only for those who may edit the record (the resource's canEdit(), asked again on the server for every click); the
 * change goes through the model like the form, so the audit log (Auditable) and the rules of the model (e.g. the
 * sign-up form of the newsletter stays active) hold as well. $confirm names a dialog before switching off (e.g. a public
 * form with open submissions): it returns the text, or null when none is needed; the page then offers the action
 * "confirmSwitchOff". The page undoes with UndoesSwitchColumns.
 */
final class SwitchColumn
{
    /**
     * @param  class-string<\Filament\Resources\Resource>  $resource
     * @param  Closure|null  $name  the name of the record in the notification (gets the record)
     * @param  Closure|null  $confirm  the question before switching off, or null (gets the record)
     * @param  Closure|null  $allowed  whether this record's switch may be flipped at all (gets the record)  whether this record's switch may be flipped at all (e.g. not for automatic numbers)
     */
    public static function make(string $column, string $label, string $resource, ?Closure $name = null, ?Closure $confirm = null, string $kind = 'active', ?Closure $allowed = null): ToggleColumn
    {
        $may = fn (Model $record): bool => self::mayEdit($resource, $record) && ($allowed === null || $allowed($record) === true);

        return ToggleColumn::make($column)->label($label)
            ->authorize(fn (Model $record) => $may($record))
            ->updateStateUsing(function (Model $record, mixed $state, HasActions $livewire) use ($column, $resource, $name, $confirm, $kind, $may) {
                abort_unless($may($record), 403);
                $on = (bool) $state;
                if (! $on && $confirm !== null && is_string($confirm($record))) {
                    $livewire->mountAction('confirmSwitchOff', ['record' => $record->getKey(), 'column' => $column]);

                    return (bool) $record->getAttribute($column);
                }
                self::apply($resource, $record, $column, $on, $name, $kind, owner: $livewire::class);

                return (bool) $record->getAttribute($column);
            });
    }

    /**
     * Whether the person may flip the switch: the resource's canEdit(), or its canSwitch() where records are changed
     * through an action of its own (e.g. organisations).
     *
     * @param  class-string<\Filament\Resources\Resource>  $resource
     */
    public static function mayEdit(string $resource, Model $record): bool
    {
        return method_exists($resource, 'canSwitch') ? (bool) $resource::canSwitch($record) : $resource::canEdit($record);
    }

    /**
     * Switches the column of the record through the model, with "Saved" and "Undo"; refused by a rule, the reason stays
     * until it is closed.
     *
     * @param  class-string<\Filament\Resources\Resource>  $resource
     * @param  Closure|null  $name  the name of the record in the notification (gets the record)
     */
    public static function apply(string $resource, Model $record, string $column, bool $on, ?Closure $name = null, string $kind = 'active', bool $undo = false, ?string $owner = null): bool
    {
        abort_unless(self::mayEdit($resource, $record), 403);
        $before = (bool) $record->getAttribute($column);
        if ($before === $on) {
            return true;
        }
        try {
            if (method_exists($resource, 'switchColumn')) {
                $resource::switchColumn($record, $column, $on); // a resource whose records change through a service
            } else {
                $record->setAttribute($column, $on);
                $record->save();
            }
        } catch (ValidationException $e) {
            $record->setAttribute($column, $before);
            $first = collect($e->errors())->flatten()->first();
            Notification::make()->title(__('switches.refused'))->body(is_string($first) ? $first : $e->getMessage())->danger()->send();

            return false;
        } catch (RuntimeException $e) {
            $record->setAttribute($column, $before);
            Notification::make()->title(__('switches.refused'))->body($e->getMessage())->danger()->send();

            return false;
        }
        $label = $name !== null ? $name($record) : ($record->getAttribute('name') ?? $record->getKey());
        $label = is_scalar($label) ? (string) $label : '';
        $title = __('switches.column.'.($kind === 'required' ? 'required_' : '').($on ? 'on' : 'off'), ['name' => $label]);
        if ($undo || $owner === null) {
            Notification::make()->title($undo ? __('switches.undone') : $title)->success()->send();
        } else {
            Undo::saved($title, Undo::remember($owner, ['resource' => $resource, 'model' => $record::class, 'id' => $record->getKey(), 'column' => $column, 'on' => $before, 'kind' => $kind]));
        }

        return true;
    }
}

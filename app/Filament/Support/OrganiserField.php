<?php

namespace App\Filament\Support;

use App\Support\Events\Organisers;

/**
 * The field "Organiser" of an event (V14): a search for any person for administrators and whoever may edit all events; for
 * everybody else it shows the organiser and cannot be changed – a new event gets the person itself (App\Support\Events\Organisers).
 */
final class OrganiserField
{
    public static function make(): PersonPicker
    {
        return PersonPicker::make('organiser_id')->label(__('calendar.organiser.label'))->fullAccessIn(['events'])
            ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('calendar.organiser.hint'))
            ->disabled(fn () => ! Organisers::currentMayChooseAnyone())
            ->default(fn () => Organisers::currentMayChooseAnyone() ? null : auth()->id());
    }
}

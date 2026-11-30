<?php

namespace App\Filament\Support;

use App\Models\Person;
use App\Support\Events\Organisers;
use Filament\Forms\Components\Select;

/**
 * The field "Organiser" of an event (V14): a search for any person for administrators and whoever may edit all events; for
 * everybody else it shows the organiser and cannot be changed – a new event gets the person itself (App\Support\Events\Organisers).
 */
final class OrganiserField
{
    public static function make(): Select
    {
        return Select::make('organiser_id')->label(__('calendar.organiser.label'))->searchable()
            ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('calendar.organiser.hint'))
            ->disabled(fn () => ! Organisers::currentMayChooseAnyone())
            ->default(fn () => Organisers::currentMayChooseAnyone() ? null : auth()->id())
            ->getSearchResultsUsing(fn (string $search) => Person::query()->whereNull('anonymised_at')
                ->where(fn ($q) => $q->where('last_name', 'like', "%{$search}%")->orWhere('first_name', 'like', "%{$search}%"))
                ->orderBy('last_name')->orderBy('first_name')->limit(30)->get()->mapWithKeys(fn (Person $p) => [$p->id => $p->fullName()])->all())
            ->getOptionLabelUsing(fn ($value) => Person::query()->whereKey((int) $value)->first()?->fullName());
    }
}

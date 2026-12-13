<?php

namespace App\Filament\Resources\Events\Pages;

use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\Events\RelationManagers\FlatRatesRelationManager;
use App\Filament\Support\RecurrenceActions;
use App\Filament\Support\ReturnsToView;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditEvent extends EditRecord
{
    use ReturnsToView;

    protected static string $resource = EventResource::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedPencilSquare;

    /** G26: in the sub-navigation of the event (registrations · edit · schedule · groups). */
    public static function getNavigationLabel(): string
    {
        return __('admin.event.edit_tab');
    }

    /**
     * G5: the actions that change much – cancel the event, delete it – are in "More actions", not as two red buttons above
     * the form; schedule and groups are in the sub-navigation (G26).
     */
    protected function getHeaderActions(): array
    {
        $actions = RecurrenceActions::forEvent($this); // V14: recurring dates and cancelling
        $danger = ['cancel_event', 'reinstate_event'];

        return [
            ...array_values(array_filter($actions, fn ($a) => ! in_array($a->getName(), $danger, true))),
            ActionGroup::make([
                ...array_values(array_filter($actions, fn ($a) => in_array($a->getName(), $danger, true))),
                DeleteAction::make(),
            ])->label(__('admin.more_actions'))->icon('heroicon-m-ellipsis-vertical')->button()->color('gray'),
        ];
    }

    /** G26: the registrations and the waiting list have their own page; here only what belongs to the settings of the event. */
    public function getRelationManagers(): array
    {
        return array_values(array_filter(parent::getRelationManagers(), fn (mixed $manager) => $manager === FlatRatesRelationManager::class));
    }
}

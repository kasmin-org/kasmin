<?php

namespace App\Filament\Resources\Events\Pages;

use App\Filament\Resources\Events\EventResource;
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

    /** In the sub-navigation of the event (registrations · edit · schedule · groups). */
    public static function getNavigationLabel(): string
    {
        return __('admin.event.edit_tab');
    }

    /**
     * The actions that change much – cancel the event, delete it – are in "More actions", not as two red buttons above
     * the form; schedule and groups are in the sub-navigation.
     */
    protected function getHeaderActions(): array
    {
        $actions = RecurrenceActions::forEvent($this); // Recurring dates and cancelling
        $danger = ['cancel_event', 'reinstate_event'];

        return [
            ...array_values(array_filter($actions, fn ($a) => ! in_array($a->getName(), $danger, true))),
            ActionGroup::make([
                ...array_values(array_filter($actions, fn ($a) => in_array($a->getName(), $danger, true))),
                DeleteAction::make(),
            ])->label(__('admin.more_actions'))->icon('heroicon-m-ellipsis-vertical')->button()->color('gray'),
        ];
    }

    /** The registrations and the waitlist have their own page. */
    public function getRelationManagers(): array
    {
        return [];
    }
}

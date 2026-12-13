<?php

namespace App\Filament\Resources\Events\Pages;

use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\Events\RelationManagers\ParticipationsRelationManager;
use App\Filament\Resources\Events\RelationManagers\WaitlistRelationManager;
use App\Models\Event;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * G26 (GUI review 12/2026): the registrations of an event on a page of their own – the most frequent task (look at the
 * registrations, register somebody, the waiting list) one click from the list of events and the dashboard, no longer
 * below the whole form. Shows only the lists of registrations and of the waiting list; who may open the event sees it.
 */
class EventRegistrations extends ViewRecord
{
    protected static string $resource = EventResource::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    public static function getNavigationLabel(): string
    {
        return __('admin.event.participants');
    }

    public function getTitle(): string|Htmlable
    {
        $record = $this->getRecord();

        return __('admin.event.participants').': '.($record instanceof Event ? $record->title : '');
    }

    public function getBreadcrumb(): string
    {
        return __('admin.event.participants');
    }

    /** No form: the data of the event is not needed here (and not sent to the browser). */
    protected function fillForm(): void {}

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([$this->getRelationManagersContentComponent()]);
    }

    public function getRelationManagers(): array
    {
        return array_values(array_filter(parent::getRelationManagers(), fn (mixed $manager) => in_array($manager, [ParticipationsRelationManager::class, WaitlistRelationManager::class], true)));
    }
}

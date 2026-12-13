<?php

namespace App\Filament\Resources\People\Pages;

use App\Filament\Resources\People\PersonResource;
use App\Filament\Support\CalendarLinkAction;
use App\Filament\Support\LoginActions;
use App\Filament\Support\NewsletterAction;
use App\Filament\Support\RelationTabsAsSelect;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Auth\Permissions;
use App\Support\Auth\PortalPerson;
use App\Support\Privacy\DataExport;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewPerson extends ViewRecord
{
    use RelationTabsAsSelect; // G34: the tabs below the person as a select list on a phone

    protected static string $resource = PersonResource::class;

    private function person(): Person
    {
        /** @var Person $person */
        $person = $this->getRecord();

        return $person;
    }

    protected function getHeaderActions(): array
    {
        return [
            // Read-only preview of the portal as this person sees it (AD25), logged.
            Action::make('view_as')->label(__('portal.view_as'))->icon('heroicon-o-eye')->color('gray')
                ->visible(fn () => auth()->user() instanceof Person && PortalPerson::mayPreview(auth()->user()) && $this->getRecord() instanceof Person && $this->getRecord()->getAttribute('anonymised_at') === null)
                ->requiresConfirmation()->modalDescription(__('portal.view_as_hint'))
                ->action(function () {
                    /** @var Person $person */
                    $person = $this->getRecord();
                    session()->put(PortalPerson::SESSION_KEY, $person->id);
                    Audit::record('portal.view_as_started', $person);
                    $this->redirect(route('portal'));
                }),
            NewsletterAction::make(), // R26
            CalendarLinkAction::make(), // V14: end the link of the personal calendar feed
            Action::make('timeline')->label(__('people.timeline'))->icon('heroicon-o-clock')->color('gray')->url(fn () => PersonResource::getUrl('timeline', ['record' => $this->getRecord()])),
            // Login link, links in mails, child before the minimum age, emergency lock (0.34).
            ...LoginActions::all(),
            Action::make('export')->label(__('portal.export'))->icon('heroicon-o-arrow-down-tray')->color('gray')->requiresConfirmation()
                ->visible(fn () => Permissions::administrator() && $this->person()->getAttribute('anonymised_at') === null)
                ->action(function () {
                    $person = $this->person();
                    Audit::record('privacy.data_exported', $person, null, ['source' => 'admin']);
                    $json = (string) json_encode(app(DataExport::class)->for($person), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                    return response()->streamDownload(function () use ($json) {
                        echo $json;
                    }, 'kasmin-data-'.$person->id.'.json', ['Content-Type' => 'application/json', 'Cache-Control' => 'private, no-store']);
                }),
            EditAction::make(),
        ];
    }
}

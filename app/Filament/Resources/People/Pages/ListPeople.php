<?php

namespace App\Filament\Resources\People\Pages;

use App\Filament\Resources\People\PersonResource;
use App\Filament\Support\ListTools;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Livewire\Attributes\Session;

class ListPeople extends ListRecords
{
    use ListTools;

    protected static string $resource = PersonResource::class;

    /** Whether people who only get the newsletter are shown as well (NewsletterColumns). */
    #[Session]
    public bool $newsletterOnly = false;

    public function updatedNewsletterOnly(): void
    {
        $this->resetPage();
    }

    protected function getHeaderActions(): array
    {
        return [...$this->listTools(),
            CreateAction::make(),
        ];
    }
}

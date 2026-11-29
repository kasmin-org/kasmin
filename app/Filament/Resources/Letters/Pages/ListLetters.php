<?php

namespace App\Filament\Resources\Letters\Pages;

use App\Filament\Resources\Letters\LetterResource;
use Filament\Actions\Action;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\ListRecords;

class ListLetters extends ListRecords
{
    protected static string $resource = LetterResource::class;

    public function getSubheading(): ?string
    {
        return (string) __('letters.intro');
    }

    protected function getHeaderActions(): array
    {
        return [
            // Everything waiting at once: one PDF, the letters without an address stay.
            Action::make('print_all')->label(__('letters.print_all'))->icon('heroicon-o-printer')->visible(fn () => LetterResource::waiting()->exists())
                ->modalDescription(fn () => __('letters.print_all_hint', ['count' => LetterResource::waiting()->count()]))
                ->schema([Toggle::make('mark')->label(__('letters.mark_after'))->default(true)->visible(fn () => LetterResource::mayMark())])
                ->action(fn (array $data) => LetterResource::download(LetterResource::waiting()->with('person', 'organisation')->get(), (bool) ($data['mark'] ?? false))),
            Action::make('labels_all')->label(__('letters.labels.action'))->icon('heroicon-o-tag')->color('gray')->visible(fn () => LetterResource::waiting()->exists())
                ->schema(LetterResource::labelFields())
                ->action(fn (array $data) => LetterResource::labels(LetterResource::waiting()->with('person', 'organisation')->get(), $data)),
        ];
    }
}

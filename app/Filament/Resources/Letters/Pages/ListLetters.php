<?php

namespace App\Filament\Resources\Letters\Pages;

use App\Filament\Resources\Letters\LetterResource;
use App\Support\Mail\Letters;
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
                ->schema(fn () => [...LetterResource::partField(LetterResource::waiting()->count()), Toggle::make('mark')->label(__('letters.mark_after'))->default(true)->visible(fn () => LetterResource::mayMark())])
                // More than fit in one PDF (F10): the part chosen, "1–200", "201–400" …
                ->action(fn (array $data) => LetterResource::download(Letters::part(LetterResource::waiting()->with('person', 'organisation')->get(), (int) ($data['part'] ?? 1)), (bool) ($data['mark'] ?? false))),
            Action::make('labels_all')->label(__('letters.labels.action'))->icon('heroicon-o-tag')->color('gray')->visible(fn () => LetterResource::waiting()->exists())
                ->schema(fn () => LetterResource::labelFields(LetterResource::waiting()->count()))
                ->action(fn (array $data) => LetterResource::labels(Letters::part(LetterResource::waiting()->with('person', 'organisation')->get(), (int) ($data['part'] ?? 1)), $data)),
        ];
    }
}

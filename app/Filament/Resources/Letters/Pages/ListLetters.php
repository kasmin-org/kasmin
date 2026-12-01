<?php

namespace App\Filament\Resources\Letters\Pages;

use App\Filament\Resources\Letters\LetterResource;
use App\Filament\Resources\Letters\Widgets\PrintJobsWidget;
use App\Support\Mail\Letters;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListLetters extends ListRecords
{
    protected static string $resource = LetterResource::class;

    public function getSubheading(): ?string
    {
        return (string) __('letters.intro');
    }

    /** 0.46: the PDFs made in the background – how far they are, and their download. */
    protected function getHeaderWidgets(): array
    {
        return [PrintJobsWidget::class];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }

    protected function getHeaderActions(): array
    {
        return [
            // Everything waiting at once: one PDF, the letters without an address stay. More than 40 letters (0.46): made in
            // the background in blocks of 40 and joined into one file.
            Action::make('print_all')->label(__('letters.print_all'))->icon('heroicon-o-printer')->visible(fn () => LetterResource::waiting()->exists())
                // More than 40: no toggle – the PDF is made in the background and marked with the button next to its download.
                ->modalDescription(fn () => __('letters.print_all_hint', ['count' => LetterResource::waiting()->count()])
                    .(LetterResource::waiting()->count() > Letters::$perPdf ? ' '.__('letters.jobs.background_hint', ['max' => Letters::$perPdf]).' '.__('letters.jobs.mark_background', ['max' => Letters::$perPdf]) : ''))
                ->schema(fn () => [LetterResource::markToggle(LetterResource::waiting()->count())])
                ->action(fn (array $data) => LetterResource::download(LetterResource::waiting()->with('person', 'organisation')->get(), (bool) ($data['mark'] ?? false), $this)),
            Action::make('labels_all')->label(__('letters.labels.action'))->icon('heroicon-o-tag')->color('gray')->visible(fn () => LetterResource::waiting()->exists())
                ->schema(fn () => LetterResource::labelFields())
                ->action(fn (array $data) => LetterResource::labels(LetterResource::waiting()->with('person', 'organisation')->get(), $data, $this)),
        ];
    }
}

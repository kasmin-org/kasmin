<?php

namespace App\Filament\Resources\DocumentTemplates\Pages;

use App\Filament\Pages\InvoiceSettingsPage;
use App\Filament\Resources\DocumentTemplates\DocumentTemplateResource;
use App\Models\DocumentTemplate;
use App\Support\Documents\Data;
use App\Support\Documents\Designs;
use App\Support\Documents\DocumentTemplates;
use App\Support\Mail\Letters;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ListRecords;

/** Package 20: the templates; a new one starts from a design and opens in the editor. */
class ListDocumentTemplates extends ListRecords
{
    protected static string $resource = DocumentTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('assign')->label(__('documents.assign'))->icon('heroicon-o-adjustments-horizontal')->color('gray')
                ->url(fn () => InvoiceSettingsPage::getUrl().'#templates')->visible(fn () => InvoiceSettingsPage::canAccess()),
            Action::make('create')->label(__('documents.create'))->modalSubmitActionLabel(__('admin.do.template'))->icon('heroicon-o-plus')->visible(fn () => DocumentTemplateResource::canCreate())
                ->modalHeading(__('documents.create'))
                ->schema([
                    TextInput::make('name')->label(__('admin.form.name'))->required()->maxLength(120)->unique(DocumentTemplate::class, 'name'),
                    Select::make('design')->label(__('documents.design'))->required()->native(false)->default('invoice_girocode')
                        ->options(fn (): array => collect(DocumentTemplates::kinds())->mapWithKeys(fn (string $kind) => [(string) __('documents.kinds.'.$kind) => Designs::options($kind)])->all())
                        ->helperText(Letters::text('documents.design_hint')),
                ])
                ->action(function (array $data) {
                    $template = DocumentTemplates::create(Data::str($data, 'name'), Data::str($data, 'design'), auth()->id() !== null ? (int) auth()->id() : null);
                    $this->redirect(DocumentTemplateResource::getUrl('edit', ['record' => $template]));
                }),
        ];
    }
}

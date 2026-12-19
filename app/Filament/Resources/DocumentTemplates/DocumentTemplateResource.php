<?php

namespace App\Filament\Resources\DocumentTemplates;

use App\Filament\Resources\DocumentTemplates\Pages\EditDocumentTemplate;
use App\Filament\Resources\DocumentTemplates\Pages\ListDocumentTemplates;
use App\Filament\Resources\DocumentTemplates\Schemas\DocumentTemplateForm;
use App\Filament\Support\AreaAccess;
use App\Filament\Support\InArea;
use App\Models\DocumentTemplate;
use App\Support\Auth\Permissions;
use App\Support\Documents\Designs;
use App\Support\Documents\DocumentTemplates;
use App\Support\Mail\Letters;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Package 20: templates of invoices and letters. Who may change the invoices (finance) or the settings (administration) may
 * edit them; who may see the finance may look at them.
 */
class DocumentTemplateResource extends Resource
{
    use AreaAccess;
    use InArea;

    protected static ?string $model = DocumentTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentDuplicate;

    public static function area(): string
    {
        return 'finance';
    }

    public static function canViewAny(): bool
    {
        return Permissions::current('finance') || Permissions::current('settings', 'edit');
    }

    protected static function mayEdit(): bool
    {
        return Permissions::current('finance', 'edit') || Permissions::current('settings', 'edit');
    }

    public static function getModelLabel(): string
    {
        return __('documents.template');
    }

    public static function getPluralModelLabel(): string
    {
        return Letters::text('documents.templates');
    }

    public static function form(Schema $schema): Schema
    {
        return DocumentTemplateForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')->modifyQueryUsing(fn (Builder $query) => $query->whereIn('kind', DocumentTemplates::kinds()))->columns([
            TextColumn::make('name')->label(__('admin.form.name'))->searchable()->sortable(),
            TextColumn::make('kind')->label(__('documents.kind'))->visible(fn (): bool => Letters::used())->badge()->formatStateUsing(fn (string $state) => __('documents.kinds.'.$state)),
            TextColumn::make('design')->label(__('documents.design'))->formatStateUsing(fn (string $state) => Designs::options()[$state] ?? $state)->toggleable(),
            TextColumn::make('used_for')->label(__('documents.used_for'))->placeholder('–')
                ->state(fn (DocumentTemplate $record) => implode(', ', array_map(fn (string $p) => __('documents.purposes.'.$p), DocumentTemplates::usedFor($record)))),
            TextColumn::make('updated_at')->label(__('documents.updated'))->since()->sortable()->toggleable(),
        ])->recordActions([
            EditAction::make()->label(fn () => self::canCreate() ? __('filament-actions::edit.single.label') : __('documents.show')),
            Action::make('pdf')->label(__('documents.sample_pdf'))->icon('heroicon-o-document-arrow-down')->color('gray')
                ->url(fn (DocumentTemplate $record) => route('admin.document-templates.sample', $record), shouldOpenInNewTab: true),
            Action::make('duplicate')->label(__('documents.duplicate'))->icon('heroicon-o-document-duplicate')->color('gray')->visible(fn () => self::canCreate())
                ->action(function (DocumentTemplate $record) {
                    $copy = DocumentTemplates::duplicate($record, auth()->id() !== null ? (int) auth()->id() : null);
                    Notification::make()->title(__('documents.duplicated', ['name' => $copy->name]))->success()->send();
                }),
            Action::make('delete')->label(__('documents.delete'))->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                ->visible(fn () => self::canCreate())
                ->disabled(fn (DocumentTemplate $record) => DocumentTemplates::usedFor($record) !== [])
                ->tooltip(fn (DocumentTemplate $record) => DocumentTemplates::usedFor($record) !== [] ? __('documents.in_use_hint') : null)
                ->action(function (DocumentTemplate $record) {
                    try {
                        DocumentTemplates::delete($record);
                    } catch (\RuntimeException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                }),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDocumentTemplates::route('/'),
            'edit' => EditDocumentTemplate::route('/{record}/edit'),
        ];
    }
}

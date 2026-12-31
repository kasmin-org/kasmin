<?php

namespace App\Filament\Resources\Webhooks;

use App\Filament\Resources\Webhooks\Pages\CreateWebhook;
use App\Filament\Resources\Webhooks\Pages\EditWebhook;
use App\Filament\Resources\Webhooks\Pages\ListWebhooks;
use App\Filament\Support\InArea;
use App\Filament\Support\Switches\SwitchColumn;
use App\Models\Person;
use App\Models\Webhook;
use App\Support\Webhooks\Webhooks;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Webhooks: URL, subscribed events, signing secret (shown once), delivery log. Gone while "Use webhooks" is off.
 */
class WebhookResource extends Resource
{
    use InArea;

    protected static ?string $model = Webhook::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowTopRightOnSquare;

    public static function getModelLabel(): string
    {
        return __('webhooks.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('webhooks.plural');
    }

    public static function canViewAny(): bool
    {
        $person = auth()->user();

        return Webhooks::used() && $person instanceof Person && $person->isAdministrator();
    }

    /** Changed (also with the switch "Active" of the list, SwitchColumn) only by administrators, as the page is seen. */
    public static function canEdit(Model $record): bool
    {
        return self::canViewAny();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('name')->label(__('webhooks.name'))->required()->maxLength(120),
            TextInput::make('url')->label('URL')->required()->url()->maxLength(500)->startsWith(['https://'])
                ->helperText(__('webhooks.url_hint')),
            CheckboxList::make('events')->label(__('webhooks.events'))->required()->columns(2)
                ->options(collect(Webhook::EVENTS)->mapWithKeys(fn (string $e) => [$e => $e])->all()),
            Checkbox::make('active')->label(__('webhooks.active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label(__('webhooks.name'))->description(fn (Webhook $r) => $r->url),
            TextColumn::make('events')->label(__('webhooks.events'))->badge()->separator(','),
            SwitchColumn::make('active', __('webhooks.active'), self::class), // One click
        ])->recordActions([EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [RelationManagers\DeliveriesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWebhooks::route('/'),
            'create' => CreateWebhook::route('/create'),
            'edit' => EditWebhook::route('/{record}/edit'),
        ];
    }
}

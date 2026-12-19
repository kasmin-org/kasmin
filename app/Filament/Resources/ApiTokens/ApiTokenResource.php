<?php

namespace App\Filament\Resources\ApiTokens;

use App\Filament\Resources\ApiTokens\Pages\ListApiTokens;
use App\Filament\Support\FlagColumn;
use App\Filament\Support\InArea;
use App\Models\ApiToken;
use App\Models\Person;
use App\Support\Audit\Audit;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * API and MCP tokens (AD81, X03): create with scopes and expiry (the token is shown once), revoke, last use.
 */
class ApiTokenResource extends Resource
{
    use InArea;

    protected static ?string $model = ApiToken::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    public static function getModelLabel(): string
    {
        return __('api.token');
    }

    public static function getPluralModelLabel(): string
    {
        return __('api.tokens');
    }

    public static function canViewAny(): bool
    {
        $person = auth()->user();

        return $person instanceof Person && $person->isAdministrator();
    }

    public static function canCreate(): bool
    {
        return false; // created with the header action, which shows the token once
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')->label(__('api.name'))->description(fn (ApiToken $r) => $r->prefix.'…'),
                TextColumn::make('person_name')->label(__('api.user'))->state(fn (ApiToken $record) => $record->person?->fullName()),
                TextColumn::make('scopes')->label(__('api.scopes'))->badge()->separator(','),
                FlagColumn::make('mcp', 'MCP'),
                FlagColumn::make('safety_data', __('api.safety_data')),
                FlagColumn::make('hold_mails', __('api.hold_mails')),
                TextColumn::make('last_used_at')->label(__('api.last_used'))->since()->placeholder('–'),
                TextColumn::make('expires_at')->label(__('api.expires'))->date()->placeholder(__('api.never')),
                TextColumn::make('revoked_at')->label(__('api.revoked'))->dateTime()->placeholder('–')->toggleable(),
            ])
            ->recordActions([
                Action::make('hold_mails')->icon('heroicon-o-hand-raised')->color('gray')->requiresConfirmation()
                    ->label(fn (ApiToken $r): string => (string) __($r->hold_mails ? 'api.hold_mails_off' : 'api.hold_mails_on'))
                    ->modalDescription(fn (ApiToken $r): string => (string) __($r->hold_mails ? 'api.hold_mails_off_hint' : 'api.hold_mails_hint'))
                    ->visible(fn (ApiToken $r) => $r->revoked_at === null)
                    ->action(function (ApiToken $r): void {
                        $r->forceFill(['hold_mails' => ! $r->hold_mails])->save();
                        Audit::record('api.token_hold_mails_changed', $r, ['hold_mails' => ['old' => ! $r->hold_mails, 'new' => $r->hold_mails]], ['name' => $r->name]);
                    }),
                Action::make('revoke')->label(__('api.revoke'))->icon('heroicon-o-no-symbol')->color('danger')->requiresConfirmation()
                    ->visible(fn (ApiToken $r) => $r->revoked_at === null)
                    ->action(function (ApiToken $r) {
                        $r->forceFill(['revoked_at' => now()])->save();
                        Audit::record('api.token_revoked', $r, null, ['name' => $r->name]);
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListApiTokens::route('/')];
    }
}

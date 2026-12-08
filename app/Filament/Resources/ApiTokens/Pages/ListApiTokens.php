<?php

namespace App\Filament\Resources\ApiTokens\Pages;

use App\Filament\Resources\ApiTokens\ApiTokenResource;
use App\Models\ApiToken;
use App\Models\Person;
use App\Support\Api\TokenScopes;
use App\Support\Audit\Audit;
use App\Support\LocalTime;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Text;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

class ListApiTokens extends ListRecords
{
    protected static string $resource = ApiTokenResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create')->label(__('api.create'))->icon('heroicon-o-plus')->modalWidth('3xl')
                ->modalDescription(__('api.create_hint'))
                ->schema([
                    TextInput::make('name')->label(__('api.name'))->required()->maxLength(120),
                    // 02e: a grid of areas × read / write / admin with presets (TokenScopes); the token still stores single scopes.
                    ViewField::make('scopes')->label(__('api.grid.label'))->view('filament.forms.token-scopes')->live()->default([])
                        ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                            $scopes = is_array($value) ? $value : [];
                            if ($scopes === [] || array_diff($scopes, ApiToken::SCOPES) !== []) {
                                $fail(__('api.grid.required'));
                            }
                        }),
                    Checkbox::make('mcp')->label(__('api.mcp'))->helperText(__('api.mcp_hint'))->live(),
                    // The summary in plain words; health data count only when ticked in the grid (the switch "Health and safety data"
                    // of the token, Q41, follows the scopes health:read / health:write).
                    Text::make(fn ($get) => TokenScopes::summary((array) ($get('scopes') ?? []), (bool) $get('mcp')))
                        ->extraAttributes(['style' => 'white-space: pre-line', 'data-token-summary' => '', 'aria-live' => 'polite']),
                    DatePicker::make('expires_at')->label(__('api.expires'))->minDate(LocalTime::today()->addDay())->default(LocalTime::today()->addYear()),
                ])
                ->action(function (array $data) {
                    /** @var Person $person */
                    $person = auth()->user();
                    ['token' => $token, 'plain' => $plain] = ApiToken::issue($person, (string) $data['name'], TokenScopes::complete((array) $data['scopes']), (bool) ($data['mcp'] ?? false),
                        ! empty($data['expires_at']) ? Carbon::parse((string) $data['expires_at'], LocalTime::timezone())->endOfDay() : null);
                    Audit::record('api.token_created', $token, null, ['name' => $token->name, 'scopes' => $token->scopes, 'mcp' => $token->mcp, 'safety_data' => $token->safety_data]);
                    Notification::make()->title(__('api.created'))->persistent()->success()
                        ->body(new HtmlString(e(__('api.created_hint')).'<br><code style="user-select:all;word-break:break-all">'.e($plain).'</code>'))->send();
                }),
        ];
    }
}

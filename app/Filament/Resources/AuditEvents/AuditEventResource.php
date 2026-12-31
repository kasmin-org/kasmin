<?php

namespace App\Filament\Resources\AuditEvents;

use App\Filament\Resources\AuditEvents\Pages\ListAuditEvents;
use App\Filament\Support\AreaAccess;
use App\Filament\Support\InArea;
use App\Models\AuditEvent;
use App\Models\Person;
use App\Support\Audit\AuditCategories;
use App\Support\LocalTime;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Audit log viewer: read only, filters by category, action, actor, object and date. A role whose permission
 * "Audit log" counts for some categories only sees the entries of these – in the list, the details and the exports.
 */
class AuditEventResource extends Resource
{
    use AreaAccess;
    use InArea;

    public static function area(): string
    {
        return 'audit';
    }

    protected static ?string $model = AuditEvent::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    public static function getModelLabel(): string
    {
        return __('privacy.audit_entry');
    }

    public static function getPluralModelLabel(): string
    {
        return __('privacy.audit');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /** Only the categories the person may see; everything else of the page – the table, a record, the export – uses this query. */
    public static function getEloquentQuery(): Builder
    {
        return AuditCategories::visible(parent::getEloquentQuery());
    }

    /** @return array<string, string> the categories the person logged in sees */
    private static function categories(): array
    {
        $person = auth()->user();
        $visible = $person instanceof Person ? AuditCategories::visibleTo($person) : [];

        return array_intersect_key(AuditCategories::options(), array_flip($visible ?? AuditCategories::CATEGORIES));
    }

    public static function table(Table $table): Table
    {
        return $table->emptyStateHeading(__('lists.none_yet'))->defaultSort('id', 'desc')->columns([
            TextColumn::make('occurred_at')->label(__('privacy.time'))->dateTime()->sortable(),
            TextColumn::make('category')->label(__('privacy.category'))->badge()->color('gray')->formatStateUsing(fn (string $state) => AuditCategories::label($state))->toggleable(),
            TextColumn::make('action')->label(__('privacy.action'))->badge()->searchable(),
            TextColumn::make('actor_type')->label(__('privacy.actor'))->state(fn (AuditEvent $r) => $r->actor_type.($r->actor_id ? ' #'.$r->actor_id : '')),
            TextColumn::make('subject_type')->label(__('privacy.object'))->state(fn (AuditEvent $r) => $r->subject_type ? class_basename($r->subject_type).' #'.$r->subject_id : '–')->toggleable(),
            TextColumn::make('ip')->label('IP')->toggleable(isToggledHiddenByDefault: true),
        ])->filters([
            SelectFilter::make('category')->label(__('privacy.category'))->multiple()->options(fn () => self::categories()),
            Filter::make('action')->schema([TextInput::make('prefix')->label(__('privacy.action_prefix'))->placeholder('login.')])
                ->query(fn (Builder $query, array $data) => $query->when($data['prefix'] ?? null, fn ($q, $p) => $q->where('action', 'like', $p.'%')))
                // An active filter is a chip above the list that removes it.
                ->indicateUsing(fn (array $data) => is_string($data['prefix'] ?? null) && $data['prefix'] !== '' ? __('privacy.action_prefix').': '.$data['prefix'] : null),
            SelectFilter::make('actor_type')->label(__('privacy.actor'))->options(['person' => 'person', 'system' => 'system', 'api' => 'api', 'mcp' => 'mcp', 'automation' => 'automation']),
            Filter::make('date')->schema([DatePicker::make('from')->label(__('privacy.from')), DatePicker::make('to')->label(__('privacy.to'))->afterOrEqual('from')])
                // The local days of the settings (the connection compares them in UTC, as the times are stored). The
                // parameter must be called $query: Filament hands a closure its arguments by name.
                ->query(fn (Builder $query, array $data) => $query->when($data['from'] ?? null, fn ($q, $d) => $q->where('occurred_at', '>=', Carbon::parse(substr(is_string($d) ? $d : '', 0, 10), LocalTime::timezone())))
                    ->when($data['to'] ?? null, fn ($q, $d) => $q->where('occurred_at', '<', Carbon::parse(substr(is_string($d) ? $d : '', 0, 10), LocalTime::timezone())->addDay())))
                ->indicateUsing(fn (array $data) => array_filter([
                    'from' => is_string($data['from'] ?? null) && $data['from'] !== '' ? __('privacy.from').': '.Carbon::parse(substr($data['from'], 0, 10))->isoFormat('L') : null,
                    'to' => is_string($data['to'] ?? null) && $data['to'] !== '' ? __('privacy.to').': '.Carbon::parse(substr($data['to'], 0, 10))->isoFormat('L') : null,
                ])),
        ])->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('occurred_at')->label(__('privacy.time'))->dateTime(),
            TextEntry::make('action')->label(__('privacy.action')),
            TextEntry::make('category')->label(__('privacy.category'))->formatStateUsing(fn (string $state) => AuditCategories::label($state)),
            TextEntry::make('actor_type')->label(__('privacy.actor'))->state(fn (AuditEvent $r) => $r->actor_type.($r->actor_id ? ' #'.$r->actor_id : '')),
            TextEntry::make('subject_type')->label(__('privacy.object'))->state(fn (AuditEvent $r) => $r->subject_type ? class_basename($r->subject_type).' #'.$r->subject_id : '–'),
            TextEntry::make('ip')->label('IP')->placeholder('–'),
            TextEntry::make('request_id')->label(__('privacy.request'))->placeholder('–'),
            TextEntry::make('changes')->label(__('privacy.changes'))->columnSpanFull()->state(fn (AuditEvent $r) => $r->changes ? json_encode($r->changes, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '–')->extraAttributes(['style' => 'white-space:pre-wrap;font-family:monospace']),
            TextEntry::make('meta')->label(__('privacy.details'))->columnSpanFull()->state(fn (AuditEvent $r) => $r->meta ? json_encode($r->meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '–')->extraAttributes(['style' => 'white-space:pre-wrap;font-family:monospace']),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAuditEvents::route('/')];
    }
}

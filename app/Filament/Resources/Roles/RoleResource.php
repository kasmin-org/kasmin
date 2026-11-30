<?php

namespace App\Filament\Resources\Roles;

use App\Filament\Resources\Roles\Pages\ManageRoles;
use App\Filament\Support\InArea;
use App\Models\Role;
use App\Support\Audit\AuditCategories;
use App\Support\Auth\Permissions;
use App\Support\Records\UniqueName;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Roles and their permissions (AD80, RO04); only administrators.
 */
class RoleResource extends Resource
{
    use InArea;

    protected static ?string $model = Role::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    public static function getModelLabel(): string
    {
        return __('roles.role');
    }

    public static function getPluralModelLabel(): string
    {
        return __('roles.roles');
    }

    public static function canViewAny(): bool
    {
        return Permissions::administrator();
    }

    public static function canCreate(): bool
    {
        return Permissions::administrator();
    }

    public static function canEdit(Model $record): bool
    {
        return Permissions::administrator();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        $admin = fn ($get, ?Role $record) => $record?->key === 'administrator';

        return $schema->components([
            TextInput::make('name')->label(__('admin.form.name'))->required()->maxLength(80)->rule(fn (?Role $record) => new UniqueName(Role::query(), $record?->getKey())),
            Toggle::make('is_admin')->label(__('roles.is_admin'))->live()->default(true)->disabled($admin),
            Select::make('scope')->label(__('roles.scope'))->options(__('roles.scopes'))->default('all')->required()->visible(fn (?Role $record) => $record?->key !== 'administrator')->hintIcon('heroicon-m-question-mark-circle', tooltip: __('roles.scope_hint')),
            // V14: enter events with oneself as organiser and edit only these.
            Toggle::make('create_own_events')->label(__('calendar.role.create_own_events'))->default(false)->inline(false)
                ->visible(fn ($get, ?Role $record) => (bool) $get('is_admin') && $record?->key !== 'administrator')->dehydrateStateUsing(fn ($state, $get) => (bool) $state && (bool) $get('is_admin'))
                ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('calendar.role.create_own_events_hint')),
            Section::make(__('roles.permissions'))->columns(['md' => 3])->columnSpanFull()->visible(fn ($get, ?Role $record) => (bool) $get('is_admin') && $record?->key !== 'administrator')
                ->schema([...array_map(fn (string $area) => Select::make('permissions.'.$area)->label(__('roles.areas.'.$area))->options(__('roles.levels'))->placeholder(__('roles.none'))
                    ->live(condition: $area === 'audit')->formatStateUsing(fn (?Role $record) => $record !== null ? (Permissions::ofRole($record)[$area] ?? null) : null), Permissions::AREAS),
                    ...self::auditCategories()]),
        ]);
    }

    /**
     * The permission "Audit log" counts for all categories or for the ones chosen (Q6); entries of the others stay hidden.
     *
     * @return list<Radio|CheckboxList>
     */
    private static function auditCategories(): array
    {
        $selected = fn ($get) => filled($get('permissions.audit')) && $get('audit_scope') === 'selected';

        return [
            Radio::make('audit_scope')->label(__('roles.audit_scope'))->options(__('roles.audit_scopes'))->inline()->live()->columnSpanFull()->default('all')->dehydrated(false)
                ->visible(fn ($get) => filled($get('permissions.audit')))
                ->formatStateUsing(fn (?Role $record) => $record?->audit_categories === null ? 'all' : 'selected')
                ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('roles.audit_scope_hint')),
            CheckboxList::make('audit_categories')->label(__('roles.audit_categories'))->options(AuditCategories::options())->columns(['sm' => 2, 'lg' => 3])->columnSpanFull()
                ->visible($selected)->required($selected)->dehydratedWhenHidden()
                // Hidden, or "all categories": null, so that the role sees all of them.
                ->dehydrateStateUsing(fn ($state, $get) => $selected($get) ? AuditCategories::clean((array) $state) : null),
        ];
    }

    /** The permissions of a role in one line; the audit log with its categories when it counts for some only. */
    private static function permissionsText(Role $record): string
    {
        $parts = [];
        foreach (Permissions::ofRole($record) as $area => $level) {
            $categories = $area === 'audit' ? $record->auditCategories() : null;
            $parts[] = __('roles.areas.'.$area).' ('.__('roles.levels.'.$level).($categories !== null ? ': '.implode(', ', array_map(fn (string $c) => AuditCategories::label($c), $categories)) : '').')';
        }
        if ($record->create_own_events && $record->is_admin) {
            $parts[] = (string) __('calendar.role.create_own_events');
        }

        return implode(', ', $parts);
    }

    public static function table(Table $table): Table
    {
        return $table->description(count(Permissions::administrators()) < 2 ? (string) __('roles.one_administrator') : null)->columns([
            TextColumn::make('name')->label(__('roles.role'))->state(fn (Role $record) => $record->label()),
            TextColumn::make('scope')->label(__('roles.scope'))->state(fn (Role $record) => __('roles.scopes.'.($record->ownEventsOnly() ? 'own' : 'all'))),
            IconColumn::make('is_admin')->label(__('roles.admin_short'))->boolean(),
            TextColumn::make('permissions')->label(__('roles.permissions'))->wrap()->visibleFrom('md')
                ->state(fn (Role $record) => $record->key === 'administrator' ? __('roles.everything') : self::permissionsText($record)),
        ])->recordActions([EditAction::make()], RecordActionsPosition::BeforeColumns);
    }

    public static function getPages(): array
    {
        return ['index' => ManageRoles::route('/')];
    }
}

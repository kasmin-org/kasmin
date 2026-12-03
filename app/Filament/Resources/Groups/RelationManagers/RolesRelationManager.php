<?php

namespace App\Filament\Resources\Groups\RelationManagers;

use App\Models\Event;
use App\Models\Group;
use App\Models\GroupRoleAssignment;
use App\Models\Role;
use App\Support\Auth\Permissions;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Roles of a group kept by hand (V17): everybody in the group has them while a member, optionally only for one event. Only
 * administrators give and take them; the role administrator is never given to a group.
 */
class RolesRelationManager extends RelationManager
{
    protected static string $relationship = 'roleAssignments';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('roles.roles');
    }

    /** Only groups kept by hand without waitlist can have roles; who can see the group sees its roles. */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Group && $ownerRecord->kind === 'manual' && (! $ownerRecord->has_waitlist || $ownerRecord->roleAssignments()->exists());
    }

    public function isReadOnly(): bool
    {
        return ! Permissions::administrator();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('role_id')->label(__('roles.role'))->required()->live()
                ->options(fn () => Role::query()->where('key', '!=', 'administrator')->get()->mapWithKeys(fn (Role $r) => [$r->id => $r->label()])->all())
                ->helperText(__('roles.group_hint')),
            Select::make('event_id')->searchable()->label(__('admin.event.singular'))->options(fn () => Event::query()->orderByDesc('starts_at')->limit(50)->pluck('title', 'id')->all())->helperText(__('roles.event_hint'))
                ->visible(fn ($get) => Role::query()->find((int) $get('role_id'))?->ownEventsOnly() === true),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->modelLabel(__('roles.group_role'))->pluralModelLabel(__('roles.group_roles'))->description(__('roles.group_description'))->columns([
            TextColumn::make('role.key')->label(__('roles.role'))->formatStateUsing(fn (GroupRoleAssignment $record) => $record->role?->label()),
            TextColumn::make('event.title')->label(__('admin.event.singular'))->placeholder('–'),
            TextColumn::make('created_at')->label(__('roles.from'))->date(),
        ])->headerActions([
            CreateAction::make()->label(__('roles.assign'))->visible(fn () => Permissions::administrator())
                ->using(function (array $data): GroupRoleAssignment {
                    /** @var Group $group */
                    $group = $this->getOwnerRecord();
                    $assignment = new GroupRoleAssignment(['group_id' => $group->id, 'role_id' => (int) $data['role_id'], 'event_id' => filled($data['event_id'] ?? null) ? (int) $data['event_id'] : null]);
                    $this->guarded(fn () => $assignment->save());

                    return $assignment;
                }),
        ])->recordActions([
            DeleteAction::make()->visible(fn () => Permissions::administrator())->using(fn (GroupRoleAssignment $record): bool => $this->guarded(fn () => (bool) $record->delete())),
        ]);
    }

    /** Refusals (not an administrator, role administrator, group with rules) as a message, not as an error page. */
    private function guarded(\Closure $change): bool
    {
        try {
            return (bool) $change();
        } catch (AuthorizationException|ValidationException $e) {
            Notification::make()->title($e instanceof ValidationException ? (string) collect($e->errors())->flatten()->first() : $e->getMessage())->danger()->send();

            throw new Halt;
        }
    }
}

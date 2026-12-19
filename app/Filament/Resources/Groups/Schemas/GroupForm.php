<?php

namespace App\Filament\Resources\Groups\Schemas;

use App\Filament\Support\RuleEditor;
use App\Models\Event;
use App\Models\EventRole;
use App\Models\Group;
use App\Support\Auth\GroupRoles;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * Groups: by hand, by rules, or the participants of an event (GR02, GR03).
 */
class GroupForm
{
    public static function configure(Schema $schema): Schema
    {
        $kind = fn (string ...$kinds) => fn ($get) => in_array($get('kind'), $kinds, true);

        return $schema->components([
            Section::make(__('admin.group.singular'))->columns(['md' => 2])->columnSpanFull()->schema([
                TextInput::make('name')->label(__('admin.form.name'))->required()->maxLength(150),
                Select::make('parent_id')->searchable()->label(__('admin.group.parent'))->options(fn (?Group $record) => Group::query()->when($record, fn ($q) => $q->whereKeyNot($record?->id))->orderBy('name')->pluck('name', 'id')->all()),
                // A group with roles stays kept by hand and without waitlist (V17).
                Select::make('kind')->label(__('admin.form.kind'))->options(__('admin.group.kinds'))->default('manual')->required()->live()
                    ->disabled(fn (?Group $record) => $record !== null && GroupRoles::grantsRoles($record))->helperText(fn (?Group $record) => $record !== null && GroupRoles::grantsRoles($record) ? __('roles.group_keeps_manual') : null),
                Select::make('event_id')->searchable()->label(__('admin.event.singular'))->options(fn () => Event::query()->latest('starts_at')->limit(100)->pluck('title', 'id')->all())->live()
                    ->visible($kind('dynamic', 'event'))->required($kind('event'))->helperText(fn ($get) => $get('kind') === 'dynamic' ? __('admin.group.event_hint') : null),
                Select::make('filter.statuses')->label(__('admin.event.status'))->multiple()->options(__('events.status'))->default(['registered', 'confirmed', 'attended'])->visible($kind('event')),
                Select::make('filter.roles')->label(__('admin.event.role'))->multiple()->options(fn ($get) => EventRole::optionsOf(filled($get('event_id')) ? (int) $get('event_id') : null))->visible($kind('event')),
                Textarea::make('description')->label(__('admin.form.description'))->rows(2)->columnSpanFull(),
                Checkbox::make('has_waitlist')->label(__('events.group_waitlist'))->inline(false)->live()->visible($kind('manual'))->disabled(fn (?Group $record) => $record !== null && GroupRoles::grantsRoles($record)),
                TextInput::make('capacity')->label(__('admin.event.capacity'))->numeric()->minValue(1)->visible(fn ($get) => $get('kind') === 'manual' && $get('has_waitlist'))
                    ->helperText(__('events.waitlist_rule')),
            ]),
            Section::make(__('rules.title'))->visible($kind('dynamic'))->columnSpanFull()->columns(['md' => 2])
                ->schema(RuleEditor::fields('filter', fn (): bool => true, fn (Get $get): mixed => $get('event_id'))),
        ]);
    }
}

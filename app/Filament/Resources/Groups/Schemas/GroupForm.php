<?php

namespace App\Filament\Resources\Groups\Schemas;

use App\Models\Event;
use App\Models\EventRole;
use App\Models\Group;
use App\Models\MembershipType;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\Role;
use App\Support\Auth\GroupRoles;
use App\Support\Events\Waitlist;
use App\Support\People\PersonFields;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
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
                TextInput::make('capacity')->label(__('admin.event.capacity'))->numeric()->minValue(1)->visible(fn ($get) => $get('kind') === 'manual' && $get('has_waitlist')),
                Select::make('waitlist_order')->label(__('events.waitlist_order'))->multiple()->reorderable()->options(collect(__('events.waitlist_criteria'))->only(Waitlist::CRITERIA)->all())
                    ->visible(fn ($get) => $get('kind') === 'manual' && $get('has_waitlist'))->hintIcon('heroicon-m-question-mark-circle', tooltip: __('events.waitlist_order_hint')),
            ]),
            Section::make(__('admin.group.rules'))->visible($kind('dynamic'))->columnSpanFull()->schema([
                Select::make('filter.match')->label(__('admin.group.match'))->options(__('admin.group.matches'))->default('all')->required(),
                self::rules('filter.rules')->minItems(1),
            ]),
        ]);
    }

    /** Rules about people, also used as conditions of automations. */
    public static function rules(string $name): Repeater
    {
        $number = fn ($get) => in_array($get('field'), ['age', 'events'], true);
        $custom = fn ($get) => $get('field') === 'person_field';

        return Repeater::make($name)->label(__('admin.group.rules'))->hiddenLabel()->columns(['md' => 4])->addActionLabel(__('admin.group.add_rule'))
            ->schema([
                Select::make('field')->label(__('admin.group.field'))->options(fn () => (array) __('admin.group.fields') + (self::customFields() !== [] ? ['person_field' => (string) __('person_fields.rule')] : []))->required()->live(),
                Select::make('value')->searchable()->label(__('admin.group.value'))->visible(fn ($get) => filled($get('field')) && ! in_array($get('field'), ['age', 'person_field'], true))->required(fn ($get) => ! in_array($get('field'), ['age', 'events', 'person_field'], true))
                    ->options(fn ($get) => match ($get('field')) {
                        'membership' => MembershipType::query()->get()->mapWithKeys(fn (MembershipType $t) => [$t->id => $t->label()])->all(),
                        'role' => Role::query()->get()->mapWithKeys(fn (Role $r) => [$r->id => $r->label()])->all(),
                        'group' => Group::query()->orderBy('name')->pluck('name', 'id')->all(),
                        'events' => EventRole::catalogue(), // the role across the events of a series (V4)
                        default => [],
                    }),
                // A custom field (V8): only fields the user may see, so a group never tells more than the person page.
                Select::make('person_field')->label(__('person_fields.singular'))->options(fn () => self::customFields())->required()->visible($custom),
                Select::make('op')->label(__('person_fields.rule_op'))->options(__('person_fields.rule_ops'))->default('filled')->required()->live()->visible($custom),
                TextInput::make('field_value')->label(__('admin.group.value'))->maxLength(255)->required()->visible(fn ($get) => $get('field') === 'person_field' && in_array($get('op'), ['equals', 'contains'], true)),
                TextInput::make('from')->label(__('admin.group.min'))->maxLength(32)->helperText(__('person_fields.rule_range_hint'))->visible(fn ($get) => $get('field') === 'person_field' && $get('op') === 'range'),
                TextInput::make('to')->label(__('admin.group.max'))->maxLength(32)->visible(fn ($get) => $get('field') === 'person_field' && $get('op') === 'range'),
                TextInput::make('min')->label(__('admin.group.min'))->numeric()->visible($number),
                TextInput::make('max')->label(__('admin.group.max'))->numeric()->visible($number),
                Checkbox::make('not')->label(__('admin.group.not'))->inline(false),
            ]);
    }

    /** @return array<int, string> the custom fields the user may see, id => name */
    private static function customFields(): array
    {
        $person = auth()->user();

        return app(PersonFields::class)->fields()->filter(fn (PersonField $f) => PersonFields::mayView($person instanceof Person ? $person : null, $f))->mapWithKeys(fn (PersonField $f) => [$f->id => $f->name])->all();
    }
}

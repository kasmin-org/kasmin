<?php

namespace App\Filament\Resources\PersonFields;

use App\Filament\Resources\PersonFields\Pages\ManagePersonFields;
use App\Filament\Support\AreaAccess;
use App\Filament\Support\ChoicesEditor;
use App\Filament\Support\InArea;
use App\Filament\Support\Switches\SwitchColumn;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PersonFieldSection;
use App\Models\PersonFieldValue;
use App\Support\Auth\Permissions;
use App\Support\Fields\ChoiceList;
use App\Support\People\CoreFields;
use App\Support\People\GroupTree;
use App\Support\People\PersonFields;
use App\Support\Records\UniqueName;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Own fields for people (V8), managed by roles with the right to edit the settings: name, type, required, order, who
 * sees and edits the field, the reminder before a date expires and the format of an automatic number. N7 (204A): the fixed
 * fields of Kasmin (first name, …, CoreFields) are in the same list and order, with a lock: rename, move, show or hide
 * (administration and portal apart), required; their type stays and they cannot be deleted.
 */
class PersonFieldResource extends Resource
{
    use AreaAccess;
    use InArea;

    protected static ?string $model = PersonField::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    public static function area(): string
    {
        return 'settings';
    }

    public static function getModelLabel(): string
    {
        return __('person_fields.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('person_fields.plural');
    }

    /** @return array<string, string> */
    public static function areas(): array
    {
        $labels = (array) __('roles.areas');

        return array_combine(Permissions::AREAS, array_map(fn (string $area) => (string) ($labels[$area] ?? $area), Permissions::AREAS));
    }

    /** N7 (204A): the list holds the fixed fields as well (the model leaves them out everywhere else). */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScope(PersonField::CUSTOM);
    }

    /**
     * N7: "Undo" of a switch in the list finds a fixed field as well (UndoesSwitchColumns).
     *
     * @return Builder<PersonField>
     */
    public static function switchQuery(): Builder
    {
        return PersonField::query()->withoutGlobalScope(PersonField::CUSTOM);
    }

    public static function form(Schema $schema): Schema
    {
        $record = $schema->getRecord();
        if ($record instanceof PersonField && $record->isCore()) {
            return self::coreForm($schema, CoreFields::keyOf($record));
        }
        $is = fn (string ...$types) => fn ($get) => in_array($get('type'), $types, true);

        return $schema->components([
            TextInput::make('name')->label(__('person_fields.name'))->helperText(__('person_fields.name_hint'))->required()->maxLength(150)
                ->rule(fn (?PersonField $record) => new UniqueName(PersonField::query(), $record?->getKey())),
            Select::make('type')->label(__('person_fields.type'))->options(__('person_fields.types'))->required()->live()->default('text')
                ->afterStateUpdated(fn (mixed $state, Set $set): mixed => $set('auto_assign', PersonField::autoAssignOf(is_string($state) ? $state : '', null)))
                ->disabled(fn (?PersonField $record) => $record !== null && $record->values()->exists())
                ->helperText(fn (?PersonField $record) => $record !== null && $record->values()->exists() ? __('person_fields.type_locked') : null),
            Checkbox::make('multiple')->label(__('fields.multiple'))->helperText(__('fields.multiple_hint'))->visible($is('choice'))
                ->rule(fn (?PersonField $record) => self::multipleRule($record)),
            ChoicesEditor::make($is('choice')),
            // Changed meanwhile in another window: saving would take out again what was added there.
            Hidden::make('choices_stamp')->dehydrated(false)->rule(fn (?PersonField $record) => self::stampRule($record)),
            TextInput::make('help')->label(__('person_fields.help'))->helperText(__('person_fields.help_hint'))->maxLength(255),
            // Sections (P8, 0.43): the heading the field is shown under on the person page and in the portal.
            Select::make('section_id')->searchable()->preload()->label(__('person_fields.section_field'))->helperText(__('person_fields.section_field_hint'))->placeholder(__('person_fields.section'))
                ->relationship('section', 'name', fn (Builder $query) => $query->orderBy('sort')->orderBy('id'))
                ->createOptionForm([TextInput::make('name')->label(__('person_fields.section_name'))->required()->maxLength(150)->rule(new UniqueName(PersonFieldSection::query()))])
                ->createOptionUsing(fn (array $data): int => (int) PersonFieldSection::query()->create(['name' => trim((string) $data['name']), 'sort' => (int) PersonFieldSection::query()->max('sort') + 10])->getKey()),
            // For whom (P8, 0.43): everybody, or only the members of some groups (hand-kept groups and groups with rules).
            Grid::make(2)->schema([
                Select::make('applies_to')->label(__('person_fields.applies_to'))->helperText(__('person_fields.applies_to_hint'))->options(__('person_fields.applies_to_options'))
                    ->default('all')->required()->live()->selectablePlaceholder(false)
                    ->saveRelationshipsUsing(fn (PersonField $record, $get) => PersonFields::setAppliesTo($record, (string) $get('applies_to'), array_values(array_map(intval(...), (array) $get('groups'))), 'data.groups')),
                Select::make('groups')->label(__('person_fields.groups'))->multiple()->searchable()->preload()
                    ->options(fn () => GroupTree::options())
                    ->visible(fn ($get) => $get('applies_to') === 'groups')->required(fn ($get) => $get('applies_to') === 'groups')
                    ->dehydrated(false)
                    ->loadStateFromRelationshipsUsing(fn (Select $component, ?PersonField $record) => $component->state($record !== null ? PersonFields::groupIds($record) : [])),
            ]),
            Grid::make(2)->schema([
                Select::make('view_area')->label(__('person_fields.view_area'))->options(self::areas())->default('people')->required()->selectablePlaceholder(false)
                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('person_fields.areas_hint'))->disabled(fn (?PersonField $record) => self::areaLocked($record))->helperText(fn (?PersonField $record) => self::areaLocked($record) ? __('person_fields.area_protected') : null),
                Select::make('edit_area')->label(__('person_fields.edit_area'))->options(self::areas())->default('people')->required()->selectablePlaceholder(false)->disabled(fn (?PersonField $record) => self::areaLocked($record)),
            ]),
            Grid::make(2)->schema([
                Checkbox::make('required')->label(__('person_fields.required'))->helperText(__('person_fields.required_hint'))->visible(fn ($get) => $get('type') !== 'auto_number'),
                Checkbox::make('is_unique')->label(__('person_fields.is_unique'))->helperText(__('person_fields.is_unique_hint'))->visible($is('text', 'number')),
            ]),
            TextInput::make('reminder_days')->label(__('person_fields.reminder_days'))->helperText(__('person_fields.reminder_days_hint'))->integer()->minValue(1)->maxValue(3650)->visible($is('date')),
            Grid::make(2)->visible($is('auto_number'))->schema([
                TextInput::make('number_format')->label(__('person_fields.number_format'))->helperText(__('person_fields.number_format_hint'))->default(PersonField::DEFAULT_FORMAT)->maxLength(64)
                    ->rule(fn () => function (string $attribute, mixed $value, Closure $fail): void {
                        if (! PersonField::validFormat(is_string($value) ? $value : null)) {
                            $fail((string) __('person_fields.format_invalid'));
                        }
                    }),
                TextInput::make('next_number')->label(__('person_fields.next_number'))->helperText(__('person_fields.next_number_hint'))->integer()->minValue(1)->maxValue(PersonFields::MAX_NUMBER)->default(1),
            ]),
            // A number, or a date that follows the memberships (N11, 36): each with its own words.
            Select::make('auto_assign')->selectablePlaceholder(false)->visible($is('auto_number', 'date'))
                ->label(fn (Get $get) => __($get('type') === 'date' ? 'person_fields.auto_date' : 'person_fields.auto_assign'))
                ->options(fn (Get $get) => __($get('type') === 'date' ? 'person_fields.auto_date_choices' : 'person_fields.auto_assign_choices'))
                ->hintIcon('heroicon-m-question-mark-circle', tooltip: fn (Get $get) => __($get('type') === 'date' ? 'person_fields.auto_date_help' : 'person_fields.auto_assign_help')),
            Select::make('portal')->label(__('person_fields.portal'))->helperText(__('person_fields.portal_hint'))->default('hidden')->required()->selectablePlaceholder(false)->disabled(fn (?PersonField $record) => self::areaLocked($record))
                ->options(fn ($get) => $get('type') === 'auto_number' ? array_diff_key((array) __('person_fields.portal_options'), ['editable' => 1]) : __('person_fields.portal_options')),
            Checkbox::make('active')->label(__('person_fields.active'))->helperText(__('person_fields.active_hint'))->default(true),
        ])->columns(1);
    }

    /**
     * N7 (204A): the dialog of a fixed field – what Kasmin needs it for and what stops working when it is hidden, then the
     * name, the section, shown in the administration and in the portal, and required (each locked where Kasmin needs it).
     */
    private static function coreForm(Schema $schema, string $key): Schema
    {
        $shown = CoreFields::whyLocked($key, 'shown');
        $required = CoreFields::whyLocked($key, 'required');
        $dependencies = CoreFields::dependencies($key);

        return $schema->components(array_values(array_filter([
            Callout::make(__('person_fields.core.purpose_label'))->description(CoreFields::purpose($key).' '.__('person_fields.core.locked'))->info()->icon('heroicon-o-lock-closed'),
            $dependencies !== '' ? Callout::make(__('person_fields.core.dependencies_label'))->description($dependencies)->warning() : null,
            TextInput::make('name')->label(__('person_fields.name'))->helperText(__('person_fields.core.name_hint', ['default' => CoreFields::defaultLabel($key)]))
                ->placeholder(CoreFields::defaultLabel($key))->maxLength(150),
            TextInput::make('help')->label(__('person_fields.help'))->helperText(__('person_fields.core.help_hint'))->maxLength(255),
            Select::make('section_id')->searchable()->preload()->label(__('person_fields.section_field'))->helperText(__('person_fields.section_field_hint'))->placeholder(__('person_fields.section'))
                ->options(fn () => PersonFieldSection::query()->orderBy('sort')->orderBy('id')->pluck('name', 'id')->all()),
            Checkbox::make('active')->label(__('person_fields.core.shown_admin'))->helperText($shown ?? __('person_fields.core.shown_admin_hint'))->disabled($shown !== null),
            Select::make('portal')->label(__('person_fields.core.portal'))->helperText($shown ?? __('person_fields.core.portal_hint'))->options(__('person_fields.core.portal_options'))
                ->required()->selectablePlaceholder(false)->disabled($shown !== null),
            Checkbox::make('required')->label(__('person_fields.required'))->helperText($required ?? __('person_fields.core.required_hint'))->disabled($required !== null)
                ->formatStateUsing(fn (mixed $state): bool => $required === null ? (bool) $state : CoreFields::required($key)), // what counts, not what is kept for later
        ])))->columns(1);
    }

    /** Why a switch of the list cannot be flipped; null when it can. */
    private static function whyLocked(PersonField $record, string $setting): ?string
    {
        if ($record->isCore()) {
            return CoreFields::whyLocked(CoreFields::keyOf($record), $setting);
        }

        return $setting === 'required' && $record->type === 'auto_number' ? (string) __('person_fields.core.why.auto_number') : null;
    }

    /** The area and the portal of a field are changed only by who may change the field itself (PersonFields::guardArea). */
    private static function areaLocked(?PersonField $record): bool
    {
        $user = auth()->user();

        return $record !== null && ($record->view_area !== 'people' || $record->edit_area !== 'people') && ! PersonFields::mayEdit($user instanceof Person ? $user : null, $record);
    }

    /**
     * What the dialog of an own field shows besides its columns: the choices, the sign that they are the ones of this moment, and
     * when the field gets its value by itself.
     *
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public static function withChoices(array $data, PersonField $record): array
    {
        return ['choices' => ChoicesEditor::rows($record->choices), 'choices_stamp' => ChoiceList::stamp($record->choices),
            'auto_assign' => PersonField::autoAssignOf($record->type, $record->auto_assign)] + $data;
    }

    private static function stampRule(?PersonField $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($record): void {
            if ($record !== null && $value !== ChoiceList::stamp($record->choices()->get())) {
                // The stamp is no field people see: the message comes as a notification, the dialog stays open with what was entered.
                Notification::make()->title(__('fields.errors.changed_meanwhile'))->danger()->persistent()->send();
                $fail((string) __('fields.errors.changed_meanwhile'));
            }
        };
    }

    /** From several choices back to one only while nobody has more than one: which one counts is not for Kasmin to say. */
    private static function multipleRule(?PersonField $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($record): void {
            $problem = $record === null ? null : self::severalProblem($record, (bool) $value);
            if ($problem !== null) {
                $fail($problem);
            }
        };
    }

    /** Why the field cannot take only one choice: people who have several; null when it can. */
    public static function severalProblem(PersonField $record, bool $multiple): ?string
    {
        if ($multiple || ! $record->isMultiple()) {
            return null;
        }
        $people = count(PersonFieldValue::query()->where('person_field_id', $record->id)->whereNotNull('choice_id')->groupBy('person_id')->havingRaw('count(*) > 1')->pluck('person_id')->all());

        return $people === 0 ? null : trans_choice('person_fields.several_chosen', $people, ['count' => $people]);
    }

    /**
     * Only what belongs to the type is stored.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function clean(array $data, ?PersonField $record = null): array
    {
        $type = (string) ($data['type'] ?? ($record->type ?? 'text'));
        if ($type !== 'choice') {
            $data['multiple'] = false;
            unset($data['choices']);
        }
        if ($type !== 'date') {
            $data['reminder_days'] = null;
        }
        $data['auto_assign'] = PersonField::autoAssignOf($type, $data['auto_assign'] ?? null);
        if ($type !== 'auto_number') {
            $data['number_format'] = null;
        } else {
            $data['required'] = false;
            $data['number_format'] = trim((string) ($data['number_format'] ?? '')) ?: PersonField::DEFAULT_FORMAT;
        }
        if (! in_array($type, ['text', 'number'], true)) {
            $data['is_unique'] = false;
        }
        // Kasmin gives out automatic numbers: nobody changes them in the portal.
        if (array_key_exists('portal', $data) || $record !== null) {
            $portal = in_array($data['portal'] ?? $record?->portal, PersonField::PORTAL, true) ? (string) ($data['portal'] ?? $record?->portal) : 'hidden';
            $data['portal'] = $type === 'auto_number' && $portal === 'editable' ? 'visible' : $portal;
        }

        return $data;
    }

    public static function table(Table $table): Table
    {
        // N7: the fixed and the own fields on one page (one order to drag; never so many that pages were needed).
        return $table->defaultSort('sort')->reorderable('sort', fn () => static::mayEdit())->paginated(false)->columns([
            // N7 (204A): a fixed field with a lock, its name (own or standard) and what Kasmin needs it for.
            TextColumn::make('name')->label(__('person_fields.name'))->searchable()->wrap()
                ->state(fn (PersonField $record) => $record->isCore() ? CoreFields::label(CoreFields::keyOf($record)) : $record->name)
                ->icon(fn (PersonField $record) => $record->isCore() ? 'heroicon-m-lock-closed' : null)
                ->description(fn (PersonField $record) => $record->isCore() ? CoreFields::purpose(CoreFields::keyOf($record)) : null),
            TextColumn::make('type')->label(__('person_fields.type'))->formatStateUsing(fn ($state) => $state === CoreFields::TYPE ? __('person_fields.core.type') : __('person_fields.types.'.$state)),
            // N5: one click each; automatic numbers are never required (Kasmin gives them); N7: fixed fields as CoreFields allows.
            SwitchColumn::make('required', __('person_fields.required'), self::class, name: fn (PersonField $record) => $record->isCore() ? CoreFields::label(CoreFields::keyOf($record)) : $record->name, kind: 'required', allowed: fn (Model $record) => $record instanceof PersonField && self::whyLocked($record, 'required') === null)
                ->state(fn (PersonField $record): bool => $record->isCore() ? CoreFields::required(CoreFields::keyOf($record)) : $record->required)
                ->tooltip(fn (PersonField $record): ?string => self::whyLocked($record, 'required')),
            TextColumn::make('view_area')->label(__('person_fields.view_area'))->formatStateUsing(fn ($state, PersonField $record) => $record->isCore() ? '–' : (self::areas()[$state] ?? $state))->toggleable(),
            TextColumn::make('edit_area')->label(__('person_fields.edit_area'))->formatStateUsing(fn ($state, PersonField $record) => $record->isCore() ? '–' : (self::areas()[$state] ?? $state))->toggleable(),
            TextColumn::make('portal')->label(__('person_fields.portal'))->formatStateUsing(fn ($state, PersonField $record) => $record->isCore() ? __('person_fields.core.portal_options.'.($state === 'hidden' ? 'hidden' : 'visible')) : __('person_fields.portal_options.'.$state))->toggleable(),
            TextColumn::make('applies_to')->label(__('person_fields.applies_to'))->wrap()
                ->formatStateUsing(fn ($state, PersonField $record) => $record->forGroups() ? PersonFields::groupNames($record) : __('person_fields.applies_to_options.all')),
            TextColumn::make('section.name')->label(__('person_fields.section_field'))->placeholder('–')->toggleable(),
            TextColumn::make('people_count')->label(__('person_fields.values_count'))->alignEnd()->placeholder('–')
                ->state(fn (PersonField $record) => $record->isCore() ? null : PersonFieldValue::query()->where('person_field_id', $record->id)->distinct()->count('person_id'))
                // Numbers still to give in blocks (0.45): shown until they are all given.
                ->description(fn (PersonField $record) => $record->numbers_pending !== null ? __('person_fields.numbers_pending', ['count' => app(PersonFields::class)->pendingCount($record)]) : null),
            // N7: for a fixed field "Active" is "shown in the administration"; hiding one Kasmin uses asks first (its dependencies).
            SwitchColumn::make('active', __('person_fields.active'), self::class,
                name: fn (PersonField $record) => $record->isCore() ? CoreFields::label(CoreFields::keyOf($record)) : $record->name,
                confirm: fn (PersonField $record) => $record->isCore() && CoreFields::dependencies(CoreFields::keyOf($record)) !== '' ? CoreFields::dependencies(CoreFields::keyOf($record)) : null,
                allowed: fn (Model $record) => $record instanceof PersonField && self::whyLocked($record, 'shown') === null)
                ->tooltip(fn (PersonField $record): ?string => self::whyLocked($record, 'shown')),
        ])->recordActions([
            EditAction::make()->mutateRecordDataUsing(fn (array $data, PersonField $record): array => $record->isCore() ? $data : self::withChoices($data, $record))
                ->databaseTransaction()
                ->mutateDataUsing(fn (array $data, PersonField $record) => $record->isCore() ? $data : self::clean($data, $record))
                // N7: a fixed field changes through CoreFields (the same rules as REST and MCP).
                ->using(function (PersonField $record, array $data): PersonField {
                    /** @var array<string, mixed> $data */
                    if (! $record->isCore()) {
                        $record->update($data);

                        return $record;
                    }

                    return CoreFields::update(CoreFields::keyOf($record), ['name' => $data['name'] ?? '', 'help' => $data['help'] ?? '', 'section_id' => $data['section_id'] ?? null]
                        + array_filter(['shown_in_admin' => $data['active'] ?? null, 'portal' => $data['portal'] ?? null, 'required' => $data['required'] ?? null], fn ($v) => $v !== null));
                }),
            Action::make('assign_missing')->label(fn (PersonField $record) => __($record->type === 'date' ? 'person_fields.fill_missing' : 'person_fields.assign_missing'))
                ->icon(fn (PersonField $record) => $record->type === 'date' ? 'heroicon-o-calendar-days' : 'heroicon-o-hashtag')->color('gray')->requiresConfirmation()
                ->modalDescription(fn (PersonField $record) => $record->type === 'date' ? __('person_fields.fill_missing_hint') : null)
                ->visible(fn (PersonField $record) => $record->fillsItself() && $record->active && Permissions::current('people', 'edit') && ! self::areaLocked($record))
                ->action(function (PersonField $record): void {
                    // Within the time limit of the request; the rest follows in blocks (0.45).
                    self::numbersDone(app(PersonFields::class)->assignInTime($record), $record->type === 'date');
                }),
            DeleteAction::make()->visible(fn (PersonField $record) => ! $record->isCore() && ! self::areaLocked($record))->modalDescription(fn (PersonField $record) => __('person_fields.delete_hint', ['count' => PersonFieldValue::query()->where('person_field_id', $record->id)->distinct()->count('person_id')])),
        ]);
    }

    /**
     * The message after numbers (or dates) were given within the time of a request (0.45): how many, and how many follow.
     *
     * @param  array{assigned: int, remaining: int}  $result
     */
    public static function numbersDone(array $result, bool $dates = false): void
    {
        $notification = Notification::make()->title(trans_choice($dates ? 'person_fields.filled' : 'person_fields.assigned', $result['assigned'], ['count' => $result['assigned'], 'number' => '']));
        if ($result['remaining'] > 0) {
            $notification->body(__($dates ? 'person_fields.filled_rest' : 'person_fields.assigned_rest', ['count' => $result['remaining']]))->warning()->persistent();
        } else {
            $notification->success();
        }
        $notification->send();
    }

    /**
     * The sections of the fields (P8, 0.43): headings in an order, kept in one dialogue. A section that is removed keeps
     * its fields; they are shown under "More details" afterwards.
     */
    public static function sectionsAction(): Action
    {
        return Action::make('sections')->label(__('person_fields.sections'))->modalSubmitActionLabel(__('filament-actions::edit.single.modal.actions.save.label'))->icon('heroicon-o-queue-list')->color('gray')
            ->visible(fn () => static::mayEdit())
            ->modalDescription(__('person_fields.sections_hint'))
            ->fillForm(fn () => ['sections' => PersonFieldSection::query()->orderBy('sort')->orderBy('id')->get()->map(fn (PersonFieldSection $s) => ['id' => $s->id, 'name' => $s->name])->all()])
            ->schema([
                Repeater::make('sections')->hiddenLabel()->reorderable()->addActionLabel(__('person_fields.section_add'))->defaultItems(0)
                    ->schema([Hidden::make('id'), TextInput::make('name')->label(__('person_fields.section_name'))->required()->maxLength(150)])
                    ->rule(fn () => function (string $attribute, mixed $value, Closure $fail): void {
                        $names = array_map(fn ($row) => mb_strtolower(trim((string) (is_array($row) ? ($row['name'] ?? '') : ''))), is_array($value) ? array_values($value) : []);
                        if (count($names) !== count(array_unique($names))) {
                            $fail((string) __('admin.form.name_taken'));
                        }
                    }),
            ])
            ->action(function (array $data): void {
                self::saveSections(array_values((array) ($data['sections'] ?? [])));
                Notification::make()->title(__('person_fields.sections_saved'))->success()->send();
            });
    }

    /** @param  list<mixed>  $rows  [{id?, name}] in their order */
    public static function saveSections(array $rows): void
    {
        DB::transaction(function () use ($rows): void {
            $kept = array_values(array_filter(array_map(fn ($row) => is_array($row) ? (int) ($row['id'] ?? 0) : 0, $rows)));
            PersonFieldSection::query()->whereNotIn('id', $kept)->get()->each(fn (PersonFieldSection $s) => $s->delete());
            foreach ($rows as $i => $row) {
                if (! is_array($row)) {
                    continue;
                }
                $values = ['name' => trim((string) ($row['name'] ?? '')), 'sort' => ($i + 1) * 10];
                $section = (int) ($row['id'] ?? 0) > 0 ? PersonFieldSection::query()->find((int) $row['id']) : null;
                $section?->fill($values)->save() ?? PersonFieldSection::query()->create($values);
            }
        });
    }

    public static function getPages(): array
    {
        return ['index' => ManagePersonFields::route('/')];
    }
}

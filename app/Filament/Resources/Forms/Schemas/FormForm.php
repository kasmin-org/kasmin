<?php

namespace App\Filament\Resources\Forms\Schemas;

use App\Filament\Support\ChoicesEditor;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Group;
use App\Models\MailTemplate;
use App\Models\Person;
use App\Models\PersonField;
use App\Support\Fields\ReadyChoices;
use App\Support\Forms\Audience;
use App\Support\Forms\Columns;
use App\Support\Forms\FieldLabels;
use App\Support\Forms\Formats;
use App\Support\Forms\YearSinceBirth;
use App\Support\People\Children;
use App\Support\People\GroupTree;
use App\Support\People\PersonFields;
use App\Support\Records\UniqueName;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

/**
 * Form builder (SF01–SF09, FB06–FB08): fields with type, label and help text, sensitivity, carry-over and list use. A
 * field gets its internal key from the label when it is added (B8); answers and placeholders refer to it, so it does
 * not change when the label changes. The same holds for the columns of a repeatable group (Columns); the choices of a field are records of their own
 * (ChoicesEditor).
 */
class FormForm
{
    public static function configure(Schema $schema): Schema
    {
        $hint = fn (string $key) => ['heroicon-m-question-mark-circle', Children::text('admin.form.hints.'.$key)];

        return $schema->components([
            Section::make(__('admin.form.singular'))->columnSpanFull()->columns(['md' => 2])->schema([
                Checkbox::make('active')->label(__('admin.form.active'))->default(true),
                Select::make('kind')->label(__('admin.form.kind'))->options(__('admin.form.kinds'))->default('person')->required()->live()->disabledOn('edit')->hintIcon(...$hint('kind')),
                TextInput::make('name')->label(__('admin.form.name'))->required()->maxLength(200)->rule(fn (?Form $record) => new UniqueName(Form::query(), $record?->getKey())),
                Textarea::make('description')->label(__('admin.form.description')),
                Select::make('applies_to')->label(__('admin.form.applies_to'))
                    // Without children and legal guardians (V6) a form for children applies to nobody: not offered (kept if chosen before).
                    ->options(fn (?Form $record) => Children::used() || $record?->getAttribute('applies_to') === 'children' ? Audience::options() : array_diff_key(Audience::options(), ['children' => true]))->default('all')->required()->visible(fn ($get) => $get('kind') !== 'registration')
                    ->hintIcon(...$hint('applies_to'))->live()
                    ->saveRelationshipsUsing(fn (Form $record, $get) => Audience::setGroups($record, (string) $get('applies_to'), array_values(array_map(intval(...), (array) $get('groups'))), 'data.groups')),
                // Only for the members of some groups (P8, 0.43).
                Select::make('groups')->label(__('admin.form.applies_to_groups'))->helperText(fn (): string => Children::text('admin.form.applies_to_groups_hint'))->multiple()->searchable()->preload()
                    ->options(fn () => GroupTree::options())
                    ->visible(fn ($get) => $get('kind') !== 'registration' && $get('applies_to') === 'groups')->required(fn ($get) => $get('kind') !== 'registration' && $get('applies_to') === 'groups')
                    ->dehydrated(false)
                    ->loadStateFromRelationshipsUsing(fn (Select $component, ?Form $record) => $component->state($record !== null ? Audience::groupIds($record) : [])),
                // N4: from and up to which age (both included); before "applies until age" (exclusive).
                TextInput::make('min_age')->label(__('admin.form.min_age'))->integer()->minValue(0)->maxValue(120)->visible(fn ($get) => $get('kind') !== 'registration')
                    ->hintIcon(...$hint('min_age')),
                TextInput::make('max_age')->label(__('admin.form.max_age'))->integer()->minValue(0)->maxValue(120)->visible(fn ($get) => $get('kind') !== 'registration')
                    ->gte(fn ($get) => filled($get('min_age')) ? 'min_age' : null)->hintIcon(...$hint('max_age')),
                TextInput::make('confirm_every_days')->label(__('admin.form.confirm_every_days'))->numeric()->minValue(1)->visible(fn ($get) => $get('kind') !== 'registration')
                    ->hintIcon(...$hint('confirm_every_days')),
                Checkbox::make('family_emergency_contacts')->label(__('admin.form.family_emergency_contacts'))->visible(fn ($get) => $get('kind') !== 'registration')
                    ->hintIcon(...$hint('family_emergency_contacts')),
                // The version is no field (N4): every answer keeps it; the history of the form shows it.
            ]),
            // N4: what the safety sheet did by its key, as settings of every person form.
            Section::make(__('admin.form.behaviour'))->columnSpanFull()->columns(['md' => 2])->visible(fn ($get) => $get('kind') !== 'registration')->schema([
                Checkbox::make('health_data')->label(__('admin.form.health_data'))->hintIcon(...$hint('health_data')),
                Checkbox::make('track_missing')->label(__('admin.form.track_missing'))->hintIcon(...$hint('track_missing')),
                Checkbox::make('send_reminders')->label(__('admin.form.send_reminders'))->hintIcon(...$hint('send_reminders'))->live(),
                Select::make('reminder_template_id')->label(__('admin.form.reminder_template'))->options(fn () => self::mailTemplates())->searchable()
                    ->placeholder(__('admin.form.general_template'))->visible(fn ($get) => (bool) $get('send_reminders'))->hintIcon(...$hint('reminder_template')),
                Select::make('request_template_id')->label(__('admin.form.request_template'))->options(fn () => self::mailTemplates())->searchable()
                    ->placeholder(__('admin.form.general_template'))->visible(fn ($get) => (bool) $get('send_reminders')),
                Select::make('confirm_template_id')->label(__('admin.form.confirm_template'))->options(fn () => self::mailTemplates())->searchable()
                    ->placeholder(__('admin.form.general_template'))->visible(fn ($get) => (bool) $get('send_reminders')),
                Select::make('thanks_template_id')->label(__('admin.form.thanks_template'))->options(fn () => self::mailTemplates())->searchable()
                    ->placeholder(__('admin.form.no_thanks'))->hintIcon(...$hint('thanks_template')),
            ]),
            Section::make(__('admin.form.fields'))->columnSpanFull()->schema([
                // N4: every field starts collapsed; its label and type are in its title.
                Repeater::make('fields')->relationship()->orderColumn('sort')->label(__('admin.form.fields'))->hiddenLabel()->collapsible()->collapsed()->cloneable()
                    ->cloneAction(fn (Action $action): Action => $action->action(self::cloneField(...)))
                    ->itemLabel(fn (array $state) => (is_string($state['label'] ?? null) && $state['label'] !== '' ? $state['label'] : '…').' · '.__('admin.form.types.'.($state['type'] ?? 'text')))
                    ->addActionLabel(__('admin.form.add_field'))->columns(['md' => 2])
                    // A label only once per form (R14).
                    ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                        $double = FieldLabels::duplicates(array_map(fn ($row) => is_array($row) ? ($row['label'] ?? null) : null, is_array($value) ? array_values($value) : []));
                        if ($double !== []) {
                            $fail(FieldLabels::message($double));
                        }
                    })
                    ->mutateRelationshipDataBeforeFillUsing(fn (array $data, ?Form $record) => self::toRows($data, $record?->fields->firstWhere('id', $data['id'] ?? null)))
                    ->mutateRelationshipDataBeforeSaveUsing(fn (array $data, FormField $record) => self::fromRows($data, $record))
                    ->mutateRelationshipDataBeforeCreateUsing(fn (array $data) => self::fromRows($data, null))
                    ->schema([
                        // Questions on custom fields (V8) only in questions of an event, which answer once; a year since birth
                        // (package 02c) only in person forms, which know the person and its birth date.
                        Select::make('type')->label(__('admin.form.type'))->options(fn ($get) => array_diff_key((array) __('admin.form.types'), $get('../../kind') === 'registration' ? [YearSinceBirth::TYPE => 1] : ['person_field' => 1]))->required()->live()
                            // A year since birth needs more than years: what is usual is proposed, to change or take out.
                            ->afterStateUpdated(fn (mixed $state, Get $get, Set $set) => $state === YearSinceBirth::TYPE && blank($get('choices'))
                                ? $set('choices', ChoicesEditor::added([], ReadyChoices::besidesYears(), fn (): string => (string) Str::uuid())) : null),
                        TextInput::make('label')->label(__('admin.form.label'))->required(),
                        TextInput::make('help')->label(__('admin.form.help')),
                        Select::make('sensitivity')->label(__('admin.form.sensitivity'))->options(__('admin.form.sensitivities'))->default('normal')->required()
                            ->hintIcon(...$hint('sensitivity')),
                        Select::make('list_use')->label(__('admin.form.list_use'))->multiple()->options(__('admin.form.lists')),
                        Select::make('scope')->label(__('admin.form.scope'))->options(__('admin.form.scopes'))->default('participant')->required()->visible(fn ($get) => $get('../../kind') === 'registration'),
                        Checkbox::make('required')->label(__('admin.form.required')),
                        Checkbox::make('carry_over')->label(__('admin.form.carry_over'))->default(true)->hintIcon(...$hint('carry_over')),
                        ...self::options(),
                    ]),
            ]),
        ]);
    }

    /** @return array<int, string> the active mail templates for mails about forms (group "Forms" or "Event") */
    private static function mailTemplates(): array
    {
        return MailTemplate::query()->where('active', true)->whereIn('group', Form::MAIL_TEMPLATE_GROUPS)->orderBy('id')->get()
            ->mapWithKeys(fn (MailTemplate $t) => [$t->id => $t->label()])->all();
    }

    /**
     * All settings of a type are shown together, so saving never loses one of them.
     *
     * @return list<Component>
     */
    private static function options(): array
    {
        $is = fn (string ...$types): \Closure => fn (Get $get): bool => in_array($get('type'), $types, true);

        return [
            Checkbox::make('options.multiline')->label(__('admin.form.multiline'))->inline(false)->visible($is('text')),
            Checkbox::make('options.multiple')->label(__('fields.multiple'))->helperText(__('fields.multiple_hint'))->visible($is('choice')),
            ChoicesEditor::make($is('choice', YearSinceBirth::TYPE), needed: $is('choice')),
            Repeater::make('options.fields')->label(__('admin.form.sub_fields'))->addActionLabel(__('admin.form.add_column'))->columnSpanFull()->defaultItems(0)->reorderable()->maxItems(10)
                ->schema([Hidden::make('key'), TextInput::make('label')->label(__('admin.form.label'))->required()->maxLength(200)->distinct()])->visible($is('repeater')),
            Checkbox::make('options.number')->label(__('admin.form.with_number'))->inline(false)->visible($is('person')),
            Select::make('options.person_field')->label(__('person_fields.singular'))->options(fn () => self::customFields())->required($is('person_field'))->visible($is('person_field'))
                ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('person_fields.question_hint')),
            Select::make('options.format')->label(__('admin.form.format'))->options(Formats::options())->visible($is('text', 'person'))->hintIcon('heroicon-m-question-mark-circle', tooltip: __('admin.form.hints.format')),
            TextInput::make('options.min')->label(__('admin.form.min'))->numeric()->visible($is('number')),
            TextInput::make('options.max')->label(__('admin.form.max'))->numeric()->visible($is('number')),
            DatePicker::make('options.min')->label(__('admin.form.min'))->visible($is('date')),
            DatePicker::make('options.max')->label(__('admin.form.max'))->visible($is('date')),
        ];
    }

    /**
     * The choices and columns of a field as rows; a column keeps its key unseen.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function toRows(array $data, ?FormField $field): array
    {
        $data['choices'] = $field === null ? [] : ChoicesEditor::rows($field->choices);
        $options = is_array($data['options'] ?? null) ? $data['options'] : [];
        if (is_array($options['fields'] ?? null)) {
            $options['fields'] = array_map(fn (int|string $key, mixed $label): array => ['key' => (string) $key, 'label' => $label], array_keys($options['fields']), $options['fields']);
        }
        $data['options'] = $options;

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  FormField|null  $field  null: a new one, also a copy – its choices are its own, whatever ids the rows have
     * @return array<string, mixed>
     */
    private static function fromRows(array $data, ?FormField $field): array
    {
        if ($field === null && array_key_exists('choices', $data)) {
            $data['choices'] = ChoicesEditor::copied($data['choices']);
        }
        $options = is_array($data['options'] ?? null) ? $data['options'] : [];
        if (is_array($options['fields'] ?? null)) {
            $options['fields'] = Columns::keyed($options['fields'], (array) ($field->options['fields'] ?? []));
        }
        $options = array_filter($options, fn (mixed $option): bool => ! in_array($option, [null, '', false, []], true));
        $data['options'] = $options === [] ? null : $options;

        return $data;
    }

    /**
     * A copy of a field in the editor, with choices of its own.
     *
     * @param  array<array-key, mixed>  $arguments
     */
    private static function cloneField(array $arguments, Repeater $component): void
    {
        $items = $component->getRawState();
        $key = $arguments['item'] ?? null;
        if (! is_array($items) || ! is_string($key) || ! is_array($items[$key] ?? null)) {
            return;
        }
        $items[(string) $component->generateUuid()] = ['choices' => ChoicesEditor::copied($items[$key]['choices'] ?? [])] + $items[$key];
        $component->rawState($items);
        $component->collapsed(false, shouldMakeComponentCollapsible: false);
        $component->callAfterStateUpdated();
    }

    /** @return array<string, string> the custom fields the user may change, internal key => name (no automatic numbers) */
    private static function customFields(): array
    {
        $person = auth()->user();

        return app(PersonFields::class)->fields()->filter(fn (PersonField $f) => $f->type !== 'auto_number' && PersonFields::mayEdit($person instanceof Person ? $person : null, $f))
            ->mapWithKeys(fn (PersonField $f) => [$f->key => $f->name])->all();
    }

    /** @return list<string> */
    public static function types(): array
    {
        return FormField::TYPES;
    }
}

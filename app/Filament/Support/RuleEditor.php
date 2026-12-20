<?php

namespace App\Filament\Support;

use App\Models\EventRole;
use App\Models\FieldChoice;
use App\Models\Group;
use App\Models\MembershipType;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\Role;
use App\Support\Auth\Permissions;
use App\Support\Mail\Newsletter;
use App\Support\People\GroupMembers;
use App\Support\People\GroupTree;
use App\Support\People\PersonFields;
use App\Support\People\RuleBlocks;
use App\Support\People\RuleInput;
use App\Support\People\RuleText;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Support\Enums\Size;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The editor for rules in blocks (N11, 37 and 38): groups with rules and the conditions of automations.
 *
 *   People must fit [all rules (AND)]
 *   ┌ Age, from 18 ───────────────────────────┐
 *   ┌ Block: [at least one rule (OR)] ────────┐
 *   │  Role, Team   ·   Member of group, Kitchen  │
 *   └─────────────────────────────────────────┘   [Add rule] [Add block]
 *   In words: Age from 18 AND (Role Team OR Group Kitchen)   –   23 people fit at the moment.
 *
 * A row of the list is a rule or, with the mark "block", a block with its own list. The mark is only in the form: what is stored
 * comes from RuleInput::clean().
 */
final class RuleEditor
{
    /**
     * @param  string  $path  where the block is stored, e.g. "filter" or "config.conditions"
     * @param  Closure(Get): bool  $required  whether at least one rule is needed
     * @param  (Closure(Get): mixed)|null  $event  the event whose date and series count, if there is one
     * @param  int  $rules  how many empty rules a new form starts with
     * @return list<Component>
     */
    public static function fields(string $path, Closure $required, ?Closure $event = null, int $rules = 1): array
    {
        $open = fn (?Model $record): bool => ! self::isLocked($record, $path);

        return [
            self::match($path.'.match')->selectablePlaceholder(false)->required()->visible($open),
            self::rules($path.'.rules', 1)->defaultItems($rules)->minItems(fn (Get $get): int => $required($get) ? 1 : 0)->visible($open)
                ->mutateDehydratedStateUsing(fn (mixed $state): array => RuleInput::clean(['rules' => self::marked($state)])['rules']),
            View::make('filament.rule-preview')->columnSpanFull()->viewData(function (Get $get, ?Model $record) use ($path, $event): array {
                if (self::isLocked($record, $path)) {
                    return ['sentence' => RuleText::sentence(self::stored($record, $path)), 'count' => null, 'locked' => true];
                }
                $block = RuleInput::clean(['match' => $get($path.'.match'), 'rules' => self::marked($get($path.'.rules'))]);

                return ['sentence' => RuleText::sentence($block), 'count' => self::count($block, $event === null ? null : $event($get)), 'locked' => false];
            }),
        ];
    }

    /**
     * Rules on a custom field the user may not see are only shown in words and stay as they are: the form would bring their values into
     * the browser. For mutateFormDataBeforeFill() of the page that edits the record.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function withoutHidden(array $data, ?Model $record, string $path): array
    {
        if (self::isLocked($record, $path)) {
            Arr::forget($data, $path);
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    /**
     * The rules the form did not have are put back; for mutateFormDataBeforeSave() of the page, where the path is a part of an attribute.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function withStored(array $data, ?Model $record, string $path): array
    {
        if (self::isLocked($record, $path)) {
            Arr::set($data, $path, self::stored($record, $path));
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    private static function isLocked(?Model $record, string $path): bool
    {
        return RuleInput::hides(self::stored($record, $path));
    }

    /** @return array<array-key, mixed> the rules of the record as they are saved */
    private static function stored(?Model $record, string $path): array
    {
        $block = data_get($record?->getOriginal(Str::before($path, '.')), str_contains($path, '.') ? Str::after($path, '.') : null);

        return is_array($block) ? $block : [];
    }

    private static function match(string $name): Select
    {
        return Select::make($name)->label(__('rules.match'))->options(__('rules.matches'))->default('all')->live();
    }

    /** The list of rules and blocks; blocks only as deep as RuleBlocks allows. */
    private static function rules(string $name, int $level): Repeater
    {
        $deeper = $level < RuleBlocks::MAX_LEVELS;

        return Repeater::make($name)->label(__('rules.title'))->hiddenLabel()->columnSpanFull()->columns(['md' => 12])->reorderable(false)
            ->extraAttributes(['class' => 'kasmin-rules'])
            ->itemLabel(fn (array $state): ?string => self::marksBlock($state['block'] ?? null, $state['rules'] ?? null) ? (string) __('rules.block') : null)
            ->schema([
                Hidden::make('block')->formatStateUsing(fn (mixed $state, Get $get): bool => self::marksBlock($state, $get('rules')))->dehydrated(),
                ...self::rule(),
                self::match('match')->selectablePlaceholder(false)->columnSpan(['md' => 8])->visible(self::isBlock(...)),
                Checkbox::make('not')->label(__('rules.not'))->inline(false)->live()->columnSpan(['md' => 1]),
                ...($deeper ? [self::rules('rules', $level + 1)->defaultItems(0)->visible(self::isBlock(...))] : []),
            ])
            ->addable(false) // its button stands alone; here are two side by side
            ->belowContent([
                self::add('add_rule', null),
                ...($deeper ? [self::add('add_block', ['block' => true, 'match' => 'any', 'not' => false, 'rules' => [['op' => 'filled'], ['op' => 'filled']]])->tooltip(__('rules.add_block_hint'))] : []),
            ]);
    }

    /** @param  array<string, mixed>|null  $row  what the new row holds; null: an empty rule */
    private static function add(string $name, ?array $row): Action
    {
        return Action::make($name)->label(__('rules.'.$name))->color('gray')->button()->size(Size::Small)
            ->action(function (Action $action) use ($row): void {
                $list = $action->getSchemaContainer()?->getParentComponent();
                if (! $list instanceof Repeater) {
                    return;
                }
                $rows = (array) $list->getRawState();
                $key = (string) $list->generateUuid();
                $rows[$key] = [];
                $list->rawState($rows);
                $list->getChildSchema($key)?->fill($row);
                $list->callAfterStateUpdated();
            });
    }

    /** @return list<Component> the fields of a single rule */
    private static function rule(): array
    {
        $on = fn (string ...$fields): Closure => fn (Get $get): bool => ! self::isBlock($get) && in_array($get('field'), $fields, true);
        $with = fn (string ...$ops): Closure => fn (Get $get): bool => $on('person_field')($get) && in_array($get('op'), $ops, true);
        $empty = function (Set $set, string ...$keys): void {
            foreach ($keys as $key) {
                $set($key, null);
            }
        };

        return [
            // Another field, another value (38): an id of a role must never be taken for that of a group.
            Select::make('field')->label(__('rules.field'))->placeholder(__('rules.choose'))->options(fn (mixed $state): array => self::fieldOptions($state))->required()->live()->columnSpan(['md' => 4])
                ->visible(fn (Get $get): bool => ! self::isBlock($get))
                ->afterStateUpdated(function (Set $set) use ($empty): void {
                    $empty($set, 'value', 'min', 'max', 'person_field', 'field_value', 'from', 'to');
                    $set('op', 'filled');
                }),
            Select::make('value')->label(fn (Get $get): string => (string) __($get('field') === 'events' ? 'rules.as_role' : 'rules.value'))
                ->placeholder(fn (Get $get): string => (string) __($get('field') === 'events' ? 'rules.any_role' : 'rules.choose'))
                ->searchable()->live()->visible($on('membership', 'role', 'group', 'events', 'newsletter'))->columnSpan(fn (Get $get): array => ['md' => $get('field') === 'events' ? 3 : 5])
                ->required($on('membership', 'role', 'group', 'newsletter'))->options(fn (Get $get): array => self::valueOptions($get('field'))),
            // A custom field (V8): only fields the user may see, so a group never tells more than the person page.
            Select::make('person_field')->label(__('person_fields.singular'))->placeholder(__('rules.choose'))->options(fn (): array => self::customFields()->pluck('name', 'id')->all())
                ->required()->live()->visible($on('person_field'))->columnSpan(['md' => 4])
                ->afterStateUpdated(function (Set $set) use ($empty): void {
                    $empty($set, 'field_value', 'from', 'to');
                    $set('op', 'filled');
                }),
            Select::make('op')->label(__('rules.op'))->default('filled')->selectablePlaceholder(false)->required()->live()->visible($on('person_field'))->columnSpan(['md' => 4])
                ->options(fn (Get $get): array => array_intersect_key((array) __('rules.ops'), array_flip(self::ops(self::customField($get('person_field'))))))
                ->afterStateUpdated(fn (Set $set) => $empty($set, 'field_value', 'from', 'to')),
            TextInput::make('field_value')->label(__('rules.value'))->maxLength(255)->required()->live(onBlur: true)->columnSpan(['md' => 4])
                ->visible(fn (Get $get): bool => $with('equals', 'contains')($get) && self::customField($get('person_field'))?->takesChoices() !== true),
            // A choice of the field by its id, as every other value that is a record; one that is no longer offered still says who has it.
            Select::make('field_value')->label(__('rules.value'))->placeholder(__('rules.choose'))->searchable()->live()->required()->columnSpan(['md' => 4])
                ->visible(fn (Get $get): bool => $with('equals')($get) && self::customField($get('person_field'))?->takesChoices() === true)
                ->options(fn (Get $get): array => self::choices(self::customField($get('person_field')))),
            ...array_map(fn (string $name): TextInput => TextInput::make($name)->label(__('rules.'.$name))->maxLength(32)->live(onBlur: true)->visible($with('range'))->columnSpan(['md' => 4])
                ->requiredWithout($name === 'from' ? 'to' : 'from')->validationMessages(['required_without' => __('rules.limit_missing')])
                ->helperText(fn (Get $get): ?string => $name === 'from' && self::customField($get('person_field'))?->type === 'date' ? (string) __('rules.date_hint') : null)
                ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                    $field = self::customField($get('person_field'));
                    if ($field !== null && filled($value) && RuleInput::limit($field, $value) === null) {
                        $fail(__($field->type === 'date' ? 'rules.no_date' : 'rules.no_number'));
                    }
                }), ['from', 'to']),
            ...array_map(fn (string $name): TextInput => TextInput::make($name)->label(__($name === 'min' ? 'rules.from' : 'rules.to'))->integer()->minValue(0)->maxValue(100000)
                ->live(onBlur: true)->visible($on('age', 'events', 'member_years'))->columnSpan(['md' => 2])
                ->requiredWithout($name === 'min' ? 'max' : 'min')->validationMessages(['required_without' => __('rules.limit_missing')])
                ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $name): void {
                    if ($name === 'max' && is_numeric($value) && is_numeric($get('min')) && (int) $value < (int) $get('min')) {
                        $fail(__('rules.limits_swapped'));
                    }
                }), ['min', 'max']),
        ];
    }

    /** A row is a block by its mark; a row that was filled without one is a block when it has a list of its own. */
    private static function marksBlock(mixed $mark, mixed $rules): bool
    {
        return is_bool($mark) ? $mark : is_array($rules);
    }

    private static function isBlock(Get $get): bool
    {
        return self::marksBlock($get('block'), $get('rules'));
    }

    /**
     * The rows of the form as rules and blocks: hidden lists of rules are left out, the mark goes.
     *
     * @return list<array<string, mixed>>
     */
    private static function marked(mixed $rows): array
    {
        $rules = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            if (self::marksBlock($row['block'] ?? null, $row['rules'] ?? null)) {
                $rules[] = ['match' => $row['match'] ?? 'all', 'not' => $row['not'] ?? false, 'rules' => self::marked($row['rules'] ?? [])];

                continue;
            }
            $rule = [];
            foreach ($row as $key => $value) {
                if (is_string($key) && ! in_array($key, ['rules', 'match'], true)) {
                    $rule[$key] = $value;
                }
            }
            $rules[] = $rule;
        }

        return $rules;
    }

    /**
     * How many people the rules fit right now, before they are saved; null while a rule is not filled in, and for users who may not
     * see people or a custom field the rules ask for.
     *
     * @param  array{match: 'all'|'any', rules: list<array<string, mixed>>}  $block
     */
    private static function count(array $block, mixed $event): ?int
    {
        $rules = RuleBlocks::rules($block);
        if ($rules === [] || ! collect($rules)->every(RuleInput::complete(...)) || ! Permissions::current('people', 'view') || RuleInput::hides($block)) {
            return null;
        }
        $group = new Group(['kind' => 'dynamic', 'event_id' => is_numeric($event) ? (int) $event : null, 'filter' => $block]);

        return app(GroupMembers::class)->matching($group)->count();
    }

    /**
     * The fields there is something to choose from; the one that is chosen already stays.
     *
     * @return array<array-key, string>
     */
    private static function fieldOptions(mixed $chosen): array
    {
        $fields = array_filter((array) __('rules.fields'), is_string(...));

        $without = array_filter(['person_field' => self::customFields()->isEmpty(), 'newsletter' => ! Newsletter::enabled() && $chosen !== 'newsletter']);

        return array_diff_key($fields, $without);
    }

    /** @return array<int|string, string> */
    private static function valueOptions(mixed $field): array
    {
        return match ($field) {
            'membership' => MembershipType::query()->get()->mapWithKeys(fn (MembershipType $t) => [$t->id => $t->label()])->all(),
            'role' => Role::query()->get()->mapWithKeys(fn (Role $r) => [$r->id => $r->label()])->all(),
            'group' => GroupTree::options(),
            'events' => EventRole::catalogue(), // the role across the events of a series (V4)
            'newsletter' => array_filter((array) __('rules.newsletter'), is_string(...)),
            default => [],
        };
    }

    /** @return array<int, string> */
    private static function choices(?PersonField $field): array
    {
        return $field?->choices->mapWithKeys(fn (FieldChoice $choice): array => [$choice->id => $choice->active ? $choice->label : (string) __('fields.retired_label', ['choice' => $choice->label])])->all() ?? [];
    }

    /** @return list<string> the conditions that make sense for the type of the custom field */
    private static function ops(?PersonField $field): array
    {
        return match ($field?->type) {
            'number', 'date' => ['filled', 'equals', 'range'],
            'choice' => ['filled', 'equals'],
            default => ['filled', 'equals', 'contains'],
        };
    }

    private static function customField(mixed $id): ?PersonField
    {
        return is_numeric($id) ? self::customFields()->firstWhere('id', (int) $id) : null;
    }

    /** @return Collection<int, PersonField> the custom fields the user may see */
    private static function customFields(): Collection
    {
        return once(function () {
            $person = auth()->user();

            return app(PersonFields::class)->fields()->filter(fn (PersonField $f) => PersonFields::mayView($person instanceof Person ? $person : null, $f))->values()->toBase();
        });
    }
}

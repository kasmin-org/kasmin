<?php

namespace App\Support\People;

use App\Models\EventRole;
use App\Models\Group;
use App\Models\MembershipType;
use App\Models\PersonField;
use App\Models\Role;
use App\Support\Fields\Choices;
use App\Support\Input\DateText;
use App\Support\Records\Records;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Rules in blocks (RuleBlocks) as they are stored (N11, 37 and 38): every rule holds only what belongs to its field, with ids and
 * numbers as such. check() is for REST and MCP, clean() for the form, whose fields are checked where they stand (RuleEditor).
 */
final class RuleInput
{
    public const int MAX_RULES = 50;

    /** Conditions on a custom field (V8): has a value, equals (also: has this choice), contains (text), or lies within from–to (number, date). */
    public const array FIELD_OPS = ['filled', 'equals', 'contains', 'range'];

    /** What a rule on a field has besides "field" and "not". */
    private const array KEYS = [
        'age' => ['min', 'max'], 'events' => ['value', 'min', 'max'], 'membership' => ['value'], 'member_years' => ['min', 'max'], 'role' => ['value'], 'group' => ['value'], 'newsletter' => ['value'],
        'person_field' => ['person_field', 'op', 'field_value', 'from', 'to'],
    ];

    /**
     * Rules from REST or MCP: membership types, roles, groups, custom fields and their choices by their id or exact name. Every mistake is named
     * with its place ("filter.rules.1.rules.0.value"); what is unknown is refused, so that nobody gets a group with other members
     * than they asked for.
     *
     * @param  Group|null  $group  the group the rules are for, if it exists already
     * @return array{match: 'all'|'any', rules: list<array<string, mixed>>}
     *
     * @throws ValidationException|AuthorizationException
     */
    public static function check(mixed $block, string $path, ?Group $group = null): array
    {
        $errors = self::shape($block, $path);
        $block = is_array($block) ? $block : [];
        if ($errors === [] && count(RuleBlocks::rules($block)) > self::MAX_RULES) {
            $errors = [$path.'.rules' => ['At most '.self::MAX_RULES.' rules.']];
        }
        if ($errors === []) {
            $block = RuleBlocks::map($block, function (array $rule, string $at) use ($path, $group, &$errors): array {
                try {
                    return self::resolve($rule, $path.'.'.$at, $group);
                } catch (ValidationException $e) {
                    $errors += $e->errors();

                    return $rule;
                }
            });
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return self::clean($block);
    }

    /**
     * Only what is stored: no leftovers of another field, no empty values, no block without rules.
     *
     * @param  array<array-key, mixed>  $block
     * @return array{match: 'all'|'any', rules: list<array<string, mixed>>}
     */
    public static function clean(array $block): array
    {
        $rules = [];
        foreach (is_array($block['rules'] ?? null) ? $block['rules'] : [] as $part) {
            if (! is_array($part)) {
                continue;
            }
            $not = self::yes($part['not'] ?? false) ? ['not' => true] : [];
            if (RuleBlocks::isBlock($part)) {
                $inner = self::clean($part);
                if ($inner['rules'] !== []) {
                    $rules[] = ['match' => $inner['match']] + $not + $inner;
                }
            } elseif (is_string($part['field'] ?? null) && isset(self::KEYS[$part['field']])) {
                $rules[] = self::values($part) + $not;
            }
        }

        return ['match' => ($block['match'] ?? 'all') === 'any' ? 'any' : 'all', 'rules' => $rules];
    }

    /**
     * The rules as REST and MCP show them: the names of participant roles instead of their internal keys (V4), and of a rule on a
     * custom field the token may not see only that there is one.
     *
     * @param  array<array-key, mixed>  $block
     * @return array<array-key, mixed>
     */
    public static function shown(array $block): array
    {
        $roles = EventRole::catalogue();

        return RuleBlocks::map($block, fn (array $rule): array => match (true) {
            self::isHidden($rule) => ['field' => 'person_field', 'hidden' => true] + array_intersect_key($rule, ['not' => true]),
            ($rule['field'] ?? null) === 'events' && is_string($rule['value'] ?? null) => array_replace($rule, ['value' => $roles[$rule['value']] ?? $rule['value']]),
            default => $rule,
        });
    }

    /**
     * The rules as the log keeps them: of a rule on a custom field only which field it is. Its value says something about everybody who
     * fits (an allergy), and the log is also read by people who may not see the field.
     *
     * @param  array<array-key, mixed>  $block
     * @return array<array-key, mixed>
     */
    public static function logged(array $block): array
    {
        return RuleBlocks::map($block, fn (array $rule): array => array_replace($rule, array_fill_keys(array_keys(array_intersect_key($rule, ['field_value' => true, 'from' => true, 'to' => true])), '…')));
    }

    /**
     * Whether a rule is on a custom field that whoever asks may not see: its value, and who fits, would tell what the field says. Of a field that is
     * deleted nobody knows any more who might see it: its rule is shown only to who may see every field.
     *
     * @param  array<array-key, mixed>  $block
     */
    public static function hides(array $block): bool
    {
        return collect(RuleBlocks::rules($block))->contains(self::isHidden(...));
    }

    /** @param  array<string, mixed>  $rule */
    private static function isHidden(array $rule): bool
    {
        if (($rule['field'] ?? null) !== 'person_field' || blank($rule['person_field'] ?? null)) {
            return false;
        }
        // Also a field that is switched off: the rule still holds its value.
        $field = app(PersonFields::class)->find($rule['person_field']);

        return $field !== null ? ! PersonFields::visibleNow($field) : ! PersonFields::allVisibleNow();
    }

    /**
     * Whether the rule says something: the form shows a rule that is not filled in yet, and it fits nobody.
     *
     * @param  array<string, mixed>  $rule
     */
    public static function complete(array $rule): bool
    {
        $rule = self::values($rule);

        return match ($rule['field'] ?? '') {
            'age', 'events', 'member_years' => isset($rule['min']) || isset($rule['max']),
            'person_field' => isset($rule['person_field']) && match ($rule['op'] ?? 'filled') {
                'equals', 'contains' => isset($rule['field_value']),
                'range' => isset($rule['from']) || isset($rule['to']),
                default => true,
            },
            default => isset($rule['value']),
        };
    }

    /**
     * A limit of a custom field as it is stored: a number with a point, a date as 2027-06-30 or relative to today (today, today+30,
     * today-7); null when it is neither, or when the field has no limits (text, choices).
     */
    public static function limit(PersonField $field, mixed $text): ?string
    {
        $text = is_scalar($text) ? trim((string) $text) : '';

        return match ($field->type) {
            'number' => is_numeric($number = str_replace(',', '.', $text)) ? $number : null,
            'date' => preg_match('/^today([+-]\d{1,5})?$/D', $text) === 1 ? $text : DateText::parse($text),
            default => null,
        };
    }

    /** @return array<string, list<string>> */
    private static function shape(mixed $block, string $path, int $level = 1): array
    {
        if (! is_array($block)) {
            return [$path => ['Give an object with match and rules.']];
        }
        $errors = self::unknown($block, $level === 1 ? ['match', 'rules'] : ['match', 'not', 'rules'], $path);
        if ($level > RuleBlocks::MAX_LEVELS) {
            return $errors + [$path => ['At most '.RuleBlocks::MAX_LEVELS.' blocks inside each other.']];
        }
        if (! in_array($block['match'] ?? 'all', ['all', 'any'], true)) {
            $errors[$path.'.match'][] = 'Give all (every rule, AND) or any (at least one rule, OR).';
        }
        $errors += self::boolean($block, $path);
        if (! is_array($block['rules'] ?? [])) {
            return $errors + [$path.'.rules' => ['Give a list of rules and blocks.']];
        }
        foreach ($block['rules'] ?? [] as $i => $part) {
            $at = $path.'.rules.'.$i;
            $errors += match (true) {
                ! is_array($part) => [$at => ['Give a rule {field, …} or a block {match, rules}.']],
                RuleBlocks::isBlock($part) => self::shape($part, $at, $level + 1),
                isset($part['hidden']) => [$at => ['This rule is on a custom field the token may not see. Leave the rules out to keep them as they are.']],
                ! is_string($part['field'] ?? null) || ! isset(self::KEYS[$part['field']]) => [$at.'.field' => ['Give one of: '.implode(', ', array_keys(self::KEYS)).'.']],
                default => self::unknown($part, ['field', 'not', ...self::KEYS[$part['field']]], $at) + self::boolean($part, $at),
            };
        }

        return $errors;
    }

    /**
     * One rule with the ids in place of names.
     *
     * @param  array<string, mixed>  $rule
     * @return array<string, mixed>
     *
     * @throws ValidationException|AuthorizationException
     */
    private static function resolve(array $rule, string $at, ?Group $group): array
    {
        $fail = fn (string $key, string $message): never => throw ValidationException::withMessages([$at.'.'.$key => $message]);
        $limits = [];
        foreach (['min', 'max'] as $key) {
            if (filled($rule[$key] ?? null)) {
                $limits[$key] = filter_var($rule[$key], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100000]]);
                if ($limits[$key] === false) {
                    $fail($key, 'Give a whole number from 0 on.');
                }
            }
        }
        if (isset($limits['min'], $limits['max']) && $limits['min'] > $limits['max']) {
            $fail('max', 'max must not be below min.');
        }
        $value = $rule['value'] ?? null;
        if (filled($value)) {
            $rule['value'] = match ($rule['field']) {
                'membership' => Records::require(MembershipType::query(), $value, $at.'.value')->id,
                'role' => Records::require(Role::query(), $value, $at.'.value')->id,
                'group' => Records::require(Group::query(), $value, $at.'.value')->id,
                'newsletter' => in_array($value, ['subscribed', 'only'], true) ? $value : $fail('value', 'Give subscribed or only.'),
                default => EventRole::catalogueKey($value) ?? $fail('value', 'Unknown role: give its exact name.'),
            };
        }
        if ($rule['field'] === 'group' && $group !== null && ($rule['value'] ?? null) === $group->id) {
            $fail('value', 'A group cannot depend on itself.');
        }
        if ($rule['field'] === 'person_field') {
            $rule = self::onField($rule, $fail);
        }
        if (! self::complete($rule)) {
            $fail(match ($rule['field']) {
                'age', 'events', 'member_years' => 'min', 'person_field' => ($rule['op'] ?? '') === 'range' ? 'from' : 'field_value', default => 'value',
            }, in_array($rule['field'], ['age', 'events', 'member_years'], true) ? 'Give min, max or both.' : 'The value is missing.');
        }

        return $rule;
    }

    /**
     * A rule on a custom field: the field must exist and the token must see it – a rule would otherwise tell who has which value.
     *
     * @param  array<string, mixed>  $rule
     * @param  \Closure(string, string): never  $fail
     * @return array<string, mixed>
     *
     * @throws ValidationException|AuthorizationException
     */
    private static function onField(array $rule, \Closure $fail): array
    {
        $field = app(PersonFields::class)->findActive($rule['person_field'] ?? null) ?? $fail('person_field', 'Unknown custom field: give its id or its exact name.');
        if (! PersonFields::visibleNow($field)) {
            throw new AuthorizationException('A rule on the custom field '.$field->name.' needs the scope '.PersonFields::apiScope($field->view_area).'.');
        }
        $rule['person_field'] = $field->id;
        if (! in_array($rule['op'] ?? 'filled', self::FIELD_OPS, true)) {
            $fail('op', 'Give one of: '.implode(', ', self::FIELD_OPS).'.');
        }
        if (filled($rule['field_value'] ?? null) && (! is_scalar($rule['field_value']) || mb_strlen((string) $rule['field_value']) > 255)) {
            $fail('field_value', 'Give a text of at most 255 characters.');
        }
        if ($field->takesChoices()) {
            if (! in_array($rule['op'] ?? 'filled', ['filled', 'equals'], true)) {
                $fail('op', 'A custom field with choices has only filled and equals.');
            }
            if (filled($rule['field_value'] ?? null)) {
                $rule['field_value'] = Choices::named($field->choices, $rule['field_value'])->id ?? $fail('field_value', 'Give a choice of the field by its id or its exact label.');
            }
        }
        if (($rule['op'] ?? null) === 'range') {
            if (! in_array($field->type, ['number', 'date'], true)) {
                $fail('op', 'Only custom fields with numbers or dates have a range.');
            }
            foreach (['from', 'to'] as $key) {
                if (filled($rule[$key] ?? null)) {
                    $rule[$key] = self::limit($field, $rule[$key]) ?? $fail($key, $field->type === 'date' ? 'Give a date (2027-06-30), today, today+30 or today-7.' : 'Give a number.');
                }
            }
        }

        return $rule;
    }

    /**
     * The field of the rule and the values that belong to it.
     *
     * @param  array<array-key, mixed>  $given
     * @return array<string, mixed>
     */
    private static function values(array $given): array
    {
        $field = is_string($given['field'] ?? null) ? $given['field'] : '';
        $op = in_array($given['op'] ?? null, self::FIELD_OPS, true) ? $given['op'] : 'filled';
        $custom = $field === 'person_field' && $op !== 'filled' ? app(PersonFields::class)->findActive($given['person_field'] ?? null) : null;
        $values = ['field' => $field];
        foreach (self::KEYS[$field] ?? [] as $key) {
            $value = match ($key) {
                'op' => $op,
                'field_value' => in_array($op, ['equals', 'contains'], true) ? ($given[$key] ?? null) : null,
                'from', 'to' => $op !== 'range' ? null : ($custom === null ? null : self::limit($custom, $given[$key] ?? null)) ?? $given[$key] ?? null,
                default => $given[$key] ?? null,
            };
            if (! is_scalar($value) || trim((string) $value) === '') {
                continue;
            }
            $text = trim((string) $value);
            $isText = in_array($key, ['op', 'from', 'to'], true) || ($key === 'value' && in_array($field, ['events', 'newsletter'], true))
                || ($key === 'field_value' && $custom?->takesChoices() !== true); // a choice: its id
            $values[$key] = $isText ? $text : (int) $text;
        }

        return $values;
    }

    /**
     * @param  array<array-key, mixed>  $given
     * @param  list<string>  $known
     * @return array<string, list<string>>
     */
    private static function unknown(array $given, array $known, string $path): array
    {
        $unknown = array_diff(array_map(strval(...), array_keys($given)), $known);

        return $unknown === [] ? [] : [$path => ['Unknown: '.implode(', ', $unknown).'. Possible here: '.implode(', ', $known).'.']];
    }

    /**
     * @param  array<array-key, mixed>  $given
     * @return array<string, list<string>>
     */
    private static function boolean(array $given, string $path): array
    {
        return filter_var($given['not'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === null ? [$path.'.not' => ['Give true or false.']] : [];
    }

    private static function yes(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}

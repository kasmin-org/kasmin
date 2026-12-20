<?php

namespace App\Support\People;

use App\Models\EventRole;
use App\Models\Group;
use App\Models\MembershipType;
use App\Models\PersonField;
use App\Models\Role;
use App\Support\Fields\Choices;
use App\Support\Input\DateText;

/**
 * Rules in blocks (RuleBlocks) in plain words (N11, 37), e.g. "Age from 18 AND (Role Team OR Group Kitchen)". What is not filled in
 * yet or no longer exists is "…"; a custom field the user may not see is named without its name and value.
 */
final class RuleText
{
    /** @param  array<array-key, mixed>  $block */
    public static function sentence(array $block): string
    {
        return RuleBlocks::sentence($block, self::rule(...), ['all' => (string) __('rules.and'), 'any' => (string) __('rules.or'), 'not' => (string) __('rules.turned')]);
    }

    /** @param  array<string, mixed>  $rule */
    private static function rule(array $rule): string
    {
        $value = $rule['value'] ?? null;
        $id = is_numeric($value) ? (int) $value : 0;

        return match ($rule['field']) {
            'age' => self::say('age', ['range' => self::range($rule['min'] ?? null, $rule['max'] ?? null)]),
            'events' => blank($value) ? self::say('events', ['range' => self::range($rule['min'] ?? null, $rule['max'] ?? null)])
                : self::say('events_role', ['name' => is_string($value) ? EventRole::catalogue()[$value] ?? null : null, 'range' => self::range($rule['min'] ?? null, $rule['max'] ?? null)]),
            'membership' => self::say('membership', ['name' => MembershipType::query()->find($id)?->label()]),
            'member_years' => self::say('member_years', ['range' => self::range($rule['min'] ?? null, $rule['max'] ?? null)]),
            'role' => self::say('role', ['name' => Role::query()->find($id)?->label()]),
            'group' => self::say('group', ['name' => Group::query()->find($id)?->name]),
            'newsletter' => self::say($value === 'only' ? 'newsletter_only' : 'newsletter'),
            'person_field' => self::field($rule),
            default => '…',
        };
    }

    /** @param  array<string, mixed>  $rule */
    private static function field(array $rule): string
    {
        if (blank($rule['person_field'] ?? null)) {
            return self::say('field', ['name' => null]);
        }
        $field = app(PersonFields::class)->findActive($rule['person_field']);
        if ($field === null || ! PersonFields::visibleNow($field)) {
            return self::say($field === null ? 'field_gone' : 'field_hidden');
        }
        $value = is_scalar($rule['field_value'] ?? null) ? (string) $rule['field_value'] : null;
        if ($field->takesChoices() && filled($value)) { // a choice by its label, also one that is no longer offered
            $choice = Choices::named($field->choices, (int) $value);
            if ($choice === null) {
                return self::say('choice_gone', ['name' => $field->name]);
            }
            $value = $choice->label;
        }
        $limit = fn (string $key): ?string => blank($rule[$key] ?? null) ? null : self::limit($field, $rule[$key]);

        return match ($rule['op'] ?? 'filled') {
            'equals' => self::say('field_equals', ['name' => $field->name, 'value' => $value]),
            'contains' => self::say('field_contains', ['name' => $field->name, 'value' => $value]),
            'range' => self::say('field_range', ['name' => $field->name, 'range' => self::range($limit('from'), $limit('to'))]),
            default => self::say('field_filled', ['name' => $field->name]),
        };
    }

    /** A date as people read it: 30.06.2027, "today", "today + 30 days"; a number as it is. */
    private static function limit(PersonField $field, mixed $limit): string
    {
        $stored = RuleInput::limit($field, $limit);
        if ($stored === null || $field->type !== 'date') {
            return $stored ?? '…';
        }
        if (! str_starts_with($stored, 'today')) {
            return DateText::show($stored);
        }
        $days = (int) substr($stored, 5);

        return $days === 0 ? (string) __('rules.today') : trans_choice($days > 0 ? 'rules.today_plus' : 'rules.today_minus', abs($days), ['days' => abs($days)]);
    }

    /** "from 18", "up to 14", "from 6 to 14", "exactly 14". */
    private static function range(mixed $from, mixed $to): string
    {
        $from = is_scalar($from) ? trim((string) $from) : '';
        $to = is_scalar($to) ? trim((string) $to) : '';

        return match (true) {
            $from === '' && $to === '' => '…',
            $to === '' => (string) __('rules.range.from', ['from' => $from]),
            $from === '' => (string) __('rules.range.to', ['to' => $to]),
            $from === $to => (string) __('rules.range.exactly', ['value' => $from]),
            default => (string) __('rules.range.between', ['from' => $from, 'to' => $to]),
        };
    }

    /** @param  array<string, string|null>  $with */
    private static function say(string $what, array $with = []): string
    {
        return (string) __('rules.says.'.$what, array_map(fn (?string $text): string => $text === null || $text === '' ? '…' : $text, $with));
    }
}

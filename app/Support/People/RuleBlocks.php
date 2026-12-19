<?php

namespace App\Support\People;

use Closure;

/**
 * Rules in blocks (N11, 37) – of groups with rules and of the conditions of automations:
 *
 *   {"match": "all" | "any", "not": false, "rules": [ rule or block, … ]}
 *
 *   age from 18  AND  (role Team  OR  group Kitchen)  AND  NOT (member of Board)
 *
 * A block is true when all (AND) or any (OR) of its parts are; "not" turns it round. At most MAX_LEVELS blocks inside each other.
 * A block without rules says nothing and is left out; without any rule nobody fits – an empty filter must not mean everybody.
 *
 * A rule that cannot be answered (its own field was deleted or switched off) is neither true nor false. It never puts anybody in,
 * also not inside a "not": otherwise switching off a field would put everybody into the group and into the steps of automations.
 *
 *   AND: one false ► false, else one unknown ► unknown      OR: one true ► true, else one unknown ► unknown      NOT unknown ► unknown
 */
final class RuleBlocks
{
    public const int MAX_LEVELS = 3;

    /** @param  array<array-key, mixed>  $part  an entry of "rules": a rule or a block */
    public static function isBlock(array $part): bool
    {
        return array_key_exists('rules', $part);
    }

    /**
     * Whether the rules are met: only a clear yes counts.
     *
     * @param  array<array-key, mixed>  $block
     * @param  Closure(array<string, mixed>): ?bool  $rule  the answer of one rule without its "not"; null: it cannot be answered
     */
    public static function fits(array $block, Closure $rule): bool
    {
        return self::rules($block) !== [] && self::answer($block, $rule) === true;
    }

    /**
     * All single rules, whatever block they are in.
     *
     * @param  array<array-key, mixed>  $block
     * @return list<array<string, mixed>>
     */
    public static function rules(array $block): array
    {
        $rules = [];
        foreach (self::parts($block) as $part) {
            array_push($rules, ...(self::isBlock($part) ? self::rules($part) : [$part]));
        }

        return $rules;
    }

    /**
     * How many blocks are inside each other, the outermost included.
     *
     * @param  array<array-key, mixed>  $block
     */
    public static function levels(array $block): int
    {
        return 1 + max([0, ...array_map(fn (array $part): int => self::isBlock($part) ? self::levels($part) : 0, self::parts($block))]);
    }

    /**
     * The same blocks with every rule changed (e.g. names into ids); $path is where it stands ("rules.1.rules.0").
     *
     * @param  array<array-key, mixed>  $block
     * @param  Closure(array<string, mixed>, string): array<string, mixed>  $change
     * @return array<array-key, mixed>
     */
    public static function map(array $block, Closure $change, string $path = ''): array
    {
        $rules = [];
        foreach (is_array($block['rules'] ?? null) ? $block['rules'] : [] as $i => $part) {
            if (is_array($part)) {
                /** @var array<string, mixed> $part */
                $at = $path.'rules.'.$i;
                $rules[] = self::isBlock($part) ? self::map($part, $change, $at.'.') : $change($part, $at);
            }
        }

        return array_replace($block, ['rules' => $rules]);
    }

    /**
     * The rules as one sentence, e.g. "Age from 18 AND (Role: Team OR Group: Kitchen)".
     *
     * @param  array<array-key, mixed>  $block
     * @param  Closure(array<string, mixed>): string  $text  one rule as text, without its "not"
     * @param  array{all: string, any: string, not: string}  $words
     */
    public static function sentence(array $block, Closure $text, array $words, bool $outermost = true): string
    {
        $parts = [];
        foreach (self::parts($block) as $part) {
            $parts[] = self::isBlock($part) ? self::sentence($part, $text, $words, false) : (self::turned($part) ? $words['not'].' ' : '').$text($part);
        }
        $sentence = implode(' '.(self::any($block) ? $words['any'] : $words['all']).' ', $parts);
        if (self::turned($block)) {
            return $words['not'].' ('.$sentence.')';
        }

        return $outermost || count($parts) === 1 ? $sentence : '('.$sentence.')';
    }

    /**
     * @param  array<array-key, mixed>  $block
     * @param  Closure(array<string, mixed>): ?bool  $rule
     */
    private static function answer(array $block, Closure $rule): ?bool
    {
        $any = self::any($block);
        $result = ! $any;
        foreach (self::parts($block) as $part) {
            $answer = self::isBlock($part) ? self::answer($part, $rule) : self::turn($part, $rule($part));
            if ($answer === $any) {
                return self::turn($block, $any); // decided: one true of an OR, one false of an AND
            }
            $result = $answer === null ? null : $result;
        }

        return self::turn($block, $result);
    }

    /**
     * The rules and the blocks that hold any rule; anything else in the list says nothing.
     *
     * @param  array<array-key, mixed>  $block
     * @return list<array<string, mixed>>
     */
    private static function parts(array $block): array
    {
        $parts = is_array($block['rules'] ?? null) ? $block['rules'] : [];

        /** @var list<array<string, mixed>> */
        return array_values(array_filter($parts, fn (mixed $part): bool => is_array($part) && (self::isBlock($part) ? self::rules($part) !== [] : is_string($part['field'] ?? null))));
    }

    /** @param  array<array-key, mixed>  $part */
    private static function turn(array $part, ?bool $answer): ?bool
    {
        return $answer === null || ! self::turned($part) ? $answer : ! $answer;
    }

    /** @param  array<array-key, mixed>  $part */
    private static function turned(array $part): bool
    {
        return filter_var($part['not'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /** @param  array<array-key, mixed>  $block */
    private static function any(array $block): bool
    {
        return ($block['match'] ?? 'all') === 'any';
    }
}

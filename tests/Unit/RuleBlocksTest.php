<?php

namespace Tests\Unit;

use App\Support\People\RuleBlocks;
use PHPUnit\Framework\TestCase;

/** N11 (37): rules of groups and conditions of automations in blocks of AND, OR and NOT. */
class RuleBlocksTest extends TestCase
{
    /** @return array<string, mixed> a rule whose answer is its name: t(rue), f(alse), u(nknown) */
    private static function rule(string $answer, bool $not = false): array
    {
        return ['field' => $answer, 'not' => $not];
    }

    /** @param  array<string, mixed>  $rule */
    private static function text(array $rule): string
    {
        return is_string($rule['field']) ? $rule['field'] : '';
    }

    /**
     * @param  array<string, mixed>  ...$rules
     * @return array<string, mixed>
     */
    private static function and(array ...$rules): array
    {
        return ['match' => 'all', 'rules' => $rules];
    }

    /**
     * @param  array<string, mixed>  ...$rules
     * @return array<string, mixed>
     */
    private static function or(array ...$rules): array
    {
        return ['match' => 'any', 'rules' => $rules];
    }

    /** @param  array<string, mixed>  $block */
    private static function fits(array $block): bool
    {
        return RuleBlocks::fits($block, fn (array $rule): ?bool => match ($rule['field']) {
            't' => true, 'f' => false, default => null,
        });
    }

    public function test_and_or_not_and_blocks_inside_each_other(): void
    {
        [$t, $f] = [self::rule('t'), self::rule('f')];
        $this->assertTrue(self::fits(self::and($t, $t)));
        $this->assertFalse(self::fits(self::and($t, $f)));
        $this->assertTrue(self::fits(self::or($f, $t)));
        $this->assertFalse(self::fits(self::or($f, $f)));
        $this->assertTrue(self::fits(self::and(self::rule('f', not: true))));
        $this->assertTrue(self::fits(self::and($t, self::or($f, $t))), 'A AND (B OR C)');
        $this->assertFalse(self::fits(self::and($f, self::or($f, $t))));
        $this->assertTrue(self::fits(self::or($f, self::and($t, self::or($f, $t)))), 'three levels');
        $this->assertFalse(self::fits(self::and($t, ['not' => true] + self::or($f, $t))), 'A AND NOT (B OR C)');
        $this->assertTrue(self::fits(['not' => true] + self::and($t, $f)), 'the outermost block too');
        $this->assertTrue(self::fits(['rules' => [$t]]), 'AND unless said otherwise');
    }

    public function test_without_a_rule_nobody_fits_and_empty_blocks_say_nothing(): void
    {
        $t = self::rule('t');
        foreach ([[], self::and(), ['not' => true] + self::and(), self::and(self::or()), self::or(['not' => true] + self::and()), ['rules' => ['x', null, ['not' => true]]], ['rules' => 'x']] as $block) {
            $this->assertFalse(self::fits($block), (string) json_encode($block));
        }
        $this->assertTrue(self::fits(self::and($t, self::or())), 'an empty OR beside it does not make it false');
        $this->assertTrue(self::fits(self::and($t, ['not' => true] + self::and())));
    }

    public function test_a_rule_that_cannot_be_answered_never_puts_anybody_in(): void
    {
        [$t, $f, $u] = [self::rule('t'), self::rule('f'), self::rule('u')];
        $this->assertFalse(self::fits(self::and($u)));
        $this->assertFalse(self::fits(self::and(self::rule('u', not: true))), 'also as "not"');
        $this->assertFalse(self::fits(['not' => true] + self::and($u)));
        $this->assertFalse(self::fits(['not' => true] + self::and($t, $u)), 'NOT (yes AND unknown) is unknown');
        $this->assertFalse(self::fits(self::and($t, ['not' => true] + self::or($f, $u))));
        $this->assertTrue(self::fits(self::or($u, $t)), 'another rule of an OR still counts');
        $this->assertTrue(self::fits(self::or($t, $u)));
        $this->assertTrue(self::fits(['not' => true] + self::and($f, $u)), 'NOT (no AND unknown) is certain');
        $this->assertTrue(self::fits(['not' => true] + self::and($u, $f)), 'whatever the order');
    }

    public function test_levels_rules_and_changes(): void
    {
        $block = self::and(self::rule('a'), self::or(self::rule('b'), self::and(self::rule('c'))), self::or());
        $this->assertSame(3, RuleBlocks::levels($block));
        $this->assertSame(1, RuleBlocks::levels(self::and(self::rule('a'))));
        $this->assertSame(['a', 'b', 'c'], array_column(RuleBlocks::rules($block), 'field'));
        $paths = [];
        $changed = RuleBlocks::map($block, function (array $rule, string $path) use (&$paths): array {
            $paths[] = $path;

            return ['field' => strtoupper(self::text($rule))] + $rule;
        });
        $this->assertSame(['rules.0', 'rules.1.rules.0', 'rules.1.rules.1.rules.0'], $paths);
        $this->assertSame(['A', 'B', 'C'], array_column(RuleBlocks::rules($changed), 'field'));
        $this->assertSame('any', data_get($changed, 'rules.1.match'));
    }

    public function test_the_rules_as_a_sentence(): void
    {
        $words = ['all' => 'UND', 'any' => 'ODER', 'not' => 'NICHT'];
        $say = fn (array $block): string => RuleBlocks::sentence($block, self::text(...), $words);
        $this->assertSame('Alter ab 18 UND (Team ODER Küche)', $say(self::and(self::rule('Alter ab 18'), self::or(self::rule('Team'), self::rule('Küche')))));
        $this->assertSame('Team UND NICHT Küche', $say(self::and(self::rule('Team'), self::rule('Küche', not: true))));
        $this->assertSame('Team UND NICHT (A ODER B)', $say(self::and(self::rule('Team'), ['not' => true] + self::or(self::rule('A'), self::rule('B')))));
        $this->assertSame('Team UND Küche', $say(self::and(self::rule('Team'), self::or(self::rule('Küche')), self::or())), 'no brackets around one rule, nothing for an empty block');
        $this->assertSame('NICHT (Team)', $say(['not' => true] + self::and(self::rule('Team'))));
        $this->assertSame('', $say([]));
    }
}

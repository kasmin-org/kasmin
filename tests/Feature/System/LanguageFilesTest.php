<?php

namespace Tests\Feature\System;

use Tests\TestCase;

/**
 * The language files: a key given twice in the same array is silently the last one in PHP – the first text is dead and
 * a translator may correct the wrong one. Every key is given once.
 */
class LanguageFilesTest extends TestCase
{
    public function test_no_key_is_given_twice_in_the_same_array(): void
    {
        $twice = [];
        foreach (glob(base_path('lang/*/*.php')) ?: [] as $file) {
            foreach ($this->duplicates((string) file_get_contents($file)) as $key) {
                $twice[] = basename(dirname($file)).'/'.basename($file).': '.$key;
            }
        }
        $this->assertSame([], $twice);
    }

    /**
     * 0.34.1: validation messages in German. Laravel brings them only in English, so a German installation showed "The name
     * field is required." in every form; lang/de/validation.php has every rule of the framework's file.
     */
    public function test_validation_messages_are_german_for_every_rule(): void
    {
        /** @var array<string, mixed> $english */
        $english = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php');
        /** @var array<string, mixed> $german */
        $german = require base_path('lang/de/validation.php');
        $this->assertSame($this->ruleKeys($english), $this->ruleKeys($german));

        app()->setLocale('de');
        $validator = validator(['name' => '', 'phone' => str_repeat('1', 50)], ['name' => 'required', 'phone' => 'max:40'], [], ['name' => 'Name', 'phone' => 'Telefon']);
        $this->assertSame(['Das Feld Name ist ein Pflichtfeld.', 'Das Feld Telefon darf höchstens 40 Zeichen lang sein.'], $validator->errors()->all());
        app()->setLocale('en');
        $this->assertSame('The name field is required.', validator(['name' => ''], ['name' => 'required'])->errors()->first('name'));
    }

    /**
     * The rules of a validation file ("required", "max.string" …), without the custom messages and attributes.
     *
     * @param  array<string, mixed>  $lines
     * @return list<string>
     */
    private function ruleKeys(array $lines): array
    {
        $keys = [];
        foreach ($lines as $rule => $text) {
            if (in_array($rule, ['custom', 'attributes'], true)) {
                continue;
            }
            if (is_array($text)) {
                foreach (array_keys($text) as $kind) {
                    $keys[] = $rule.'.'.$kind;
                }
            } else {
                $keys[] = (string) $rule;
            }
        }
        sort($keys);

        return $keys;
    }

    /** @return list<string> the keys that appear twice in one array, with the keys of the arrays around them */
    private function duplicates(string $code): array
    {
        $tokens = array_values(array_filter(token_get_all($code), fn ($t) => ! is_array($t) || ! in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
        /** @var list<array{key: string, seen: array<string, true>}> $stack */
        $stack = [];
        $found = [];
        $pending = '';
        foreach ($tokens as $i => $token) {
            $text = is_array($token) ? $token[1] : $token;
            if ($text === '[') {
                $stack[] = ['key' => $pending, 'seen' => []];
                $pending = '';
            } elseif ($text === ']') {
                array_pop($stack);
            } elseif (is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING && (($tokens[$i + 1][0] ?? null) === T_DOUBLE_ARROW) && $stack !== []) {
                $key = substr($token[1], 1, -1);
                $level = count($stack) - 1;
                $path = implode('.', array_filter(array_column($stack, 'key')));
                if (isset($stack[$level]['seen'][$key])) {
                    $found[] = ltrim($path.'.'.$key, '.');
                }
                $stack[$level]['seen'][$key] = true;
                $pending = $key;
            }
        }

        return $found;
    }
}

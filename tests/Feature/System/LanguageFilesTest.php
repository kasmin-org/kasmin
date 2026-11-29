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

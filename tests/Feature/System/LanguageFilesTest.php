<?php

namespace Tests\Feature\System;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The language files: a key given twice in the same array is silently the last one in PHP – the first text is dead and
 * a translator may correct the wrong one. Every key is given once, and every text is used.
 */
class LanguageFilesTest extends TestCase
{
    public function test_no_key_is_given_twice_in_the_same_array(): void
    {
        $twice = [];
        foreach ($this->languageFiles('*') as $file) {
            foreach ($this->duplicates((string) file_get_contents($file)) as $key) {
                $twice[] = basename(dirname($file)).'/'.basename($file).': '.$key;
            }
        }
        $this->assertSame([], $twice);
    }

    /**
     * Texts that stay used although their whole key stands nowhere in the code and the code does not show how it ends.
     *
     * @var array<string, string> beginning of the key => why
     */
    private const array USED_OTHERWISE = [
        'setup.' => 'built into the set-up script (installer/build-setup.php)',
        'admin.explanations.' => 'named after the class of the page (PageExplanation, checked by PageExplanationTest)',
        'letters.jobs.notify_' => 'done or failed, then the kind of the print job (PrintJobs)',
        'switches.column.required_' => 'the column, then on or off (SwitchColumn)',
    ];

    /**
     * N11 (D4): every text is used. Unused ones cost translators work and mislead whoever looks for a text. A text counts as used
     * when its key, or that of a group around it, stands in the code – or when the code begins its key ('forms.types.'.$type,
     * "mail.{$key}_hint") and the rest is a word of the code.
     */
    public function test_every_text_is_used(): void
    {
        [$words, $beginnings, $endings] = $this->stringsOfTheCode();
        $isWord = function (string $rest) use ($words, $endings): bool {
            foreach ($endings as $ending => $_) {
                if (str_ends_with($rest, $ending) && isset($words[substr($rest, 0, -strlen($ending))])) {
                    return true;
                }
            }

            return isset($words[$rest]) || ctype_digit($rest);
        };
        $used = function (string $key) use ($words, $beginnings, $isWord): bool {
            $key = Str::chopEnd($key, ['_without_letters', '_without_children']); // the variant of a text while they are not used (Letters::text(), Children::text(), N11)
            for ($group = $key; str_contains($group, '.'); $group = substr($group, 0, (int) strrpos($group, '.'))) {
                if (isset($words[$group])) {
                    return true;
                }
            }
            for ($length = strlen($key) - 1; $length > 2; $length--) {
                $rest = substr($key, $length);
                if (isset($beginnings[substr($key, 0, $length)]) && ($isWord($rest) || $isWord((string) strtok($rest, '.')))) {
                    return true;
                }
            }

            return false;
        };
        $unused = [];
        foreach ($this->languageFiles('en') as $file) {
            foreach (array_keys(Arr::dot((array) require $file, basename($file, '.php').'.')) as $key) {
                if (! Str::startsWith((string) $key, array_keys(self::USED_OTHERWISE)) && ! $used((string) $key)) {
                    $unused[] = $key;
                }
            }
        }
        $this->assertSame([], $unused, 'Remove these texts from lang/en and lang/de, or name in USED_OTHERWISE how they are used.');
    }

    /** @return list<string> */
    private function languageFiles(string $locale): array
    {
        $files = glob(base_path("lang/{$locale}/*.php"));

        return $files === false ? [] : $files;
    }

    /**
     * The strings of the code that can be keys of texts or parts of them.
     *
     * @return array{0: array<string, true>, 1: array<string, true>, 2: array<string, true>} whole strings, beginnings that something is appended to, endings
     */
    private function stringsOfTheCode(): array
    {
        $words = $beginnings = $endings = [];
        $files = [base_path('requirements.json'), base_path('bootstrap/app.php')];
        foreach (['app', 'config', 'database', 'installer', 'resources', 'routes'] as $folder) {
            foreach (File::allFiles(base_path($folder)) as $file) {
                if (in_array($file->getExtension(), ['php', 'js'], true)) {
                    $files[] = $file->getPathname();
                }
            }
        }
        foreach ($files as $file) {
            $code = (string) file_get_contents($file);
            preg_match_all('/(\.\s?)?([\'"])([A-Za-z0-9_.:\/-]{1,120})\2(?=\s{0,3}(\.?))/', $code, $strings, PREG_SET_ORDER);
            foreach ($strings as $string) {
                $words[$string[3]] = true;
                if ($string[4] === '.' && str_contains($string[3], '.')) {
                    $beginnings[$string[3]] = true;
                }
                if ($string[1] !== '' && preg_match('/^[._][a-z]/', $string[3]) === 1) {
                    $endings[$string[3]] = true;
                }
            }
            preg_match_all('/"([A-Za-z0-9_.-]+\.[A-Za-z0-9_.-]*)\{?\$[^"\n]*"/', $code, $strings);
            $beginnings += array_fill_keys($strings[1], true);
            preg_match_all('/"[^"\n]*\}([._][a-z][A-Za-z0-9_.]*)"/', $code, $strings);
            $endings += array_fill_keys($strings[1], true);
        }

        return [$words, $beginnings, $endings];
    }

    /**
     * 0.34.1: validation messages in German. Laravel brings them only in English, so a German installation showed "The name
     * field is required." in every form; lang/de/validation.php has every rule of the framework's file.
     */
    /** The other way round: a key that stands in the code as a whole has a text, in both languages. Otherwise people read the key. */
    public function test_every_key_in_the_code_has_a_text(): void
    {
        $missing = [];
        foreach ([app_path(), resource_path('views'), base_path('routes')] as $folder) {
            foreach (File::allFiles($folder) as $file) {
                preg_match_all("/\\b(?:__|trans|trans_choice|Letters::text)\\(\\s*'([a-z_]+\\.[A-Za-z0-9_.-]*[A-Za-z0-9_])'\\s*[,)]/", $file->getContents(), $keys);
                foreach (array_unique($keys[1]) as $key) {
                    foreach (['de', 'en'] as $locale) {
                        if (! trans()->hasForLocale($key, $locale)) {
                            $missing[] = $locale.' '.$key.' ('.$file->getRelativePathname().')';
                        }
                    }
                }
            }
        }
        $this->assertSame([], $missing);
    }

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

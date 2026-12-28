<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

use RuntimeException;

/**
 * What a change made by a machine may contain. The scripts never check the patch they are given: they apply it to an empty index and
 * check what git itself says has changed (lib.sh, checked_patch) – a patch can be written so that a reader sees less than git does.
 *
 * candidate   the resolved versions (candidate.sh), and for develop the files main has changed
 * mechanical  code style, Rector and the baseline of PHPStan, made by programs of the packages
 * claude      the repair of Claude
 * repair      both together
 */
final class Guard
{
    /** Only the first step changes these: a repair that could touch composer.lock could bring in any package. */
    private const string CANDIDATE = '~^(composer\.lock|package-lock\.json|VERSION|CHANGELOG\.md)$~D';

    private const string BASELINE = 'phpstan-baseline.neon';

    /**
     * What a repair may change: pages, lists, texts and the tests of the modules. A list of what is allowed, so that a new part of
     * Kasmin is closed until somebody opens it. Not in it on purpose: models, money, mail, people, API, console, middleware, routes,
     * configuration, migrations, everything in app/Support/System – such a repair needs a person.
     */
    public const array ALLOWED = [
        'app/Filament/Pages/', 'app/Filament/Resources/', 'app/Filament/Widgets/',
        'app/Support/Calendar/', 'app/Support/Events/', 'app/Support/Lists/', 'app/Support/Reports/', 'app/Support/View/',
        'lang/', 'resources/css/', 'resources/js/', 'resources/views/components/', 'resources/views/filament/', 'resources/views/livewire/', 'resources/views/pdf/',
        'tests/Feature/Accounting/', 'tests/Feature/Automations/', 'tests/Feature/Events/', 'tests/Feature/Finance/', 'tests/Feature/Forms/', 'tests/Feature/Import/',
        'tests/Feature/Lists/', 'tests/Feature/Mail/', 'tests/Feature/People/', 'tests/Feature/Reports/', 'tests/Feature/Scenario/', 'tests/Unit/Accounting/', 'tests/Unit/Mail/',
    ];

    /** Within the allowed folders: whatever its name says is about logins, rights, keys, privacy or updates. */
    private const string SENSITIVE = '/auth|login|logon|role|permission|access|token|password|secret|guard|security|signature|crypt|backup|webhook|privacy|consent|audit|update|release|install|setup|cron|upload|api|mailaccount|outgoingpayment/i';

    /** Lines about rights, raw SQL, raw HTML, files and programs: neither written nor taken away by a repair. */
    private const string LINES = '/\b(can[A-Z]\w*|authorize\w*|policy|hasRole|hasAbility|abort(_if|_unless)?|middleware|withoutGlobalScopes?|withoutMiddleware|actingAs)\s*\(|\bGate::|->(can|cannot|allows|denies)\s*\(|\bDB::(raw|statement|unprepared)|\b\w+Raw\s*\(|\{!!|HtmlString|\b(eval|exec|shell_exec|system|passthru|proc_open|popen|file_put_contents|unlink|getenv|env)\s*\(|\bProcess::|\bHttp::|\bStorage::|@php\b/';

    private const int MAX_FILES = 40;

    private const int MAX_LINES = 800;

    private const int MAX_BYTES = 200_000;

    /**
     * What is wrong with the change; an empty list means it may be applied.
     *
     * @param  string  $patch  made by git ("git diff --cached --binary --no-renames"), never the one that was handed over
     * @param  'candidate'|'mechanical'|'claude'|'repair'|'release'  $kind  release: everything a pull request of the automation may contain
     * @param  list<string>  $also  further files a candidate may change (merging main into develop)
     * @return list<string>
     */
    public static function check(string $patch, string $kind, array $also = []): array
    {
        try {
            $files = self::files($patch);
        } catch (RuntimeException $e) {
            return [$e->getMessage()];
        }
        $problems = self::secrets($patch) ? ['the change contains something that looks like an access key'] : [];
        $lines = $bytes = $checks = $tests = 0;
        foreach ($files as $file) {
            $path = $file['path'];
            if (in_array($kind, ['candidate', 'release'], true) && preg_match(self::CANDIDATE, $path) === 1) {
                if ($file['deleted'] || $file['binary'] || $file['mode']) {
                    $problems[] = "{$path} must stay an ordinary file";
                }

                continue;
            }
            if ($kind === 'candidate') {
                if (! in_array($path, $also, true) || str_starts_with($path, '.github/')) {
                    $problems[] = "{$path} must not be changed automatically";
                }

                continue; // comes from main as it is
            }
            if ($file['deleted'] || $file['binary'] || $file['mode']) {
                $problems[] = "{$path}: a repair deletes no file and changes no binary file and no mode";
            }
            if ($path === self::BASELINE) {
                if ($kind === 'claude') {
                    $problems[] = "{$path} must not be changed automatically"; // only by the program, checked by Baseline
                }

                continue;
            }
            if (! self::allowed($path)) {
                $problems[] = "{$path} must not be changed automatically";
            }
            $changed = [...$file['added'], ...$file['removed']];
            $lines += count($changed);
            $bytes += array_sum(array_map(strlen(...), $changed));
            if (preg_grep(self::LINES, $changed) !== [] && ! str_starts_with($path, 'tests/')) {
                $problems[] = "{$path}: a line about rights, raw SQL or HTML, files or programs";
            }
            if (preg_grep('/@phpstan-ignore|@codeCoverageIgnore|noRector/i', $file['added']) !== []) {
                $problems[] = "{$path}: a check is switched off";
            }
            if (preg_grep('/^(<{7}|>{7}) /', $file['added']) !== []) {
                $problems[] = "{$path}: conflict markers of git";
            }
            if (str_starts_with($path, 'tests/')) {
                // PHP does not care about upper and lower case in the names of methods.
                if (preg_grep('/markTest(Skipped|Incomplete)|#\[\s*\\\\?([\w\\\\]*\\\\)?(Ignore|DoesNotPerform|Requires|Group|WithoutErrorHandler)|expectNotToPerformAssertions|^\s*(return\s*;|exit\b|die\b)|withoutExceptionHandling|if\s*\(\s*(false|0|null)\b/i', $file['added']) !== []) {
                    $problems[] = "{$path}: a test is skipped or ends early";
                }
                foreach ($file['blocks'] as [$removed, $added]) {
                    if (! self::sameTest($removed, $added)) {
                        $problems[] = "{$path}: a test says something else than before";
                    }
                }
                $checks += self::count('/(->|::)(assert|expect|should)\w*\s*\(/i', $file['added']) - self::count('/(->|::)(assert|expect|should)\w*\s*\(/i', $file['removed']);
                $tests += self::count('/\bfunction\s+test_?\w|#\[\s*\\\\?([\w\\\\]*\\\\)?(Test|DataProvider)\b/i', $file['added']) - self::count('/\bfunction\s+test_?\w|#\[\s*\\\\?([\w\\\\]*\\\\)?(Test|DataProvider)\b/i', $file['removed']);
            }
        }
        if ($checks < 0 || $tests < 0) {
            $problems[] = 'tests or their assertions are removed';
        }
        if ($kind !== 'candidate' && (count($files) > self::MAX_FILES || $lines > self::MAX_LINES || $bytes > self::MAX_BYTES)) {
            $problems[] = 'the change is too large for an automatic repair ('.count($files)." files, {$lines} lines, ".(int) ($bytes / 1000).' kB)';
        }

        return array_values(array_unique($problems));
    }

    public static function allowed(string $path): bool
    {
        if (preg_match('~^[A-Za-z0-9_][A-Za-z0-9_./-]*$~D', $path) !== 1 || str_contains($path, '..') || str_contains($path, '/.') || preg_match(self::SENSITIVE, $path) === 1) {
            return false;
        }

        return array_filter(self::ALLOWED, fn (string $folder): bool => str_starts_with($path, $folder)) !== [];
    }

    /** Does a text contain an access key? Checked in every patch, log excerpt and text of Claude before it leaves its job. */
    public static function secrets(string $text): bool
    {
        return Secrets::find($text) !== null;
    }

    /**
     * The files of a patch of git.
     *
     * @return list<array{path: string, deleted: bool, binary: bool, mode: bool, added: list<string>, removed: list<string>, blocks: array<int, array{string, string}>}>
     */
    public static function files(string $patch): array
    {
        $files = [];
        /** @var array{path: string, deleted: bool, binary: bool, mode: bool, added: list<string>, removed: list<string>, blocks: array<int, array{string, string}>}|null $file */
        $file = null;
        $left = [0, 0]; // lines of the current hunk: old, new
        $place = 0; // lines that follow each other without one that stays between them
        foreach (explode("\n", $patch) as $line) {
            if ($left[0] > 0 || $left[1] > 0) {
                $sign = $line === '' ? ' ' : $line[0];
                if ($sign === '\\') {
                    continue;
                }
                if (! in_array($sign, [' ', '+', '-'], true) || $file === null) {
                    throw new RuntimeException('the patch is damaged');
                }
                $left[0] -= $sign === '+' ? 0 : 1;
                $left[1] -= $sign === '-' ? 0 : 1;
                if ($sign === ' ') {
                    $place++;
                } else {
                    $file[$sign === '+' ? 'added' : 'removed'][] = substr($line, 1);
                    $block = $file['blocks'][$place] ?? ['', ''];
                    $file['blocks'][$place] = $sign === '+' ? [$block[0], $block[1].substr($line, 1)."\n"] : [$block[0].substr($line, 1)."\n", $block[1]];
                }
            } elseif (preg_match('~^diff --git (.*)$~D', $line, $match) === 1) {
                if ($file !== null) {
                    $files[] = $file;
                }
                if (preg_match('~^a/(.+) b/\1$~D', $match[1], $path) !== 1) {
                    throw new RuntimeException('the patch renames a file or has a file name with special characters');
                }
                $file = ['path' => $path[1], 'deleted' => false, 'binary' => false, 'mode' => false, 'added' => [], 'removed' => [], 'blocks' => []];
            } elseif ($file === null) {
                if (trim($line) !== '') {
                    throw new RuntimeException('the patch does not begin with a file');
                }
            } elseif (preg_match('/^@@ -\d+(?:,(\d+))? \+\d+(?:,(\d+))? @@/', $line, $match) === 1) {
                $place++;
                $left = [(int) (($match[1] ?? '') === '' ? 1 : $match[1]), (int) ($match[2] ?? 1)];
            } elseif (preg_match('~^(\+\+\+|---) (.*?)\t?$~D', $line, $name) === 1) {
                if (! in_array($name[2], ['/dev/null', ($name[1] === '---' ? 'a/' : 'b/').$file['path']], true)) {
                    throw new RuntimeException('the patch names a file twice in different ways');
                }
            } elseif (preg_match('/^(index|new file mode 100644$|similarity|\\\\ No newline)/', $line) !== 1 && $line !== '') {
                if (str_starts_with($line, 'deleted file mode')) {
                    $file['deleted'] = true;
                } elseif (preg_match('/^(old mode|new mode|new file mode)/', $line) === 1) {
                    $file['mode'] = true;
                } else {
                    $file['binary'] = true; // "GIT binary patch" with its data, "Binary files …", or anything unexpected
                }
            }
        }

        return $file === null ? [] : [...$files, $file];
    }

    /**
     * Does a changed place in a test still say the same? Only spelling may change: blanks, line ends, commas at the end, imports, comments, and
     * "?->" that becomes "->" (which only makes the test stricter). A test that expects another value, calls something else or is new belongs
     * to a person: from here nobody can tell whether the package or the repair is right (attack test A-05).
     */
    private static function sameTest(string $removed, string $added): bool
    {
        $plain = function (string $text): string {
            $text = (string) preg_replace(['~^\s*(use\s+[\w\\\\]+(\s+as\s+\w+)?;|//.*|/\*\*?.*|\*.*|\*/)\s*$~m', '~\s+~'], '', $text);

            return str_replace([',)', ',]'], [')', ']'], $text);
        };

        return $plain(str_replace('?->', '->', $removed)) === $plain($added);
    }

    /** @param list<string> $lines */
    private static function count(string $pattern, array $lines): int
    {
        return count((array) preg_grep($pattern, $lines));
    }
}

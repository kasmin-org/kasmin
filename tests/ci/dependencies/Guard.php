<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

use ParseError;
use RuntimeException;

/**
 * What a change made by a machine may contain: which files, how much, and no key. What it means is not judged here but by the session that reads
 * it (Review.php) and by the CI. The scripts never check the patch they are given: they apply it to an empty index and
 * check what git itself says has changed (lib.sh, checked_patch) – a patch can be written so that a reader sees less than git does.
 *
 * candidate   the resolved versions (candidate.sh), and for develop the files main has changed
 * mechanical  code style, Rector, "?->" and the baseline of PHPStan, made by programs of the packages
 * claude      the repair of Claude. The tests are closed for it
 *
 * Outside of the open folders – above all in tests – a program may change only how PHP is written, not what it says (sameCode).
 */
final class Guard
{
    /** Only the first step changes these: a repair that could touch composer.lock could bring in any package. */
    private const string CANDIDATE = '~^(composer\.lock|package-lock\.json|VERSION|CHANGELOG\.md|tests/ci/unread\.json)$~D';

    private const string BASELINE = 'phpstan-baseline.neon';

    /**
     * What a repair may change: pages, lists and texts. A list of what is allowed, so that a new part of
     * Kasmin is closed until somebody opens it. Not in it on purpose: models, money, mail, people, API, console, middleware, routes,
     * configuration, migrations, everything in app/Support/System – and the tests: whether a test or a package is right is a question for a person.
     */
    public const array ALLOWED = [
        'app/Filament/Pages/', 'app/Filament/Resources/', 'app/Filament/Widgets/',
        'app/Support/Calendar/', 'app/Support/Events/', 'app/Support/Lists/', 'app/Support/Reports/', 'app/Support/View/',
        'lang/', 'resources/css/', 'resources/js/', 'resources/views/components/', 'resources/views/filament/', 'resources/views/livewire/', 'resources/views/pdf/',
    ];

    /** Within the allowed folders: whatever its name says is about logins, rights, keys, privacy or updates. */
    private const string SENSITIVE = '/auth|login|logon|role|permission|access|token|password|secret|guard|security|signature|crypt|backup|webhook|privacy|consent|audit|update|release|install|setup|cron|upload|api|mailaccount|outgoingpayment/i';

    /** Where a program may change the way PHP is written. */
    private const string STYLE = '~^(app|config|database|lang|routes|tests/(Feature|Unit))/[\w./-]+\.php$~D';

    private const int MAX_FILES = 40;

    private const int MAX_LINES = 800;

    private const int MAX_BYTES = 200_000;

    /**
     * What is wrong with the change; an empty list means it may be applied.
     *
     * @param  string  $patch  made by git ("git diff --cached --binary --no-renames"), never the one that was handed over
     * @param  'candidate'|'mechanical'|'claude'  $kind
     * @param  list<string>  $also  further files a candidate may change (merging main into develop)
     * @param  callable(string): array{string, string}|null  $contents  the content of a file before and after
     * @return list<string>
     */
    public static function check(string $patch, string $kind, array $also = [], ?callable $contents = null): array
    {
        try {
            $files = self::files($patch);
        } catch (RuntimeException $e) {
            return [$e->getMessage()];
        }
        $problems = self::secrets($patch) ? ['the change contains something that looks like an access key'] : [];
        $lines = $bytes = 0;
        foreach ($files as $file) {
            $path = $file['path'];
            if ($kind === 'candidate' && preg_match(self::CANDIDATE, $path) === 1) {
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
            if ($file['new'] || $file['deleted'] || $file['binary'] || $file['mode']) {
                $problems[] = "{$path}: a repair creates and deletes no file and changes no binary file and no mode";
            }
            if ($path === self::BASELINE) {
                if ($kind === 'claude') {
                    $problems[] = "{$path} must not be changed automatically"; // only by the program, checked by Baseline
                }

                continue;
            }
            $style = $kind !== 'claude' && $contents !== null && preg_match(self::STYLE, $path) === 1 && self::sameCode(...$contents($path));
            if (! $style && ! self::allowed($path)) {
                $problems[] = str_starts_with($path, 'tests/') && $kind !== 'claude' ? "{$path}: a test says something else than before" : "{$path} must not be changed automatically";
            }
            $changed = [...$file['added'], ...$file['removed']];
            $lines += count($changed);
            $bytes += array_sum(array_map(strlen(...), $changed));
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

    /** For the prompt. */
    public static function closedWords(): string
    {
        return str_replace('|', ', ', trim(self::SENSITIVE, '/i'));
    }

    /** Does a text contain an access key? Checked in every patch, log excerpt and text of Claude before it leaves its job. */
    public static function secrets(string $text): bool
    {
        return Secrets::find($text) !== null;
    }

    /**
     * The files of a patch of git.
     *
     * @return list<array{path: string, new: bool, deleted: bool, binary: bool, mode: bool, added: list<string>, removed: list<string>}>
     */
    public static function files(string $patch): array
    {
        $files = [];
        /** @var array{path: string, new: bool, deleted: bool, binary: bool, mode: bool, added: list<string>, removed: list<string>}|null $file */
        $file = null;
        $left = [0, 0]; // lines of the current hunk: old, new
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
                if ($sign !== ' ') {
                    $file[$sign === '+' ? 'added' : 'removed'][] = substr($line, 1);
                }
            } elseif (preg_match('~^diff --git (.*)$~D', $line, $match) === 1) {
                if ($file !== null) {
                    $files[] = $file;
                }
                if (preg_match('~^a/(.+) b/\1$~D', $match[1], $path) !== 1) {
                    throw new RuntimeException('the patch renames a file or has a file name with special characters');
                }
                $file = ['path' => $path[1], 'new' => false, 'deleted' => false, 'binary' => false, 'mode' => false, 'added' => [], 'removed' => []];
            } elseif ($file === null) {
                if (trim($line) !== '') {
                    throw new RuntimeException('the patch does not begin with a file');
                }
            } elseif (preg_match('/^@@ -\d+(?:,(\d+))? \+\d+(?:,(\d+))? @@/', $line, $match) === 1) {
                $left = [(int) (($match[1] ?? '') === '' ? 1 : $match[1]), (int) ($match[2] ?? 1)];
            } elseif (preg_match('~^(\+\+\+|---) (.*?)\t?$~D', $line, $name) === 1) {
                if (! in_array($name[2], ['/dev/null', ($name[1] === '---' ? 'a/' : 'b/').$file['path']], true)) {
                    throw new RuntimeException('the patch names a file twice in different ways');
                }
            } elseif (preg_match('/^(index|similarity|\\\\ No newline)/', $line) !== 1 && $line !== '') {
                if ($line === 'new file mode 100644') {
                    $file['new'] = true;
                } elseif (str_starts_with($line, 'deleted file mode')) {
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
     * Do two versions of a PHP file say the same? Compared are the tokens of PHP itself. Only these may differ: blanks and comments, a comma before
     * a closing bracket, the order of the imports, and "?->" that became "->" (the program fails instead of going on with nothing).
     */
    public static function sameCode(string $old, string $new): bool
    {
        try {
            [$before, $after] = [self::code($old), self::code($new)];
        } catch (ParseError) {
            return false;
        }

        return count($before) === count($after)
            && array_filter(array_keys($after), fn (int $i): bool => $after[$i] !== $before[$i] && ($before[$i] !== '?->' || $after[$i] !== '->')) === [];
    }

    /**
     * @return list<string> the tokens, each with its number unless it stands for itself; imports that follow each other are one, sorted
     *
     * @throws ParseError
     */
    private static function code(string $php): array
    {
        $code = $imports = [];
        $import = null;
        $depth = 0;
        foreach (token_get_all($php, TOKEN_PARSE) as $token) {
            [$id, $text] = is_array($token) ? $token : [0, $token];
            if (in_array($id, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            // Outside of every bracket "use" is an import, unless it follows the brackets of a closure.
            if ($import !== null || ($id === T_USE && $depth === 0 && end($code) !== ')')) {
                $import = ($import ?? '')." {$text}";
                if ($text === ';') {
                    $imports[] = $import;
                    $import = null;
                }

                continue;
            }
            if ($imports !== []) {
                sort($imports);
                $code[] = implode('', $imports);
                $imports = [];
            }
            if ($id === 0 || in_array($id, [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES, T_ATTRIBUTE], true)) {
                $depth += match (true) {
                    in_array($text, ['}', ')', ']'], true) => -1,
                    preg_match('/[{(\[]$/D', $text) === 1 => 1,
                    default => 0,
                };
            }
            if (($text === ')' || $text === ']') && $id === 0 && end($code) === ',') {
                array_pop($code);
            }
            $code[] = in_array($id, [0, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true) ? $text : "{$id} {$text}";
        }

        return [...$code, ...$imports];
    }
}

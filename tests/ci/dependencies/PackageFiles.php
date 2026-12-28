<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Looks at the unpacked old and new source of one package – as data, nothing of it runs – and does two things.
 *
 * 1. It stops by itself where no judgement is needed: compiled programs and archives, symbolic links, hidden code, and abilities a
 *    harmless package never had (starting programs, running text as code …). See PackageScan.
 * 2. It decides for every changed file whether a session of Claude has to read it. The rule: what can run is read completely, or the
 *    release stops. Only what is proven to be harmless is left out:
 *    - PHP that is nothing but data (translations): the tokenizer of PHP finds only literals, arrays and "return".
 *    - PHP in which only comments changed. Comments cannot run, so they are taken out of everything that is shown – except when a
 *      comment holds a long encoded text or the file reads itself, then it is shown as it is.
 *    - JSON that parses (not composer.json, package.json), type declarations, pictures and fonts without PHP in them.
 *    - Texts (Markdown, licences) without PHP and without anything the search for patterns knows.
 *
 * Built JavaScript (lines of more than 1500 characters) cannot be read by anybody. It is accepted only from a package that had some
 * before; its readable lines are shown, and of the long ones every place where the search finds something that is new or stands in other
 * surroundings than before.
 *
 * Facts: "stop" ends a release unless the package is only a tool; "broken" – nobody knows for sure what is in it – always does.
 *
 * @phpstan-type Facts array{files: list<array{id: string, path: string, look: list<string>}>, notes: list<string>, unread: list<string>, stop: list<string>, broken: list<string>}
 */
final class PackageFiles
{
    private const int LONG = 1500;

    /**
     * Writes the files a session has to read as <show>/old/<id> and <show>/new/<id>.
     *
     * @param  string  $role  installed, build or tool: what only checks and tests Kasmin is no reason to stop, only to look
     * @return Facts
     */
    public static function prepare(string $dir, string $show, string $role): array
    {
        $old = self::tree("{$dir}/old");
        $new = self::tree("{$dir}/new");
        $facts = ['files' => [], 'notes' => [], 'unread' => [], 'stop' => [], 'broken' => []];
        $left = ['data' => 0, 'comments' => 0, 'pictures' => 0, 'texts' => 0];
        $tools = [];
        $refuse = function (string $path, string $what) use (&$facts, &$tools, $role): void {
            if ($role === 'tool') {
                $tools[$what][] = $path;
            } else {
                $facts['stop'][] = "{$path}: {$what}";
            }
        };
        $hadBundle = array_filter($old, fn (string $f): bool => self::isScript($f) && self::isBundle(self::read($f))) !== [];
        $built = null;
        $scan = new PackageScan($old === []);
        foreach ($old as $path => $file) {
            $scan->before($path, self::code($path, self::read($file)));
        }
        foreach ($new as $path => $file) {
            $before = $old[$path] ?? self::moved($path, $old, $new);
            if (is_link($file)) {
                $target = (string) readlink($file);
                if ($before === null || ! is_link($before) || readlink($before) !== $target) {
                    $refuse($path, "a symbolic link to {$target}");
                }

                continue;
            }
            $text = self::read($file);
            $was = $before === null || is_link($before) ? null : self::read($before);
            $scan->now($path, self::code($path, $was ?? ''), self::code($path, $text));
            if ($text === $was) {
                continue;
            }
            $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $php = self::isPhp($path, $text);
            if (! $php && ! self::isScript($path) && ($extension === 'phar' || self::isBinary($text))) {
                if (preg_match('/<\?(php|=)/i', $text) === 1 || $extension === 'phar') {
                    $refuse($path, 'a binary file with PHP in it');
                } elseif (preg_match('/^(png|jpe?g|gif|webp|avif|ico|woff2?|ttf|otf|eot|mo)$/D', $extension) === 1) {
                    $left['pictures']++;
                } elseif ($role === 'build' && $was !== null && self::isBinary($was)) {
                    $facts['unread'][] = "{$path}: a compiled program, as in the old version";
                } else {
                    $refuse($path, 'a compiled program or another binary file');
                }

                continue;
            }
            if ($php) {
                if (self::isData($text)) {
                    $left['data']++;

                    continue;
                }
                if (! self::readsItself($text)) {
                    $plain = self::withoutComments($text);
                    $wasPlain = $was === null ? null : self::withoutComments($was);
                    if ($plain === $wasPlain) {
                        $left['comments']++;

                        continue;
                    }
                    [$text, $was] = [$plain, $wasPlain];
                }
                self::show($facts, $show, $path, $was, $text);

                continue;
            }
            if (preg_match('/^(json|map)$/D', $extension) === 1 && preg_match('~(^|/)(composer|package)\.json$~D', $path) !== 1 && json_validate($text)) {
                $left['data']++;

                continue;
            }
            if (preg_match('/\.d\.[cm]?ts$/D', $path) === 1) {
                $left['data']++;

                continue;
            }
            if (self::isScript($path) && self::isBundle($text)) {
                if (! $hadBundle) {
                    $refuse($path, 'built JavaScript or CSS, and this package had none before');

                    continue;
                }
                $built ??= implode("\n", array_map(self::read(...), array_filter($old, self::isScript(...))));
                self::showBundle($facts, $show, $path, $was, $text, $built);

                continue;
            }
            if (self::isHarmlessText($path, $extension, $was, $text)) {
                $left[$extension === 'svg' ? 'pictures' : 'texts']++;

                continue;
            }
            self::show($facts, $show, $path, $was, $text);
        }
        foreach ($tools as $what => $paths) {
            $facts['unread'][] = $paths[0].(count($paths) > 1 ? ' and '.(count($paths) - 1).' more files' : '').": {$what}";
        }
        foreach ($scan->stops() as $reason) {
            if ($role === 'tool') {
                $facts['notes'][] = "The scanner says: {$reason}";
            } else {
                $facts['stop'][] = $reason;
            }
        }
        $gone = array_values(array_filter(array_keys(array_diff_key($old, $new)), fn (string $p): bool => preg_match('/\.(php|[cm]?js)$/D', $p) === 1));
        if ($gone !== []) {
            $facts['notes'][] = 'No longer there: '.implode(', ', array_slice($gone, 0, 25)).(count($gone) > 25 ? ' and '.(count($gone) - 25).' more' : '');
        }
        foreach (['data' => 'files of pure data', 'comments' => 'PHP files in which only comments changed', 'pictures' => 'pictures and fonts', 'texts' => 'texts'] as $key => $title) {
            if ($left[$key] > 0) {
                $facts['notes'][] = "Not shown because a program has checked them: {$left[$key]} {$title}.";
            }
        }

        return $facts;
    }

    /** PHP that is nothing but data. A string followed by "(" would be a call, so brackets are allowed only after "array" and "declare". */
    public static function isData(string $php): bool
    {
        $last = null;
        foreach (token_get_all($php) as $token) {
            $id = is_array($token) ? $token[0] : $token;
            if (in_array($id, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $allowed = in_array($id, [T_OPEN_TAG, T_RETURN, T_ARRAY, T_CONSTANT_ENCAPSED_STRING, T_LNUMBER, T_DNUMBER, T_DOUBLE_ARROW, T_DECLARE, '[', ']', '(', ')', ',', ';', '.', '-', '='], true)
                || (is_array($token) && $id === T_STRING && in_array(strtolower($token[1]), ['true', 'false', 'null', 'strict_types'], true));
            if (! $allowed || ($id === '(' && ! in_array($last, [T_ARRAY, T_DECLARE], true))) {
                return false;
            }
            $last = $id;
        }

        return $last !== null;
    }

    public static function withoutComments(string $php): string
    {
        $text = '';
        foreach (token_get_all($php) as $token) {
            $text .= match (true) {
                ! is_array($token) => $token,
                $token[0] === T_COMMENT, $token[0] === T_DOC_COMMENT => str_contains($token[1], "\n") ? "\n" : ' ',
                default => $token[1],
            };
        }

        return (string) preg_replace(['/[ \t]+$/m', "/\n{2,}/"], ['', "\n"], $text);
    }

    /** The reading tool cuts lines after 2000 characters: longer ones go on in the next line. */
    public static function wrap(string $text): string
    {
        $text = str_replace(["\0", "\r"], ['␀', '␍'], $text);

        return implode("\n", array_map(fn (string $line): string => strlen($line) <= self::LONG ? $line : implode("⏎\n", str_split($line, self::LONG)), explode("\n", $text)));
    }

    /**
     * Files and symbolic links by their path. Links are never followed.
     *
     * @return array<string, string>
     */
    private static function tree(string $dir): array
    {
        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof SplFileInfo) {
                $files[substr($file->getPathname(), strlen($dir) + 1)] = $file->getPathname();
            }
        }
        ksort($files, SORT_STRING);

        return $files;
    }

    private static function read(string $file): string
    {
        return is_link($file) ? '' : (string) file_get_contents($file);
    }

    /** The code of a file for the scanner: PHP without comments, scripts as they are, everything else is no code. */
    private static function code(string $path, string $text): string
    {
        return match (true) {
            self::isPhp($path, $text) => self::isData($text) ? '' : self::withoutComments($text),
            preg_match('/(\.([cm]?[jt]sx?|vue|sh)|(^|\/)(composer|package)\.json)$/D', $path) === 1 && preg_match('/\.d\.[cm]?ts$/D', $path) !== 1 => $text,
            default => '',
        };
    }

    /** By its name, or because PHP would find code in it: include does not care about the name of a file. */
    private static function isPhp(string $path, string $text): bool
    {
        if (preg_match('/\.(php\d?|phtml|inc|stub)$/iD', $path) === 1) {
            return true;
        }

        return ! self::isBinary($text) && preg_match('/<\?(php|=)/i', $text) === 1;
    }

    /**
     * Built files often have a hash in their name (chunk-1a2b3c4d.js): the old one is the file that is gone with the same name otherwise.
     *
     * @param  array<string, string>  $old
     * @param  array<string, string>  $new
     */
    private static function moved(string $path, array $old, array $new): ?string
    {
        $plain = fn (string $p): string => (string) preg_replace('/[-.][A-Za-z0-9_-]{6,12}(?=\.[cm]?(js|css)$)/D', '', $p);
        if ($plain($path) === $path) {
            return null;
        }
        $same = array_values(array_filter(array_keys(array_diff_key($old, $new)), fn (string $p): bool => $plain($p) === $plain($path)));

        return count($same) === 1 ? $old[$same[0]] : null;
    }

    private static function isScript(string $path): bool
    {
        return preg_match('/\.([cm]?js|css)$/D', $path) === 1;
    }

    private static function isBundle(string $text): bool
    {
        return preg_match('/^.{'.self::LONG.'}/m', $text) === 1;
    }

    private static function isBinary(string $text): bool
    {
        return str_contains($text, "\0");
    }

    private static function isHarmlessText(string $path, string $extension, ?string $old, string $new): bool
    {
        if ($extension === 'svg') {
            return preg_match('/<script|\bon[a-z]+\s*=|javascript:|<foreignObject|<!ENTITY/i', $new) !== 1;
        }
        $text = preg_match('/^(md|markdown|rst|txt|po|adoc)$/D', $extension) === 1 || preg_match('~(^|/)[A-Z-]*(LICEN[CS]E|NOTICE|AUTHORS|CHANGELOG|README)[^/]*$~D', $path) === 1 && ! self::isScript($path);

        return $text && array_diff_key(PackageScan::hits(self::added($old, $new)), ['address in the network' => 1, 'reads the environment or keys' => 1]) === [];
    }

    /** Does the code read its own source or comments, or do the comments hide something? Then nothing is taken out of it. */
    private static function readsItself(string $php): bool
    {
        if (preg_match('/getDocComment|__halt_compiler|token_get_all|PhpToken/i', $php) === 1) {
            return true;
        }
        if (preg_match('/__FILE__|getFileName/i', $php) === 1 && preg_match('/\b(file_get_contents|fopen|file|readfile|SplFileObject|php_strip_whitespace)\b/i', $php) === 1) {
            return true;
        }
        foreach (token_get_all($php) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) && isset(PackageScan::hits($token[1])['long encoded text'])) {
                return true;
            }
        }

        return false;
    }

    /** The lines the old text does not have. */
    private static function added(?string $old, string $new): string
    {
        if ($old === null) {
            return $new;
        }
        $known = array_flip(explode("\n", $old));

        return implode("\n", array_filter(explode("\n", $new), fn (string $line): bool => ! isset($known[$line])));
    }

    /**
     * @param  Facts  $facts
     *
     * @param-out Facts $facts
     */
    private static function show(array &$facts, string $show, string $path, ?string $old, string $new): void
    {
        $id = sprintf('%05d.txt', count($facts['files']) + 1);
        $look = [];
        foreach (PackageScan::hits(self::added($old, $new)) as $label => $count) {
            $look[] = "{$label} ({$count})";
        }
        if (str_contains($new, "\0")) {
            $look[] = 'NUL bytes in the text';
        }
        if ($old !== null) {
            file_put_contents("{$show}/old/{$id}", self::wrap($old));
        }
        file_put_contents("{$show}/new/{$id}", self::wrap($new));
        $facts['files'][] = ['id' => $id, 'path' => $path, 'look' => $look];
    }

    /**
     * The readable lines as they are, each long line as a note with its length and a checksum: so it is seen when one changes its place or
     * what stands around it. Then what the search finds in the long ones.
     *
     * @param  Facts  $facts
     *
     * @param-out Facts $facts
     */
    private static function showBundle(array &$facts, string $show, string $path, ?string $old, string $new, string $known): void
    {
        $short = fn (string $text): string => (string) preg_replace_callback('/^.{'.self::LONG.'}.*$/m', fn (array $m): string => '[a line of built code: '.strlen($m[0]).' characters, '.substr(md5($m[0]), 0, 8).']', $text);
        $places = PackageScan::places($new, $known);
        $facts['unread'][] = "{$path}: built code, only its readable lines and ".count($places).' places the search found';
        self::show($facts, $show, $path, $old === null ? null : $short($old), $short($new).($places === [] ? '' : "\nPlaces in the built code that are new or have other surroundings than in the old version:\n".implode("\n", $places)."\n"));
    }
}

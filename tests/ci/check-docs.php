<?php

/*
 * CI only (job "Documentation", docs/development/ci.md): checks the Markdown files of the repository, offline.
 *
 * 1. Links: every relative link and image (Markdown, reference definitions, HTML src/href) points to a file or folder
 *    of the repository; a link to a heading (#anchor) of a Markdown file points to a heading that exists there (the
 *    anchors GitHub gives headings) or to an HTML anchor (id="…", name="…"). Links with a scheme (https:, mailto: …)
 *    are not followed: no internet.
 * 2. Languages: every page of the user documentation (the folders of DOCS_BOTH_LANGUAGES below) has its German counterpart in docs/de/…
 *    and the other way round (docs/api is English only; German pages link to it with ../../api/…); the German page starts with its title and has the same number of "## " sections (the rule
 *    of DocsGermanTest). Other pages under docs/ without a counterpart are only a warning: that is not a rule.
 * 3. Help pages: every page the admin interface and the portal link to (app/Support/System/Docs.php) exists in both
 *    languages (the rule of DocsTest).
 *
 * Rules 2 and 3 repeat tests of the suite, because a pull request that changes only documentation skips the suite.
 *
 * Usage: php tests/ci/check-docs.php [repository root]   (exit code 1 on errors; warnings do not fail)
 */

/** The sections of the documentation that must exist in English and German (rule 2, as DocsGermanTest). */
const DOCS_BOTH_LANGUAGES = ['getting-started', 'installation', 'people', 'events', 'money', 'accounting', 'communication', 'administration', 'portal'];

$root = rtrim(realpath($argv[1] ?? dirname(__DIR__, 2)) ?: '.', '/');
$github = getenv('GITHUB_ACTIONS') === 'true';
$errors = 0;
$warnings = 0;

$report = function (string $level, string $file, int $line, string $message) use ($github, &$errors, &$warnings): void {
    $level === 'error' ? $errors++ : $warnings++;
    echo $github
        ? sprintf("::%s file=%s,line=%d::%s\n", $level, $file, max($line, 1), $message)
        : sprintf("%s: %s:%d: %s\n", $level, $file, max($line, 1), $message);
};

/**
 * The Markdown files of the repository, relative to the root: the files at the root, under docs/ and under .github/.
 *
 * @return list<string>
 */
function docs_markdown_files(string $root): array
{
    $files = array_map(basename(...), glob($root.'/*.md') ?: []);
    foreach (['docs', '.github'] as $folder) {
        if (! is_dir($root.'/'.$folder)) {
            continue;
        }
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$folder, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file instanceof SplFileInfo && $file->isFile() && $file->getExtension() === 'md') {
                $files[] = substr($file->getPathname(), strlen($root) + 1);
            }
        }
    }
    sort($files);

    return $files;
}

/** The text without fenced code blocks and code spans (replaced by spaces, so that line numbers stay). */
function docs_without_code(string $text): string
{
    $lines = explode("\n", $text);
    $fence = null;
    foreach ($lines as $i => $line) {
        if ($fence === null && preg_match('/^ {0,3}(`{3,}|~{3,})/', $line, $m) === 1) {
            $fence = $m[1];
            $lines[$i] = '';
        } elseif ($fence !== null) {
            if (preg_match('/^ {0,3}'.preg_quote($fence[0], '/').'{'.strlen($fence).',}\s*$/', $line) === 1) {
                $fence = null;
            }
            $lines[$i] = '';
        }
    }

    return (string) preg_replace_callback(
        '/(?<!`)(`+)(?!`)(.+?)(?<!`)\1(?!`)/s',
        fn (array $m): string => (string) preg_replace('/[^\n]/', ' ', $m[0]),
        implode("\n", $lines),
    );
}

/** The anchor GitHub gives a heading: lower case, without punctuation, spaces become hyphens. */
function docs_slug(string $heading): string
{
    $text = (string) preg_replace('/!?\[([^\]]*)\]\([^)]*\)/', '$1', $heading);   // links and images: their text
    $text = (string) preg_replace('/<[^>]+>/', '', $text);                          // HTML tags
    $parts = preg_split('/(`+[^`]*`+)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
    $text = '';
    foreach ($parts as $part) {
        $text .= str_starts_with($part, '`')
            ? trim($part, '`')
            : (string) preg_replace('/(?<![\p{L}\p{N}])_+|_+(?![\p{L}\p{N}])/u', '', $part); // emphasis with _
    }
    $text = mb_strtolower(html_entity_decode(trim($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

    return str_replace(' ', '-', (string) preg_replace('/[^\p{L}\p{M}\p{N}\p{Pc} -]/u', '', $text));
}

/**
 * The anchors of a Markdown file: its headings (ATX and setext, repeated ones get -1, -2, …) and HTML ids and names.
 *
 * @return array<string, true>
 */
function docs_anchors(string $text): array
{
    $lines = explode("\n", docs_without_code($text));
    $original = explode("\n", $text);
    $anchors = [];
    $count = [];
    foreach ($lines as $i => $line) {
        $heading = null;
        if (preg_match('/^ {0,3}#{1,6}\s+(.*?)(?:\s+#+)?\s*$/', $line) === 1) {
            preg_match('/^ {0,3}#{1,6}\s+(.*?)(?:\s+#+)?\s*$/', $original[$i], $m);
            $heading = $m[1] ?? '';
        } elseif ($i > 0 && preg_match('/^ {0,3}(=+|-+)\s*$/', $line) === 1 && trim($lines[$i - 1]) !== ''
            && preg_match('/^ {0,3}([-*+]|\d+[.)]|#|>|\|)/', $lines[$i - 1]) !== 1) {
            $heading = trim($original[$i - 1]);
        }
        if ($heading !== null) {
            $slug = docs_slug($heading);
            $anchor = isset($count[$slug]) ? $slug.'-'.$count[$slug] : $slug;
            $count[$slug] = ($count[$slug] ?? 0) + 1;
            $anchors[$anchor] = true;
        }
    }
    preg_match_all('/<[a-z][^>]*\s(?:id|name)="([^"]+)"/i', $text, $m);
    foreach ($m[1] as $id) {
        $anchors[$id] = true;
    }

    return $anchors;
}

/**
 * The links of a Markdown file with their line: inline links and images, reference definitions, HTML src and href.
 *
 * @return list<array{string, int}>
 */
function docs_links(string $text): array
{
    $text = docs_without_code($text);
    $patterns = [
        '/\]\(\s*(<[^>\n]*>|[^\s()]*(?:\([^\s()]*\)[^\s()]*)*)(?:\s+(?:"[^"]*"|\'[^\']*\'|\([^)]*\)))?\s*\)/',
        '/^ {0,3}\[[^\]\n]+\]:\s*(<[^>\n]*>|\S+)/m',
        '/<(?:a|img)\s[^>]*?(?:href|src)="([^"]*)"/i',
    ];
    $links = [];
    foreach ($patterns as $pattern) {
        preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[1] as [$target, $offset]) {
            $links[] = [trim($target, '<>'), substr_count($text, "\n", 0, $offset) + 1];
        }
    }

    return $links;
}

/** A path with "." and ".." resolved, or null if it leaves the repository. */
function docs_normalise(string $path): ?string
{
    $parts = [];
    foreach (explode('/', $path) as $part) {
        if ($part === '' || $part === '.') {
            continue;
        }
        if ($part === '..') {
            if ($parts === []) {
                return null;
            }
            array_pop($parts);

            continue;
        }
        $parts[] = $part;
    }

    return implode('/', $parts);
}

// 1. Links and anchors.
$files = docs_markdown_files($root);
$anchors = [];
$checked = 0;
foreach ($files as $file) {
    $text = (string) file_get_contents($root.'/'.$file);
    foreach (docs_links($text) as [$target, $line]) {
        if ($target === '' || preg_match('#^([a-z][a-z0-9+.-]*:|//)#i', $target) === 1) {
            continue; // a scheme (https:, mailto: …): not followed offline
        }
        $checked++;
        [$path, $anchor] = array_pad(explode('#', $target, 2), 2, null);
        $path = rawurldecode((string) $path);
        $resolved = $path === ''
            ? $file
            : docs_normalise(str_starts_with($path, '/') ? $path : dirname($file).'/'.$path);
        if ($resolved === null) {
            $report('error', $file, $line, "Link \"{$target}\" leaves the repository");

            continue;
        }
        if ($resolved !== '' && ! file_exists($root.'/'.$resolved)) {
            $report('error', $file, $line, "Link \"{$target}\": {$resolved} does not exist");

            continue;
        }
        if ($anchor === null || $anchor === '' || ! str_ends_with($resolved, '.md')) {
            continue;
        }
        $anchors[$resolved] ??= docs_anchors((string) file_get_contents($root.'/'.$resolved));
        if (! isset($anchors[$resolved][rawurldecode($anchor)])) {
            $report('error', $file, $line, "Link \"{$target}\": {$resolved} has no heading with the anchor #{$anchor}");
        }
    }
}

// 2. English and German pages.
$pages = array_values(array_filter($files, fn (string $file): bool => str_starts_with($file, 'docs/')));
foreach ($pages as $page) {
    if (str_starts_with($page, 'docs/api/') || str_starts_with($page, 'docs/de/api/')) {
        // The API documentation is English only: a German page there is a mistake, a missing one is not.
        if (str_starts_with($page, 'docs/de/')) {
            $report('error', $page, 1, 'The API documentation is English only: remove docs/de/api and link to docs/api');
        }

        continue;
    }
    $german = str_starts_with($page, 'docs/de/');
    $other = $german ? 'docs/'.substr($page, strlen('docs/de/')) : 'docs/de/'.substr($page, strlen('docs/'));
    $strict = in_array(explode('/', $german ? substr($page, strlen('docs/de/')) : substr($page, strlen('docs/')))[0], DOCS_BOTH_LANGUAGES, true);
    if (! is_file($root.'/'.$other)) {
        $report($strict ? 'error' : 'warning', $page, 1, $german
            ? "German page without an English counterpart {$other}"
            : "No German counterpart {$other}".($strict ? '' : ' (only '.implode(', ', array_map(fn (string $s): string => 'docs/'.$s, DOCS_BOTH_LANGUAGES)).' must have one)'));

        continue;
    }
    if ($german && $strict) {
        $text = (string) file_get_contents($root.'/'.$page);
        if (! str_starts_with($text, '# ')) {
            $report('error', $page, 1, 'The first line is the title ("# …")');
        }
        $sections = fn (string $file): int => (int) preg_match_all('/^## /m', (string) file_get_contents($root.'/'.$file));
        if ($sections($page) !== $sections($other)) {
            $report('error', $page, 1, sprintf('%d "## " sections, %s has %d', $sections($page), $other, $sections($other)));
        }
    }
}

// 3. Help pages of the admin interface and the portal.
$source = 'app/Support/System/Docs.php';
if (is_file($root.'/'.$source)) {
    preg_match_all("/=>\s*'([a-z0-9-]+\/[a-z0-9\/-]+)'/", (string) file_get_contents($root.'/'.$source), $m);
    foreach (array_unique($m[1]) as $page) {
        // The API documentation is English only: a help link into it needs no German page.
        foreach (str_starts_with($page, 'api/') ? ['docs/'.$page.'.md'] : ['docs/'.$page.'.md', 'docs/de/'.$page.'.md'] as $help) {
            if (! is_file($root.'/'.$help)) {
                $report('error', $source, 1, "The help page {$help} does not exist");
            }
        }
    }
}

printf("%d Markdown files, %d relative links checked: %d errors, %d warnings.\n", count($files), $checked, $errors, $warnings);
exit($errors > 0 ? 1 : 0);

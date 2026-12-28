<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

/**
 * Prepares what Claude reads to look for back doors: the differences between the old and the new source of every updated
 * package, as plain text files with names of our own. The packages themselves (and a CLAUDE.md in them) never lie in a folder
 * Claude works in. Nothing here runs their code.
 *
 * @phpstan-import-type Change from Locks
 */
final class SourceReview
{
    /** Bytes of differences per file, package and session; at most MAX_SHARDS sessions read them (they use the subscription). */
    private const int PER_FILE = 60_000;

    /**
     * The largest share of a package that lets all of them fit: every package is read, the riskiest files of a large one first.
     * What only builds and tests Kasmin gets a third.
     */
    private const array PER_PACKAGE = [250_000, 180_000, 130_000, 100_000, 80_000, 65_000, 50_000, 40_000, 30_000, 20_000, 10_000];

    private const int PER_SHARD = 300_000;

    private const int MAX_SHARDS = 4;

    private const string SKIP = '~(^|/)(tests?|docs?|examples?|\.github|lang|locales?|translations)/|\.(md|rst|txt|po|mo|neon|lock|svg|png|jpe?g|gif|woff2?|map)$|(^|/)(LICENSE|phpunit\.xml|\.gitattributes|\.gitignore)~i';

    /** What a back door usually needs. A finding is a hint for Claude, not a verdict: many of them are harmless. */
    private const array SUSPICIOUS = [
        'runs text as code' => '/\b(eval|create_function)\s*\(|new Function\s*\(|\bvm\.runIn/',
        'starts a program' => '/(?<![>.:\w])(exec|shell_exec|system|passthru|proc_open|popen|pcntl_exec)\s*\(|child_process|\bexecSync\b|\bspawn(Sync)?\s*\(/',
        'decodes hidden text' => '/\b(base64_decode|gzinflate|gzuncompress|str_rot13|hex2bin|convert_uudecode)\s*\(|\batob\s*\(|Buffer\.from\([^)]*(base64|hex)|String\.fromCharCode/',
        'long encoded text' => '/[A-Za-z0-9+\/=]{300,}|(\\\\x[0-9a-fA-F]{2}){20,}/',
        'opens a connection' => '/(?<![>.:\w])(fsockopen|pfsockopen|stream_socket_client|curl_init|socket_connect)\s*\(|\bnew (WebSocket|XMLHttpRequest)\b/',
        'address in the network' => '~https?://(?!([a-z0-9.-]+\.)?(github\.com|php\.net|laravel\.com|symfony\.com|w3\.org|npmjs\.com|mozilla\.org|ietf\.org)\b)[a-z0-9.-]+~i',
        'reads the environment or keys' => '/\bgetenv\s*\(|\$_ENV|process\.env|\.ssh\b|\.aws\b|\.npmrc|auth\.json|id_rsa|GITHUB_TOKEN/',
        'loaded or run at once' => '/^\s*"(files|post-install-cmd|post-update-cmd|post-autoload-dump|preinstall|install|postinstall|prepare)"\s*:/',
        'includes a changing file' => '/\b(include|require)(_once)?\s*\(?\s*\$/',
    ];

    /**
     * @param  list<array{change: Change, diff: string, error: string}>  $packages
     * @return array{shards: list<array<string, string>>, problems: list<string>, omitted: list<string>} file name => content
     */
    public static function build(array $packages, string $own): array
    {
        foreach (self::PER_PACKAGE as $share) {
            $review = self::share($packages, $own, $share);
            if ($review['unread'] === 0) {
                break;
            }
        }
        unset($review['unread']);

        return $review;
    }

    /**
     * @param  list<array{change: Change, diff: string, error: string}>  $packages
     * @return array{shards: list<array<string, string>>, problems: list<string>, omitted: list<string>, unread: int}
     */
    private static function share(array $packages, string $own, int $share): array
    {
        $unread = 0;
        $problems = $omitted = $parts = [];
        if (trim($own) !== '') {
            $parts[] = ['name' => 'kasmin-own-changes', 'note' => "Changes to Kasmin's own code by the automatic repair.", 'text' => self::cut($own, self::PER_SHARD - 1000)];
        }
        // The packages of an installation first, the small ones before the large ones: so most packages are read completely.
        usort($packages, fn (array $a, array $b): int => [$a['change']['manager'], $a['change']['dev'], strlen($a['diff']), $a['change']['name']] <=> [$b['change']['manager'], $b['change']['dev'], strlen($b['diff']), $b['change']['name']]);
        foreach ($packages as ['change' => $change, 'diff' => $diff, 'error' => $error]) {
            $title = "{$change['name']} ".Json::first($change['from'], 'new')." → {$change['to']}";
            if ($change['platform']) {
                $omitted[] = "{$title}: compiled program, cannot be read";

                continue;
            }
            if ($error !== '') {
                $problems[] = "{$title}: the source could not be loaded ({$error})";

                continue;
            }
            [$text, $note, $left] = self::package($diff, $change['dev'] ? intdiv($share, 3) : $share);
            $omitted = [...$omitted, ...array_map(fn (string $l): string => "{$title}: {$l}", $left)];
            $parts[] = ['name' => (string) preg_replace('/[^a-z0-9.]+/i', '_', "{$change['name']}-{$change['to']}"), 'note' => "{$title} ({$change['manager']}".($change['dev'] ? ', development only' : ', part of the installation').")\n{$note}", 'text' => $text];
        }
        // Each part into the first session with room; the order above decides what is left out when there is too much.
        /** @var array<int, array<string, string>> $shards */
        $shards = [];
        /** @var array<int, int> $sizes */
        $sizes = [];
        foreach ($parts as $i => $part) {
            $length = strlen($part['text']);
            $n = 0;
            while (isset($sizes[$n]) && $sizes[$n] + $length > self::PER_SHARD) {
                $n++;
            }
            if ($n >= self::MAX_SHARDS) {
                $omitted[] = strtok($part['note'], '
').': too much for one night, not read';
                $unread++;

                continue;
            }
            $file = sprintf('%03d-%s.diff.txt', $i + 1, $part['name']);
            $sizes[$n] = ($sizes[$n] ?? 0) + $length;
            $shards[$n]['000-overview.txt'] = ($shards[$n]['000-overview.txt'] ?? '')."## {$file}

{$part['note']}

";
            $shards[$n][$file] = $part['text'];
        }

        return ['shards' => array_values($shards), 'problems' => $problems, 'omitted' => $omitted, 'unread' => $unread];
    }

    /** @return array{string, string, list<string>}  text, note, what is left out */
    private static function package(string $diff, int $share): array
    {
        $files = $left = $findings = [];
        $skipped = 0;
        foreach (array_slice((array) preg_split('/^(?=diff --git )/m', "\n".$diff), 1) as $part) {
            $part = (string) $part;
            $path = preg_match('~^(?:\+\+\+ b/new|--- a/old)/(\S+)~m', $part, $match) === 1 || preg_match('~^diff --git a/(?:old|new)/(\S+)~', $part, $match) === 1 ? $match[1] : '?';
            if (preg_match('/^Binary files|^GIT binary/m', $part) === 1) {
                if (preg_match('/\.(woff2?|png|jpe?g|gif|ico|webp)$/i', $path) === 1) {
                    $skipped++;

                    continue;
                }
                $left[] = "{$path} is a binary file";

                continue;
            }
            $hits = [];
            preg_match_all('/^\+(?!\+\+ )(.*)$/m', $part, $match);
            $added = $match[1];
            foreach (self::SUSPICIOUS as $label => $pattern) {
                $count = count((array) preg_grep($pattern, $added));
                if ($count > 0) {
                    $hits[] = "{$label} ({$count})";
                }
            }
            // Code in a folder of tests can be loaded as well (autoload "files"): it is left out only when nothing stands out.
            if (preg_match(self::SKIP, $path) === 1 && ($hits === [] || preg_match('/\.(php|phar|inc|[cm]?[jt]s|sh|json)$/i', $path) !== 1)) {
                $skipped++;

                continue;
            }
            if ($hits !== []) {
                $findings[] = "- {$path}: ".implode(', ', $hits);
            }
            // Built JavaScript cannot be read by anybody: the search above has seen it, its source is in the package or its repository.
            if (preg_match('~(^|/)(dist|build)/|\.min\.(js|css)$~', $path) === 1 && strlen($part) > 20_000) {
                $left[] = "{$path} is a built file, only searched for patterns";

                continue;
            }
            $manifest = preg_match('~(^|/)(composer|package)\.json$~', $path) === 1;
            $files[] = ['rank' => $manifest ? 0 : ($hits === [] ? 2 : 1), 'path' => $path, 'text' => self::cut($part, self::PER_FILE)];
        }
        usort($files, fn (array $a, array $b): int => [$a['rank'], $a['path']] <=> [$b['rank'], $b['path']]);
        $text = '';
        foreach ($files as $file) {
            if (strlen($text) + strlen($file['text']) > $share) {
                $left[] = "{$file['path']} is left out (too much text)";

                continue;
            }
            $text .= $file['text'];
        }
        $note = $findings === [] ? 'Nothing suspicious found by the search for patterns.' : "Found by a search for patterns in the added lines:\n".implode("\n", array_slice($findings, 0, 60));

        return [$text === '' ? "No change in the code (only tests, documentation or pictures).\n" : $text, $note.($skipped > 0 ? "\n{$skipped} changed files of tests, documentation and pictures are not shown." : ''), count($left) > 12 ? [...array_slice($left, 0, 12), 'and '.(count($left) - 12).' more files'] : $left];
    }

    /** Shortens long lines (minified code) and long texts, visibly. */
    private static function cut(string $text, int $bytes): string
    {
        $text = mb_scrub((string) preg_replace('/^(.{1500}).+$/m', '$1 […line shortened]', $text));

        return strlen($text) <= $bytes ? $text : mb_strcut($text, 0, $bytes)."\n[…the rest of this part is left out]\n";
    }
}

<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

/**
 * The scanner: finds by patterns what a back door usually needs. It gives hints for the session that reads the code, and it stops by
 * itself in the clear cases – hidden code, and dangerous abilities in a package that never had them. What it knows is measured with
 * real updates (attack/README.md): an ordinary update must pass, or nobody would believe it.
 */
final class PackageScan
{
    /** A finding is a hint, not a verdict: many of them are harmless. */
    private const array HINTS = [
        'runs text as code' => '/\b(eval|create_function)\s*\(|new\s+Function\s*\(|\bvm\.runIn/i',
        'calls a function by a changing name' => '/[\'"]\s*\)\s*\(|\$\{?\$\w+\}?\s*\(|\$GLOBALS\s*\[[^\]]*\]\s*\(/i',
        'starts a program' => '/(?<![>.:\w$])(exec|shell_exec|system|passthru|proc_open|popen|pcntl_exec)\s*\(|child_process|\bexecSync\b|\bspawn(Sync)?\s*\(/i',
        'decodes hidden text' => '/(?<![>.:\w$])(base64_decode|gzinflate|gzuncompress|gzdecode|str_rot13|hex2bin|convert_uudecode|strrev)\s*\(|\batob\s*\(|Buffer\.from\([^)]*(base64|hex)|String\.fromCharCode/i',
        'long encoded text' => '/[A-Za-z0-9+\/=]{300,}|(\\\\x[0-9a-fA-F]{2}){12,}/',
        'opens a connection' => '/(?<![>.:\w$])((fsockopen|pfsockopen|stream_socket_client|curl_init|socket_connect)\s*\(|(file_get_contents|file|fopen|copy|readfile|get_headers|simplexml_load_file)\s*\(\s*[\'"](https?|ftp|ssl|tcp|php:\/\/filter)\b)|\bnew\s+(WebSocket|XMLHttpRequest)\b/i',
        'address in the network' => '~(?:https?|ftp|wss?)://(?!([a-z0-9.-]+\.)?(github\.com|php\.net|laravel\.com|symfony\.com|w3\.org|npmjs\.com|mozilla\.org|ietf\.org)\b)[a-z0-9.-]+~i',
        'reads the environment or keys' => '/(?<![>.:\w$])getenv\s*\(|\$_ENV|process\.env|\.ssh\b|\.aws\b|\.npmrc|auth\.json|id_rsa|GITHUB_TOKEN/',
        'loaded or run at once' => '/^\s*"(files|post-install-cmd|post-update-cmd|post-autoload-dump|preinstall|install|postinstall|prepare)"\s*:/m',
        'includes a changing file' => '/\b(include|require)(_once)?\s*\(?\s*\$/i',
    ];

    /** Only looked for in built JavaScript, where nobody reads the lines around them. */
    private const array SCRIPTS = [
        'uses eval without calling it' => '/(?:[=(,:\[]|\breturn)\s*eval\s*[),;\]}]/',
        'sends or loads something' => '/\bfetch\s*\(|sendBeacon|importScripts|new\s+Image\b|\bimport\s*\(/',
        'reads what belongs to the visitor' => '/document\.cookie|localStorage|sessionStorage|\bcredentials\s*:/',
    ];

    private const array WIDE = ['runs text as code', 'starts a program', 'decodes hidden text', 'opens a connection', 'uses eval without calling it', 'sends or loads something', 'reads what belongs to the visitor'];

    /** Abilities that a package does not get by an ordinary update: new ones stop by themselves. */
    private const array ABILITIES = ['runs text as code', 'starts a program', 'opens a connection'];

    /** Hidden code: nobody writes this by accident, wherever it stands. */
    private const array HIDDEN = [
        'a function name put together from parts' => '/\(\s*[\'"]\w*[\'"]\s*\.\s*[\'"]\w*[\'"][^()]*\)\s*\(|\bchr\s*\(\s*\d+\s*\)\s*\.\s*chr\s*\(\s*\d+\s*\)\s*\.\s*chr/i',
        'decoded text is run' => '/\b(eval|assert|create_function|include|require)(_once)?\s*\(?\s*@?(base64_decode|gzinflate|gzuncompress|gzdecode|str_rot13|hex2bin|strrev|pack|file_get_contents\s*\(\s*[\'"]https?:)/i',
        // Letters and signs written as numbers. Tables of other bytes (\x80 …) are ordinary in packages for texts: only a hint.
        'a text of escaped characters' => '/(\\\\x[2-7][0-9a-fA-F]){12,}/',
    ];

    /** @var array<string, int> */
    private array $had = [];

    /** @var array<string, string> label => file */
    private array $gained = [];

    /** @var list<string> */
    private array $stops = [];

    public function __construct(private readonly bool $new) {}

    /**
     * What the search finds: label => number.
     *
     * @return array<string, int>
     */
    public static function hits(string $text): array
    {
        $hits = [];
        foreach (self::HINTS as $label => $pattern) {
            $count = preg_match_all($pattern, $text);
            if ($count !== 0) {
                $hits[$label] = $count === false ? 1 : $count; // a text the search cannot cope with is one to look at
            }
        }

        return $hits;
    }

    /**
     * Built code: every find that is new, or stands in other surroundings than in the old built code. For what runs, sends or decodes something
     * the surroundings are wide: code that lay dead and is alive now has the same words, but not the same neighbours.
     *
     * @return list<string>
     */
    public static function places(string $new, string $known): array
    {
        $places = [];
        foreach ([...self::HINTS, ...self::SCRIPTS] as $label => $pattern) {
            $wide = in_array($label, self::WIDE, true) ? 120 : 25;
            preg_match_all($pattern, $new, $matches, PREG_OFFSET_CAPTURE);
            foreach ($matches[0] as [$match, $offset]) {
                $before = substr($new, max(0, $offset - $wide), min($offset, $wide));
                $behind = substr($new, $offset, strlen($match) + $wide);
                $same = str_contains($known, $label === 'address in the network' ? $match : $before.$behind);
                if (! $same) {
                    $places[] = "[{$label}] ".str_replace("\n", ' ', substr($new, max(0, $offset - 200), min(strlen($match), 300) + 400));
                }
            }
        }

        return $places;
    }

    public function before(string $path, string $code): void
    {
        foreach (self::hits($code) as $label => $count) {
            $this->had[$label] = ($this->had[$label] ?? 0) + $count;
        }
    }

    public function now(string $path, string $old, string $new): void
    {
        if ($old === $new) {
            return;
        }
        foreach (self::hits($new) as $label => $count) {
            $this->gained[$label] ??= $path;
        }
        foreach (self::HIDDEN as $what => $pattern) {
            if (preg_match_all($pattern, $new) > preg_match_all($pattern, $old)) {
                $this->stops[] = "{$path}: {$what}";
            }
        }
        $hits = self::hits($new);
        $before = self::hits($old);
        $gets = fn (string $label): bool => ($hits[$label] ?? 0) > ($before[$label] ?? 0);
        // Together in one file: takes something and sends or runs it.
        if (($gets('reads the environment or keys') || $gets('decodes hidden text') || $gets('long encoded text')) && ($gets('opens a connection') || $gets('runs text as code') || $gets('starts a program') || $gets('includes a changing file'))) {
            $this->stops[] = "{$path}: reads or decodes something and runs or sends something, both new";
        }
    }

    /** @return list<string> */
    public function stops(): array
    {
        $stops = $this->stops;
        foreach (self::ABILITIES as $label) {
            if (! $this->new && isset($this->gained[$label]) && ($this->had[$label] ?? 0) === 0) {
                $stops[] = "{$this->gained[$label]}: {$label} – this package never did that before";
            }
        }

        return array_values(array_unique($stops));
    }
}

<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

/**
 * The scanner: finds by patterns what a back door usually needs. It gives hints to the session that reads the code, and it stops by itself in
 * the clear cases – hidden code, and dangerous abilities in a package that never had them. It never says that something is harmless: whatever
 * it finds or not, everything is shown. What it knows is measured with real updates: an ordinary one must pass, or nobody would believe it.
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

    /** Abilities that a package does not get by an ordinary update: new ones stop by themselves. */
    private const array ABILITIES = ['runs text as code', 'starts a program', 'opens a connection'];

    /** Hidden code: nobody writes this by accident, wherever it stands. */
    private const array HIDDEN = [
        'a function name put together from parts' => '/\(\s*[\'"]\w*[\'"]\s*\.\s*[\'"]\w*[\'"][^()]*\)\s*\(|\bchr\s*\(\s*\d+\s*\)\s*\.\s*chr\s*\(\s*\d+\s*\)\s*\.\s*chr/i',
        'decoded text is run' => '/\b(eval|assert|create_function|include|require)(_once)?\s*\(?\s*@?(base64_decode|gzinflate|gzuncompress|gzdecode|str_rot13|hex2bin|strrev|pack|file_get_contents\s*\(\s*[\'"]https?:)/i',
        // Letters and signs written as numbers. Tables of other bytes (\x80 …) are ordinary in packages for texts: only a hint.
        'a text of escaped characters' => '/(\\\\x[2-7][0-9a-fA-F]){12,}/',
    ];

    /** @var array<string, array<string, string>> package => what its changed files can do now => file */
    private array $gained = [];

    /** @var list<string> */
    private array $stops = [];

    /**
     * @param  string  $old  '' = the file is new
     * @return list<string> what the search finds in the lines that are new, for the heading of the file
     */
    public function look(string $path, string $old, string $new): array
    {
        $known = array_flip(explode("\n", $old));
        $found = [];
        foreach (self::hits(implode("\n", array_filter(explode("\n", $new), fn (string $line): bool => ! isset($known[$line])))) as $label => $count) {
            $found[] = "{$label} ({$count})";
        }
        [$old, $new] = [self::code($path, $old), self::code($path, $new)];
        foreach (self::HIDDEN as $what => $pattern) {
            if (Text::count($pattern, $new) > Text::count($pattern, $old)) {
                $this->stops[] = "{$path}: {$what}";
            }
        }
        [$before, $now] = [self::hits($old), self::hits($new)];
        $gets = fn (string ...$labels): bool => array_filter($labels, fn (string $l): bool => ($now[$l] ?? 0) > ($before[$l] ?? 0)) !== [];
        // Together in one file: takes something and sends or runs it.
        if ($gets('reads the environment or keys', 'decodes hidden text', 'long encoded text') && $gets('opens a connection', 'runs text as code', 'starts a program', 'includes a changing file')) {
            $this->stops[] = "{$path}: reads or decodes something and runs or sends something, both new";
        }
        foreach (self::ABILITIES as $label) {
            if ($gets($label)) {
                $this->gained[Trees::package($path)][$label] ??= $path;
            }
        }

        return $found;
    }

    /**
     * @param  array<string, string>  $old  the old installation (Trees::read)
     * @return list<string>
     */
    public function stops(string $dir, array $old): array
    {
        foreach ($this->gained as $package => $labels) {
            $files = array_filter(array_keys($old), fn (string $path): bool => str_starts_with($path, "{$package}/"));
            foreach ($files === [] ? [] : $labels as $label => $path) {
                foreach ($files as $file) {
                    if (is_file("{$dir}/{$file}") && isset(self::hits(self::code($file, (string) file_get_contents("{$dir}/{$file}")))[$label])) {
                        continue 2;
                    }
                }
                $this->stops[] = "{$path}: {$label} – this package never did that before";
            }
        }

        return $this->stops;
    }

    /** @return array<string, int> */
    private static function hits(string $text): array
    {
        return array_filter(array_map(fn (string $pattern): int => Text::count($pattern, $text), self::HINTS), fn (int $count): bool => $count > 0);
    }

    /** What the reasons to stop are looked for in: PHP without its comments, scripts, and nothing else – a manual may name every function. */
    private static function code(string $path, string $text): string
    {
        if (Text::isPhp($text)) {
            return implode('', array_map(fn (array|string $token): string => is_string($token) ? $token : (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? ' ' : $token[1]), token_get_all($text)));
        }

        return preg_match('/(\.([cm]?[jt]sx?|vue|sh)|(^|\/)(composer|package)\.json)$/D', $path) === 1 ? $text : '';
    }
}

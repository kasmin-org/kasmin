<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

use RuntimeException;

/**
 * What a change made by a machine may contain. Every patch of the automation passes here before the job with the write token
 * applies it – the patch comes from a job that ran code of the packages or from Claude and is not trusted.
 */
final class Guard
{
    /** Files the resolution of the packages (candidate.sh) may change. */
    private const string CANDIDATE = '~^(composer\.lock|package-lock\.json|VERSION|CHANGELOG\.md)$~D';

    private const string REPAIR = '~^(app|lang|resources|tests|database/(factories|seeders))/[A-Za-z0-9_./-]+$~D';

    /**
     * Never changed by a repair: what installs, updates, verifies or releases Kasmin, starts programs, decides about logins and
     * rights, holds the rules of the checks, or is this automation itself. The list above leaves out configuration, routes and
     * migrations as a whole (an installation cannot take a wrong migration back).
     */
    private const string FORBIDDEN = '~^(
        app/Support/System/
        | app/Support/Install/
        | app/Console/Commands/(Release|Upgrade|Install|Container|LoginLink)
        | app/Http/Controllers/(System/|Auth/|Install)
        | app/Http/Middleware/ | app/Policies/ | app/Providers/
        | tests/ci/ | tests/e2e/ | tests/docker/ | tests/zap/ | tests/Unit/Ci/ | tests/Webhoster/ | tests/TestCase\.php
        | tests/[^/]+$
        | tests/.*(Signature|SetupScript|Updater|SelfUpdate|Permission|Security)[A-Za-z]*\.php
    )~x';

    private const int MAX_FILES = 40;

    private const int MAX_LINES = 800;

    /**
     * What is wrong with the patch; an empty list means it may be applied.
     *
     * @param  'candidate'|'mechanical'|'claude'|'release'  $kind  release: everything a pull request of the automation may contain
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
        $lines = $removed = $added = 0;
        foreach ($files as $file) {
            $path = $file['path'];
            $allowed = match (true) {
                in_array($kind, ['candidate', 'release'], true) && preg_match(self::CANDIDATE, $path) === 1 => true,
                $kind === 'candidate' => in_array($path, $also, true) && ! str_starts_with($path, '.github/'),
                $path === 'phpstan-baseline.neon' => $kind !== 'claude',
                default => preg_match(self::REPAIR, $path) === 1 && ! str_contains($path, '..') && preg_match(self::FORBIDDEN, $path) !== 1,
            };
            if (! $allowed) {
                $problems[] = "{$path} must not be changed automatically";
            }
            $merged = $kind === 'candidate' && preg_match(self::CANDIDATE, $path) !== 1; // comes from main as it is
            if ($merged) {
                continue;
            }
            if ($file['deleted']) {
                $problems[] = "{$path} must not be deleted";
            }
            if ($file['binary'] || $file['mode']) {
                $problems[] = "{$path}: binary files and file modes must not be changed";
            }
            if ($path !== 'phpstan-baseline.neon' && preg_match(self::CANDIDATE, $path) !== 1) {
                $lines += count($file['added']) + count($file['removed']);
            }
            if (str_starts_with($path, 'tests/')) {
                $added += self::tests($file['added']);
                $removed += self::tests($file['removed']);
            }
            if (preg_grep('/markTest(Skipped|Incomplete)|#\[(Ignore|DoesNotPerform|RequiresPhp|RequiresMethod)|@phpstan-ignore(?!\s+[a-z])|@codeCoverageIgnore/', $file['added']) !== []) {
                $problems[] = "{$path}: a test is skipped or a check switched off";
            }
            if (preg_grep('/^(<{7}|>{7}) /', $file['added']) !== []) {
                $problems[] = "{$path}: conflict markers of git";
            }
        }
        if ($removed > $added) {
            $problems[] = 'tests are removed';
        }
        if (count($files) > self::MAX_FILES && $kind !== 'candidate' || $lines > self::MAX_LINES) {
            $problems[] = 'the change is too large for an automatic repair ('.count($files)." files, {$lines} lines)";
        }

        return array_values(array_unique($problems));
    }

    /** Does a text contain an access key? Checked in every patch, log excerpt and text of Claude before it leaves its job. */
    public static function secrets(string $text): bool
    {
        return preg_match('/
            sk-ant-[a-z0-9]{2,}-?[A-Za-z0-9_-]{16,}         # Anthropic: API keys and OAuth tokens
            | \bgh[pousr]_[A-Za-z0-9]{30,}                  # GitHub
            | \bgithub_pat_[A-Za-z0-9_]{30,}
            | \bv1\.[0-9a-f]{40}\b                          # GitHub App (old form)
            | -----BEGIN\ [A-Z ]*PRIVATE\ KEY-----
            | \beyJ[A-Za-z0-9_-]{20,}\.eyJ[A-Za-z0-9_-]{20,}\.   # JSON Web Token
            | \bAKIA[0-9A-Z]{16}\b
        /x', $text) === 1;
    }

    /**
     * The files of a patch of "git diff --binary".
     *
     * @return list<array{path: string, deleted: bool, binary: bool, mode: bool, added: list<string>, removed: list<string>}>
     */
    public static function files(string $patch): array
    {
        $files = [];
        $file = null;
        $hunk = false;
        foreach (explode("\n", $patch) as $line) {
            if (preg_match('~^diff --git (.*)$~D', $line, $match) === 1) {
                if ($file !== null) {
                    $files[] = $file;
                }
                if (preg_match('~^a/(\S+) b/\1$~D', $match[1], $path) !== 1) {
                    throw new RuntimeException('the patch renames a file or has a file name with special characters');
                }
                $file = ['path' => $path[1], 'deleted' => false, 'binary' => false, 'mode' => false, 'added' => [], 'removed' => []];
                $hunk = false;
            } elseif ($file === null) {
                if (trim($line) !== '') {
                    throw new RuntimeException('the patch does not begin with a file');
                }
            } elseif (str_starts_with($line, '@@ ')) {
                $hunk = true;
            } elseif ($hunk && str_starts_with($line, '+')) {
                $file['added'][] = substr($line, 1);
            } elseif ($hunk && str_starts_with($line, '-')) {
                $file['removed'][] = substr($line, 1);
            } elseif (! $hunk) {
                $file['deleted'] = $file['deleted'] || str_starts_with($line, 'deleted file');
                $file['binary'] = $file['binary'] || $line === 'GIT binary patch' || str_starts_with($line, 'Binary files');
                $file['mode'] = $file['mode'] || str_starts_with($line, 'old mode') || (str_starts_with($line, 'new file mode') && $line !== 'new file mode 100644');
                if (preg_match('~^(\+\+\+|---) (?:[ab]/)?(\S+)~', $line, $name) === 1 && ! in_array($name[2], ['/dev/null', $file['path']], true)) {
                    throw new RuntimeException('the patch names a file twice in different ways');
                }
            }
        }

        return $file === null ? [] : [...$files, $file];
    }

    /** @param list<string> $lines */
    private static function tests(array $lines): int
    {
        return count((array) preg_grep('/\bfunction test_|#\[Test\]/', $lines));
    }
}

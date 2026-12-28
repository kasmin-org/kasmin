<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

/**
 * Which open pull requests of Dependabot the automation takes over. It never uses their files or texts: it reads the names
 * of the packages from the lock files and resolves the versions itself (candidate.sh). A pull request that does more than
 * change versions, and a major step of a direct dependency, waits for a person.
 */
final class PullRequests
{
    public const array FILES = ['composer.json', 'composer.lock', 'package.json', 'package-lock.json'];

    /**
     * @param  list<array<array-key, mixed>>  $pulls  answer of GET /pulls, each with "files" (names of the changed files)
     * @return array{take: list<int>, left: list<array{number: int, title: string, reason: string}>}
     */
    public static function choose(array $pulls, string $target, string $repository): array
    {
        $take = $left = [];
        foreach ($pulls as $pull) {
            if (Json::string($pull, 'user', 'login') !== 'dependabot[bot]' || Json::string($pull, 'user', 'type') !== 'Bot'
                || Json::string($pull, 'base', 'ref') !== $target || Json::string($pull, 'head', 'repo', 'full_name') !== $repository) {
                continue;
            }
            $number = (int) Json::string($pull, 'number');
            $files = Json::strings($pull, 'files');
            $other = array_values(array_diff($files, self::FILES));
            if ($files === [] || $other !== []) {
                $left[] = ['number' => $number, 'title' => self::plain(Json::string($pull, 'title')), 'reason' => $files === [] ? 'no list of its files' : 'changes '.self::plain($other[0])];

                continue;
            }
            $take[] = $number;
        }

        return ['take' => $take, 'left' => $left];
    }

    /**
     * The packages of the lock files of a pull request whose version differs from the target branch. "major": direct
     * dependencies of composer.json/package.json with a major step.
     *
     * @param  array<array-key, mixed>  $manifest  composer.json or package.json of the target branch
     * @param  array<array-key, mixed>  $old
     * @param  array<array-key, mixed>  $new
     * @return array{names: list<string>, major: list<string>}
     */
    public static function packages(string $manager, array $manifest, array $old, array $new): array
    {
        $direct = $manager === 'npm'
            ? array_keys(Json::array($manifest, 'dependencies') + Json::array($manifest, 'devDependencies') + Json::array($manifest, 'optionalDependencies'))
            : array_keys(Json::array($manifest, 'require') + Json::array($manifest, 'require-dev'));
        $names = $major = [];
        foreach (Locks::changes($manager, $old, $new) as $change) {
            if (! self::isName($change['name']) || $change['from'] === '') {
                continue;
            }
            $names[] = $change['name'];
            if (in_array($change['name'], $direct, true) && Locks::major($change['from'], $change['to'])) {
                $major[] = $change['name'];
            }
        }

        return ['names' => array_values(array_unique($names)), 'major' => array_values(array_unique($major))];
    }

    /** Names become arguments of Composer and npm: nothing that could be an option or more than a name. */
    public static function isName(string $name): bool
    {
        return preg_match('~^(@?[a-z0-9][a-z0-9._-]*/)?[a-z0-9][a-z0-9._-]*$~D', $name) === 1;
    }

    /** A text from outside for a report: one line, no Markdown, no mention, at most 120 characters. */
    public static function plain(string $text): string
    {
        $text = (string) preg_replace('/[^\p{L}\p{N} .,:;()\/_+-]+/u', ' ', $text);

        return trim(mb_substr((string) preg_replace('/\s+/', ' ', $text), 0, 120));
    }
}

<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

/**
 * Which open pull requests are really from Dependabot. Only they may start the AI (dependency-cycle.yml, "ai"), and only the names of
 * their packages are used: the automation resolves the versions itself (candidate.sh) and reads neither their texts nor their code.
 *
 * A name proves nothing on GitHub, so everything has to fit: the account by its number, the branch in this repository, every commit
 * made by that account and signed by GitHub, and no file but those that hold versions.
 */
final class PullRequests
{
    public const array FILES = ['composer.json', 'composer.lock', 'package.json', 'package-lock.json'];

    /** https://api.github.com/users/dependabot[bot] and https://api.github.com/users/web-flow (GitHub's own commits) */
    private const int DEPENDABOT = 49699333;

    private const int WEB_FLOW = 19864447;

    /**
     * @param  list<array<array-key, mixed>>  $pulls  answers of GET /pulls, each with "files" (names) and "commits_list" (GET /pulls/…/commits)
     * @return array{take: list<int>, left: list<array{number: int, title: string, reason: string}>}
     */
    public static function choose(array $pulls, string $target, string $repository): array
    {
        $take = $left = [];
        foreach ($pulls as $pull) {
            if (Json::string($pull, 'base', 'ref') !== $target) {
                continue;
            }
            $number = (int) Json::string($pull, 'number');
            $reason = self::refusal($pull, $target, $repository);
            if ($reason === null) {
                $take[] = $number;
            } else {
                $left[] = ['number' => $number, 'title' => self::plain(Json::string($pull, 'title')), 'reason' => $reason];
            }
        }

        return ['take' => $take, 'left' => $left];
    }

    /** Worth a look at all? Everything else is nobody's attempt to look like Dependabot and is not mentioned. */
    public static function claims(string $login, string $branch): bool
    {
        return preg_match('/dependabot/i', $login.' '.$branch) === 1;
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
            if (! self::isName($change['name']) || $change['from'] === '' || $change['from'] === $change['to']) {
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
        $text = (string) preg_replace('/[^\p{L}\p{N} .,:;()\/_+@-]+/u', ' ', mb_scrub($text));
        // "@" only inside the name of a package (@scope/name), where GitHub sees no mention because of the zero-width space.
        $text = str_replace('@', "@\u{200B}", $text);

        return trim(mb_substr((string) preg_replace('/\s+/', ' ', $text), 0, 120));
    }

    /** @param array<array-key, mixed> $pull */
    private static function refusal(array $pull, string $target, string $repository): ?string
    {
        if ((int) Json::string($pull, 'user', 'id') !== self::DEPENDABOT || Json::string($pull, 'user', 'type') !== 'Bot' || Json::string($pull, 'user', 'login') !== 'dependabot[bot]') {
            return 'ignored: its author is not Dependabot';
        }
        if (Json::string($pull, 'head', 'repo', 'full_name') !== $repository || ! str_starts_with(Json::string($pull, 'head', 'ref'), 'dependabot/')) {
            return 'ignored: its branch is not one of Dependabot in this repository';
        }
        $commits = Json::rows($pull, 'commits_list');
        if ($commits === [] || count($commits) !== (int) Json::string($pull, 'commits')) {
            return 'ignored: its commits could not be checked';
        }
        foreach ($commits as $commit) {
            if ((int) Json::string($commit, 'author', 'id') !== self::DEPENDABOT || (int) Json::string($commit, 'committer', 'id') !== self::WEB_FLOW) {
                return 'ignored: it has a commit that is not from Dependabot';
            }
            if (! Json::isTrue($commit, 'commit', 'verification', 'verified') || Json::string($commit, 'commit', 'verification', 'reason') !== 'valid') {
                return 'ignored: it has a commit without a valid signature of GitHub';
            }
        }
        $files = Json::strings($pull, 'files');
        if ($files === []) {
            return 'no list of its files';
        }
        $other = array_values(array_diff($files, self::FILES));
        if ($other !== []) {
            return 'changes '.self::plain($other[0]);
        }
        if ($target === 'main' && str_contains(Json::string($pull, 'head', 'ref'), '-minor-and-patch-')) {
            return 'a version update, not a security update: it belongs to develop';
        }

        return null;
    }
}

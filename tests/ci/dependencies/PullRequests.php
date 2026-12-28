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

    private const int MOST = 30;

    private const int MENTIONED = 5;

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
                $left[] = ['number' => $number, 'title' => self::foreign($pull, $repository) === null ? self::plain(Json::string($pull, 'title')) : '', 'reason' => $reason];
            }
        }

        return ['take' => $take, 'left' => $left];
    }

    /**
     * Which of the open pull requests deserve the questions about their files and commits: only those whose free facts – account, repository,
     * branch – are those of Dependabot, and never more than MOST. Anybody can open a hundred pull requests from a branch "dependabot/…".
     *
     * @param  list<array<array-key, mixed>>  $pulls  answer of GET /pulls
     * @return array{examine: list<int>, left: list<array{number: int, title: string, reason: string}>}
     */
    public static function sort(array $pulls, string $repository): array
    {
        $examine = $left = [];
        $more = 0;
        foreach ($pulls as $pull) {
            $number = (int) Json::string($pull, 'number');
            $reason = self::foreign($pull, $repository);
            if ($reason === null && count($examine) < self::MOST) {
                $examine[] = $number;
            } elseif ($reason === null || preg_match('/dependabot/i', Json::string($pull, 'user', 'login').' '.Json::string($pull, 'head', 'ref')) === 1) {
                // No title: that of a stranger would be an advertisement to the maintainer who reads the message.
                if (count($left) < self::MENTIONED) {
                    $left[] = ['number' => $number, 'title' => '', 'reason' => $reason ?? 'too many pull requests at once'];
                } else {
                    $more++;
                }
            }
        }
        if ($more > 0) {
            $left[] = ['number' => 0, 'title' => '', 'reason' => "and {$more} more that only look like Dependabot"];
        }

        return ['examine' => $examine, 'left' => $left];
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
        $text = self::defused($text);

        return trim(mb_substr((string) preg_replace('/\s+/', ' ', $text), 0, 120));
    }

    /**
     * Nothing GitHub would turn into a mention or a link: invisible blanks take apart what would. For texts of strangers, not for our own
     * addresses.
     */
    public static function defused(string $text): string
    {
        return (string) preg_replace(['/@/', '~(?<=[a-z]):(?=//)~i', '~\bwww\.(?=\S)~i'], ["@\u{200B}", ":\u{200B}", "www\u{200B}."], $text);
    }

    /**
     * What can be said without another question to GitHub.
     *
     * @param  array<array-key, mixed>  $pull
     */
    private static function foreign(array $pull, string $repository): ?string
    {
        if ((int) Json::string($pull, 'user', 'id') !== self::DEPENDABOT || Json::string($pull, 'user', 'type') !== 'Bot' || Json::string($pull, 'user', 'login') !== 'dependabot[bot]') {
            return 'ignored: its author is not Dependabot';
        }
        if (Json::string($pull, 'head', 'repo', 'full_name') !== $repository || ! str_starts_with(Json::string($pull, 'head', 'ref'), 'dependabot/')) {
            return 'ignored: its branch is not one of Dependabot in this repository';
        }

        return null;
    }

    /** @param array<array-key, mixed> $pull */
    private static function refusal(array $pull, string $target, string $repository): ?string
    {
        $foreign = self::foreign($pull, $repository);
        if ($foreign !== null) {
            return $foreign;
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

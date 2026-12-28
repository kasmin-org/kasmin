<?php

/*
 * The decisions of the nightly dependency updates (.github/workflows/dependency-updates.yml), one command per question. The shell
 * scripts next to this file call it and do the work with git, GitHub, Composer and npm. Needs no package of Kasmin: it runs from the
 * checkout of main, never from the code that is being updated. docs/development/dependency-automation.md.
 */

declare(strict_types=1);

use KasminCi\Dependencies\Advisories;
use KasminCi\Dependencies\Baseline;
use KasminCi\Dependencies\Guard;
use KasminCi\Dependencies\Json;
use KasminCi\Dependencies\Locks;
use KasminCi\Dependencies\Logs;
use KasminCi\Dependencies\PullRequests;
use KasminCi\Dependencies\ReleaseNotes;
use KasminCi\Dependencies\Report;
use KasminCi\Dependencies\SourceReview;
use KasminCi\Dependencies\Verdict;

foreach (['Json', 'Locks', 'PullRequests', 'Advisories', 'ReleaseNotes', 'Guard', 'Baseline', 'SourceReview', 'Verdict', 'Report', 'Logs'] as $class) {
    require_once __DIR__."/{$class}.php";
}

/** @var list<string> $argv */
$command = $argv[1] ?? '';
$arg = fn (int $i): string => $argv[$i + 1] ?? throw new InvalidArgumentException("{$command}: argument {$i} is missing.");
$read = function (string $file): string {
    $text = @file_get_contents($file);

    return $text === false ? throw new RuntimeException("{$file} cannot be read.") : $text;
};

try {
    echo match ($command) {
        // choose <pulls.json> <target> <owner/repo>: the pull requests of Dependabot to take over
        'choose' => Json::encode(PullRequests::choose(Json::rows(['p' => Json::file($arg(1))], 'p'), $arg(2), $arg(3))),
        // names <composer|npm> <manifest> <old lock> <new lock>: the packages a pull request updates
        'names' => Json::encode(PullRequests::packages($arg(1), Json::file($arg(2)), Json::file($arg(3)), Json::file($arg(4)))),
        // newer <composer|npm> <lock> <other lock>: packages the other lock file has in a newer version (main → develop)
        'newer' => lines(array_unique(array_column(array_filter(
            Locks::changes($arg(1), Json::file($arg(2)), Json::file($arg(3))),
            fn (array $c): bool => $c['from'] !== '' && version_compare($c['to'], $c['from'], '>') && PullRequests::isName($c['name']),
        ), 'name'))),
        // policy <composer.json> <period> [exempt package …]: the waiting time of new versions, in a copy of composer.json
        'policy' => (function () use ($arg, $argv): string {
            $manifest = Json::file($arg(1));
            $config = Json::array($manifest, 'config');
            $config['policy'] = [
                'advisories' => ['block' => false],
                'cooldown' => ['period' => $arg(2), 'ignore' => (object) array_fill_keys(array_slice($argv, 4), 'closes an advisory')],
            ];
            $manifest['config'] = $config;

            return json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
        })(),
        // advisories <composer audit> <npm audit>: both answers as one list; stops when one is no answer of an audit
        'advisories' => (function () use ($arg): string {
            $composer = Json::file($arg(1));
            $npm = Json::file($arg(2));
            if (! array_key_exists('advisories', $composer) || ! array_key_exists('auditReportVersion', $npm)) {
                throw new RuntimeException('An audit gave no result.');
            }

            return Json::encode([...Advisories::composer($composer), ...Advisories::npm($npm)]);
        })(),
        // packages <advisories.json> <composer|npm>: their packages
        'packages' => lines(array_unique(array_filter(
            array_column(array_filter(Json::rows(['a' => Json::file($arg(1))], 'a'), fn (array $a): bool => Json::string($a, 'manager') === $arg(2)), 'package'),
            fn (mixed $name): bool => is_string($name) && PullRequests::isName($name),
        ))),
        // urgent <advisories.json>: "yes" when one is high or critical
        'urgent' => Advisories::urgent(array_map(advisory(...), Json::rows(['a' => Json::file($arg(1))], 'a'))) ? "yes\n" : "no\n",
        // changes <folder with the old lock files> <folder with the new ones> [folder whose packages need no review any more]
        'changes' => (function () use ($arg, $argv): string {
            $changes = [];
            foreach (['composer' => 'composer.lock', 'npm' => 'package-lock.json'] as $manager => $file) {
                $new = Json::file($arg(2)."/{$file}");
                $found = Locks::changes($manager, Json::file($arg(1)."/{$file}"), $new);
                // The archive has to be the same, not only the version.
                $open = isset($argv[4]) ? array_column(Locks::changes($manager, Json::file("{$argv[4]}/{$file}"), $new), 'new_url') : null;
                array_push($changes, ...array_values(array_filter($found, fn (array $c): bool => $open === null || in_array($c['new_url'], $open, true))));
            }

            return Json::encode($changes);
        })(),
        // closed <before.json> <after.json>
        'closed' => Json::encode(Advisories::closed(
            array_map(advisory(...), Json::rows(['a' => Json::file($arg(1))], 'a')),
            array_map(advisory(...), Json::rows(['a' => Json::file($arg(2))], 'a')),
        )),
        // release <tree> <date> <old lock folder> <closed.json>: writes VERSION and CHANGELOG.md, prints the version
        'release' => (function () use ($arg, $read): string {
            $version = ReleaseNotes::next($read($arg(1).'/VERSION'));
            $changes = [
                ...Locks::changes('composer', Json::file($arg(3).'/composer.lock'), Json::file($arg(1).'/composer.lock')),
                // Of the many JavaScript packages only those package.json names: none of them is part of an installation.
                ...array_values(array_filter(
                    Locks::changes('npm', Json::file($arg(3).'/package-lock.json'), Json::file($arg(1).'/package-lock.json')),
                    fn (array $c): bool => array_filter(['dependencies', 'devDependencies', 'optionalDependencies'], fn (string $k): bool => Json::string(Json::file($arg(1).'/package.json'), $k, $c['name']) !== '') !== [],
                )),
            ];
            $closed = array_map(advisory(...), Json::rows(['a' => Json::file($arg(4))], 'a'));
            file_put_contents($arg(1).'/CHANGELOG.md', ReleaseNotes::release($read($arg(1).'/CHANGELOG.md'), $version, $arg(2), $changes, $closed));
            file_put_contents($arg(1).'/VERSION', $version."\n");

            return $version."\n";
        })(),
        'next' => ReleaseNotes::next($arg(1))."\n",
        // resolve-changelog <CHANGELOG.md>: both sides of the conflicts of a merge
        'resolve-changelog' => (function () use ($arg, $read): string {
            file_put_contents($arg(1), ReleaseNotes::resolve($read($arg(1))));

            return '';
        })(),
        // guard <candidate|mechanical|claude|release> <patch> [file with further allowed paths]: prints the problems, exit code 1
        'guard' => (function () use ($arg, $argv, $read): string {
            $kind = $arg(1);
            if (! in_array($kind, ['candidate', 'mechanical', 'claude', 'release'], true)) {
                throw new InvalidArgumentException("Unknown kind {$kind}.");
            }
            $problems = Guard::check($read($arg(2)), $kind, isset($argv[4]) ? array_values(array_filter(explode("\n", $read($argv[4])), fn (string $l): bool => $l !== '')) : []);
            if ($problems !== []) {
                fwrite(STDOUT, lines($problems));
                exit(1);
            }

            return '';
        })(),
        // secrets <file …>: exit code 1 when one contains an access key (its content is not shown)
        'secrets' => (function () use ($argv, $read): string {
            foreach (array_slice($argv, 2) as $file) {
                if (Guard::secrets($read($file))) {
                    fwrite(STDOUT, basename($file)." contains something that looks like an access key.\n");
                    exit(1);
                }
            }

            return '';
        })(),
        // baseline <old> <new> [<file to write>]: exit code 1 when the new baseline is not the one that may follow from the old
        'baseline' => (function () use ($arg, $argv, $read): string {
            $result = Baseline::follow($read($arg(1)), $new = $read($arg(2)));
            if (isset($argv[4])) {
                file_put_contents($argv[4], $result['baseline']);
            } elseif (! $result['accepted'] || $result['baseline'] !== $new) {
                fwrite(STDOUT, "The PHPStan baseline would hide new errors.\n");
                exit(1);
            }

            return ($result['accepted'] ? "accepted, {$result['refused']} errors stay" : 'refused, the number of errors grows')."\n";
        })(),
        // review-input <sources.json> <own.patch> <folder>: the texts for the sessions; prints {count, problems, omitted}
        'review-input' => (function () use ($arg, $read): string {
            $packages = [];
            foreach (Json::rows(['s' => Json::file($arg(1))], 's') as $row) {
                $diff = Json::string($row, 'diff');
                $packages[] = ['change' => change(Json::array($row, 'change')), 'diff' => $diff === '' ? '' : $read($diff), 'error' => Json::string($row, 'error')];
            }
            $review = SourceReview::build($packages, $read($arg(2)));
            foreach ($review['shards'] as $i => $files) {
                mkdir($folder = $arg(3).'/shard-'.($i + 1), 0755, true);
                foreach ($files as $name => $text) {
                    file_put_contents("{$folder}/{$name}", $text);
                }
            }

            return Json::encode(['count' => count($review['shards']), 'problems' => $review['problems'], 'omitted' => $review['omitted']]);
        })(),
        'schema' => Verdict::SCHEMA."\n",
        // verdict <folder with verdict-*.json> <number> <answer of review-input>
        'verdict' => (function () use ($arg, $read): string {
            $files = files($arg(1).'/verdict-*.json');

            return Json::encode(Verdict::decide(array_map($read, $files), (int) $arg(2), Json::strings(Json::file($arg(3)), 'problems')));
        })(),
        'excerpt' => Logs::excerpt($read($arg(1))),
        // report <folder with result-*.json> <needs as JSON> <publish: true|false> <address of the run> <folder to write>
        'report' => (function () use ($arg): string {
            $jobs = array_map(fn (mixed $job): string => is_array($job) ? Json::string($job, 'result') : '', Json::decode($arg(2)));
            $results = array_map(Json::file(...), files($arg(1).'/result-*.json'));
            $report = Report::compose($results, array_combine(array_map(strval(...), array_keys($jobs)), array_values($jobs)), $arg(3) === 'true', $arg(4));
            foreach ($report as $name => $text) {
                file_put_contents($arg(5)."/{$name}.md", $text);
            }

            return $report['summary'];
        })(),
        // body <result.json>: the text of the pull request
        'body' => Report::details(Json::file($arg(1))),
        'mark' => Report::mark($read($arg(1)))."\n",
        default => throw new InvalidArgumentException("Unknown command {$command}."),
    };
} catch (Throwable $e) {
    fwrite(STDERR, "{$command}: {$e->getMessage()}\n");
    exit(2);
}

/**
 * @param  array<array-key, mixed>  $row
 * @return array{manager: string, package: string, id: string, severity: string, title: string}
 */
function advisory(array $row): array
{
    return ['manager' => Json::string($row, 'manager'), 'package' => Json::string($row, 'package'), 'id' => Json::string($row, 'id'), 'severity' => Json::string($row, 'severity'), 'title' => Json::string($row, 'title')];
}

/**
 * @param  array<array-key, mixed>  $row
 * @return array{manager: string, name: string, from: string, to: string, old_url: string, new_url: string, dev: bool, platform: bool}
 */
function change(array $row): array
{
    return ['manager' => Json::string($row, 'manager'), 'name' => Json::string($row, 'name'), 'from' => Json::string($row, 'from'), 'to' => Json::string($row, 'to'), 'old_url' => Json::string($row, 'old_url'), 'new_url' => Json::string($row, 'new_url'), 'dev' => ($row['dev'] ?? null) === true, 'platform' => ($row['platform'] ?? null) === true];
}

/** @param array<string> $lines */
function lines(array $lines): string
{
    return $lines === [] ? '' : implode("\n", $lines)."\n";
}

/** @return list<string> */
function files(string $pattern): array
{
    $files = glob($pattern);

    return $files === false ? [] : $files;
}

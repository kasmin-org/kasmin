<?php

/*
 * The decisions of the nightly dependency updates (.github/workflows/dependency-updates.yml), one command per question. The shell
 * scripts next to this file call it and do the work with git, GitHub, Composer and npm. Needs no package of Kasmin: it runs from the
 * checkout of main, never from the code that is being updated. docs/development/dependency-automation.md.
 */

declare(strict_types=1);

use KasminCi\Dependencies\Advisories;
use KasminCi\Dependencies\Archive;
use KasminCi\Dependencies\Baseline;
use KasminCi\Dependencies\Clearance;
use KasminCi\Dependencies\Guard;
use KasminCi\Dependencies\Installation;
use KasminCi\Dependencies\Json;
use KasminCi\Dependencies\Locks;
use KasminCi\Dependencies\Logs;
use KasminCi\Dependencies\Outcome;
use KasminCi\Dependencies\PackageFiles;
use KasminCi\Dependencies\PullRequests;
use KasminCi\Dependencies\ReleaseNotes;
use KasminCi\Dependencies\Report;
use KasminCi\Dependencies\Secrets;
use KasminCi\Dependencies\SourceReview;
use KasminCi\Dependencies\Verdict;

require_once __DIR__.'/load.php';

/** @var list<string> $argv */
$command = $argv[1] ?? '';
$arg = fn (int $i): string => $argv[$i + 1] ?? throw new InvalidArgumentException("{$command}: argument {$i} is missing.");

try {
    echo match ($command) {
        // choose <pulls.json> <target> <owner/repo>: which pull requests are really from Dependabot
        'choose' => Json::encode(PullRequests::choose(rows($arg(1)), $arg(2), $arg(3))),
        // sort <pulls.json> <owner/repo>: which of the open pull requests to ask GitHub about
        'sort' => Json::encode(PullRequests::sort(rows($arg(1)), $arg(2))),
        // names <composer|npm> <manifest> <old lock> <new lock>: the packages a pull request updates
        'names' => Json::encode(PullRequests::packages($arg(1), Json::file($arg(2)), Json::file($arg(3)), Json::file($arg(4)))),
        // newer <composer|npm> <lock> <other lock>: packages the other lock file has in a newer version (main → develop)
        'newer' => lines(array_unique(array_column(array_filter(
            Locks::changes($arg(1), Json::file($arg(2)), Json::file($arg(3))),
            fn (array $c): bool => $c['from'] !== '' && version_compare($c['to'], $c['from'], '>') && PullRequests::isName($c['name']),
        ), 'name'))),
        // policy <composer.json> <period> [exempt package …]: the waiting time of new versions, in a copy of composer.json
        'policy' => cooldownPolicy(Json::file($arg(1)), $arg(2), array_slice($argv, 4)),
        // advisories <composer audit> <npm audit>: both answers as one list; stops when one is no answer of an audit
        'advisories' => advisories(Json::file($arg(1)), Json::file($arg(2))),
        // packages <advisories.json> <composer|npm>: their packages
        'packages' => lines(array_unique(array_filter(
            array_column(array_filter(rows($arg(1)), fn (array $a): bool => Json::string($a, 'manager') === $arg(2)), 'package'),
            fn (mixed $name): bool => is_string($name) && PullRequests::isName($name),
        ))),
        // urgent <advisories.json> <composer|npm>: "yes" when one of them is high or critical
        'urgent' => Advisories::urgent(array_values(array_filter(array_map(advisory(...), rows($arg(1))), fn (array $a): bool => $a['manager'] === $arg(2)))) ? "yes\n" : "no\n",
        // closed <before.json> <after.json>
        'closed' => Json::encode(Advisories::closed(array_map(advisory(...), rows($arg(1))), array_map(advisory(...), rows($arg(2))))),
        // outcome <before.json> <after.json> <changed: true|false>: may the candidate be tested?
        'outcome' => Json::encode(Outcome::decide(array_map(advisory(...), rows($arg(1))), array_map(advisory(...), rows($arg(2))), $arg(3) === 'true', time())),
        // updates <folder with the old lock files> <folder with the new ones>: the list for people
        'updates' => Json::encode([...Locks::changes('composer', Json::file($arg(1).'/composer.lock'), Json::file($arg(2).'/composer.lock')), ...Locks::changes('npm', Json::file($arg(1).'/package-lock.json'), Json::file($arg(2).'/package-lock.json'))]),
        // changes <folder with the old lock files> <folder with the new ones> [folder whose packages need no review any more]: what has to be
        // read; both folders have the answers of plan.sh
        'changes' => changes($arg(1), $arg(2), $argv[4] ?? null),
        // release <tree> <date> <old lock folder> <closed.json>: writes VERSION and CHANGELOG.md, prints the version
        'release' => release($arg(1), $arg(2), $arg(3), array_map(advisory(...), rows($arg(4)))),
        'next' => ReleaseNotes::next($arg(1))."\n",
        // resolve-changelog <CHANGELOG.md>: both sides of the conflicts of a merge
        'resolve-changelog' => write($arg(1), ReleaseNotes::resolve(read($arg(1)))),
        // guard <kind> <patch of git> [file with further allowed paths]: prints the problems, exit code 1
        'guard' => guard($arg(1), $arg(2), $argv[4] ?? null),
        // allowed: the folders a repair may change
        'allowed' => lines(Guard::ALLOWED),
        // secrets <file …>: exit code 1 when one contains an access key, also in disguise (its content is not shown). KNOWN_SECRETS: the real
        // values of the job, one per line – a part of them is found as well
        'secrets' => secrets(array_slice($argv, 2)),
        // baseline <old> <new> [<file to write>]: exit code 1 when the new baseline is not the one that may follow from the old
        'baseline' => baseline($arg(1), $arg(2), $argv[4] ?? null),
        // unpack <composer|npm> <archive> <folder> [commit]: only when there is no doubt what is in it; prints the files and their checksums, or
        // the reason and exit code 1
        'unpack' => unpackArchive($arg(1), $arg(2), $arg(3), $argv[5] ?? ''),
        // broken <facts.json> <reason>: the package could not be read for sure
        'broken' => broken($arg(1), $arg(2)),
        // compare <folder of installed.sh> <folder with the prepared packages> <folder with the lock files>: is that installed what the review was
        // shown? Notes it with the packages, prints what concerns none of them
        'compare' => compare($arg(1), $arg(2), $arg(3)),
        // prepare <folder with old, new and show> <role>: the facts about one unpacked package, and in show/ what has to be read
        'prepare' => Json::encode(PackageFiles::prepare($arg(1), $arg(1).'/show', $arg(2))),
        // review-input <folder with the prepared packages> <own.patch> <folder> [file with further reasons to stop]: the texts for the sessions;
        // prints {sessions, stop, look, unread, code}
        'review-input' => reviewInput($arg(1), read($arg(2)), $arg(3), isset($argv[5]) ? array_values(array_filter(explode("\n", read($argv[5])), fn (string $l): bool => $l !== '')) : []),
        'schema' => Verdict::SCHEMA,
        // decide <input.json> <ai: true|false> <numbers of the first tests> <numbers of the last tests>; verdicts in VERDICT_1 …
        'decide' => Json::encode(Clearance::decide(Json::file($arg(1)), $arg(2) === 'true', verdicts(), $arg(3), $arg(4))),
        // counts <log>: tests, assertions and skipped tests of a run of PHPUnit
        'counts' => Clearance::counts(read($arg(1))),
        'excerpt' => Logs::excerpt(read($arg(1))),
        // report <folder with result-*.json> <needs as JSON> <failed jobs with a reason, by blanks> <publish: true|false> <address of the run> <folder to write>
        'report' => writeReport($arg(1), Json::decode($arg(2)), array_values(array_filter(explode(' ', $arg(3)), fn (string $j): bool => $j !== '')), $arg(4) === 'true', $arg(5), $arg(6)),
        // body <result.json>: the text of the pull request
        'body' => Report::details(Json::file($arg(1))),
        'mark' => Report::mark(read($arg(1)))."\n",
        default => throw new InvalidArgumentException("Unknown command {$command}."),
    };
} catch (Throwable $e) {
    fwrite(STDERR, "{$command}: {$e->getMessage()}\n");
    exit(2);
}

function read(string $file): string
{
    $text = @file_get_contents($file);

    return $text === false ? throw new RuntimeException("{$file} cannot be read.") : $text;
}

function write(string $file, string $text): string
{
    if (file_put_contents($file, $text) === false) {
        throw new RuntimeException("{$file} cannot be written.");
    }

    return '';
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

/** @return list<array<array-key, mixed>> */
function rows(string $file): array
{
    return Json::rows(['rows' => Json::file($file)], 'rows');
}

/** @param list<string> $problems */
function refuse(array $problems): string
{
    if ($problems !== []) {
        fwrite(STDOUT, lines($problems));
        exit(1);
    }

    return '';
}

/**
 * @param  array<array-key, mixed>  $manifest
 * @param  list<string>  $exempt
 */
function cooldownPolicy(array $manifest, string $period, array $exempt): string
{
    $config = Json::array($manifest, 'config');
    $config['policy'] = [
        'advisories' => ['block' => false],
        'cooldown' => ['period' => $period, 'ignore' => (object) array_fill_keys($exempt, 'closes an advisory or is released already')],
    ];
    $manifest['config'] = $config;

    return Json::encode($manifest);
}

/**
 * @param  array<array-key, mixed>  $composer
 * @param  array<array-key, mixed>  $npm
 */
function advisories(array $composer, array $npm): string
{
    if (! array_key_exists('advisories', $composer) || ! array_key_exists('auditReportVersion', $npm)) {
        throw new RuntimeException('An audit gave no result.');
    }

    return Json::encode([...Advisories::composer($composer), ...Advisories::npm($npm)]);
}

/**
 * @param  array<array-key, mixed>  $row
 * @return array{manager: string, package: string, id: string, severity: string, title: string, reported: string}
 */
function advisory(array $row): array
{
    return ['manager' => Json::string($row, 'manager'), 'package' => Json::string($row, 'package'), 'id' => Json::string($row, 'id'), 'severity' => Json::string($row, 'severity'), 'title' => Json::string($row, 'title'), 'reported' => Json::string($row, 'reported')];
}

function changes(string $old, string $new, ?string $released): string
{
    $changes = [];
    $plan = Installation::plan(Installation::side("{$old}/plan"), Installation::side("{$new}/plan"), Json::file("{$old}/composer.lock"), Json::file("{$new}/composer.lock"));
    foreach (['composer' => 'composer.lock', 'npm' => 'package-lock.json'] as $manager => $file) {
        $after = Json::file("{$new}/{$file}");
        // What a release has in exactly the same form was reviewed for it.
        $open = $released === null ? null : array_map(fn (array $c): string => "{$c['name']} {$c['new_url']}", Locks::changes($manager, Json::file("{$released}/{$file}"), $after));
        foreach (Locks::changes($manager, Json::file("{$old}/{$file}"), $after, $plan) as $change) {
            if ($open === null || in_array("{$change['name']} {$change['new_url']}", $open, true)) {
                $changes[] = $change;
            }
        }
    }

    return Json::encode($changes);
}

/** @param list<array{manager: string, package: string, id: string, severity: string, title: string, reported: string}> $closed */
function release(string $tree, string $date, string $old, array $closed): string
{
    $version = ReleaseNotes::next(read("{$tree}/VERSION"));
    $manifest = Json::file("{$tree}/package.json");
    $named = Json::array($manifest, 'dependencies') + Json::array($manifest, 'devDependencies') + Json::array($manifest, 'optionalDependencies');
    $changes = [
        ...Locks::changes('composer', Json::file("{$old}/composer.lock"), Json::file("{$tree}/composer.lock")),
        // Of the many JavaScript packages only those package.json names: none of them is part of an installation.
        ...array_values(array_filter(Locks::changes('npm', Json::file("{$old}/package-lock.json"), Json::file("{$tree}/package-lock.json")), fn (array $c): bool => isset($named[$c['name']]))),
    ];
    write("{$tree}/CHANGELOG.md", ReleaseNotes::release(read("{$tree}/CHANGELOG.md"), $version, $date, $changes, $closed));
    write("{$tree}/VERSION", "{$version}\n");

    return "{$version}\n";
}

function guard(string $kind, string $patch, ?string $also): string
{
    if (! in_array($kind, ['candidate', 'mechanical', 'claude', 'repair', 'release'], true)) {
        throw new InvalidArgumentException("Unknown kind {$kind}.");
    }

    return refuse(Guard::check(read($patch), $kind, $also === null ? [] : array_values(array_filter(explode("\n", read($also)), fn (string $l): bool => $l !== ''))));
}

/** @param list<string> $files */
function secrets(array $files): string
{
    $known = explode("\n", (string) getenv('KNOWN_SECRETS'));
    $found = [];
    foreach ($files as $file) {
        $what = Secrets::find(read($file), $known);
        if ($what !== null) {
            $found[] = basename($file).": {$what}";
        }
    }

    return refuse($found);
}

function baseline(string $old, string $new, ?string $file): string
{
    try {
        $result = Baseline::follow(read($old), read($new));
    } catch (RuntimeException $e) {
        return refuse([$e->getMessage()]);
    }
    if ($file !== null) {
        write($file, $result['baseline']);
    } elseif ($result['baseline'] !== read($new)) {
        return refuse(['the baseline of PHPStan would hide new errors']);
    }

    return "accepted, {$result['refused']} errors stay\n";
}

function unpackArchive(string $kind, string $file, string $to, string $commit): string
{
    try {
        return Json::encode(Archive::unpack($kind, $file, $to, $commit));
    } catch (RuntimeException $e) {
        return refuse([$e->getMessage()]);
    }
}

function broken(string $file, string $reason): string
{
    $facts = is_file($file) ? (array) json_decode(read($file), true) : [];
    $empty = ['files' => [], 'notes' => [], 'unread' => [], 'stop' => [], 'broken' => []];
    $facts = count(array_intersect_key($facts, $empty)) === count($empty) ? $facts : $empty;

    return write($file, Json::encode(['broken' => [...Json::strings($facts, 'broken'), $reason]] + $facts));
}

function compare(string $root, string $folder, string $locks): string
{
    $seen = $dirs = [];
    foreach (files("{$folder}/*/change.json") as $file) {
        $dirs[] = $dir = dirname($file);
        $list = null;
        if (is_file("{$dir}/files.json")) {
            $list = array_map(fn (mixed $hash): string => is_string($hash) ? $hash : '', Json::file("{$dir}/files.json"));
            $list = array_combine(array_map(strval(...), array_keys($list)), $list);
        }
        $seen[] = ['change' => changeOf(Json::file($file)), 'files' => $list];
    }
    $result = Installation::compare($root, $seen, Installation::side("{$locks}/plan"), Json::file("{$locks}/composer.lock"), Json::file("{$locks}/package-lock.json"));
    foreach ($result['broken'] as $number => $reasons) {
        foreach ($reasons as $reason) {
            broken("{$dirs[$number]}/facts.json", $reason);
        }
    }

    return lines($result['stop']);
}

/**
 * @param  array<array-key, mixed>  $change
 * @return array{manager: string, name: string, from: string, to: string, old_url: string, new_url: string, old_integrity: string, new_integrity: string, role: string, code: string, stop: list<string>, look: list<string>, repository: string, tag: string, commit: string, paths: list<string>, platform: bool}
 */
function changeOf(array $change): array
{
    return [
        'manager' => Json::string($change, 'manager'), 'name' => Json::string($change, 'name'), 'from' => Json::string($change, 'from'), 'to' => Json::string($change, 'to'),
        'old_url' => '', 'new_url' => '', 'old_integrity' => '', 'new_integrity' => '', 'role' => Json::first(Json::string($change, 'role'), 'installed'), 'code' => Json::string($change, 'code'),
        'stop' => Json::strings($change, 'stop'), 'look' => Json::strings($change, 'look'), 'repository' => '', 'tag' => '', 'commit' => '', 'paths' => Json::strings($change, 'paths'), 'platform' => false,
    ];
}

/** @param list<string> $stop */
function reviewInput(string $folder, string $own, string $out, array $stop): string
{
    $packages = [];
    foreach (files("{$folder}/*/change.json") as $file) {
        $dir = dirname($file);
        // One package that cannot be read is a reason of its own, and no reason to say nothing about the others.
        try {
            $facts = Json::file("{$dir}/facts.json");
            $diff = read("{$dir}/diff");
        } catch (RuntimeException|JsonException) {
            [$facts, $diff] = [['broken' => ['it could not be prepared for the review']], ''];
        }
        $packages[] = [
            'change' => changeOf(Json::file($file)),
            'facts' => [
                'files' => array_map(fn (array $f): array => ['id' => Json::string($f, 'id'), 'path' => Json::string($f, 'path'), 'look' => Json::strings($f, 'look')], Json::rows($facts, 'files')),
                'notes' => Json::strings($facts, 'notes'), 'unread' => Json::strings($facts, 'unread'), 'stop' => Json::strings($facts, 'stop'), 'broken' => Json::strings($facts, 'broken'),
            ],
            'diff' => $diff,
        ];
    }
    $review = SourceReview::build($packages, $own);
    foreach ($review['sessions'] as $i => $texts) {
        mkdir($session = "{$out}/session-".($i + 1), 0755, true);
        foreach ($texts as $name => $text) {
            write("{$session}/{$name}", $text);
        }
    }
    $review['sessions'] = array_map(array_keys(...), $review['sessions']);
    $review['stop'] = [...$review['stop'], ...$stop];

    return Json::encode($review);
}

/** @return list<string> */
function verdicts(): array
{
    $verdicts = [];
    for ($i = 1; $i <= SourceReview::SESSIONS; $i++) {
        $verdicts[] = (string) getenv("VERDICT_{$i}");
    }

    return $verdicts;
}

/**
 * @param  array<array-key, mixed>  $needs
 * @param  list<string>  $explained
 */
function writeReport(string $folder, array $needs, array $explained, bool $publish, string $run, string $out): string
{
    $jobs = [];
    foreach ($needs as $name => $job) {
        $jobs[(string) $name] = is_array($job) ? Json::string($job, 'result') : '';
    }
    $report = Report::compose(array_map(Json::file(...), files("{$folder}/result-*.json")), $jobs, $explained, $publish, $run);
    foreach ($report as $name => $text) {
        write("{$out}/{$name}.md", $text);
    }

    return $report['summary'];
}

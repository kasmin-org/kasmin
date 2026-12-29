<?php

/*
 * The decisions of the nightly dependency updates (.github/workflows/dependency-updates.yml), one command per question. The shell
 * scripts next to this file call it and do the work with git, GitHub, Composer and npm. Needs no package of Kasmin: it runs from the
 * checkout of main, never from the code that is being updated. docs/development/dependency-automation.md.
 */

declare(strict_types=1);

use KasminCi\Dependencies\Advisories;
use KasminCi\Dependencies\Answer;
use KasminCi\Dependencies\Baseline;
use KasminCi\Dependencies\Clearance;
use KasminCi\Dependencies\Guard;
use KasminCi\Dependencies\Json;
use KasminCi\Dependencies\Locks;
use KasminCi\Dependencies\Logs;
use KasminCi\Dependencies\Outcome;
use KasminCi\Dependencies\PullRequests;
use KasminCi\Dependencies\ReleaseNotes;
use KasminCi\Dependencies\Report;
use KasminCi\Dependencies\Review;
use KasminCi\Dependencies\Secrets;
use KasminCi\Dependencies\Text;
use KasminCi\Dependencies\Trees;

require_once __DIR__.'/load.php';

// A warning means that something is not as it should be – a file that cannot be written, a link that cannot be made. Nothing goes on after one.
set_error_handler(fn (int $level, string $message, string $file, int $line): bool => (error_reporting() & $level) !== 0 && throw new ErrorException($message, 0, $level, $file, $line));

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
            Locks::updates($arg(1), Json::file($arg(2)), Json::file($arg(3))),
            fn (array $c): bool => $c['from'] !== '' && version_compare($c['to'], $c['from'], '>') && PullRequests::isName($c['name']),
        ), 'name'))),
        // back <composer|npm> <old lock> <new lock>: packages with an older version than before
        'back' => lines(array_unique(array_column(array_filter(
            Locks::updates($arg(1), Json::file($arg(2)), Json::file($arg(3))),
            fn (array $c): bool => $c['from'] !== '' && version_compare($c['to'], $c['from'], '<') && PullRequests::isName($c['name']),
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
        'updates' => Json::encode([...Locks::updates('composer', Json::file($arg(1).'/composer.lock'), Json::file($arg(2).'/composer.lock')), ...Locks::updates('npm', Json::file($arg(1).'/package-lock.json'), Json::file($arg(2).'/package-lock.json'))]),
        // origins <folder with the old lock files> <folder with the new ones>: {stop, tags}, where the archives of new versions come from
        'origins' => Json::encode(array_merge_recursive(
            Locks::origins('composer', Json::file($arg(1).'/composer.lock'), Json::file($arg(2).'/composer.lock')),
            Locks::origins('npm', Json::file($arg(1).'/package-lock.json'), Json::file($arg(2).'/package-lock.json')),
        )),
        // compare <folder with trees> <out> [known]: the trees old/release, new/release, old/tools, new/tools (and known/release, known/tools); writes
        // what has to be shown to <out>/release and <out>/tools
        'compare' => compareTrees($arg(1), $arg(2), ($argv[4] ?? '') === 'known'),
        // room: how much text the sessions can read when a repair comes as well
        'room' => (string) Review::ROOM,
        // sessions <out of compare>: <out>/input, <out>/input.json and <out>/leave.json
        'sessions' => sessions($arg(1)),
        // unread <unread.json> <leave.json> <old lock folder> <new lock folder>: writes down what develop takes over unread
        'unread' => unread($arg(1), $arg(2), $arg(3), $arg(4)),
        // still-unread <[before, main, develop]>: unread.json of develop without what was read for a release of main
        'still-unread' => stillUnread(Json::file($arg(1))),
        // release <tree> <date> <old lock folder> <closed.json>: writes VERSION and CHANGELOG.md, prints the version
        'release' => release($arg(1), $arg(2), $arg(3), array_map(advisory(...), rows($arg(4)))),
        'next' => ReleaseNotes::next($arg(1))."\n",
        // resolve-changelog <CHANGELOG.md>: both sides of the conflicts of a merge
        'resolve-changelog' => write($arg(1), ReleaseNotes::resolve(read($arg(1)))),
        // guard <kind> <patch of git> <folder with both versions of the files, in before/ and after/> [file with further allowed paths]: prints the
        // problems, exit code 1
        'guard' => guard($arg(1), $arg(2), $arg(3), $argv[5] ?? null),
        // paths <patch of git>: the PHP files in it, to fetch both versions
        'paths' => lines(array_values(array_filter(array_column(Guard::files(read($arg(1))), 'path'), fn (string $p): bool => str_ends_with($p, '.php')))),
        // allowed: the folders a repair may change
        'allowed' => lines(Guard::ALLOWED),
        // secrets <file …>: exit code 1 when one contains an access key, also in disguise (its content is not shown). KNOWN_SECRETS: the real
        // values of the job, one per line – a part of them is found as well
        'secrets' => secrets(array_slice($argv, 2)),
        // nullsafe <PHPStan's answer as JSON>: "?->" becomes "->" where PHPStan says that the value is never null
        'nullsafe' => nullsafe(Json::file($arg(1))),
        // baseline <old> <new> [<file to write>]: exit code 1 when the new baseline is not the one that may follow from the old
        'baseline' => baseline($arg(1), $arg(2), $argv[4] ?? null),
        'schema' => Answer::SCHEMA[$arg(1)] ?? throw new InvalidArgumentException('Unknown form.'),
        // answer <review|repair> <file of the CLI>: the answer in one line, or a word
        'answer' => Answer::read($arg(1), (string) @file_get_contents($arg(2))),
        // repaired: what the repair in ANSWER says: {state, reason}
        'repaired' => Json::encode(Answer::repair((string) getenv('ANSWER'))),
        // closed: the words that close a file within the open folders
        'closed-words' => Guard::closedWords()."\n",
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

function compareTrees(string $trees, string $out, bool $known): string
{
    $read = fn (string $side, string $kind): array => Trees::read("{$trees}/{$side}/{$kind}");
    $old = $read('old', 'release');
    $new = $read('new', 'release');
    if ($new === [] || $old === []) {
        throw new RuntimeException('an installation is empty');
    }
    $release = Trees::differences($old, $new, $known ? $read('known', 'release') : null);
    $oldTools = $read('old', 'tools');
    $newTools = $read('new', 'tools');
    // The installation with the tools has the packages of the release as well: they are shown once.
    $tools = array_values(array_filter(
        Trees::differences($oldTools, $newTools, $known ? $read('known', 'tools') : null),
        fn (array $d): bool => $d['new'] !== '' ? $d['new'] !== ($new[$d['path']] ?? '') : ! isset($old[$d['path']]),
    ));
    foreach (['release' => [$release, $old], 'tools' => [$tools, $oldTools]] as $kind => [$differences, $tree]) {
        foreach (["{$out}/{$kind}/old", "{$out}/{$kind}/new"] as $folder) {
            mkdir($folder, 0755, true);
        }
        Review::write("{$out}/{$kind}.json", Json::encode(Review::prepare($differences, "{$trees}/old/{$kind}", "{$trees}/new/{$kind}", $tree, "{$out}/{$kind}", $kind === 'release')));
    }

    return 'Differences: '.count($release).' files of a release, '.count($tools)." files of tools\n";
}

function sessions(string $out): string
{
    $prepared = function (string $kind) use ($out): array {
        $data = Json::file("{$out}/{$kind}.json");
        $files = [];
        foreach (Json::rows($data, 'files') as $n => $file) {
            $files[$n] = ['path' => Json::string($file, 'path'), 'heading' => Json::string($file, 'heading')];
        }

        return ['files' => $files, 'stop' => Json::strings($data, 'stop'), 'wait' => Json::strings($data, 'wait'), 'unread' => Json::strings($data, 'unread')];
    };
    $reasons = fn (string $file): array => array_values(array_filter(explode("\n", read("{$out}/{$file}")), fn (string $l): bool => $l !== ''));
    $release = $prepared('release');
    $release['stop'] = [...$reasons('stops'), ...$release['stop']];
    Review::whole($release, $out);
    Review::write("{$out}/leave.json", Json::encode(Review::leave($release, $out)));
    $recorded = array_filter(array_map(fn (mixed $entry): string => Json::string((array) $entry, 'open'), Json::file("{$out}/recorded.json")), fn (string $open): bool => $open !== '');
    $input = Review::sessions($release, $prepared('tools'), $out, $reasons('waits'), array_combine(array_map(strval(...), array_keys($recorded)), $recorded), getenv('SHOW_ANYWAY') === '1', is_file("{$out}/updates.txt") ? "The updates it belongs to:\n".Text::show(read("{$out}/updates.txt"))."\n" : '');
    Review::write("{$out}/input.json", Json::encode(['repaired' => filesize("{$out}/own.patch") > 0] + $input));

    return lines([
        'Sessions: '.count($input['sessions']).', stop: '.count($input['stop']).', for a person: '.count($input['wait']).', not read: '.count($input['unread']),
        ...array_slice([...$input['stop'], ...$input['wait']], 0, 20),
    ]);
}

/** unread.json after one more night: what stays unread tonight, and what stayed so before and nobody has read since. */
function unread(string $file, string $leave, string $old, string $new): string
{
    $entries = is_file($file) ? Json::file($file) : [];
    $versions = function (string $dir): array {
        $versions = [];
        foreach (Locks::packages('composer', Json::file("{$dir}/composer.lock")) as $name => $package) {
            $versions["vendor/{$name}"] = $package['version'];
        }

        return $versions + array_map(fn (array $package): string => $package['version'], Locks::packages('npm', Json::file("{$dir}/package-lock.json")));
    };
    [$before, $now, $tonight] = [$versions($old), $versions($new), Json::file($leave)];
    foreach (array_keys($entries + $tonight) as $package) {
        $package = (string) $package;
        if (! isset($now[$package])) {
            unset($entries[$package]);

            continue;
        }
        $entry = Json::array($entries, $package);
        $entries[$package] = [
            'from' => Json::first(Json::string($entry, 'from'), $before[$package] ?? '', 'new'), 'to' => $now[$package],
            'why' => Json::first(Json::string($tonight, $package, 'why'), Json::string($entry, 'why')), 'open' => Json::string($tonight, $package, 'open'),
        ];
    }
    ksort($entries);

    return write($file, $entries === [] ? "{}\n" : Json::encode($entries));
}

/** @param array<array-key, mixed> $sides unread.json before the two branches parted, on main and on develop */
function stillUnread(array $sides): string
{
    [$before, $main, $develop] = [Json::array($sides, 0), Json::array($sides, 1), Json::array($sides, 2)];
    // Taken out on main, and the same version still: it was read. Another version has come to develop since: it stays.
    $entries = array_filter($develop, fn (string $package): bool => isset($main[$package]) || ! isset($before[$package]) || Json::string($before, $package, 'to') !== Json::string($develop, $package, 'to'), ARRAY_FILTER_USE_KEY);

    return $entries === [] ? "{}\n" : Json::encode($entries);
}

/** @param list<array{manager: string, package: string, id: string, severity: string, title: string, reported: string}> $closed */
function release(string $tree, string $date, string $old, array $closed): string
{
    $version = ReleaseNotes::next(read("{$tree}/VERSION"));
    $manifest = Json::file("{$tree}/package.json");
    $named = Json::array($manifest, 'dependencies') + Json::array($manifest, 'devDependencies') + Json::array($manifest, 'optionalDependencies');
    $changes = [
        ...Locks::updates('composer', Json::file("{$old}/composer.lock"), Json::file("{$tree}/composer.lock")),
        // Of the many JavaScript packages only those package.json names: none of them is part of an installation.
        ...array_values(array_filter(Locks::updates('npm', Json::file("{$old}/package-lock.json"), Json::file("{$tree}/package-lock.json")), fn (array $c): bool => isset($named[$c['name']]))),
    ];
    write("{$tree}/CHANGELOG.md", ReleaseNotes::release(read("{$tree}/CHANGELOG.md"), $version, $date, $changes, $closed));
    write("{$tree}/VERSION", "{$version}\n");

    return "{$version}\n";
}

function guard(string $kind, string $patch, string $versions, ?string $also): string
{
    if (! in_array($kind, ['candidate', 'mechanical', 'claude'], true)) {
        throw new InvalidArgumentException("Unknown kind {$kind}.");
    }

    return refuse(Guard::check(read($patch), $kind, $also === null ? [] : array_values(array_filter(explode("\n", read($also)), fn (string $l): bool => $l !== '')), fn (string $path): array => is_file("{$versions}/before/{$path}") && is_file("{$versions}/after/{$path}") ? [read("{$versions}/before/{$path}"), read("{$versions}/after/{$path}")] : ['', '<?php new;']));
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

/** @param array<array-key, mixed> $answer */
function nullsafe(array $answer): string
{
    $changed = 0;
    foreach (Json::array($answer, 'files') as $file => $found) {
        $lines = array_count_values(array_map(fn (array $m): int => (int) Json::string($m, 'line'), array_filter(Json::rows((array) $found, 'messages'), fn (array $m): bool => Json::string($m, 'identifier') === 'nullsafe.neverNull')));
        $tokens = $lines === [] ? [] : token_get_all(read((string) $file));
        $at = [];
        foreach ($tokens as $i => $token) {
            if (is_array($token) && $token[0] === T_NULLSAFE_OBJECT_OPERATOR) {
                $at[$token[2]][] = $i;
            }
        }
        // Only where it says so about every "?->" of the line: it does not say which one it means.
        foreach ($at as $line => $places) {
            if (count($places) === ($lines[$line] ?? 0)) {
                foreach ($places as $i) {
                    $tokens[$i] = '->';
                    $changed++;
                }
            }
        }
        if ($tokens !== []) {
            write((string) $file, implode('', array_map(fn (array|string $token): string => is_array($token) ? $token[1] : $token, $tokens)));
        }
    }

    return "{$changed} times ?-> became ->\n";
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

/** @return list<string> */
function verdicts(): array
{
    $verdicts = [];
    for ($i = 1; $i <= Review::SESSIONS; $i++) {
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

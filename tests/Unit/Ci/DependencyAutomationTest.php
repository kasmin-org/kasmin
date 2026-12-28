<?php

namespace Tests\Unit\Ci;

use KasminCi\Dependencies\Advisories;
use KasminCi\Dependencies\Baseline;
use KasminCi\Dependencies\Guard;
use KasminCi\Dependencies\Locks;
use KasminCi\Dependencies\Logs;
use KasminCi\Dependencies\PullRequests;
use KasminCi\Dependencies\ReleaseNotes;
use KasminCi\Dependencies\Report;
use KasminCi\Dependencies\SourceReview;
use KasminCi\Dependencies\Verdict;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

foreach (['Json', 'Locks', 'PullRequests', 'Advisories', 'ReleaseNotes', 'Guard', 'Baseline', 'SourceReview', 'Verdict', 'Report', 'Logs'] as $class) {
    require_once dirname(__DIR__, 2)."/ci/dependencies/{$class}.php";
}

/** The decisions of the nightly dependency updates (tests/ci/dependencies): what they take over, let through and stop. */
class DependencyAutomationTest extends TestCase
{
    public function test_only_pull_requests_of_dependabot_that_change_versions_are_taken_over(): void
    {
        $pull = fn (int $number, array $change = []): array => array_replace_recursive([
            'number' => $number, 'title' => "Bump it #{$number} @somebody <b>", 'user' => ['login' => 'dependabot[bot]', 'type' => 'Bot'],
            'base' => ['ref' => 'main'], 'head' => ['repo' => ['full_name' => 'kasmin-org/kasmin']], 'files' => ['composer.lock'],
        ], $change);
        $choice = PullRequests::choose([
            $pull(1),
            $pull(2, ['user' => ['login' => 'dependabot']]),
            $pull(3, ['user' => ['type' => 'User']]),
            $pull(4, ['base' => ['ref' => 'develop']]),
            $pull(5, ['head' => ['repo' => ['full_name' => 'stranger/kasmin']]]),
            $pull(6, ['files' => ['composer.lock', '.github/workflows/ci.yml']]),
            $pull(7, ['files' => ['package.json', 'package-lock.json']]),
        ], 'main', 'kasmin-org/kasmin');
        $this->assertSame([1, 7], $choice['take']);
        $this->assertSame([['number' => 6, 'title' => 'Bump it 6 somebody b', 'reason' => 'changes .github/workflows/ci.yml']], $choice['left']);
    }

    public function test_the_names_of_the_packages_come_from_the_lock_files_and_can_be_no_options(): void
    {
        $lock = fn (array $versions): array => ['packages' => array_map(fn (int|string $n): array => ['name' => $n, 'version' => $versions[$n], 'dist' => ['url' => "https://x/{$n}".json_encode($versions[$n])]], array_keys($versions))];
        $found = PullRequests::packages('composer', ['require' => ['a/direct' => '^1', 'a/big' => '^1']],
            $lock(['a/direct' => 'v1.0.0', 'a/big' => '1.0', 'b/deep' => '1.0', '--evil' => '1', 'a/same' => '1']),
            $lock(['a/direct' => 'v1.1.0', 'a/big' => '2.0', 'b/deep' => '3.0', '--evil' => '2', 'a/same' => '1', 'a/new' => '1']));
        $this->assertSame(['names' => ['a/direct', 'a/big', 'b/deep'], 'major' => ['a/big']], $found);
        foreach (['a/b', '@vite/x', 'vite', 'laravel/framework'] as $name) {
            $this->assertTrue(PullRequests::isName($name), $name);
        }
        foreach (['--with', '-x', 'a b', "a/b\n", 'a/b;c', '../x', ''] as $name) {
            $this->assertFalse(PullRequests::isName($name), $name);
        }
        $this->assertTrue(Locks::major('0.4.1', '0.5.0'));
        $this->assertFalse(Locks::major('v1.4', '1.9.2'));
    }

    public function test_a_new_archive_under_an_old_version_is_a_change(): void
    {
        $lock = fn (string $url): array => ['packages' => [['name' => 'a/b', 'version' => '1.0', 'dist' => ['url' => $url]]]];
        $this->assertSame([], Locks::changes('composer', $lock('https://x/1'), $lock('https://x/1')));
        $this->assertCount(1, Locks::changes('composer', $lock('https://x/1'), $lock('https://x/2')));
        $npm = fn (string $v): array => ['packages' => ['' => ['name' => 'app'], 'node_modules/a' => ['version' => $v, 'resolved' => "https://r/{$v}"], 'node_modules/b/node_modules/a' => ['version' => $v, 'resolved' => "https://r/{$v}", 'os' => ['linux']]]];
        $changes = Locks::changes('npm', $npm('1'), $npm('2'));
        $this->assertSame(['a'], array_column($changes, 'name'));
    }

    public function test_the_audits_become_one_list_and_malware_is_critical(): void
    {
        $composer = Advisories::composer([
            'advisories' => ['twig/twig' => [['packageName' => 'twig/twig', 'cve' => 'CVE-1', 'severity' => 'high', 'title' => 'x']], 'a/b' => ['3' => ['advisoryId' => 'PKSA-1', 'link' => 'https://github.com/x/GHSA-aaaa-bbbb-cccc', 'severity' => 'low']]],
            'filter' => ['bad/one' => [['packageName' => 'bad/one', 'reason' => 'malware']]],
        ]);
        $this->assertSame(['CVE-1', 'GHSA-aaaa-bbbb-cccc', 'malware'], array_column($composer, 'id'));
        $this->assertSame(['high', 'low', 'critical'], array_column($composer, 'severity'));
        $npm = Advisories::npm(['vulnerabilities' => ['vite' => ['via' => ['esbuild', ['name' => 'vite', 'severity' => 'moderate', 'url' => 'https://github.com/advisories/GHSA-1', 'title' => 'y']]]]]);
        $this->assertSame([['manager' => 'npm', 'package' => 'vite', 'id' => 'GHSA-1', 'severity' => 'medium', 'title' => 'y']], $npm);
        $this->assertTrue(Advisories::urgent($composer));
        $this->assertFalse(Advisories::urgent($npm));
        $this->assertSame([$composer[0]], Advisories::closed($composer, array_slice($composer, 1)));
    }

    public function test_only_the_next_patch_version_exists(): void
    {
        $this->assertSame('0.65.10', ReleaseNotes::next("0.65.9\n"));
        foreach (['0.66', '1.0.0-rc.1', '0.66.0-dev', 'x'] as $version) {
            try {
                ReleaseNotes::next($version);
                $this->fail($version);
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_changelog_of_a_release(): void
    {
        $old = "# Changelog\n\n## [Unreleased]\n\n### Fixed\n\n- A thing.\n\n## [0.1.0] - 2026-01-01\n\n- Old.\n\n[Unreleased]: https://github.com/o/r/compare/v0.1.0...develop\n[0.1.0]: https://github.com/o/r/releases/tag/v0.1.0\n";
        $change = fn (string $manager, string $name, string $to): array => ['manager' => $manager, 'name' => $name, 'from' => '1', 'to' => $to, 'old_url' => '', 'new_url' => '', 'dev' => false, 'platform' => false];
        $new = ReleaseNotes::release($old, '0.1.1', '2026-02-02', [
            $change('composer', 'filament/a', '5.1'), $change('composer', 'filament/b', '5.1'), $change('composer', 'filament/c', '5.1'), $change('composer', 'twig/twig', '3.2'), $change('npm', 'vite', '8.1'),
        ], [['manager' => 'composer', 'package' => 'twig/twig', 'id' => 'CVE-1', 'severity' => 'high', 'title' => 'CVE-1: Bypass']]);
        $this->assertStringContainsString("## [Unreleased]\n\n## [0.1.1] - 2026-02-02\n\n### Fixed\n\n- A thing.\n\n### Security\n\n- Dependency updates that close a published advisory:\n  - twig/twig: Bypass (CVE-1, high)\n\n### Changed\n\n- Composer: filament/\\* 5.1, twig/twig 3.2.\n- For the build and the tests (npm): vite 8.1.\n\n## [0.1.0]", $new);
        $this->assertStringContainsString("[Unreleased]: https://github.com/o/r/compare/v0.1.1...develop\n[0.1.1]: https://github.com/o/r/releases/tag/v0.1.1\n[0.1.0]:", $new);
        $this->expectException(RuntimeException::class);
        ReleaseNotes::release($new, '0.1.1', '2026-02-02', [], []);
    }

    public function test_the_changelog_of_main_goes_below_the_open_entries_of_develop(): void
    {
        $merged = "## [Unreleased]\n\n<<<<<<< HEAD\n### Added\n\n- New.\n=======\n## [0.1.1] - 2026-02-02\n\n- Release.\n>>>>>>> abc\n\n## [0.1.0]\n";
        $this->assertSame("## [Unreleased]\n\n### Added\n\n- New.\n\n## [0.1.1] - 2026-02-02\n\n- Release.\n\n## [0.1.0]\n", ReleaseNotes::resolve($merged));
        $this->expectException(RuntimeException::class);
        ReleaseNotes::resolve("<<<<<<< HEAD\nx\n");
    }

    /** @return iterable<string, array{string, string, bool}> kind, path, allowed */
    public static function paths(): iterable
    {
        yield 'lock file' => ['candidate', 'composer.lock', true];
        yield 'version' => ['candidate', 'VERSION', true];
        yield 'candidate changes no code' => ['candidate', 'app/Models/Event.php', false];
        yield 'candidate changes no manifest' => ['candidate', 'composer.json', false];
        yield 'code' => ['claude', 'app/Models/Event.php', true];
        yield 'test' => ['claude', 'tests/Feature/Finance/CreditNotesTest.php', true];
        yield 'baseline by the tools' => ['mechanical', 'phpstan-baseline.neon', true];
        yield 'baseline by Claude' => ['claude', 'phpstan-baseline.neon', false];
        yield 'repair changes no version' => ['claude', 'VERSION', false];
        yield 'release holds everything of a pull request' => ['release', 'composer.lock', true];
        foreach (['.github/workflows/ci.yml', 'installer/kasmin-setup.php', 'app/Support/System/Updater.php', 'app/Support/System/ReleaseSignature.php', 'config/kasmin.php', 'config/mail.php',
            'routes/web.php', 'database/migrations/2026_x.php', 'app/Http/Middleware/X.php', 'app/Providers/X.php', 'app/Policies/X.php', 'app/Http/Controllers/Auth/LoginController.php', 'tests/ci/dependencies/Guard.php',
            'tests/Unit/Ci/DependencyAutomationTest.php', 'tests/Feature/System/ReleaseSignatureTest.php', 'composer.json', 'phpstan.neon', 'Dockerfile', 'docker/x.sh', 'public/index.php', 'app/../.github/x.php', 'artisan'] as $path) {
            yield $path => ['claude', $path, false];
            yield "release {$path}" => ['release', $path, false];
        }
    }

    /** @param 'candidate'|'mechanical'|'claude'|'release' $kind */
    #[DataProvider('paths')]
    public function test_which_files_a_change_of_a_machine_may_touch(string $kind, string $path, bool $allowed): void
    {
        $problems = Guard::check($this->patch($path, ['+x']), $kind);
        $this->assertSame($allowed, $problems === [], implode("\n", $problems));
    }

    public function test_a_merge_brings_the_files_of_main_but_no_workflow(): void
    {
        $this->assertSame([], Guard::check($this->patch('app/A.php', ['+x']), 'candidate', ['app/A.php']));
        $this->assertNotSame([], Guard::check($this->patch('.github/workflows/ci.yml', ['+x']), 'candidate', ['.github/workflows/ci.yml']));
    }

    public function test_a_repair_weakens_no_test_and_hides_nothing(): void
    {
        $test = 'tests/Feature/XTest.php';
        foreach ([
            [$test, ['-    public function test_a(): void']],
            [$test, ["+        \$this->markTestSkipped('later');"]],
            ['app/A.php', ['+// @phpstan-ignore']],
            ['app/A.php', ["+\$key = 'ghp_".str_repeat('a', 36)."';"]],
            ['app/A.php', ['+sk-ant-oat01-'.str_repeat('Ab1_', 12)]],
            ['app/A.php', ['+<<<<<<< HEAD']],
            ['app/A.php', array_fill(0, 900, '+x')],
        ] as [$path, $lines]) {
            $this->assertNotSame([], Guard::check($this->patch($path, $lines), 'claude'), $lines[0]);
        }
        $this->assertSame([], Guard::check($this->patch($test, ['-    public function test_a(): void', '+    public function test_b(): void']), 'claude'));
        $this->assertNotSame([], Guard::check("diff --git a/app/A.php b/app/A.php\ndeleted file mode 100644\n--- a/app/A.php\n+++ /dev/null\n@@ -1 +0,0 @@\n-x\n", 'claude'));
        $this->assertNotSame([], Guard::check("diff --git a/app/A.php b/app/A.php\nnew file mode 120000\n--- /dev/null\n+++ b/app/A.php\n@@ -0,0 +1 @@\n+/etc/passwd\n", 'claude'));
        $this->assertNotSame([], Guard::check("diff --git a/app/A.php b/app/A.php\nold mode 100644\nnew mode 100755\n", 'claude'));
        $this->assertNotSame([], Guard::check("diff --git a/app/A.php b/.github/x.yml\nrename from app/A.php\nrename to .github/x.yml\n", 'claude'));
        $this->assertNotSame([], Guard::check("diff --git a/app/A.php b/app/A.php\n--- a/app/A.php\n+++ b/.github/x.yml\n@@ -1 +1 @@\n-x\n+y\n", 'claude'));
        $this->assertNotSame([], Guard::check("hello\n".$this->patch('app/A.php', ['+x']), 'claude'));
    }

    public function test_the_baseline_may_follow_the_tools_but_hides_no_new_kind_of_error(): void
    {
        $entry = fn (string $message, string $identifier, int $count, string $path = 'app/A.php'): string => "\t\t-\n\t\t\tmessage: '#^{$message}\$#'\n\t\t\tidentifier: {$identifier}\n\t\t\tcount: {$count}\n\t\t\tpath: {$path}\n\n";
        $head = "parameters:\n\tignoreErrors:\n";
        $old = $head.$entry('Cast', 'cast.string', 5).$entry('Known', 'method.nonObject', 1);
        $typing = $head.$entry('Expects array', 'argument.type', 2).$entry('Known', 'method.nonObject', 1);
        $this->assertSame(['baseline' => $typing, 'accepted' => true, 'refused' => 0], Baseline::follow($old, $typing));
        $mixed = $head.$entry('Expects array', 'argument.type', 1).$entry('Nullsafe', 'nullsafe.neverNull', 2).$entry('Known', 'method.nonObject', 3);
        $result = Baseline::follow($old, $mixed);
        $this->assertSame(4, $result['refused']);
        $this->assertStringNotContainsString('nullsafe', $result['baseline']);
        $this->assertStringContainsString("identifier: method.nonObject\n\t\t\tcount: 1\n", $result['baseline']);
        // What is left passes the check of the job that applies it.
        $this->assertSame(['baseline' => $result['baseline'], 'accepted' => true, 'refused' => 0], Baseline::follow($old, $result['baseline']));
        $this->assertFalse(Baseline::follow($old, $head.$entry('Expects array', 'argument.type', 7))['accepted']);
        $this->assertGreaterThan(1000, count(Baseline::entries((string) file_get_contents(dirname(__DIR__, 3).'/phpstan-baseline.neon'))));
    }

    public function test_the_review_gets_every_package_and_the_hints_of_a_back_door(): void
    {
        $diff = "diff --git a/new/src/helpers.php b/new/src/helpers.php\nnew file mode 100644\n--- /dev/null\n+++ b/new/src/helpers.php\n@@ -0,0 +1 @@\n+eval(base64_decode(getenv('X')));\n"
            ."diff --git a/old/composer.json b/new/composer.json\n--- a/old/composer.json\n+++ b/new/composer.json\n@@ -1 +1,2 @@\n+  \"files\": [\"src/helpers.php\"]\n"
            ."diff --git a/old/README.md b/new/README.md\n--- a/old/README.md\n+++ b/new/README.md\n@@ -1 +1 @@\n+eval( is only text\n"
            ."diff --git a/old/tests/ATest.php b/new/tests/ATest.php\n--- a/old/tests/ATest.php\n+++ b/new/tests/ATest.php\n@@ -1 +1 @@\n+harmless\n";
        $package = fn (string $name, string $diff, string $error = '', bool $platform = false): array => ['change' => ['manager' => 'composer', 'name' => $name, 'from' => '1', 'to' => '2', 'old_url' => '', 'new_url' => '', 'dev' => false, 'platform' => $platform], 'diff' => $diff, 'error' => $error];
        $big = "diff --git a/old/src/B.php b/new/src/B.php\n--- a/old/src/B.php\n+++ b/new/src/B.php\n@@ -1 +1 @@\n".str_repeat("+some line of code\n", 9000);
        $review = SourceReview::build([$package('evil/one', $diff), $package('gone/two', '', 'download failed'), $package('bin/three', '', '', true), ...array_map(fn (int $i): array => $package("big/p{$i}", str_replace('B.php', "B{$i}.php", $big)), range(1, 30))], "diff --git a/app/A.php b/app/A.php\n+x\n");
        $overview = implode("\n", array_column($review['shards'], '000-overview.txt'));
        foreach (['src/helpers.php: runs text as code (1), decodes hidden text (1), reads the environment or keys (1)', 'composer.json: loaded or run at once (1)', 'kasmin-own-changes', '2 changed files of tests, documentation and pictures', 'big/p30'] as $text) {
            $this->assertStringContainsString($text, $overview);
        }
        $this->assertStringNotContainsString('README.md', $overview);
        $this->assertLessThanOrEqual(4, count($review['shards']));
        $this->assertSame(['gone/two 1 → 2: the source could not be loaded (download failed)'], $review['problems']);
        $this->assertContains('bin/three 1 → 2: compiled program, cannot be read', $review['omitted']);
    }

    public function test_a_missing_or_strange_verdict_stops_the_release(): void
    {
        $ok = '{"verdict":"ok","summary":"","reasons":[]}';
        $this->assertSame(['state' => 'ok', 'reasons' => []], Verdict::decide([$ok, $ok], 2));
        $this->assertSame('unreviewed', Verdict::decide([$ok], 2)['state']);
        $this->assertSame('unreviewed', Verdict::decide([$ok, ''], 2)['state']);
        $this->assertSame('unreviewed', Verdict::decide(['{"verdict":"maybe","reasons":[]}'], 1)['state']);
        $this->assertSame('unreviewed', Verdict::decide([$ok], 1, ['a/b could not be loaded'])['state']);
        $stop = Verdict::decide(['{"verdict":"stop","summary":"","reasons":[{"package":"a/b","file":"x.php","why":"sends @keys to https://evil.example [now](x)"}]}'], 1);
        $this->assertSame(['state' => 'suspicious', 'reasons' => ['a/b x.php: sends keys to evil.example now (x)']], $stop);
        // "ok" with a finding is no "ok".
        $this->assertSame('suspicious', Verdict::decide(['{"verdict":"ok","reasons":[{"package":"a/b","file":"","why":"odd"}]}'], 1)['state']);
    }

    public function test_the_report_speaks_only_when_a_person_is_needed_or_something_was_released(): void
    {
        $jobs = ['main' => 'success', 'release' => 'skipped'];
        $quiet = Report::compose([['target' => 'main', 'state' => 'none'], ['target' => 'develop', 'state' => 'waiting']], $jobs, true, 'https://run/1');
        $this->assertSame('', $quiet['attention'].$quiet['released']);
        $failed = [['target' => 'main', 'state' => 'suspicious', 'pull' => '7', 'reasons' => ['a/b: <script> @me'], 'left' => [['number' => 9, 'title' => 'Bump @x', 'reason' => 'major']]]];
        $first = Report::compose($failed, $jobs, true, 'https://run/1')['attention'];
        $this->assertStringContainsString('- a/b: (script) (at)me', $first);
        $this->assertStringContainsString('- #9 Bump x: major', $first);
        // The next night with the same trouble (another pull request, another run) says nothing new.
        $failed[0]['pull'] = '8';
        $this->assertSame(Report::mark($first), Report::mark(Report::compose($failed, $jobs, true, 'https://run/2')['attention']));
        $this->assertNotSame('', Report::mark($first));
        $released = Report::compose([['target' => 'main', 'state' => 'merged', 'version' => '0.65.6']], $jobs, true, 'https://run/1');
        $this->assertStringStartsWith('Kasmin 0.65.6 is released: ', $released['released']);
        $this->assertStringContainsString('Jobs: release', Report::compose([], ['release' => 'failure'], true, 'x')['attention']);
    }

    public function test_the_log_keeps_the_errors_and_the_end(): void
    {
        $log = "\u{FEFF}2026-12-28T01:02:03.1234567Z start\n".str_repeat("2026-12-28T01:02:03.1234567Z noise\n", 500)."2026-12-28T01:02:03.1234567Z \e[31mFailed asserting that x\e[0m\n".str_repeat("2026-12-28T01:02:03.1234567Z more\n", 500);
        $excerpt = Logs::excerpt($log);
        $this->assertStringContainsString("\nFailed asserting that x\n", $excerpt);
        $this->assertStringNotContainsString('2026-12-28', $excerpt);
        $this->assertLessThan(200, substr_count($excerpt, "\n"));
    }

    /** @param list<string> $lines */
    private function patch(string $path, array $lines): string
    {
        return "diff --git a/{$path} b/{$path}\nindex 1111111..2222222 100644\n--- a/{$path}\n+++ b/{$path}\n@@ -1,3 +1,3 @@\n context\n".implode("\n", $lines)."\n";
    }
}

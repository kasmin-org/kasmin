<?php

namespace Tests\Unit\Ci;

use KasminCi\Dependencies\Review;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

require_once dirname(__DIR__, 2).'/ci/dependencies/load.php';

/**
 * What keeps the nightly dependency updates safe is in the workflow files: who holds which key, and that no such job runs code from
 * outside. A change that loosens one of these rules fails here.
 */
class DependencyWorkflowTest extends TestCase
{
    private const array FILES = ['dependency-updates', 'dependency-cycle', 'dependency-repair', 'dependency-review', 'dependency-quality', 'develop-package'];

    /** Their runs belong to main: here no code of a package may run. */
    private const array TRUSTED = ['dependency-updates', 'dependency-cycle', 'dependency-repair', 'dependency-review'];

    private const string RUNS_PACKAGES = '/composer install|\bnpm |\bnpx |vendor\/bin|\bartisan\b|mechanical\.sh|build-develop\.sh/';

    public function test_the_keys_are_in_separate_jobs_and_no_code_of_a_package_runs_next_to_them(): void
    {
        $claude = $app = [];
        foreach ($this->jobs() as $name => $job) {
            if (isset($job['uses'])) {
                // Handed on by name, and empty there: GitHub takes the key from the environment of the job that uses it. No other secret can go along.
                $this->assertIsArray($job['secrets'] ?? [], $name);
                foreach ($job['secrets'] ?? [] as $secret => $value) {
                    $this->assertSame('AUTOMATION_APP_PRIVATE_KEY', $secret, $name);
                    $this->assertSame("\${{ secrets.{$secret} }}", $value, $name);
                }

                continue;
            }
            $text = Yaml::dump($job, 10);
            $environment = $job['environment'] ?? null;
            // Claude has no stored key: only these two jobs may ask GitHub for a pass, and the rule in the Claude Console accepts only their environment.
            $this->assertSame(str_contains($text, 'vars.ANTHROPIC_'), $environment === 'claude', $name);
            $this->assertSame($environment === 'claude', (((array) ($job['permissions'] ?? []))['id-token'] ?? null) === 'write', $name);
            $this->assertSame(str_contains($text, 'secrets.AUTOMATION_APP_PRIVATE_KEY'), $environment === 'automation', $name);
            $this->assertDoesNotMatchRegularExpression('/secrets\.(?!AUTOMATION_APP_PRIVATE_KEY)/', $text, $name);
            // Neither beside a key nor anywhere in a run of main, whose cache and artifacts the release trusts.
            if (in_array(strstr($name, '/', true), self::TRUSTED, true)) {
                $this->assertDoesNotMatchRegularExpression(self::RUNS_PACKAGES, $text, $name);
            }
            if ($environment === 'claude') {
                $claude[] = $name;
            } elseif ($environment === 'automation') {
                $app[] = $name;
            }
        }
        $this->assertSame(['dependency-repair/claude', 'dependency-review/read'], $claude);
        $this->assertSame(['dependency-updates/release', 'dependency-updates/merge', 'dependency-cycle/open', 'dependency-repair/apply'], $app);
    }

    public function test_what_runs_code_of_packages_has_a_run_of_its_own_without_keys(): void
    {
        $this->assertSame(['pull_request'], $this->triggers($this->workflow('dependency-quality')));
        $jobs = $this->jobs();
        $this->assertStringContainsString("startsWith(github.head_ref, 'automation/dependencies-')", $this->text($jobs['dependency-quality/mechanical'], 'if'));
        $this->assertStringContainsString("github.ref == 'refs/heads/develop'", $this->text($jobs['develop-package/package'], 'if'));
        foreach (self::FILES as $file) {
            $this->assertSame(['contents' => 'read'], $this->workflow($file)['permissions'] ?? null, $file);
        }
    }

    /** Clinejection, link 1: anybody could start the AI with an issue. */
    public function test_in_all_workflows_a_key_of_the_automation_is_reachable_only_from_the_schedule_and_by_hand(): void
    {
        $guarded = [];
        foreach ($this->all() as $file => $workflow) {
            $text = $this->file($file);
            foreach (['issues', 'issue_comment', 'pull_request_target', 'pull_request_review', 'pull_request_review_comment', 'discussion', 'discussion_comment', 'fork', 'watch', 'repository_dispatch'] as $event) {
                $this->assertNotContains($event, $this->triggers($workflow), "{$file} would run for anybody");
            }
            $this->assertDoesNotMatchRegularExpression('/^\s*(allowed_non_write_users|allowed_bots|allow_fork_prs)\s*:/m', $text, $file);
            if (preg_match('/environment: (claude|automation)\b|session\.sh|anthropic/i', (string) preg_replace('/^\s*#.*$/m', '', $text)) === 1) {
                $guarded[] = $file;
                $this->assertSame([], array_diff($this->triggers($workflow), ['schedule', 'workflow_dispatch', 'workflow_call']), $file);
            }
        }
        $this->assertNotSame([], $guarded);
        foreach ($this->all() as $file => $workflow) {
            preg_match_all('~uses: \./\.github/workflows/([\w-]+)\.yml~', $this->file($file), $matches);
            if (array_intersect($matches[1], $guarded) !== []) {
                $this->assertContains($file, $guarded, "{$file} opens a new way to the keys");
            }
        }
        $this->assertSame(['schedule', 'workflow_dispatch'], $this->triggers($this->workflow('dependency-updates')));
    }

    /** Links 2 and 3: a title went into the prompt, and the AI had a shell. */
    public function test_in_all_workflows_the_ai_gets_only_fixed_texts_and_no_tool_that_runs_or_sends_anything(): void
    {
        $sessions = 0;
        foreach ($this->all() as $file => $workflow) {
            $this->assertStringNotContainsString('claude-code-action', $this->file($file), 'only session.sh starts Claude');
            foreach ((array) ($workflow['jobs'] ?? []) as $name => $job) {
                $steps = $this->steps((array) $job);
                foreach ($steps as $step) {
                    // Nothing somebody can write on GitHub is pasted into a script or a prompt.
                    $this->assertDoesNotMatchRegularExpression('/\$\{\{[^}]*github\.event\.(issue|comment|review|discussion|pull_request\.(title|body)|head_commit\.message)/', Yaml::dump($step, 6), "{$file}/{$name}");
                    if (! str_contains($this->text($step, 'run'), 'session.sh" run')) {
                        continue;
                    }
                    $sessions++;
                    $names = ['ANTHROPIC_FEDERATION_RULE_ID', 'ANTHROPIC_ORGANIZATION_ID', 'ANTHROPIC_SERVICE_ACCOUNT_ID', 'ANTHROPIC_WORKSPACE_ID'];
                    $this->assertSame(array_combine($names, array_map(fn (string $v): string => "\${{ vars.{$v} }}", $names)), $step['env'] ?? null, "{$file}/{$name}");
                    $this->assertSame(['contents' => 'read', 'id-token' => 'write'], ((array) $job)['permissions'] ?? null, "{$file}/{$name}: reading, and signing in to Claude");
                    $with = (array) ($steps[0]['with'] ?? []);
                    $this->assertStringStartsWith('step-security/harden-runner@', $this->text($steps[0], 'uses'), 'the network is closed before anything else happens');
                    // With a policy, a registry or a key of its own it would take a pass of the job to its maker.
                    $this->assertSame(['egress-policy', 'disable-telemetry', 'disable-sudo-and-containers', 'allowed-endpoints'], array_keys($with));
                    $this->assertSame(['block', true], [$with['egress-policy'] ?? null, $with['disable-sudo-and-containers'] ?? null]);
                    foreach ((array) preg_split('/\s+/', trim($this->text($with, 'allowed-endpoints'))) as $address) {
                        $this->assertMatchesRegularExpression('/^(api\.anthropic\.com|downloads\.claude\.ai|(api\.)?github\.com|results-receiver\.actions\.githubusercontent\.com|productionresultssa\d+\.blob\.core\.windows\.net):443$/', (string) $address);
                    }
                    // Beside the session no step gets a key, only the one that looks for it, and that one starts no git and nothing in the folder of Claude (M2).
                    $this->assertStringNotContainsString('secrets.', Yaml::dump($job, 10), "{$file}/{$name}");
                    $looks = array_values(array_filter($steps, fn (array $s): bool => str_contains(Yaml::dump($s, 6), 'github.token')));
                    $this->assertCount(1, $looks);
                    $this->assertStringContainsString('answer.sh', $this->text($looks[0], 'run'));
                    $this->assertSame('${{ github.token }}', $this->text($looks[0], 'env', 'KNOWN_SECRETS'));
                }
            }
        }
        $this->assertSame(2, $sessions);
        foreach (array_keys($this->all()) as $file) {
            $this->assertDoesNotMatchRegularExpression('/NETWORK_IS_OPEN|PLAYED|ANTHROPIC_BASE_URL/', $this->file($file), 'only the attack tests start Claude with an open network');
            $this->assertDoesNotMatchRegularExpression('/CLAUDE_CODE_OAUTH_TOKEN|ANTHROPIC_(API_KEY|AUTH_TOKEN)|sk-ant-/', $this->file($file), 'no stored key of Claude');
        }
        // The jobs with Claude say why they failed, like all others.
        for ($i = 1; $i <= Review::SESSIONS; $i++) {
            $this->assertStringContainsString("REASONS_REVIEW{$i}: \${{ needs.review{$i}.outputs.reasons }}", $this->file('dependency-cycle'));
        }
        // Images are signed as well: none of main or a release while something in it was read by nobody.
        $this->assertMatchesRegularExpression('/GITHUB_EVENT_NAME" != pull_request \] && \[ "\$GITHUB_REF" != refs\/heads\/develop \].*unread\.json.*exit 1/', $this->file('ci'));
        // git in the folder Claude could change works with .git from before the session, and nothing around it may ask for a pass.
        $repair = $this->file('dependency-repair');
        $this->assertStringContainsString('exec env -u ACTIONS_ID_TOKEN_REQUEST_TOKEN -u ACTIONS_ID_TOKEN_REQUEST_URL "$RUNNER_TEMP/automation/tests/ci/dependencies/finish-repair.sh"', $repair);
        $this->assertSame(2, substr_count($repair, 'GIT_COPY: "${{ runner.temp }}/git"'));
        $scripts = dirname(__DIR__, 2).'/ci/dependencies';
        $this->assertDoesNotMatchRegularExpression('/^(?!#).*\bgit\b/m', (string) file_get_contents("{$scripts}/answer.sh"));
        $this->assertStringContainsString('"$RUNNER_TEMP/session" "$RUNNER_TEMP/empty"', $this->file('dependency-review'), 'the review starts in an empty folder');
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+ [0-9a-f]{64}$/', trim((string) file_get_contents("{$scripts}/claude.version")));
        foreach (['repair' => 'Read,Edit,Glob,Grep', 'review' => 'Read,Glob,Grep'] as $kind => $tools) {
            $arguments = explode("\n", trim((string) file_get_contents("{$scripts}/prompts/{$kind}-args.txt")));
            foreach (['--restricted', '--strict-mcp-config', '--disable-slash-commands', "--tools {$tools}", '--disallowedTools mcp__*,Artifact', '--permission-mode '.($kind === 'repair' ? 'acceptEdits' : 'default')] as $argument) {
                $this->assertContains($argument, $arguments, $kind);
            }
            // A short name means another model with every version of the CLI.
            $this->assertCount(1, (array) preg_grep('/^--max-budget-usd \d$/', $arguments), "{$kind}: a session has a limit of cost");
            $this->assertCount(2, (array) preg_grep('/^--(model claude-[a-z]+-\d[\d-]*|effort (high|xhigh|max))$/', $arguments), $kind);
            $this->assertSame([], preg_grep('/^--(settings|mcp-config|allowed-?tools|dangerously|plugin|agents|chrome)/i', $arguments), $kind);
        }
    }

    /** Link 4: a poisoned cache led from the run of the AI into the release. */
    public function test_in_all_workflows_nothing_that_is_released_comes_out_of_a_cache(): void
    {
        foreach ($this->all() as $file => $workflow) {
            $text = $this->file($file);
            $this->assertSame('none', $workflow['cache-mode'] ?? null, "{$file} has no access to the cache unless a job says so");
            $this->assertStringNotContainsString('actions/cache', $text, $file);
            $this->assertDoesNotMatchRegularExpression('/^\s*(cache|cache-dependency-path|package-manager-cache): (?!false)/m', $text, "{$file}: setup-* keeps nothing");
            foreach ((array) ($workflow['jobs'] ?? []) as $name => $job) {
                $job = (array) $job;
                if ("{$file}/{$name}" !== 'ci/docker') {
                    $this->assertArrayNotHasKey('cache-mode', $job, "{$file}/{$name}");
                    $this->assertStringNotContainsString('type=gha', Yaml::dump($job, 10), "{$file}/{$name}");
                }
            }
        }
        $this->assertSame(
            ["cache-from: \${{ steps.publish.outputs.cache == 'true' && 'type=gha' || '' }}", "cache-to: \${{ steps.publish.outputs.cache == 'true' && 'type=gha,mode=max' || '' }}", 'from=(); [ "$CACHE" != true ] || from=(--cache-from type=gha)'],
            array_map(fn (mixed $line): string => is_string($line) ? trim($line) : '', array_values((array) preg_grep('/type=gha/', explode("\n", $this->file('ci'))))),
        );
        $this->assertStringContainsString('if [ "$GITHUB_EVENT_NAME" = pull_request ] || [ "$GITHUB_REF" = refs/heads/develop ]; then echo "cache=true"', $this->file('ci'));
    }

    /** Link 5: the credentials of the nightly build could publish the real thing. */
    public function test_the_nightly_test_package_touches_nothing_but_its_own_release(): void
    {
        $job = $this->jobs()['develop-package/publish'];
        $this->assertDoesNotMatchRegularExpression(self::RUNS_PACKAGES.'', Yaml::dump($job, 10));
        $script = (string) preg_replace('/^#.*$/m', '', (string) file_get_contents(dirname(__DIR__, 2).'/ci/dependencies/publish-develop.sh'));
        $this->assertDoesNotMatchRegularExpression('/unzip|\btar\b|\bphp (?!.*run\.php)|bash |source /', $script, 'unpacks and runs nothing of the package');
        preg_match_all('~(?:refs/tags/|release (?:upload|edit|create|delete) )(\S+)~', $script, $matches);
        $this->assertSame(['dev-develop'], array_values(array_unique(array_map(fn (string $t): string => trim($t, '"'), $matches[1]))));
        $creators = [];
        foreach ((array) glob(dirname(__DIR__, 2).'/ci/dependencies/*.sh') as $file) {
            $file = (string) $file;
            if (preg_match('~git/tags|git/refs"? -f ref=~', (string) file_get_contents($file)) === 1 && basename($file) !== 'selftest.sh') {
                $creators[] = basename($file);
            }
        }
        $this->assertSame(['release.sh'], $creators, 'only one script makes a release tag');
    }

    /** The review compares real installations. That runs no code of a package, and no key is near. */
    public function test_a_run_of_main_installs_packages_only_to_look_at_them(): void
    {
        $ci = dirname(__DIR__, 2).'/ci';
        foreach ((array) glob("{$ci}/dependencies/*.sh") as $file) {
            $text = (string) preg_replace('/^\s*#.*$/m', '', (string) file_get_contents((string) $file));
            if (! in_array(basename((string) $file), ['mechanical.sh', 'build-develop.sh', 'selftest.sh'], true)) { // these have runs of their own, or no network
                $this->assertDoesNotMatchRegularExpression('/\bnpx\b|vendor\/bin|\bartisan\b|npm (run|exec|ci)|composer install|pack\.sh/', $text, (string) $file);
                $this->assertSame(substr_count($text, '/load.sh"'), substr_count($text, '/closed.sh" --network . -- "$ci/load.sh"'), (string) $file);
            }
        }
        $this->assertMatchesRegularExpression('/^composer install .*--no-scripts --no-plugins.*\nenv -u COMPOSER_AUTH -u GH_TOKEN npm ci .*--ignore-scripts/m', (string) file_get_contents("{$ci}/load.sh"));
        $sources = $this->jobs()['dependency-cycle/sources'];
        $this->assertArrayNotHasKey('environment', $sources);
        $this->assertStringNotContainsString('secrets.', Yaml::dump($sources, 10));
        // For develop the candidate installs them as well, to see what would stay unread: with the same programs, or it would see something else.
        $candidate = $this->jobs()['dependency-cycle/candidate'];
        $this->assertArrayNotHasKey('environment', $candidate);
        $programs = fn (array $job): array => array_values(array_filter(array_map(fn (array $s): mixed => str_contains($this->text($s, 'uses'), '/setup-') ? [$s['uses'], $s['with'] ?? null] : null, $this->steps($job))));
        $this->assertSame($programs($sources), $programs($candidate));
        $this->assertCount(2, $programs($sources));
        // The same programs as in the build of a release.
        foreach ($this->steps($sources) as $step) {
            if (str_contains($this->text($step, 'uses'), 'setup-node@')) {
                $this->assertStringContainsString('node-version: "'.$this->text($step, 'with', 'node-version').'"', $this->file('release'));
                $this->assertStringContainsString('FROM node:'.$this->text($step, 'with', 'node-version').'-slim', (string) file_get_contents(dirname(__DIR__, 3).'/Dockerfile'));
            }
        }
    }

    /** What is built for others is built without the tools, and when code of packages runs, there is no network and nothing outside to change. */
    public function test_a_build_is_closed_when_code_of_packages_runs(): void
    {
        $root = dirname(__DIR__, 3);
        $manifest = (array) json_decode((string) file_get_contents("{$root}/package.json"), true);
        $this->assertArrayHasKey('vite', (array) ($manifest['dependencies'] ?? []), 'load.sh takes vite as the sign that the tools are apart');
        $builds = ['build-develop.sh' => (string) file_get_contents("{$root}/tests/ci/dependencies/build-develop.sh")];
        foreach (['release' => 'package', 'ci' => 'installer'] as $file => $job) {
            foreach ($this->steps((array) (((array) ($this->workflow($file)['jobs'] ?? []))[$job] ?? [])) as $step) {
                if (str_contains($this->text($step, 'run'), 'load.sh')) {
                    $builds[$file] = $this->text($step, 'run');
                }
            }
        }
        $this->assertCount(3, $builds);
        foreach ($builds as $name => $text) {
            $lines = array_values(array_filter(explode("\n", (string) preg_replace('/^\s*#.*$/m', '', $text)), fn (string $line): bool => trim($line) !== ''));
            $load = (int) array_key_first(array_filter($lines, fn (string $line): bool => str_contains($line, 'load.sh')));
            $this->assertMatchesRegularExpression('~closed\.sh"? --network \. -- \S+load\.sh"? release$~', trim($lines[$load]), $name);
            $this->assertMatchesRegularExpression('~closed\.sh"? \. \S+ -- \S+pack\.sh"? ~', $lines[$load + 1], $name);
            $this->assertDoesNotMatchRegularExpression('/npm|artisan|composer|\bzip\b/', implode("\n", array_slice($lines, 0, $load)).implode("\n", array_slice($lines, $load + 2)), "{$name}: nothing runs outside");
        }
        $image = (string) file_get_contents("{$root}/Dockerfile");
        $this->assertStringContainsString('npm ci --omit=dev --ignore-scripts', $image);
        $this->assertDoesNotMatchRegularExpression('/^RUN (?!--network=none).*(npm run|php artisan)/m', $image);
        $this->assertStringNotContainsString('laravel-vite-plugin/fonts', (string) file_get_contents("{$root}/vite.config.js"), 'fonts from another server would be part of a signed release');
    }

    public function test_claude_starts_only_for_dependabot(): void
    {
        $jobs = $this->jobs();
        $this->assertStringContainsString('inputs.ai', $this->text($jobs['dependency-repair/claude'], 'if'));
        foreach ($jobs as $name => $job) {
            if ($this->text($job, 'uses') === './.github/workflows/dependency-review.yml') {
                $this->assertStringContainsString("needs.sources.outputs.ai == 'true'", $this->text($job, 'if'), $name);
            } elseif ($this->text($job, 'uses') === './.github/workflows/dependency-repair.yml') {
                $this->assertSame('${{ inputs.ai || needs.candidate.outputs.dependabot == \'true\' }}', $this->text($job, 'with', 'ai'), $name);
            }
        }
        $this->assertFalse(((array) ($jobs['dependency-updates/main']['with'] ?? []))['ai'] ?? null);
        $this->assertSame('${{ steps.sources.outputs.ai }}', $this->text($jobs['dependency-cycle/sources'], 'outputs', 'ai'));
        $lib = (string) file_get_contents(dirname(__DIR__, 2).'/ci/dependencies/lib.sh');
        foreach (['REPAIRED_MAIN_WAITS=no', 'DEVELOP_MAY_STAY_UNREAD=yes'] as $switch) {
            $this->assertStringContainsString("\nexport {$switch}\n", $lib, 'a switch is changed on purpose');
        }
        $this->assertStringContainsString("needs.main.outputs.dependabot == 'true'", $this->text($jobs['dependency-updates/develop'], 'with', 'ai'));
    }

    public function test_verdicts_are_outputs_of_their_job_and_artifacts_have_a_number(): void
    {
        $jobs = $this->jobs();
        $reviews = array_filter(array_keys($jobs), fn (string $n): bool => str_starts_with($n, 'dependency-cycle/review'));
        $this->assertCount(Review::SESSIONS, $reviews);
        $cycle = $this->file('dependency-cycle');
        $updates = $this->file('dependency-updates');
        for ($i = 1; $i <= Review::SESSIONS; $i++) {
            $this->assertStringContainsString("verdict{$i}: { value: \"\${{ jobs.review{$i}.outputs.verdict }}\" }", $cycle);
            $this->assertStringContainsString("fromJSON(needs.sources.outputs.sessions) >= {$i}", $this->text($jobs["dependency-cycle/review{$i}"], 'if'));
            $this->assertStringContainsString("VERDICT_{$i}: \${{ needs.review{$i}.result == 'success' && needs.review{$i}.outputs.verdict || '' }}", $cycle);
            foreach (['main', 'develop'] as $target) {
                $this->assertStringContainsString("VERDICT_{$i}: \${{ needs.{$target}.outputs.verdict{$i} }}", $updates, 'the job that releases looks at the verdicts itself');
            }
        }
        foreach ($jobs as $name => $job) {
            foreach ($this->steps($job) as $step) {
                if (str_starts_with($this->text($step, 'uses'), 'actions/download-artifact@') && $name !== 'develop-package/publish') {
                    $this->assertSame(['artifact-ids', 'path'], array_keys((array) ($step['with'] ?? [])), $name);
                }
            }
        }
    }

    public function test_every_action_is_pinned_and_no_expression_is_pasted_into_a_script(): void
    {
        foreach ($this->jobs() as $name => $job) {
            if (isset($job['uses'])) {
                $this->assertStringStartsWith('./.github/workflows/dependency-', $this->text($job, 'uses'));

                continue;
            }
            $this->assertArrayHasKey('timeout-minutes', $job, $name);
            foreach ($this->steps($job) as $step) {
                if (isset($step['uses'])) {
                    $this->assertMatchesRegularExpression('~^[\w./-]+@[0-9a-f]{40}$~', $this->text($step, 'uses'), $name);
                }
                $this->assertStringNotContainsString('${{', $this->text($step, 'run'), $name);
                if (str_starts_with($this->text($step, 'uses'), 'actions/checkout@')) {
                    $this->assertFalse(((array) ($step['with'] ?? []))['persist-credentials'] ?? null, "{$name}: no token stays in the checkout");
                }
            }
        }
    }

    public function test_a_job_behind_a_skipped_one_says_itself_when_it_runs(): void
    {
        // GitHub skips every job behind a skipped one, unless its condition has a status function: a repair without Claude never got green.
        foreach ($this->jobs() as $name => $job) {
            if ((array) ($job['needs'] ?? []) !== [] && str_starts_with($name, 'dependency-')) {
                $this->assertMatchesRegularExpression('/cancelled\(\)|always\(\)/', $this->text($job, 'if'), $name);
            }
        }
    }

    public function test_only_a_run_that_may_publish_merges_and_write_access_is_rare(): void
    {
        $jobs = $this->jobs();
        foreach (['release' => 'main', 'merge' => 'develop'] as $name => $target) {
            $condition = $this->text($jobs["dependency-updates/{$name}"], 'if');
            // "success" of the whole cycle: a job that failed without a reason (a post step) is enough to stop.
            foreach (["needs.gate.outputs.publish == 'true'", "needs.{$target}.result == 'success'", "needs.{$target}.outputs.state == 'ready'"] as $part) {
                $this->assertStringContainsString($part, $condition, $name);
            }
        }
        $write = [];
        foreach ($jobs as $name => $job) {
            foreach ((array) ($job['permissions'] ?? []) as $scope => $access) {
                if ($access === 'write') {
                    $write[] = "{$name} {$scope}";
                }
            }
        }
        // A called workflow may do only what the job that calls it may: so "id-token" stands on the whole way to the two jobs with Claude.
        $pass = array_values(array_filter($write, fn (string $w): bool => str_ends_with($w, ' id-token')));
        $way = ['dependency-updates/main', 'dependency-updates/develop', 'dependency-cycle/round1', 'dependency-cycle/round2', ...array_map(fn (int $i): string => "dependency-cycle/review{$i}", range(1, Review::SESSIONS)), 'dependency-repair/claude', 'dependency-review/read'];
        $this->assertSame(array_map(fn (string $w): string => "{$w} id-token", $way), $pass);
        $this->assertSame(['dependency-updates/package actions', 'dependency-updates/report issues', 'develop-package/publish contents'], array_values(array_diff($write, $pass)));
        // "cancelled()" in a step of a job that runs in any case never becomes true (actions/runner), so a job of its own asks.
        $this->assertSame('${{ cancelled() }}', $this->text($jobs['dependency-updates/ended'], 'if'));
        $this->assertStringContainsString("CANCELLED: \${{ needs.ended.result == 'success' }}", $this->file('dependency-updates'));
        $this->assertStringContainsString("!startsWith(github.head_ref, 'automation/')", $this->file('ci'), 'no image of packages nobody has reviewed');
    }

    /** @return array<string, array<array-key, mixed>> every workflow of the repository */
    private function all(): array
    {
        $all = [];
        foreach ((array) glob(dirname(__DIR__, 3).'/.github/workflows/*.y*ml') as $file) {
            $file = (string) $file;
            $all[basename($file, '.yml')] = $this->workflow(basename($file, '.yml'));
        }
        $this->assertGreaterThan(8, count($all));

        return $all;
    }

    /**
     * @param  array<array-key, mixed>  $workflow
     * @return list<string>
     */
    private function triggers(array $workflow): array
    {
        $on = $workflow['on'] ?? [];

        if (is_string($on)) {
            return [$on];
        }

        return array_is_list((array) $on) ? array_values(array_filter((array) $on, is_string(...))) : array_map(strval(...), array_keys((array) $on));
    }

    /** @return array<array-key, mixed> */
    private function workflow(string $name): array
    {
        $workflow = Yaml::parse($this->file($name));
        $this->assertIsArray($workflow);

        return $workflow;
    }

    private function file(string $name): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3)."/.github/workflows/{$name}.yml");
    }

    /** @return array<string, array<array-key, mixed>> "file/job" => job */
    private function jobs(): array
    {
        $jobs = [];
        foreach (self::FILES as $file) {
            foreach ((array) ($this->workflow($file)['jobs'] ?? []) as $name => $job) {
                $this->assertIsArray($job);
                $jobs["{$file}/{$name}"] = $job;
            }
        }

        return $jobs;
    }

    /**
     * @param  array<array-key, mixed>  $job
     * @return list<array<array-key, mixed>>
     */
    private function steps(array $job): array
    {
        return array_values(array_filter(is_array($job['steps'] ?? null) ? $job['steps'] : [], is_array(...)));
    }

    /** @param array<array-key, mixed> $data */
    private function text(array $data, string ...$path): string
    {
        $value = $data;
        foreach ($path as $key) {
            $value = is_array($value) ? ($value[$key] ?? null) : null;
        }

        return is_string($value) ? $value : '';
    }
}

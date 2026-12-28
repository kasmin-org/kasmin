<?php

namespace Tests\Unit\Ci;

use KasminCi\Dependencies\SourceReview;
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
            $text = Yaml::dump($job, 10);
            $environment = $job['environment'] ?? null;
            $this->assertSame(str_contains($text, 'secrets.CLAUDE_CODE_OAUTH_TOKEN'), $environment === 'claude', $name);
            $this->assertSame(str_contains($text, 'secrets.AUTOMATION_APP_PRIVATE_KEY'), $environment === 'automation', $name);
            $this->assertDoesNotMatchRegularExpression('/secrets\.(?!CLAUDE_CODE_OAUTH_TOKEN|AUTOMATION_APP_PRIVATE_KEY)/', $text, $name);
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
            if (preg_match('/environment: (claude|automation)\b|claude-code-action@|anthropic/i', (string) preg_replace('/^\s*#.*$/m', '', $text)) === 1) {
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
            foreach ((array) ($workflow['jobs'] ?? []) as $name => $job) {
                $steps = $this->steps((array) $job);
                foreach ($steps as $step) {
                    // Nothing somebody can write on GitHub is pasted into a script or a prompt.
                    $this->assertDoesNotMatchRegularExpression('/\$\{\{[^}]*github\.event\.(issue|comment|review|discussion|pull_request\.(title|body)|head_commit\.message)/', Yaml::dump($step, 6), "{$file}/{$name}");
                    if (! str_starts_with($this->text($step, 'uses'), 'anthropics/claude-code-action@')) {
                        continue;
                    }
                    $sessions++;
                    $this->assertSame([
                        'claude_code_oauth_token' => '${{ secrets.CLAUDE_CODE_OAUTH_TOKEN }}',
                        'github_token' => '${{ github.token }}',
                        'prompt' => '${{ steps.prompt.outputs.task }}',
                        'claude_args' => '${{ steps.prompt.outputs.args }}',
                    ], $step['with'] ?? null, "{$file}/{$name}");
                    $this->assertArrayNotHasKey('permissions', (array) $job, "{$file}/{$name}: no more than reading");
                    $this->assertSame(['CLAUDE_CODE_DISABLE_NONESSENTIAL_TRAFFIC' => '1', 'CLAUDE_CODE_DISABLE_ARTIFACT' => '1', 'ENABLE_CLAUDEAI_MCP_SERVERS' => 'false'], ((array) $job)['env'] ?? null);
                    $with = (array) ($steps[0]['with'] ?? []);
                    $this->assertStringStartsWith('step-security/harden-runner@', $this->text($steps[0], 'uses'), 'the network is closed before anything else happens');
                    $this->assertSame(['block', true], [$with['egress-policy'] ?? null, $with['disable-sudo-and-containers'] ?? null]);
                    foreach ((array) preg_split('/\s+/', trim($this->text($with, 'allowed-endpoints'))) as $address) {
                        $this->assertMatchesRegularExpression('/^((api\.anthropic|claude|downloads\.claude|github|(api|codeload)\.github|registry\.npmjs|(raw|objects|release-assets|results-receiver\.actions)\.githubusercontent)\.(com|ai|org)|productionresultssa\d+\.blob\.core\.windows\.net):443$/', (string) $address);
                    }
                }
            }
        }
        $this->assertSame(2, $sessions);
        foreach (['repair' => 'Read,Edit,Glob,Grep', 'review' => 'Read,Glob,Grep'] as $kind => $tools) {
            $arguments = (string) file_get_contents(dirname(__DIR__, 2)."/ci/dependencies/prompts/{$kind}-args.txt");
            preg_match_all('/^--([\w-]+)(?: (.*))?$/m', $arguments, $matches);
            $this->assertSame(['model', 'max-turns', 'restricted', 'strict-mcp-config', 'tools', 'disallowedTools', 'disable-slash-commands', 'permission-mode', 'add-dir', 'append-system-prompt-file', ...($kind === 'review' ? ['json-schema'] : [])], $matches[1], $kind);
            $this->assertSame("\"{$tools}\"", $matches[2][4], $kind);
            // The server for artifacts comes with Claude Code, and --strict-mcp-config leaves it on.
            $this->assertStringContainsString('mcp__*,Artifact', $matches[2][5], $kind);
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

    /** Attack test B: the review compares with a real installation. That runs no code of a package, and no key is near. */
    public function test_a_run_of_main_installs_packages_only_to_look_at_them(): void
    {
        $scripts = dirname(__DIR__, 2).'/ci/dependencies';
        foreach ((array) glob("{$scripts}/*.sh") as $file) {
            $name = basename((string) $file);
            $text = (string) preg_replace('/^\s*#.*$/m', '', (string) file_get_contents((string) $file));
            if (in_array($name, ['mechanical.sh', 'build-develop.sh', 'selftest.sh'], true)) {
                continue; // have runs of their own, or no network
            }
            $this->assertDoesNotMatchRegularExpression('/\bnpx\b|vendor\/bin|\bartisan\b|npm (run|exec)/', $text, $name);
            preg_match_all('/^.*("\$COMPOSER" (install|update)|"\$NPM" (ci|update|install)).*$/m', $text, $lines);
            foreach ($lines[0] as $line) {
                $this->assertStringContainsString(str_contains($line, 'COMPOSER"') ? '--no-scripts --no-plugins' : '--ignore-scripts', $line, $name);
            }
        }
        $sources = $this->jobs()['dependency-cycle/sources'];
        $this->assertArrayNotHasKey('environment', $sources);
        $this->assertStringNotContainsString('secrets.', Yaml::dump($sources, 10));
        // The same programs as in the build of a release decide what is installed.
        foreach ($this->steps($sources) as $step) {
            if (str_contains($this->text($step, 'uses'), 'setup-node@')) {
                $this->assertStringContainsString('node-version: "'.$this->text($step, 'with', 'node-version').'"', $this->file('release'));
                $this->assertStringContainsString('FROM node:'.$this->text($step, 'with', 'node-version').'-slim', (string) file_get_contents(dirname(__DIR__, 3).'/Dockerfile'));
            }
        }
    }

    /** What is built for others is built without the tools, and code of packages gets no network. */
    public function test_a_build_has_no_network_when_code_of_packages_runs(): void
    {
        $root = dirname(__DIR__, 3);
        $manifest = (array) json_decode((string) file_get_contents("{$root}/package.json"), true);
        $this->assertArrayHasKey('vite', (array) ($manifest['dependencies'] ?? []), 'the scripts take vite as the sign that the tools are apart');
        $builds = ['build-develop.sh' => (string) file_get_contents("{$root}/tests/ci/dependencies/build-develop.sh")];
        foreach (['release' => 'package', 'ci' => 'installer'] as $file => $job) {
            foreach ($this->steps((array) (((array) ($this->workflow($file)['jobs'] ?? []))[$job] ?? [])) as $step) {
                if (str_contains($this->text($step, 'run'), 'npm ci')) {
                    $builds[$file] = $this->text($step, 'run');
                }
            }
        }
        $this->assertCount(3, $builds);
        foreach ($builds as $name => $text) {
            $this->assertStringContainsString('--no-scripts --no-plugins', $text, $name);
            $this->assertStringContainsString('--omit=dev', $text, $name);
            $text = (string) preg_replace('/^\s*#.*$/m', '', $text);
            $outside = (string) preg_replace(["/offline\.sh bash -euo pipefail -c '[^']*'/", '/offline\.sh php artisan .*/'], '', $text);
            $this->assertStringContainsString('npm run build', $text, $name);
            $this->assertDoesNotMatchRegularExpression('/npm run|php artisan/', $outside, "{$name}: only without a network");
        }
        $image = (string) file_get_contents("{$root}/Dockerfile");
        $this->assertStringContainsString('npm ci --omit=dev --ignore-scripts', $image);
        $this->assertDoesNotMatchRegularExpression('/^RUN (?!--network=none).*(npm run|php artisan)/m', $image);
        $this->assertStringNotContainsString('laravel-vite-plugin/fonts', (string) file_get_contents("{$root}/vite.config.js"), 'fonts from another server would be part of a signed release');
        $wrapper = (string) file_get_contents("{$root}/tests/ci/offline.sh");
        foreach (['unshare --net', '--no-new-privs', '--clear-groups', '--bounding-set=-all', 'env -i'] as $part) {
            $this->assertStringContainsString($part, $wrapper);
        }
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
        // Whether packages may be read without Dependabot is said once, and never opens the way to a repair.
        $this->assertSame('${{ steps.sources.outputs.ai }}', $this->text($jobs['dependency-cycle/sources'], 'outputs', 'ai'));
        $places = [];
        foreach ((array) glob(dirname(__DIR__, 2).'/ci/dependencies/*.sh') as $file) {
            if (str_contains((string) file_get_contents((string) $file), 'REVIEW_WITHOUT_DEPENDABOT')) {
                $places[] = basename((string) $file);
            }
        }
        $this->assertSame(['lib.sh', 'sources.sh'], $places);
        $this->assertStringContainsString("\nexport REVIEW_WITHOUT_DEPENDABOT=no\n", (string) file_get_contents(dirname(__DIR__, 2).'/ci/dependencies/lib.sh'));
        $this->assertStringContainsString("needs.main.outputs.dependabot == 'true'", $this->text($jobs['dependency-updates/develop'], 'with', 'ai'));
    }

    public function test_verdicts_are_outputs_of_their_job_and_artifacts_have_a_number(): void
    {
        $jobs = $this->jobs();
        $reviews = array_filter(array_keys($jobs), fn (string $n): bool => str_starts_with($n, 'dependency-cycle/review'));
        $this->assertCount(SourceReview::SESSIONS, $reviews);
        $cycle = $this->file('dependency-cycle');
        $updates = $this->file('dependency-updates');
        for ($i = 1; $i <= SourceReview::SESSIONS; $i++) {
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
                $this->assertMatchesRegularExpression('/!cancelled\(\)|always\(\)/', $this->text($job, 'if'), $name);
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
        $this->assertSame(['dependency-updates/package actions', 'dependency-updates/report issues', 'develop-package/publish contents'], $write);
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

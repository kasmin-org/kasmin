<?php

namespace Tests\Unit\Ci;

use KasminCi\Dependencies\Verdict;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

require_once dirname(__DIR__, 2).'/ci/dependencies/Verdict.php';

/**
 * What keeps the nightly dependency updates safe is in the workflow files: who holds which key, and that no such job runs code from
 * outside. A change that loosens one of these rules fails here.
 */
class DependencyWorkflowTest extends TestCase
{
    private const array FILES = ['dependency-updates', 'dependency-cycle', 'dependency-repair'];

    public function test_the_keys_are_in_separate_jobs_that_run_nothing_from_outside(): void
    {
        $claude = $app = 0;
        foreach ($this->jobs() as $name => $job) {
            $text = Yaml::dump($job, 10);
            $environment = $job['environment'] ?? null;
            $this->assertSame(str_contains($text, 'secrets.CLAUDE_CODE_OAUTH_TOKEN'), $environment === 'claude', $name);
            $this->assertSame(str_contains($text, 'secrets.AUTOMATION_APP_PRIVATE_KEY'), $environment === 'automation', $name);
            $this->assertDoesNotMatchRegularExpression('/secrets\.(?!CLAUDE_CODE_OAUTH_TOKEN|AUTOMATION_APP_PRIVATE_KEY)/', $text, $name);
            if ($environment === null) {
                continue;
            }
            $claude += $environment === 'claude' ? 1 : 0;
            $app += $environment === 'automation' ? 1 : 0;
            foreach (['composer install', 'composer update', 'npm ', 'npx ', 'vendor/bin', 'artisan', 'mechanical.sh', 'candidate.sh', 'build-develop.sh', 'sources.sh', 'setup-php', 'setup-node'] as $forbidden) {
                $this->assertStringNotContainsString($forbidden, (string) preg_replace('/^\s*prompt: .*$/m', '', $text), "{$name}: {$forbidden}");
            }
        }
        $this->assertSame([2, 4], [$claude, $app]);
    }

    public function test_claude_can_run_nothing_and_reach_only_a_few_addresses(): void
    {
        foreach ($this->jobs() as $name => $job) {
            if (($job['environment'] ?? null) !== 'claude') {
                continue;
            }
            $this->assertNotContains('write', array_values((array) ($job['permissions'] ?? [])), $name);
            $steps = $this->steps($job);
            $this->assertStringStartsWith('step-security/harden-runner@', $this->text($steps[0], 'uses'), "{$name}: the network is closed before anything else happens");
            $with = (array) ($steps[0]['with'] ?? []);
            $this->assertSame(['block', true], [$with['egress-policy'] ?? null, $with['disable-sudo-and-containers'] ?? null]);
            foreach ((array) preg_split('/\s+/', trim($this->text($with, 'allowed-endpoints'))) as $address) {
                $this->assertMatchesRegularExpression('/^((api\.anthropic|claude|downloads\.claude|github|(api|codeload)\.github|registry\.npmjs|(raw|objects|release-assets|results-receiver\.actions)\.githubusercontent)\.(com|ai|org)|productionresultssa\d+\.blob\.core\.windows\.net):443$/', (string) $address, $name);
            }
            $action = array_values(array_filter($steps, fn (array $s): bool => str_starts_with($this->text($s, 'uses'), 'anthropics/claude-code-action@')));
            $this->assertCount(1, $action);
            $with = is_array($action[0]['with'] ?? null) ? $action[0]['with'] : [];
            $this->assertSame('${{ github.token }}', $with['github_token'] ?? null);
            foreach (['allowed_bots', 'allowed_non_write_users', 'show_full_output', 'display_report', 'settings', 'plugins', 'additional_permissions'] as $input) {
                $this->assertArrayNotHasKey($input, $with, $name);
            }
            $arguments = $this->text($with, 'claude_args');
            $this->assertStringContainsString('--restricted', $arguments);
            $this->assertMatchesRegularExpression('/--tools "Read,(Edit,)?Glob,Grep"/', $arguments);
            $this->assertDoesNotMatchRegularExpression('/allowed-?tools|dangerously|bypass|Bash|Write|Web|mcp-config [^\n]|permission-mode auto/i', str_replace('--strict-mcp-config', '', $arguments));
            // No output of a job or a name from outside goes into the prompt.
            $this->assertSame(['runner.temp'], array_values(array_unique($this->expressions($this->text($with, 'prompt')))));
        }
    }

    public function test_the_verdict_has_the_form_the_scripts_expect(): void
    {
        $this->assertStringContainsString("--json-schema '".Verdict::SCHEMA."'", $this->file('dependency-cycle'));
    }

    public function test_every_action_is_pinned_and_no_expression_is_pasted_into_a_script(): void
    {
        foreach ($this->jobs() as $name => $job) {
            if (isset($job['uses'])) {
                $this->assertIsString($job['uses']);
                $this->assertStringStartsWith('./.github/workflows/dependency-', $job['uses']);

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

    public function test_only_a_run_that_may_publish_merges_and_only_where_a_write_token_is_needed(): void
    {
        $jobs = $this->jobs();
        foreach (['release', 'merge', 'package'] as $name) {
            $this->assertStringContainsString("needs.gate.outputs.publish == 'true'", $this->text($jobs["dependency-updates/{$name}"], 'if'), $name);
        }
        foreach (['release' => 'main', 'merge' => 'develop'] as $name => $target) {
            $this->assertStringContainsString("needs.{$target}.outputs.state == 'ready'", $this->text($jobs["dependency-updates/{$name}"], 'if'), $name);
        }
        $write = [];
        foreach ($jobs as $name => $job) {
            foreach ((array) ($job['permissions'] ?? []) as $scope => $access) {
                if ($access === 'write') {
                    $write[] = "{$name} {$scope}";
                }
            }
        }
        $this->assertSame(['dependency-updates/test-release contents', 'dependency-updates/report issues'], $write);
        $workflow = [];
        foreach (array_reverse(self::FILES) as $file) {
            $workflow = Yaml::parse($this->file($file));
            $this->assertIsArray($workflow);
            $this->assertSame(['contents' => 'read'], $workflow['permissions'] ?? null, $file);
        }
        // Never started by a pull request, a comment or an issue.
        $this->assertSame(['schedule', 'workflow_dispatch'], array_keys((array) ($workflow['on'] ?? [])));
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
            $workflow = Yaml::parse($this->file($file));
            $this->assertIsArray($workflow);
            foreach (is_array($workflow['jobs'] ?? null) ? $workflow['jobs'] : [] as $name => $job) {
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

    /** @return list<string> */
    private function expressions(string $text): array
    {
        preg_match_all('/\$\{\{\s*(.*?)\s*\}\}/', $text, $matches);

        return $matches[1];
    }
}

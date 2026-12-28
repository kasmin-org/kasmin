<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/** The shell scripts of the nightly dependency updates, from the candidate to the release, with an invented GitHub. */
class DependencyScriptsTest extends TestCase
{
    public function test_the_way_from_the_candidate_to_the_release(): void
    {
        $this->play('selftest.sh', ['bash', 'git', 'jq']);
    }

    /** Attack test B: hostile archives and lock files against the real npm and Composer, without a network. */
    public function test_nothing_is_installed_that_the_review_was_not_shown(): void
    {
        $this->play('attack/archives.sh', ['bash', 'git', 'jq', 'node', 'npm', 'composer', 'openssl', 'timeout']);
    }

    /** @param list<string> $programs */
    private function play(string $script, array $programs): void
    {
        foreach ($programs as $program) {
            if ((new ExecutableFinder)->find($program) === null) {
                $this->markTestSkipped("{$program} is missing here; the CI has it.");
            }
        }
        $process = new Process(['bash', dirname(__DIR__, 2)."/ci/dependencies/{$script}"], timeout: 300);
        $process->run();
        $this->assertSame('ok', trim($process->getOutput()), $process->getErrorOutput());
    }
}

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
        foreach (['bash', 'git', 'jq'] as $program) {
            if ((new ExecutableFinder)->find($program) === null) {
                $this->markTestSkipped("{$program} is missing here; the CI has it.");
            }
        }
        $process = new Process(['bash', dirname(__DIR__, 2).'/ci/dependencies/selftest.sh'], timeout: 120);
        $process->run();
        $this->assertSame('ok', trim($process->getOutput()), $process->getErrorOutput());
    }
}

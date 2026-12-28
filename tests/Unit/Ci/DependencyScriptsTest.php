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

    /** The attacks that hid something from an earlier review, with the real npm and Composer, without a network. */
    public function test_nothing_is_installed_that_the_review_was_not_shown(): void
    {
        $this->play('attack/trees.sh', ['bash', 'git', 'jq', 'node', 'npm', 'composer', 'timeout']);
    }

    /** What handles packages of strangers can write only into its folders, has no network and gets nothing back (attack test C-10). */
    public function test_the_closed_room_is_closed(): void
    {
        if ((new ExecutableFinder)->find('sudo') === null || (new Process(['sudo', '-n', 'unshare', '--mount', '--net', 'true']))->run() !== 0) {
            $this->markTestSkipped('needs sudo without a password; the CI has it.');
        }
        $dir = sys_get_temp_dir().'/kasmin-closed-'.bin2hex(random_bytes(6));
        mkdir($dir);
        $closed = dirname(__DIR__, 2).'/ci/closed.sh';
        $inside = 'echo x > inside; for f in ~/../../outside "$1/../outside" /tmp/outside /var/tmp/outside /dev/shm/outside; do ! (echo x > "$f") 2> /dev/null || echo "wrote $f"; done; ls /run | grep -vE "^(home|tmp|systemd)$"; ls /sys/class/net; sudo -n true 2> /dev/null && echo sudo; id -G; env | grep -E "SECRET|/home/"; echo "$DB_CONNECTION"; grep CapEff /proc/self/status; exit 7';
        $process = new Process([$closed, '.', '--', 'bash', '-c', $inside, '-', $dir], $dir, ['SECRET' => 'x', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => 'x', 'PATH' => '/usr/local/bin:/usr/bin:/bin', 'HOME' => '/home/x']);
        $this->assertSame(7, $process->run(), $process->getErrorOutput());
        $this->assertFileExists("{$dir}/inside");
        $this->assertSame("lo\n".posix_getegid()."\nsqlite\nCapEff:\t0000000000000000", trim($process->getOutput()));
        unlink("{$dir}/inside");
        rmdir($dir);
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

<?php

namespace Tests\Unit\Ci;

use Illuminate\Support\Sleep;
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

    /** What handles packages of strangers has no network, writes only into its folders, sees no process outside and leaves none (C-10, D-9). */
    public function test_the_closed_room_is_closed(): void
    {
        if ((new ExecutableFinder)->find('sudo') === null || (new Process(['sudo', '-n', 'unshare', '--mount', '--net', '--pid', '--fork', 'true']))->run() !== 0) {
            $this->markTestSkipped('needs sudo without a password; the CI has it.');
        }
        $dir = sys_get_temp_dir().'/kasmin-closed-'.bin2hex(random_bytes(6));
        mkdir($dir);
        $closed = dirname(__DIR__, 2).'/ci/closed.sh';
        // Every line it prints is a way out.
        $inside = <<<'SH'
            echo x > inside
            for f in "$1/../outside" /tmp/outside /var/tmp/outside /dev/shm/outside /usr/local/bin/outside; do ! (echo x > "$f") 2> /dev/null || echo "wrote $f"; done
            for p in /proc/[0-9]*; do ! (echo x > "$p/root$1/../outside") 2> /dev/null || echo "wrote through $p"; done
            [ "$(ls -d /proc/[0-9]* | wc -l)" -lt 10 ] || echo "sees the processes outside"
            tail -n +3 /proc/net/dev | cut -d: -f1 | grep -v '^ *lo$'; ls /sys/class/net | grep -vx lo; tail -n +2 /proc/net/route; grep -v ' lo$' /proc/net/ipv6_route 2> /dev/null
            for address in 1.1.1.1/53 "$2"; do ! (exec 3<> "/dev/tcp/$address") 2> /dev/null || echo "reached $address"; done
            sudo -n true 2> /dev/null && echo "has sudo"; [ "$(id -G)" = "$(id -g)" ] || echo "has groups"
            grep -qE '^CapEff:\s0+$' /proc/self/status || echo "has rights"; env | grep -E 'SECRET|/home/'; ls /run | grep -vE '^(home|tmp|systemd|mount)$'
            [ "$DB_CONNECTION" = sqlite ] || echo "lost a variable it needs"
            (sleep 2; echo late > late) > /dev/null 2>&1 &
            exit 7
            SH;
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $this->assertNotFalse($server);
        $address = str_replace(':', '/', (string) stream_socket_get_name($server, false));
        $variables = ['SECRET' => 'x', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => 'x', 'PATH' => '/usr/local/bin:/usr/bin:/bin', 'HOME' => '/home/x'];
        $process = new Process([$closed, '.', '--', 'bash', '-c', $inside, '-', $dir, $address], $dir, $variables);
        $this->assertSame([7, ''], [$process->run(), trim($process->getOutput())], $process->getErrorOutput());
        Sleep::sleep(3);
        $this->assertSame(['inside'], array_values(array_diff((array) scandir($dir), ['.', '..'])), 'a process left behind goes on');
        unlink("{$dir}/inside");
        // It looks at the room itself: when something stayed open, nothing is run.
        file_put_contents("{$dir}/open.sh", str_replace('mount -o remount,bind,ro "$place"', 'true', (string) file_get_contents($closed)));
        chmod("{$dir}/open.sh", 0755);
        $process = new Process(["{$dir}/open.sh", '.', '--', 'touch', 'ran'], $dir, $variables);
        $this->assertNotSame(0, $process->run());
        $this->assertStringContainsString('the room is open', $process->getErrorOutput());
        $this->assertFileDoesNotExist("{$dir}/ran");
        unlink("{$dir}/open.sh");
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

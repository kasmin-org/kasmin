<?php

namespace Tests\Unit\Ci;

use FilesystemIterator;
use KasminCi\Dependencies\Archive;
use KasminCi\Dependencies\Installation;
use KasminCi\Dependencies\Locks;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

require_once dirname(__DIR__, 2).'/ci/dependencies/load.php';

/**
 * What the review of the nightly dependency updates is shown must be what gets installed: archives two programs could read in two ways are
 * refused, and Composer and npm say themselves what they install. The archives are built here byte by byte.
 *
 * @phpstan-import-type Side from Installation
 * @phpstan-import-type Seen from Installation
 */
class DependencyArchiveTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/kasmin-archive-'.bin2hex(random_bytes(6));
        mkdir("{$this->dir}/out", 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $file) {
            if ($file instanceof SplFileInfo) {
                $file->isDir() && ! $file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
        }
        rmdir($this->dir);
        parent::tearDown();
    }

    public function test_an_ordinary_archive_is_unpacked(): void
    {
        $long = 'package/'.str_repeat('deep/', 30).'x.js';
        $files = $this->unpack('npm', (string) gzencode(self::header('package/', '', '5').self::file('package/index.js', 'one').self::extended("path={$long}").self::file('short', 'two').self::file('package/./b.js', 'three').self::file('package/b.js', 'three').str_repeat("\0", 10240)));
        $this->assertSame(['b.js' => hash('sha256', 'three'), substr($long, 8) => hash('sha256', 'two'), 'index.js' => hash('sha256', 'one')], $files);
        $this->assertSame('two', file_get_contents("{$this->dir}/out/".substr($long, 8)));

        $this->tearDown();
        $this->setUp();
        $files = $this->unpack('composer', self::zip([['a-b-1/', ''], ['a-b-1/src/A.php', '<?php echo 1;'], ['a-b-1/link', 'src/A.php', 'mode' => 0xA1FF]], 'abc'), 'abc');
        $this->assertSame(['link' => 'link:src/A.php', 'src/A.php' => hash('sha256', '<?php echo 1;')], $files);
        $this->assertSame('src/A.php', readlink("{$this->dir}/out/link"));
    }

    /** @return iterable<string, array{string, string, string}> kind, archive, part of the reason */
    public static function tricks(): iterable
    {
        $end = str_repeat("\0", 1024);
        $good = self::file('package/index.js', 'harmless');
        $tar = fn (string $tar): string => (string) gzencode($tar);
        yield 'attack B-01: one block of zeros, then more files' => ['npm', $tar($good.str_repeat("\0", 512).self::file('package/index.js', 'evil').self::file('package/hidden.js', 'evil').$end), 'behind its end'];
        yield 'files behind the end' => ['npm', $tar($good.$end.self::file('package/hidden.js', 'evil').$end), 'behind its end'];
        yield 'a second stream of gzip' => ['npm', gzencode($good).gzencode(self::file('package/hidden.js', 'evil').$end), 'behind its end'];
        yield 'a second stream behind the end' => ['npm', gzencode($good.$end).gzencode(self::file('package/hidden.js', 'evil').$end), 'behind its end'];
        yield 'rubbish behind the stream' => ['npm', gzencode($good.$end).'x', 'behind its end'];
        yield 'the same name twice' => ['npm', $tar($good.self::file('package/index.js', 'evil').$end), 'a name twice'];
        yield 'the same name in another spelling' => ['npm', $tar($good.self::file('package/INDEX.js', 'evil').$end), 'a name twice'];
        yield 'the same name with other bytes' => ['npm', $tar(self::file("package/\u{E9}.js", 'a').self::file("package/e\u{301}.js", 'b').$end), 'a name twice'];
        yield 'a file that is a folder too' => ['npm', $tar(self::file('package/a', 'x').self::file('package/a/b.js', 'evil').$end), 'a name twice'];
        yield 'out of the folder' => ['npm', $tar(self::file('package/../../x.js', 'evil').$end), 'no file should have'];
        yield 'a backslash' => ['npm', $tar(self::file('package/..\\x.js', 'evil').$end), 'no file should have'];
        yield 'beside the folder' => ['npm', $tar($good.self::file('other/x.js', 'evil').$end), 'beside its folder'];
        yield 'a file without a folder' => ['npm', $tar($good.self::file('x.js', 'evil').$end), 'beside its folder'];
        yield 'a link' => ['npm', $tar($good.self::header('package/l', '/etc/passwd', '2').$end), 'neither a file nor a folder'];
        yield 'a hard link' => ['npm', $tar($good.self::header('package/l', 'package/index.js', '1').$end), 'neither a file nor a folder'];
        yield 'an old file of GNU' => ['npm', $tar($good.self::header('package/s', '', 'S').$end), 'neither a file nor a folder'];
        yield 'another size in the extended header' => ['npm', $tar(self::extended('size=600').self::file('package/x.js', str_repeat('a', 100)).$end), 'unusual extended header'];
        yield 'a path for all files' => ['npm', $tar(self::extended('path=package/x.js', 'g').$good.$end), 'unusual extended header'];
        yield 'two names for one file' => ['npm', $tar(self::extended('path=package/x.js').self::extended('path=package/y.js').$good.$end), 'unusual entries'];
        yield 'something behind the name' => ['npm', $tar(self::file("package/a.js\0evil", 'x').$end), 'behind its end'];
        yield 'a damaged header' => ['npm', $tar(substr_replace($good, 'P', 0, 1).$end), 'damaged header'];
        yield 'no end' => ['npm', $tar($good), 'has no end'];
        yield 'a bomb' => ['npm', $tar(self::file('package/zeros', str_repeat("\0", 60_000_000)).$end), 'too large to be read'];
        yield 'no gzip' => ['npm', $good.$end, 'damaged'];

        $a = ['a/A.php', '<?php // harmless'];
        yield 'another name in front of the file' => ['composer', self::zip([$a + ['local' => 'a/B.php']]), 'says two things'];
        yield 'another size in front of the file' => ['composer', self::zip([$a + ['size' => 3]]), 'says two things'];
        yield 'a file only the headers know' => ['composer', self::zip([$a, ['a/evil.php', '<?php evil();', 'hidden' => true]]), 'bytes that belong to nothing'];
        yield 'something in front' => ['composer', 'x'.self::zip([$a]), 'bytes that belong to nothing'];
        yield 'something behind' => ['composer', self::zip([$a]).'x', 'bytes that belong to nothing'];
        yield 'an archive in the comment' => ['composer', self::zip([$a], self::zip([['a/A.php', '<?php evil();']])), 'no clear end'];
        yield 'twice in a ZIP' => ['composer', self::zip([$a, ['a/A.php', '<?php evil();']]), 'a name twice'];
        yield 'other letters in a ZIP' => ['composer', self::zip([$a, ['a/a.PHP', '<?php evil();']]), 'a name twice'];
        yield 'out of the folder in a ZIP' => ['composer', self::zip([$a, ['a/../../x.php', '<?php evil();']]), 'no file should have'];
        yield 'an absolute path' => ['composer', self::zip([['/etc/x.php', '<?php evil();']]), 'no file should have'];
        yield 'through a link' => ['composer', self::zip([['a/dir', '/tmp', 'mode' => 0xA1FF], ['a/dir/x.php', '<?php evil();']]), 'a name twice'];
        yield 'a second name in a field' => ['composer', self::zip([$a + ['extra' => pack('vv', 0x7075, 12).pack('CV', 1, crc32('a/A.php')).'a/B.php']]), 'unusual additional fields'];
        yield 'encrypted' => ['composer', self::zip([$a + ['flags' => 1]]), 'unusual form'];
        yield 'a device' => ['composer', self::zip([$a + ['mode' => 0x21FF]]), 'neither a file nor a folder'];
        yield 'another checksum' => ['composer', self::zip([$a + ['crc' => 1]]), 'another size or checksum'];
        yield 'made from another commit' => ['composer', self::zip([$a], 'def'), 'from another commit'];
        yield 'a bomb in a ZIP' => ['composer', self::zip([['a/zeros', str_repeat("\0", 60_000_000)]]), 'too large to be read'];
        yield 'nothing' => ['composer', self::zip([]), 'is empty'];
    }

    #[DataProvider('tricks')]
    public function test_an_archive_two_programs_could_read_in_two_ways_is_refused(string $kind, string $archive, string $reason): void
    {
        try {
            $this->unpack($kind, $archive, $kind === 'composer' && str_contains($reason, 'commit') ? 'abc' : '');
        } catch (RuntimeException $e) {
            $this->assertMatchesRegularExpression("/{$reason}/", $e->getMessage());

            return;
        }
        $this->fail('accepted');
    }

    public function test_what_is_installed_decide_composer_and_npm(): void
    {
        $vite = 'node_modules/vite';
        [$x, $mac, $odd] = ['node_modules/x', 'node_modules/x-mac', 'node_modules/odd'];
        $composer = fn (string $key): array => [$key => [['name' => 'a/b', 'version' => '1.0', 'dist' => ['type' => 'zip', 'url' => 'https://u/r', 'reference' => 'r']]]];
        $plan = Installation::plan(self::side([$vite], [$vite, $x]), self::side([$vite], [$vite, $x, $odd], [$mac, $odd]), $composer('packages-dev'), $composer('packages-dev'));
        // Refused by the check of npm and yet in its list: in doubt it is installed.
        $this->assertSame(['composer' => ['old' => [], 'new' => []], 'npm' => ['old' => [$x], 'new' => [$x, $odd]], 'elsewhere' => [$mac]], $plan);
        $this->assertSame([], Installation::plan(self::side([$x], [$vite, $x]), self::side([], [$vite, $x]), [], [])['npm']['new'], 'without vite in the build nothing is only a tool');
        $this->assertSame(['a/b'], Installation::plan(self::side([], [], [], ['c/d']), self::side([], [], [], ['c/d']), [], $composer('packages-dev'))['composer']['new']);

        // Attack B-02: what the entry says about systems is never interpreted here.
        $entry = fn (string $name, array $more = []): array => ['version' => '1', 'resolved' => "https://registry.npmjs.org/{$name}.tgz", 'integrity' => 'sha512-x', ...$more];
        $lock = ['packages' => ['' => [], $x => $entry('x', ['os' => ['any'], 'dev' => true]), $mac => $entry('mac', ['os' => ['darwin']])]];
        $changes = array_column(Locks::changes('npm', [], $lock, $plan), null, 'name');
        $this->assertSame(['tool', 'archive', 'build', 'elsewhere'], [$changes['x']['role'], $changes['x']['code'], $changes['x-mac']['role'], $changes['x-mac']['code']]);

        // A tool that becomes part of a release was never read completely: all of it is new.
        $risen = ['npm' => ['old' => [$x], 'new' => []], 'composer' => ['old' => ['a/b'], 'new' => []], 'elsewhere' => []];
        $this->assertSame([['x', '', 'build', '']], array_map(fn (array $c): array => [$c['name'], $c['from'], $c['role'], $c['old_url']], Locks::changes('npm', ['packages' => [$x => $entry('x')]], ['packages' => [$x => $entry('x')]], $risen)));
        $this->assertSame([['a/b', '', 'installed']], array_map(fn (array $c): array => [$c['name'], $c['from'], $c['role']], Locks::changes('composer', $composer('packages-dev'), $composer('packages'), $risen)));

        // Bundled in an archive that did not change, and a program under a name another package has.
        $bundle = fn (string $version): array => ['packages' => [$x => $entry('x'), "{$x}/node_modules/in" => ['version' => $version, 'inBundle' => true]]];
        $this->assertStringContainsString('inside of an archive that did not change', implode('', Locks::changes('npm', $bundle('1'), $bundle('2'))[0]['stop']));
        $this->assertStringContainsString('the program vite, which node_modules/vite has', implode('', Locks::changes('npm', [], ['packages' => [$x => $entry('x', ['bin' => ['vite' => 'x.js']]), $vite => $entry('vite', ['bin' => ['vite' => 'v.js']])]])[0]['stop']));
    }

    public function test_a_file_nobody_was_shown_stops_the_release(): void
    {
        $seen = [self::seen('npm', 'node_modules/x', ['index.js' => hash('sha256', 'one'), '.gitignore' => hash('sha256', 'docs')]), self::seen('composer', 'a/b', ['B.php' => hash('sha256', 'b')])];
        $compare = fn (array $more = []): string => $this->compared(array_filter($more, is_string(...)), $seen);
        $this->assertSame('', $compare());
        $this->assertStringContainsString('hidden.js: it is installed, but the archive does not show it', $compare(['node_modules/x/hidden.js' => 'evil']));
        $this->assertStringContainsString('index.js: something else is installed', $compare(['node_modules/x/index.js' => 'evil']));
        $this->assertStringContainsString('.npmignore: it is installed', $compare(['node_modules/x/.npmignore' => 'evil']));
        $this->assertStringContainsString('B.php: something else is installed', $compare(['vendor/a/b/B.php' => 'evil']));
        $this->assertStringContainsString('belongs to no package was installed: z/z.php', $compare(['vendor/z/z.php' => 'evil']));
        $this->assertStringContainsString('belongs to no package was installed: node_modules/z/z.js', $compare(['node_modules/z/z.js' => 'evil']));
        $this->assertStringContainsString('from its repository instead of the archive', $compare(['vendor/composer/installed.json' => '{"packages":[{"name":"a/b","install-path":"../a/b","installation-source":"source"}]}']));
        $this->assertStringContainsString('in an unusual place', $compare(['vendor/composer/installed.json' => '{"packages":[{"name":"a/b","install-path":"../../app","installation-source":"dist"}]}']));
        $this->assertStringContainsString('something else than the lock file says: c/d', $compare(['vendor/composer/installed.json' => '{"packages":[{"name":"a/b","install-path":"../a/b","installation-source":"dist"},{"name":"c/d","install-path":"../c/d","installation-source":"dist"}]}']));
        $this->assertStringContainsString('npm without the tools installed node_modules/y although it did not say so', $compare(['node_modules.names' => "node_modules/x\nnode_modules/y\n"]));
        // Attack B-02 once more, from the other side: called "not installed", and yet it is there.
        $this->assertStringContainsString('it is installed, but nobody was shown its files', $this->compared([], [self::seen('npm', 'node_modules/y', null)]));
    }

    /**
     * What the comparison says about an installation with these files more, or others.
     *
     * @param  array<array-key, string>  $more
     * @param  list<Seen>  $seen
     */
    private function compared(array $more, array $seen): string
    {
        $root = "{$this->dir}/".bin2hex(random_bytes(4));
        foreach ([
            'node_modules/x/index.js' => 'one', 'node_modules/x/.npmignore' => 'docs', 'node_modules/y/y.js' => 'y', 'node_modules/.bin/x' => '', 'node_modules/.package-lock.json' => '{}', 'node_modules.names' => "node_modules/x\n",
            'vendor/a/b/B.php' => 'b', 'vendor/autoload.php' => '', 'vendor/composer/autoload_real.php' => '', 'vendor.names' => "a/b\n",
            'vendor/composer/installed.json' => '{"packages":[{"name":"a/b","install-path":"../a/b","installation-source":"dist"}]}',
            ...$more,
        ] as $path => $text) {
            if (! is_dir(dirname("{$root}/{$path}"))) {
                mkdir(dirname("{$root}/{$path}"), 0777, true);
            }
            file_put_contents("{$root}/{$path}", $text);
        }
        $lock = ['packages' => ['' => [], 'node_modules/x' => ['version' => '2', 'resolved' => 'u'], 'node_modules/y' => ['version' => '1', 'resolved' => 'u']]];
        $side = self::side(['node_modules/x'], ['node_modules/x', 'node_modules/y'], [], ['a/b']);
        $result = Installation::compare($root, $seen, $side, ['packages' => [['name' => 'a/b']], 'packages-dev' => []], $lock);

        return implode("\n", [...$result['stop'], ...array_merge(...$result['broken'])]);
    }

    /**
     * @param  list<string>  $build
     * @param  list<string>  $all
     * @param  list<string>  $elsewhere
     * @param  list<string>  $composer
     * @return Side
     */
    private static function side(array $build, array $all, array $elsewhere = [], array $composer = []): array
    {
        return ['composer' => $composer, 'npm' => $all, 'build' => $build, 'elsewhere' => $elsewhere];
    }

    /**
     * @param  array<string, string>|null  $files  null: npm is said to leave it out
     * @return Seen
     */
    private static function seen(string $manager, string $path, ?array $files): array
    {
        return ['files' => $files, 'change' => [
            'manager' => $manager, 'name' => $path, 'from' => '1', 'to' => '2', 'old_url' => '', 'new_url' => '', 'old_integrity' => '', 'new_integrity' => '', 'role' => 'build', 'code' => $files === null ? 'elsewhere' : 'archive',
            'stop' => [], 'look' => [], 'repository' => '', 'tag' => '', 'commit' => '', 'paths' => [$path], 'platform' => false,
        ]];
    }

    /** @return array<string, string> */
    private function unpack(string $kind, string $archive, string $commit = ''): array
    {
        file_put_contents("{$this->dir}/archive", $archive);

        return Archive::unpack($kind, "{$this->dir}/archive", "{$this->dir}/out", $commit);
    }

    private static function header(string $path, string $link, string $type, int $size = 0): string
    {
        $head = str_pad($path, 100, "\0")."0000644\0"."0000000\0"."0000000\0".sprintf("%011o\0", $size)."00000000000\0".'        '.$type.str_pad($link, 100, "\0")."ustar\00000".str_repeat("\0", 247);

        return substr_replace($head, sprintf("%06o\0 ", array_sum((array) unpack('C*', $head))), 148, 8);
    }

    private static function file(string $path, string $text, string $type = '0'): string
    {
        return self::header($path, '', $type, strlen($text)).str_pad($text, (int) ceil(strlen($text) / 512) * 512, "\0");
    }

    private static function extended(string $record, string $type = 'x'): string
    {
        $length = strlen($record) + 2;
        $length += strlen((string) ($length + strlen((string) $length)));

        return self::file('PaxHeader/x', "{$length} {$record}\n", $type);
    }

    /**
     * @param  list<array{0: string, 1: string, mode?: int, local?: string, size?: int, extra?: string, flags?: int, crc?: int, hidden?: bool}>  $files  size, local: only in front of the file; hidden: not in the directory
     */
    private static function zip(array $files, string $comment = ''): string
    {
        $data = $directory = '';
        $count = 0;
        foreach ($files as $file) {
            [$path, $text] = $file;
            $packed = (string) gzdeflate($text);
            $crc = $file['crc'] ?? crc32($text);
            $extra = $file['extra'] ?? '';
            $flags = $file['flags'] ?? 0;
            $name = $file['local'] ?? $path;
            if (! ($file['hidden'] ?? false)) {
                $mode = $file['mode'] ?? (str_ends_with($path, '/') ? 0x41ED : 0x81A4);
                $directory .= pack('VCCvvvVVVVvvvvvVV', 0x02014B50, 20, 3, 20, $flags, 8, 0, $crc, strlen($packed), strlen($text), strlen($path), strlen($extra), 0, 0, 0, $mode << 16, strlen($data)).$path.$extra;
                $count++;
            }
            $data .= pack('VvvvVVVVvv', 0x04034B50, 20, $flags, 8, 0, $crc, strlen($packed), $file['size'] ?? strlen($text), strlen($name), 0).$name.$packed;
        }

        return $data.$directory.pack('VvvvvVVv', 0x06054B50, 0, 0, $count, $count, strlen($directory), strlen($data), strlen($comment)).$comment;
    }
}

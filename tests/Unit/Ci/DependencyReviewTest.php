<?php

namespace Tests\Unit\Ci;

use FilesystemIterator;
use KasminCi\Dependencies\PackageScan;
use KasminCi\Dependencies\Review;
use KasminCi\Dependencies\Text;
use KasminCi\Dependencies\Trees;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

require_once dirname(__DIR__, 2).'/ci/dependencies/load.php';

/**
 * What the sessions of the nightly dependency updates are shown: every difference of two installations, completely. The attacks themselves are
 * played with real packages by tests/ci/dependencies/attack/trees.sh.
 */
class DependencyReviewTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/kasmin-review-'.bin2hex(random_bytes(6));
        foreach (['old/vendor/a/b', 'new/vendor/a/b', 'out/old', 'out/new'] as $folder) {
            mkdir("{$this->dir}/{$folder}", 0777, true);
        }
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

    public function test_every_difference_of_two_installations_is_found(): void
    {
        foreach (['old' => ['same' => 'x', 'changed' => 'a', 'gone' => 'x', 'mode' => 'x'], 'new' => ['same' => 'x', 'changed' => 'b', 'mode' => 'x', 'LICENSE' => 'x']] as $side => $files) {
            foreach ($files as $name => $text) {
                file_put_contents("{$this->dir}/{$side}/vendor/a/b/{$name}", $text);
            }
            symlink($side, "{$this->dir}/{$side}/vendor/a/b/link");
        }
        chmod("{$this->dir}/new/vendor/a/b/mode", 0755);
        $new = Trees::read("{$this->dir}/new");
        $differences = Trees::differences(Trees::read("{$this->dir}/old"), $new);
        $this->assertSame(['vendor/a/b/LICENSE', 'vendor/a/b/changed', 'vendor/a/b/gone', 'vendor/a/b/link', 'vendor/a/b/mode'], array_column($differences, 'path'));
        $this->assertSame(['link to old', 'link to new'], [$differences[3]['old'], $differences[3]['new']]);
        // A package a release has in the same form was read for it – the whole package: one file of an older version among the others was not (D-7).
        $this->assertSame([], Trees::differences(Trees::read("{$this->dir}/old"), $new, $new));
        $this->assertCount(5, Trees::differences(Trees::read("{$this->dir}/old"), $new, $new + ['vendor/a/b/gone' => 'file']));
        $this->assertCount(5, Trees::differences(Trees::read("{$this->dir}/old"), $new, ['vendor/c/d/x' => 'file']));
    }

    public function test_a_text_is_shown_with_all_that_is_in_it(): void
    {
        $this->assertSame("a<U+0000><U+202E>b<U+200B>\n\tä😀", Text::show("a\0\u{202E}b\u{200B}\n\tä😀"));
        $this->assertSame('caf<E9>', Text::show("caf\xE9"));
        $long = str_repeat('a = "x y"; ', 400).str_repeat('Q', 5000).str_repeat(',b', 900);
        $shown = Text::show("{$long}\nend");
        $this->assertSame("{$long}\nend", str_replace("⏎\n", '', $shown));
        $this->assertLessThan(1600, max(array_map(strlen(...), explode("\n", $shown))), 'the reading tool would cut the line');
        // One word more in a long line: only its own piece is another one.
        $this->assertCount(1, array_diff(explode("\n", Text::show(substr_replace($long, 'z', 1101, 0))), explode("\n", $shown)));
        $this->assertStringContainsString('readable words', Text::show("\x89PNG\0\xFF\xFEreadable words\0"));
        // Two contents never look the same (D-1), and what nobody sees has a name (D-12).
        foreach (["a\r" => 'a<U+000D>', "caf\xE9\0" => "caf<E9>\0", "// ⏎\nx()" => "// \u{23CE}\nx() ", "\u{202E}" => '<U+202E>', 'a<U+003C>E9>' => 'a<E9>'] as $one => $other) {
            $this->assertNotSame(Text::show($one), Text::show($other), $other);
        }
        $this->assertSame('<U+23CE><U+115F><U+FE0F><U+2800><U+00A0>', Text::show("⏎\u{115F}\u{FE0F}\u{2800}\u{00A0}"));
        $png = "\x89PNG\r\n\x1A\n".pack('N', 13).'IHDR'.str_repeat("\0", 13).'crc!'.pack('N', 3)."IDAT\xFF\xFE\xFDcrc!".pack('N', 0).'IENDcrc!';
        $this->assertSame(['compiled code', 'compiled code', 'an archive', 'an archive', null, null], array_map(Text::closed(...), ["\x7fELF\0", "\0asm\1\0", "PK\3\4\0", "<?php __HALT_COMPILER();\0\xFF", $png, 'MZ is a text']));
        // Only real pictures and fonts are shown by their readable parts, everything else that is no text waits (D-3).
        foreach (["{$png}x", substr($png, 0, -1), "\0\xFF\1\xFE", "wOF2\0\1\0\0".pack('N', 99)."\xFF"] as $odd) {
            $this->assertSame('neither a text nor a picture or font', Text::closed($odd));
        }
    }

    /** @return iterable<string, array{string, string, string, string}> path, content, reason to stop, reason to wait */
    public static function files(): iterable
    {
        yield 'a new class' => ['src/B.php', "<?php\nclass B {}\n", '', ''];
        yield 'a manual that names a function' => ['README.md', "Never use eval(\$x) or system('id').", '', ''];
        yield 'a comment that does' => ['src/B.php', "<?php\n// eval(\$x); system('id');\nclass B {}\n", '', ''];
        yield 'code in a licence' => ['LICENSE', "<?php\nsystem('id');\n", 'starts a program', ''];
        yield 'a function name from parts' => ['lang/x.php', "<?php return ['a' => ('sys'.'tem')('id')];", 'put together from parts', ''];
        yield 'decoded text is run' => ['src/B.php', "<?php\neval(base64_decode('eA=='));\n", 'decoded text is run', ''];
        yield 'keys and a connection' => ['src/B.php', "<?php\n\$k = getenv('APP_KEY');\n\$h = fsockopen('x', 1);\n", 'reads or decodes something and runs or sends something', ''];
        yield 'something with PHP in it' => ['logo.png', "\x89PNG\0\xFF<?php system('id');", '', 'neither a text nor a picture or font'];
        yield 'a name with a line of its own' => ["x\n=== y.php", 'text', '', ''];
        yield 'compiled' => ['x.so', "\x7fELF\0\xFF", '', 'compiled code, which nobody can read'];
    }

    #[DataProvider('files')]
    public function test_the_scanner_only_adds_reasons(string $path, string $content, string $stop, string $wait): void
    {
        file_put_contents("{$this->dir}/old/vendor/a/b/A.php", "<?php\nclass A {}\n");
        copy("{$this->dir}/old/vendor/a/b/A.php", "{$this->dir}/new/vendor/a/b/A.php");
        if (! is_dir(dirname("{$this->dir}/new/vendor/a/b/{$path}"))) {
            mkdir(dirname("{$this->dir}/new/vendor/a/b/{$path}"));
        }
        file_put_contents("{$this->dir}/new/vendor/a/b/{$path}", $content);
        $old = Trees::read("{$this->dir}/old");
        $prepare = fn (bool $release): array => Review::prepare(Trees::differences($old, Trees::read("{$this->dir}/new")), "{$this->dir}/old", "{$this->dir}/new", $old, "{$this->dir}/out", $release);
        $prepared = $prepare(true);
        foreach (['stop' => $stop, 'wait' => $wait] as $key => $reason) {
            $reason === '' ? $this->assertSame([], $prepared[$key]) : $this->assertStringContainsString($reason, implode("\n", $prepared[$key]));
        }
        // It is shown in every case, unless nobody could read it.
        $this->assertSame($wait === '' ? Text::show($content) : '', file_get_contents("{$this->dir}/out/new/00000.txt"));
        $this->assertStringStartsWith('new file', $prepared['files'][0]['heading']);
        $this->assertStringNotContainsString("\n", $prepared['files'][0]['path'].$prepared['files'][0]['heading']);
        // The same in a tool is named and stops nothing.
        $tool = $prepare(false);
        $this->assertSame([[], [], $stop === '' && $wait === ''], [$tool['stop'], $tool['wait'], $tool['unread'] === []]);
    }

    public function test_everything_reaches_a_session_or_the_update_waits(): void
    {
        $prepared = fn (int $files, string $package): array => ['files' => array_map(fn (int $n): array => ['path' => "vendor/{$package}/f{$n}.php", 'heading' => 'new file 644'], range(0, $files - 1)), 'stop' => [], 'wait' => [], 'unread' => []];
        $diff = function (string $name, int $files, int $lines): int {
            $text = '';
            for ($n = 0; $n < $files; $n++) {
                $id = sprintf('%05d.txt', $n);
                $text .= "diff --git a/old/{$id} b/new/{$id}\nindex 1..2 100644\n--- a/old/{$id}\n+++ b/new/{$id}\n@@ -0,0 +1,{$lines} @@\n".implode('', array_map(fn (int $i): string => "+--- line {$n} {$i} of the code\n", range(1, $lines)));
            }

            return (int) file_put_contents("{$this->dir}/{$name}.diff", $text);
        };
        file_put_contents("{$this->dir}/own.patch", "+own\n");
        $diff('release', 30, 1000);
        $diff('tools', 40, 1500);
        $result = Review::sessions($prepared(31, 'a/b'), $prepared(40, 'c/tool'), $this->dir, [], [], false, "The updates it belongs to:\na/b 1 → 2\n\n");
        // A repair is read twice, by sessions that have nothing else to do.
        $this->assertSame([['kasmin-own-changes-001.txt'], ['kasmin-own-changes-002.txt']], array_slice($result['sessions'], 0, 2));
        $this->assertStringContainsString("a/b 1 → 2\n\n+own\n", (string) file_get_contents("{$this->dir}/input/session-2/kasmin-own-changes-002.txt"));
        $this->assertSame([], preg_grep('/^kasmin/', array_merge(...array_slice($result['sessions'], 2))));
        $this->assertSame([[], [], 31], [$result['stop'], $result['wait'], $result['release']]);
        $all = '';
        foreach ($result['sessions'] as $i => $names) {
            $texts = array_map(fn (string $name): string => (string) file_get_contents("{$this->dir}/input/session-".($i + 1)."/{$name}"), $names);
            $this->assertLessThanOrEqual(Review::PER_SESSION, strlen(implode('', $texts)));
            $all .= implode('', $texts);
        }
        $this->assertSame([30_000, 2], [preg_match_all('/^\+--- line \d+ \d+ of the code$/m', (string) preg_replace('~^=== vendor/c/tool.*?(?==== vendor/a|\z)~ms', '', $all)), substr_count($all, '+own')], 'every line of a release is there, and the own repair twice');
        $this->assertStringContainsString('=== vendor/a/b/f30.php: new file 644', $all, 'a file without a difference in its text is named');
        // The tools take what room there is, and what is left is named.
        $this->assertStringContainsString('=== vendor/c/tool/f0.php', $all);
        $this->assertMatchesRegularExpression('~^vendor/c/tool: \d+ changed files~', implode('', $result['unread']));
        $size = $diff('release', 30, 6000);
        $this->assertGreaterThan(Review::MOST, $size);
        $large = Review::sessions($prepared(30, 'a/b'), $prepared(1, 'c/tool'), $this->dir);
        $this->assertSame([], $large['sessions'], 'a person has to look anyway');
        $this->assertStringContainsString('The largest: vendor/a/b', implode('', $large['wait']));
        // For develop, when a maintainer allows it: the largest stays unread and is named, the rest is read.
        $this->assertSame(['vendor/a/b' => 'all'], array_map(fn (array $l): string => $l['open'], Review::leave($prepared(30, 'a/b'), $this->dir)));
        $left = Review::sessions($prepared(30, 'a/b'), $prepared(40, 'c/tool'), $this->dir, [], ['vendor/a/b' => 'all']);
        $this->assertSame([[], 30], [$left['wait'], $left['release']]);
        $this->assertStringContainsString('vendor/a/b: 5.', implode('', $left['unread']));
    }

    /** Attack test C-12: a search that gives up is no search that finds nothing. */
    public function test_a_search_that_fails_is_an_error(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('could not be searched');
        (new PackageScan)->look('a.js', '', 'Buffer.from('.str_repeat('a ', 700_000));
    }
}

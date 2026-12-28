<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

use Normalizer;
use RuntimeException;

/**
 * Unpacks the archive of one package for the review, and only when there is no doubt what is in it.
 *
 * Programs disagree about odd archives: GNU tar ends at the first block of zeros, npm reads on; "unzip" believes the headers in front of the
 * files, others the directory at the end. Whoever builds such an archive shows the review one package and installs another. So this reader
 * is no imitation of npm or Composer: it accepts only archives every program must read in the same way – no byte that belongs to nothing,
 * no name twice, nothing but files and folders (in a ZIP also links) – and throws a reason for everything else. Whether the installer really
 * got the same files is compared afterwards (Installation.php).
 *
 * @phpstan-type Entry array{path: string, type: 'file'|'link'|'folder', size: int, at: int, method: int, packed: int, crc: int|null}
 */
final class Archive
{
    /** More than any package of Kasmin needs, and little enough for the disk and the memory of a job. */
    private const int MAX_BYTES = 400_000_000;

    private const int MAX_FILES = 30_000;

    /** As Composer says it: a hundred times the archive, and more than 50 MB, is a bomb. */
    private const int MAX_RATIO = 100;

    private const int BOMB = 50_000_000;

    private const int CHUNK = 1 << 16;

    /**
     * @param  string  $kind  "npm" (gzip and tar) or "composer" (ZIP)
     * @param  string  $commit  the commit GitHub has to name in a ZIP, '' = not checked
     * @return array<string, string> the path without the outer folder => SHA-256 of the content, or "link:" and its target
     */
    public static function unpack(string $kind, string $file, string $to, string $commit = ''): array
    {
        return $kind === 'npm' ? self::tar($file, $to) : self::zip($file, $to, $commit);
    }

    /** @return array<string, string> */
    private static function tar(string $file, string $to): array
    {
        $tar = "{$to}.tar";
        self::gunzip($file, $tar);
        try {
            $in = self::open($tar);

            return self::write($in, self::tarEntries($in, (int) filesize($tar)), $to);
        } finally {
            unlink($tar);
        }
    }

    /** One stream of gzip and nothing behind it: what comes after the first one is read by some programs and not by others. */
    private static function gunzip(string $file, string $to): void
    {
        $in = self::open($file);
        $out = fopen($to, 'wb');
        $zip = inflate_init(ZLIB_ENCODING_GZIP);
        if ($out === false || $zip === false) {
            throw new RuntimeException('it could not be unpacked');
        }
        $size = $read = 0;
        $limit = self::limit((int) filesize($file));
        do {
            $chunk = (string) fread($in, 8192);
            if ($chunk === '') {
                throw new RuntimeException('its archive ends too early');
            }
            $read += strlen($chunk);
            $text = @inflate_add($zip, $chunk);
            if ($text === false) {
                throw new RuntimeException('its archive is damaged');
            }
            $size += strlen($text);
            if ($size > $limit) {
                throw new RuntimeException(self::large());
            }
            fwrite($out, $text);
        } while (inflate_get_status($zip) !== ZLIB_STREAM_END);
        fclose($out);
        if (inflate_get_read_len($zip) !== filesize($file)) {
            throw new RuntimeException('its archive goes on behind its end');
        }
    }

    /**
     * @param  resource  $in
     * @return list<Entry>
     */
    private static function tarEntries($in, int $length): array
    {
        if ($length % 512 !== 0) {
            throw new RuntimeException('its archive is no complete tar');
        }
        $entries = [];
        $name = null;
        for ($at = 0; $at < $length; $at += 512) {
            $head = self::bytes($in, $at, 512);
            if (trim($head, "\0") === '') {
                self::onlyZeros($in, $at, $length);

                return $name === null && $length - $at >= 1024 ? $entries : throw new RuntimeException('its archive ends too early');
            }
            $sum = array_sum((array) unpack('C*', substr_replace($head, str_repeat(' ', 8), 148, 8)));
            if (preg_match('/^[ 0]*([0-7]+)[ \0]*$/D', substr($head, 148, 8), $match) !== 1 || octdec($match[1]) !== $sum) {
                throw new RuntimeException('its archive has a damaged header');
            }
            if (preg_match('/^ *([0-7]+)[ \0]*$/D', substr($head, 124, 12), $match) !== 1) {
                throw new RuntimeException('its archive has a size in an unusual form');
            }
            $size = (int) octdec($match[1]);
            $type = $head[156];
            $data = $at + 512;
            $at += (int) ceil($size / 512) * 512;
            if ($at >= $length) {
                throw new RuntimeException('its archive ends too early');
            }
            if (in_array($type, ['x', 'g', 'L'], true)) {
                if ($name !== null || $size > 65536) {
                    throw new RuntimeException('its archive has unusual entries');
                }
                $text = self::bytes($in, $data, $size);
                $path = $type === 'L' ? rtrim($text, "\0") : self::attributes($text, $size, $type === 'g');
                $name = $type === 'g' ? null : $path;

                continue;
            }
            $path = $name !== null && $name !== '' ? $name : self::tarName($head);
            $name = null;
            // "0" and a zero byte: a file; "5": a folder. A link npm would leave out, everything else has no place in a package.
            if (! in_array($type, ['0', "\0", '5'], true) || ($type === '5' && $size > 0) || ($type !== '5' && str_ends_with($path, '/'))) {
                throw new RuntimeException('its archive has an entry that is neither a file nor a folder: '.self::plain($path));
            }
            if (trim(substr($head, 157, 100), "\0") !== '') {
                throw new RuntimeException('its archive has a file with the target of a link: '.self::plain($path));
            }
            $entries[] = ['path' => $path, 'type' => $type === '5' ? 'folder' : 'file', 'size' => $size, 'at' => $data, 'method' => 0, 'packed' => $size, 'crc' => null];
        }

        throw new RuntimeException('its archive has no end');
    }

    private static function tarName(string $head): string
    {
        $text = function (int $at, int $length) use ($head): string {
            $parts = explode("\0", substr($head, $at, $length), 2);
            if (trim($parts[1] ?? '', "\0") !== '') {
                throw new RuntimeException('its archive has a name with something behind its end');
            }

            return $parts[0];
        };
        $prefix = substr($head, 257, 6) === "ustar\0" ? $text(345, 155) : '';

        return ($prefix === '' ? '' : "{$prefix}/").$text(0, 100);
    }

    /**
     * The path from an extended header. A size, a link or a character set given there would be believed by some programs only.
     */
    private static function attributes(string $text, int $length, bool $global): string
    {
        $path = '';
        $seen = [];
        for ($at = 0; $at < $length;) {
            if (preg_match('/\G([1-9]\d{0,5}) ([A-Za-z][\w.]*)=/A', $text, $match, 0, $at) !== 1 || $at + (int) $match[1] > $length || ($text[$at + (int) $match[1] - 1] ?? '') !== "\n") {
                throw new RuntimeException('its archive has a damaged extended header');
            }
            $key = $match[2];
            $start = $at + strlen($match[0]);
            $at += (int) $match[1];
            if (isset($seen[$key]) || ($global && $key !== 'comment') || preg_match('/^(path|comment|[acm]time|[ug]id|[ug]name|LIBARCHIVE\.creationtime|SCHILY\.(dev|ino|nlink|fflags))$/D', $key) !== 1) {
                throw new RuntimeException('its archive has an unusual extended header ('.self::plain($key).')');
            }
            $seen[$key] = true;
            if ($key === 'path') {
                $path = substr($text, $start, $at - 1 - $start);
                if ($path === '') {
                    throw new RuntimeException('its archive has a file without a name');
                }
            }
        }

        return $path;
    }

    /** @return array<string, string> */
    private static function zip(string $file, string $to, string $commit): array
    {
        $in = self::open($file);
        $length = (int) filesize($file);
        $tail = self::bytes($in, max(0, $length - 65557), min($length, 65557));
        // The end record has to be the last thing in the file, and its signature may stand there only once: programs look for it backwards.
        $at = strpos($tail, "PK\5\6");
        if ($at === false || strrpos($tail, "PK\5\6") !== $at || strlen($tail) - $at < 22) {
            throw new RuntimeException('its archive has no clear end');
        }
        $end = self::numbers('vdisk/vfirst/vhere/vcount/Vsize/Vat/vcomment', substr($tail, $at + 4, 18));
        $start = $length - strlen($tail) + $at;
        if ($end['disk'] !== 0 || $end['first'] !== 0 || $end['here'] !== $end['count'] || $end['count'] === 0xFFFF || $end['at'] === 0xFFFFFFFF
            || $start + 22 + $end['comment'] !== $length || $start !== $end['at'] + $end['size']) {
            throw new RuntimeException('its archive has bytes that belong to nothing');
        }
        $comment = substr($tail, $at + 22);
        if ($commit !== '' && $comment !== $commit) {
            throw new RuntimeException('its archive was made from another commit than the lock file names');
        }
        $entries = [];
        $next = 0;
        $at = $end['at'];
        for ($n = 0; $n < $end['count']; $n++) {
            $head = self::numbers('Vsign/Cversion/Csystem/vneeds/vflags/vmethod/Vtime/Vcrc/Vpacked/Vsize/vname/vextra/vcomment/vdisk/vinternal/Vmode/Vat', self::bytes($in, $at, 46));
            if ($head['sign'] !== 0x02014B50 || $at + 46 + $head['name'] + $head['extra'] + $head['comment'] > $start) {
                throw new RuntimeException('its archive has a damaged directory');
            }
            $path = self::bytes($in, $at + 46, $head['name']);
            self::extra(self::bytes($in, $at + 46 + $head['name'], $head['extra']));
            $at += 46 + $head['name'] + $head['extra'] + $head['comment'];
            // Flags: 3 = the sizes follow the data, 11 = the name is UTF-8, 1 and 2 = how hard it was packed. Encryption and the rest are refused.
            if (($head['flags'] & ~0x080E) !== 0 || ! in_array($head['method'], [0, 8], true) || $head['disk'] !== 0) {
                throw new RuntimeException('its archive has an entry of an unusual form: '.self::plain($path));
            }
            // The files follow each other without a gap, and each has the same header in front of it.
            if ($head['at'] !== $next) {
                throw new RuntimeException('its archive has bytes that belong to nothing');
            }
            $local = self::numbers('Vsign/vneeds/vflags/vmethod/Vtime/Vcrc/Vpacked/Vsize/vname/vextra', self::bytes($in, $next, 30));
            $later = ($head['flags'] & 8) !== 0;
            $same = fn (string $key): bool => $local[$key] === $head[$key] || ($later && $local[$key] === 0);
            if ($local['sign'] !== 0x04034B50 || $local['flags'] !== $head['flags'] || $local['method'] !== $head['method'] || ! $same('crc') || ! $same('packed') || ! $same('size')
                || self::bytes($in, $next + 30, $local['name']) !== $path) {
                throw new RuntimeException('its archive says two things about '.self::plain($path));
            }
            self::extra(self::bytes($in, $next + 30 + $local['name'], $local['extra']));
            $data = $next + 30 + $local['name'] + $local['extra'];
            $next = $data + $head['packed'];
            if ($later) {
                $record = pack('V3', $head['crc'], $head['packed'], $head['size']);
                $signed = self::bytes($in, $next, 16) === "PK\7\x08{$record}";
                if (! $signed && self::bytes($in, $next, 12) !== $record) {
                    throw new RuntimeException('its archive says two things about '.self::plain($path));
                }
                $next += $signed ? 16 : 12;
            }
            $entries[] = ['path' => $path, 'type' => self::zipType($head, $path), 'size' => $head['size'], 'at' => $data, 'method' => $head['method'], 'packed' => $head['packed'], 'crc' => $head['crc']];
        }
        if ($at !== $start || $next !== $end['at']) {
            throw new RuntimeException('its archive has bytes that belong to nothing');
        }

        return self::write($in, $entries, $to);
    }

    /**
     * @param  array<string, int>  $head
     * @return 'file'|'link'|'folder'
     */
    private static function zipType(array $head, string $path): string
    {
        $mode = $head['system'] === 3 ? $head['mode'] >> 28 : 0;
        $folder = str_ends_with($path, '/');

        return match (true) {
            $folder && in_array($mode, [0, 4], true) && $head['size'] === 0 => 'folder',
            ! $folder && in_array($mode, [0, 8], true) && ($head['mode'] & 0x10) === 0 => 'file',
            ! $folder && $mode === 10 && $head['size'] > 0 && $head['size'] < 1024 => 'link',
            default => throw new RuntimeException('its archive has an entry that is neither a file nor a folder: '.self::plain($path)),
        };
    }

    /** Extra fields that say when and for whom a file was packed. Others (another name, larger sizes) are believed by some programs only. */
    private static function extra(string $text): void
    {
        for ($at = 0; $at < strlen($text); $at += 4 + $field['size']) {
            $field = strlen($text) - $at >= 4 ? self::numbers('vid/vsize', substr($text, $at, 4)) : ['id' => 0, 'size' => 0];
            if (! in_array($field['id'], [0x5455, 0x7875, 0x5855, 0x000A], true) || $at + 4 + $field['size'] > strlen($text)) {
                throw new RuntimeException('its archive has unusual additional fields');
            }
        }
    }

    /**
     * Writes the entries without the one folder that is around everything.
     *
     * @param  resource  $in
     * @param  list<Entry>  $entries
     * @return array<string, string>
     */
    private static function write($in, array $entries, string $to): array
    {
        if (count($entries) > self::MAX_FILES || array_sum(array_column($entries, 'size')) > self::limit(array_sum(array_column($entries, 'packed')))) {
            throw new RuntimeException(self::large());
        }
        $list = $links = $spelled = $folders = [];
        $outer = null;
        foreach ($entries as $entry) {
            // "./" means nothing for any program.
            $parts = array_values(array_filter(explode('/', $entry['type'] === 'folder' ? rtrim($entry['path'], '/') : $entry['path']), fn (string $part): bool => $part !== '.'));
            if (! mb_check_encoding($entry['path'], 'UTF-8') || preg_match('/[\p{Cc}\x5c]/u', $entry['path']) === 1 || array_intersect($parts, ['', '..']) !== [] || $parts === []) {
                throw new RuntimeException('its archive has a name no file should have: '.self::plain($entry['path']));
            }
            $outer ??= $parts[0];
            if ($parts[0] !== $outer || (count($parts) === 1 && $entry['type'] !== 'folder')) {
                throw new RuntimeException('its archive has something beside its folder: '.self::plain($entry['path']));
            }
            $path = implode('/', array_slice($parts, 1));
            // The very same file twice is untidy, but everybody ends with it (vite-plugin-full-reload 1.2.0 is packed like that).
            if ($entry['type'] === 'file' && isset($list[$path])) {
                if (self::copy($in, $entry, "{$to}.twice") !== $list[$path]) {
                    throw new RuntimeException('its archive has a name twice, with different contents: '.self::plain($path));
                }
                unlink("{$to}.twice");

                continue;
            }
            // Otherwise the same name twice, also in another spelling, or a file that is a folder as well: the last one wins, or the first, or both.
            for ($n = 2; $n <= count($parts); $n++) {
                $part = implode('/', array_slice($parts, 1, $n - 1));
                $folder = $n < count($parts) || $entry['type'] === 'folder';
                $plain = self::spelling($part);
                if (($spelled[$plain] ?? $part) !== $part || isset($list[$part]) || isset($links[$part]) || (! $folder && isset($folders[$part]))) {
                    throw new RuntimeException('its archive has a name twice: '.self::plain($part));
                }
                $spelled[$plain] = $part;
                if ($folder) {
                    $folders[$part] = true;
                }
            }
            if ($entry['type'] === 'folder') {
                continue;
            }
            $hash = self::copy($in, $entry, $entry['type'] === 'link' ? null : "{$to}/{$path}");
            if ($entry['type'] === 'link') {
                $links[$path] = $hash;
            } else {
                $list[$path] = $hash;
            }
        }
        if ($list === []) {
            throw new RuntimeException('its archive is empty');
        }
        // Links last, so nothing is ever written through one.
        foreach ($links as $path => $target) {
            self::folder(dirname("{$to}/{$path}"));
            symlink($target, "{$to}/{$path}");
            $list[$path] = "link:{$target}";
        }
        ksort($list, SORT_STRING);

        return $list;
    }

    /**
     * @param  resource  $in
     * @param  Entry  $entry
     * @return string its checksum; of a link its target
     */
    private static function copy($in, array $entry, ?string $file): string
    {
        $out = null;
        if ($file !== null) {
            self::folder(dirname($file));
            $out = fopen($file, 'xb');
            if ($out === false) {
                throw new RuntimeException('it could not be unpacked');
            }
        }
        $zip = $entry['method'] === 8 ? inflate_init(ZLIB_ENCODING_RAW) : null;
        if ($zip === false) {
            throw new RuntimeException('it could not be unpacked');
        }
        $sum = hash_init('sha256');
        $crc = hash_init('crc32b');
        $size = 0;
        $kept = '';
        for ($left = $entry['packed'], $at = $entry['at']; $left > 0; $left -= $length, $at += $length) {
            $length = min($left, self::CHUNK);
            $text = self::bytes($in, $at, $length);
            if ($zip !== null) {
                if (inflate_get_status($zip) === ZLIB_STREAM_END) {
                    throw new RuntimeException('its archive has bytes that belong to nothing');
                }
                $text = @inflate_add($zip, $text);
                if ($text === false) {
                    throw new RuntimeException('its archive is damaged');
                }
            }
            $size += strlen($text);
            if ($size > $entry['size']) {
                break;
            }
            hash_update($sum, $text);
            hash_update($crc, $text);
            if ($out !== null) {
                fwrite($out, $text);
            } else {
                $kept .= $text;
            }
        }
        if ($out !== null) {
            fclose($out);
        }
        $whole = $zip === null || (inflate_get_status($zip) === ZLIB_STREAM_END && inflate_get_read_len($zip) === $entry['packed']);
        if ($size !== $entry['size'] || ! $whole || ($entry['crc'] !== null && hexdec(hash_final($crc)) !== $entry['crc'])) {
            throw new RuntimeException('its archive has a file of another size or checksum than it says: '.self::plain($entry['path']));
        }

        return $file === null ? $kept : hash_final($sum);
    }

    /** The same for names that look alike or are one name on another system. */
    private static function spelling(string $name): string
    {
        $plain = Normalizer::normalize($name, Normalizer::FORM_KC);

        return mb_strtolower(is_string($plain) ? $plain : $name);
    }

    private static function folder(string $path): void
    {
        if (! is_dir($path) && ! mkdir($path, 0755, true)) {
            throw new RuntimeException('it could not be unpacked');
        }
    }

    private static function limit(int $packed): int
    {
        return min(self::MAX_BYTES, max(self::BOMB, $packed * self::MAX_RATIO));
    }

    private static function large(): string
    {
        return 'it is too large to be read: more than '.(self::MAX_BYTES / 1_000_000).' MB, '.self::MAX_FILES.' files or '.self::MAX_RATIO.' times its archive';
    }

    /** @return resource */
    private static function open(string $file)
    {
        $in = @fopen($file, 'rb');

        return $in === false ? throw new RuntimeException('its archive cannot be read') : $in;
    }

    /** @param resource $in */
    private static function onlyZeros($in, int $at, int $length): void
    {
        for (; $at < $length; $at += self::CHUNK) {
            if (trim(self::bytes($in, $at, min(self::CHUNK, $length - $at)), "\0") !== '') {
                throw new RuntimeException('its archive goes on behind its end');
            }
        }
    }

    /** @param resource $in */
    private static function bytes($in, int $at, int $length): string
    {
        if ($length === 0) {
            return '';
        }
        fseek($in, $at);
        $text = $length > 0 ? stream_get_contents($in, $length) : false;

        return $text === false || strlen($text) !== $length ? throw new RuntimeException('its archive ends too early') : $text;
    }

    /** @return array<string, int> */
    private static function numbers(string $form, string $text): array
    {
        $numbers = [];
        foreach ((array) unpack($form, $text) as $key => $value) {
            $numbers[(string) $key] = is_int($value) ? $value : 0;
        }

        return $numbers;
    }

    private static function plain(string $text): string
    {
        return mb_substr((string) preg_replace('/[^\x20-\x7E]+/', '?', $text), 0, 120);
    }
}

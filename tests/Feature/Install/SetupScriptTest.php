<?php

namespace Tests\Feature\Install;

use Dotenv\Dotenv;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\Support\Minisign;
use Tests\TestCase;
use ZipArchive;

/**
 * The set-up script installer/kasmin-setup.php (0.46.2 and later: the checks of the environment and the database version). Its functions are
 * loaded without running the script; the CI job "Installer" runs the whole script on the command line and in the browser.
 */
class SetupScriptTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        if (! defined('KASMIN_SETUP_FUNCTIONS_ONLY')) {
            define('KASMIN_SETUP_FUNCTIONS_ONLY', true);
        }
        require_once base_path('installer/kasmin-setup.php');
        $this->dir = sys_get_temp_dir().'/kasmin-setup-test-'.Str::random(8);
        File::ensureDirectoryExists($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_the_access_code_is_kept_in_a_php_file_that_shows_nothing_over_http(): void
    {
        $code = \ks_access_code($this->dir)['code'];

        $this->assertMatchesRegularExpression('/^[A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4}$/', $code);
        $file = $this->dir.'/kasmin-setup-code.php';
        $this->assertStringStartsWith('<?php http_response_code(403);', (string) file_get_contents($file));
        $this->assertStringContainsString($code, (string) file_get_contents($file), 'readable via FTP');
        // What the web server delivers is what PHP outputs when it runs the file – that it can only be read via FTP, with a
        // link to the documentation; never the code.
        $run = new Process([PHP_BINARY, $file]);
        $run->run();
        $this->assertStringContainsString('Diese Datei ist nur per FTP abrufbar.', $run->getOutput());
        $this->assertStringContainsString('This file can only be read via FTP.', $run->getOutput());
        $this->assertStringContainsString('https://www.kasmin.org/docs/latest/installation/web-hosting/#access-code', $run->getOutput());
        $this->assertStringNotContainsString($code, $run->getOutput());
        $this->assertSame($code, \ks_access_code($this->dir)['code'], 'the code stays the same');
    }

    public function test_the_public_address_is_detected_from_the_page_and_checked(): void
    {
        // Filled in with the address of the page, only to be confirmed; https behind a proxy as well.
        $this->assertSame('https://club.example.org', \ks_detected_url(['HTTPS' => 'on', 'HTTP_HOST' => 'club.example.org']));
        $this->assertSame('https://club.example.org', \ks_detected_url(['HTTP_X_FORWARDED_PROTO' => 'https', 'HTTP_HOST' => 'club.example.org']));
        $this->assertSame('http://localhost:8080', \ks_detected_url(['HTTP_HOST' => 'localhost:8080']));
        $this->assertMatchesRegularExpression('#^http://[A-Za-z0-9.:-]+$#', \ks_detected_url(['HTTP_HOST' => 'evil.example/"><script>']), 'nothing but a host');

        $this->assertNull(\ks_public_url_problem('https://club.example.org/', 'en'));
        $this->assertNull(\ks_public_url_problem('https://club.example.org:8443', 'en'));
        $this->assertNull(\ks_public_url_problem('http://localhost:8080', 'en'));
        $this->assertStringContainsString('https://', (string) \ks_public_url_problem('http://club.example.org', 'en'));
        $this->assertStringContainsString('https://', (string) \ks_public_url_problem('http://club.example.org', 'de'));
        foreach (['', 'club.example.org', 'https://club.example.org/public', 'https://club.example.org/?a=1', 'https://u:p@club.example.org'] as $wrong) {
            $this->assertNotNull(\ks_public_url_problem($wrong, 'en'), $wrong);
        }
    }

    public function test_wrong_access_codes_are_delayed_per_address_and_never_lock_the_script(): void
    {
        // 0.47.1: before, 5 wrong codes of anybody locked the script for everybody.
        $slept = [];
        $sleep = function (int $seconds) use (&$slept): void {
            $slept[] = $seconds;
        };
        $code = \ks_access_code($this->dir)['code'];
        $this->assertTrue(\ks_check_access_code($this->dir, strtolower(str_replace('-', ' ', $code)), '198.51.100.7', $sleep), 'case and dashes do not matter');
        $this->assertSame([], $slept, 'the right code is answered at once');
        $start = time() - 200;
        for ($i = 1; $i <= 12; $i++) { // one after the other: each one after the answer to the one before
            $this->assertFalse(\ks_check_access_code($this->dir, 'WRONG-CODE-'.$i, '203.0.113.9', $sleep, $start + 11 * $i));
        }
        $this->assertSame([2, 3, 4, 5, 6, 7, 8, 9, 10, 10, 10, 10], $slept, '2 seconds, a little more for every further wrong code, at most 10');
        $file = (string) file_get_contents($this->dir.'/kasmin-setup-code.php');
        $this->assertStringNotContainsString('203.0.113.9', $file, 'no address in plain text');
        $this->assertSame([12], array_column(\ks_access_code($this->dir)['wrong'], 0));

        // Nobody is locked out: the right code works at once from another address – and from the same one.
        $slept = [];
        $this->assertTrue(\ks_check_access_code($this->dir, $code, '198.51.100.7', $sleep));
        $this->assertFalse(\ks_check_access_code($this->dir, 'X', '198.51.100.7', $sleep));
        $this->assertSame([2], $slept, 'the wrong codes of another address do not slow this one down');
        $this->assertTrue(\ks_check_access_code($this->dir, $code, '203.0.113.9', $sleep));
        $this->assertSame([1], array_column(\ks_access_code($this->dir)['wrong'], 0), 'the right code clears the count of its address');

        // After an hour the count starts again; the file keeps the code.
        $slept = [];
        $this->assertFalse(\ks_check_access_code($this->dir, 'X', '198.51.100.7', $sleep, time() + 3601));
        $this->assertSame([2], $slept);
        $this->assertSame($code, \ks_access_code($this->dir)['code']);

        // A code file of 0.46.2 (with its count of wrong codes) still works: the old count no longer locks anything.
        file_put_contents($this->dir.'/kasmin-setup-code.php', "<?php exit; /* Kasmin set-up\nAccess code: {$code}\nWrong codes: 5 (after 5 the set-up is locked; delete this file for a new code)\n*/\n");
        $this->assertTrue(\ks_check_access_code($this->dir, $code, '198.51.100.7', $sleep));

        unlink($this->dir.'/kasmin-setup-code.php'); // what the person does via FTP
        $new = \ks_access_code($this->dir)['code'];
        $this->assertNotSame($code, $new);
        $this->assertTrue(\ks_check_access_code($this->dir, $new, '198.51.100.7', $sleep));
    }

    public function test_behind_cloudflare_the_delay_counts_per_visitor_and_the_header_of_anybody_else_is_ignored(): void
    {
        // The ranges are asked from Cloudflare only for a request with CF-Connecting-IP, and kept a day next to the script.
        $asked = 0;
        $answer = json_encode(['success' => true, 'result' => ['ipv4_cidrs' => ['173.245.48.0/20'], 'ipv6_cidrs' => ['2400:cb00::/32']]]);
        $get = function (string $url) use (&$asked, &$answer): string {
            $this->assertSame('https://api.cloudflare.com/client/v4/ips', $url);
            $asked++;

            return (string) $answer;
        };
        $now = 1_800_000_000;
        $this->assertSame('192.0.2.5', \ks_client_address(['REMOTE_ADDR' => '192.0.2.5'], $this->dir, $get, $now));
        $this->assertSame(0, $asked, 'no header, no request to Cloudflare');
        $this->assertSame('203.0.113.7', \ks_client_address(['REMOTE_ADDR' => '173.245.48.10', 'HTTP_CF_CONNECTING_IP' => '203.0.113.7'], $this->dir, $get, $now));
        $this->assertSame('203.0.113.8', \ks_client_address(['REMOTE_ADDR' => '2400:cb00::1', 'HTTP_CF_CONNECTING_IP' => '203.0.113.8'], $this->dir, $get, $now));
        $this->assertSame('192.0.2.5', \ks_client_address(['REMOTE_ADDR' => '192.0.2.5', 'HTTP_CF_CONNECTING_IP' => '203.0.113.7'], $this->dir, $get, $now), 'not from Cloudflare');
        $this->assertSame('173.245.48.10', \ks_client_address(['REMOTE_ADDR' => '173.245.48.10', 'HTTP_CF_CONNECTING_IP' => 'x'], $this->dir, $get, $now));
        $this->assertSame(1, $asked, 'kept in the file');
        $file = $this->dir.'/kasmin-setup-cloudflare.php';
        $run = new Process([PHP_BINARY, $file]);
        $run->run();
        $this->assertSame('', $run->getOutput(), 'the file shows nothing over HTTP');

        // A day later asked again; a wrong answer keeps the ranges, and the next try waits ten minutes.
        $answer = json_encode(['success' => true, 'result' => ['ipv4_cidrs' => ['0.0.0.0/0'], 'ipv6_cidrs' => []]]);
        $this->assertSame('203.0.113.7', \ks_client_address(['REMOTE_ADDR' => '173.245.48.10', 'HTTP_CF_CONNECTING_IP' => '203.0.113.7'], $this->dir, $get, $now + 86401));
        $this->assertSame('192.0.2.5', \ks_client_address(['REMOTE_ADDR' => '192.0.2.5', 'HTTP_CF_CONNECTING_IP' => '203.0.113.7'], $this->dir, $get, $now + 86500));
        $this->assertSame(2, $asked);
        $this->assertSame([], \ks_cloudflare_validate(['success' => true, 'result' => ['ipv4_cidrs' => ['173.245.48.1'], 'ipv6_cidrs' => []]]));
        $this->assertSame(['173.245.48.0/20'], \ks_cloudflare_validate(['success' => true, 'result' => ['ipv4_cidrs' => ['173.245.48.0/20']]]));

        // Without any list (Cloudflare not reachable) the address of the connection counts.
        unlink($file);
        $failing = function () use (&$asked): string {
            $asked++;

            throw new RuntimeException('not reachable');
        };
        $this->assertSame('173.245.48.10', \ks_client_address(['REMOTE_ADDR' => '173.245.48.10', 'HTTP_CF_CONNECTING_IP' => '203.0.113.7'], $this->dir, $failing, $now));
        $this->assertSame([], \ks_cleanup($this->dir, $this->dir.'/kasmin-setup.php'));
        $this->assertFileDoesNotExist($file, 'deleted at the end');
    }

    public function test_many_wrong_codes_at_once_hold_only_a_few_php_workers(): void
    {
        // Every waiting answer holds a PHP worker; 100 wrong codes at once held 100 of them.
        $slept = [];
        $sleep = function (int $seconds) use (&$slept): void {
            $slept[] = $seconds;
        };
        $code = \ks_access_code($this->dir)['code'];
        $now = time();
        for ($i = 1; $i <= 20; $i++) {
            $this->assertFalse(\ks_check_access_code($this->dir, 'WRONG-'.$i, '203.0.113.9', $sleep, $now));
        }
        $this->assertSame([2], $slept, 'one address waits once at a time; the other requests are answered at once');
        $this->assertSame([20], array_column(\ks_access_code($this->dir)['wrong'], 0), 'all are counted');

        $slept = [];
        foreach (['198.51.100.1', '198.51.100.2', '198.51.100.3', '198.51.100.4'] as $address) {
            $this->assertFalse(\ks_check_access_code($this->dir, 'WRONG', $address, $sleep, $now));
        }
        $this->assertSame([2, 2], $slept, 'at most '.KASMIN_CODE_MAX_WAITING.' wait at the same time');
        $this->assertTrue(\ks_check_access_code($this->dir, $code, '198.51.100.5', $sleep, $now), 'the right code works meanwhile');

        // Once the answers are sent, the next wrong code of the address waits again, a little longer.
        $slept = [];
        $this->assertFalse(\ks_check_access_code($this->dir, 'WRONG', '203.0.113.9', $sleep, $now + 11));
        $this->assertSame([10], $slept);
    }

    public function test_the_release_list_is_kept_ten_minutes_in_the_session_and_fetched_once(): void
    {
        // 0.47.1: GitHub allows 60 requests an hour per IP address, shared on a web host.
        $prefix = 'https://github.com/kasmin-org/kasmin/releases/download/';
        $calls = 0;
        $get = function (string $url) use (&$calls, $prefix): string {
            $calls++;

            return (string) json_encode([['tag_name' => 'v1.2.0', 'html_url' => 'https://github.com/kasmin-org/kasmin/releases/tag/v1.2.0', 'published_at' => '2027-01-01T00:00:00Z',
                'body' => str_repeat('Release notes ', 500), 'author' => ['login' => 'someone'],
                'assets' => [['name' => 'kasmin-v1.2.0.zip', 'browser_download_url' => $prefix.'v1.2.0/kasmin-v1.2.0.zip', 'uploader' => ['login' => 'someone']]]]]);
        };
        $session = [];
        $now = 1_800_000_000;
        $list = \ks_github_releases($get, $session, $now);
        $this->assertSame(['v1.2.0'], array_column(\ks_release_list(false, null, $list), 'tag'));
        $this->assertSame(['v1.2.0'], array_column(\ks_release_list(false, null, \ks_github_releases($get, $session, $now + 599)), 'tag'));
        $this->assertSame(1, $calls, 'one request in ten minutes');
        $this->assertStringNotContainsString('Release notes', (string) json_encode($session), 'only what the script needs is kept');
        $this->assertStringNotContainsString('someone', (string) json_encode($session));
        \ks_github_releases($get, $session, $now + 601);
        $this->assertSame(2, $calls, 'asked again after ten minutes');
        \ks_github_releases($get);
        $this->assertSame(3, $calls, 'the command line has no session');

        // The limit of GitHub: a clear message with the time it ends, and no further request until then.
        $limited = function () use (&$calls, $now): string {
            $calls++;
            \ks_check_rate_limit(403, ['x-ratelimit-remaining' => '0', 'x-ratelimit-reset' => (string) ($now + 1800)], $now);

            return '[]';
        };
        $session = [];
        try {
            \ks_github_releases($limited, $session, $now);
            $this->fail('the limit is reported');
        } catch (\KasminRateLimited $e) {
            $this->assertSame($now + 1800, $e->reset);
            $de = \ks_rate_limit_message($e, 'de', $now);
            $this->assertStringContainsString('60 Abfragen pro Stunde', $de);
            $this->assertStringContainsString(gmdate('H:i', $now + 1800).' UTC', $de);
            $this->assertStringContainsString('in etwa 30 Minuten', $de);
            $this->assertStringContainsString('in about 30 minutes', \ks_rate_limit_message($e, 'en', $now));
        }
        $calls = 0;
        try {
            \ks_github_releases($limited, $session, $now + 600);
            $this->fail('still limited');
        } catch (\KasminRateLimited) {
            $this->assertSame(0, $calls, 'not asked before the reset');
        }
        $this->assertSame(['v1.2.0'], array_column(\ks_release_list(false, null, \ks_github_releases($get, $session, $now + 1801)), 'tag'), 'after the reset');

        // Other refusals are no limit (403 with requests left, 500); 429 with none left is one.
        \ks_check_rate_limit(403, ['x-ratelimit-remaining' => '12'], $now);
        \ks_check_rate_limit(500, ['x-ratelimit-remaining' => '0'], $now);
        $this->expectException(\KasminRateLimited::class);
        \ks_check_rate_limit(429, ['x-ratelimit-remaining' => '0'], $now);
    }

    public function test_a_reset_of_the_github_limit_far_away_waits_at_most_an_hour(): void
    {
        // GitHub counts per hour; a reset days away comes from a wrong clock of the server.
        $now = 1_800_000_000;
        try {
            \ks_check_rate_limit(403, ['x-ratelimit-remaining' => '0', 'x-ratelimit-reset' => (string) ($now + 30 * 86400)], $now);
            $this->fail('the limit is reported');
        } catch (\KasminRateLimited $e) {
            $this->assertSame($now + 3600, $e->reset);
        }
    }

    public function test_the_session_that_keeps_the_release_list_has_a_safe_cookie(): void
    {
        // The session decides which releases are offered; its cookie was PHP's default.
        $script = (string) file_get_contents(base_path('installer/kasmin-setup.php'));
        $web = substr($script, (int) strpos($script, '// Web'));
        $this->assertSame(1, preg_match('/session_name\(\'kasmin_setup\'\);\s*session_start\(\[(.*?)\]\);/s', $web, $start), 'a cookie of its own');
        foreach (["'cookie_httponly' => true", "'cookie_samesite' => 'Strict'", "'use_strict_mode' => true", "'use_only_cookies' => true", "'cookie_secure' =>"] as $option) {
            $this->assertStringContainsString($option, $start[1] ?? '');
        }
        $this->assertSame(1, substr_count($web, 'session_start('));
    }

    public function test_the_web_page_asks_github_at_most_once_per_call(): void
    {
        $script = (string) file_get_contents(base_path('installer/kasmin-setup.php'));
        $web = substr($script, (int) strpos($script, '// Web'));
        // One call in step 3 only (after the database answered in step 2), shared by the list and the choice.
        $this->assertSame(1, substr_count($web, 'ks_web_releases('), 'one request per call, shared by the installation and the list');
        $this->assertMatchesRegularExpression('/if \(\$showStep === 3 && \$unpacked === null\) \{\s*\[\$githubReleases, \$githubError\] = ks_web_releases\(/', $web);
        $this->assertSame(0, substr_count($web, 'ks_github_releases('), 'only through ks_web_releases(), after the access code');
        $this->assertSame(0, substr_count($web, 'ks_release_list($development)'), 'never a second fetch through ks_release_list()');
    }

    public function test_the_release_list_is_loaded_only_after_the_right_access_code(): void
    {
        // 0.47.2: before, every call of the page asked GitHub – also a stranger's, using up one of the 60
        // requests per hour of the IP address that the customers of a hoster share.
        $calls = 0;
        $get = function () use (&$calls): string {
            $calls++;

            return (string) json_encode([['tag_name' => 'v1.0.0', 'assets' => []]]);
        };
        $now = 1_800_000_000;
        $code = 'ABCD-EFGH-JKLM';
        $session = [];
        $this->assertSame([null, null], \ks_web_releases($session, 'en', $code, $get, $now));
        $session['kasmin_unlocked'] = 'yes';
        $this->assertSame([null, null], \ks_web_releases($session, 'en', $code, $get, $now));
        $session['kasmin_unlocked'] = $now; // the form of a pre-release build: no code bound to it
        $this->assertSame([null, null], \ks_web_releases($session, 'en', $code, $get, $now));
        \ks_unlock($session, $code, $now - \KASMIN_UNLOCK_TTL);
        $this->assertSame([null, null], \ks_web_releases($session, 'en', $code, $get, $now), 'opened too long ago');
        $this->assertSame(0, $calls, 'GitHub not asked without the code');

        \ks_unlock($session, $code, $now - 60);
        $this->assertStringNotContainsString($code, serialize($session), 'the code itself is not kept in the session');
        [$list, $error] = \ks_web_releases($session, 'en', $code, $get, $now);
        $this->assertSame([1, 'v1.0.0', null], [$calls, $list[0]['tag_name'] ?? null, $error]);
        \ks_web_releases($session, 'en', $code, $get, $now + 5);
        $this->assertSame(1, $calls, 'then kept in the session');

        // A new code (kasmin-setup-code.php deleted via FTP, e.g. because the old one was seen by
        // somebody) also closes the pages opened with the old one – before, they stayed open for up to 30 minutes.
        $this->assertTrue(\ks_unlocked($session, $code, $now));
        $this->assertFalse(\ks_unlocked($session, 'NPQR-STUV-WXYZ', $now));
        $this->assertFalse(\ks_unlocked($session, '', $now), 'no code (the file cannot be read): nothing is open');
        $this->assertSame([null, null], \ks_web_releases($session, 'en', 'NPQR-STUV-WXYZ', $get, $now + 10));
        $this->assertSame(1, $calls);

        // A reached limit of GitHub is a message, not an error of the page.
        $limited = ['kasmin_github_limited' => $now + 600];
        \ks_unlock($limited, $code, $now);
        [$list, $error] = \ks_web_releases($limited, 'en', $code, $get, $now);
        $this->assertNull($list);
        $this->assertStringContainsString('in about 10 minutes', (string) $error);

        // The page: the code is checked in a step of its own, which opens the session with a new id; installing needs it.
        $script = (string) file_get_contents(base_path('installer/kasmin-setup.php'));
        $web = substr($script, (int) strpos($script, '// Web'));
        $this->assertSame(1, substr_count($web, 'ks_check_access_code('));
        $this->assertLessThan(strpos($web, 'ks_web_releases('), strpos($web, 'ks_check_access_code('), 'the code before the list');
        $this->assertMatchesRegularExpression('/ks_check_access_code\(.*?session_regenerate_id\(true\);\s*ks_unlock\(\$_SESSION, \$accessCode\);/s', $web);
        // Without the code only in the first 60 minutes after the upload – then also the database must be local.
        $this->assertStringContainsString('} elseif (! $unlocked && $window === 0) {', $web);
        $this->assertSame(substr_count($web, 'ks_unlocked($_SESSION'), substr_count($web, 'ks_unlocked($_SESSION, $accessCode)'), 'every check with the current code');
        // In the 60 minutes only once the database has answered in this session.
        $this->assertStringContainsString('$databaseChecked = in_array(2, $done, true) && ($unlocked || ks_database_checked($_SESSION));', $web);
        $this->assertStringContainsString('ks_web_releases($_SESSION, $lang, $accessCode, null, null, $databaseChecked)', $web);
    }

    public function test_the_release_list_is_not_cached_in_the_temporary_folder_and_takes_only_kasmin_downloads(): void
    {
        $prefix = 'https://github.com/kasmin-org/kasmin/releases/download/';
        $release = fn (string $tag, string $zip, string $sha) => ['tag_name' => $tag, 'html_url' => 'https://github.com/kasmin-org/kasmin/releases/tag/'.$tag, 'published_at' => '2027-01-01T00:00:00Z',
            'assets' => [['name' => "kasmin-{$tag}.zip", 'browser_download_url' => $zip], ['name' => "kasmin-{$tag}.zip.sha256", 'browser_download_url' => $sha]]];
        // Another customer of a shared server places a list that points to their own package (older versions used it).
        $planted = sys_get_temp_dir().'/kasmin-setup-releases.json';
        file_put_contents($planted, (string) json_encode([$release('v9.9.9', 'https://evil.example/kasmin.zip', 'https://evil.example/kasmin.zip.sha256')]));
        touch($planted);
        try {
            $list = \ks_release_list(false, fn (string $url) => (string) json_encode([
                $release('v1.2.0', $prefix.'v1.2.0/kasmin-v1.2.0.zip', $prefix.'v1.2.0/kasmin-v1.2.0.zip.sha256'),
                $release('v1.1.0', 'https://evil.example/kasmin-v1.1.0.zip', 'https://evil.example/kasmin-v1.1.0.zip.sha256'),
                $release('v1.0.0', $prefix.'v0.9.0/kasmin-v1.0.0.zip', 'http://github.com/kasmin-org/kasmin/releases/download/v1.0.0/kasmin-v1.0.0.zip.sha256'),
            ]));
        } finally {
            @unlink($planted);
        }

        $this->assertSame(['v1.2.0', 'v1.1.0', 'v1.0.0'], array_column($list, 'tag'));
        $this->assertSame([$prefix.'v1.2.0/kasmin-v1.2.0.zip', null, null], array_column($list, 'zip'));
        $this->assertSame([$prefix.'v1.2.0/kasmin-v1.2.0.zip.sha256', null, null], array_column($list, 'sha'));
    }

    public function test_downloads_are_https_only(): void
    {
        $this->expectExceptionMessage('Only HTTPS downloads are allowed');
        \ks_http_get('http://github.com/kasmin-org/kasmin/releases/download/v1.0.0/kasmin-v1.0.0.zip');
    }

    public function test_a_package_without_a_checksum_or_with_a_wrong_one_is_not_installed(): void
    {
        $zip = $this->dir.'/package.zip';
        $archive = new ZipArchive;
        $archive->open($zip, ZipArchive::CREATE);
        $archive->addFromString('VERSION', '1.2.0');
        $archive->close();
        $hash = (string) hash_file('sha256', $zip);
        File::ensureDirectoryExists($this->dir.'/tmp');

        foreach ([null, ''] as $missing) {
            try {
                \ks_download_and_verify($zip, $missing, $this->dir.'/tmp', allowUnsigned: true);
                $this->fail('installed without a checksum');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('has no SHA-256 checksum', $e->getMessage());
            }
        }
        try {
            \ks_download_and_verify($zip, str_repeat('0', 64), $this->dir.'/tmp', allowUnsigned: true);
            $this->fail('installed with a wrong checksum');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Checksum mismatch', $e->getMessage());
        }
        file_put_contents($zip.'.sha256', $hash.'  package.zip'."\n");
        $this->assertFileExists(\ks_download_and_verify($zip, $zip.'.sha256', $this->dir.'/tmp', allowUnsigned: true));
        $this->assertFileExists(\ks_download_and_verify($zip, strtoupper($hash), $this->dir.'/tmp', allowUnsigned: true));
    }

    public function test_the_configuration_gets_a_one_time_token_for_install_and_a_daily_log(): void
    {
        copy(base_path('.env.example'), $this->dir.'/.env.example');
        $token = \ks_write_env($this->dir, ['driver' => 'mariadb', 'host' => 'localhost', 'port' => '3306', 'name' => 'kasmin', 'user' => 'kasmin', 'password' => 'p#ss'], 'https://club.example.org');

        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $token);
        $env = (string) file_get_contents($this->dir.'/.env');
        $this->assertSame(1, substr_count($env, 'KASMIN_INSTALL_TOKEN='));
        $this->assertStringContainsString("\nKASMIN_INSTALL_TOKEN={$token}\n", $env);
        $this->assertStringContainsString("\nLOG_STACK=daily\n", $env);
        $this->assertStringContainsString("\nLOG_LEVEL=warning\n", $env);
        $this->assertStringContainsString("\nAPP_DEBUG=false\n", $env);
        $this->assertStringContainsString("\nAPP_ENV=production\n", $env);
        // /install knows that the set-up script wrote the configuration (and with it the prefix of the tables).
        $this->assertMatchesRegularExpression('/^KASMIN_SETUP=script$/m', $env);
    }

    public function test_a_password_with_backslashes_or_dollars_is_written_so_that_kasmin_reads_it(): void
    {
        // The line replaced the one of .env.example as a preg_replace() replacement string, where "\\"
        // and "$1" mean something – "a\\b" became "a\b" in quotes, which phpdotenv refuses: Kasmin did not start.
        file_put_contents($this->dir.'/.env.example', "APP_KEY=\nDB_PASSWORD=\nDB_USERNAME=\n");
        foreach (['a\\b', 'x\\1y', 'p$1q\\', 'pw${HOME}', 'q"r # s', "tab\tend"] as $password) {
            \ks_write_env($this->dir, ['driver' => 'mariadb', 'host' => 'localhost', 'port' => '3306', 'name' => 'kasmin', 'user' => 'u\\$0', 'password' => $password], 'https://club.example.org');
            $values = Dotenv::parse((string) file_get_contents($this->dir.'/.env'));
            $this->assertSame($password, $values['DB_PASSWORD'] ?? null, $password);
            $this->assertSame('u\\$0', $values['DB_USERNAME'] ?? null);
        }
    }

    public function test_a_value_that_kasmin_would_read_back_differently_is_refused_before_anything_is_done(): void
    {
        // Phpdotenv turns a carriage return into a line break and drops a NUL byte, a line break lets
        // the line of a later key match inside the value, and Laravel's env() turns "null", "true" or "(empty)" into null,
        // true or "" and takes the quotes off '…' – the database was checked with the real value, and Kasmin then could not
        // connect (error 500 after the set-up, without saying why).
        file_put_contents($this->dir.'/.env.example', "DB_HOST=\nDB_PASSWORD=\nDB_USERNAME=\n");
        $db = ['driver' => 'mariadb', 'host' => 'localhost', 'port' => '3306', 'name' => 'kasmin', 'user' => 'kasmin'];
        $accepted = ['a\\b', 'p$1q\\', '${HOME}', '\\${HOME}', '$', "it's", 'q"r # s', ' lead', 'trail ', "tab\tend", 'a=b', 'ünï€', '', '\\n', '\\', '"', 'nullable', 'x"y"'];
        foreach ($accepted as $i => $password) {
            \ks_write_env($this->dir, $db + ['password' => $password], 'https://club.example.org');
            $parsed = Dotenv::parse((string) file_get_contents($this->dir.'/.env'))['DB_PASSWORD'] ?? null;
            $this->assertSame($password, $parsed, 'phpdotenv: '.json_encode($password));
            // What config/database.php gets: env() of Laravel.
            Env::getRepository()->set('KASMIN_SETUP_ROUND_TRIP_'.$i, (string) $parsed);
            $this->assertSame($password, Env::get('KASMIN_SETUP_ROUND_TRIP_'.$i), 'env(): '.json_encode($password));
            Env::getRepository()->clear('KASMIN_SETUP_ROUND_TRIP_'.$i);
        }

        $refused = ["cr\rx", "crlf\r\nx", "nl\nx", "x\nDB_USERNAME=evil", "nul\0x", 'null', 'NULL', '(null)', 'true', 'False', '(empty)', 'empty', "'quoted'", '"quoted"'];
        $messages = [];
        foreach ($refused as $password) {
            @unlink($this->dir.'/.env');
            $message = null;
            try {
                \ks_write_env($this->dir, $db + ['password' => $password], 'https://club.example.org');
            } catch (RuntimeException $e) {
                $message = $e->getMessage();
            }
            $this->assertNotNull($message, 'accepted: '.json_encode($password));
            $this->assertStringStartsWith('DB_PASSWORD: ', (string) $message);
            $messages[] = $message;
            $this->assertFileDoesNotExist($this->dir.'/.env');
        }
        $this->assertCount(2, array_unique($messages), 'one text for control characters, one for the rest: the value is never shown');
        // 0.48: the message says what to do – a new password at the hoster, then the setup again.
        foreach ($messages as $message) {
            $this->assertStringContainsString('What to do: change the password of the database at your hoster – in the database administration of the panel of your web hosting', $message);
            $this->assertStringContainsString('then run the setup again and enter the new password', $message);
            $this->assertStringContainsString('Was tun: Ändern Sie das Passwort der Datenbank bei Ihrem Hoster', $message);
            foreach (["cr\rx", "nul\0x", 'crlf', "'quoted'"] as $value) { // the value is never shown
                $this->assertStringNotContainsString($value, $message);
            }
        }
        $this->assertStringContainsString('What to do: create a database (or user) with another name', \ks_env_value_hint('DB_USERNAME'));
        $this->assertSame('', \ks_env_value_hint('APP_URL'));

        // The set-up says so before it connects to the database or downloads anything; the other fields too.
        foreach (['password' => 'null', 'user' => "a\nb", 'name' => "'k'", 'host' => "h\r"] as $field => $value) {
            $message = null;
            try {
                \ks_install('https://example.org/never.zip', null, $this->dir.'/target', array_replace($db + ['password' => 'pw'], [$field => $value]), 'https://club.example.org');
            } catch (RuntimeException $e) {
                $message = $e->getMessage();
            }
            $this->assertMatchesRegularExpression('/^DB_[A-Z]+: /', (string) $message, $field.' (not the database check: '.$message.')');
        }
        $this->expectExceptionMessage('APP_URL: ');
        \ks_install('https://example.org/never.zip', null, $this->dir.'/target', $db + ['password' => 'pw'], "https://club.example.org\nX=1");
    }

    public function test_the_version_of_the_database_server_is_read(): void
    {
        $this->assertSame(['MariaDB', '10.11.6'], \ks_database_version('10.11.6-MariaDB-1:10.11.6+maria~ubu2204'));
        $this->assertSame(['MariaDB', '10.6.12'], \ks_database_version('5.5.5-10.6.12-MariaDB'));
        $this->assertSame(['MySQL', '8.4.3'], \ks_database_version('8.4.3'));
        $this->assertSame(['MySQL', '8.0.36'], \ks_database_version('8.0.36-0ubuntu0.22.04.1'));
    }

    public function test_the_set_up_script_verifies_minisign_signatures(): void
    {
        $key = Minisign::keyPair();
        $this->assertSame($key['id'], \ks_minisign_key($key['public'])['id'] ?? null);
        $this->assertNull(\ks_minisign_key('RWnot-a-key'));
        $file = $this->dir.'/kasmin-v1.2.0.zip';
        $verify = function (string $minisig, ?string $name = 'kasmin-v1.2.0.zip', ?string $keyId = null) use ($file, $key): string {
            try {
                return \ks_minisign_verify($file, $minisig, $name, [$keyId ?? $key['id'] => $key['public']]);
            } catch (RuntimeException $e) {
                return 'refused: '.$e->getMessage();
            }
        };
        foreach ([true, false] as $hashed) { // "ED" (the default of minisign) and "Ed"
            file_put_contents($file, str_repeat('k', 2 * 1048576 + 3));
            $minisig = Minisign::sign($key, (string) file_get_contents($file), "timestamp:1767711627\tfile:kasmin-v1.2.0.zip\thashed", $hashed);
            $this->assertSame($key['id'], $verify($minisig));
            $this->assertSame($key['id'], $verify($minisig, null), 'a local package: the name is not checked');
            $this->assertSame('refused: the signature belongs to another package (key '.$key['id'].')', $verify($minisig, 'kasmin-v1.3.0.zip'));
            $this->assertSame('refused: the trusted comment of the signature was changed (key '.$key['id'].')', $verify(Minisign::withComment($minisig, 'file:kasmin-v1.2.0.zip')));
            $other = Minisign::keyPair();
            $this->assertSame('refused: the package was signed with an unknown key ('.$other['id'].')', $verify(Minisign::sign($other, (string) file_get_contents($file), 'file:kasmin-v1.2.0.zip', $hashed)));
            $forged = Minisign::sign($other, (string) file_get_contents($file), 'file:kasmin-v1.2.0.zip', $hashed, $key['id_bytes']);
            $this->assertSame('refused: the signature does not match the package (key '.$key['id'].')', $verify($forged), 'another key behind a known key id');
            $this->assertSame('refused: the package was signed with an unknown key ('.$key['id'].')', $verify($minisig, keyId: '0123456789ABCDEF'), 'a key id that does not belong to the key');
            file_put_contents($file, 'changed');
            $this->assertSame('refused: the signature does not match the package (key '.$key['id'].')', $verify($minisig));
        }
        $this->assertSame('refused: the signature file is not a minisign signature', $verify('not a signature'));
    }

    public function test_the_release_list_takes_the_signature_of_a_kasmin_download_only(): void
    {
        $prefix = 'https://github.com/kasmin-org/kasmin/releases/download/';
        $release = fn (string $tag, string $base) => ['tag_name' => $tag, 'html_url' => '', 'published_at' => '2027-01-01T00:00:00Z', 'assets' => [
            ['name' => "kasmin-{$tag}.zip", 'browser_download_url' => $prefix."{$tag}/kasmin-{$tag}.zip"], ['name' => "kasmin-{$tag}.zip.sha256", 'browser_download_url' => $prefix."{$tag}/kasmin-{$tag}.zip.sha256"],
            ['name' => "kasmin-{$tag}.zip.minisig", 'browser_download_url' => $base."kasmin-{$tag}.zip.minisig"],
        ]];
        $list = \ks_release_list(false, fn (string $url) => (string) json_encode([$release('v1.2.0', $prefix.'v1.2.0/'), $release('v1.1.0', 'https://evil.example/')]));
        $this->assertSame([$prefix.'v1.2.0/kasmin-v1.2.0.zip.minisig', null], array_column($list, 'sig'));
        $this->assertSame($prefix.'v1.2.0/kasmin-v1.2.0.zip.minisig', \ks_pick_release($list, '')['sig'] ?? null);
    }

    /**
     * The signature names the file, so the set-up script must take the file name from the tag, not
     * from the asset. A package of an older version, uploaded with its valid signature to a newer release, is no package of
     * that release (a rollback to a version with known holes).
     */
    public function test_a_release_only_offers_the_package_named_after_its_tag(): void
    {
        $prefix = 'https://github.com/kasmin-org/kasmin/releases/download/';
        $old = fn (string $suffix) => ['name' => 'kasmin-v1.2.0.zip'.$suffix, 'browser_download_url' => $prefix.'v1.3.0/kasmin-v1.2.0.zip'.$suffix];
        $list = \ks_release_list(false, fn (string $url) => (string) json_encode([
            ['tag_name' => 'v1.3.0', 'html_url' => '', 'published_at' => '2027-01-02T00:00:00Z', 'assets' => [$old(''), $old('.sha256'), $old('.minisig')]],
        ]));
        $this->assertSame([['zip' => null, 'sha' => null, 'sig' => null]], array_map(fn ($r) => array_intersect_key($r, ['zip' => 1, 'sha' => 1, 'sig' => 1]), $list));
        $this->assertNull(\ks_pick_release($list, 'v1.3.0'));
        $this->assertSame('kasmin-v1.3.0.zip', \ks_package_name('v1.3.0'));
        $this->assertSame('kasmin-dev-develop.zip', \ks_package_name('dev-develop'));
    }

    /**
     * Pre-releases are not signed and may be installed without a signature after the warning – so the
     * list outside the development mode takes only stable tags vX.Y.Z, also when a release with a suffix lacks the pre-release
     * flag of GitHub (otherwise it would be offered, unsigned, as the newest version).
     */
    public function test_the_release_list_offers_only_stable_tags_outside_the_development_mode(): void
    {
        $release = fn (string $tag, bool $pre = false) => ['tag_name' => $tag, 'prerelease' => $pre, 'html_url' => '', 'published_at' => '2027-01-01T00:00:00Z', 'assets' => []];
        $releases = [$release('v9.0.0-rc.1'), $release('v1.3.0-rc.1', true), $release('v1.2.0'), $release('dev-develop', true), $release('v1.1.0')];
        $this->assertSame(['v1.2.0', 'v1.1.0'], array_column(\ks_release_list(false, null, $releases), 'tag'));
        $this->assertSame(['dev-develop'], array_column(\ks_release_list(true, null, $releases), 'tag'));
    }

    /** The release dev-develop was published once; its files are replaced with every build. */
    public function test_a_development_build_has_the_date_of_its_package(): void
    {
        $release = fn (string $tag): array => ['tag_name' => $tag, 'prerelease' => str_starts_with($tag, 'dev-'), 'published_at' => '2026-12-07T01:49:34Z',
            'assets' => [['browser_download_url' => \KASMIN_DOWNLOAD_PREFIX.$tag.'/'.\ks_package_name($tag), 'updated_at' => '2026-12-19T15:51:40Z']]];
        $list = \ks_github_releases(fn (): string => (string) json_encode([$release('dev-develop'), $release('v1.2.0')]));
        $this->assertSame([['2026-12-19'], ['2026-12-07']], [array_column(\ks_release_list(true, null, $list), 'date'), array_column(\ks_release_list(false, null, $list), 'date')]);
    }

    /** The browser checks the fields with these patterns when they are left, the script when they are sent. */
    public function test_server_and_port_of_the_database_are_checked_before_it_is_asked(): void
    {
        $fits = fn (string $pattern, string $value): bool => preg_match('/^(?:'.$pattern.')$/D', $value) === 1;
        foreach (['localhost', 'db.example.org', '127.0.0.1', '[::1]', '::1', '/run/mysqld/mysqld.sock', '/var/lib/mysql/mysql.sock'] as $host) {
            $this->assertTrue($fits(\KASMIN_HOST_PATTERN, $host), $host);
        }
        foreach (['https://db.example.org', 'db example', 'db.example.org/x', 'user@db', '/run/my sql.sock', '/run/x.sock;dbname=y', '/'] as $host) {
            $this->assertFalse($fits(\KASMIN_HOST_PATTERN, $host), $host);
        }
        foreach (['1' => true, '3306' => true, '65535' => true, '65536' => false, '0' => false, 'abc' => false, '33o6' => false, '-1' => false] as $port => $right) {
            $this->assertSame($right, $fits(\KASMIN_PORT_PATTERN, (string) $port), (string) $port);
        }
        $this->assertSame(['3306', 'abc'], [\ks_database_input(['db_port' => ''])['port'], \ks_database_input(['db_port' => ' abc '])['port']]);
        foreach (['de', 'en'] as $lang) {
            foreach (['step2.wrong.host', 'step2.wrong.port', 'step2.wrong.prefix', 'common.needed', 'common.needed_tick'] as $key) {
                $this->assertNotSame($key, \ks_t($key, $lang));
            }
        }
    }

    public function test_what_is_wrong_with_the_database_is_said_in_plain_words(): void
    {
        $said = fn (string $message, string $lang = 'en'): string => \ks_database_problem(new \PDOException($message), $lang);
        $denied = "SQLSTATE[HY000] [1045] Access denied for user 'kasmin'@'localhost' (using password: YES)";
        $this->assertSame("Benutzer oder Passwort der Datenbank stimmt nicht. Beides finden Sie im Kundenmenü Ihres Hostings bei der Datenbank.\n\nMeldung des Servers: ".$denied, $said($denied, 'de'));
        $this->assertStringStartsWith('There is no such database, or the user may not use it.', $said("SQLSTATE[HY000] [1049] Unknown database 'kasmin'"));
        $this->assertStringStartsWith('The database server does not answer.', $said('SQLSTATE[HY000] [2002] Connection refused'));
        $other = 'SQLSTATE[HY000] [1040] Too many connections';
        $this->assertSame([$other, 'A message of the script [2002]'], [$said($other), \ks_database_problem(new RuntimeException('A message of the script [2002]'), 'en')]);
    }

    public function test_the_requirements_are_in_the_language_of_the_page(): void
    {
        $labels = fn (string $lang): array => array_column(\ks_requirements($this->dir, lang: $lang), 'label');
        $this->assertContains('PHP extension intl', $labels('en'));
        $this->assertContains('PHP-Erweiterung intl', $labels('de'));
        $this->assertSame([], preg_grep('/extension|downloads/', $labels('de')));
    }

    /** Since 0.66.0 every release is signed, and this script holds the public key of the project (docs/development/signing.md). */
    public function test_a_package_without_a_signature_is_installed_only_when_that_is_allowed(): void
    {
        $this->assertSame(['6B8D7709B3A27C96'], array_keys(\KASMIN_RELEASE_KEYS));
        $zip = $this->dir.'/package.zip';
        file_put_contents($zip, 'package');
        File::ensureDirectoryExists($this->dir.'/tmp');
        try {
            \ks_download_and_verify($zip, hash('sha256', 'package'), $this->dir.'/tmp');
            $this->fail('installed without a signature');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('The package has no signature', $e->getMessage());
        }
        $this->assertFileExists(\ks_download_and_verify($zip, hash('sha256', 'package'), $this->dir.'/tmp', allowUnsigned: true));
        $this->assertSame([true, false, false, true], array_map(\ks_unsigned_allowed(...), ['v0.65.7', 'v0.66.0', 'v1.2.0', 'dev-develop']));
        $this->assertContains('PHP extension sodium (signature of the package)', array_column(\ks_requirements($this->dir), 'label'));
    }

    /**
     * The set-up script with a public key – a copy of it with KASMIN_RELEASE_KEYS and KASMIN_SIGNED_SINCE set,
     * run in a process of its own (nobody here has the secret key of the real one).
     */
    public function test_with_a_public_key_a_package_needs_a_valid_signature(): void
    {
        $key = Minisign::keyPair();
        (new Process([PHP_BINARY, base_path('installer/build-setup.php'), $this->dir.'/kasmin-setup.php']))->mustRun(); // as a release builds it, with its texts
        $script = (string) file_get_contents($this->dir.'/kasmin-setup.php');
        $script = (string) preg_replace('/^const KASMIN_RELEASE_KEYS = \[.*?\];$/ms', 'const KASMIN_RELEASE_KEYS = ['.var_export($key['id'], true).' => '.var_export($key['public'], true).'];', $script, 1, $keys);
        $script = (string) preg_replace("/^const KASMIN_SIGNED_SINCE = '[\\d.]+';$/m", "const KASMIN_SIGNED_SINCE = '0.48.0';", $script, 1, $since);
        $this->assertSame([1, 1], [$keys, $since]);
        file_put_contents($this->dir.'/kasmin-setup.php', $script);
        file_put_contents($this->dir.'/kasmin-v1.2.0.zip', 'package');
        file_put_contents($this->dir.'/good.minisig', Minisign::sign($key, 'package', "timestamp:1\tfile:kasmin-v1.2.0.zip"));
        file_put_contents($this->dir.'/bad.minisig', Minisign::sign($key, 'another package', 'file:kasmin-v1.2.0.zip'));
        file_put_contents($this->dir.'/run.php', <<<'PHP'
            <?php
            define('KASMIN_SETUP_FUNCTIONS_ONLY', true);
            require __DIR__.'/kasmin-setup.php';
            $dir = __DIR__;
            @mkdir($dir.'/tmp');
            $try = function (?string $signature, ?string $name, bool $allow) use ($dir): string {
                try {
                    ks_download_and_verify($dir.'/kasmin-v1.2.0.zip', hash('sha256', 'package'), $dir.'/tmp', $signature, $name, $allow);
                    return 'installed';
                } catch (Throwable $e) {
                    return $e->getMessage();
                }
            };
            echo json_encode([
                'good' => $try($dir.'/good.minisig', 'kasmin-v1.2.0.zip', false),
                'other name' => $try($dir.'/good.minisig', 'kasmin-v1.3.0.zip', false),
                'bad' => $try($dir.'/bad.minisig', 'kasmin-v1.2.0.zip', false),
                'bad, allowed unsigned' => $try($dir.'/bad.minisig', 'kasmin-v1.2.0.zip', true),
                'unsigned' => $try(null, 'kasmin-v1.2.0.zip', false),
                'unsigned, allowed' => $try(null, 'kasmin-v1.2.0.zip', true),
                'allowed' => array_map('ks_unsigned_allowed', ['old' => 'v0.47.2', 'first signed' => 'v0.48.0', 'newer' => 'v1.2.0', 'development' => 'dev-develop',
                    'pre-release' => 'v1.3.0-rc.1', 'old pre-release' => 'v0.47.0-beta.2', 'not a tag' => 'v1.2.0;rm', 'dev of nothing' => 'dev-', 'suffix only' => 'v1.2.0-']),
                'requirements' => array_column(ks_requirements($dir), 'label'),
                // A local package (--source) must have the name its signature gives – the package of 1.2.0,
                // renamed to kasmin-v1.3.0.zip, is no package of 1.3.0.
                'local' => ks_download_and_verify($dir.'/kasmin-v1.2.0.zip', hash('sha256', 'package'), $dir.'/tmp', $dir.'/good.minisig', ks_source_name($dir.'/kasmin-v1.2.0.zip')) !== '' ? 'installed' : '',
                'local, renamed' => (function () use ($dir): string {
                    copy($dir.'/kasmin-v1.2.0.zip', $dir.'/kasmin-v1.3.0.zip');
                    try {
                        ks_download_and_verify($dir.'/kasmin-v1.3.0.zip', hash('sha256', 'package'), $dir.'/tmp', $dir.'/good.minisig', ks_source_name($dir.'/kasmin-v1.3.0.zip'));
                        return 'installed';
                    } catch (Throwable $e) {
                        return $e->getMessage();
                    }
                })(),
                'names' => array_map('ks_source_name', [$dir.'/kasmin-v1.2.0.zip', 'https://example.org/files/kasmin-v1.3.0.zip?download=1', 'C:\\Downloads\\kasmin-v1.4.0.zip']),
            ]);
            PHP);
        $run = new Process([PHP_BINARY, $this->dir.'/run.php']);
        $run->mustRun();
        $result = json_decode($run->getOutput(), true);
        $this->assertIsArray($result, $run->getOutput().$run->getErrorOutput());
        $text = fn (string $key): string => is_string($result[$key] ?? null) ? $result[$key] : '';

        $this->assertSame('installed', $result['good']);
        $this->assertStringStartsWith('Signature invalid – the signature belongs to another package', $text('other name'));
        $this->assertStringStartsWith('Signature invalid – the signature does not match the package', $text('bad'));
        $this->assertStringStartsWith('Signature invalid', $text('bad, allowed unsigned'), 'a signature that is there must verify');
        $this->assertStringStartsWith('The package has no signature', $text('unsigned'));
        $this->assertSame('installed', $result['unsigned, allowed'], 'after the warning (the caller asks ks_unsigned_allowed())');
        // Only stable releases are signed – a development build and a pre-release are installed after the warning.
        $this->assertSame(['old' => true, 'first signed' => false, 'newer' => false, 'development' => true, 'pre-release' => true, 'old pre-release' => true,
            'not a tag' => false, 'dev of nothing' => false, 'suffix only' => false], $result['allowed']);
        $this->assertContains('PHP extension sodium (signature of the package)', (array) $result['requirements']);
        $this->assertSame('installed', $result['local']);
        $this->assertStringStartsWith('Signature invalid – the signature belongs to another package', $text('local, renamed'));
        $this->assertSame(['kasmin-v1.2.0.zip', 'kasmin-v1.3.0.zip', 'kasmin-v1.4.0.zip'], $result['names']);
        // The command line passes that name for --source (before: null, no check of the name).
        $this->assertStringContainsString('$name = ks_source_name($source);', (string) file_get_contents(base_path('installer/kasmin-setup.php')));
    }
}

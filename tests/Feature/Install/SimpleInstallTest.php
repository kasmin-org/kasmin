<?php

namespace Tests\Feature\Install;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use ZipArchive;

/**
 * The "simple install" of the set-up script installer/kasmin-setup.php: upload it into the empty folder of the domain,
 * open it there, done. Without the access code only in the first 60 minutes after the upload and with a local database; Kasmin
 * is unpacked into the folder of the script, which deletes itself and hands the one-time token over to /install.
 */
class SimpleInstallTest extends TestCase
{
    private string $dir;

    /** A resolver for the tests: no DNS. */
    private const array NAMES = [
        'db.internal' => ['10.0.0.5'],
        'db6.internal' => ['fd00::5'],
        'db.link' => ['fe80::1'],
        'db.loop' => ['127.0.0.2'],
        'db.example.net' => ['203.0.113.10'],
        'mixed.example.net' => ['10.0.0.5', '203.0.113.10'],
        'mixed6.example.net' => ['192.168.1.20', '2001:db8::20'],
        'w0123.webhost.example' => ['198.51.100.20'],
        'w0123.webhost.example.both' => ['198.51.100.20', '2001:db8::77'],
        'webserver.local' => ['198.51.100.20'],
        'club.example.org' => ['198.51.100.20', '2001:db8::77'],
        'evil.example' => ['203.0.113.66'],
        'evil-mixed.example' => ['198.51.100.20', '203.0.113.66'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        if (! defined('KASMIN_SETUP_FUNCTIONS_ONLY')) {
            define('KASMIN_SETUP_FUNCTIONS_ONLY', true);
        }
        require_once base_path('installer/kasmin-setup.php');
        $this->dir = sys_get_temp_dir().'/kasmin-simple-install-'.Str::random(8);
        File::ensureDirectoryExists($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        return self::NAMES[$host] ?? [];
    }

    /**
     * @param  list<string>  $own
     * @return array{local: bool, host: string, kind: string, addresses: array<string, string>, own: list<string>}
     */
    private function locality(string $host, array $own = ['198.51.100.20']): array
    {
        return \ks_database_locality($host, $own, self::resolve(...));
    }

    public function test_no_access_code_only_in_the_60_minutes_after_the_upload(): void
    {
        $script = $this->dir.'/kasmin-setup.php';
        file_put_contents($script, '<?php');
        $now = 1_800_000_000;
        $at = function (int $mtime) use ($script, $now): int {
            touch($script, $mtime);

            return \ks_upload_window($script, $now);
        };

        $this->assertSame(3600, $at($now), 'just uploaded: 60 minutes');
        $this->assertSame(1800, $at($now - 1800), 'half an hour ago');
        $this->assertSame(1, $at($now - 3599));
        $this->assertSame(0, $at($now - 3600), 'the 60 minutes are over');
        $this->assertSame(0, $at($now - 86400), 'uploaded yesterday');
        $this->assertSame(3600, $at($now + 120), 'a clock a little ahead: at most 60 minutes');
        $this->assertSame(0, $at($now + 3600), 'a time far in the future (the FTP program kept the time of the file) is no upload time');
        $this->assertSame(0, \ks_upload_window($this->dir.'/missing.php', $now));
    }

    public function test_every_address_class_is_recognised(): void
    {
        $expected = [
            '127.0.0.1' => 'loopback', '127.8.9.10' => 'loopback', '::1' => 'loopback', '[::1]' => 'loopback',
            '10.0.0.1' => 'private', '10.255.255.255' => 'private', '172.16.0.1' => 'private', '172.31.255.254' => 'private', '192.168.1.1' => 'private',
            'fc00::1' => 'private', 'fd12:3456::1' => 'private', 'FD00::5' => 'private', '::ffff:10.0.0.1' => 'private',
            'fe80::1' => 'link-local', 'febf:ffff::1' => 'link-local',
            '172.15.255.255' => 'public', '172.32.0.1' => 'public', '192.169.0.1' => 'public', '11.0.0.1' => 'public', '203.0.113.10' => 'public',
            '2001:db8::1' => 'public', 'fec0::1' => 'public', 'fe00::1' => 'public', '::ffff:203.0.113.10' => 'public', '0.0.0.0' => 'public',
        ];
        foreach ($expected as $address => $class) {
            $this->assertSame($class, \ks_address_class($address), $address);
        }
        foreach (['localhost', 'db.example.net', '', '10.0.0', '/var/run/mysqld/mysqld.sock'] as $noAddress) {
            $this->assertNull(\ks_address_class($noAddress), $noAddress);
        }
    }

    public function test_only_a_local_database_needs_no_access_code(): void
    {
        // Local: localhost, a Unix socket, loopback, private and link-local addresses, an address of this web server.
        foreach (['localhost' => 'localhost', 'LOCALHOST' => 'localhost', '/var/run/mysqld/mysqld.sock' => 'socket', '127.0.0.1' => 'address', '::1' => 'address',
            '[::1]' => 'address', '10.1.2.3' => 'address', '172.20.0.4' => 'address', '192.168.0.9' => 'address', 'fd00::9' => 'address', 'fe80::9' => 'address',
            'db.internal' => 'name', 'db6.internal' => 'name', 'db.link' => 'name', 'db.loop' => 'name', 'w0123.webhost.example' => 'name', '198.51.100.20' => 'address'] as $host => $kind) {
            $check = $this->locality($host);
            $this->assertTrue($check['local'], $host);
            $this->assertSame($kind, $check['kind'], $host);
        }
        // At a web host whose database name leads to the public address of the web server itself (e.g. all-inkl.com).
        $this->assertSame(['198.51.100.20' => 'own'], $this->locality('w0123.webhost.example')['addresses']);
        $this->assertSame(['10.0.0.5' => 'private'], $this->locality('db.internal')['addresses']);

        // Not local: another public address, a name that leads to one, a mixed one, a name that cannot be resolved.
        $this->assertFalse($this->locality('203.0.113.10')['local']);
        $this->assertSame(['203.0.113.10' => 'public'], $this->locality('db.example.net')['addresses']);
        $this->assertFalse($this->locality('db.example.net')['local']);
        $this->assertFalse($this->locality('mixed.example.net')['local'], 'one public address is enough to need the code');
        $this->assertSame(['10.0.0.5' => 'private', '203.0.113.10' => 'public'], $this->locality('mixed.example.net')['addresses']);
        $this->assertFalse($this->locality('mixed6.example.net')['local'], 'also when the public address is IPv6');
        $this->assertFalse($this->locality('w0123.webhost.example.both')['local'], 'an IPv6 address that is not this server');
        $this->assertTrue($this->locality('w0123.webhost.example.both', ['198.51.100.20', '2001:db8::77'])['local']);
        $this->assertFalse($this->locality('nowhere.invalid')['local'], 'unresolvable');
        $this->assertSame([], $this->locality('nowhere.invalid')['addresses']);
        $this->assertFalse($this->locality('')['local']);
        $this->assertFalse($this->locality('198.51.100.20', [])['local'], 'the address of the web server counts only when it is one');
    }

    public function test_without_the_code_the_database_is_tested_at_the_address_found_local(): void
    {
        // DNS rebinding: a name that is local when it is checked and leads to the internet when the script connects. The test
        // connection goes to the address that was checked – here nothing listens on port 1, so the error is "refused", not a
        // failed look-up of the name.
        try {
            \ks_test_database(['host' => 'db.nowhere.invalid', 'port' => '1', 'name' => 'kasmin', 'user' => 'kasmin', 'password' => 'pw'], '127.0.0.1');
            $this->fail('connected');
        } catch (\PDOException $e) {
            $this->assertStringContainsString('[2002]', $e->getMessage());
            $this->assertStringNotContainsString('getaddrinfo', $e->getMessage());
        }
    }

    public function test_a_semicolon_cannot_add_a_host_to_the_connection(): void
    {
        // PDO takes the last "host=" of its DSN. A local host with "kasmin;host=203.0.113.66" as the name of the
        // database (or a socket path with ";host=…", which counts as local) connected to 203.0.113.66 – without the access code.
        $base = ['port' => '3306', 'user' => 'kasmin', 'password' => 'pw'];
        $socket = '/var/run/mysqld/mysqld.sock;host=203.0.113.66;port=3306';
        $this->assertTrue($this->locality($socket)['local'], 'a path counts as local');
        foreach ([['host' => '127.0.0.1', 'name' => 'kasmin;host=203.0.113.66'], ['host' => $socket, 'name' => 'kasmin']] as $db) {
            try {
                \ks_test_database($base + $db, '127.0.0.1');
                $this->fail('connected');
            } catch (\PDOException $e) {
                $this->fail('a connection was tried: '.$e->getMessage());
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('semicolon', $e->getMessage());
            }
        }
    }

    public function test_the_own_addresses_of_the_web_server(): void
    {
        $resolve = self::resolve(...);
        $this->assertSame(['198.51.100.20'], \ks_own_addresses(['SERVER_ADDR' => '198.51.100.20'], $resolve, 'unknown.host', fn () => []));
        $this->assertSame(['198.51.100.20'], \ks_own_addresses([], $resolve, 'webserver.local', fn () => []), 'the name of the computer');
        $this->assertSame(['10.1.1.1', '198.51.100.20'], \ks_own_addresses(['LOCAL_ADDR' => '10.1.1.1'], $resolve, 'webserver.local', fn () => []));
        // The Host header proves nothing: whoever calls the page chooses it, also a name of their own.
        $this->assertSame(['198.51.100.20'], \ks_own_addresses(['SERVER_ADDR' => '198.51.100.20', 'HTTP_HOST' => 'Club.Example.org:443'], $resolve, '', fn () => []));
        $this->assertSame([], \ks_own_addresses(['HTTP_HOST' => 'club.example.org'], $resolve, '', fn () => []), 'without an address of the server itself, the Host header proves nothing');
        $this->assertSame(['2001:db8::77'], \ks_own_addresses(['SERVER_ADDR' => '2001:0DB8:0:0::77'], $resolve, '', fn () => []), 'one spelling of IPv6');

        // The attack: a name of the caller that leads to this server AND to their database, sent as Host header to a server that
        // answers for any host name (a VPS, a default virtual host). Their database must never count as an address of this server.
        $own = \ks_own_addresses(['SERVER_ADDR' => '198.51.100.20', 'HTTP_HOST' => 'evil-mixed.example'], $resolve, '', fn () => []);
        $this->assertSame(['198.51.100.20'], $own);
        $this->assertFalse(\ks_database_locality('203.0.113.66', $own, $resolve)['local']);
        $this->assertFalse(\ks_database_locality('evil-mixed.example', $own, $resolve)['local']);
    }

    public function test_the_page_explains_why_the_access_code_is_needed(): void
    {
        $public = \ks_locality_message($this->locality('db.example.net'), 'en');
        foreach (['"db.example.net"', '203.0.113.10 (a public address on the internet, not this web server)', 'Why:', 'a stranger', 'a database of their own',
            'What counts as local: localhost, 127.0.0.1, ::1, a Unix socket', '10.x.x.x, 172.16.x.x to 172.31.x.x, 192.168.x.x, fc00::/7 or fe80::/10',
            'an address of this web server (here: 198.51.100.20)', 'kasmin-setup-code.php', 'FTP(S)', 'often it is simply localhost'] as $text) {
            $this->assertStringContainsString($text, $public);
        }
        $this->assertSame(4, substr_count($public, "\n\n") + 1, 'four paragraphs');

        $mixed = \ks_locality_message($this->locality('mixed.example.net'), 'en');
        $this->assertStringContainsString('10.0.0.5 (internal network), 203.0.113.10 (a public address on the internet, not this web server)', $mixed);
        $this->assertStringContainsString('Every one of them must be local', $mixed);
        $this->assertStringContainsString('cannot be resolved', \ks_locality_message($this->locality('nowhere.invalid'), 'en'));
        $this->assertStringContainsString('given as the address 203.0.113.10', \ks_locality_message($this->locality('203.0.113.10'), 'en'));

        $german = \ks_locality_message($this->locality('mixed.example.net'), 'de');
        foreach (['Für diese Datenbank ist der Zugangscode nötig', '„mixed.example.net“', 'internes Netz', 'Warum:', 'fremde Person', 'Was als lokal gilt', 'kasmin-setup-code.php', 'FTP(S)'] as $text) {
            $this->assertStringContainsString($text, $german);
        }
        $this->assertStringContainsString('lässt sich nicht auflösen', \ks_locality_message($this->locality('nowhere.invalid'), 'de'));

        // After the 60 minutes.
        $late = \ks_window_message('en', (int) mktime(14, 5, 0, 1, 15, 2027));
        $this->assertStringContainsString('more than 60 minutes ago (15.01.2027 14:05)', $late);
        $this->assertStringContainsString('upload kasmin-setup.php again', $late);
        $this->assertStringContainsString('kasmin-setup-code.php', $late);
        $this->assertStringContainsString('vor mehr als 60 Minuten hochgeladen', \ks_window_message('de'));
    }

    public function test_kasmin_is_unpacked_into_the_folder_of_the_script_without_collisions(): void
    {
        $target = $this->dir.'/www';
        File::ensureDirectoryExists($target.'/.well-known/acme-challenge');
        file_put_contents($target.'/kasmin-setup.php', '<?php // the script');
        file_put_contents($target.'/kasmin-setup-code.php', '<?php exit;');
        file_put_contents($target.'/.htaccess', "AddHandler php83-cgi .php\n"); // the PHP version, set by the hoster
        $zip = $this->package(['.htaccess' => "# kasmin-managed\nRewriteRule ^(?!public/)(.*)$ public/$1 [L]\n", 'public/index.php' => '<?php', '.env.example' => "APP_KEY=\n",
            'installer/kasmin-setup.php' => '<?php // the copy in the package', 'storage/.htaccess' => 'Require all denied']);

        \ks_extract($zip, $target, $target.'/.kasmin-setup-test/unpack', ['kasmin-setup.php']);
        File::deleteDirectory($target.'/.kasmin-setup-test');

        $this->assertFileExists($target.'/public/index.php');
        $this->assertFileExists($target.'/installer/kasmin-setup.php', 'the copy in the package lives in installer/');
        $this->assertSame('<?php // the script', file_get_contents($target.'/kasmin-setup.php'), 'the script itself is not overwritten');
        $this->assertDirectoryExists($target.'/storage/framework/sessions');
        $this->assertDirectoryExists($target.'/.well-known/acme-challenge');
        $htaccess = (string) file_get_contents($target.'/.htaccess');
        $this->assertStringStartsWith("RewriteRule ^(?!public/)(.*)$ public/$1 [L]\n", $htaccess, 'Kasmin\'s rules first');
        $this->assertStringEndsWith("# Lines of this folder from before Kasmin was installed (kept by kasmin-setup.php; rewrite rules switched off – Kasmin's\n# rules above pass every request to public/):\nAddHandler php83-cgi .php\n", $htaccess);
        $this->assertStringNotContainsString('kasmin-managed', $htaccess, 'an update never replaces it and drops the line of the hoster');

        // The .htaccess of the package goes first: from the moment the other files arrive, it protects them.
        $source = (string) file_get_contents(base_path('installer/kasmin-setup.php'));
        $this->assertStringContainsString("usort(\$names, static fn (\$a, \$b): int => (\$b === '.htaccess') <=> (\$a === '.htaccess'));", $source);
    }

    /**
     * An old .htaccess that delivers existing files as they are (left over from a CMS) came before Kasmin's rules
     * and delivered .env and the logs (checked with Apache: 200 with the content of .env). Kasmin's rules come first now, and the
     * rewrite lines of the old file are comments – also "RewriteEngine Off" and "RewriteBase", which would switch Kasmin's off.
     */
    public function test_rewrite_rules_of_an_old_htaccess_never_come_before_kasmin(): void
    {
        $kasmin = (string) file_get_contents(base_path('.htaccess'));
        $old = "AddHandler php83-cgi .php\nRewriteEngine On\nRewriteCond %{REQUEST_FILENAME} -f\nRewriteRule ^.*$ - [L]\n<IfModule mod_rewrite.c>\n  rewriteengine off\n  RewriteBase /old/\n</IfModule>\n";
        $merged = \ks_merge_htaccess($old, $kasmin);

        $active = array_values(array_filter(array_map(trim(...), explode("\n", $merged)), fn (string $line): bool => $line !== '' && ! str_starts_with($line, '#')));
        $rewrite = array_values(array_filter($active, fn (string $line): bool => stripos($line, 'Rewrite') === 0));
        $this->assertSame(['RewriteEngine On', 'RewriteRule (^|/)\.(?!well-known(/|$)) - [F,L]', 'RewriteCond %{REQUEST_FILENAME} -f', 'RewriteRule ^\.well-known/ - [L]', 'RewriteRule ^(?!public/)(.*)$ public/$1 [L]'], $rewrite, 'only Kasmin\'s rewrite lines are active');
        $this->assertContains('AddHandler php83-cgi .php', $active, 'the PHP version of the hoster stays');
        $this->assertLessThan((int) strpos($merged, 'AddHandler'), (int) strpos($merged, 'RewriteRule (^|/)'), 'Kasmin\'s rules first');
        $this->assertStringContainsString('# switched off by kasmin-setup.php: RewriteRule ^.*$ - [L]', $merged);
        $this->assertStringContainsString('  # switched off by kasmin-setup.php: rewriteengine off', $merged);
        $this->assertStringNotContainsString('kasmin-managed', $merged);
    }

    public function test_a_folder_that_is_not_empty_is_refused(): void
    {
        $zip = $this->package(['.htaccess' => '# kasmin-managed', 'index.html' => 'x', 'public/index.php' => '<?php']);
        $target = $this->dir.'/site';
        File::ensureDirectoryExists($target.'/wp-content');
        file_put_contents($target.'/wp-config.php', '<?php');
        file_put_contents($target.'/kasmin-setup.php', '<?php');
        try {
            \ks_extract($zip, $target, null, ['kasmin-setup.php']);
            $this->fail('unpacked over another website');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('The folder is not empty', $e->getMessage());
            $this->assertStringContainsString('wp-config.php, wp-content', $e->getMessage());
            $this->assertStringContainsString('Der Ordner ist nicht leer', $e->getMessage());
        }
        $this->assertFileDoesNotExist($target.'/public/index.php');

        // What a hoster puts into a new folder may stay – but nothing of it is overwritten.
        File::deleteDirectory($target);
        File::ensureDirectoryExists($target);
        file_put_contents($target.'/index.html', 'Coming soon');
        try {
            \ks_extract($zip, $target);
            $this->fail('overwrote a file of the folder');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('in the folder and in the package: index.html', $e->getMessage());
        }
        $this->assertSame('Coming soon', file_get_contents($target.'/index.html'));
    }

    public function test_after_an_error_nothing_is_left_in_the_folder(): void
    {
        // The database cannot be reached: the working folder of the script goes, the folder is as before.
        $target = $this->dir.'/www';
        File::ensureDirectoryExists($target);
        file_put_contents($target.'/kasmin-setup.php', '<?php');
        File::ensureDirectoryExists($target.'/.kasmin-setup-0123456789abcdef'); // left by a call that PHP stopped
        touch($target.'/.kasmin-setup-0123456789abcdef', time() - 3600);
        try {
            \ks_install('https://example.org/never.zip', 'x', $target, ['driver' => 'mariadb', 'host' => '127.0.0.1', 'port' => '1', 'name' => 'kasmin', 'user' => 'kasmin', 'password' => 'pw'],
                'https://club.example.org', ['kasmin-setup.php']);
            $this->fail('installed without a database');
        } catch (\Throwable) {
            // expected: no database on port 1
        }
        $this->assertSame(['kasmin-setup.php'], array_values(array_diff((array) scandir($target), ['.', '..'])));
        $this->assertSame([], preg_grep('#/kasmin-setup-[0-9a-f]{8}$#', glob(sys_get_temp_dir().'/kasmin-setup-*') ?: []), 'nothing in the temporary folder of the server');
    }

    public function test_the_script_and_its_code_file_are_deleted_and_the_token_is_handed_over_in_a_post_request(): void
    {
        file_put_contents($this->dir.'/kasmin-setup.php', '<?php');
        file_put_contents($this->dir.'/kasmin-setup-code.php', '<?php exit;');
        $this->assertSame([], \ks_cleanup($this->dir, $this->dir.'/kasmin-setup.php'));
        $this->assertFileDoesNotExist($this->dir.'/kasmin-setup.php');
        $this->assertFileDoesNotExist($this->dir.'/kasmin-setup-code.php');
        $this->assertSame([], \ks_cleanup($this->dir, $this->dir.'/kasmin-setup.php'), 'nothing left, nothing to report');

        $token = str_repeat('ab', 16);
        $form = \ks_handover_form('https://club.example.org/', $token, 'en');
        $this->assertStringContainsString('<form method="post" action="https://club.example.org/install/handover" id="handover">', $form);
        $this->assertStringContainsString('<input type="hidden" name="token" value="'.$token.'">', $form);
        $this->assertSame(1, substr_count($form, $token), 'the token only in the body of the request, never in an address');
        $this->assertStringContainsString('name="lang" value="en"', $form);
        $this->assertStringContainsString('document.getElementById("handover").submit();', $form, 'sent by itself after the countdown');
        $this->assertStringContainsString('<button type="submit">Continue</button>', $form, 'at once by the button, also without JavaScript');
        // A visible countdown; screen readers hear it once, not every second.
        $german = \ks_handover_form('https://club.example.org', $token, 'de');
        $this->assertStringContainsString('<p id="countdown" aria-hidden="true" data-seconds="5" data-many="Weiter zu Schritt 4 in :seconds Sekunden …"', $german);
        $this->assertStringContainsString('role="status" data-text="Die Seite geht in 5 Sekunden von selbst weiter zu Schritt 4.', $german);
        $this->assertStringContainsString('<button type="submit">Weiter</button>', $german);
        $this->assertStringContainsString('&quot;', \ks_handover_form('https://club.example.org/"x', $token, 'de'), 'escaped');
    }

    public function test_the_web_page_installs_into_its_folder_checks_the_database_first_and_cleans_up(): void
    {
        $script = (string) file_get_contents(base_path('installer/kasmin-setup.php'));
        $web = substr($script, (int) strpos($script, '// Web'));
        $this->assertStringContainsString('$target = $packaged ? (string) KASMIN_SETUP_TARGET : __DIR__;', $web);
        $this->assertStringNotContainsString("\$_POST['target']", $web, 'no other target folder in the browser');
        $this->assertStringNotContainsString('install?token=', $web, 'the token is never shown or put into an address');
        $this->assertStringContainsString('<meta name="referrer" content="no-referrer">', $web);
        // Step 2 checks the database ("Check and continue"); step 3 – the list of GitHub, the download – only after it.
        $locality = (int) strpos($web, 'ks_database_locality($db[\'host\'], ks_own_addresses($_SERVER))');
        $this->assertGreaterThan(0, $locality);
        $tested = (int) strpos($web, '$server = ks_test_database($db, $address);');
        // Counted (and refused when used up) before the database is asked.
        $this->assertLessThan($tested, (int) strpos($web, '$until = ks_database_test_allowed($dir, ks_client_address($_SERVER, $dir), $accessCode);'));
        $this->assertGreaterThan($locality, $tested);
        $loaded = (int) strpos($web, '[$githubReleases, $githubError] = ks_web_releases($_SESSION, $lang, $accessCode, null, null, $databaseChecked);');
        $this->assertGreaterThan($tested, $loaded);
        $this->assertLessThan((int) strpos($web, '$job = ks_job_new('), $loaded);
        $this->assertStringContainsString('$locality = $unlocked ? null :', $web);
        $this->assertStringContainsString("\$address = \$locality !== null && \$locality['kind'] === 'name' ? (string) array_key_first(\$locality['addresses']) : null;", $web);
        // Step 3 only for the browser that checked the database (its state file), and only after it answered.
        $this->assertStringContainsString("if (! \$databaseChecked || ! \$owned) {\n            throw new RuntimeException(ks_t('steps.locked', \$lang));", $web);
        // The signature of the release follows the package into the job.
        $this->assertStringContainsString("['zip' => \$release['zip'], 'sha' => \$release['sha'], 'sig' => \$release['sig'],", $web);
        // At the end: the files moved, .env with the token, the script and its files deleted, the token handed over in a POST.
        $this->assertMatchesRegularExpression('/ks_move_unpacked\(\$job\[\'work\'\]\.\'\/unpack\', \$target\);.*?\$token = ks_write_env\(\$target, \$state\[\'db\'\], \(string\) \$state\[\'app_url\'\], true\);.*?\$left = ks_cleanup\(.*?ks_handover_form\(/s', $web);
        $this->assertMatchesRegularExpression('/if \(\$result\[\'phase\'\] === \'done\'\) \{.*?\$_SESSION = \[\];\s*session_destroy\(\);/s', $web);
    }

    public function test_the_version_step_is_short_and_offers_the_development_versions_below_the_list(): void
    {
        $script = (string) file_get_contents(base_path('installer/kasmin-setup.php'));
        $this->assertLessThan((int) strpos($script, 'id="dev" name="development"'), (int) strpos($script, '<select id="release"'));
        foreach (['de', 'en'] as $lang) {
            $explain = \ks_t('step3.explain', $lang);
            $this->assertLessThan(90, mb_strlen($explain), 'one short sentence; the rest is in the guide');
            $this->assertStringNotContainsString('.env', $explain);
        }
    }

    public function test_the_page_warns_about_a_subfolder_and_servers_that_ignore_htaccess(): void
    {
        $this->assertSame('', \ks_subfolder('/kasmin-setup.php'));
        $this->assertSame('', \ks_subfolder('kasmin-setup.php'));
        $this->assertSame('/kasmin', \ks_subfolder('/kasmin/kasmin-setup.php'));
        $this->assertSame('/a/b', \ks_subfolder('/a/b/kasmin-setup.php'));

        foreach (['nginx/1.26.2', 'Caddy', 'lighttpd/1.4.76', 'Microsoft-IIS/10.0', 'PHP/8.5.0 (Development Server)'] as $ignores) {
            $this->assertTrue(\ks_ignores_htaccess($ignores), $ignores);
        }
        foreach (['Apache', 'Apache/2.4.62 (Debian)', 'LiteSpeed', 'OpenLiteSpeed/1.9', 'nginx + Apache', ''] as $reads) {
            $this->assertFalse(\ks_ignores_htaccess($reads), $reads);
        }
    }

    public function test_a_unix_socket_is_written_as_db_socket(): void
    {
        copy(base_path('.env.example'), $this->dir.'/.env.example');
        \ks_write_env($this->dir, ['driver' => 'mariadb', 'host' => '/var/run/mysqld/mysqld.sock', 'port' => '3306', 'name' => 'kasmin', 'user' => 'kasmin', 'password' => 'pw'], 'https://club.example.org');
        $env = (string) file_get_contents($this->dir.'/.env');
        $this->assertStringContainsString("\nDB_HOST=localhost\n", $env);
        $this->assertMatchesRegularExpression('#^DB_SOCKET=/var/run/mysqld/mysqld\.sock$#m', $env);
        $this->assertStringContainsString("'unix_socket' => env('DB_SOCKET', '')", (string) file_get_contents(base_path('config/database.php')), 'Laravel reads it');
    }

    public function test_within_the_60_minutes_github_is_asked_only_after_the_database_answered(): void
    {
        // The session remembers a database that answered for the rest of the 60 minutes – then, and only then, the list.
        $now = 1_800_000_000;
        $session = [];
        $this->assertFalse(\ks_database_checked($session, $now));
        \ks_mark_database_checked($session, 1800, $now);
        $this->assertTrue(\ks_database_checked($session, $now + 1799));
        $this->assertFalse(\ks_database_checked($session, $now + 1800), 'the 60 minutes are over');
        $this->assertFalse(\ks_database_checked(['kasmin_db_checked' => 'yes'], $now));

        $calls = 0;
        $get = function () use (&$calls): string {
            $calls++;

            return (string) json_encode([['tag_name' => 'v1.0.0', 'assets' => []]]);
        };
        $empty = [];
        $this->assertSame([null, null], \ks_web_releases($empty, 'en', 'ABCD-EFGH-JKLM', $get, $now, false), 'the page before the database answered');
        $this->assertSame(0, $calls);
        [$list] = \ks_web_releases($empty, 'en', 'ABCD-EFGH-JKLM', $get, $now, true);
        $this->assertSame([1, 'v1.0.0'], [$calls, $list[0]['tag_name'] ?? null]);

        // "Newest version": the first release with a package; a chosen tag must have one.
        $releases = [
            ['tag' => 'v2.0.0', 'name' => 'v2.0.0', 'date' => '', 'url' => '', 'zip' => null, 'sha' => null, 'sig' => null],
            ['tag' => 'v1.9.0', 'name' => 'v1.9.0', 'date' => '', 'url' => '', 'zip' => 'https://example.org/a.zip', 'sha' => 'https://example.org/a.zip.sha256', 'sig' => null],
        ];
        $this->assertSame('v1.9.0', \ks_pick_release($releases, '')['tag'] ?? null);
        $this->assertSame('v1.9.0', \ks_pick_release($releases, 'v1.9.0')['tag'] ?? null);
        $this->assertNull(\ks_pick_release($releases, 'v2.0.0'), 'no package');
        $this->assertNull(\ks_pick_release($releases, 'v0.1.0'));
        $this->assertNull(\ks_pick_release([], ''));
    }

    /**
     * The page in the 60 minutes after the upload, served by the development server of PHP – in steps. Step 1 shows the
     * requirements and the disclaimer, step 2 the database; a database that does not answer is refused before GitHub is asked
     * (this test has no access to GitHub: a request would show "GitHub is not reachable"), and step 3 cannot be opened.
     */
    public function test_the_page_checks_the_database_before_it_asks_github(): void
    {
        $site = $this->dir.'/site';
        File::ensureDirectoryExists($site);
        self::build($site.'/kasmin-setup.php'); // the script of a release, with its texts built in
        [$server, $port] = $this->serve($site);
        try {
            $url = 'http://127.0.0.1:'.$port.'/kasmin-setup.php';
            [$page, $cookie] = $this->open($url.'?lang=en');
            $this->assertStringContainsString('data-requirements', $page, $this->serverOutput($server));
            $this->assertStringContainsString('data-disclaimer', $page, 'N2: the disclaimer in the very first installer');
            $this->assertStringNotContainsString('name="db_host"', $page, 'step 2 comes after step 1');
            $this->assertNotSame('', $cookie);
            $this->assertSame(1, preg_match('/name="csrf" value="([0-9a-f]+)"/', $page, $csrf));
            $send = fn (array $fields, string $query = '?step=1'): string => (string) @file_get_contents($url.$query, false, stream_context_create(['http' => ['method' => 'POST', 'ignore_errors' => true,
                'header' => "Content-Type: application/x-www-form-urlencoded\r\nCookie: {$cookie}\r\n", 'content' => http_build_query(['csrf' => $csrf[1] ?? '', 'action' => 'next', ...$fields])]]));
            $get = fn (string $query): string => (string) @file_get_contents($url.$query, false, stream_context_create(['http' => ['header' => "Cookie: {$cookie}\r\n"]]));

            $this->assertStringNotContainsString('name="db_host"', $get('?step=2'), 'a step that is not unlocked cannot be opened');
            $this->assertStringContainsString('Please confirm the disclaimer', $send(['step' => '1', 'server_configured' => '1']));
            $send(['step' => '1', 'server_configured' => '1', 'disclaimer' => '1']);
            $step2 = $get('?step=2');
            $this->assertStringContainsString('name="db_host"', $step2);
            $this->assertStringContainsString('data-db-tls', $step2, 'N2: encryption of the connection');
            $this->assertMatchesRegularExpression('/<div id="db_ca_box" data-db-ca\s+hidden>/', $step2, 'the CA field only with TLS');
            $this->assertStringContainsString('Check and continue', $step2);
            $this->assertStringNotContainsString('data-code-needed', $step2, 'no access code for a local database in the 60 minutes');

            $post = ['step' => '2', 'db_driver' => 'mariadb', 'db_host' => '127.0.0.1', 'db_port' => '1', 'db_name' => 'kasmin', 'db_user' => 'kasmin', 'db_password' => 'wrong'];
            $answer = $send($post, '?step=2');
            $this->assertStringContainsString('class="error"', $answer);
            $this->assertStringContainsString('The database server does not answer.', $answer);
            $this->assertStringNotContainsString('GitHub', $answer, 'GitHub was not asked');
            $this->assertStringContainsString('name="db_host"', $answer, 'still step 2');
            $this->assertStringNotContainsString('name="release"', $get('?step=3'), 'no version without a database that answered');
            $this->assertFileDoesNotExist($site.'/.env');

            // 10 tests of the database in 5 minutes per address – the 11th is refused before the database is asked.
            for ($i = 2; $i <= 10; $i++) {
                $this->assertStringNotContainsString('Too many tests of the database', $send($post, '?step=2'), "test {$i}");
            }
            $refused = $send($post, '?step=2');
            $this->assertStringContainsString('Too many tests of the database: at most 10 within 5 minutes without the access code', $refused);
            $this->assertMatchesRegularExpression('/try again from \d\d:\d\d \(in [1-5] min\.\)/', $refused);
            $this->assertFileExists($site.'/kasmin-setup-dbtests.php');
            $this->assertStringStartsWith('<?php exit;', (string) file_get_contents($site.'/kasmin-setup-dbtests.php'));
        } finally {
            $server->stop();
        }
    }

    /** The set-up script as the release builds it (installer/build-setup.php): its requirements and texts built in. */
    private static function build(string $file): void
    {
        (new Process([PHP_BINARY, base_path('installer/build-setup.php'), $file]))->mustRun();
    }

    /**
     * The page and the session cookie of the script, waiting up to 15 s for the server (slow CI runners answer late).
     *
     * @return array{0: string, 1: string}
     */
    private function open(string $url): array
    {
        $page = '';
        $headers = [];
        for ($i = 0; $i < 150 && $page === ''; $i++) {
            if ($i > 0) {
                Sleep::usleep(100_000);
            }
            // The headers from the meta data of the stream: $http_response_header is deprecated since PHP 8.5.
            $stream = @fopen($url, 'r');
            if ($stream !== false) {
                $page = (string) stream_get_contents($stream);
                $headers = array_filter((array) (stream_get_meta_data($stream)['wrapper_data'] ?? []), is_string(...));
                fclose($stream);
            }
        }
        $cookie = '';
        foreach ($headers as $header) {
            if (preg_match('/^Set-Cookie:\s*(kasmin_setup=[^;]+)/i', $header, $m) === 1) {
                $cookie = $m[1];
            }
        }

        return [$page, $cookie];
    }

    /**
     * Tests of the database without the access code – at most 10 within 5 minutes per address, counted in a PHP file that
     * shows nothing over HTTP, with a hash of the address instead of the address.
     */
    public function test_the_tests_of_the_database_are_limited_per_address(): void
    {
        $now = 1_800_000_000;
        for ($i = 0; $i < 10; $i++) {
            $this->assertNull(\ks_database_test_allowed($this->dir, '198.51.100.7', 'CODE', $now + $i * 10), "test {$i}");
        }
        // The 11th: refused until the first of the window is 5 minutes old.
        $this->assertSame($now + 300, \ks_database_test_allowed($this->dir, '198.51.100.7', 'CODE', $now + 100));
        $this->assertSame($now + 300, \ks_database_test_allowed($this->dir, '198.51.100.7', 'CODE', $now + 299), 'a refused one is not counted');
        // Another address is not affected.
        $this->assertNull(\ks_database_test_allowed($this->dir, '203.0.113.9', 'CODE', $now + 100));
        // Sliding window: at 300 s the first one has gone, one more may run; the next at 310 s.
        $this->assertNull(\ks_database_test_allowed($this->dir, '198.51.100.7', 'CODE', $now + 300));
        $this->assertSame($now + 310, \ks_database_test_allowed($this->dir, '198.51.100.7', 'CODE', $now + 301));

        $file = (string) file_get_contents($this->dir.'/kasmin-setup-dbtests.php');
        $this->assertStringStartsWith('<?php exit;', $file);
        $this->assertStringNotContainsString('198.51.100.7', $file, 'no address in plain text');
        $this->assertStringNotContainsString('CODE', $file);

        $this->assertStringContainsString('try again from '.date('H:i', $now + 300).' (in 4 min.)', \ks_database_tests_message($now + 300, 'en', $now + 100));
        $this->assertStringContainsString('versuchen Sie es ab '.date('H:i', $now + 300).' Uhr wieder (in 4 Min.)', \ks_database_tests_message($now + 300, 'de', $now + 100));

        // The file goes with the clean-up and never keeps the folder from being installed into.
        $this->assertSame(['kasmin-setup-dbtests.php'], \ks_check_target($this->dir));
        file_put_contents($this->dir.'/kasmin-setup.php', '<?php');
        $this->assertSame([], \ks_cleanup($this->dir, $this->dir.'/kasmin-setup.php'));
        $this->assertFileDoesNotExist($this->dir.'/kasmin-setup-dbtests.php');
    }

    /**
     * An IPv6 network counts as one address (/64 – whoever has one can use 2^64 addresses), and all
     * addresses together get at most 30 tests within 5 minutes; the access code lifts both limits.
     */
    public function test_the_tests_of_the_database_count_an_ipv6_network_and_all_addresses_together(): void
    {
        $this->assertSame('2001:db8:1:2::/64', \ks_rate_limit_client('2001:db8:1:2:aaaa:bbbb:cccc:dddd'));
        $this->assertSame('2001:db8:1:2::/64', \ks_rate_limit_client('[2001:DB8:1:2::1]'));
        $this->assertSame('192.0.2.1', \ks_rate_limit_client('::ffff:192.0.2.1'));
        $this->assertSame('192.0.2.1', \ks_rate_limit_client('192.0.2.1'));
        $this->assertSame('unknown', \ks_rate_limit_client('unknown'));

        $now = 1_800_000_000;
        for ($i = 0; $i < 10; $i++) {
            $this->assertNull(\ks_database_test_allowed($this->dir, '2001:db8:1:2::'.dechex($i + 1), 'CODE', $now + $i), "test {$i}");
        }
        $this->assertSame($now + 300, \ks_database_test_allowed($this->dir, '2001:db8:1:2:ffff::99', 'CODE', $now + 20), 'another address of the same /64');
        $this->assertNull(\ks_database_test_allowed($this->dir, '2001:db8:1:3::1', 'CODE', $now + 20), 'another /64');

        // 30 from all addresses together: 10 + 1 above, 19 more from other IPv4 addresses, then the next is refused.
        for ($i = 0; $i < 19; $i++) {
            $this->assertNull(\ks_database_test_allowed($this->dir, '198.51.100.'.($i + 1), 'CODE', $now + 30 + $i), "address {$i}");
        }
        $this->assertSame($now + 300, \ks_database_test_allowed($this->dir, '203.0.113.50', 'CODE', $now + 60), 'the 31st from a new address');
        $this->assertNull(\ks_database_test_allowed($this->dir, '203.0.113.50', 'CODE', $now + 300), 'once the oldest is 5 minutes old');
        $this->assertStringContainsString('(30 from all addresses together)', \ks_database_tests_message($now + 300, 'en', $now + 60));
        $this->assertStringContainsString('(30 von allen Adressen zusammen)', \ks_database_tests_message($now + 300, 'de', $now + 60));
    }

    public function test_after_the_60_minutes_the_page_asks_for_the_code_and_says_why(): void
    {
        $site = $this->dir.'/site';
        File::ensureDirectoryExists($site);
        self::build($site.'/kasmin-setup.php'); // the script of a release, with its texts built in
        touch($site.'/kasmin-setup.php', time() - 7200);
        [$server, $port] = $this->serve($site);
        try {
            $url = 'http://127.0.0.1:'.$port.'/kasmin-setup.php';
            [$page, $cookie] = $this->open($url.'?lang=en');
            $this->assertStringContainsString('ignores .htaccess files', $page, 'the development server of PHP reads no .htaccess');
            $this->assertSame(1, preg_match('/name="csrf" value="([0-9a-f]+)"/', $page, $csrf));
            @file_get_contents($url.'?step=1', false, stream_context_create(['http' => ['method' => 'POST', 'ignore_errors' => true,
                'header' => "Content-Type: application/x-www-form-urlencoded\r\nCookie: {$cookie}\r\n", 'content' => http_build_query(['csrf' => $csrf[1] ?? '', 'step' => '1', 'action' => 'next', 'disclaimer' => '1', 'server_configured' => '1'])]]));
            $step2 = (string) @file_get_contents($url.'?step=2', false, stream_context_create(['http' => ['header' => "Cookie: {$cookie}\r\n"]]));
            // The banner of step 2 says where the code is and that the file is fetched via FTP.
            $this->assertStringContainsString('data-code-needed', $step2, $this->serverOutput($server));
            $this->assertStringContainsString('This script was uploaded more than 60 minutes ago', $step2);
            $this->assertStringContainsString('download the file kasmin-setup-code.php and open it with a text editor', $step2);
            $this->assertMatchesRegularExpression('/<input id="code" name="code" autocomplete="off" required>/', $step2);
            $this->assertFileExists($site.'/kasmin-setup-code.php');
            // The code file opened in the browser says that it can only be read via FTP – never the code.
            $file = (string) @file_get_contents('http://127.0.0.1:'.$port.'/kasmin-setup-code.php', false, stream_context_create(['http' => ['ignore_errors' => true]]));
            $this->assertStringContainsString('This file can only be read via FTP.', $file);
            $this->assertStringNotContainsString(\ks_access_code($site)['code'], $file);
        } finally {
            $server->stop();
        }
    }

    /**
     * The development server of PHP on a port the system gives (port 0: free for sure, not a random guess
     * that another process – a parallel test, a service of the CI runner – may hold), started again on a new port if it stops,
     * and returned once it accepts connections (up to 15 s on slow CI runners).
     *
     * @return array{0: Process, 1: int}
     */
    private function serve(string $site): array
    {
        $server = null;
        $port = 0;
        for ($try = 0; $try < 3; $try++) {
            $probe = stream_socket_server('tcp://127.0.0.1:0', $code, $message);
            $this->assertNotFalse($probe, "no free port: {$message}");
            $port = (int) substr((string) strrchr((string) stream_socket_get_name($probe, false), ':'), 1);
            fclose($probe);
            $server = new Process([PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', $site]);
            $server->start();
            for ($i = 0; $i < 150 && $server->isRunning(); $i++) {
                $socket = @fsockopen('127.0.0.1', $port, $code, $message, 0.2);
                if ($socket !== false) {
                    fclose($socket);

                    return [$server, $port];
                }
                Sleep::usleep(100_000);
            }
            $server->stop();
        }
        $this->fail('The development server of PHP did not start. '.($server !== null ? $this->serverOutput($server) : ''));
    }

    /** What the development server wrote – shown when its page is not as expected. */
    private function serverOutput(Process $server): string
    {
        return 'Server output: '.trim($server->getOutput()."\n".$server->getErrorOutput());
    }

    /** @param  array<string, string>  $files */
    private function package(array $files): string
    {
        $zip = $this->dir.'/package-'.Str::random(4).'.zip';
        $archive = new ZipArchive;
        $archive->open($zip, ZipArchive::CREATE);
        foreach ($files as $name => $content) {
            $archive->addFromString($name, $content);
        }
        $archive->close();

        return $zip;
    }
}

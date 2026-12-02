<?php

namespace Tests\Feature\System;

use App\Models\SystemNotification;
use App\Support\Install\Defaults;
use App\Support\System\Opcache;
use App\Support\System\SystemNotifications;
use App\Support\System\SystemStatus;
use App\Support\System\Updater;
use App\Support\System\WebProtection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * P02 (0.46.2): when the domain points to the folder of Kasmin instead of public/, .htaccess files refuse everything
 * outside public/, and the system status checks over HTTP that nothing is delivered. P06: OPcache after an update.
 */
class WebProtectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        Cache::flush();
        config(['app.url' => 'https://camp.example.org', 'kasmin.runtime' => null]);
    }

    protected function tearDown(): void
    {
        Opcache::$resetUsing = null;
        parent::tearDown();
    }

    public function test_the_package_refuses_every_folder_outside_public(): void
    {
        $root = (string) file_get_contents(base_path('.htaccess'));
        $this->assertSame(WebProtection::ROOT, $root);
        $this->assertStringContainsString('RewriteRule ^(?!public/)(.*)$ public/$1 [L]', $root);
        $this->assertStringContainsString(WebProtection::MARKER, $root);
        foreach (WebProtection::FOLDERS as $folder) {
            if ($folder !== 'vendor') { // Composer creates vendor/: BootCache writes its file (BootCacheTest)
                $this->assertSame(WebProtection::DENY, @file_get_contents(base_path($folder.'/.htaccess')), $folder);
            }
        }
        $this->assertStringNotContainsString('.htaccess', (string) file_get_contents(base_path('.gitattributes')), 'not left out of the package');
    }

    /**
     * Review of 0.46.2: with the domain on the folder of Kasmin, a hoster that renews the HTTPS certificate puts its
     * challenge into .well-known/acme-challenge/ of that folder. Passed on to public/, the hoster would get Kasmin's 404
     * and the certificate would expire. Files that exist in .well-known/ are delivered before the rule for public/.
     */
    public function test_files_of_the_hoster_in_well_known_are_not_passed_to_public(): void
    {
        $root = WebProtection::ROOT;
        // Only files that exist, and before the rule that passes everything to public/.
        $this->assertMatchesRegularExpression('#RewriteCond %\{REQUEST_FILENAME\} -f\n\s*RewriteRule \^\\\\\.well-known/ - \[L\]\n#', $root);
        $this->assertLessThan((int) strpos($root, 'RewriteRule ^(?!public/)(.*)$ public/$1 [L]'), (int) strpos($root, 'RewriteRule ^\.well-known/ - [L]'));
        $this->assertNotFalse(strpos($root, 'RewriteRule ^\.well-known/ - [L]'));
    }

    public function test_missing_files_are_written_and_a_file_of_the_hoster_is_kept(): void
    {
        $base = sys_get_temp_dir().'/kasmin-protect-'.Str::random(8);
        foreach (['public', 'storage/logs', 'vendor/composer', 'config'] as $dir) {
            File::ensureDirectoryExists($base.'/'.$dir);
        }
        try {
            $this->assertSame(['.htaccess', 'config/.htaccess', 'storage/.htaccess', 'vendor/.htaccess'], WebProtection::ensure($base));
            $this->assertSame([], WebProtection::ensure($base), 'nothing twice');

            // An update: Kasmin's own file is replaced, one the hoster wrote is kept, a missing one is written.
            file_put_contents($base.'/new.htaccess', WebProtection::ROOT."# newer\n");
            $this->assertTrue(WebProtection::replaceRoot($base.'/new.htaccess', $base.'/.htaccess'));
            $this->assertStringEndsWith("# newer\n", (string) file_get_contents($base.'/.htaccess'));
            file_put_contents($base.'/.htaccess', "AddHandler php83-cgi .php\n");
            $this->assertFalse(WebProtection::replaceRoot($base.'/new.htaccess', $base.'/.htaccess'));
            $this->assertSame("AddHandler php83-cgi .php\n", file_get_contents($base.'/.htaccess'));
            unlink($base.'/.htaccess');
            $this->assertTrue(WebProtection::replaceRoot($base.'/new.htaccess', $base.'/.htaccess'));
        } finally {
            File::deleteDirectory($base);
        }
    }

    /**
     * Review after 0.46.2, tested with OpenLiteSpeed 1.9 and Apache 2.4 and 2.2: OpenLiteSpeed reads only rewrite rules
     * from .htaccess files – "Require all denied" alone delivered storage/ and vendor/ when the domain pointed to the
     * folder of Kasmin and its .htaccess was missing or the hoster's own. Apache 2.2 without mod_rewrite delivered .env:
     * the file of the folder of Kasmin had no "Deny from all". Kasmin replaces its own older files (MARKER, or a deny file of
     * 0.46.2) when a new version arrives, keeps every other file, and skips a folder it cannot write.
     */
    public function test_the_files_work_on_openlitespeed_and_apache_2_2_and_older_ones_are_replaced(): void
    {
        $this->assertMatchesRegularExpression('#<IfModule mod_rewrite\.c>\s*RewriteEngine On\s*RewriteRule \^ - \[F\]\s*</IfModule>#', WebProtection::DENY);
        $this->assertMatchesRegularExpression('#<IfModule !mod_rewrite\.c>.*<IfModule !mod_authz_core\.c>\s*Order deny,allow\s*Deny from all\s*</IfModule>\s*</IfModule>#s', WebProtection::ROOT);
        $this->assertStringContainsString(WebProtection::MARKER, WebProtection::DENY);

        $base = sys_get_temp_dir().'/kasmin-protect-'.Str::random(8);
        foreach (['public', 'storage', 'vendor', 'config', 'lang'] as $dir) {
            File::ensureDirectoryExists($base.'/'.$dir);
        }
        try {
            $deny0462 = "# Kasmin (0.46.2): the web server delivers nothing from this folder – a second line of defence when the domain points\n# to the folder of Kasmin instead of its folder public/. See docs/admin/hosting.md.\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n";
            file_put_contents($base.'/storage/.htaccess', $deny0462);
            file_put_contents($base.'/vendor/.htaccess', "# kasmin-managed\nRequire all denied\n");
            file_put_contents($base.'/config/.htaccess', "Require all denied\n"); // written by the hoster or the person
            file_put_contents($base.'/.htaccess', "# Kasmin (0.46.2) …\n# kasmin-managed: an update replaces this file\n");
            $this->assertSame(['.htaccess', 'lang/.htaccess', 'storage/.htaccess', 'vendor/.htaccess'], WebProtection::ensure($base));
            $this->assertSame(WebProtection::DENY, file_get_contents($base.'/storage/.htaccess'));
            $this->assertSame(WebProtection::ROOT, file_get_contents($base.'/.htaccess'));
            $this->assertSame("Require all denied\n", file_get_contents($base.'/config/.htaccess'), 'not Kasmin\'s: kept');
            $this->assertSame([], WebProtection::ensure($base), 'nothing twice');

            // A folder that cannot be written: skipped without a warning.
            unlink($base.'/lang/.htaccess');
            chmod($base.'/lang', 0555);
            if (! is_writable($base.'/lang')) { // as root everything can be written
                $this->assertSame([], WebProtection::ensure($base));
                $this->assertFileDoesNotExist($base.'/lang/.htaccess');
            }
        } finally {
            @chmod($base.'/lang', 0755);
            File::deleteDirectory($base);
        }
    }

    public function test_the_system_status_reports_files_the_web_server_delivers(): void
    {
        // The domain points to the folder of Kasmin and the .htaccess files do not work (nginx): everything is delivered.
        Http::fake(function (Request $request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            return match (true) {
                $path === '/.env' => Http::response("APP_KEY=base64:xxx\n"),
                str_starts_with($path, '/storage/') => Http::response((string) @file_get_contents(storage_path(substr($path, strlen('/storage/'))))),
                default => Http::response('Not found', 404),
            };
        });
        $check = collect(app(SystemStatus::class)->checks())->firstWhere('key', 'web_protection');
        $this->assertSame('error', $check['status'] ?? null);
        $this->assertStringContainsString('/.env, /storage/…', (string) $check['detail']);
        // 02f: what to do when the web server ignores .htaccess, and the page that shows how.
        $this->assertStringContainsString('It ignores the .htaccess files of Kasmin (for example nginx', (string) $check['detail']);
        $this->assertStringContainsString('point the domain to the folder public/', (string) $check['detail']);
        $this->assertStringContainsString('Servers that ignore .htaccess', (string) $check['detail']);
        $this->assertStringEndsWith('/admin/installation-problems/', (string) $check['url']);
        $this->assertSame([], glob(storage_path('app/private/web-protection-*')) ?: [], 'the probe file is removed');

        app(SystemStatus::class)->notify(app(SystemNotifications::class));
        $this->assertTrue(SystemNotification::query()->where('key', 'files_exposed')->where('level', 'danger')->exists());

        // public/ is the folder of the domain: nothing outside it comes back.
        Http::swap(new Factory);
        Http::fake(['*' => Http::response('Not found', 404)]);
        $this->assertSame([], app(WebProtection::class)->exposed(fresh: true));
        $this->assertSame('ok', collect(app(SystemStatus::class)->checks())->firstWhere('key', 'web_protection')['status'] ?? null);

        // The address cannot be reached from the server itself, an address on this computer, Docker: not checked.
        Http::swap(new Factory);
        Http::fake(fn () => throw new ConnectionException('refused'));
        $this->assertNull(app(WebProtection::class)->exposed(fresh: true));
        config(['app.url' => 'http://localhost:8000']);
        $this->assertNull(app(WebProtection::class)->exposed(fresh: true));
        $this->assertNull(collect(app(SystemStatus::class)->checks())->firstWhere('key', 'web_protection'));
    }

    /**
     * Review after 0.46.2: with http:// in APP_URL most servers answer 301 to https://, and the check took the 301 as "not
     * delivered" – a green status while /.env could be read over HTTPS. Redirects of the same host are followed now
     * (also to or from "www."); a redirect to another host is not, and counts as not delivered.
     */
    public function test_a_redirect_to_https_is_followed(): void
    {
        config(['app.url' => 'http://camp.example.org']);
        $requests = [];
        Http::fake(function (Request $request) use (&$requests) {
            $requests[] = $request->url();
            $url = $request->url();
            $path = (string) parse_url($url, PHP_URL_PATH);

            return match (true) {
                str_starts_with($url, 'http://camp.example.org/') => Http::response('', 301, ['Location' => 'https://www.camp.example.org'.$path]),
                $url === 'https://www.camp.example.org/.env' => Http::response("APP_KEY=base64:xxx\n"),
                $url === 'https://www.camp.example.org/composer.json' => Http::response('', 302, ['Location' => 'https://elsewhere.example.net/composer.json']),
                default => Http::response('Not found', 404),
            };
        });
        $this->assertSame(['/.env'], app(WebProtection::class)->exposed(fresh: true));
        $this->assertContains('https://www.camp.example.org/.env', $requests);
        $this->assertNotContains('https://elsewhere.example.net/composer.json', $requests, 'no other host');
        $this->assertSame('error', collect(app(SystemStatus::class)->checks())->firstWhere('key', 'web_protection')['status'] ?? null);

        // A redirect loop ends after three redirects.
        Http::swap(new Factory);
        $count = 0;
        Http::fake(function () use (&$count) {
            $count++;

            return Http::response('', 301, ['Location' => '/again']);
        });
        $this->assertSame([], app(WebProtection::class)->exposed(fresh: true));
        $this->assertSame(4 * 4, $count, 'four requests for each of the four files');
    }

    public function test_the_update_empties_opcache_and_the_status_shows_it(): void
    {
        $resets = 0;
        Opcache::$resetUsing = function () use (&$resets) {
            return (bool) ++$resets;
        };
        $token = Str::random(48);
        File::put(storage_path('framework/kasmin-update.json'), (string) json_encode(['token' => hash('sha256', $token), 'expires' => now()->addMinutes(5)->timestamp, 'version' => '9.9.9']));
        $this->assertTrue(app(Updater::class)->finish($token));
        $this->assertSame(1, $resets, 'emptied before the migrations of the new version');

        $check = collect(app(SystemStatus::class)->checks())->firstWhere('key', 'opcache');
        $this->assertContains($check['status'] ?? null, ['ok', 'info']);
        $this->assertNotSame('', (string) ($check['detail'] ?? ''));
        $this->assertStringNotContainsString('system.opcache', (string) ($check['detail'] ?? ''));
    }
}

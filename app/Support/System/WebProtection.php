<?php

namespace App\Support\System;

use App\Support\Proxy\Proxy;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Protection when the domain points to the folder of Kasmin instead of its folder public/ (P02, 0.46.2) – since 02f the normal
 * way on web hosting (the set-up script unpacks Kasmin into the folder of the domain), and some hosters cannot choose a
 * subfolder anyway. Without it .env (key and database password), the logs, the backups and the uploads in storage/ would be
 * delivered by the web server.
 *
 * 1. The package contains a .htaccess in the folder of Kasmin that passes every request to public/ and refuses hidden
 *    files, and one that refuses everything in each folder outside public/ (Apache; nginx ignores them). ensure() writes
 *    missing ones whenever a new version is found (BootCache), also into vendor/, which Composer creates.
 * 2. The system status fetches a few of these files over HTTP from the address of the installation and shows an error
 *    when one of them is delivered (exposed()).
 */
class WebProtection
{
    /** Folders next to public/ in which the web server must deliver nothing. */
    public const FOLDERS = ['app', 'bootstrap', 'config', 'database', 'docker', 'docs', 'installer', 'lang', 'resources', 'routes', 'storage', 'vendor'];

    /** Marks a .htaccess in the folder of Kasmin that Kasmin wrote and may replace. */
    public const MARKER = 'kasmin-managed';

    /** The .htaccess of the folder of Kasmin (the same as the file .htaccess of the package). */
    public const ROOT = <<<'HTACCESS'
        # Kasmin: the domain points to this folder (docs/admin/installation.md). Every request is passed to public/ inside –
        # no address contains "/public", nothing else is delivered – and hidden files such as .env are refused. Without
        # mod_rewrite everything is refused (Apache 2.4 and 2.2). Pointing the domain to public/ itself works as well.
        # kasmin-managed: an update replaces this file as long as this line is in it.
        <IfModule mod_rewrite.c>
            RewriteEngine On
            RewriteRule (^|/)\.(?!well-known(/|$)) - [F,L]
            # Files that the hoster puts into .well-known/ of this folder (e.g. to renew the HTTPS certificate) are delivered.
            RewriteCond %{REQUEST_FILENAME} -f
            RewriteRule ^\.well-known/ - [L]
            RewriteRule ^(?!public/)(.*)$ public/$1 [L]
        </IfModule>
        <IfModule !mod_rewrite.c>
            <IfModule mod_authz_core.c>
                Require all denied
            </IfModule>
            <IfModule !mod_authz_core.c>
                Order deny,allow
                Deny from all
            </IfModule>
        </IfModule>

        HTACCESS;

    /**
     * The .htaccess of every folder of FOLDERS. The rewrite rule is for OpenLiteSpeed (CyberPanel and many other shared
     * hosters), which reads only rewrite rules from .htaccess files and ignores "Require"; Apache refuses with either.
     */
    public const DENY = <<<'HTACCESS'
        # Kasmin: the web server delivers nothing from this folder – a second line of defence when the domain points to the
        # folder of Kasmin instead of its folder public/. See docs/admin/hosting.md.
        # kasmin-managed: Kasmin replaces this file with a newer version as long as this line is in it.
        <IfModule mod_rewrite.c>
            RewriteEngine On
            RewriteRule ^ - [F]
        </IfModule>
        <IfModule mod_authz_core.c>
            Require all denied
        </IfModule>
        <IfModule !mod_authz_core.c>
            Order deny,allow
            Deny from all
        </IfModule>

        HTACCESS;

    /** The first line of the deny files of 0.46.2, which had no MARKER: they are replaced as well. */
    private const string DENY_0462 = '# Kasmin (0.46.2): the web server delivers nothing from this folder';

    private const string CACHE_KEY = 'kasmin.web_protection';

    /**
     * Writes the .htaccess files that are missing or that Kasmin wrote in an older version: one in every folder of FOLDERS
     * that exists, and the one of the folder of Kasmin. A file the hoster or the person wrote (without MARKER) is never
     * changed; a folder that cannot be written is skipped quietly (the self-check of the system status still reports what
     * is delivered). Plain PHP: runs before the framework (BootCache).
     *
     * @return list<string> the files written, relative to $basePath
     */
    public static function ensure(string $basePath): array
    {
        $written = [];
        if (is_dir($basePath.'/public') && self::outdated($basePath.'/.htaccess', self::ROOT) && @file_put_contents($basePath.'/.htaccess', self::ROOT) !== false) {
            $written[] = '.htaccess';
        }
        foreach (self::FOLDERS as $folder) {
            $file = $basePath.'/'.$folder.'/.htaccess';
            if (is_dir($basePath.'/'.$folder) && self::outdated($file, self::DENY) && @file_put_contents($file, self::DENY) !== false) {
                $written[] = $folder.'/.htaccess';
            }
        }

        return $written;
    }

    /** Missing, or written by Kasmin and not $content (MARKER, or a deny file of 0.46.2). */
    private static function outdated(string $file, string $content): bool
    {
        if (! is_file($file)) {
            return true;
        }
        $now = @file_get_contents($file);

        return is_string($now) && $now !== $content && (str_contains($now, self::MARKER) || str_starts_with($now, self::DENY_0462));
    }

    /**
     * The .htaccess of the folder of Kasmin from a new package: written when there is none, replaced when Kasmin wrote it
     * (MARKER); one the hoster or the person wrote stays as it is. Returns whether it was written.
     */
    public static function replaceRoot(string $from, string $to): bool
    {
        if (! is_file($from) || (is_file($to) && ! str_contains((string) file_get_contents($to), self::MARKER))) {
            return false;
        }

        return copy($from, $to);
    }

    /**
     * The files that the web server delivers from the address of the installation although it must not, e.g.
     * ['/.env', '/storage/…']; [] when none is; null when it cannot be checked (the official Docker image, whose web
     * server serves public/ only; an address on this computer; the address cannot be reached). Cached for an hour.
     *
     * @return list<string>|null
     */
    public function exposed(bool $fresh = false): ?array
    {
        $base = rtrim((string) config('app.url'), '/');
        $host = (string) parse_url($base, PHP_URL_HOST);
        // The official image (KASMIN_RUNTIME=docker) serves public/ only; other containers may well serve the wrong folder.
        if (config('kasmin.runtime') === 'docker' || $host === '' || in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true)) {
            return null;
        }
        if ($fresh) {
            Cache::forget(self::CACHE_KEY);
        }
        /** @var array{exposed: list<string>|null} $result */
        $result = Cache::remember(self::CACHE_KEY, now()->addHour(), fn () => ['exposed' => $this->probe($base)]);

        return $result['exposed'];
    }

    /** @return list<string>|null */
    private function probe(string $base): ?array
    {
        // A file in storage with content nobody can guess: if it comes back, storage is public.
        $name = 'web-protection-'.Str::random(16).'.txt';
        $probe = storage_path('app/private/'.$name);
        $secret = Str::random(32);
        @file_put_contents($probe, $secret);
        $checks = [
            '/.env' => 'APP_KEY=',
            '/composer.json' => '"require"',
            '/vendor/composer/installed.json' => '"packages"',
            '/storage/app/private/'.$name => $secret,
        ];
        $exposed = [];
        $reached = false;
        try {
            foreach ($checks as $path => $content) {
                try {
                    $response = self::fetch($base.$path);
                } catch (Throwable) {
                    if (! $reached) {
                        break; // the server cannot reach its own address: do not wait for every file
                    }

                    continue;
                }
                $reached = true;
                if ($response->status() === 200 && str_contains($response->body(), $content)) {
                    $exposed[] = str_starts_with($path, '/storage/') ? '/storage/…' : $path;
                }
            }
        } finally {
            @unlink($probe);
        }

        return $reached ? $exposed : null;
    }

    /**
     * GET with the redirects of the installation's own server followed (after 0.46.2): with http:// in APP_URL most
     * servers answer 301 to https:// – the file is delivered there, so the answer after the redirect counts. Only
     * redirects to the same host (or the same with or without "www.") and at most three; anything else counts as the answer.
     */
    private static function fetch(string $url): Response
    {
        $host = self::site((string) parse_url($url, PHP_URL_HOST));
        for ($redirects = 0; ; $redirects++) {
            $response = Http::connectTimeout(3)->timeout(5)->withoutRedirecting()->withHeaders(['User-Agent' => Proxy::SELF_CHECK])->get($url);
            $location = trim((string) $response->header('Location'));
            if (! $response->redirect() || $location === '' || $redirects >= 3) {
                return $response;
            }
            $next = (string) UriResolver::resolve(new Uri($url), new Uri($location));
            if (! in_array(parse_url($next, PHP_URL_SCHEME), ['http', 'https'], true) || self::site((string) parse_url($next, PHP_URL_HOST)) !== $host) {
                return $response;
            }
            $url = $next;
        }
    }

    private static function site(string $host): string
    {
        $host = strtolower($host);

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }
}

<?php

/**
 * Kasmin setup – one-file bootstrap installer.
 *
 * Upload this file to your web space and open it in the browser, or run it on the command line.
 * It lists the current releases of Kasmin live from GitHub, downloads the chosen package, verifies its SHA-256
 * checksum, unpacks it, writes the configuration (.env) and then hands over to the Kasmin web installer.
 *
 * CLI (also used by CI):
 *   php kasmin-setup.php --target=/path/to/kasmin [--release=v0.1.0 | --branch=develop | --source=file.zip [--sha256=file|hash]]
 *       --db-host=127.0.0.1 --db-port=3306 --db-name=kasmin --db-user=kasmin --db-password=secret
 *       [--db-driver=mariadb|mysql] [--app-url=https://example.org]
 *   A package without a SHA-256 checksum is never installed (--source: the file <zip>.sha256 next to it, or --sha256).
 *
 * In the browser the script asks for an access code that only someone with access to the web space can read: it is in
 * the file kasmin-setup-code.php next to the script (a PHP file that shows nothing when it is called over HTTP). Every
 * wrong code is answered only after a delay (2 seconds, a little longer for every further wrong code from the same
 * address); nobody can lock the script for others. Deleting kasmin-setup-code.php via FTP creates a new code. Only after
 * the right code does the script ask GitHub for the releases (0.47.2): a stranger who calls the page uses up none of the
 * 60 requests per hour that GitHub allows the IP address of the server, which other customers of the hoster share.
 *
 * Licence: AGPL-3.0 – https://github.com/kasmin-org/kasmin
 */

declare(strict_types=1);

const KASMIN_REPO = 'kasmin-org/kasmin';
const KASMIN_MIN_PHP = '8.3.0';
const KASMIN_MAX_RELEASES = 10;
// Packages and checksums are only taken from the releases of the Kasmin repository (0.46.2).
const KASMIN_DOWNLOAD_PREFIX = 'https://github.com/'.KASMIN_REPO.'/releases/download/';
const KASMIN_CODE_FILE = 'kasmin-setup-code.php';
// A wrong access code is answered after this delay (seconds), one second more for every further wrong code from the same
// address within KASMIN_CODE_WINDOW seconds, at most KASMIN_CODE_MAX_DELAY (0.47.1; before, 5 wrong codes locked the script).
const KASMIN_CODE_DELAY = 2;
const KASMIN_CODE_MAX_DELAY = 10;
const KASMIN_CODE_WINDOW = 3600;
// The delay holds a PHP worker while it waits; a web host gives a site only a few. So at most this many wrong codes wait at
// the same time, and each address waits only once at a time (review before 0.47.1) – the others are answered at once.
const KASMIN_CODE_MAX_WAITING = 3;
// The release list is kept this long in the PHP session of the browser (0.47.1): GitHub allows 60 requests an hour per IP
// address, and on shared hosting many customers share one.
const KASMIN_RELEASES_TTL = 600;
// The right access code opens the session of the browser for this long (0.47.2): only then is the release list loaded.
const KASMIN_UNLOCK_TTL = 1800;
// The values of .env that come from the form or the command line (ks_check_env_values()).
const KASMIN_ENTERED_ENV = ['APP_URL', 'DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'];
// The oldest database servers Kasmin supports (0.46.2): the oldest versions that still receive security updates.
const KASMIN_MIN_MARIADB = '10.11';
const KASMIN_MIN_MYSQL = '8.4';

// ---------------------------------------------------------------------------------------------------------------
// Shared functions
// ---------------------------------------------------------------------------------------------------------------

/**
 * GitHub said that the requests of this IP address are used up (0.47.1): 60 an hour without a login, shared by every
 * customer of a web host whose sites go out through the same address. $reset is when GitHub allows requests again.
 */
final class KasminRateLimited extends RuntimeException
{
    public function __construct(public readonly int $reset)
    {
        parent::__construct('GitHub rate limit reached until '.gmdate('Y-m-d H:i', $reset).' UTC');
    }
}

/**
 * Throws KasminRateLimited when the answer says that the limit of GitHub is reached (403 or 429 with no requests left).
 *
 * @param  array<string, string>  $headers  lower-case names
 */
function ks_check_rate_limit(int $status, array $headers, ?int $now = null): void
{
    if (! in_array($status, [403, 429], true) || ($headers['x-ratelimit-remaining'] ?? null) !== '0') {
        return;
    }
    $now ??= time();
    $reset = ctype_digit($headers['x-ratelimit-reset'] ?? '') ? (int) $headers['x-ratelimit-reset'] : $now + 3600;
    // GitHub counts per hour: a reset further away (a wrong clock of the server) waits an hour, not days (review before 0.47.1).
    throw new KasminRateLimited(min(max($reset, $now + 60), $now + 3600));
}

/** Downloads over HTTPS only – also every redirect – with the certificate checked. */
function ks_http_get(string $url): string
{
    $headers = ['User-Agent: kasmin-setup', 'Accept: application/vnd.github+json'];
    $received = [];
    if (function_exists('curl_init')) {
        if (! str_starts_with($url, 'https://')) {
            throw new RuntimeException("Only HTTPS downloads are allowed: {$url}");
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$received): int {
                if (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $received[strtolower(trim($name))] = trim($value);
                }

                return strlen($line);
            },
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 300,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        ks_check_rate_limit($status, $received);
        if (! is_string($body) || $status >= 400) {
            throw new RuntimeException("Download failed ({$status}): {$url}");
        }

        return $body;
    }
    // Without curl: follow the redirects one by one, so that none of them leaves HTTPS.
    for ($redirects = 0; $redirects <= 5; $redirects++) {
        if (! str_starts_with($url, 'https://')) {
            throw new RuntimeException("Only HTTPS downloads are allowed: {$url}");
        }
        $context = stream_context_create([
            'http' => ['header' => implode("\r\n", $headers), 'timeout' => 300, 'follow_location' => 0, 'ignore_errors' => true],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $body = @file_get_contents($url, false, $context);
        $response = $http_response_header ?? [];
        preg_match('#^HTTP/\S+\s+(\d+)#', (string) ($response[0] ?? ''), $m);
        $status = (int) ($m[1] ?? 0);
        if ($status >= 300 && $status < 400) {
            $location = '';
            foreach ($response as $header) {
                if (stripos($header, 'Location:') === 0) {
                    $location = trim(substr($header, 9));
                }
            }
            $url = $location;

            continue;
        }
        foreach ($response as $header) {
            if (str_contains($header, ':')) {
                [$name, $value] = explode(':', $header, 2);
                $received[strtolower(trim($name))] = trim($value);
            }
        }
        ks_check_rate_limit($status, $received);
        if (! is_string($body) || $status === 0 || $status >= 400) {
            throw new RuntimeException("Download failed ({$status}): {$url}");
        }

        return $body;
    }
    throw new RuntimeException("Too many redirects: {$url}");
}

/**
 * The releases from GitHub. Never cached in a file, in particular not in the temporary folder, which other customers of
 * a shared server can write to (0.46.2) – the list says where the package comes from. In the browser the list is kept
 * for KASMIN_RELEASES_TTL seconds in the PHP session of the person (0.47.1, $session): only their own browser reaches it,
 * and reloading the page or installing does not ask GitHub again. A reached limit of GitHub is kept there as well, until
 * its reset – asking earlier would only be refused again.
 *
 * @param  (callable(string): string)|null  $get  for tests
 * @param  array<string, mixed>|null  $session  $_SESSION in the browser; null on the command line
 * @return list<array<string, mixed>>
 */
function ks_github_releases(?callable $get = null, ?array &$session = null, ?int $now = null): array
{
    $now ??= time();
    if ($session !== null) {
        $limited = (int) ($session['kasmin_github_limited'] ?? 0);
        if ($limited > $now) {
            throw new KasminRateLimited($limited);
        }
        $cached = $session['kasmin_releases'] ?? null;
        if (is_array($cached) && is_int($cached['at'] ?? null) && $cached['at'] > $now - KASMIN_RELEASES_TTL && $cached['at'] <= $now && is_array($cached['list'] ?? null)) {
            return $cached['list'];
        }
    }
    try {
        $data = json_decode(($get ?? 'ks_http_get')('https://api.github.com/repos/'.KASMIN_REPO.'/releases?per_page=50'), true);
    } catch (KasminRateLimited $e) {
        if ($session !== null) {
            $session['kasmin_github_limited'] = $e->reset;
        }
        throw $e;
    }
    if (! is_array($data)) {
        throw new RuntimeException('GitHub did not return a release list. Please try again later.');
    }
    // Only what the script needs (the session stays small): no release notes, no data of the people who published them.
    $list = [];
    foreach (array_filter($data, 'is_array') as $release) {
        $assets = [];
        foreach ((array) ($release['assets'] ?? []) as $asset) {
            if (is_array($asset)) {
                $assets[] = ['name' => (string) ($asset['name'] ?? ''), 'browser_download_url' => (string) ($asset['browser_download_url'] ?? '')];
            }
        }
        $list[] = ['tag_name' => (string) ($release['tag_name'] ?? ''), 'draft' => (bool) ($release['draft'] ?? false), 'prerelease' => (bool) ($release['prerelease'] ?? false),
            'published_at' => (string) ($release['published_at'] ?? ''), 'html_url' => (string) ($release['html_url'] ?? ''), 'assets' => $assets];
    }
    if ($session !== null) {
        $session['kasmin_releases'] = ['at' => $now, 'list' => $list];
        unset($session['kasmin_github_limited']);
    }

    return $list;
}

/** The message for a reached limit of GitHub, with the time it ends (in the time zone of the server and in UTC). */
function ks_rate_limit_message(KasminRateLimited $e, string $lang, ?int $now = null): string
{
    $minutes = max(1, (int) ceil(($e->reset - ($now ?? time())) / 60));
    $at = date('H:i', $e->reset).' ('.gmdate('H:i', $e->reset).' UTC)';

    return $lang === 'en'
        ? "GitHub has refused the release list for now: it allows 60 requests per hour from one IP address, and the address of this server – shared with other customers of your hoster – has used them up. Nothing is wrong with your web space. GitHub allows requests again at {$at}, in about {$minutes} minutes; then reload this page."
        : "GitHub verweigert die Release-Liste vorübergehend: Es erlaubt 60 Abfragen pro Stunde von einer IP-Adresse, und die Adresse dieses Servers – die sich andere Kundinnen und Kunden Ihres Hostings teilen – hat sie aufgebraucht. An Ihrem Webspace ist nichts falsch. GitHub erlaubt wieder Abfragen um {$at}, in etwa {$minutes} Minuten; laden Sie die Seite dann neu.";
}

/**
 * Official releases (newest first, at most 10) or development builds (one per branch). A package or checksum that is not
 * a download of a release of the Kasmin repository is ignored.
 *
 * @param  (callable(string): string)|null  $get  for tests
 * @param  list<array<string, mixed>>|null  $releases  the list of ks_github_releases(), when it was fetched already
 * @return list<array{tag: string, name: string, date: string, url: string, zip: ?string, sha: ?string}>
 */
function ks_release_list(bool $development, ?callable $get = null, ?array $releases = null): array
{
    $list = [];
    foreach ($releases ?? ks_github_releases($get) as $release) {
        $tag = (string) ($release['tag_name'] ?? '');
        $isDev = str_starts_with($tag, 'dev-');
        if (($release['draft'] ?? false) || $isDev !== $development || (! $development && ($release['prerelease'] ?? false))) {
            continue;
        }
        $zip = $sha = null;
        foreach ((array) ($release['assets'] ?? []) as $asset) {
            $name = (string) ($asset['name'] ?? '');
            if (! str_starts_with((string) ($asset['browser_download_url'] ?? ''), KASMIN_DOWNLOAD_PREFIX.$tag.'/')) {
                continue;
            }
            if (str_ends_with($name, '.zip')) {
                $zip = (string) $asset['browser_download_url'];
            } elseif (str_ends_with($name, '.zip.sha256')) {
                $sha = (string) $asset['browser_download_url'];
            }
        }
        $list[] = [
            'tag' => $tag,
            'name' => $development ? substr($tag, 4) : $tag,
            'date' => substr((string) ($release['published_at'] ?? ''), 0, 10),
            'url' => (string) ($release['html_url'] ?? ''),
            'zip' => $zip,
            'sha' => $sha,
        ];
    }

    return $development ? $list : array_slice($list, 0, KASMIN_MAX_RELEASES);
}

/** @return list<array{label: string, ok: bool}> */
function ks_requirements(string $target): array
{
    $checks = [['label' => 'PHP >= '.KASMIN_MIN_PHP.' ('.PHP_VERSION.')', 'ok' => version_compare(PHP_VERSION, KASMIN_MIN_PHP, '>=')]];
    foreach (['pdo_mysql', 'intl', 'mbstring', 'openssl', 'zip', 'gd', 'bcmath', 'fileinfo', 'tokenizer', 'xml', 'dom', 'xmlreader', 'ctype', 'json', 'iconv', 'zlib'] as $ext) {
        $checks[] = ['label' => 'PHP extension '.$ext, 'ok' => extension_loaded($ext)];
    }
    $checks[] = ['label' => 'HTTPS downloads (curl or allow_url_fopen)', 'ok' => function_exists('curl_init') || (bool) ini_get('allow_url_fopen')];
    $parent = is_dir($target) ? $target : dirname($target);
    $checks[] = ['label' => 'writable: '.$parent, 'ok' => is_writable($parent)];

    return $checks;
}

/**
 * $sha: the checksum itself (64 hexadecimal characters), a file or an HTTPS address of a .sha256 file. Without a checksum
 * nothing is installed (0.46.2): a package that cannot be checked could have been changed on its way.
 */
function ks_download_and_verify(string $zipUrlOrFile, ?string $sha, string $tmpDir): string
{
    if ($sha === null || trim($sha) === '') {
        throw new RuntimeException('The package has no SHA-256 checksum, so it cannot be checked. Nothing was installed. / Das Paket hat keine SHA-256-Prüfsumme und kann nicht geprüft werden. Es wurde nichts installiert.');
    }
    $file = $tmpDir.'/kasmin.zip';
    if (is_file($zipUrlOrFile)) {
        copy($zipUrlOrFile, $file);
    } else {
        file_put_contents($file, ks_http_get($zipUrlOrFile));
    }
    $text = preg_match('/^[0-9a-fA-F]{64}$/', trim($sha)) === 1 ? trim($sha) : (is_file($sha) ? (string) file_get_contents($sha) : ks_http_get($sha));
    $expected = strtolower(strtok(trim($text), " \t\r\n") ?: '');
    $actual = hash_file('sha256', $file);
    if (preg_match('/^[0-9a-f]{64}$/', $expected) !== 1 || ! hash_equals($expected, (string) $actual)) {
        @unlink($file);
        throw new RuntimeException('Checksum mismatch – the download is damaged or was manipulated. Nothing was installed.');
    }

    return $file;
}

function ks_extract(string $zipFile, string $target): void
{
    if (is_dir($target) && count(array_diff((array) scandir($target), ['.', '..'])) > 0) {
        throw new RuntimeException("The target directory is not empty: {$target}");
    }
    $zip = new ZipArchive();
    if ($zip->open($zipFile) !== true) {
        throw new RuntimeException('The package cannot be opened.');
    }
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);
        if (str_contains($name, '..') || str_starts_with($name, '/')) {
            throw new RuntimeException('The package contains an unsafe path.');
        }
    }
    @mkdir($target, 0755, true);
    $zip->extractTo($target);
    $zip->close();
    // ZIP files do not contain empty directories; Laravel needs these to exist and be writable.
    foreach (['storage/app/private', 'storage/app/public', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache'] as $dir) {
        @mkdir($target.'/'.$dir, 0775, true);
    }
}

/** @param array<string, string> $db */
function ks_test_database(array $db): void
{
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $db['host'], (int) $db['port'], $db['name']);
    $pdo = new PDO($dsn, $db['user'], $db['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 10]);
    // Kasmin needs InnoDB (transactions, row locks, foreign keys); stop before anything is downloaded.
    $support = $pdo->query("select SUPPORT from information_schema.ENGINES where ENGINE = 'InnoDB'");
    $value = $support !== false ? strtoupper((string) $support->fetchColumn()) : '';
    if (! in_array($value, ['YES', 'DEFAULT'], true)) {
        throw new RuntimeException('The database server cannot store tables with InnoDB, which Kasmin needs. Ask your hoster for a database with InnoDB (the standard of MariaDB and MySQL). / Der Datenbankserver kann keine Tabellen mit InnoDB anlegen, die Kasmin braucht. Fragen Sie Ihr Hosting nach einer Datenbank mit InnoDB (Standard bei MariaDB und MySQL).');
    }
    $version = $pdo->query('select version()');
    [$kind, $number] = ks_database_version($version !== false ? (string) $version->fetchColumn() : '');
    $minimum = $kind === 'MariaDB' ? KASMIN_MIN_MARIADB : KASMIN_MIN_MYSQL;
    if (version_compare($number, $minimum, '<')) {
        throw new RuntimeException("The database server is {$kind} {$number}. Kasmin needs MariaDB ".KASMIN_MIN_MARIADB.' or MySQL '.KASMIN_MIN_MYSQL." or newer (older versions no longer receive security updates). Ask your hoster for a newer database server. / Der Datenbankserver ist {$kind} {$number}. Kasmin braucht MariaDB ".KASMIN_MIN_MARIADB.' oder MySQL '.KASMIN_MIN_MYSQL.' oder neuer (ältere Versionen erhalten keine Sicherheitsupdates mehr). Fragen Sie Ihr Hosting nach einem neueren Datenbankserver.');
    }
}

/**
 * "10.11.6-MariaDB-1:10.11.6+maria~ubu2204" is MariaDB 10.11.6, "5.5.5-10.6.12-MariaDB" MariaDB 10.6.12, "8.4.3" MySQL.
 *
 * @return array{0: string, 1: string} kind and version
 */
function ks_database_version(string $version): array
{
    if (preg_match('/(?:^|-)(\d+\.\d+\.\d+)-MariaDB/i', $version, $m) === 1 || (stripos($version, 'mariadb') !== false && preg_match('/(\d+\.\d+\.\d+)/', $version, $m) === 1)) {
        return ['MariaDB', $m[1]];
    }

    return ['MySQL', preg_match('/(\d+\.\d+(?:\.\d+)?)/', $version, $m) === 1 ? $m[1] : '0'];
}

/**
 * Refuses a value that Kasmin would not read back from .env exactly as it was entered (review before 0.47.2): a control
 * character (phpdotenv turns a carriage return into a line break and drops a NUL byte; a line break lets the line of a later
 * key match inside the value), and what Laravel's env() changes after phpdotenv – "true", "false", "empty", "null" (also in
 * brackets, any case) become true, false, "" and null, and a value in matching quotes loses them. The database check would
 * pass with the real value, and Kasmin could then not connect. The message names the key, never the value.
 *
 * @param  array<string, string>  $values  name in .env => value
 */
function ks_check_env_values(array $values): void
{
    foreach ($values as $key => $value) {
        if (preg_match('/[\x00-\x08\x0A-\x1F\x7F]/', $value) === 1) {
            throw new RuntimeException("{$key}: line breaks and other control characters cannot be stored in the file .env. / Zeilenumbrüche und andere Steuerzeichen können nicht in der Datei .env gespeichert werden.".ks_env_value_hint($key));
        }
        if (in_array(strtolower($value), ['true', '(true)', 'false', '(false)', 'empty', '(empty)', 'null', '(null)'], true) || preg_match('/\A([\'"]).*\1\z/s', $value) === 1) {
            throw new RuntimeException("{$key}: this value is read differently by Kasmin (true, false, empty, null, or a value in quotes). Please choose another one. / Diesen Wert liest Kasmin anders (true, false, empty, null oder ein Wert in Anführungszeichen). Bitte wählen Sie einen anderen.".ks_env_value_hint($key));
        }
    }
}

/**
 * What to do about a value that ks_check_env_values() refuses (0.48, review 0.47.2 / 5B): the values of the database are set
 * at the hoster, so the way out is there – a new password (or user) without these characters and words, then the setup
 * again. English and German, like the other messages of this script.
 */
function ks_env_value_hint(string $key): string
{
    return match ($key) {
        'DB_PASSWORD' => "\nWhat to do: change the password of the database at your hoster – in the database administration of the panel of your web hosting (e.g. KAS → Datenbanken at all-inkl.com, \"Databases\" or \"MySQL\" elsewhere) – to one without line breaks, not true, false, empty or null and not in quotes; then run the setup again and enter the new password."
            ."\nWas tun: Ändern Sie das Passwort der Datenbank bei Ihrem Hoster – in der Datenbank-Verwaltung im Kundenmenü Ihres Webhostings (z. B. KAS → Datenbanken bei all-inkl.com, sonst „Datenbanken“ oder „MySQL“) – auf eines ohne Zeilenumbrüche, nicht true, false, empty oder null und nicht in Anführungszeichen; starten Sie dann die Einrichtung erneut und geben Sie das neue Passwort ein.",
        'DB_USERNAME', 'DB_DATABASE' => "\nWhat to do: create a database (or user) with another name in the database administration of the panel of your web hosting, then run the setup again with it."
            ."\nWas tun: Legen Sie in der Datenbank-Verwaltung im Kundenmenü Ihres Webhostings eine Datenbank (oder einen Benutzer) mit einem anderen Namen an und starten Sie die Einrichtung damit erneut.",
        default => '',
    };
}

/**
 * Writes the configuration, with a one-time token for the web installer /install (0.46.2): only who ran this script
 * knows it. Returns the token.
 *
 * @param array<string, string> $db
 */
function ks_write_env(string $target, array $db, string $appUrl): string
{
    $token = bin2hex(random_bytes(16));
    $example = $target.'/.env.example';
    $env = is_file($example) ? (string) file_get_contents($example) : '';
    $values = [
        'APP_ENV' => 'production',
        'APP_DEBUG' => 'false',
        'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
        'APP_URL' => $appUrl,
        'DB_CONNECTION' => $db['driver'],
        'DB_HOST' => $db['host'],
        'DB_PORT' => $db['port'],
        'DB_DATABASE' => $db['name'],
        'DB_USERNAME' => $db['user'],
        'DB_PASSWORD' => $db['password'],
        'KASMIN_INSTALL_TOKEN' => $token,
        // 0.46.2: one log file per day, kept for 14 days; only warnings and errors.
        'LOG_STACK' => 'daily',
        'LOG_DAILY_DAYS' => '14',
        'LOG_LEVEL' => 'warning',
    ];
    ks_check_env_values(array_intersect_key($values, array_flip(KASMIN_ENTERED_ENV))); // what was entered, not "false" of APP_DEBUG
    foreach ($values as $key => $value) {
        $line = $key.'='.(preg_match('/[\s#"\'\\\\$]/', $value) ? '"'.addcslashes($value, '"\\$').'"' : $value);
        $pattern = '/^#?\s*'.preg_quote($key, '/').'=.*$/m';
        // A callback, not a replacement string: there "\\" and "$1" are special, and a password with a backslash wrote a
        // .env that Kasmin cannot read (review after 0.47.1).
        $env = preg_match($pattern, $env) ? (string) preg_replace_callback($pattern, static fn (): string => $line, $env, 1) : $env."\n".$line;
    }
    file_put_contents($target.'/.env', $env);
    @chmod($target.'/.env', 0600);

    return $token;
}

/**
 * Returns the one-time token of the web installer.
 *
 * @param array<string, string> $db
 */
function ks_install(string $source, ?string $sha, string $target, array $db, string $appUrl): string
{
    // Before the database is asked or anything downloaded (ks_write_env() checks all values again).
    ks_check_env_values(array_combine(KASMIN_ENTERED_ENV, [$appUrl, $db['driver'], $db['host'], $db['port'], $db['name'], $db['user'], $db['password']]));
    $tmp = sys_get_temp_dir().'/kasmin-setup-'.bin2hex(random_bytes(4));
    @mkdir($tmp, 0700, true);
    try {
        ks_test_database($db);
        $zip = ks_download_and_verify($source, $sha, $tmp);
        ks_extract($zip, $target);

        return ks_write_env($target, $db, $appUrl);
    } finally {
        @unlink($tmp.'/kasmin.zip');
        @rmdir($tmp);
    }
}

/**
 * The access code of the browser (0.46.2). It is kept in a PHP file that ends right at its start, so the web server never
 * shows its content – only who can read the files of the web space (FTP, file manager of the hoster) sees it. The file
 * also counts the wrong codes of each address of the last hour, as a short hash (no IP address in plain text); they only
 * make the answer slower (ks_check_access_code()), they never lock the script.
 *
 * @return array{code: string, wrong: array<string, array{0: int, 1: int}>}
 */
function ks_access_code(string $dir): array
{
    @unlink($dir.'/kasmin-setup-code.txt'); // older versions kept the code in a text file the web server delivered
    $file = $dir.'/'.KASMIN_CODE_FILE;
    if (! is_file($file)) {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = '';
        for ($i = 0; $i < 12; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)].($i % 4 === 3 && $i < 11 ? '-' : '');
        }
        if (file_put_contents($file, ks_code_file_content($code, []), LOCK_EX) === false) {
            throw new RuntimeException('The access code cannot be written next to the script: '.$file);
        }
    }
    $handle = fopen($file, 'r');
    if ($handle === false || ! flock($handle, LOCK_SH)) {
        throw new RuntimeException('The access code cannot be read: '.$file);
    }
    $state = ks_parse_code_file((string) stream_get_contents($handle));
    flock($handle, LOCK_UN);
    fclose($handle);

    return $state;
}

/** @param  array<string, array{0: int, 1: int}>  $wrong  hash of the address => [wrong codes, time of the last one] */
function ks_code_file_content(string $code, array $wrong): string
{
    $lines = '';
    foreach ($wrong as $client => [$count, $last]) {
        $lines .= "Wrong: {$client} {$count} {$last}\n";
    }

    return "<?php exit; /* Kasmin set-up – this file shows nothing in the browser. Read it via FTP.\n"
        ."Access code: {$code}\n"
        ."A wrong code is answered after a delay (".KASMIN_CODE_DELAY.' seconds, longer for more wrong codes from the same address); delete this file for a new code.'."\n"
        .$lines."*/\n";
}

/** @return array{code: string, wrong: array<string, array{0: int, 1: int}>} */
function ks_parse_code_file(string $content): array
{
    preg_match('/Access code: ([A-Z0-9-]+)/', $content, $code);
    preg_match_all('/^Wrong: ([0-9a-f]{16}) (\d+) (\d+)$/m', $content, $lines, PREG_SET_ORDER);
    $wrong = [];
    foreach ($lines as $line) {
        $wrong[$line[1]] = [(int) $line[2], (int) $line[3]];
    }

    return ['code' => $code[1] ?? '', 'wrong' => $wrong];
}

/** Seconds before the answer to the n-th wrong code of an address within the last hour: 2, 3, 4 … at most 10. */
function ks_code_delay(int $count): int
{
    return min(KASMIN_CODE_MAX_DELAY, KASMIN_CODE_DELAY + max(0, $count - 1));
}

/**
 * Checks a code typed in the browser (upper/lower case and dashes do not matter). A wrong code is counted for the address
 * that sent it (under a lock, so parallel requests all count) and answered after ks_code_delay() seconds – outside the
 * lock, so that nobody waits for somebody else's wrong codes. The code has 60 bits: it cannot be guessed, also not with
 * many requests at once, and since 0.47.1 nobody can lock the script for the others any more (before, 5 wrong codes of
 * anybody locked it until the file was deleted). The right code clears the count of its address.
 *
 * Waiting holds a PHP worker, and a web host gives a site only a few: many wrong codes at once would have held all of them
 * (the site and the other sites of the web space stopped answering). So a wrong code waits only while its address has no
 * other wrong code waiting and fewer than KASMIN_CODE_MAX_WAITING wrong codes wait in all; any other is answered at once
 * (review before 0.47.1). Who types a wrong code and tries again still waits a little longer each time.
 *
 * @param  (callable(int): mixed)|null  $sleep  for tests
 */
function ks_check_access_code(string $dir, string $input, string $client = '', ?callable $sleep = null, ?int $now = null): bool
{
    ks_access_code($dir); // creates the file if it is missing
    $handle = fopen($dir.'/'.KASMIN_CODE_FILE, 'r+');
    if ($handle === false || ! flock($handle, LOCK_EX)) {
        throw new RuntimeException('The access code cannot be read.');
    }
    $now ??= time();
    try {
        ['code' => $code, 'wrong' => $wrong] = ks_parse_code_file((string) stream_get_contents($handle));
        if ($code === '') {
            throw new RuntimeException('The file '.KASMIN_CODE_FILE.' is damaged. Delete it via FTP; the next call creates a new code.');
        }
        $normal = static fn (string $value): string => (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($value));
        $ok = hash_equals($normal($code), $normal($input));
        $key = substr(hash('sha256', $code.'|'.$client), 0, 16);
        $wrong = array_filter($wrong, static fn (array $entry): bool => $entry[1] > $now - KASMIN_CODE_WINDOW);
        $delay = 0;
        if ($ok) {
            unset($wrong[$key]);
        } else {
            // Still waiting: the answer to the last wrong code of an address is not sent before its time plus its delay.
            $waiting = static fn (array $entry): bool => $entry[1] + ks_code_delay($entry[0]) > $now;
            $previous = $wrong[$key] ?? null;
            $count = ($previous[0] ?? 0) + 1;
            if (($previous === null || ! $waiting($previous)) && count(array_filter($wrong, $waiting)) < KASMIN_CODE_MAX_WAITING) {
                $delay = ks_code_delay($count);
            }
            $wrong[$key] = [$count, $now];
            uasort($wrong, static fn (array $a, array $b): int => $b[1] <=> $a[1]);
            $wrong = array_slice($wrong, 0, 500, true); // many addresses: the file stays small
        }
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, ks_code_file_content($code, $wrong));
        fflush($handle);
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
    if ($delay > 0) {
        ($sleep ?? 'sleep')($delay);
    }

    return $ok;
}

/**
 * Opens the session of the browser after the right access code (0.47.2, review 0.47.1 / 9B): for KASMIN_UNLOCK_TTL seconds,
 * and only for this code – a hash of it, not the code itself. A new code (kasmin-setup-code.php deleted via FTP) closes the
 * pages opened with the old one (review before 0.47.2).
 *
 * @param  array<string, mixed>  $session
 */
function ks_unlock(array &$session, string $code, ?int $now = null): void
{
    $session['kasmin_unlocked'] = ['at' => $now ?? time(), 'code' => hash('sha256', $code)];
}

/**
 * Whether the access code $code (the current one of kasmin-setup-code.php) was entered in this session of the browser,
 * less than KASMIN_UNLOCK_TTL seconds ago (ks_unlock()).
 *
 * @param  array<string, mixed>  $session
 */
function ks_unlocked(array $session, string $code, ?int $now = null): bool
{
    $unlocked = $session['kasmin_unlocked'] ?? null;
    $at = is_array($unlocked) ? ($unlocked['at'] ?? null) : null;
    $now ??= time();

    return $code !== '' && is_int($at) && $at <= $now && $at > $now - KASMIN_UNLOCK_TTL
        && is_string($unlocked['code'] ?? null) && hash_equals($unlocked['code'], hash('sha256', $code));
}

/**
 * The release list for the page: only for a session opened with the access code $code (ks_unlocked()) – before, every call
 * of the page asked GitHub, also one by a stranger, and used up one of the 60 requests per hour of the shared IP address.
 * Returns the list or null with the message why it is missing.
 *
 * @param  array<string, mixed>  $session
 * @param  (callable(string): string)|null  $get  for tests
 * @return array{0: list<array<string, mixed>>|null, 1: ?string}
 */
function ks_web_releases(array &$session, string $lang, string $code, ?callable $get = null, ?int $now = null): array
{
    if (! ks_unlocked($session, $code, $now)) {
        return [null, null];
    }
    try {
        return [ks_github_releases($get, $session, $now), null];
    } catch (KasminRateLimited $e) {
        return [null, ks_rate_limit_message($e, $lang, $now)];
    } catch (Throwable $e) {
        return [null, ($lang === 'en' ? 'GitHub is not reachable: ' : 'GitHub ist nicht erreichbar: ').$e->getMessage()];
    }
}

// Tests load only the functions above (tests/Feature/Install/SetupScriptTest.php).
if (defined('KASMIN_SETUP_FUNCTIONS_ONLY')) {
    return;
}

// ---------------------------------------------------------------------------------------------------------------
// Command line
// ---------------------------------------------------------------------------------------------------------------

if (PHP_SAPI === 'cli') {
    $o = getopt('', ['target:', 'release:', 'branch:', 'source:', 'sha256:', 'db-driver:', 'db-host:', 'db-port:', 'db-name:', 'db-user:', 'db-password:', 'app-url:', 'list', 'list-branches']);
    try {
        if (isset($o['list']) || isset($o['list-branches'])) {
            foreach (ks_release_list(isset($o['list-branches'])) as $r) {
                echo "{$r['name']}\t{$r['date']}\t{$r['url']}\n";
            }
            exit(0);
        }
        $target = (string) ($o['target'] ?? '');
        if ($target === '') {
            throw new RuntimeException('--target is required.');
        }
        foreach (ks_requirements($target) as $check) {
            echo ($check['ok'] ? '[ok] ' : '[missing] ').$check['label']."\n";
            if (! $check['ok']) {
                exit(1);
            }
        }
        $sha = isset($o['sha256']) ? (string) $o['sha256'] : null; // a file, an HTTPS address or the checksum itself
        if (isset($o['source'])) {
            $source = (string) $o['source'];
            $sha ??= is_file($source.'.sha256') ? $source.'.sha256' : null;
        } else {
            $wanted = isset($o['branch']) ? 'dev-'.preg_replace('/[^A-Za-z0-9._-]/', '-', (string) $o['branch']) : (string) ($o['release'] ?? '');
            $list = ks_release_list(isset($o['branch']));
            $release = $wanted === '' ? ($list[0] ?? null) : (array_values(array_filter($list, fn ($r) => $r['tag'] === $wanted))[0] ?? null);
            if ($release === null || $release['zip'] === null) {
                throw new RuntimeException('Release not found: '.($wanted ?: 'latest'));
            }
            [$source, $sha] = [$release['zip'], $release['sha']];
        }
        $db = [
            'driver' => (string) ($o['db-driver'] ?? 'mariadb'), 'host' => (string) ($o['db-host'] ?? '127.0.0.1'),
            'port' => (string) ($o['db-port'] ?? '3306'), 'name' => (string) ($o['db-name'] ?? 'kasmin'),
            'user' => (string) ($o['db-user'] ?? 'kasmin'), 'password' => (string) ($o['db-password'] ?? ''),
        ];
        $appUrl = rtrim((string) ($o['app-url'] ?? 'http://localhost'), '/');
        $token = ks_install($source, $sha, $target, $db, $appUrl);
        echo "Kasmin unpacked to {$target}. Point the web server to {$target}/public and open:\n{$appUrl}/install?token={$token}\n";
        exit(0);
    } catch (Throwable $e) {
        fwrite(STDERR, 'Error: '.($e instanceof KasminRateLimited ? ks_rate_limit_message($e, 'en') : $e->getMessage())."\n");
        exit(1);
    }
}

// ---------------------------------------------------------------------------------------------------------------
// Web
// ---------------------------------------------------------------------------------------------------------------

// The session holds the token of the form and, since 0.47.1, the release list. Review before 0.47.1: a cookie of its own (not
// the PHPSESSID of another application on the same domain), not readable by JavaScript, never sent along by other sites,
// only over HTTPS when the page is, and no session id that PHP did not create itself.
session_name('kasmin_setup');
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Strict', 'use_strict_mode' => true, 'use_only_cookies' => true,
    'cookie_secure' => (! empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443']);
$lang = ($_GET['lang'] ?? $_SESSION['lang'] ?? 'de') === 'en' ? 'en' : 'de';
$_SESSION['lang'] = $lang;
$t = static fn (string $de, string $en): string => htmlspecialchars($lang === 'en' ? $en : $de, ENT_QUOTES);
$h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES);

// Access code: only someone with access to the web space (FTP) can read it (see ks_access_code()).
$codeFile = __DIR__.'/'.KASMIN_CODE_FILE;
$error = $message = $installLink = null;
$accessCode = ''; // the current code: a session opened with another one is closed (ks_unlocked())
try {
    $accessCode = ks_access_code(__DIR__)['code'];
} catch (Throwable $e) {
    $error = $e->getMessage();
}
$_SESSION['csrf'] ??= bin2hex(random_bytes(16));

$target = dirname(__DIR__).'/kasmin';
$development = ! empty($_REQUEST['development']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (! hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Session expired, please reload the page.');
        }
        if (($_POST['step'] ?? '') === 'code') {
            // Step 1 (0.47.2): the access code opens the session; a new session id, so that one known before does not count.
            if (! ks_check_access_code(__DIR__, (string) ($_POST['code'] ?? ''), (string) ($_SERVER['REMOTE_ADDR'] ?? ''))) {
                throw new RuntimeException($lang === 'en' ? 'Wrong access code.' : 'Falscher Zugangscode.');
            }
            session_regenerate_id(true);
            ks_unlock($_SESSION, $accessCode);
        } elseif (! ks_unlocked($_SESSION, $accessCode)) {
            throw new RuntimeException($lang === 'en' ? 'Please enter the access code (again).' : 'Bitte geben Sie den Zugangscode (erneut) ein.');
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

// The release list: only after the right access code (0.47.2), at most one request to GitHub per call, kept for 10 minutes in
// the session (0.47.1) – reloading the page, switching the language or installing does not ask again. A reached limit of
// GitHub says when it ends.
[$githubReleases, $githubError] = ks_web_releases($_SESSION, $lang, $accessCode);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === null && ($_POST['step'] ?? '') === 'install') {
    try {
        $target = rtrim((string) ($_POST['target'] ?? $target), '/');
        $tag = (string) ($_POST['release'] ?? '');
        if ($githubReleases === null) {
            throw new RuntimeException((string) $githubError);
        }
        $release = array_values(array_filter(ks_release_list($development, null, $githubReleases), fn ($r) => $r['tag'] === $tag))[0] ?? null;
        if ($release === null || $release['zip'] === null) {
            throw new RuntimeException('Release not found.');
        }
        $db = [
            'driver' => ($_POST['db_driver'] ?? '') === 'mysql' ? 'mysql' : 'mariadb', 'host' => (string) ($_POST['db_host'] ?? ''),
            'port' => (string) (($_POST['db_port'] ?? '') ?: '3306'), 'name' => (string) ($_POST['db_name'] ?? ''),
            'user' => (string) ($_POST['db_user'] ?? ''), 'password' => (string) ($_POST['db_password'] ?? ''),
        ];
        $scheme = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $appUrl = rtrim((string) (($_POST['app_url'] ?? '') ?: $scheme.'://'.$_SERVER['HTTP_HOST']), '/');
        $installLink = $appUrl.'/install?token='.ks_install($release['zip'], $release['sha'], $target, $db, $appUrl);
        if (! empty($_POST['delete_self'])) {
            @unlink($codeFile);
            @unlink(__FILE__);
        }
        unset($_SESSION['kasmin_unlocked']); // done: the session opens nothing any more
        $message = $target;
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$unlocked = ks_unlocked($_SESSION, $accessCode);
$releases = $githubReleases === null ? [] : ks_release_list($development, null, $githubReleases);
if ($unlocked && $githubReleases === null) {
    $error ??= $githubError;
}
$checks = ks_requirements($target);
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Kasmin Setup</title>
    <style>
        body { font-family: system-ui, sans-serif; margin: 0; padding: 1.5rem 1rem; background: #f3faf3; color: #14501C; }
        main { max-width: 40rem; margin: 0 auto; background: #fff; border-radius: 1rem; padding: 1.25rem; box-shadow: 0 1px 4px rgba(0,0,0,.08); }
        label { display: block; margin: .75rem 0 .25rem; font-weight: 600; }
        input, select { width: 100%; box-sizing: border-box; padding: .6rem; border: 1px solid #b6e3b9; border-radius: .5rem; font-size: 1rem; }
        input[type=checkbox] { width: auto; }
        button { width: 100%; margin-top: 1.25rem; padding: .8rem; border: 0; border-radius: .5rem; background: #1DA029; color: #fff; font-size: 1rem; font-weight: 600; }
        .error { background: #fdecec; color: #8a1c1c; padding: .75rem; border-radius: .5rem; }
        .ok { background: #dcf1dd; padding: .75rem; border-radius: .5rem; }
        .row { display: flex; gap: .5rem; align-items: center; }
        small { color: #187f22; }
    </style>
</head>
<body>
<main>
    <p style="text-align:right"><a href="?lang=de">Deutsch</a> · <a href="?lang=en">English</a></p>
    <h1>Kasmin Setup</h1>
    <?php if ($error): ?><p class="error"><?= $h($error) ?></p><?php endif; ?>
    <?php if ($message): ?>
        <div class="ok">
            <p><?= $t('Kasmin wurde entpackt nach:', 'Kasmin was unpacked to:') ?> <code><?= $h($message) ?></code></p>
            <p><?= $t('Stellen Sie jetzt das Verzeichnis der Domain auf', 'Now point the document root of your domain to') ?> <code><?= $h($message) ?>/public</code> <?= $t('und öffnen Sie danach diese Adresse:', 'and then open this address:') ?></p>
            <p><a href="<?= $h((string) $installLink) ?>"><code><?= $h((string) $installLink) ?></code></a></p>
            <p><small><?= $t('Notieren Sie die Adresse: Sie enthält ein Einmal-Token, ohne das /install nicht startet. Es steht bis zur Installation auch als KASMIN_INSTALL_TOKEN in der Datei .env im Zielverzeichnis (per FTP lesbar); danach entfernt Kasmin die Zeile.', 'Write the address down: it contains a one-time token without which /install does not start. Until the installation it is also in the file .env in the target directory as KASMIN_INSTALL_TOKEN (readable via FTP); afterwards Kasmin removes the line.') ?></small></p>
        </div>
    <?php else: ?>
        <h2><?= $t('Voraussetzungen', 'Requirements') ?></h2>
        <ul><?php foreach ($checks as $c): ?><li><?= $c['ok'] ? '✓' : '✗' ?> <?= $h($c['label']) ?></li><?php endforeach; ?></ul>
        <?php if (! $unlocked): ?>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
            <input type="hidden" name="step" value="code">
            <label><?= $t('Zugangscode', 'Access code') ?></label>
            <input name="code" required autocomplete="off">
            <small><?= $t('Steht in der Datei kasmin-setup-code.php neben diesem Skript (per FTP lesen; im Browser zeigt sie nichts). Ein falscher Code wird erst nach einigen Sekunden beantwortet. Erst danach lädt die Seite die Versionen von GitHub.', 'Found in the file kasmin-setup-code.php next to this script (read it via FTP; in the browser it shows nothing). A wrong code is answered only after a few seconds. Only then does the page load the versions from GitHub.') ?></small>
            <button type="submit"><?= $t('Weiter', 'Continue') ?></button>
        </form>
        <?php else: ?>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
            <input type="hidden" name="step" value="install">
            <div class="row" style="margin-top:1rem">
                <input type="checkbox" id="dev" name="development" value="1" <?= $development ? 'checked' : '' ?> onchange="location.search='?development='+(this.checked?1:'')">
                <label for="dev" style="margin:0"><?= $t('Entwicklungsmodus (Branch statt Release – nicht für den Echtbetrieb)', 'Development mode (branch instead of release – not for production)') ?></label>
            </div>

            <label><?= $development ? $t('Branch', 'Branch') : $t('Version', 'Version') ?></label>
            <select name="release" required>
                <?php foreach ($releases as $r): ?>
                    <option value="<?= $h($r['tag']) ?>"><?= $h($r['name']) ?> (<?= $h($r['date']) ?>)</option>
                <?php endforeach; ?>
            </select>
            <small><?php foreach (array_slice($releases, 0, KASMIN_MAX_RELEASES) as $r): ?><a href="<?= $h($r['url']) ?>" target="_blank" rel="noopener"><?= $h($r['name']) ?></a> · <?php endforeach; ?><?= $t('Änderungen ansehen', 'view changes') ?></small>

            <label><?= $t('Zielverzeichnis', 'Target directory') ?></label>
            <input name="target" value="<?= $h($target) ?>" required>
            <small><?= $t('Am besten außerhalb des öffentlichen Webverzeichnisses; die Domain zeigt danach auf den Unterordner public.', 'Preferably outside the public web folder; the domain then points to its public subfolder.') ?></small>

            <h2><?= $t('Datenbank (MariaDB oder MySQL)', 'Database (MariaDB or MySQL)') ?></h2>
            <label>Driver</label>
            <select name="db_driver"><option value="mariadb">MariaDB</option><option value="mysql">MySQL</option></select>
            <label>Host</label><input name="db_host" value="localhost" required>
            <label>Port</label><input name="db_port" value="3306">
            <label><?= $t('Datenbankname', 'Database name') ?></label><input name="db_name" required>
            <label><?= $t('Benutzer', 'User') ?></label><input name="db_user" required>
            <label><?= $t('Passwort', 'Password') ?></label><input name="db_password" type="password">
            <label><?= $t('Adresse der Installation (URL)', 'Address of the installation (URL)') ?></label>
            <input name="app_url" placeholder="https://kasmin.example.org">

            <div class="row" style="margin-top:1rem">
                <input type="checkbox" id="del" name="delete_self" value="1" checked>
                <label for="del" style="margin:0"><?= $t('Dieses Setup-Skript danach löschen', 'Delete this setup script afterwards') ?></label>
            </div>
            <p style="margin-top:1rem"><small><?= $t('Kasmin ist freie Software unter der AGPL-3.0, ohne jede Gewährleistung und ohne Anspruch auf Support, Ersatz oder Schadenersatz; die Nutzung erfolgt auf eigene Gefahr, auch bei Datenverlust. Den vollständigen Haftungsausschluss bestätigen Sie im nächsten Schritt (/install).', 'Kasmin is free software under the AGPL-3.0, without any warranty and without a claim to support, replacement or damages; you use it at your own risk, also in case of data loss. You confirm the full disclaimer in the next step (/install).') ?></small></p>
            <button type="submit"><?= $t('Herunterladen, prüfen und entpacken', 'Download, verify and unpack') ?></button>
        </form>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>

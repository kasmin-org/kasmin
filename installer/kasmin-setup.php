<?php

/**
 * Kasmin setup – one-file bootstrap installer.
 *
 * Upload this file to your web space and open it in the browser, or run it on the command line.
 * It lists the current releases of Kasmin live from GitHub, downloads the chosen package, verifies its SHA-256
 * checksum and – once KASMIN_RELEASE_KEYS holds a public key (package 10) – its minisign signature, unpacks it, writes the
 * configuration (.env) and then hands over to the Kasmin web installer.
 *
 * CLI (also used by CI):
 *   php kasmin-setup.php --target=/path/to/kasmin [--release=v0.1.0 | --branch=<branch> | --source=file.zip [--sha256=file|hash]
 *       [--signature=file.zip.minisig]] [--allow-unsigned]
 *       --db-host=127.0.0.1 --db-port=3306 --db-name=kasmin --db-user=kasmin --db-password=secret
 *       [--db-driver=mariadb|mysql] [--app-url=https://example.org]
 *       [--smtp-host=smtp.example.org --smtp-encryption=ssl|tls [--smtp-port=465] [--smtp-username=…] [--smtp-password=…]
 *        --mail-from=camp@example.org [--mail-from-name=…] --admin-email=admin@example.org [--skip-mail-test]]
 *   The mail server is optional here: given, it is tested (login and a test mail to --admin-email) and written to .env for
 *   /install, which asks for it otherwise (02b).
 *   A package without a SHA-256 checksum is never installed (--source: the file <zip>.sha256 next to it, or --sha256).
 *   Package 10: once KASMIN_RELEASE_KEYS holds a public key, a package needs a valid signature as well (--source: the file
 *   <zip>.minisig next to it, or --signature). Without one, --allow-unsigned installs a local package (--source, e.g. the
 *   CI), a release older than KASMIN_SIGNED_SINCE or a development build (97B: only stable releases are signed; pre-releases
 *   are not in the list, a downloaded one is a local package) – with a warning; a stable release vX.Y.Z from KASMIN_SIGNED_SINCE
 *   on never.
 *
 * 02f (simple install): upload the script into the EMPTY folder the domain points to and open it there; Kasmin is unpacked into
 * that same folder (its .htaccess passes every request to public/, so no address contains "/public"). Within 60 minutes after
 * the upload (the modification time of this file) and with a local database (ks_database_locality()) no access code is needed;
 * the page then checks the database first and loads the release list from GitHub only after it answered (5B: no request to
 * GitHub without valid database data, ks_database_checked()); at the end the script deletes itself and hands the one-time
 * token of /install over in a POST request (ks_handover_form()).
 *
 * Otherwise the script asks in the browser for an access code that only someone with access to the web space can read: it is in
 * the file kasmin-setup-code.php next to the script (a PHP file that shows nothing when it is called over HTTP). Every
 * wrong code is answered only after a delay (2 seconds, a little longer for every further wrong code from the same
 * address; behind Cloudflare the address of the visitor, 02g: ks_client_address()); nobody can lock the script for others. Deleting kasmin-setup-code.php via FTP creates a new code. Only after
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
// Package 10: the public keys of the release signatures (minisign, Ed25519) – the same list as release_keys in
// config/kasmin.php (key id as minisign prints it => the second line of minisign.pub; docs/development/signing.md). Empty: the
// checksum only, as before. Once a key is here, a package needs a valid signature.
const KASMIN_RELEASE_KEYS = [
    // 'ABCDEF0123456789' => 'RW…',
];
// The first version whose release is signed (set together with the first key): an older release has no signature and is only
// installed with --allow-unsigned or the box in the form, after a warning. Empty: no release may be unsigned.
const KASMIN_SIGNED_SINCE = '';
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
// The mail server (02b, review 0.50 / 1A): written to .env for /install, which shows it, tests it again and stores it in the
// database (then the lines are removed). Key of the form => name in .env.
const KASMIN_MAIL_ENV = ['host' => 'KASMIN_MAIL_HOST', 'port' => 'KASMIN_MAIL_PORT', 'encryption' => 'KASMIN_MAIL_ENCRYPTION', 'username' => 'KASMIN_MAIL_USERNAME',
    'password' => 'KASMIN_MAIL_PASSWORD', 'from_address' => 'KASMIN_MAIL_FROM_ADDRESS', 'from_name' => 'KASMIN_MAIL_FROM_NAME', 'admin_email' => 'KASMIN_ADMIN_EMAIL'];
// Seconds to wait for the mail server: the request of the web page must end within 30 seconds.
const KASMIN_SMTP_TIMEOUT = 10;
// 02f: within this many seconds after the upload (modification time of this file) a local database needs no access code. A time
// more than KASMIN_UPLOAD_CLOCK_SKEW seconds in the future (an FTP program that kept the time of the original file on a wrong
// clock) counts as no upload time: the code is needed.
const KASMIN_UPLOAD_WINDOW = 3600;
const KASMIN_UPLOAD_CLOCK_SKEW = 300;
// 86B: tests of the database without the access code (the 60 minutes after the upload): at most KASMIN_DB_TESTS within
// KASMIN_DB_TESTS_WINDOW seconds per address, counted in a file next to the script like the wrong access codes.
const KASMIN_DB_TESTS = 10;
const KASMIN_DB_TESTS_WINDOW = 300;
// Review before 0.65: and at most KASMIN_DB_TESTS_TOTAL from all addresses together – an IPv6 network (/64, often more) or many
// IPv4 addresses would otherwise each get their own 10. The access code lifts both limits.
const KASMIN_DB_TESTS_TOTAL = 30;
const KASMIN_DB_TESTS_FILE = 'kasmin-setup-dbtests.php';
// 02f: what may already be in the folder Kasmin is unpacked into, besides this script and its code file: what hosters put into
// a new folder (the folder for renewing the HTTPS certificate, a CGI folder, PHP settings, a placeholder page, an error log).
// Anything else means the folder is not empty – Kasmin is never unpacked over another website.
const KASMIN_TOLERATED = ['.well-known', 'cgi-bin', '.user.ini', 'php.ini', '.ftpquota', 'error_log', 'index.html', 'index.htm', '.htaccess'];
// 02f: the working folder of the script in the target (download and unpacking); removed at the end, also after an error.
const KASMIN_WORK_PREFIX = '.kasmin-setup-';
// 96A: the prefix of the tables a new installation gets unless another one is chosen ("" for none). With it Kasmin can share a
// database with other applications – web hosting often offers only one. Letters a–z, digits and "_", at most 20 characters.
const KASMIN_DEFAULT_PREFIX = 'kasmin_';
const KASMIN_MAX_PREFIX = 20;
// The oldest database servers Kasmin supports (0.46.2): the oldest versions that still receive security updates.
const KASMIN_MIN_MARIADB = '10.11';
const KASMIN_MIN_MYSQL = '8.4';
// 02g: behind Cloudflare every request comes from a server of Cloudflare. The delay after a wrong access code counts per visitor
// only when the request comes from an address range of Cloudflare: then CF-Connecting-IP is the address of the visitor. The
// ranges are asked from Cloudflare (only when a request has this header) and kept in this file next to the script for a day;
// after a failed request the script asks again after KASMIN_CLOUDFLARE_RETRY seconds at the earliest.
const KASMIN_CLOUDFLARE_FILE = 'kasmin-setup-cloudflare.php';
const KASMIN_CLOUDFLARE_URL = 'https://api.cloudflare.com/client/v4/ips';
const KASMIN_CLOUDFLARE_TTL = 86400;
const KASMIN_CLOUDFLARE_RETRY = 600;
const KASMIN_CLOUDFLARE_TIMEOUT = 5;

// ---------------------------------------------------------------------------------------------------------------
// Shared functions
// ---------------------------------------------------------------------------------------------------------------

/** 83A: the database has tables in it – the page shows the note (ks_tables_notice()) and installs on the second click. */
final class KasminTablesNotice extends RuntimeException
{
    public function __construct(string $notice, public readonly string $ack)
    {
        parent::__construct($notice);
    }
}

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

/** Downloads over HTTPS only – also every redirect – with the certificate checked; at most $timeout seconds. */
function ks_http_get(string $url, int $timeout = 300): string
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
            CURLOPT_TIMEOUT => $timeout,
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
            'http' => ['header' => implode("\r\n", $headers), 'timeout' => $timeout, 'follow_location' => 0, 'ignore_errors' => true],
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
 * @return list<array{tag: string, name: string, date: string, url: string, zip: ?string, sha: ?string, sig: ?string}>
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
        // Review before 0.65: outside the development mode only a stable tag vX.Y.Z (as the self-update, Releases) – a tag with a
        // suffix is a pre-release even without the flag of GitHub, and pre-releases are not signed (97B): one published without
        // the flag must not be offered, unsigned, as the newest version.
        if (! $development && preg_match('/^v\d+\.\d+\.\d+$/', $tag) !== 1) {
            continue;
        }
        // Package 10: only the files named after the tag (kasmin-<tag>.zip, as the release workflow names them). The signature
        // must name this file, so a package of another (older) version is never accepted under a newer tag – not even when
        // somebody uploaded it, with its valid signature, to the newer release.
        $zip = $sha = $sig = null;
        $package = KASMIN_DOWNLOAD_PREFIX.$tag.'/'.ks_package_name($tag);
        foreach ((array) ($release['assets'] ?? []) as $asset) {
            $url = (string) ($asset['browser_download_url'] ?? '');
            if ($url === $package) {
                $zip = $url;
            } elseif ($url === $package.'.sha256') {
                $sha = $url;
            } elseif ($url === $package.'.minisig') {
                $sig = $url;
            }
        }
        $list[] = [
            'tag' => $tag,
            'name' => $development ? substr($tag, 4) : $tag,
            'date' => substr((string) ($release['published_at'] ?? ''), 0, 10),
            'url' => (string) ($release['html_url'] ?? ''),
            'zip' => $zip,
            'sha' => $sha,
            'sig' => $sig,
        ];
    }

    return $development ? $list : array_slice($list, 0, KASMIN_MAX_RELEASES);
}

/**
 * Review after 0.63: the name a local package (--source: a file or an HTTPS address) must have in its signature – its own file
 * name, as kasmin:release:verify checks it. A package downloaded by hand keeps the name of the release (kasmin-v1.2.0.zip).
 */
function ks_source_name(string $source): string
{
    $path = str_starts_with($source, 'https://') ? (string) parse_url($source, PHP_URL_PATH) : $source;

    return basename(str_replace('\\', '/', $path));
}

/** Package 10: the file name of the package of the release $tag – the name its signature must give ("file:<name>"). */
function ks_package_name(string $tag): string
{
    return 'kasmin-'.$tag.'.zip';
}

/** @return list<array{label: string, ok: bool}> */
function ks_requirements(string $target): array
{
    $checks = [['label' => 'PHP >= '.KASMIN_MIN_PHP.' ('.PHP_VERSION.')', 'ok' => version_compare(PHP_VERSION, KASMIN_MIN_PHP, '>=')]];
    foreach (['pdo_mysql', 'intl', 'mbstring', 'openssl', 'zip', 'gd', 'bcmath', 'fileinfo', 'tokenizer', 'xml', 'dom', 'xmlreader', 'ctype', 'json', 'iconv', 'zlib'] as $ext) {
        $checks[] = ['label' => 'PHP extension '.$ext, 'ok' => extension_loaded($ext)];
    }
    if (KASMIN_RELEASE_KEYS !== []) {
        $checks[] = ['label' => 'PHP extension sodium (signature of the package)', 'ok' => ks_sodium_available()]; // package 10
    }
    $checks[] = ['label' => 'HTTPS downloads (curl or allow_url_fopen)', 'ok' => function_exists('curl_init') || (bool) ini_get('allow_url_fopen')];
    $parent = is_dir($target) ? $target : dirname($target);
    $checks[] = ['label' => 'writable: '.$parent, 'ok' => is_writable($parent)];

    return $checks;
}

/**
 * $sha: the checksum itself (64 hexadecimal characters), a file or an HTTPS address of a .sha256 file. Without a checksum
 * nothing is installed (0.46.2): a package that cannot be checked could have been changed on its way.
 *
 * Package 10: once KASMIN_RELEASE_KEYS holds a public key, $signature (a .minisig file or its HTTPS address) must verify with one
 * of them, and its trusted comment must name $name (the file name of the package: of the release, or of the local --source, ks_source_name(); null: not checked). A
 * package without a signature is only installed with $allowUnsigned (the caller decides with ks_unsigned_allowed()).
 */
function ks_download_and_verify(string $zipUrlOrFile, ?string $sha, string $tmpDir, ?string $signature = null, ?string $name = null, bool $allowUnsigned = false): string
{
    if ($sha === null || trim($sha) === '') {
        throw new RuntimeException('The package has no SHA-256 checksum, so it cannot be checked. Nothing was installed. / Das Paket hat keine SHA-256-Prüfsumme und kann nicht geprüft werden. Es wurde nichts installiert.');
    }
    $signed = KASMIN_RELEASE_KEYS !== [] && $signature !== null && trim($signature) !== '';
    if (KASMIN_RELEASE_KEYS !== [] && ! $signed && ! $allowUnsigned) {
        throw new RuntimeException('The package has no signature, so nobody can tell whether it comes from the Kasmin project. Nothing was installed. / Das Paket hat keine Signatur, daher lässt sich nicht prüfen, ob es vom Kasmin-Projekt stammt. Es wurde nichts installiert.');
    }
    if ($signed && ! ks_sodium_available()) {
        throw new RuntimeException('The PHP extension sodium is missing, so the signature of the package cannot be checked. Ask your hoster to switch it on. Nothing was installed. / Die PHP-Erweiterung sodium fehlt, daher lässt sich die Signatur des Pakets nicht prüfen. Bitten Sie Ihren Hoster, sie einzuschalten. Es wurde nichts installiert.');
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
    if ($signed) {
        try {
            ks_minisign_verify($file, is_file((string) $signature) ? (string) file_get_contents((string) $signature) : ks_http_get((string) $signature, 30), $name);
        } catch (Throwable $e) {
            @unlink($file);
            throw new RuntimeException('Signature invalid – '.$e->getMessage().'. The package does not come unchanged from the Kasmin project. Nothing was installed. / Signatur ungültig – das Paket stammt nicht unverändert vom Kasmin-Projekt. Es wurde nichts installiert.');
        }
    }

    return $file;
}

/** Package 10: whether the signatures can be checked (ext-sodium, part of PHP since 7.2, but some hosters switch it off). */
function ks_sodium_available(): bool
{
    return function_exists('sodium_crypto_sign_verify_detached') && function_exists('sodium_crypto_generichash_init');
}

/**
 * Package 10: whether the release $tag may be installed without a signature after the warning (--allow-unsigned, the box in the
 * form): a release older than KASMIN_SIGNED_SINCE – it was published before the releases were signed – and (97B) a
 * development build (dev-<branch>) or a pre-release (v1.3.0-rc.1): only stable releases are signed, the others are for tests.
 * A stable release from KASMIN_SIGNED_SINCE on without a signature is never installed: its signature may have been removed.
 */
function ks_unsigned_allowed(string $tag): bool
{
    if (KASMIN_RELEASE_KEYS === [] || ks_never_signed($tag)) {
        return true;
    }

    return KASMIN_SIGNED_SINCE !== '' && preg_match('/^v(\d+\.\d+\.\d+)$/', $tag, $m) === 1 && version_compare($m[1], KASMIN_SIGNED_SINCE, '<');
}

/** 97B: a development build (dev-<branch>) or a pre-release (vX.Y.Z-suffix) – never signed, only stable releases are. */
function ks_never_signed(string $tag): bool
{
    return preg_match('/^(dev-[0-9A-Za-z._-]+|v\d+\.\d+\.\d+-[0-9A-Za-z.-]+)$/', $tag) === 1;
}

/**
 * A minisign public key (the second line of minisign.pub): key id (as minisign prints it) and the Ed25519 key; null when it is none.
 *
 * @return array{id: string, key: string}|null
 */
function ks_minisign_key(string $encoded): ?array
{
    $raw = base64_decode(trim($encoded), true);
    if ($raw === false || strlen($raw) !== 42 || substr($raw, 0, 2) !== 'Ed') {
        return null;
    }

    return ['id' => strtoupper(bin2hex(strrev(substr($raw, 2, 8)))), 'key' => substr($raw, 10, 32)];
}

/**
 * Package 10: verifies the minisign signature $text of $file (https://jedisct1.github.io/minisign/) with one of $keys (default
 * KASMIN_RELEASE_KEYS) – the same check as App\Support\System\ReleaseSignature in Kasmin. "Ed" signs the file, "ED" its
 * BLAKE2b-512 hash; the global signature covers the signature and the trusted comment, which must name "file:$name" when $name
 * is given. Returns the key id; throws with the reason otherwise.
 *
 * @param  array<string, string>|null  $keys  key id => public key (base64, as in minisign.pub)
 */
function ks_minisign_verify(string $file, string $text, ?string $name = null, ?array $keys = null): string
{
    if (! ks_sodium_available()) {
        throw new RuntimeException('the PHP extension sodium is missing');
    }
    $lines = preg_split('/\r?\n/', trim($text)) ?: [];
    $signature = base64_decode(trim((string) ($lines[1] ?? '')), true);
    $global = base64_decode(trim((string) ($lines[3] ?? '')), true);
    if (count($lines) !== 4 || ! str_starts_with($lines[0], 'untrusted comment:') || ! str_starts_with($lines[2], 'trusted comment: ')
        || $signature === false || strlen($signature) !== 74 || ! in_array(substr($signature, 0, 2), ['Ed', 'ED'], true) || $global === false || strlen($global) !== 64) {
        throw new RuntimeException('the signature file is not a minisign signature');
    }
    $id = strtoupper(bin2hex(strrev(substr($signature, 2, 8))));
    $key = null;
    foreach ($keys ?? KASMIN_RELEASE_KEYS as $keyId => $encoded) {
        $parsed = ks_minisign_key((string) $encoded);
        if ($parsed !== null && $parsed['id'] === strtoupper((string) $keyId) && $parsed['id'] === $id) {
            $key = $parsed['key'];
        }
    }
    if ($key === null) {
        throw new RuntimeException("the package was signed with an unknown key ({$id})");
    }
    if (substr($signature, 0, 2) === 'ED') {
        $handle = @fopen($file, 'rb');
        if ($handle === false) {
            throw new RuntimeException('the package cannot be read');
        }
        $state = sodium_crypto_generichash_init('', SODIUM_CRYPTO_GENERICHASH_BYTES_MAX);
        while (! feof($handle) && ($chunk = fread($handle, 1048576)) !== false) {
            sodium_crypto_generichash_update($state, $chunk);
        }
        fclose($handle);
        $message = sodium_crypto_generichash_final($state, SODIUM_CRYPTO_GENERICHASH_BYTES_MAX);
    } else {
        $message = (string) @file_get_contents($file);
    }
    $comment = substr($lines[2], strlen('trusted comment: '));
    if (! sodium_crypto_sign_verify_detached(substr($signature, 10, 64), $message, $key)) {
        throw new RuntimeException("the signature does not match the package (key {$id})");
    }
    if (! sodium_crypto_sign_verify_detached($global, substr($signature, 10, 64).$comment, $key)) {
        throw new RuntimeException("the trusted comment of the signature was changed (key {$id})");
    }
    if ($name !== null && ! in_array('file:'.$name, preg_split('/\s+/', $comment) ?: [], true)) {
        throw new RuntimeException("the signature belongs to another package (key {$id})");
    }

    return $id;
}

/**
 * The entries of the target folder that may stay (02f): this script and its code file ($keep), what hosters put into a new
 * folder (KASMIN_TOLERATED) and working folders of the script. Anything else: the folder is not empty, nothing is unpacked –
 * Kasmin never lands over another website. Returns the entries that are there.
 *
 * @param  list<string>  $keep
 * @return list<string>
 */
function ks_check_target(string $target, array $keep = []): array
{
    if (! is_dir($target)) {
        return [];
    }
    $entries = array_values(array_diff((array) scandir($target), ['.', '..']));
    $allowed = array_merge(KASMIN_TOLERATED, $keep, [KASMIN_CODE_FILE, KASMIN_CLOUDFLARE_FILE, KASMIN_DB_TESTS_FILE]); // files of this script
    $foreign = array_values(array_filter($entries, static fn ($e): bool => ! in_array($e, $allowed, true) && ! str_starts_with((string) $e, KASMIN_WORK_PREFIX)));
    if ($foreign !== []) {
        $list = implode(', ', array_slice($foreign, 0, 10)).(count($foreign) > 10 ? ', …' : '');
        throw new RuntimeException("The folder is not empty: {$target} contains {$list}. Kasmin is unpacked only into an empty folder (besides the set-up script) – create a new, empty folder for the domain and upload the script there, or delete these files via FTP. / Der Ordner ist nicht leer: {$target} enthält {$list}. Kasmin wird nur in einen leeren Ordner entpackt (außer dem Setup-Skript) – legen Sie einen neuen, leeren Ordner für die Domain an und laden Sie das Skript dorthin hoch, oder löschen Sie diese Dateien per FTP.");
    }

    return array_map('strval', $entries);
}

/**
 * Unpacks the package into $target (02f: also the folder of this script). The ZIP is first unpacked into $staging (a working
 * folder inside $target, so that moving is only renaming), then every entry of its top level is moved into $target – the
 * .htaccess first, so that from the moment the other files arrive nothing outside public/ is delivered. The package contains
 * no file at its top level that the folder may already hold (the script itself is in installer/), except .htaccess: one the
 * hoster put there (e.g. the PHP version) is kept on top of Kasmin's rules (ks_merge_htaccess()).
 *
 * @param  list<string>  $keep  this script and other files that may be in $target (ks_check_target())
 */
function ks_extract(string $zipFile, string $target, ?string $staging = null, array $keep = []): void
{
    $existing = ks_check_target($target, $keep);
    $zip = new ZipArchive;
    if ($zip->open($zipFile) !== true) {
        throw new RuntimeException('The package cannot be opened.');
    }
    $top = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);
        if (str_contains($name, '..') || str_starts_with($name, '/') || str_contains($name, '\\')) {
            throw new RuntimeException('The package contains an unsafe path.');
        }
        $top[explode('/', $name, 2)[0]] = true;
    }
    $collisions = array_values(array_diff(array_intersect(array_keys($top), $existing), ['.htaccess']));
    if ($collisions !== []) {
        throw new RuntimeException('These files are in the folder and in the package: '.implode(', ', $collisions).'. Delete them via FTP and run the setup again. / Diese Dateien liegen im Ordner und im Paket: '.implode(', ', $collisions).'. Löschen Sie sie per FTP und starten Sie die Einrichtung erneut.');
    }
    @mkdir($target, 0755, true);
    $staging ??= $target.'/'.KASMIN_WORK_PREFIX.bin2hex(random_bytes(8)).'/unpack';
    @mkdir($staging, 0755, true);
    $zip->extractTo($staging);
    $zip->close();
    // ZIP files do not contain empty directories; Laravel needs these to exist and be writable.
    foreach (['storage/app/private', 'storage/app/public', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache'] as $dir) {
        @mkdir($staging.'/'.$dir, 0775, true);
    }
    $names = array_values(array_diff((array) scandir($staging), ['.', '..']));
    usort($names, static fn ($a, $b): int => ($b === '.htaccess') <=> ($a === '.htaccess'));
    foreach ($names as $name) {
        $from = $staging.'/'.$name;
        $to = $target.'/'.$name;
        if ($name === '.htaccess' && is_file($to)) {
            $ours = (string) file_get_contents($from);
            $theirs = (string) file_get_contents($to);
            if (file_put_contents($to, str_contains($theirs, 'kasmin-managed') ? $ours : ks_merge_htaccess($theirs, $ours)) === false) {
                throw new RuntimeException("The file {$to} cannot be written.");
            }

            continue;
        }
        if (! @rename($from, $to)) {
            throw new RuntimeException("{$name} cannot be moved into {$target}. Check the permissions of the folder (FTP), delete what was unpacked and run the setup again. / {$name} kann nicht nach {$target} verschoben werden. Prüfen Sie die Rechte des Ordners (FTP), löschen Sie das Entpackte und starten Sie die Einrichtung erneut.");
        }
    }
}

/**
 * A .htaccess the hoster put into the folder (e.g. "AddHandler php83-cgi .php" for the PHP version) and the one of Kasmin
 * (02f) – without the line "kasmin-managed", so that an update of Kasmin never replaces the file and drops the lines of the
 * hoster (WebProtection::replaceRoot()).
 *
 * Review after 0.52: Kasmin's rules first, and the mod_rewrite lines of the old file are switched off (made comments). Rules of
 * an old file before Kasmin's ran first: a common "existing files are delivered as they are" ("RewriteCond %{REQUEST_FILENAME}
 * -f" + "RewriteRule ^ - [L]", e.g. left over from a CMS) delivered .env, the logs and every file outside public/. After Kasmin's
 * rules they would never run (every address ends at Kasmin's last rule), and "RewriteEngine Off" or "RewriteBase" there would
 * switch them off or bend them – so none of them is kept active. Other lines (the PHP version, headers) work as before.
 */
function ks_merge_htaccess(string $hoster, string $kasmin): string
{
    $kasmin = (string) preg_replace('/^.*kasmin-managed.*\n/m', '', $kasmin);
    $hoster = (string) preg_replace('/^(\s*)(Rewrite\w*\b.*)$/mi', '$1# switched off by kasmin-setup.php: $2', rtrim($hoster));

    return rtrim($kasmin)."\n\n# Lines of this folder from before Kasmin was installed (kept by kasmin-setup.php; rewrite rules switched off – Kasmin's\n# rules above pass every request to public/):\n".$hoster."\n";
}

/** Deletes a folder with everything in it (the working folder of the script). */
function ks_remove_tree(string $path): void
{
    if (is_link($path) || is_file($path)) {
        @unlink($path);

        return;
    }
    if (! is_dir($path)) {
        return;
    }
    foreach (array_diff((array) scandir($path), ['.', '..']) as $entry) {
        ks_remove_tree($path.'/'.$entry);
    }
    @rmdir($path);
}

/**
 * The connection to the database of the form (ks_test_database(), ks_database_tables()). Review after 0.52: PDO splits its DSN
 * at ";" and a later key wins – a database name "kasmin;host=203.0.113.66" (or a socket path with ";host=…") checked as local
 * would connect to that host instead, without the access code. Kasmin's own connection (Laravel) builds its DSN the same way,
 * so such a value is refused, never escaped.
 *
 * @param  array<string, string>  $db
 */
function ks_database_connect(array $db, ?string $address = null): PDO
{
    foreach (['host' => $db['host'], 'name' => $db['name']] as $field => $value) {
        if (str_contains($value, ';')) {
            throw new RuntimeException("The database {$field} must not contain a semicolon (;). / Der Datenbank-".($field === 'host' ? 'Server' : 'Name').' darf keinen Strichpunkt (;) enthalten.');
        }
    }
    // 02f: a path is a Unix socket of a database on this server.
    $dsn = str_starts_with($db['host'], '/')
        ? sprintf('mysql:unix_socket=%s;dbname=%s;charset=utf8mb4', $db['host'], $db['name'])
        : sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $address ?? $db['host'], (int) $db['port'], $db['name']);

    return new PDO($dsn, $db['user'], $db['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 10]);
}

/**
 * $address (02f): connect to this address instead of resolving the host name again – the address that ks_database_locality()
 * found local. Otherwise a name whose DNS answer changes between the check and the connection (DNS rebinding) could pass the
 * check with a local address and then lead to a database on the internet.
 *
 * @param  array<string, string>  $db
 */
function ks_test_database(array $db, ?string $address = null): void
{
    $pdo = ks_database_connect($db, $address); // refuses a ";" in host or name (review after 0.52)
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

/** 96A: whether a prefix of the tables can be used ("" is no prefix); the same rule as App\Support\Schema\Tables::validPrefix(). */
function ks_valid_prefix(string $prefix): bool
{
    return $prefix === '' || preg_match('/^[a-z_][a-z0-9_]{0,'.(KASMIN_MAX_PREFIX - 1).'}$/D', $prefix) === 1; // D: no line break before the end
}

/**
 * 83A: the tables that are in the database already (base tables, sorted) – of other applications, or of an earlier
 * installation. Connects like ks_test_database() (ks_database_connect()).
 *
 * @param  array<string, string>  $db
 * @return list<string>
 */
function ks_database_tables(array $db, ?string $address = null): array
{
    $pdo = ks_database_connect($db, $address);
    $rows = $pdo->query("select TABLE_NAME from information_schema.TABLES where TABLE_SCHEMA = database() and TABLE_TYPE = 'BASE TABLE' order by TABLE_NAME");
    $tables = $rows === false ? [] : array_map('strval', $rows->fetchAll(PDO::FETCH_COLUMN));
    sort($tables);

    return $tables;
}

/**
 * 83A: the note before the installation into a database that is not empty – which tables are there, what Kasmin does with
 * them, and that a prefix is recommended. Null for an empty database. Text in the language of the page.
 *
 * @param  list<string>  $tables
 */
function ks_tables_notice(array $tables, string $prefix, string $lang): ?string
{
    if ($tables === []) {
        return null;
    }
    $list = static fn (array $names): string => implode(', ', array_slice($names, 0, 15)).(count($names) > 15 ? ', …' : '');
    $mine = $prefix === '' ? [] : array_values(array_filter($tables, static fn (string $t): bool => str_starts_with($t, $prefix)));
    $others = array_values(array_diff($tables, $mine));
    $en = $lang === 'en';
    $parts = [];
    // Installations of Kasmin: a table of the migrations and system_meta with the same prefix in front.
    $installations = [];
    foreach ($tables as $table) {
        if (str_ends_with($table, 'system_meta') && in_array(substr($table, 0, -11).'migrations', $tables, true)) {
            $installations[] = substr($table, 0, -11);
        }
    }
    if ($prefix === '' && in_array('', $installations, true)) {
        return $en ? 'There is an installation of Kasmin without a prefix in this database already. Kasmin will use it and not install anew. For a second, separate installation choose a prefix (e.g. '.KASMIN_DEFAULT_PREFIX.').'
            : 'In dieser Datenbank gibt es schon eine Installation von Kasmin ohne Präfix. Kasmin verwendet sie weiter und installiert nicht neu. Für eine zweite, getrennte Installation wählen Sie einen Präfix (z. B. '.KASMIN_DEFAULT_PREFIX.').';
    }
    $otherInstallations = array_values(array_filter($installations, static fn (string $p): bool => $p !== $prefix));
    if ($otherInstallations !== []) {
        $names = implode(', ', array_map(static fn (string $p): string => $p === '' ? ($en ? 'no prefix' : 'kein Präfix') : $p, $otherInstallations));
        // Review before 0.66: the way back when it is the installation that is meant (a prefix entered by mistake).
        $parts[] = $en ? 'The database also holds another installation of Kasmin (prefix: '.$names.'). It is not touched. If you want to use that installation, enter its prefix instead (empty for none).'
            : 'Die Datenbank enthält auch eine andere Installation von Kasmin (Präfix: '.$names.'). Sie bleibt unberührt. Wenn Sie diese Installation verwenden wollen, tragen Sie stattdessen ihren Präfix ein (leer für keinen).';
    }
    if ($others !== []) {
        $parts[] = $prefix === ''
            ? ($en ? 'The database already contains '.count($others).' tables of other applications: '.$list($others).'. Kasmin treats it like an empty database, but without a prefix its tables get plain names (people, settings …) – a table of the same name stops the installation, and the two applications are hard to tell apart. Recommended: the prefix '.KASMIN_DEFAULT_PREFIX.' (field "Prefix of the tables").'
                : 'Die Datenbank enthält schon '.count($others).' Tabellen anderer Anwendungen: '.$list($others).'. Kasmin behandelt sie wie eine leere Datenbank, aber ohne Präfix bekommen seine Tabellen einfache Namen (people, settings …) – eine gleichnamige Tabelle bricht die Installation ab, und die beiden Anwendungen lassen sich schwer auseinanderhalten. Empfohlen: der Präfix '.KASMIN_DEFAULT_PREFIX.' (Feld „Präfix der Tabellen“).')
            : ($en ? 'The database already contains '.count($others).' tables of other applications: '.$list($others).'. Kasmin creates its own tables with the prefix '.$prefix.' and leaves these alone – also when it makes or restores a backup.'
                : 'Die Datenbank enthält schon '.count($others).' Tabellen anderer Anwendungen: '.$list($others).'. Kasmin legt seine Tabellen mit dem Präfix '.$prefix.' an und lässt diese unverändert – auch beim Sichern und Wiederherstellen.');
    }
    if ($mine !== []) {
        $parts[] = in_array($prefix.'migrations', $mine, true)
            ? ($en ? 'There is an installation of Kasmin with the prefix '.$prefix.' in this database already ('.count($mine).' tables). Kasmin will use it and not install anew. For a second, separate installation choose another prefix.'
                : 'In dieser Datenbank gibt es schon eine Installation von Kasmin mit dem Präfix '.$prefix.' ('.count($mine).' Tabellen). Kasmin verwendet sie weiter und installiert nicht neu. Für eine zweite, getrennte Installation wählen Sie einen anderen Präfix.')
            : ($en ? 'There are already '.count($mine).' tables with the prefix '.$prefix.': '.$list($mine).' – perhaps of an installation that stopped half way. A table that Kasmin needs stops the installation: choose another prefix or delete these tables in the database administration of your hoster.'
                : 'Es gibt schon '.count($mine).' Tabellen mit dem Präfix '.$prefix.': '.$list($mine).' – vielleicht von einer abgebrochenen Installation. Eine Tabelle, die Kasmin braucht, bricht die Installation ab: Wählen Sie einen anderen Präfix oder löschen Sie diese Tabellen in der Datenbank-Verwaltung Ihres Hostings.');
    }

    return implode("\n\n", $parts);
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
        // 02b: the mail server is stored in the database by /install, where every character works.
        'KASMIN_MAIL_PASSWORD', 'KASMIN_MAIL_USERNAME', 'KASMIN_MAIL_FROM_NAME' => "\nWhat to do: leave the mail server empty here and enter it in the next step (/install) – there every character works."
            ."\nWas tun: Lassen Sie den Mailserver hier leer und tragen Sie ihn im nächsten Schritt (/install) ein – dort ist jedes Zeichen möglich.",
        default => '',
    };
}

/**
 * Writes the configuration, with a one-time token for the web installer /install (0.46.2): only who ran this script
 * knows it. Returns the token. With $mail (ks_mail_settings()) also the mail server for /install (02b).
 *
 * @param  array<string, string>  $db
 * @param  array<string, string>|null  $mail
 */
function ks_write_env(string $target, array $db, string $appUrl, ?array $mail = null): string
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
        // 02f: a Unix socket (a path) goes to DB_SOCKET, which Laravel uses instead of the host.
        'DB_HOST' => str_starts_with($db['host'], '/') ? 'localhost' : $db['host'],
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
    if (str_starts_with($db['host'], '/')) {
        $values['DB_SOCKET'] = $db['host'];
    }
    // 96A: the prefix of the tables – also an empty one: then /install shows "no prefix" and does not propose kasmin_.
    if (array_key_exists('prefix', $db)) {
        if (! ks_valid_prefix($db['prefix'])) {
            throw new RuntimeException('The prefix of the tables may only contain a–z, 0–9 and "_" (at most '.KASMIN_MAX_PREFIX.' characters, not starting with a digit). / Der Präfix der Tabellen darf nur a–z, 0–9 und „_“ enthalten (höchstens '.KASMIN_MAX_PREFIX.' Zeichen, nicht mit einer Ziffer am Anfang).');
        }
        $values['DB_PREFIX'] = $db['prefix'];
    }
    $entered = array_intersect_key($values, array_flip(KASMIN_ENTERED_ENV)); // what was entered, not "false" of APP_DEBUG
    foreach ($mail === null ? [] : ks_mail_env($mail) as $key => $value) {
        $values[$key] = $entered[$key] = $value;
    }
    ks_check_env_values($entered);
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
 * Returns the one-time token of the web installer. With $mail the mail server is tested first (a login and a test mail to the
 * first administrator, unless $testMail is false) and written to .env for /install (02b). $keep: files that may be in $target
 * (02f: the script itself, when it unpacks Kasmin into its own folder). Download and unpacking happen in a working folder in
 * $target that is removed at the end, also after an error – nothing is left in the temporary folder of the server.
 *
 * @param  array<string, string>  $db
 * @param  array<string, string>|null  $mail
 * @param  list<string>  $keep
 * @param  ?string  $address  the database server is tested at this address (ks_test_database())
 * @param  ?string  $signature  package 10: the .minisig of the package (ks_download_and_verify()); $name the file name it must name
 */
function ks_install(string $source, ?string $sha, string $target, array $db, string $appUrl, ?array $mail = null, bool $testMail = true, array $keep = [], ?string $address = null,
    ?string $signature = null, ?string $name = null, bool $allowUnsigned = false): string
{
    // Before the database is asked or anything downloaded (ks_write_env() checks all values again).
    ks_check_env_values(array_combine(KASMIN_ENTERED_ENV, [$appUrl, $db['driver'], $db['host'], $db['port'], $db['name'], $db['user'], $db['password']]) + ($mail === null ? [] : ks_mail_env($mail)));
    if (! ks_valid_prefix($db['prefix'] ?? '')) {
        throw new RuntimeException('The prefix of the tables may only contain a–z, 0–9 and "_" (at most '.KASMIN_MAX_PREFIX.' characters, not starting with a digit). / Der Präfix der Tabellen darf nur a–z, 0–9 und „_“ enthalten (höchstens '.KASMIN_MAX_PREFIX.' Zeichen, nicht mit einer Ziffer am Anfang).');
    }
    ks_check_target($target, $keep);
    @mkdir($target, 0755, true);
    // Working folders of an earlier call that was stopped (e.g. by the time limit of PHP) are removed.
    foreach ((array) glob($target.'/'.KASMIN_WORK_PREFIX.'*', GLOB_ONLYDIR) as $old) {
        if (is_string($old) && (int) @filemtime($old) < time() - 600) {
            ks_remove_tree($old);
        }
    }
    $work = $target.'/'.KASMIN_WORK_PREFIX.bin2hex(random_bytes(8));
    if (! @mkdir($work, 0700)) {
        throw new RuntimeException("The folder {$target} cannot be written. / Der Ordner {$target} ist nicht beschreibbar.");
    }
    try {
        ks_test_database($db, $address);
        if ($mail !== null && $testMail) {
            ks_smtp_test($mail);
        }
        $zip = ks_download_and_verify($source, $sha, $work, $signature, $name, $allowUnsigned);
        ks_extract($zip, $target, $work.'/unpack', $keep);

        return ks_write_env($target, $db, $appUrl, $mail);
    } finally {
        ks_remove_tree($work);
    }
}

/**
 * The mail server from the form or the command line (02b); null when no server is given – /install asks for it then.
 * Encrypted only: "ssl" is TLS from the start (port 465), "tls" STARTTLS (port 587). Messages in English and German.
 *
 * @param  array<string, mixed>  $in  host, port, encryption, username, password, from_address, from_name, admin_email
 * @return array<string, string>|null
 */
function ks_mail_settings(array $in): ?array
{
    $v = static fn (string $key): string => trim((string) ($in[$key] ?? ''));
    if ($v('host') === '') {
        return null;
    }
    $encryption = $v('encryption') === '' ? 'ssl' : $v('encryption');
    if (! in_array($encryption, ['ssl', 'tls'], true)) {
        throw new RuntimeException('Encryption of the mail server: ssl (TLS, port 465) or tls (STARTTLS, port 587) – Kasmin never sends unencrypted. / Verschlüsselung des Mailservers: ssl (TLS, Port 465) oder tls (STARTTLS, Port 587) – Kasmin sendet nie unverschlüsselt.');
    }
    if (preg_match('/^(?:[A-Za-z0-9.-]+|\[[0-9A-Fa-f:.]+\])$/', $v('host')) !== 1) {
        throw new RuntimeException('The mail server is a host name such as smtp.example.org (without https:// and without a port). / Der Mailserver ist ein Hostname wie smtp.example.org (ohne https:// und ohne Port).');
    }
    $port = $v('port') === '' ? ($encryption === 'ssl' ? '465' : '587') : $v('port');
    if (! ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
        throw new RuntimeException('The port of the mail server is a number (usually 465 or 587). / Der Port des Mailservers ist eine Zahl (meist 465 oder 587).');
    }
    foreach (['from_address' => 'sender address / Absenderadresse', 'admin_email' => 'address of the first administrator / Adresse der ersten Person mit Administrationsrechten'] as $key => $label) {
        if (filter_var($v($key), FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException("Mail server: the {$label} is missing or not an e-mail address.");
        }
    }

    return ['host' => $v('host'), 'port' => $port, 'encryption' => $encryption, 'username' => $v('username'), 'password' => (string) ($in['password'] ?? ''),
        'from_address' => strtolower($v('from_address')), 'from_name' => $v('from_name'), 'admin_email' => strtolower($v('admin_email'))];
}

/**
 * The lines of .env for the mail server; empty values are left out.
 *
 * @param  array<string, string>  $mail
 * @return array<string, string>
 */
function ks_mail_env(array $mail): array
{
    $lines = [];
    foreach (KASMIN_MAIL_ENV as $key => $name) {
        if (($mail[$key] ?? '') !== '') {
            $lines[$name] = $mail[$key];
        }
    }

    return $lines;
}

/**
 * Tests the mail server (02b): connects (TLS from the start, or STARTTLS without an unencrypted fallback; the certificate is
 * checked), logs in (PLAIN or LOGIN) and sends a test mail to the first administrator – the way the mail with the login link
 * will take. A small client of its own: the script runs before Kasmin and its libraries are unpacked. The message of a failure
 * names the step and the answer of the server, never the password.
 *
 * @param  array<string, string>  $mail  ks_mail_settings()
 * @param  (callable(string, int, bool): resource)|null  $connect  for the tests: opens the connection (true: TLS from the start)
 */
function ks_smtp_test(array $mail, ?callable $connect = null): void
{
    $connect ??= static function (string $host, int $port, bool $tls) {
        $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => trim($host, '[]')]]);
        $errno = 0;
        $errstr = '';
        $stream = @stream_socket_client(($tls ? 'ssl://' : 'tcp://').$host.':'.$port, $errno, $errstr, KASMIN_SMTP_TIMEOUT, STREAM_CLIENT_CONNECT, $context);
        if ($stream === false) {
            throw new RuntimeException(trim("{$errstr} ({$errno})"));
        }

        return $stream;
    };
    $step = 'login';
    $stream = null;
    try {
        $stream = $connect($mail['host'], (int) $mail['port'], $mail['encryption'] === 'ssl');
        stream_set_timeout($stream, KASMIN_SMTP_TIMEOUT);
        // One command and its answer (several lines "250-…" end with "250 …").
        $command = static function (?string $line, array $codes) use ($stream): string {
            if ($line !== null && @fwrite($stream, $line."\r\n") === false) {
                throw new RuntimeException('the connection was closed');
            }
            $answer = '';
            while (($row = fgets($stream, 1024)) !== false) {
                $answer .= $row;
                if (strlen($row) < 4 || $row[3] !== '-') {
                    break;
                }
            }
            if ($answer === '') {
                throw new RuntimeException(stream_get_meta_data($stream)['timed_out'] ? 'no answer within '.KASMIN_SMTP_TIMEOUT.' seconds' : 'the connection was closed');
            }
            if (! in_array((int) substr($answer, 0, 3), $codes, true)) {
                throw new RuntimeException(trim((string) preg_replace('/\s+/', ' ', $answer)));
            }

            return $answer;
        };
        $name = preg_match('/^[A-Za-z0-9.-]+$/', (string) gethostname()) === 1 ? (string) gethostname() : 'localhost';
        $command(null, [220]);
        $features = $command('EHLO '.$name, [250]);
        if ($mail['encryption'] === 'tls') {
            if (stripos($features, 'STARTTLS') === false) {
                throw new RuntimeException('the server offers no STARTTLS – try TLS on port 465');
            }
            $command('STARTTLS', [220]);
            if (@stream_socket_enable_crypto($stream, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
                throw new RuntimeException('the encryption (STARTTLS) failed – is the certificate valid for '.$mail['host'].'?');
            }
            $features = $command('EHLO '.$name, [250]);
        }
        if ($mail['username'] !== '') {
            if (preg_match('/^250[ -]AUTH[ =].*\bPLAIN\b/mi', $features) === 1) {
                $command('AUTH PLAIN '.base64_encode("\0".$mail['username']."\0".$mail['password']), [235]);
            } elseif (preg_match('/^250[ -]AUTH[ =].*\bLOGIN\b/mi', $features) === 1) {
                $command('AUTH LOGIN', [334]);
                $command(base64_encode($mail['username']), [334]);
                $command(base64_encode($mail['password']), [235]);
            } else {
                throw new RuntimeException('the server offers no login (AUTH PLAIN or LOGIN)');
            }
        }
        $step = 'send';
        $command('MAIL FROM:<'.$mail['from_address'].'>', [250]);
        $command('RCPT TO:<'.$mail['admin_email'].'>', [250, 251]);
        $command('DATA', [354]);
        $from = $mail['from_name'] !== '' ? '=?UTF-8?B?'.base64_encode($mail['from_name']).'?= <'.$mail['from_address'].'>' : $mail['from_address'];
        $body = "This is the test mail of kasmin-setup.php: the mail server {$mail['host']} works. The mail with your login link takes the same way.\r\n"
            ."Das ist die Testmail von kasmin-setup.php: Der Mailserver {$mail['host']} funktioniert. Die Mail mit Ihrem Anmeldelink nimmt denselben Weg.\r\n";
        $message = 'Date: '.date('r')."\r\nFrom: {$from}\r\nTo: <{$mail['admin_email']}>\r\nSubject: Kasmin: test mail / Testmail\r\n"
            .'Message-ID: <'.bin2hex(random_bytes(12)).'@'.substr((string) strrchr($mail['from_address'], '@'), 1).">\r\n"
            ."MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n".$body;
        $command((string) preg_replace('/^\./m', '..', $message).'.', [250]);
        @fwrite($stream, "QUIT\r\n");
    } catch (Throwable $e) {
        $error = str_replace([$mail['password'], base64_encode($mail['password'])], '***', $e->getMessage());
        throw new RuntimeException($step === 'login'
            ? "The mail server did not accept the connection or the login: {$error} – check server, port, encryption, user and password, or tick \"Continue without the test\". / Der Mailserver hat die Verbindung oder die Anmeldung nicht angenommen – prüfen Sie Server, Port, Verschlüsselung, Benutzer und Passwort oder kreuzen Sie „Ohne Prüfung weiter“ an."
            : "The login at the mail server worked, but it refused the test mail to {$mail['admin_email']}: {$error} – check the sender address (many servers send only from the address of the mailbox). / Die Anmeldung am Mailserver hat geklappt, aber er hat die Testmail an {$mail['admin_email']} abgelehnt – prüfen Sie die Absenderadresse (viele Server senden nur mit der Adresse des Postfachs).");
    } finally {
        if (is_resource($stream)) {
            fclose($stream);
        }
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
        .'A wrong code is answered after a delay ('.KASMIN_CODE_DELAY.' seconds, longer for more wrong codes from the same address); delete this file for a new code.'."\n"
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
            $waiting = static fn (array $entry): bool => $now < $entry[1] + ks_code_delay($entry[0]);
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
 * 86B: counts a test of the database without the access code for the address $client and says whether it may run. Without the
 * code the page tests the database a visitor names (only a local one, 02f) – a stranger could otherwise try passwords of the
 * local database server through it as fast as the server answers. At most KASMIN_DB_TESTS tests within KASMIN_DB_TESTS_WINDOW
 * seconds per address (sliding: the oldest test of the window has to be KASMIN_DB_TESTS_WINDOW seconds old before the next one),
 * an IPv6 address counted by its /64 network (ks_rate_limit_client()), and at most KASMIN_DB_TESTS_TOTAL from all addresses together.
 * The tests are kept in KASMIN_DB_TESTS_FILE next to the script – a PHP file that shows nothing in the browser, with a short
 * hash of the address (salted with the access code, so no IP address in plain text) and the times; under a lock, so parallel
 * requests all count. With the access code there is no limit (whoever has it may install anyway).
 *
 * Returns null when the test may run (it is counted), or the time (Unix seconds) from which the next one may run.
 */
function ks_database_test_allowed(string $dir, string $client, string $salt, ?int $now = null): ?int
{
    $file = $dir.'/'.KASMIN_DB_TESTS_FILE;
    $handle = fopen($file, 'c+');
    if ($handle === false || ! flock($handle, LOCK_EX)) {
        throw new RuntimeException('The file '.KASMIN_DB_TESTS_FILE.' cannot be written next to the script.');
    }
    $now ??= time();
    try {
        preg_match_all('/^Test: ([0-9a-f]{16}) ([\d,]+)$/m', (string) stream_get_contents($handle), $lines, PREG_SET_ORDER);
        $tests = [];
        foreach ($lines as $line) {
            $times = array_values(array_filter(array_map('intval', explode(',', $line[2])), static fn (int $t): bool => $t > $now - KASMIN_DB_TESTS_WINDOW && $t <= $now));
            if ($times !== []) {
                $tests[$line[1]] = $times;
            }
        }
        $key = substr(hash('sha256', $salt.'|db|'.ks_rate_limit_client($client)), 0, 16);
        $mine = $tests[$key] ?? [];
        // Review before 0.65: the limit of the address and the one of all addresses together – the later end counts.
        $until = null;
        foreach ([[$mine, KASMIN_DB_TESTS], [$tests === [] ? [] : array_merge(...array_values($tests)), KASMIN_DB_TESTS_TOTAL]] as [$times, $limit]) {
            if (count($times) >= $limit) {
                sort($times);
                $until = max($until ?? 0, $times[count($times) - $limit] + KASMIN_DB_TESTS_WINDOW);
            }
        }
        if ($until !== null) {
            return $until;
        }
        $mine[] = $now;
        $tests[$key] = $mine;
        $tests = array_slice($tests, -500, null, true); // many addresses: the file stays small
        $content = "<?php exit; /* Kasmin set-up – tests of the database without the access code (at most ".KASMIN_DB_TESTS.' in '.(KASMIN_DB_TESTS_WINDOW / 60)." minutes per address).\n";
        foreach ($tests as $client => $times) {
            $content .= "Test: {$client} ".implode(',', $times)."\n";
        }
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, $content."*/\n");
        fflush($handle);

        return null;
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

/**
 * Review before 0.65: the part of an address that one visitor has – an IPv4 address, of an IPv6 address its network (/64: the
 * part a provider gives one connection; whoever has one can use 2^64 addresses). An IPv4 address written as IPv6
 * (::ffff:192.0.2.1) is the IPv4 address. Anything else stays as it is.
 */
function ks_rate_limit_client(string $client): string
{
    $binary = @inet_pton(trim($client, '[] '));
    if (! is_string($binary) || strlen($binary) !== 16) {
        return $binary === false ? $client : (string) inet_ntop($binary);
    }
    if (str_starts_with($binary, str_repeat("\0", 10)."\xff\xff")) {
        return (string) inet_ntop(substr($binary, 12));
    }

    return inet_ntop(substr($binary, 0, 8).str_repeat("\0", 8)).'/64';
}

/** 86B: the message when the tests of the database are used up – when the next one may run, in the time of the server. */
function ks_database_tests_message(int $until, string $lang, ?int $now = null): string
{
    $minutes = max(1, (int) ceil(($until - ($now ?? time())) / 60));
    $time = date('H:i', $until);

    return $lang === 'en'
        ? 'Too many tests of the database: at most '.KASMIN_DB_TESTS.' within '.(KASMIN_DB_TESTS_WINDOW / 60).' minutes without the access code ('.KASMIN_DB_TESTS_TOTAL." from all addresses together). Please check the data and try again from {$time} (in {$minutes} min.) – or enter the access code (file ".KASMIN_CODE_FILE.' next to this script, via FTP); with it there is no limit.'
        : 'Zu viele Tests der Datenbank: höchstens '.KASMIN_DB_TESTS.' innerhalb von '.(KASMIN_DB_TESTS_WINDOW / 60).' Minuten ohne Zugangscode ('.KASMIN_DB_TESTS_TOTAL." von allen Adressen zusammen). Bitte prüfen Sie die Daten und versuchen Sie es ab {$time} Uhr wieder (in {$minutes} Min.) – oder geben Sie den Zugangscode ein (Datei ".KASMIN_CODE_FILE.' neben diesem Skript, per FTP); damit gibt es keine Grenze.';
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
 * 02f: also in the first 60 minutes after the upload ($window), when the page installs without the code with a local database –
 * 5B: only once that database answered (ks_database_checked()); the page passes $window = false before.
 * Returns the list or null with the message why it is missing.
 *
 * @param  array<string, mixed>  $session
 * @param  (callable(string): string)|null  $get  for tests
 * @return array{0: list<array<string, mixed>>|null, 1: ?string}
 */
function ks_web_releases(array &$session, string $lang, string $code, ?callable $get = null, ?int $now = null, bool $window = false): array
{
    if (! $window && ! ks_unlocked($session, $code, $now)) {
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

/**
 * 5B: whether the database was checked in this session (ks_mark_database_checked()) – within the 60 minutes after the upload
 * the page asks GitHub for the releases only then, so that nobody without valid database data uses up the requests of the
 * shared IP address of the server.
 *
 * @param  array<string, mixed>  $session
 */
function ks_database_checked(array $session, ?int $now = null): bool
{
    $until = $session['kasmin_db_checked'] ?? null;

    return is_int($until) && $until > ($now ?? time());
}

/**
 * 5B: the database answered (ks_test_database()); valid for the rest of the 60 minutes after the upload ($window seconds).
 *
 * @param  array<string, mixed>  $session
 */
function ks_mark_database_checked(array &$session, int $window, ?int $now = null): void
{
    $session['kasmin_db_checked'] = ($now ?? time()) + max(0, $window);
}

/**
 * The release to install: the one with the tag $tag, or the newest one with a package when $tag is empty (5B: the form in the
 * 60 minutes after the upload offers "the newest version" until the database has been checked and the list is known).
 *
 * @param  list<array{tag: string, name: string, date: string, url: string, zip: ?string, sha: ?string, sig: ?string}>  $list
 * @return array{tag: string, name: string, date: string, url: string, zip: string, sha: ?string, sig: ?string}|null
 */
function ks_pick_release(array $list, string $tag): ?array
{
    foreach ($list as $release) {
        if ($tag !== '' && $release['tag'] !== $tag) {
            continue;
        }
        $zip = $release['zip'];
        if ($zip !== null) {
            return ['zip' => $zip] + $release;
        }
        if ($tag !== '') {
            return null;
        }
    }

    return null;
}

/**
 * Seconds left of the time after the upload in which a local database needs no access code (02f): KASMIN_UPLOAD_WINDOW after
 * the modification time of $file (this script – an upload via FTP sets it, a new upload sets it again); 0 when the time is over,
 * unknown, or more than KASMIN_UPLOAD_CLOCK_SKEW in the future (then it is not the time of the upload).
 */
function ks_upload_window(string $file, ?int $now = null): int
{
    clearstatcache(true, $file);
    $mtime = @filemtime($file);
    $now ??= time();
    if ($mtime === false || $mtime > $now + KASMIN_UPLOAD_CLOCK_SKEW) {
        return 0;
    }

    return max(0, min(KASMIN_UPLOAD_WINDOW, $mtime + KASMIN_UPLOAD_WINDOW - $now));
}

/**
 * The kind of an IP address (02f): "loopback" (127.0.0.0/8, ::1), "private" (10/8, 172.16/12, 192.168/16, fc00::/7),
 * "link-local" (fe80::/10) or "public" (everything else); null when it is no IP address. An IPv4 address written as IPv6
 * (::ffff:10.0.0.1) counts as the IPv4 address.
 */
function ks_address_class(string $address): ?string
{
    $binary = @inet_pton(trim($address, '[] '));
    if ($binary === false) {
        return null;
    }
    if (strlen($binary) === 16 && str_starts_with($binary, str_repeat("\0", 10)."\xff\xff")) {
        $binary = substr($binary, 12);
    }
    $in = static fn (string $network, int $bits): bool => ks_binary_in_range($binary, (string) inet_pton($network), $bits);
    foreach ([['127.0.0.0', 8, 'loopback'], ['::1', 128, 'loopback'], ['10.0.0.0', 8, 'private'], ['172.16.0.0', 12, 'private'], ['192.168.0.0', 16, 'private'], ['fc00::', 7, 'private'], ['fe80::', 10, 'link-local']] as [$network, $bits, $class]) {
        if ($in($network, $bits)) {
            return $class;
        }
    }

    return 'public';
}

/** Whether an address (inet_pton) lies in the range of $network (inet_pton) with $bits bits of prefix; IPv4 and IPv6 never match. */
function ks_binary_in_range(string $binary, string $network, int $bits): bool
{
    if (strlen($network) !== strlen($binary) || $bits < 0 || $bits > strlen($binary) * 8) {
        return false;
    }
    $bytes = intdiv($bits, 8);
    $rest = $bits % 8;
    if (substr($binary, 0, $bytes) !== substr($network, 0, $bytes)) {
        return false;
    }

    return $rest === 0 || ((ord($binary[$bytes]) ^ ord($network[$bytes])) & (0xFF << (8 - $rest)) & 0xFF) === 0;
}

/** Whether an IP address lies in a range "address/bits" (02g). */
function ks_in_range(string $address, string $range): bool
{
    [$network, $bits] = array_pad(explode('/', $range, 2), 2, null);
    $binary = @inet_pton(trim($address, '[] '));
    $net = @inet_pton((string) $network);
    if ($binary === false || $net === false || $bits === null || ! ctype_digit($bits)) {
        return false;
    }

    return ks_binary_in_range($binary, $net, (int) $bits);
}

/**
 * The ranges of an answer of Cloudflare's API (02g, the same rules as Kasmin's CloudflareIps): only ranges, none wider than /8
 * (IPv4) or /16 (IPv6), at least one IPv4 range, at most 200; anything else refuses the whole answer (empty list).
 *
 * @return list<string>
 */
function ks_cloudflare_validate(mixed $answer): array
{
    $result = is_array($answer) && ($answer['success'] ?? false) === true && is_array($answer['result'] ?? null) ? $answer['result'] : [];
    $lists = [[$result['ipv4_cidrs'] ?? null, FILTER_FLAG_IPV4, 8, 32], [$result['ipv6_cidrs'] ?? [], FILTER_FLAG_IPV6, 16, 128]];
    if (! is_array($lists[0][0]) || $lists[0][0] === [] || ! is_array($lists[1][0])) {
        return [];
    }
    $ranges = [];
    foreach ($lists as [$list, $family, $min, $max]) {
        foreach ($list as $range) {
            $parts = is_string($range) ? explode('/', $range, 2) : [];
            if (count($parts) !== 2 || filter_var($parts[0], FILTER_VALIDATE_IP, $family) === false || ! ctype_digit($parts[1])
                || (int) $parts[1] < $min || (int) $parts[1] > $max) {
                return [];
            }
            $ranges[] = strtolower((string) $range);
        }
    }

    return count($ranges) > 200 ? [] : array_values(array_unique($ranges));
}

/**
 * The address ranges of Cloudflare (02g): from the file next to the script while it is younger than a day, else asked from
 * Cloudflare (at most every KASMIN_CLOUDFLARE_RETRY seconds); a failure keeps the ranges of the file. The file is a PHP file
 * that shows nothing over HTTP, like the one of the access code, and is deleted at the end (ks_cleanup()).
 *
 * @param  (callable(string): string)|null  $get  for tests
 * @return list<string>
 */
function ks_cloudflare_ranges(string $dir, ?callable $get = null, ?int $now = null): array
{
    $now ??= time();
    $file = $dir.'/'.KASMIN_CLOUDFLARE_FILE;
    $content = is_file($file) ? (string) @file_get_contents($file) : '';
    preg_match('/^Fetched: (\d+)$/m', $content, $fetched);
    preg_match('/^Tried: (\d+)$/m', $content, $tried);
    preg_match_all('/^Range: (\S+)$/m', $content, $stored);
    $ranges = $stored[1];
    if ((int) ($fetched[1] ?? 0) > $now - KASMIN_CLOUDFLARE_TTL || (int) ($tried[1] ?? 0) > $now - KASMIN_CLOUDFLARE_RETRY) {
        return $ranges;
    }
    try {
        $fresh = ks_cloudflare_validate(json_decode(($get ?? static fn (string $url): string => ks_http_get($url, KASMIN_CLOUDFLARE_TIMEOUT))(KASMIN_CLOUDFLARE_URL), true));
    } catch (Throwable) {
        $fresh = [];
    }
    $at = $fresh !== [] ? $now : (int) ($fetched[1] ?? 0);
    $ranges = $fresh !== [] ? $fresh : $ranges;
    $lines = implode('', array_map(static fn (string $range): string => "Range: {$range}\n", $ranges));
    @file_put_contents($file, "<?php exit; /* Kasmin set-up – address ranges of Cloudflare (deleted at the end).\nFetched: {$at}\nTried: {$now}\n{$lines}*/\n", LOCK_EX);

    return $ranges;
}

/**
 * The address a wrong access code is counted for (02g): the address of the connection – or, for a request from an address range
 * of Cloudflare, the address of the visitor in CF-Connecting-IP. The header of anybody else is ignored, and without a list of
 * Cloudflare (it cannot be fetched) the address of the connection counts: then all visitors behind one server of Cloudflare
 * share their delay, which only makes the script slower for them, never easier to guess (60 bits).
 *
 * @param  array<string, mixed>  $server  $_SERVER
 * @param  (callable(string): string)|null  $get  for tests
 */
function ks_client_address(array $server, string $dir, ?callable $get = null, ?int $now = null): string
{
    $remote = (string) ($server['REMOTE_ADDR'] ?? '');
    $visitor = trim((string) ($server['HTTP_CF_CONNECTING_IP'] ?? ''));
    if ($visitor === '' || filter_var($visitor, FILTER_VALIDATE_IP) === false || filter_var($remote, FILTER_VALIDATE_IP) === false) {
        return $remote;
    }
    foreach (ks_cloudflare_ranges($dir, $get, $now) as $range) {
        if (ks_in_range($remote, $range)) {
            return $visitor;
        }
    }

    return $remote;
}

/** An IP address in one spelling (IPv6 shortened, lower case), so that two spellings of one address compare equal. */
function ks_normal_address(string $address): string
{
    $binary = @inet_pton(trim($address, '[] '));

    return $binary === false ? $address : (string) inet_ntop($binary);
}

/**
 * Every IPv4 and IPv6 address of a host name (02f): gethostbynamel() (also the file /etc/hosts) and the A and AAAA records of
 * the DNS. An empty list: the name cannot be resolved.
 *
 * @return list<string>
 */
function ks_resolve(string $host): array
{
    $host = trim($host, '[] ');
    if ($host === '') {
        return [];
    }
    if (ks_address_class($host) !== null) {
        return [ks_normal_address($host)];
    }
    $addresses = [];
    foreach ((array) @gethostbynamel($host) as $address) {
        $addresses[] = (string) $address;
    }
    if (function_exists('dns_get_record')) {
        foreach ((array) @dns_get_record($host, DNS_A | DNS_AAAA) as $record) {
            $address = is_array($record) ? ($record['ip'] ?? $record['ipv6'] ?? null) : null;
            if (is_string($address)) {
                $addresses[] = $address;
            }
        }
    }

    return array_values(array_unique(array_map('ks_normal_address', array_filter($addresses, static fn ($a): bool => ks_address_class($a) !== null))));
}

/**
 * The addresses of this web server (02f): SERVER_ADDR (LOCAL_ADDR on IIS) and the addresses of the name of the computer
 * (gethostname()). Never those of the host name of the site (HTTP_HOST, review before 0.52): whoever calls the page chooses
 * the Host header, and whoever owns a domain chooses its addresses – a name of the caller that leads both to this server and
 * to a database of their own would have made that database "own" on a server that answers for any host name (a VPS, a
 * default virtual host).
 *
 * @param  array<string, mixed>  $server  $_SERVER
 * @param  (callable(string): list<string>)|null  $resolve  ks_resolve(); for tests
 * @return list<string>
 */
function ks_own_addresses(array $server, ?callable $resolve = null, ?string $hostname = null): array
{
    $resolve ??= 'ks_resolve';
    $own = [];
    foreach (['SERVER_ADDR', 'LOCAL_ADDR'] as $key) {
        if (is_string($server[$key] ?? null) && ks_address_class($server[$key]) !== null) {
            $own[] = ks_normal_address($server[$key]);
        }
    }
    $hostname ??= (string) gethostname();
    if ($hostname !== '') {
        $own = array_merge($own, $resolve($hostname));
    }

    return array_values(array_unique($own));
}

/**
 * Whether the database host is local (02f), so that the script may install without the access code in the first hour after
 * the upload: "localhost", a Unix socket (a path), or an address – given, or every one a host name resolves to – that is
 * loopback, private, link-local or an address of this web server ($own, ks_own_addresses()). A name that resolves to no
 * address, or to any public address that is not this server, is not local.
 *
 * kind: socket, localhost, address or name; addresses: address => loopback, private, link-local, own or public.
 *
 * @param  list<string>  $own
 * @param  (callable(string): list<string>)|null  $resolve  ks_resolve(); for tests
 * @return array{local: bool, host: string, kind: string, addresses: array<string, string>, own: list<string>}
 */
function ks_database_locality(string $host, array $own, ?callable $resolve = null): array
{
    $host = trim($host);
    $result = ['local' => false, 'host' => $host, 'kind' => 'name', 'addresses' => [], 'own' => $own];
    if (str_starts_with($host, '/')) {
        return ['local' => true, 'kind' => 'socket'] + $result;
    }
    if (strtolower($host) === 'localhost') {
        return ['local' => true, 'kind' => 'localhost'] + $result;
    }
    $isAddress = ks_address_class($host) !== null;
    $addresses = $isAddress ? [ks_normal_address($host)] : ($host === '' ? [] : ($resolve ?? 'ks_resolve')($host));
    foreach ($addresses as $address) {
        $address = ks_normal_address($address);
        $class = (string) ks_address_class($address);
        $result['addresses'][$address] = $class === 'public' && in_array($address, $own, true) ? 'own' : $class;
    }
    $result['kind'] = $isAddress ? 'address' : 'name';
    $result['local'] = $result['addresses'] !== [] && ! in_array('public', $result['addresses'], true);

    return $result;
}

/**
 * Why the database needs the access code (02f), in plain words for the page: which host, which addresses, why that is a risk,
 * what counts as local and where the code is. Paragraphs are separated by an empty line.
 *
 * @param  array{local: bool, host: string, kind: string, addresses: array<string, string>, own: list<string>}  $check  ks_database_locality()
 */
function ks_locality_message(array $check, string $lang): string
{
    $en = $lang === 'en';
    $labels = $en
        ? ['loopback' => 'this computer', 'private' => 'internal network', 'link-local' => 'internal network, link-local', 'own' => 'an address of this web server', 'public' => 'a public address on the internet, not this web server']
        : ['loopback' => 'dieser Rechner', 'private' => 'internes Netz', 'link-local' => 'internes Netz, link-local', 'own' => 'eine Adresse dieses Webservers', 'public' => 'eine öffentliche Adresse im Internet, nicht dieser Webserver'];
    $list = implode(', ', array_map(static fn (string $a, string $c): string => "{$a} ({$labels[$c]})", array_keys($check['addresses']), array_values($check['addresses'])));
    $host = $check['host'];
    $public = array_keys(array_filter($check['addresses'], static fn (string $c): bool => $c === 'public'));
    if ($check['addresses'] === []) {
        $what = $en
            ? "The access code is needed for this database. The database server \"{$host}\" cannot be resolved: this web server finds no address for the name (neither IPv4 nor IPv6). Perhaps it is mistyped, or only the internal name service of your hoster knows it. So the script cannot see whether the database is on this web server or somewhere on the internet."
            : "Für diese Datenbank ist der Zugangscode nötig. Der Datenbankserver „{$host}“ lässt sich nicht auflösen: Dieser Webserver findet zu dem Namen keine Adresse (weder IPv4 noch IPv6). Vielleicht ist er vertippt, oder nur der interne Namensdienst Ihres Hostings kennt ihn. Damit kann das Skript nicht erkennen, ob die Datenbank auf diesem Webserver liegt oder irgendwo im Internet.";
    } elseif ($check['kind'] === 'address') {
        $what = $en
            ? "The access code is needed for this database. The database server is given as the address {$host} – a public address on the internet, and not an address of this web server."
            : "Für diese Datenbank ist der Zugangscode nötig. Der Datenbankserver ist als Adresse {$host} angegeben – eine öffentliche Adresse im Internet und keine Adresse dieses Webservers.";
    } elseif (count($public) < count($check['addresses'])) {
        $what = $en
            ? "The access code is needed for this database. The database server \"{$host}\" leads to several addresses: {$list}. Every one of them must be local, because the connection may go to any of them – and ".implode(', ', $public).' is not.'
            : "Für diese Datenbank ist der Zugangscode nötig. Der Datenbankserver „{$host}“ führt zu mehreren Adressen: {$list}. Jede davon muss lokal sein, weil die Verbindung zu jeder davon gehen kann – und ".implode(', ', $public).' ist es nicht.';
    } else {
        $what = $en
            ? "The access code is needed for this database. The database server \"{$host}\" leads to {$list}."
            : "Für diese Datenbank ist der Zugangscode nötig. Der Datenbankserver „{$host}“ führt zu {$list}.";
    }
    // Its public addresses: loopback and private ones are named above already.
    $ownPublic = array_values(array_filter($check['own'], static fn (string $a): bool => ks_address_class($a) === 'public'));
    $own = $ownPublic === [] ? '' : ($en ? ' (here: ' : ' (hier: ').implode(', ', $ownPublic).')';
    $paragraphs = $en ? [
        $what,
        'Why: in the first 60 minutes after the upload this script installs without the access code only with a local database – one on this web server or in the internal network of your hoster. Such a database can only be used with the user name and password from the control panel of this web hosting, which only you have. A database on the internet, on the other hand, can be set up by anybody. If the script accepted it without the code, a stranger who found this page before you could install Kasmin into your folder with a database of their own: an installation under the address of your organisation that they control, and that would store the data of everybody who registers in their database.',
        "What counts as local: localhost, 127.0.0.1, ::1, a Unix socket (a path such as /var/run/mysqld/mysqld.sock), or a host name whose every address is local: 127.x.x.x or ::1 (this computer), 10.x.x.x, 172.16.x.x to 172.31.x.x, 192.168.x.x, fc00::/7 or fe80::/10 (internal network), or an address of this web server{$own}.",
        'What to do now: enter the access code below. It is in the file '.KASMIN_CODE_FILE.' in this folder, next to the script. Read it with an FTP(S) program or the file manager of your hoster – opened in the browser, the file shows nothing. If your database is in fact on this web server, check its host name in the database administration of your hosting control panel (often it is simply localhost) and try again.',
    ] : [
        $what,
        'Warum: In den ersten 60 Minuten nach dem Hochladen installiert dieses Skript ohne Zugangscode nur mit einer lokalen Datenbank – einer auf diesem Webserver oder im internen Netz Ihres Hostings. So eine Datenbank lässt sich nur mit Benutzer und Passwort aus dem Kundenmenü dieses Webhostings verwenden, die nur Sie haben. Eine Datenbank im Internet kann dagegen jede Person einrichten. Nähme das Skript sie ohne Code an, könnte eine fremde Person, die diese Seite vor Ihnen findet, Kasmin mit ihrer eigenen Datenbank in Ihren Ordner installieren: eine Installation unter der Adresse Ihrer Organisation, die sie steuert und die die Daten aller, die sich anmelden, in ihrer Datenbank speichert.',
        "Was als lokal gilt: localhost, 127.0.0.1, ::1, ein Unix-Socket (ein Pfad wie /var/run/mysqld/mysqld.sock) oder ein Hostname, dessen Adressen alle lokal sind: 127.x.x.x oder ::1 (dieser Rechner), 10.x.x.x, 172.16.x.x bis 172.31.x.x, 192.168.x.x, fc00::/7 oder fe80::/10 (internes Netz) oder eine Adresse dieses Webservers{$own}.",
        'Was jetzt zu tun ist: Geben Sie unten den Zugangscode ein. Er steht in der Datei '.KASMIN_CODE_FILE.' in diesem Ordner, neben dem Skript. Lesen Sie sie mit einem FTP(S)-Programm oder dem Dateimanager Ihres Hostings – im Browser geöffnet zeigt die Datei nichts. Liegt Ihre Datenbank doch auf diesem Webserver, prüfen Sie ihren Hostnamen in der Datenbank-Verwaltung im Kundenmenü Ihres Webhostings (oft ist es einfach localhost) und versuchen Sie es erneut.',
    ];

    return implode("\n\n", $paragraphs);
}

/** Why the access code is needed when the 60 minutes after the upload are over (02f); $uploaded: modification time of the script. */
function ks_window_message(string $lang, ?int $uploaded = null): string
{
    $at = $uploaded === null ? '' : ' ('.date('d.m.Y H:i', $uploaded).')';

    return $lang === 'en'
        ? "This script was uploaded more than 60 minutes ago{$at}, so it needs the access code. Only in the first 60 minutes after the upload does it install without the code (and only with a local database): the longer a set-up page is reachable, the likelier a stranger finds it.\n\nEither upload kasmin-setup.php again – the 60 minutes start again –, or enter the access code. It is in the file ".KASMIN_CODE_FILE.' in this folder, next to the script; read it with an FTP(S) program or the file manager of your hoster (opened in the browser, the file shows nothing).'
        : "Dieses Skript wurde vor mehr als 60 Minuten hochgeladen{$at}, deshalb braucht es den Zugangscode. Nur in den ersten 60 Minuten nach dem Hochladen installiert es ohne Code (und nur mit einer lokalen Datenbank): Je länger eine Einrichtungsseite erreichbar ist, desto eher findet sie eine fremde Person.\n\nLaden Sie kasmin-setup.php entweder erneut hoch – die 60 Minuten beginnen von vorn –, oder geben Sie den Zugangscode ein. Er steht in der Datei ".KASMIN_CODE_FILE.' in diesem Ordner, neben dem Skript; lesen Sie sie mit einem FTP(S)-Programm oder dem Dateimanager Ihres Hostings (im Browser geöffnet zeigt die Datei nichts).';
}

/**
 * The path of the folder of the script in the address (02f), e.g. "/kasmin" for https://example.org/kasmin/kasmin-setup.php;
 * "" when the script is at the top of the domain. Kasmin needs a domain or subdomain of its own: in a folder below another
 * address its pages would not be found.
 */
function ks_subfolder(string $scriptName): string
{
    $dir = str_replace('\\', '/', dirname('/'.ltrim($scriptName, '/')));

    return rtrim($dir === '.' ? '' : $dir, '/');
}

/**
 * Whether the web server ignores .htaccess files (02f), from SERVER_SOFTWARE: nginx, Caddy, lighttpd, IIS and the development
 * server of PHP. Apache and LiteSpeed read them (also nginx in front of Apache, which names Apache); an unknown server counts
 * as one that reads them – the system status of Kasmin checks it afterwards.
 */
function ks_ignores_htaccess(string $software): bool
{
    $software = strtolower($software);
    if (str_contains($software, 'apache') || str_contains($software, 'litespeed')) {
        return false;
    }
    foreach (['nginx', 'caddy', 'lighttpd', 'microsoft-iis', 'development server'] as $server) {
        if (str_contains($software, $server)) {
            return true;
        }
    }

    return false;
}

/**
 * The address of the installation as this page was opened (02e): scheme and host with the port – Kasmin needs a domain of
 * its own, so no folder. https also when a proxy in front says so (the browser page corrects it with location.origin anyway).
 *
 * @param  array<string, mixed>  $server
 */
function ks_detected_url(array $server): string
{
    $https = (! empty($server['HTTPS']) && $server['HTTPS'] !== 'off') || strtolower((string) ($server['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
        || (string) ($server['SERVER_PORT'] ?? '') === '443';
    $host = preg_replace('/[^A-Za-z0-9.:\[\]-]/', '', (string) ($server['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';

    return ($https ? 'https' : 'http').'://'.$host;
}

/**
 * Why an address cannot be the public address of the installation (02e), or null – the rules of App\Support\System\PublicUrl:
 * https:// (http:// only for localhost, 127.x.x.x, [::1] and *.localhost), a host with an optional port; no folder (a domain
 * of its own), no user, query or fragment.
 */
function ks_public_url_problem(string $url, string $lang): ?string
{
    $url = rtrim(trim($url), '/');
    $parts = parse_url($url);
    if ($url === '' || $parts === false || ! isset($parts['scheme'], $parts['host']) || ! preg_match('#^https?://#i', $url) || isset($parts['user'])
        || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || str_contains($url, '#') || ($parts['path'] ?? '') !== ''
        || preg_match('/^(\[[0-9a-f:]+\]|[a-z0-9.-]+)$/i', $parts['host']) !== 1) {
        return $lang === 'en' ? 'Enter the address of the installation, e.g. https://camp.example.org – without a folder, user, ? or #.'
            : 'Geben Sie die Adresse der Installation ein, z. B. https://lager.example.org – ohne Ordner, Benutzer, ? oder #.';
    }
    if (strtolower($parts['scheme']) !== 'https' && preg_match('/^(localhost|127\.\d+\.\d+\.\d+|\[::1\]|[a-z0-9.-]+\.localhost)$/i', $parts['host']) !== 1) {
        return $lang === 'en' ? 'The address must start with https:// (http:// only for localhost). Set up a certificate for the domain at your hoster first (e.g. Let\'s Encrypt), then open this page with https://.'
            : 'Die Adresse muss mit https:// beginnen (http:// nur für localhost). Richten Sie zuerst beim Hoster ein Zertifikat für die Domain ein (z. B. Let\'s Encrypt) und öffnen Sie diese Seite dann mit https://.';
    }

    return null;
}

/**
 * The page after unpacking hands the one-time token over to /install (02f): a form that sends it with POST to /install/handover,
 * which keeps it in the session and opens /install – the token is never part of an address, so it is neither in the access
 * log of the web server nor in the history of the browser or a Referer. JavaScript sends the form at once; without it, the
 * button does.
 */
function ks_handover_form(string $appUrl, string $token, string $lang): string
{
    $h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES);

    return '<form method="post" action="'.$h(rtrim($appUrl, '/').'/install/handover').'" id="handover">'
        .'<input type="hidden" name="token" value="'.$h($token).'">'
        .'<input type="hidden" name="lang" value="'.($lang === 'en' ? 'en' : 'de').'">'
        .'<button type="submit">'.$h($lang === 'en' ? 'Continue to the installation' : 'Weiter zur Installation').'</button>'
        .'</form><script>document.getElementById("handover").submit();</script>';
}

/**
 * After the installation (02f): deletes the access code file and this script – in the folder of Kasmin the .htaccess passes
 * every request to public/ anyway, so they could not be called any more. Returns the files that could not be deleted (the page
 * asks to delete them via FTP).
 *
 * @return list<string>
 */
function ks_cleanup(string $dir, string $script): array
{
    $left = [];
    foreach ([$dir.'/'.KASMIN_CODE_FILE, $dir.'/'.KASMIN_CLOUDFLARE_FILE, $dir.'/'.KASMIN_DB_TESTS_FILE, $script] as $file) {
        if (is_file($file) && ! @unlink($file)) {
            $left[] = basename($file);
        }
    }

    return $left;
}

// Tests load only the functions above (tests/Feature/Install/SetupScriptTest.php).
if (defined('KASMIN_SETUP_FUNCTIONS_ONLY')) {
    return;
}

// ---------------------------------------------------------------------------------------------------------------
// Command line
// ---------------------------------------------------------------------------------------------------------------

if (PHP_SAPI === 'cli') {
    $o = getopt('', ['target:', 'release:', 'branch:', 'source:', 'sha256:', 'signature:', 'allow-unsigned', 'db-driver:', 'db-host:', 'db-port:', 'db-name:', 'db-user:', 'db-password:', 'db-prefix:', 'app-url:', 'list', 'list-branches',
        'smtp-host:', 'smtp-port:', 'smtp-encryption:', 'smtp-username:', 'smtp-password:', 'mail-from:', 'mail-from-name:', 'admin-email:', 'skip-mail-test']);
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
        $signature = isset($o['signature']) ? (string) $o['signature'] : null; // package 10: a .minisig file or its HTTPS address
        $allowUnsigned = false;
        if (isset($o['source'])) {
            $source = (string) $o['source'];
            $sha ??= is_file($source.'.sha256') ? $source.'.sha256' : null;
            $signature ??= is_file($source.'.minisig') ? $source.'.minisig' : null;
            // Review after 0.63: the signature must name the file as it is called (kasmin-v1.3.0.zip) – before, a local package
            // was not checked by name, so the package of an older version, renamed, passed with its own signature.
            $name = ks_source_name($source);
            $allowUnsigned = isset($o['allow-unsigned']); // a package of your own (the CI builds one)
        } else {
            $wanted = isset($o['branch']) ? 'dev-'.preg_replace('/[^A-Za-z0-9._-]/', '-', (string) $o['branch']) : (string) ($o['release'] ?? '');
            $list = ks_release_list(isset($o['branch']));
            $release = $wanted === '' ? ($list[0] ?? null) : (array_values(array_filter($list, fn ($r) => $r['tag'] === $wanted))[0] ?? null);
            if ($release === null || $release['zip'] === null) {
                throw new RuntimeException('Release not found: '.($wanted ?: 'latest'));
            }
            [$source, $sha, $signature] = [$release['zip'], $release['sha'], $release['sig']];
            $name = ks_package_name($release['tag']);
            $allowUnsigned = isset($o['allow-unsigned']) && ks_unsigned_allowed($release['tag']);
        }
        if (KASMIN_RELEASE_KEYS !== [] && $signature === null) {
            fwrite(STDERR, $allowUnsigned ? "Warning: the package has no signature – it is installed without proof that it comes unchanged from the Kasmin project.\n"
                : 'The package has no signature. Only a local package (--source), a development build, a pre-release or a release older than '.(KASMIN_SIGNED_SINCE ?: 'the first signed one')." can be installed without one, with --allow-unsigned.\n");
        }
        $db = [
            'driver' => (string) ($o['db-driver'] ?? 'mariadb'), 'host' => (string) ($o['db-host'] ?? '127.0.0.1'),
            'port' => (string) ($o['db-port'] ?? '3306'), 'name' => (string) ($o['db-name'] ?? 'kasmin'),
            'user' => (string) ($o['db-user'] ?? 'kasmin'), 'password' => (string) ($o['db-password'] ?? ''),
            // 96A: --db-prefix= (empty) for none; without the option the proposed kasmin_.
            'prefix' => (string) ($o['db-prefix'] ?? KASMIN_DEFAULT_PREFIX),
        ];
        $appUrl = rtrim((string) ($o['app-url'] ?? 'http://localhost'), '/');
        // 83A: a database that is not empty is used all the same – with a note on what is there.
        if (ks_valid_prefix($db['prefix'])) {
            ks_test_database($db);
            $notice = ks_tables_notice(ks_database_tables($db), $db['prefix'], 'en');
            if ($notice !== null) {
                echo 'Note: '.str_replace("\n\n", "\nNote: ", $notice)."\n";
            }
        }
        // 02b: the mail server is optional here; /install asks for it otherwise.
        $mail = ks_mail_settings(['host' => $o['smtp-host'] ?? '', 'port' => $o['smtp-port'] ?? '', 'encryption' => $o['smtp-encryption'] ?? '', 'username' => $o['smtp-username'] ?? '',
            'password' => $o['smtp-password'] ?? '', 'from_address' => $o['mail-from'] ?? '', 'from_name' => $o['mail-from-name'] ?? '', 'admin_email' => $o['admin-email'] ?? '']);
        $token = ks_install($source, $sha, $target, $db, $appUrl, $mail, ! isset($o['skip-mail-test']), signature: $signature, name: $name, allowUnsigned: $allowUnsigned);
        if ($mail !== null) {
            echo isset($o['skip-mail-test']) ? "Mail server stored without the test.\n" : "Test mail sent to {$mail['admin_email']}.\n";
        }
        echo "Kasmin unpacked to {$target}. Point the domain to {$target} (its .htaccess passes every request to public/; or, on nginx\nand as an expert, to {$target}/public) and open:\n{$appUrl}/install?token={$token}\n";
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
$paragraphs = static fn (string $text): string => '<p>'.implode('</p><p>', array_map($h, explode("\n\n", $text))).'</p>';

// 02f: Kasmin is unpacked into the folder of this script – the folder the domain points to; its .htaccess passes every request
// to public/. In the first 60 minutes after the upload a local database needs no access code (ks_upload_window()).
$target = __DIR__;
$window = ks_upload_window(__FILE__);
$subfolder = ks_subfolder((string) ($_SERVER['SCRIPT_NAME'] ?? '/'));
$ignoresHtaccess = ks_ignores_htaccess((string) ($_SERVER['SERVER_SOFTWARE'] ?? ''));
$error = $message = $handover = $mailTest = $mail = $needCode = $tablesNotice = $tablesAck = null;
$left = [];
// Access code: only someone with access to the web space (FTP) can read it (see ks_access_code()).
$accessCode = ''; // the current code: a session opened with another one is closed (ks_unlocked())
try {
    $accessCode = ks_access_code(__DIR__)['code'];
} catch (Throwable $e) {
    $error = $e->getMessage();
}
$_SESSION['csrf'] ??= bin2hex(random_bytes(16));
$development = ! empty($_REQUEST['development']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (! hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Session expired, please reload the page.');
        }
        if (trim((string) ($_POST['code'] ?? '')) !== '') {
            // The access code (0.47.2: a step of its own; 02f: also in the form, when the database needs it) opens the session; a
            // new session id, so that one known before does not count.
            if (! ks_check_access_code(__DIR__, (string) $_POST['code'], ks_client_address($_SERVER, __DIR__))) {
                throw new RuntimeException($lang === 'en' ? 'Wrong access code.' : 'Falscher Zugangscode.');
            }
            session_regenerate_id(true);
            ks_unlock($_SESSION, $accessCode);
        } elseif (($_POST['step'] ?? '') === 'code' || ($window === 0 && ! ks_unlocked($_SESSION, $accessCode))) {
            throw new RuntimeException($lang === 'en' ? 'Please enter the access code (again).' : 'Bitte geben Sie den Zugangscode (erneut) ein.');
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
$unlocked = ks_unlocked($_SESSION, $accessCode);

// The release list: only after the right access code (0.47.2) or in the first 60 minutes after the upload (02f) once the
// database has answered (5B), at most one request to GitHub per call, kept for 10 minutes in the session (0.47.1) – reloading
// the page, switching the language or installing does not ask again. A reached limit of GitHub says when it ends.
$databaseChecked = $window > 0 && ks_database_checked($_SESSION);
[$githubReleases, $githubError] = ks_web_releases($_SESSION, $lang, $accessCode, null, null, $databaseChecked);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === null && ($_POST['step'] ?? '') === 'install') {
    try {
        if ($subfolder !== '') {
            throw new RuntimeException($lang === 'en' ? 'Kasmin needs a domain or subdomain of its own that points to this folder (see above).' : 'Kasmin braucht eine eigene Domain oder Subdomain, die auf diesen Ordner zeigt (siehe oben).');
        }
        $db = [
            'driver' => ($_POST['db_driver'] ?? '') === 'mysql' ? 'mysql' : 'mariadb', 'host' => trim((string) ($_POST['db_host'] ?? '')),
            'port' => (string) (($_POST['db_port'] ?? '') ?: '3306'), 'name' => (string) ($_POST['db_name'] ?? ''),
            'user' => (string) ($_POST['db_user'] ?? ''), 'password' => (string) ($_POST['db_password'] ?? ''),
            'prefix' => trim((string) ($_POST['db_prefix'] ?? KASMIN_DEFAULT_PREFIX)), // 96A
        ];
        if (! ks_valid_prefix($db['prefix'])) {
            throw new RuntimeException($lang === 'en' ? 'The prefix of the tables may only contain a–z, 0–9 and "_" (at most '.KASMIN_MAX_PREFIX.' characters, not starting with a digit).' : 'Der Präfix der Tabellen darf nur a–z, 0–9 und „_“ enthalten (höchstens '.KASMIN_MAX_PREFIX.' Zeichen, nicht mit einer Ziffer am Anfang).');
        }
        // 02f: without the access code only with a local database – else the page explains why the code is needed.
        $locality = $unlocked ? null : ks_database_locality($db['host'], ks_own_addresses($_SERVER));
        if ($locality !== null && ! $locality['local']) {
            $needCode = ks_locality_message($locality, $lang);
        } else {
            // Without the code, a host name is tested at the address that was found local (no second DNS answer).
            $address = $locality !== null && $locality['kind'] === 'name' ? (string) array_key_first($locality['addresses']) : null;
            // 5B: without the code the database is checked before GitHub is asked for the releases – a wrong password or a
            // database that does not answer never leads to a request to GitHub.
            if (! $unlocked) {
                $until = ks_database_test_allowed(__DIR__, ks_client_address($_SERVER, __DIR__), $accessCode);
                if ($until !== null) {
                    throw new RuntimeException(ks_database_tests_message($until, $lang));
                }
                ks_test_database($db, $address);
                ks_mark_database_checked($_SESSION, $window);
                if (! $databaseChecked) {
                    $databaseChecked = true;
                    [$githubReleases, $githubError] = ks_web_releases($_SESSION, $lang, $accessCode, null, null, true);
                }
            }
            $tag = (string) ($_POST['release'] ?? '');
            if ($githubReleases === null) {
                throw new RuntimeException((string) $githubError);
            }
            $release = ks_pick_release(ks_release_list($development, null, $githubReleases), $tag);
            if ($release === null) {
                throw new RuntimeException('Release not found.');
            }
            if ($ignoresHtaccess && empty($_POST['server_configured'])) {
                throw new RuntimeException($lang === 'en' ? 'This web server ignores .htaccess files: first configure it as described above, then tick the box.' : 'Dieser Webserver beachtet keine .htaccess-Dateien: Richten Sie ihn erst wie oben beschrieben ein und kreuzen Sie dann das Kästchen an.');
            }
            // 02e: the address is required – shown filled in with the address of this page, for confirmation. It becomes APP_URL and
            // the public address of Kasmin (/install shows it once more).
            $appUrl = rtrim(trim((string) ($_POST['app_url'] ?? '')), '/');
            if (($problem = ks_public_url_problem($appUrl, $lang)) !== null) {
                throw new RuntimeException($problem);
            }
            // 02b: the mail server for the mail with the login link – optional here, /install asks for it otherwise.
            $mail = ks_mail_settings(['host' => $_POST['smtp_host'] ?? '', 'port' => $_POST['smtp_port'] ?? '', 'encryption' => $_POST['smtp_encryption'] ?? '', 'username' => $_POST['smtp_username'] ?? '',
                'password' => $_POST['smtp_password'] ?? '', 'from_address' => $_POST['mail_from_address'] ?? '', 'from_name' => $_POST['mail_from_name'] ?? '', 'admin_email' => $_POST['admin_email'] ?? '']);
            $mailTest = $mail === null ? null : (empty($_POST['mail_skip_test']) ? 'passed' : 'skipped');
            // 83A: a database with tables in it is used all the same, but only after a note on what is there (once per list of
            // tables and prefix: the second click installs).
            $found = ks_database_tables($db, $address);
            $notice = ks_tables_notice($found, $db['prefix'], $lang);
            $ack = hash('sha256', $db['prefix'].'|'.implode(',', $found));
            if ($notice !== null && ! hash_equals($ack, (string) ($_POST['tables_ack'] ?? ''))) {
                throw new KasminTablesNotice($notice, $ack);
            }
            // Package 10: a release without a signature only after the warning in the form, and only one from before the signatures.
            $token = ks_install($release['zip'], $release['sha'], $target, $db, $appUrl, $mail, $mailTest === 'passed', [basename(__FILE__)], $address,
                $release['sig'], ks_package_name($release['tag']), ! empty($_POST['allow_unsigned']) && ks_unsigned_allowed($release['tag']));
            // 02f: the script and its code file go (the .htaccess of Kasmin no longer lets anybody call them anyway), and so does
            // the session of the script; the token goes to /install in a POST request, never in an address.
            $left = ks_cleanup(__DIR__, __FILE__);
            $handover = ks_handover_form($appUrl, $token, $lang);
            $_SESSION = [];
            session_destroy();
            setcookie('kasmin_setup', '', ['expires' => 1, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict']);
            $message = $target;
        }
    } catch (KasminTablesNotice $e) {
        [$tablesNotice, $tablesAck] = [$e->getMessage(), $e->ack];
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

// The code field in the form: when the database needs it, or after a wrong code.
$askCode = ! $unlocked && ($needCode !== null || trim((string) ($_POST['code'] ?? '')) !== '');
$open = $unlocked || $window > 0;
$releases = $githubReleases === null ? [] : ks_release_list($development, null, $githubReleases);
if ($open && $githubReleases === null && $message === null) {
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
    <meta name="referrer" content="no-referrer">
    <title>Kasmin Setup</title>
    <style>
        body { font-family: system-ui, sans-serif; margin: 0; padding: 1.5rem 1rem; background: #f3faf3; color: #14501C; }
        main { max-width: 40rem; margin: 0 auto; background: #fff; border-radius: 1rem; padding: 1.25rem; box-shadow: 0 1px 4px rgba(0,0,0,.08); }
        label { display: block; margin: .75rem 0 .25rem; font-weight: 600; }
        input, select { width: 100%; box-sizing: border-box; padding: .6rem; border: 1px solid #b6e3b9; border-radius: .5rem; font-size: 1rem; }
        input[type=checkbox] { width: auto; }
        button { width: 100%; margin-top: 1.25rem; padding: .8rem; border: 0; border-radius: .5rem; background: #1DA029; color: #fff; font-size: 1rem; font-weight: 600; }
        .error { background: #fdecec; color: #8a1c1c; padding: .75rem; border-radius: .5rem; }
        .notice { background: #fff6e0; color: #6b4a00; padding: .25rem .75rem; border-radius: .5rem; margin: .75rem 0; }
        .ok { background: #dcf1dd; padding: .75rem; border-radius: .5rem; }
        .row { display: flex; gap: .5rem; align-items: center; }
        small { color: #187f22; }
        pre { white-space: pre-wrap; font-size: .85rem; }
    </style>
</head>
<body>
<main>
    <p style="text-align:right"><a href="?lang=de">Deutsch</a> · <a href="?lang=en">English</a></p>
    <h1>Kasmin Setup</h1>
    <?php if ($error) { ?><p class="error" role="alert"><?= $h($error) ?></p><?php } ?>
    <?php if ($message) { ?>
        <div class="ok" data-handover>
            <p><?= $t('Kasmin wurde in diesen Ordner entpackt, und dieses Setup-Skript hat sich gelöscht. Weiter geht es mit dem Installationsassistenten (/install) – er öffnet sich von selbst.', 'Kasmin was unpacked into this folder, and this set-up script has deleted itself. Next comes the installation wizard (/install) – it opens by itself.') ?></p>
            <?php if ($mailTest === 'passed') { ?><p><?= $t('Die Testmail an', 'The test mail to') ?> <code><?= $h((string) ($mail['admin_email'] ?? '')) ?></code> <?= $t('wurde verschickt; /install zeigt den Mailserver und prüft ihn noch einmal.', 'was sent; /install shows the mail server and tests it once more.') ?></p><?php } ?>
            <?php if ($mailTest === 'skipped') { ?><p><?= $t('Der Mailserver wurde ohne Prüfung übernommen; /install prüft ihn.', 'The mail server was taken without the test; /install tests it.') ?></p><?php } ?>
            <?php if ($left !== []) { ?><p class="error"><?= $t('Diese Dateien ließen sich nicht löschen – löschen Sie sie bitte per FTP:', 'These files could not be deleted – please delete them via FTP:') ?> <code><?= $h(implode(', ', $left)) ?></code></p><?php } ?>
            <?= (string) $handover ?>
            <p><small><?= $t('Öffnet sich /install nicht: Das Einmal-Token steht als KASMIN_INSTALL_TOKEN in der Datei .env dieses Ordners (per FTP lesbar); /install fragt danach.', 'If /install does not open: the one-time token is in the file .env of this folder as KASMIN_INSTALL_TOKEN (readable via FTP); /install asks for it.') ?></small></p>
        </div>
    <?php } else { ?>
        <h2><?= $t('Voraussetzungen', 'Requirements') ?></h2>
        <ul><?php foreach ($checks as $c) { ?><li><?= $c['ok'] ? '✓' : '✗' ?> <?= $h($c['label']) ?></li><?php } ?></ul>
        <?php if ($subfolder !== '') { ?>
            <div class="error" role="alert"><?= $paragraphs($lang === 'en'
                ? "This script is called in the folder {$subfolder} of the domain. Kasmin needs a domain or subdomain of its own (e.g. kasmin.example.org) whose folder is this one: in a folder below another website its pages would not be found.\n\nIn the control panel of your hoster, create a subdomain and point it to this folder, then open the script there (https://<subdomain>/kasmin-setup.php)."
                : "Dieses Skript wird im Ordner {$subfolder} der Domain aufgerufen. Kasmin braucht eine eigene Domain oder Subdomain (z. B. kasmin.example.org), deren Ordner dieser ist: In einem Ordner unterhalb einer anderen Website würden seine Seiten nicht gefunden.\n\nLegen Sie im Kundenmenü Ihres Hostings eine Subdomain an, die auf diesen Ordner zeigt, und öffnen Sie das Skript dort (https://<subdomain>/kasmin-setup.php).") ?></div>
        <?php } ?>
        <?php if ($ignoresHtaccess) { ?>
            <div class="error" role="alert"><?= $paragraphs($lang === 'en'
                ? 'This web server ('.((string) ($_SERVER['SERVER_SOFTWARE'] ?? '')).") ignores .htaccess files. Kasmin's .htaccess, which passes every request to the folder public/ and refuses everything else, does not work here – without further set-up anybody could download the file .env (the key of the installation and the password of the database).\n\nBefore you install: point the document root of the domain to the folder public/ in this folder (".__DIR__.'/public), or add the rules for nginx from the documentation ("Common installation problems" → Servers that ignore .htaccess). Then tick the box at the end of the form.'
                : 'Dieser Webserver ('.((string) ($_SERVER['SERVER_SOFTWARE'] ?? '')).") beachtet keine .htaccess-Dateien. Die .htaccess von Kasmin, die jede Anfrage an den Ordner public/ weitergibt und alles andere abweist, wirkt hier nicht – ohne weitere Einrichtung könnte jede Person die Datei .env herunterladen (den Schlüssel der Installation und das Passwort der Datenbank).\n\nVor der Installation: Stellen Sie das Wurzelverzeichnis der Domain auf den Ordner public/ in diesem Ordner (".__DIR__.'/public), oder übernehmen Sie die Regeln für nginx aus der Dokumentation („Typische Probleme bei der Installation“ → Server, die .htaccess nicht beachten). Kreuzen Sie dann das Kästchen am Ende des Formulars an.') ?></div>
        <?php } ?>
        <?php if (! $open) { ?>
        <div class="notice"><?= $paragraphs(ks_window_message($lang, @filemtime(__FILE__) ?: null)) ?></div>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
            <input type="hidden" name="step" value="code">
            <label><?= $t('Zugangscode', 'Access code') ?></label>
            <input name="code" required autocomplete="off">
            <small><?= $t('Steht in der Datei kasmin-setup-code.php neben diesem Skript (per FTP lesen; im Browser zeigt sie nichts). Ein falscher Code wird erst nach einigen Sekunden beantwortet. Erst danach lädt die Seite die Versionen von GitHub.', 'Found in the file kasmin-setup-code.php next to this script (read it via FTP; in the browser it shows nothing). A wrong code is answered only after a few seconds. Only then does the page load the versions from GitHub.') ?></small>
            <button type="submit"><?= $t('Weiter', 'Continue') ?></button>
        </form>
        <?php } else { ?>
        <?php if (! $unlocked && $needCode === null) { ?>
            <div class="notice"><p><?= $lang === 'en'
                ? 'No access code is needed for another '.$h((string) max(1, (int) ceil($window / 60))).' minutes – if the database is on this web server or in the internal network of your hoster (e.g. localhost). Otherwise the page asks for the code from the file kasmin-setup-code.php (FTP) and says why.'
                : 'Noch '.$h((string) max(1, (int) ceil($window / 60))).' Minuten ist kein Zugangscode nötig – wenn die Datenbank auf diesem Webserver oder im internen Netz Ihres Hostings liegt (z. B. localhost). Sonst fragt die Seite nach dem Code aus der Datei kasmin-setup-code.php (FTP) und sagt, warum.' ?></p></div>
        <?php } ?>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
            <input type="hidden" name="step" value="install">
            <?php if ($tablesNotice !== null) { // 83A?>
                <div class="notice" role="status" data-tables-notice><?= $paragraphs($tablesNotice) ?>
                    <p><strong><?= $t('Geben Sie das Passwort der Datenbank erneut ein und klicken Sie noch einmal auf „Herunterladen, prüfen und entpacken“, um so fortzufahren – oder ändern Sie den Präfix.', 'Enter the password of the database again and click "Download, verify and unpack" once more to go on like this – or change the prefix.') ?></strong></p>
                    <input type="hidden" name="tables_ack" value="<?= $h((string) $tablesAck) ?>">
                </div>
            <?php } ?>
            <?php if ($askCode) { ?>
                <div class="error" role="alert" data-code-needed><?= $needCode !== null ? $paragraphs($needCode) : '' ?>
                    <label><?= $t('Zugangscode', 'Access code') ?></label>
                    <input name="code" required autocomplete="off">
                    <small><?= $t('Datei kasmin-setup-code.php in diesem Ordner, per FTP(S) lesen. Geben Sie auch die Passwörter unten erneut ein.', 'File kasmin-setup-code.php in this folder, read via FTP(S). Please enter the passwords below again as well.') ?></small>
                </div>
            <?php } ?>
            <?php // Test review (December 2026): develop no longer gets a development build (dev-develop), so the development mode is
            // offered only while GitHub lists one (or it is switched on) – an empty list of branches would only confuse.
            if ($development || ($githubReleases !== null && ks_release_list(true, null, $githubReleases) !== [])) { ?>
            <div class="row" style="margin-top:1rem">
                <input type="checkbox" id="dev" name="development" value="1" <?= $development ? 'checked' : '' ?> onchange="location.search='?development='+(this.checked?1:'')">
                <label for="dev" style="margin:0"><?= $t('Entwicklungsmodus (Branch statt Release – nicht für den Echtbetrieb)', 'Development mode (branch instead of release – not for production)') ?></label>
            </div>
            <?php } ?>

            <label><?= $development ? $t('Branch', 'Branch') : $t('Version', 'Version') ?></label>
            <select name="release" <?= $releases === [] ? '' : 'required' ?>>
                <?php if ($releases === [] && ! $unlocked) { // 5B: the list comes once the database has answered?>
                    <option value="" data-newest><?= $development ? $t('Neuester Branch', 'Newest branch') : $t('Neueste Version', 'Newest version') ?></option>
                <?php } ?>
                <?php foreach ($releases as $r) { ?>
                    <option value="<?= $h($r['tag']) ?>" <?= ($_POST['release'] ?? '') === $r['tag'] ? 'selected' : '' ?>><?= $h($r['name']) ?> (<?= $h($r['date']) ?>)<?= KASMIN_RELEASE_KEYS !== [] && $r['sig'] === null ? ' – '.$t('nicht signiert', 'not signed') : '' ?></option>
                <?php } ?>
            </select>
            <?php if ($releases === [] && ! $unlocked) { ?>
                <small data-releases-after-database><?= $t('Die Liste der Versionen lädt die Seite erst von GitHub, wenn die Datenbank unten geantwortet hat – ohne Zugangscode fragt niemand GitHub mit falschen Datenbankdaten. Gewählt wird die neueste Version.', 'The page loads the list of versions from GitHub only once the database below has answered – without the access code nobody asks GitHub with wrong database data. The newest version is chosen.') ?></small>
            <?php } else { ?>
            <small><?php foreach (array_slice($releases, 0, KASMIN_MAX_RELEASES) as $r) { ?><a href="<?= $h($r['url']) ?>" target="_blank" rel="noopener"><?= $h($r['name']) ?></a> · <?php } ?><?= $t('Änderungen ansehen', 'view changes') ?></small>
            <?php } ?>

            <?php if (KASMIN_RELEASE_KEYS !== [] && array_filter($releases, fn ($r) => $r['sig'] === null && ks_unsigned_allowed($r['tag'])) !== []) { // package 10?>
                <div class="row" style="margin-top:.5rem" data-allow-unsigned>
                    <input type="checkbox" id="unsigned" name="allow_unsigned" value="1" <?= ! empty($_POST['allow_unsigned']) ? 'checked' : '' ?>>
                    <label for="unsigned" style="margin:0;font-weight:400"><?= $t('Eine Version ohne Signatur trotzdem installieren (eine ältere Version, eine Entwicklungs- oder Vorabversion): Ihre Herkunft lässt sich nicht prüfen (nur die Prüfsumme). Nur stabile Versionen sind signiert.', 'Install a version without a signature anyway (an older version, a development build or a pre-release): where it comes from cannot be checked (only the checksum). Only stable versions are signed.') ?></label>
                </div>
            <?php } ?>
            <p><small><?= $t('Kasmin wird in diesen Ordner entpackt:', 'Kasmin is unpacked into this folder:') ?> <code><?= $h($target) ?></code>. <?= $t('Seine .htaccess leitet jede Anfrage an den Unterordner public/ weiter; in keiner Adresse steht „/public“.', 'Its .htaccess passes every request to the subfolder public/; no address contains "/public".') ?></small></p>

            <?php // After an error the form keeps what was entered (02b: the test of the mail server may fail) – never a password.
            $old = static fn (string $key, string $default = ''): string => $h(is_string($_POST[$key] ?? null) ? $_POST[$key] : $default); ?>
            <h2><?= $t('Datenbank (MariaDB oder MySQL)', 'Database (MariaDB or MySQL)') ?></h2>
            <label>Driver</label>
            <select name="db_driver"><option value="mariadb">MariaDB</option><option value="mysql" <?= ($_POST['db_driver'] ?? '') === 'mysql' ? 'selected' : '' ?>>MySQL</option></select>
            <label>Host</label><input name="db_host" value="<?= $old('db_host', 'localhost') ?>" required>
            <small><?= $t('Meist localhost. Ein Unix-Socket als Pfad, z. B. /var/run/mysqld/mysqld.sock.', 'Usually localhost. A Unix socket as a path, e.g. /var/run/mysqld/mysqld.sock.') ?></small>
            <label>Port</label><input name="db_port" value="<?= $old('db_port', '3306') ?>">
            <label><?= $t('Datenbankname', 'Database name') ?></label><input name="db_name" value="<?= $old('db_name') ?>" required>
            <label><?= $t('Benutzer', 'User') ?></label><input name="db_user" value="<?= $old('db_user') ?>" required>
            <label><?= $t('Passwort', 'Password') ?></label><input name="db_password" type="password">
            <label><?= $t('Präfix der Tabellen', 'Prefix of the tables') ?></label><input name="db_prefix" value="<?= $old('db_prefix', KASMIN_DEFAULT_PREFIX) ?>" maxlength="<?= KASMIN_MAX_PREFIX ?>" pattern="[a-z_][a-z0-9_]*" autocomplete="off" data-db-prefix>
            <small><?= $t('Steht vor jedem Tabellennamen (kasmin_people …), damit Kasmin eine Datenbank mit anderen Anwendungen teilen kann – viele Hoster bieten nur eine. Empfohlen: kasmin_. Leer: kein Präfix (Kasmin hat dann eine eigene Datenbank). Später lässt er sich nicht mehr ändern.', 'Put in front of every table name (kasmin_people …), so that Kasmin can share a database with other applications – many hosters offer only one. Recommended: kasmin_. Empty: no prefix (Kasmin then has a database of its own). It cannot be changed later.') ?></small>
            <label><?= $t('Öffentliche Adresse der Installation (URL)', 'Public address of the installation (URL)') ?></label>
            <input name="app_url" type="url" required placeholder="https://kasmin.example.org" value="<?= $old('app_url', ks_detected_url($_SERVER)) ?>" data-detect="<?= isset($_POST['app_url']) ? '0' : '1' ?>" id="app_url">
            <small><?= $t('Die Adresse dieser Seite ohne den Dateinamen – bitte nur prüfen. Jeder Link in den E-Mails von Kasmin führt hierher; ändern Sie sie nur, wenn Kasmin unter einer anderen Adresse erreichbar sein soll. Mit https://, ohne „/public“.', 'The address of this page without the file name – please only check it. Every link in the mails of Kasmin leads here; change it only if Kasmin is to be reached at another address. With https://, without "/public".') ?></small>
            <script>(function () { var f = document.getElementById('app_url'); if (f && f.dataset.detect === '1') { f.value = location.origin; } })();</script>

            <h2><?= $t('Mailserver (SMTP) – optional', 'Mail server (SMTP) – optional') ?></h2>
            <p><small><?= $t('Kasmin schickt den Anmeldelink per E-Mail – auch an Sie gleich nach der Installation. Tragen Sie hier den Postausgangsserver ein, prüft das Skript ihn (Anmeldung und eine Testmail an Ihre Adresse) und /install übernimmt ihn. Leer lassen: /install fragt danach. Kasmin sendet nur verschlüsselt. Direkter Versand ohne SMTP lässt sich nicht verlässlich prüfen und reicht für Anmeldemails nicht.', 'Kasmin sends the login link by e-mail – also to you right after the installation. If you enter the outgoing mail server here, the script tests it (a login and a test mail to your address) and /install takes it over. Leave it empty: /install asks for it. Kasmin sends only encrypted. Direct delivery without SMTP cannot be checked reliably and is not enough for login mails.') ?></small></p>
            <label><?= $t('Ihre E-Mail-Adresse (erste Person mit Administrationsrechten)', 'Your e-mail address (first administrator)') ?></label><input name="admin_email" type="email" value="<?= $old('admin_email') ?>">
            <label><?= $t('Server (Host)', 'Server (host)') ?></label><input name="smtp_host" placeholder="smtp.example.org" value="<?= $old('smtp_host') ?>" autocomplete="off">
            <label><?= $t('Verschlüsselung', 'Encryption') ?></label>
            <select name="smtp_encryption"><option value="ssl">TLS (SSL), <?= $t('meist Port 465', 'usually port 465') ?></option><option value="tls" <?= ($_POST['smtp_encryption'] ?? '') === 'tls' ? 'selected' : '' ?>>STARTTLS, <?= $t('meist Port 587', 'usually port 587') ?></option></select>
            <label>Port</label><input name="smtp_port" inputmode="numeric" placeholder="465 / 587" value="<?= $old('smtp_port') ?>">
            <label><?= $t('Benutzer (oft die Mailadresse)', 'User (often the mail address)') ?></label><input name="smtp_username" value="<?= $old('smtp_username') ?>" autocomplete="off">
            <label><?= $t('Passwort', 'Password') ?></label><input name="smtp_password" type="password" autocomplete="new-password">
            <label><?= $t('Absenderadresse', 'Sender address') ?></label><input name="mail_from_address" type="email" value="<?= $old('mail_from_address') ?>">
            <label><?= $t('Absendername (leer: Name der Organisation)', 'Sender name (empty: name of the organisation)') ?></label><input name="mail_from_name" value="<?= $old('mail_from_name') ?>">
            <div class="row" style="margin-top:.75rem">
                <input type="checkbox" id="skipmail" name="mail_skip_test" value="1" <?= ! empty($_POST['mail_skip_test']) ? 'checked' : '' ?>>
                <label for="skipmail" style="margin:0;font-weight:400"><?= $t('Ohne Prüfung weiter (nur, wenn die Daten sicher stimmen; /install prüft erneut)', 'Continue without the test (only if the data are surely right; /install tests again)') ?></label>
            </div>
            <?php if ($ignoresHtaccess) { ?>
            <div class="row" style="margin-top:1rem">
                <input type="checkbox" id="configured" name="server_configured" value="1" <?= ! empty($_POST['server_configured']) ? 'checked' : '' ?>>
                <label for="configured" style="margin:0"><?= $t('Der Webserver ist eingerichtet wie oben beschrieben (Wurzelverzeichnis public/ oder Regeln für nginx)', 'The web server is set up as described above (document root public/ or the rules for nginx)') ?></label>
            </div>
            <?php } ?>

            <p style="margin-top:1rem"><small><?= $t('Nach dem Entpacken löscht sich dieses Skript samt kasmin-setup-code.php selbst und öffnet den Installationsassistenten.', 'After unpacking, this script deletes itself and kasmin-setup-code.php and opens the installation wizard.') ?></small></p>
            <p><small><?= $t('Kasmin ist freie Software unter der AGPL-3.0, ohne jede Gewährleistung und ohne Anspruch auf Support, Ersatz oder Schadenersatz; die Nutzung erfolgt auf eigene Gefahr, auch bei Datenverlust. Den vollständigen Haftungsausschluss bestätigen Sie im nächsten Schritt (/install).', 'Kasmin is free software under the AGPL-3.0, without any warranty and without a claim to support, replacement or damages; you use it at your own risk, also in case of data loss. You confirm the full disclaimer in the next step (/install).') ?></small></p>
            <button type="submit"><?= $t('Herunterladen, prüfen und entpacken', 'Download, verify and unpack') ?></button>
        </form>
        <?php } ?>
    <?php } ?>
</main>
</body>
</html>

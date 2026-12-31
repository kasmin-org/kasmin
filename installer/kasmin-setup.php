<?php

/**
 * Kasmin setup – one-file bootstrap installer.
 *
 * Upload this file to your web space and open it in the browser, or run it on the command line.
 * It lists the current releases of Kasmin live from GitHub, downloads the chosen package, verifies its SHA-256
 * checksum and – once KASMIN_RELEASE_KEYS holds a public key – its minisign signature, unpacks it, writes the
 * configuration (.env) and then hands over to the Kasmin web installer. The newest stable version of this script is always at
 * https://github.com/kasmin-org/kasmin/releases/latest/download/kasmin-setup.php (with kasmin-setup.php.minisig next to it).
 *
 * CLI (also used by CI):
 *   php kasmin-setup.php --target=/path/to/kasmin [--release=v0.1.0 | --branch=<branch> | --source=file.zip [--sha256=file|hash]
 *       [--signature=file.zip.minisig]] [--allow-unsigned]
 *       --db-host=127.0.0.1 --db-port=3306 --db-name=kasmin --db-user=kasmin --db-password=secret
 *       [--db-driver=mariadb|mysql] [--db-prefix=kasmin_] [--db-tls [--db-ca=/path/ca.pem]] [--app-url=https://example.org]
 *   The mail server, the organisation and the first administrator are asked by the web installer /install only.
 *   A package without a SHA-256 checksum is never installed (--source: the file <zip>.sha256 next to it, or --sha256).
 *   Once KASMIN_RELEASE_KEYS holds a public key, a package needs a valid signature as well (--source: the file
 *   <zip>.minisig next to it, or --signature). Without one, --allow-unsigned installs a local package (--source, e.g. the
 *   CI), a release older than KASMIN_SIGNED_SINCE or a development build (only stable releases are signed; pre-releases
 *   are not in the list, a downloaded one is a local package) – with a warning; a stable release vX.Y.Z from KASMIN_SIGNED_SINCE
 *   on never.
 *
 * In the browser the script is the first part of one wizard with a bar of seven steps – 1 requirements (and the
 * disclaimer), 2 database (checked with "Check and continue"; the access code where it is needed), 3 version (downloaded in pieces
 * of 5 MB, checked, unpacked in blocks of 500 entries, each a short request of its own with a progress bar; a stopped request or
 * a closed browser goes on where it stopped) – then .env and the one-time token for /install, which goes on with step 4. Forward
 * only after a valid step, back at any time. The package contains a copy, public/setup.php (the ZIP way): it finds Kasmin
 * unpacked, checks its files and goes on to /install as well.
 *
 * Simple install: upload the script into the EMPTY folder the domain points to and open it there; Kasmin is unpacked into
 * that same folder (its .htaccess passes every request to public/, so no address contains "/public"). Within 60 minutes after
 * the upload (the modification time of this file) and with a local database (ks_database_locality()) no access code is needed;
 * the page then checks the database first and loads the release list from GitHub only after it answered (no request to
 * GitHub without valid database data, ks_database_checked()); at the end the script deletes itself and hands the one-time
 * token of /install over in a POST request (ks_handover_form()).
 *
 * Otherwise the script asks in the browser for an access code that only someone with access to the web space can read: it is in
 * the file kasmin-setup-code.php next to the script (a PHP file that shows nothing when it is called over HTTP). Every
 * wrong code is answered only after a delay (2 seconds, a little longer for every further wrong code from the same
 * address; behind Cloudflare the address of the visitor, ks_client_address()); nobody can lock the script for others. Deleting kasmin-setup-code.php via FTP creates a new code. Only after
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
// The public keys of the release signatures (minisign, Ed25519) – the same list as release_keys in
// config/kasmin.php (key id as minisign prints it => the second line of minisign.pub; docs/development/signing.md). Empty: the
// checksum only, as before. Once a key is here, a package needs a valid signature.
const KASMIN_RELEASE_KEYS = [
    '6B8D7709B3A27C96' => 'RWSWfKKzCXeNaz0YdLbaHOSgLOQDd2wGEECZ2WVxv3vQKiJ3dFhUwdoT',
];
// The first version whose release is signed (set together with the first key): an older release has no signature and is only
// installed with --allow-unsigned or the box in the form, after a warning. Empty: no release may be unsigned.
const KASMIN_SIGNED_SINCE = '0.66.0';
// A wrong access code is answered after this delay (seconds), one second more for every further wrong code from the same
// address within KASMIN_CODE_WINDOW seconds, at most KASMIN_CODE_MAX_DELAY (0.47.1; before, 5 wrong codes locked the script).
const KASMIN_CODE_DELAY = 2;
const KASMIN_CODE_MAX_DELAY = 10;
const KASMIN_CODE_WINDOW = 3600;
// The delay holds a PHP worker while it waits; a web host gives a site only a few. So at most this many wrong codes wait at
// the same time, and each address waits only once at a time – the others are answered at once.
const KASMIN_CODE_MAX_WAITING = 3;
// The release list is kept this long in the PHP session of the browser (0.47.1): GitHub allows 60 requests an hour per IP
// address, and on shared hosting many customers share one.
const KASMIN_RELEASES_TTL = 600;
// The right access code opens the session of the browser for this long (0.47.2): only then is the release list loaded.
const KASMIN_UNLOCK_TTL = 1800;
// The values of .env that come from the form or the command line (ks_check_env_values()).
const KASMIN_ENTERED_ENV = ['APP_URL', 'DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'];
// Within this many seconds after the upload (modification time of this file) a local database needs no access code. A time
// more than KASMIN_UPLOAD_CLOCK_SKEW seconds in the future (an FTP program that kept the time of the original file on a wrong
// clock) counts as no upload time: the code is needed.
const KASMIN_UPLOAD_WINDOW = 3600;
const KASMIN_UPLOAD_CLOCK_SKEW = 300;
// Tests of the database without the access code (the 60 minutes after the upload): at most KASMIN_DB_TESTS within
// KASMIN_DB_TESTS_WINDOW seconds per address, counted in a file next to the script like the wrong access codes.
const KASMIN_DB_TESTS = 10;
const KASMIN_DB_TESTS_WINDOW = 300;
// And at most KASMIN_DB_TESTS_TOTAL from all addresses together – an IPv6 network (/64, often more) or many
// IPv4 addresses would otherwise each get their own 10. The access code lifts both limits.
const KASMIN_DB_TESTS_TOTAL = 30;
const KASMIN_DB_TESTS_FILE = 'kasmin-setup-dbtests.php';
// What may already be in the folder Kasmin is unpacked into, besides this script and its code file: what hosters put into
// a new folder (the folder for renewing the HTTPS certificate, a CGI folder, PHP settings, a placeholder page, an error log).
// Anything else means the folder is not empty – Kasmin is never unpacked over another website.
const KASMIN_TOLERATED = ['.well-known', 'cgi-bin', '.user.ini', 'php.ini', '.ftpquota', 'error_log', 'index.html', 'index.htm', '.htaccess'];
// The working folder of the script in the target (download and unpacking); removed at the end, also after an error.
const KASMIN_WORK_PREFIX = '.kasmin-setup-';
// The prefix of the tables a new installation gets unless another one is chosen ("" for none). With it Kasmin can share a
// database with other applications – web hosting often offers only one. Letters a–z, digits and "_", at most 20 characters.
const KASMIN_DEFAULT_PREFIX = 'kasmin_';
const KASMIN_MAX_PREFIX = 20;
// What a database server (a name, an address or the path of a socket) and a port look like; checked by the browser when the field is left, and here.
const KASMIN_HOST_PATTERN = '\/[^\s;?#]+|[^\s\/@?#]+';
const KASMIN_PORT_PATTERN = '[1-9][0-9]{0,3}|[1-5][0-9]{4}|6[0-4][0-9]{3}|65[0-4][0-9]{2}|655[0-2][0-9]|6553[0-5]';
// The oldest database servers Kasmin supports (0.46.2): the oldest versions that still receive security updates.
const KASMIN_MIN_MARIADB = '10.11';
const KASMIN_MIN_MYSQL = '8.4';
// Behind Cloudflare every request comes from a server of Cloudflare. The delay after a wrong access code counts per visitor
// only when the request comes from an address range of Cloudflare: then CF-Connecting-IP is the address of the visitor. The
// ranges are asked from Cloudflare (only when a request has this header) and kept in this file next to the script for a day;
// after a failed request the script asks again after KASMIN_CLOUDFLARE_RETRY seconds at the earliest.
const KASMIN_CLOUDFLARE_FILE = 'kasmin-setup-cloudflare.php';
const KASMIN_CLOUDFLARE_URL = 'https://api.cloudflare.com/client/v4/ips';
const KASMIN_CLOUDFLARE_TTL = 86400;
const KASMIN_CLOUDFLARE_RETRY = 600;
const KASMIN_CLOUDFLARE_TIMEOUT = 5;
// The PHP extensions of this version, should requirements.json be missing (ks_requirements_spec()).
const KASMIN_EXTENSIONS = ['pdo_mysql', 'intl', 'mbstring', 'openssl', 'zip', 'gd', 'bcmath', 'fileinfo', 'tokenizer', 'xml', 'dom', 'xmlreader', 'ctype', 'json', 'iconv', 'zlib'];
// The download in stages – pieces of 5 MB, 500 entries of the package unpacked (or 500 files checked) per request.
const KASMIN_CHUNK_BYTES = 5242880;
const KASMIN_EXTRACT_BLOCK = 500;
const KASMIN_CHECK_BLOCK = 500;
// Seconds the last page of step 3 counts down before it opens step 4 by itself.
const KASMIN_HANDOVER_SECONDS = 5;
// The state of the set-up between the steps (ks_state_read()); the list of checksums of the files of a package (ZIP way).
const KASMIN_STATE_FILE = 'kasmin-setup-state.php';
const KASMIN_MANIFEST = 'installer/files.sha256';
// Written with .env – while it is there the copy public/setup.php opens nothing, also when .env went missing later
// (e.g. a move of the web space by FTP without hidden files): Kasmin is set up in this folder.
const KASMIN_CONFIGURED_MARKER = 'storage/app/private/kasmin-configured.txt';
// Built into the script of a release by installer/build-setup.php from requirements.json and lang/*/setup.php; null in
// the repository and in the package (public/setup.php reads the files of the code). Keep each on one line.
const KASMIN_BUILT_REQUIREMENTS = null;
const KASMIN_BUILT_TEXTS = null;

// ---------------------------------------------------------------------------------------------------------------
// Shared functions
// ---------------------------------------------------------------------------------------------------------------

/** The database has tables in it – the page shows the note (ks_tables_notice()) and installs on the second click. */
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
    // GitHub counts per hour: a reset further away (a wrong clock of the server) waits an hour, not days.
    throw new KasminRateLimited(min(max($reset, $now + 60), $now + 3600));
}

/** Downloads over HTTPS only – also every redirect – with the certificate checked; at most $timeout seconds. */
function ks_http_get(string $url, int $timeout = 300): string
{
    [$status, $headers, $body] = ks_http_request($url, $timeout);
    ks_check_rate_limit($status, $headers);
    if ($status >= 400) {
        throw new RuntimeException("Download failed ({$status}): {$url}");
    }

    return $body;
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
                $assets[] = ['name' => (string) ($asset['name'] ?? ''), 'browser_download_url' => (string) ($asset['browser_download_url'] ?? ''), 'updated_at' => (string) ($asset['updated_at'] ?? '')];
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
 * @return list<array{tag: string, name: string, date: string, url: string, zip: ?string, sha: ?string, sig: ?string, req: ?string, reqsig: ?string}>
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
        // Outside the development mode only a stable tag vX.Y.Z (as the self-update, Releases) – a tag with a
        // suffix is a pre-release even without the flag of GitHub, and pre-releases are not signed: one published without
        // the flag must not be offered, unsigned, as the newest version.
        if (! $development && preg_match('/^v\d+\.\d+\.\d+$/', $tag) !== 1) {
            continue;
        }
        // Only the files named after the tag (kasmin-<tag>.zip, as the release workflow names them). The signature
        // must name this file, so a package of another (older) version is never accepted under a newer tag – not even when
        // somebody uploaded it, with its valid signature, to the newer release.
        $zip = $sha = $sig = $req = $reqsig = null;
        $date = (string) ($release['published_at'] ?? '');
        $package = KASMIN_DOWNLOAD_PREFIX.$tag.'/'.ks_package_name($tag);
        $requirements = KASMIN_DOWNLOAD_PREFIX.$tag.'/requirements.json';
        foreach ((array) ($release['assets'] ?? []) as $asset) {
            $url = (string) ($asset['browser_download_url'] ?? '');
            if ($url === $package) {
                $zip = $url;
                // The release of a development build stays, only its files are replaced: the date is the one of the package.
                $date = $isDev && ($asset['updated_at'] ?? '') !== '' ? (string) $asset['updated_at'] : $date;
            } elseif ($url === $package.'.sha256') {
                $sha = $url;
            } elseif ($url === $package.'.minisig') {
                $sig = $url;
            } elseif ($url === $requirements) {
                $req = $url; // What this version needs
            } elseif ($url === $requirements.'.minisig') {
                $reqsig = $url;
            }
        }
        $list[] = [
            'tag' => $tag,
            'name' => $development ? substr($tag, 4) : $tag,
            'date' => substr($date, 0, 10),
            'url' => (string) ($release['html_url'] ?? ''),
            'zip' => $zip,
            'sha' => $sha,
            'sig' => $sig,
            'req' => $req,
            'reqsig' => $reqsig,
        ];
    }

    return $development ? $list : array_slice($list, 0, KASMIN_MAX_RELEASES);
}

/**
 * The name a local package (--source: a file or an HTTPS address) must have in its signature – its own file
 * name, as kasmin:release:verify checks it. A package downloaded by hand keeps the name of the release (kasmin-v1.2.0.zip).
 */
function ks_source_name(string $source): string
{
    $path = str_starts_with($source, 'https://') ? (string) parse_url($source, PHP_URL_PATH) : $source;

    return basename(str_replace('\\', '/', $path));
}

/** The file name of the package of the release $tag – the name its signature must give ("file:<name>"). */
function ks_package_name(string $tag): string
{
    return 'kasmin-'.$tag.'.zip';
}

/**
 * $sha: the checksum itself (64 hexadecimal characters), a file or an HTTPS address of a .sha256 file. Without a checksum
 * nothing is installed (0.46.2): a package that cannot be checked could have been changed on its way.
 *
 * Once KASMIN_RELEASE_KEYS holds a public key, $signature (a .minisig file or its HTTPS address) must verify with one
 * of them, and its trusted comment must name $name (the file name of the package: of the release, or of the local --source, ks_source_name(); null: not checked). A
 * package without a signature is only installed with $allowUnsigned (the caller decides with ks_unsigned_allowed()).
 */
function ks_download_and_verify(string $zipUrlOrFile, ?string $sha, string $tmpDir, ?string $signature = null, ?string $name = null, bool $allowUnsigned = false): string
{
    $job = ks_job_new($tmpDir, ['zip' => $zipUrlOrFile, 'sha' => $sha, 'sig' => $signature, 'name' => $name, 'allow_unsigned' => $allowUnsigned]);
    while ($job['phase'] === 'download' || $job['phase'] === 'verify') {
        $job = ks_job_step($job);
    }

    return $tmpDir.'/package.zip';
}

/** Whether the signatures can be checked (ext-sodium, part of PHP since 7.2, but some hosters switch it off). */
function ks_sodium_available(): bool
{
    return function_exists('sodium_crypto_sign_verify_detached') && function_exists('sodium_crypto_generichash_init');
}

/**
 * Whether the release $tag may be installed without a signature after the warning (--allow-unsigned, the box in the
 * form): a release older than KASMIN_SIGNED_SINCE – it was published before the releases were signed – and a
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

/** A development build (dev-<branch>) or a pre-release (vX.Y.Z-suffix) – never signed, only stable releases are. */
function ks_never_signed(string $tag): bool
{
    return preg_match('/^(dev-[0-9A-Za-z._-]+|v\d+\.\d+\.\d+-[0-9A-Za-z.-]+)$/', $tag) === 1;
}

/**
 * How the package of a release is checked – "signed" (checksum and signature), or why it is the checksum only:
 * "development" (a development build dev-<branch>), "prerelease" (vX.Y.Z-suffix), "older" (a release from before the signatures)
 * or "nokey" (this script holds no public key yet, KASMIN_RELEASE_KEYS). The page names it before the download and in the result
 * of step 3.
 *
 * @param  array{tag: string, sig?: ?string}  $release
 */
function ks_signature_kind(array $release): string
{
    $tag = $release['tag'];
    if (str_starts_with($tag, 'dev-')) {
        return 'development';
    }
    if (ks_never_signed($tag)) {
        return 'prerelease';
    }
    if (KASMIN_RELEASE_KEYS === []) {
        return 'nokey';
    }

    return ($release['sig'] ?? null) !== null ? 'signed' : 'older';
}

/**
 * Whether a package of this kind (ks_signature_kind()) is installed only after the person confirmed that it is not
 * signed – a development build, a pre-release or an older release; never silently.
 */
function ks_needs_unsigned_confirmation(string $kind): bool
{
    return in_array($kind, ['development', 'prerelease', 'older'], true);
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
 * Verifies the minisign signature $text of $file (https://jedisct1.github.io/minisign/) with one of $keys (default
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
 * The entries of the target folder that may stay: this script and its code file ($keep), what hosters put into a new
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
    $allowed = array_merge(KASMIN_TOLERATED, $keep, [KASMIN_CODE_FILE, KASMIN_CLOUDFLARE_FILE, KASMIN_DB_TESTS_FILE, KASMIN_STATE_FILE]); // files of this script
    $foreign = array_values(array_filter($entries, static fn ($e): bool => ! in_array($e, $allowed, true) && ! str_starts_with((string) $e, KASMIN_WORK_PREFIX)));
    if ($foreign !== []) {
        $list = implode(', ', array_slice($foreign, 0, 10)).(count($foreign) > 10 ? ', …' : '');
        throw new RuntimeException("The folder is not empty: {$target} contains {$list}. Kasmin is unpacked only into an empty folder (besides the set-up script) – create a new, empty folder for the domain and upload the script there, or delete these files via FTP. / Der Ordner ist nicht leer: {$target} enthält {$list}. Kasmin wird nur in einen leeren Ordner entpackt (außer dem Setup-Skript) – legen Sie einen neuen, leeren Ordner für die Domain an und laden Sie das Skript dorthin hoch, oder löschen Sie diese Dateien per FTP.");
    }

    return array_map('strval', $entries);
}

/**
 * Unpacks the package into $target (also the folder of this script). The ZIP is first unpacked into $staging (a working
 * folder inside $target, so that moving is only renaming), then every entry of its top level is moved into $target – the
 * .htaccess first, so that from the moment the other files arrive nothing outside public/ is delivered. The package contains
 * no file at its top level that the folder may already hold (the script itself is in installer/), except .htaccess: one the
 * hoster put there (e.g. the PHP version) is kept on top of Kasmin's rules (ks_merge_htaccess()).
 *
 * @param  list<string>  $keep  this script and other files that may be in $target (ks_check_target())
 */
function ks_extract(string $zipFile, string $target, ?string $staging = null, array $keep = []): void
{
    ks_check_collisions(ks_package_names($zipFile), $target, $keep);
    $staging ??= $target.'/'.KASMIN_WORK_PREFIX.bin2hex(random_bytes(8)).'/unpack';
    @mkdir($staging, 0755, true);
    $zip = new ZipArchive;
    if ($zip->open($zipFile) !== true || ! $zip->extractTo($staging)) {
        throw new RuntimeException('The package cannot be unpacked.');
    }
    $zip->close();
    ks_move_unpacked($staging, $target);
}

/**
 * A .htaccess the hoster put into the folder (e.g. "AddHandler php83-cgi .php" for the PHP version) and the one of Kasmin
 * – without the line "kasmin-managed", so that an update of Kasmin never replaces the file and drops the lines of the
 * hoster (WebProtection::replaceRoot()).
 *
 * Kasmin's rules first, and the mod_rewrite lines of the old file are switched off (made comments). Rules of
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
 * The connection to the database of the form (ks_test_database(), ks_database_tables()). PDO splits its DSN
 * at ";" and a later key wins – a database name "kasmin;host=203.0.113.66" (or a socket path with ";host=…") checked as local
 * would connect to that host instead, without the access code. Kasmin's own connection (Laravel) builds its DSN the same way,
 * so such a value is refused, never escaped.
 *
 * @param  array<string, string>  $db
 */
function ks_database_connect(array $db, ?string $address = null): PDO
{
    foreach (['host' => $db['host'], 'name' => $db['name'], 'ca' => (string) ($db['ca'] ?? '')] as $field => $value) {
        if (str_contains($value, ';')) {
            throw new RuntimeException("The database {$field} must not contain a semicolon (;). / Der Datenbank-".($field === 'host' ? 'Server' : 'Name').' darf keinen Strichpunkt (;) enthalten.');
        }
    }
    // A path is a Unix socket of a database on this server.
    $dsn = str_starts_with($db['host'], '/')
        ? sprintf('mysql:unix_socket=%s;dbname=%s;charset=utf8mb4', $db['host'], $db['name'])
        : sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $address ?? $db['host'], (int) $db['port'], $db['name']);

    // An encrypted connection (TLS) where it was chosen, with the certificate of the server checked.
    return new PDO($dsn, $db['user'], $db['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 10] + ks_database_tls_options($db));
}

/**
 * $address: connect to this address instead of resolving the host name again – the address that ks_database_locality()
 * found local. Otherwise a name whose DNS answer changes between the check and the connection (DNS rebinding) could pass the
 * check with a local address and then lead to a database on the internet.
 *
 * @param  array<string, string>  $db
 * @return array{0: string, 1: string} kind and version of the server (step 3 checks the chosen version against it)
 */
function ks_test_database(array $db, ?string $address = null): array
{
    $pdo = ks_database_connect($db, $address); // refuses a ";" in host or name
    if (($db['tls'] ?? 'none') === 'tls') {
        // The server must really encrypt – a server without TLS would otherwise answer unencrypted.
        $cipher = $pdo->query("show session status like 'Ssl_cipher'");
        $row = $cipher !== false ? $cipher->fetch(PDO::FETCH_NUM) : false;
        if (! is_array($row) || trim((string) ($row[1] ?? '')) === '') {
            throw new RuntimeException('The database server did not set up an encrypted connection (TLS). Choose "no encryption" or ask your hoster whether the server offers TLS. / Der Datenbankserver hat keine verschlüsselte Verbindung (TLS) aufgebaut. Wählen Sie „keine Verschlüsselung“ oder fragen Sie Ihr Hosting, ob der Server TLS anbietet.');
        }
    }

    return ks_check_database_server($pdo);
}

/**
 * What is wrong with the database in plain words – user or password, the name, a server that does not answer – and below it the message of the server, for
 * the hoster. Other errors, also the ones of this script, stay as they are.
 */
function ks_database_problem(Throwable $e, string $lang): string
{
    $code = $e instanceof PDOException && preg_match('/\[(\d{4})\]/', $e->getMessage(), $m) === 1 ? $m[1] : '';
    $wrong = match ($code) {
        '1045', '1698' => 'login', '1044', '1049' => 'name', '2002', '2003', '2005' => 'server', default => null,
    };

    return $wrong === null ? $e->getMessage() : ks_t('step2.wrong.'.$wrong, $lang)."\n\n".ks_t('step2.wrong.message', $lang, ['message' => $e->getMessage()]);
}

/** Whether a prefix of the tables can be used ("" is no prefix); the same rule as App\Support\Schema\Tables::validPrefix(). */
function ks_valid_prefix(string $prefix): bool
{
    return $prefix === '' || preg_match('/^[a-z_][a-z0-9_]{0,'.(KASMIN_MAX_PREFIX - 1).'}$/D', $prefix) === 1; // D: no line break before the end
}

/**
 * The tables that are in the database already (base tables, sorted) – of other applications, or of an earlier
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
 * The note before the installation into a database that is not empty – which tables are there, what Kasmin does with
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
        // The way back when it is the installation that is meant (a prefix entered by mistake).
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
 * Refuses a value that Kasmin would not read back from .env exactly as it was entered: a control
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
 * What to do about a value that ks_check_env_values() refuses: the values of the database are set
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
 * knows it. Returns the token. The mail server is asked by /install only.
 *
 * @param  array<string, string>  $db
 */
function ks_write_env(string $target, array $db, string $appUrl, bool $disclaimer = false): string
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
        // A Unix socket (a path) goes to DB_SOCKET, which Laravel uses instead of the host.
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
    // Kasmin was set up by this script (the prefix of the tables was chosen here, /install does not show it again);
    // removed after the installation with the other lines of the script (InstallMail::forgetEnv()).
    $values['KASMIN_SETUP'] = 'script';
    // The disclaimer was confirmed in step 1 of the page – /install stores it with the first administrator.
    if ($disclaimer) {
        $values['KASMIN_DISCLAIMER_ACCEPTED'] = (string) time();
    }
    if (str_starts_with($db['host'], '/')) {
        $values['DB_SOCKET'] = $db['host'];
    }
    // The encrypted connection to the database (config/database.php reads DB_SSL and MYSQL_ATTR_SSL_CA).
    if (($db['tls'] ?? 'none') === 'tls') {
        $values['DB_SSL'] = 'tls';
        if (trim((string) ($db['ca'] ?? '')) !== '') {
            $values['MYSQL_ATTR_SSL_CA'] = trim((string) $db['ca']);
        }
    }
    // The prefix of the tables – also an empty one: then /install shows "no prefix" and does not propose kasmin_.
    if (array_key_exists('prefix', $db)) {
        if (! ks_valid_prefix($db['prefix'])) {
            throw new RuntimeException('The prefix of the tables may only contain a–z, 0–9 and "_" (at most '.KASMIN_MAX_PREFIX.' characters, not starting with a digit). / Der Präfix der Tabellen darf nur a–z, 0–9 und „_“ enthalten (höchstens '.KASMIN_MAX_PREFIX.' Zeichen, nicht mit einer Ziffer am Anfang).');
        }
        $values['DB_PREFIX'] = $db['prefix'];
    }
    $entered = array_intersect_key($values, array_flip(KASMIN_ENTERED_ENV)); // what was entered, not "false" of APP_DEBUG
    ks_check_env_values($entered);
    foreach ($values as $key => $value) {
        $line = $key.'='.(preg_match('/[\s#"\'\\\\$]/', $value) ? '"'.addcslashes($value, '"\\$').'"' : $value);
        $pattern = '/^#?\s*'.preg_quote($key, '/').'=.*$/m';
        // A callback, not a replacement string: there "\\" and "$1" are special, and a password with a backslash wrote a
        // .env that Kasmin cannot read.
        $env = preg_match($pattern, $env) ? (string) preg_replace_callback($pattern, static fn (): string => $line, $env, 1) : $env."\n".$line;
    }
    file_put_contents($target.'/.env', $env);
    @chmod($target.'/.env', 0600);
    // The mark that Kasmin is set up here (ks_setup_locked()), in storage/, which an update never replaces.
    @mkdir(dirname($target.'/'.KASMIN_CONFIGURED_MARKER), 0700, true);
    @file_put_contents($target.'/'.KASMIN_CONFIGURED_MARKER, 'Kasmin was set up in this folder on '.gmdate('Y-m-d H:i').' UTC. While this file exists, public/setup.php opens nothing.'."\n");

    return $token;
}

/**
 * Returns the one-time token of the web installer. $keep: files that may be in $target (the script itself, when it unpacks
 * Kasmin into its own folder). Download and unpacking happen in a working folder in $target that is removed at the end, also
 * after an error – nothing is left in the temporary folder of the server. The same stages as the page (ks_job_step()), one
 * after the other; the mail server is asked by /install only.
 *
 * @param  array<string, string>  $db
 * @param  list<string>  $keep
 * @param  ?string  $address  the database server is tested at this address (ks_test_database())
 * @param  ?string  $signature  the .minisig of the package (ks_verify_package()); $name the file name it must name
 */
function ks_install(string $source, ?string $sha, string $target, array $db, string $appUrl, array $keep = [], ?string $address = null,
    ?string $signature = null, ?string $name = null, bool $allowUnsigned = false): string
{
    // Before the database is asked or anything downloaded (ks_write_env() checks all values again).
    ks_check_env_values(array_combine(KASMIN_ENTERED_ENV, [$appUrl, $db['driver'], $db['host'], $db['port'], $db['name'], $db['user'], $db['password']]));
    if (! ks_valid_prefix($db['prefix'] ?? '')) {
        throw new RuntimeException('The prefix of the tables may only contain a–z, 0–9 and "_" (at most '.KASMIN_MAX_PREFIX.' characters, not starting with a digit). / Der Präfix der Tabellen darf nur a–z, 0–9 und „_“ enthalten (höchstens '.KASMIN_MAX_PREFIX.' Zeichen, nicht mit einer Ziffer am Anfang).');
    }
    ks_check_target($target, $keep);
    @mkdir($target, 0755, true);
    ks_remove_old_work($target, 600);
    $work = $target.'/'.KASMIN_WORK_PREFIX.bin2hex(random_bytes(8));
    if (! @mkdir($work, 0700)) {
        throw new RuntimeException("The folder {$target} cannot be written. / Der Ordner {$target} ist nicht beschreibbar.");
    }
    try {
        ks_test_database($db, $address);
        $job = ks_job_new($work, ['zip' => $source, 'sha' => $sha, 'sig' => $signature, 'name' => $name, 'allow_unsigned' => $allowUnsigned]) + ['target' => $target, 'keep' => $keep];
        while ($job['phase'] !== 'unpacked') {
            $job = ks_job_step($job);
        }
        ks_move_unpacked($work.'/unpack', $target);

        return ks_write_env($target, $db, $appUrl);
    } finally {
        ks_remove_tree($work);
    }
}

/** Working folders of an earlier call that was stopped (e.g. by the time limit of PHP) and is not going on any more. */
function ks_remove_old_work(string $target, int $age = 86400): void
{
    foreach ((array) glob($target.'/'.KASMIN_WORK_PREFIX.'*', GLOB_ONLYDIR) as $old) {
        if (is_string($old) && (int) @filemtime($old) < time() - $age) {
            ks_remove_tree($old);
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

    // Opened in the browser, the file says that it can only be read via FTP (ks_code_file_page()) – never the code.
    return "<?php http_response_code(403); header('Content-Type: text/html; charset=utf-8'); echo ".var_export(ks_code_file_page(), true)."; exit; /* Kasmin set-up – read this file via FTP.\n"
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
 * other wrong code waiting and fewer than KASMIN_CODE_MAX_WAITING wrong codes wait in all; any other is answered at once.
 * Who types a wrong code and tries again still waits a little longer each time.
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
 * Counts a test of the database without the access code for the address $client and says whether it may run. Without the
 * code the page tests the database a visitor names (only a local one) – a stranger could otherwise try passwords of the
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
        // The limit of the address and the one of all addresses together – the later end counts.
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
        $content = '<?php exit; /* Kasmin set-up – tests of the database without the access code (at most '.KASMIN_DB_TESTS.' in '.(KASMIN_DB_TESTS_WINDOW / 60)." minutes per address).\n";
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
 * The part of an address that one visitor has – an IPv4 address, of an IPv6 address its network (/64: the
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

/** The message when the tests of the database are used up – when the next one may run, in the time of the server. */
function ks_database_tests_message(int $until, string $lang, ?int $now = null): string
{
    $minutes = max(1, (int) ceil(($until - ($now ?? time())) / 60));
    $time = date('H:i', $until);

    return $lang === 'en'
        ? 'Too many tests of the database: at most '.KASMIN_DB_TESTS.' within '.(KASMIN_DB_TESTS_WINDOW / 60).' minutes without the access code ('.KASMIN_DB_TESTS_TOTAL." from all addresses together). Please check the data and try again from {$time} (in {$minutes} min.) – or enter the access code (file ".KASMIN_CODE_FILE.' next to this script, via FTP); with it there is no limit.'
        : 'Zu viele Tests der Datenbank: höchstens '.KASMIN_DB_TESTS.' innerhalb von '.(KASMIN_DB_TESTS_WINDOW / 60).' Minuten ohne Zugangscode ('.KASMIN_DB_TESTS_TOTAL." von allen Adressen zusammen). Bitte prüfen Sie die Daten und versuchen Sie es ab {$time} Uhr wieder (in {$minutes} Min.) – oder geben Sie den Zugangscode ein (Datei ".KASMIN_CODE_FILE.' neben diesem Skript, per FTP); damit gibt es keine Grenze.';
}

/**
 * Opens the session of the browser after the right access code: for KASMIN_UNLOCK_TTL seconds,
 * and only for this code – a hash of it, not the code itself. A new code (kasmin-setup-code.php deleted via FTP) closes the
 * pages opened with the old one.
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
 * Also in the first 60 minutes after the upload ($window), when the page installs without the code with a local database –
 * Only once that database answered (ks_database_checked()); the page passes $window = false before.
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
 * Whether the database was checked in this session (ks_mark_database_checked()) – within the 60 minutes after the upload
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
 * The database answered (ks_test_database()); valid for the rest of the 60 minutes after the upload ($window seconds).
 *
 * @param  array<string, mixed>  $session
 */
function ks_mark_database_checked(array &$session, int $window, ?int $now = null): void
{
    $session['kasmin_db_checked'] = ($now ?? time()) + max(0, $window);
}

/**
 * The release to install: the one with the tag $tag, or the newest one with a package when $tag is empty (the form in the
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
 * Seconds left of the time after the upload in which a local database needs no access code: KASMIN_UPLOAD_WINDOW after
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
 * The kind of an IP address: "loopback" (127.0.0.0/8, ::1), "private" (10/8, 172.16/12, 192.168/16, fc00::/7),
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

/** Whether an IP address lies in a range "address/bits". */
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
 * The ranges of an answer of Cloudflare's API (the same rules as Kasmin's CloudflareIps): only ranges, none wider than /8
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
 * The address ranges of Cloudflare: from the file next to the script while it is younger than a day, else asked from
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
 * The address a wrong access code is counted for: the address of the connection – or, for a request from an address range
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
 * Every IPv4 and IPv6 address of a host name: gethostbynamel() (also the file /etc/hosts) and the A and AAAA records of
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
 * The addresses of this web server: SERVER_ADDR (LOCAL_ADDR on IIS) and the addresses of the name of the computer
 * (gethostname()). Never those of the host name of the site (HTTP_HOST): whoever calls the page chooses
 * the Host header, and whoever owns a domain chooses its addresses – a name of the caller that leads both to this server and
 * to a database of their own would have made that database "own" on a server that answers for any host name (a VPS, a
 * default virtual host).
 *
 * Also the addresses of the network interfaces of this computer (ks_interface_addresses()) – a web server behind a
 * proxy or with several addresses sees only one of them in SERVER_ADDR.
 *
 * @param  array<string, mixed>  $server  $_SERVER
 * @param  (callable(string): list<string>)|null  $resolve  ks_resolve(); for tests
 * @param  (callable(): mixed)|null  $interfaces  net_get_interfaces(); for tests
 * @return list<string>
 */
function ks_own_addresses(array $server, ?callable $resolve = null, ?string $hostname = null, ?callable $interfaces = null): array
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
    $own = array_merge($own, ks_interface_addresses($interfaces));

    return array_values(array_unique($own));
}

/**
 * The IPv4 and IPv6 addresses of the network interfaces of this computer (net_get_interfaces(), PHP 7.3+). Many
 * hosters switch the function off (disable_functions) – then, and on any error, the list is empty and only SERVER_ADDR and the
 * name of the computer count.
 *
 * @param  (callable(): mixed)|null  $interfaces  for tests; the answer has the form of net_get_interfaces()
 * @return list<string>
 */
function ks_interface_addresses(?callable $interfaces = null): array
{
    if ($interfaces === null) {
        if (! function_exists('net_get_interfaces')) {
            return [];
        }
        $interfaces = 'net_get_interfaces';
    }
    try {
        $answer = @$interfaces();
    } catch (Throwable) {
        return [];
    }
    $addresses = [];
    foreach (is_array($answer) ? $answer : [] as $interface) {
        foreach (is_array($interface) && is_array($interface['unicast'] ?? null) ? $interface['unicast'] : [] as $unicast) {
            $address = is_array($unicast) ? ($unicast['address'] ?? null) : null;
            if (is_string($address) && ks_address_class($address) !== null) {
                $addresses[] = ks_normal_address($address);
            }
        }
    }

    return array_values(array_unique($addresses));
}

/**
 * Whether a host name or an address is this computer – localhost, a loopback address (127.0.0.0/8, ::1) or an address
 * of $own (ks_own_addresses()); a name only when it resolves and every one of its addresses is. A name behind a proxy (e.g. the
 * domain of the site behind Cloudflare) resolves to the proxy, not to this computer, and so is not this server.
 *
 * @param  list<string>  $own
 * @param  (callable(string): list<string>)|null  $resolve  ks_resolve(); for tests
 */
function ks_is_this_server(string $host, array $own, ?callable $resolve = null): bool
{
    $host = strtolower(rtrim(trim($host, " []\t"), '.'));
    if ($host === '') {
        return false;
    }
    if ($host === 'localhost' || str_ends_with($host, '.localhost')) {
        return true;
    }
    $addresses = ks_address_class($host) !== null ? [$host] : ($resolve ?? 'ks_resolve')($host);
    $own = array_map('ks_normal_address', $own);
    foreach ($addresses as $address) {
        if (ks_address_class($address) !== 'loopback' && ! in_array(ks_normal_address($address), $own, true)) {
            return false;
        }
    }

    return $addresses !== [];
}

/**
 * Whether the database host is local, so that the script may install without the access code in the first hour after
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
 * Why the database needs the access code, in plain words for the page: which host, which addresses, why that is a risk,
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

/** Why the access code is needed when the 60 minutes after the upload are over; $uploaded: modification time of the script. */
function ks_window_message(string $lang, ?int $uploaded = null): string
{
    $at = $uploaded === null ? '' : ' ('.date('d.m.Y H:i', $uploaded).')';

    return $lang === 'en'
        ? "This script was uploaded more than 60 minutes ago{$at}, so it needs the access code. Only in the first 60 minutes after the upload does it install without the code (and only with a local database): the longer a set-up page is reachable, the likelier a stranger finds it.\n\nEither upload kasmin-setup.php again – the 60 minutes start again –, or enter the access code. It is in the file ".KASMIN_CODE_FILE.' in this folder, next to the script; read it with an FTP(S) program or the file manager of your hoster (opened in the browser, the file shows nothing).'
        : "Dieses Skript wurde vor mehr als 60 Minuten hochgeladen{$at}, deshalb braucht es den Zugangscode. Nur in den ersten 60 Minuten nach dem Hochladen installiert es ohne Code (und nur mit einer lokalen Datenbank): Je länger eine Einrichtungsseite erreichbar ist, desto eher findet sie eine fremde Person.\n\nLaden Sie kasmin-setup.php entweder erneut hoch – die 60 Minuten beginnen von vorn –, oder geben Sie den Zugangscode ein. Er steht in der Datei ".KASMIN_CODE_FILE.' in diesem Ordner, neben dem Skript; lesen Sie sie mit einem FTP(S)-Programm oder dem Dateimanager Ihres Hostings (im Browser geöffnet zeigt die Datei nichts).';
}

/**
 * The path of the folder of the script in the address, e.g. "/kasmin" for https://example.org/kasmin/kasmin-setup.php;
 * "" when the script is at the top of the domain. Kasmin needs a domain or subdomain of its own: in a folder below another
 * address its pages would not be found.
 */
function ks_subfolder(string $scriptName): string
{
    $dir = str_replace('\\', '/', dirname('/'.ltrim($scriptName, '/')));

    return rtrim($dir === '.' ? '' : $dir, '/');
}

/**
 * Whether the web server ignores .htaccess files, from SERVER_SOFTWARE: nginx, Caddy, lighttpd, IIS and the development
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
 * The address of the installation as this page was opened: scheme and host with the port – Kasmin needs a domain of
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
 * Why an address cannot be the public address of the installation, or null – the rules of App\Support\System\PublicUrl:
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
        return $lang === 'en' ? 'Enter the address of the installation, e.g. https://club.example.org – without a folder, user, ? or #.'
            : 'Geben Sie die Adresse der Installation ein, z. B. https://verein.example.org – ohne Ordner, Benutzer, ? oder #.';
    }
    if (strtolower($parts['scheme']) !== 'https' && preg_match('/^(localhost|127\.\d+\.\d+\.\d+|\[::1\]|[a-z0-9.-]+\.localhost)$/i', $parts['host']) !== 1) {
        return $lang === 'en' ? 'The address must start with https:// (http:// only for localhost). Set up a certificate for the domain at your hoster first (e.g. Let\'s Encrypt), then open this page with https://.'
            : 'Die Adresse muss mit https:// beginnen (http:// nur für localhost). Richten Sie zuerst beim Hoster ein Zertifikat für die Domain ein (z. B. Let\'s Encrypt) und öffnen Sie diese Seite dann mit https://.';
    }

    return null;
}

/**
 * The page after unpacking hands the one-time token over to /install: a form that sends it with POST to /install/handover,
 * which keeps it in the session and opens /install – the token is never part of an address, so it is neither in the access
 * log of the web server nor in the history of the browser or a Referer. JavaScript counts down visibly and then sends the
 * form; the button sends it at once (and is the only way without JavaScript). Screen readers hear the countdown once (the
 * live region), not every second.
 */
function ks_handover_form(string $appUrl, string $token, string $lang): string
{
    $h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES);
    $t = static fn (string $key): string => ks_t($key, $lang, ['seconds' => KASMIN_HANDOVER_SECONDS]);

    return '<form method="post" action="'.$h(rtrim($appUrl, '/').'/install/handover').'" id="handover">'
        .'<input type="hidden" name="token" value="'.$h($token).'">'
        .'<input type="hidden" name="lang" value="'.($lang === 'en' ? 'en' : 'de').'">'
        .'<p id="countdown" aria-hidden="true" data-seconds="'.KASMIN_HANDOVER_SECONDS.'" data-many="'.$h(ks_t('done.countdown', $lang)).'" data-one="'.$h(ks_t('done.countdown_one', $lang)).'" hidden></p>'
        .'<p id="countdown-announce" class="sr-only" role="status" data-text="'.$h($t('done.countdown_announce')).'"></p>'
        .'<button type="submit">'.$h($t('common.next')).'</button>'
        .'</form><script>(function () {'
        .'var form = document.getElementById("handover"), line = document.getElementById("countdown"), say = document.getElementById("countdown-announce"), left = Number(line.dataset.seconds), timer;'
        .'function show() { line.textContent = (left === 1 ? line.dataset.one : line.dataset.many).replace(":seconds", left); }'
        .'line.hidden = false; show();'
        .'setTimeout(function () { say.textContent = say.dataset.text; }, 100);'
        .'form.addEventListener("submit", function () { clearInterval(timer); });'
        .'timer = setInterval(function () { left -= 1; if (left > 0) { show(); return; } clearInterval(timer); document.getElementById("handover").submit(); }, 1000);'
        .'form.querySelector("button").focus();'
        .'})();</script>';
}

/**
 * After the installation: deletes the access code file and this script – in the folder of Kasmin the .htaccess passes
 * every request to public/ anyway, so they could not be called any more. Returns the files that could not be deleted (the page
 * asks to delete them via FTP).
 *
 * @return list<string>
 */
function ks_cleanup(string $dir, string $script): array
{
    $left = [];
    foreach ([$dir.'/'.KASMIN_CODE_FILE, $dir.'/'.KASMIN_CLOUDFLARE_FILE, $dir.'/'.KASMIN_DB_TESTS_FILE, $dir.'/'.KASMIN_STATE_FILE, $script] as $file) {
        if (is_file($file) && ! @unlink($file)) {
            $left[] = basename($file);
        }
    }

    return $left;
}

// ---------------------------------------------------------------------------------------------------------------
// Texts, requirements, steps and the download in stages
// ---------------------------------------------------------------------------------------------------------------

/**
 * The texts of the pages, from lang/<de|en>/setup.php – built into the script of a release (installer/build-setup.php
 * writes them into KASMIN_BUILT_TEXTS), read from the files of the code otherwise (the copy public/setup.php in the package and
 * the repository). Without either the key is shown.
 *
 * @return array<string, mixed>
 */
function ks_texts(string $lang): array
{
    static $cache = [];
    $lang = $lang === 'en' ? 'en' : 'de';
    if (isset($cache[$lang])) {
        return $cache[$lang];
    }
    $built = KASMIN_BUILT_TEXTS;
    if (is_array($built) && is_array($built[$lang] ?? null)) {
        return $cache[$lang] = $built[$lang];
    }
    $file = dirname(__DIR__).'/lang/'.$lang.'/setup.php';
    $texts = is_file($file) ? include $file : [];

    return $cache[$lang] = is_array($texts) ? $texts : [];
}

/**
 * A text of ks_texts() by its dotted key (steps.1.title), with :name replaced.
 *
 * @param  array<string, string|int>  $replace
 */
function ks_t(string $key, string $lang, array $replace = []): string
{
    $value = ks_texts($lang);
    foreach (explode('.', $key) as $part) {
        $value = is_array($value) ? ($value[$part] ?? null) : null;
    }
    $text = is_string($value) ? $value : $key;
    foreach ($replace as $name => $with) {
        $text = str_replace(':'.$name, (string) $with, $text);
    }

    return $text;
}

/**
 * A page of the documentation on the website (kasmin.org), in the language of the page and of the chosen version – X.Y.Z
 * for a release vX.Y.Z, "dev" for a development build or a pre-release, "latest" (the newest release) before a version is chosen.
 */
function ks_docs_url(string $page, string $lang, ?string $tag = null): string
{
    $version = 'latest';
    if ($tag !== null && $tag !== '') {
        $version = preg_match('/^v(\d+\.\d+\.\d+)$/', $tag, $m) === 1 ? $m[1] : 'dev';
    }

    return 'https://www.kasmin.org/'.($lang === 'de' ? 'de/' : '').'docs/'.$version.'/'.trim($page, '/').'/';
}

/**
 * What this version of Kasmin needs from the server – one source, requirements.json in the root of the code. Built into
 * the script of a release (KASMIN_BUILT_REQUIREMENTS), read from the code otherwise; the values of before as the last resort.
 *
 * @return array{php: string, extensions: list<string>, database: array<string, string>}
 */
function ks_requirements_spec(): array
{
    $data = KASMIN_BUILT_REQUIREMENTS;
    if (! is_array($data)) {
        $file = dirname(__DIR__).'/requirements.json';
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    }

    return ks_normal_requirements(is_array($data) ? $data : []);
}

/**
 * The fields of a requirements.json the script uses; what is missing or not a string has the value of this version.
 *
 * @param  array<mixed>  $data
 * @return array{php: string, extensions: list<string>, database: array<string, string>}
 */
function ks_normal_requirements(array $data): array
{
    $extensions = array_values(array_filter((array) ($data['extensions'] ?? []), static fn ($e): bool => is_string($e) && preg_match('/^[a-z0-9_]+$/', $e) === 1));
    $database = array_filter((array) ($data['database'] ?? []), static fn ($v, $k): bool => is_string($k) && is_string($v) && preg_match('/^\d+(\.\d+)*$/', $v) === 1, ARRAY_FILTER_USE_BOTH);

    return [
        'php' => is_string($data['php'] ?? null) && preg_match('/^\d+\.\d+(\.\d+)?$/', $data['php']) === 1 ? $data['php'] : KASMIN_MIN_PHP,
        'extensions' => $extensions !== [] ? $extensions : KASMIN_EXTENSIONS,
        'database' => ['mariadb' => $database['mariadb'] ?? KASMIN_MIN_MARIADB, 'mysql' => $database['mysql'] ?? KASMIN_MIN_MYSQL],
    ];
}

/**
 * requirements.json as a release publishes it: with its version – and, for the versions before "minimum_from", a line among the
 * extensions. Up to 0.65 the update in Kasmin knows no "minimum_from", but asks for every entry of "extensions" whether PHP
 * has it; this one is never there, so it refuses the update and shows the line. Later versions and this script leave out what is
 * no name of an extension (ks_normal_requirements()).
 *
 * @param  array<string, mixed>  $requirements  requirements.json of the code
 * @return array<string, mixed>
 */
function ks_published_requirements(array $requirements, string $version): array
{
    $from = $requirements['minimum_from'] ?? null;
    if (is_string($from) && preg_match('/^(\d+\.\d+)\.\d+$/', $from, $m) === 1) {
        $requirements['extensions'] = [...(array) ($requirements['extensions'] ?? []), 'Kasmin '.$m[1].' needs a new installation, see docs/installation/upgrading.md'];
    }

    return ['version' => $version] + $requirements;
}

/**
 * Step 1: what the server must offer – PHP, its extensions (of Kasmin and of this script: zip, HTTPS downloads, sodium for the
 * signatures, json) and the folder to write to. Each check has a group for the compact list of the page (ks_requirements_groups()).
 *
 * @param  array{php: string, extensions: list<string>, database: array<string, string>}|null  $spec
 * @param  string  $lang  of the labels: that of the page; English on the command line
 * @return list<array{group: string, label: string, ok: bool}>
 */
function ks_requirements(string $target, ?array $spec = null, ?callable $loaded = null, string $lang = 'en'): array
{
    $spec ??= ks_requirements_spec();
    $loaded ??= 'extension_loaded';
    $checks = [['group' => 'php', 'label' => 'PHP >= '.$spec['php'].' ('.PHP_VERSION.')', 'ok' => version_compare(PHP_VERSION, $spec['php'], '>=')]];
    foreach (array_unique([...$spec['extensions'], 'zip', 'json']) as $ext) {
        $checks[] = ['group' => 'extensions', 'label' => ks_t('step1.extension', $lang, ['name' => $ext]), 'ok' => (bool) $loaded($ext)];
    }
    if (KASMIN_RELEASE_KEYS !== []) {
        $checks[] = ['group' => 'extensions', 'label' => ks_t('step1.extension_sodium', $lang), 'ok' => ks_sodium_available()];
    }
    $checks[] = ['group' => 'extensions', 'label' => ks_t('step1.downloads', $lang), 'ok' => function_exists('curl_init') || (bool) ini_get('allow_url_fopen')];
    $parent = is_dir($target) ? $target : dirname($target);
    $checks[] = ['group' => 'writable', 'label' => 'writable: '.$parent, 'ok' => is_writable($parent)];

    return $checks;
}

/**
 * The checks of ks_requirements() by group, for the compact list: PHP, the extensions (details to open), the folder.
 *
 * @param  list<array{group: string, label: string, ok: bool}>  $checks
 * @return array<string, array{ok: bool, items: list<array{group: string, label: string, ok: bool}>}>
 */
function ks_requirements_groups(array $checks): array
{
    $groups = [];
    foreach ($checks as $check) {
        $groups[$check['group']]['items'][] = $check;
        $groups[$check['group']]['ok'] = ($groups[$check['group']]['ok'] ?? true) && $check['ok'];
    }

    return $groups;
}

/**
 * What keeps the server from running the release $spec: PHP, extensions and – once step 2 knows it – the database
 * server ([kind, version] of ks_test_database()). Empty: it fits. Messages in the language of the page.
 *
 * @param  array{php: string, extensions: list<string>, database: array<string, string>}  $spec
 * @param  array{0: string, 1: string}|null  $server
 * @return list<string>
 */
function ks_release_problems(array $spec, ?array $server, string $lang, ?callable $loaded = null): array
{
    $loaded ??= 'extension_loaded';
    $problems = [];
    if (version_compare(PHP_VERSION, $spec['php'], '<')) {
        $problems[] = ks_t('version.needs_php', $lang, ['needed' => $spec['php'], 'have' => PHP_VERSION]);
    }
    $missing = array_values(array_filter($spec['extensions'], static fn (string $ext): bool => ! $loaded($ext)));
    if ($missing !== []) {
        $problems[] = ks_t('version.needs_extensions', $lang, ['list' => implode(', ', $missing)]);
    }
    if ($server !== null) {
        [$kind, $version] = $server;
        $minimum = $spec['database'][strtolower($kind)] ?? null;
        if ($minimum !== null && version_compare($version, $minimum, '<')) {
            $problems[] = ks_t('version.needs_database', $lang, ['server' => $kind.' '.$version, 'needed' => $kind.' '.$minimum]);
        }
    }

    return $problems;
}

/**
 * The requirements.json of a release (an asset of the release, as the package). Once KASMIN_RELEASE_KEYS
 * holds a key, the file counts only with a valid signature (requirements.json is signed) – a file without one, or
 * with one that does not verify, is ignored (fail closed), except for a development build or a pre-release, which are never
 * signed. A release without the file, or whose file is ignored or cannot be read, is checked with the requirements of this
 * script (null). $keys: the public keys (tests), KASMIN_RELEASE_KEYS by default.
 *
 * @param  array{tag: string, req?: ?string, reqsig?: ?string}  $release
 * @param  (callable(string): string)|null  $get
 * @param  array<string, string>|null  $keys
 * @return array{php: string, extensions: list<string>, database: array<string, string>}|null
 */
function ks_release_requirements(array $release, ?callable $get = null, ?array $keys = null): ?array
{
    $url = $release['req'] ?? null;
    if (! is_string($url) || $url !== KASMIN_DOWNLOAD_PREFIX.$release['tag'].'/requirements.json') {
        return null;
    }
    $keys ??= KASMIN_RELEASE_KEYS;
    $signed = $keys !== [] && ! ks_never_signed($release['tag']);
    $sig = $release['reqsig'] ?? null;
    if ($signed && $sig !== $url.'.minisig') {
        return null; // a key is configured, the file has no signature: its own requirements count
    }
    $get ??= static fn (string $u): string => ks_http_get($u, 15);
    try {
        $text = $get($url);
        if ($signed) {
            $file = tempnam(sys_get_temp_dir(), 'ksreq');
            try {
                file_put_contents((string) $file, $text);
                ks_minisign_verify((string) $file, $get($url.'.minisig'), 'requirements.json', $keys);
            } finally {
                @unlink((string) $file);
            }
        }
        $data = json_decode($text, true);
        // The signature names only the file (requirements.json) – the version in it must be the one of the release,
        // so that the file of another release is not taken for this one.
        if (is_array($data) && isset($data['version']) && (! is_scalar($data['version']) || (string) $data['version'] !== ltrim($release['tag'], 'v'))) {
            return null;
        }

        return is_array($data) ? ks_normal_requirements($data) : null;
    } catch (Throwable) {
        return null;
    }
}

/**
 * The steps of the whole installation – 1–3 in this script, 4–7 in the web installer (/install) – and which of them may be
 * opened: every step whose steps before are done (back at any time, forward only after a valid step).
 *
 * @param  list<int>  $done  the steps that were checked and are valid
 */
function ks_step_allowed(int $step, array $done): bool
{
    for ($i = 1; $i < $step; $i++) {
        if (! in_array($i, $done, true)) {
            return false;
        }
    }

    return $step >= 1 && $step <= 3;
}

/**
 * The step to show: the one asked for when it may be opened, else the first that is not done.
 *
 * @param  list<int>  $done
 */
function ks_current_step(?int $wanted, array $done): int
{
    if ($wanted !== null && ks_step_allowed($wanted, $done)) {
        return $wanted;
    }
    for ($i = 1; $i <= 3; $i++) {
        if (! in_array($i, $done, true)) {
            return $i;
        }
    }

    return 3;
}

/**
 * The bar of the steps over the set-up script and the web installer (App\Http\Controllers\InstallController uses it as well):
 * steps that may be opened are links, the others plain text (a step that is not unlocked yet cannot be clicked).
 *
 * Four looks – the current step highlighted; a step that was reached and can be opened (also one after the current
 * step, after "Back") lightly underlaid and clearly clickable; a done step that cannot be opened (1–3 seen from /install) dark
 * with its number filled; only a step never reached is grey. The styles come with the bar (ks_step_bar_css()), the same in both
 * parts of the installer.
 *
 * @param  list<int>  $done
 * @param  list<int>|null  $links  the steps that may be links (null: the steps 1–3 of this script that may be opened)
 */
function ks_step_bar(int $current, array $done, string $lang, bool $locked = false, ?array $links = null, string $href = '?step='): string
{
    $h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES);
    $items = '';
    for ($i = 1; $i <= 7; $i++) {
        $label = '<span class="n">'.$i.'</span> <span class="l">'.$h(ks_t('steps.'.$i, $lang)).'</span>';
        $link = ! $locked && $i !== $current && ($links === null ? $i <= 3 && ks_step_allowed($i, $done) : in_array($i, $links, true));
        $state = $i === $current ? 'current' : ($link ? 'reached' : (in_array($i, $done, true) ? 'done' : 'todo'));
        $items .= '<li class="'.$state.'"'.($i === $current ? ' aria-current="step"' : '').' data-step="'.$i.'">'
            .($link ? '<a href="'.$h($href.$i).'">'.$label.'</a>' : '<span'.($links === null && $i > 3 ? ' title="'.$h(ks_t('steps.later', $lang)).'"' : '').'>'.$label.'</span>').'</li>';
    }

    return '<style>'.ks_step_bar_css().'</style><nav aria-label="'.$h(ks_t('steps.label', $lang)).'"><ol class="steps">'.$items.'</ol></nav>';
}

/**
 * The palette of both parts of the installer – this script and the web
 * installer (/install, resources/views/install/show.blade.php) – as CSS custom properties, one place for the values. The same
 * values as the tokens of the app (resources/css/app.css, --color-kasmin-*). Contrast (WCAG 2.2 AA) against white: text #18241a
 * 16.1:1, grey text #4d5a4f 7.3:1, borders of fields and open steps #6f7a70 4.5:1 (>= 3:1), white on the button #187f22 5.1:1
 * and on its hover #0e5216 9.4:1 (hover against normal 1.8:1), links #0e5216 9.4:1, focus ring #0b3d10 12.4:1. The green of the
 * logo #1da029 is never text or a button. Hints have a coloured edge on the left (>= 3:1 against their background).
 */
function ks_palette_css(): string
{
    return ':root{--ks-primary:#187f22;--ks-primary-hover:#0e5216;--ks-on-primary:#fff;--ks-page:#f4f5f4;--ks-surface:#fff;'
        .'--ks-line:#d5dad5;--ks-field:#6f7a70;--ks-text:#18241a;--ks-muted:#4d5a4f;--ks-link:#0e5216;--ks-focus:#0b3d10;'
        .'--ks-success-bg:#eef7ef;--ks-success-text:#14501c;--ks-success-edge:#2f8a38;'
        .'--ks-info-bg:#edf3fa;--ks-info-text:#1e3a5f;--ks-info-edge:#2f6db5;'
        .'--ks-warning-bg:#fff7e0;--ks-warning-text:#6b4a00;--ks-warning-edge:#b7791f;'
        .'--ks-error-bg:#fdeeee;--ks-error-text:#8a1c1c;--ks-error-edge:#c53030;'
        .'--ks-step-done:#187f22;--ks-step-current:#0e5216;--ks-step-current-bg:#e8f2e9}';
}

/**
 * The styles of the bar of the steps, with the palette of ks_palette_css(). A done step: a filled
 * circle (#187f22, white number 5.1:1) and a green line; the current step: a darker filled circle with a ring (#0e5216, 9.4:1),
 * bold, on a light green underlay (text 14:1); a step not reached: a white circle with a border #6f7a70 (4.5:1) and grey text
 * #4d5a4f (7.3:1). A reached step that can be opened gets the underlay on hover. Focus: the shared ring (3 px, 2 px gap).
 */
function ks_step_bar_css(): string
{
    return '.steps{display:flex;list-style:none;padding:0;margin:0 0 1.25rem;gap:.25rem;overflow-x:auto}'
        .'.steps li{flex:1 1 0;min-width:2.4rem;text-align:center;font-size:.8rem}'
        .'.steps .l{display:block;overflow-wrap:anywhere;hyphens:auto;line-height:1.2;margin-top:.2rem}'
        .'.steps li>*{display:block;box-sizing:border-box;height:100%;padding:.45rem .2rem;border-radius:.5rem .5rem .25rem .25rem;color:var(--ks-muted);text-decoration:none;border-bottom:3px solid var(--ks-line)}'
        .'.steps .n{display:inline-block;box-sizing:border-box;width:1.5rem;height:1.5rem;line-height:calc(1.5rem - 4px);border-radius:50%;background:var(--ks-surface);border:2px solid var(--ks-field);color:var(--ks-text);font-weight:700}'
        .'.steps li.done>*,.steps li.reached>*{color:var(--ks-text);border-bottom-color:var(--ks-step-done)}'
        .'.steps li.reached>*{cursor:pointer}'
        .'.steps li.reached>a:hover{background:var(--ks-step-current-bg)}.steps li.reached>a:hover .l{text-decoration:underline}'
        .'.steps li.reached>a:focus-visible{outline:3px solid var(--ks-focus);outline-offset:2px}'
        .'.steps li.done .n,.steps li.reached .n{background:var(--ks-step-done);border-color:var(--ks-step-done);color:var(--ks-on-primary)}'
        .'.steps li.current>*{color:var(--ks-text);background:var(--ks-step-current-bg);font-weight:700;border-bottom-color:var(--ks-step-current)}'
        .'.steps li.current .n{background:var(--ks-step-current);border-color:var(--ks-step-current);color:var(--ks-on-primary);box-shadow:0 0 0 2px var(--ks-surface),0 0 0 4px var(--ks-step-current)}'
        // On a phone only the numbers: the heading below names the step, and the names stay for screen readers.
        .'@media (max-width:40rem){.steps li{position:relative;min-width:1.6rem}.steps li>*{padding-left:0;padding-right:0}.steps .l{position:absolute;width:1px;height:1px;margin:0;overflow:hidden;clip-path:inset(50%);white-space:nowrap}}';
}

/**
 * The state of the set-up between the requests – the database of step 2 (with its password), the chosen version and the
 * download in stages. In a PHP file next to the script that ends at its start (like the access code): over HTTP it shows
 * nothing, only who can read the web space (FTP) sees it. Deleted at the end with the script.
 *
 * @return array<string, mixed>
 */
function ks_state_read(string $dir): array
{
    $file = $dir.'/'.KASMIN_STATE_FILE;
    $content = is_file($file) ? (string) file_get_contents($file) : '';
    $json = (string) substr($content, (int) strpos($content, "\n") + 1);
    $data = $content === '' ? null : json_decode((string) base64_decode($json, true), true);

    return is_array($data) ? $data : [];
}

/** @param  array<string, mixed>  $state */
function ks_state_write(string $dir, array $state): void
{
    $file = $dir.'/'.KASMIN_STATE_FILE;
    $content = "<?php http_response_code(404); exit; /* Kasmin set-up: state of the installation (read only by the script). */ ?>\n"
        .base64_encode((string) json_encode($state, JSON_UNESCAPED_SLASHES));
    if (file_put_contents($file, $content, LOCK_EX) === false) {
        throw new RuntimeException('The state of the set-up cannot be written next to the script: '.$file);
    }
    @chmod($file, 0600);
}

/**
 * Downloads over HTTPS only – also every redirect – with the certificate checked: [status, headers (lower-case names), body].
 * $headers: further request headers (e.g. a Range).
 *
 * @param  list<string>  $headers
 * @return array{0: int, 1: array<string, string>, 2: string}
 */
function ks_http_request(string $url, int $timeout = 300, array $headers = []): array
{
    $headers = ['User-Agent: kasmin-setup', 'Accept: application/vnd.github+json', ...$headers];
    $received = [];
    if (function_exists('curl_init')) {
        if (! str_starts_with($url, 'https://')) {
            throw new RuntimeException("Only HTTPS downloads are allowed: {$url}");
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$received): int {
                if (preg_match('#^HTTP/\S+\s+\d+#', $line) === 1) {
                    $received = []; // the headers of the last answer after a redirect
                } elseif (str_contains($line, ':')) {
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
            CURLOPT_CONNECTTIMEOUT => min(15, $timeout),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if (! is_string($body)) {
            throw new RuntimeException("Download failed ({$status}): {$url}");
        }

        return [$status, $received, $body];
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
        $stream = @fopen($url, 'r', false, $context);
        $response = $stream === false ? [] : array_filter((array) (stream_get_meta_data($stream)['wrapper_data'] ?? []), is_string(...));
        $body = $stream === false ? false : stream_get_contents($stream);
        if ($stream !== false) {
            fclose($stream);
        }
        preg_match('#^HTTP/\S+\s+(\d+)#', (string) ($response[0] ?? ''), $m);
        $status = (int) ($m[1] ?? 0);
        $received = [];
        foreach ($response as $header) {
            if (str_contains($header, ':')) {
                [$name, $value] = explode(':', $header, 2);
                $received[strtolower(trim($name))] = trim($value);
            }
        }
        if ($status >= 300 && $status < 400) {
            $url = (string) ($received['location'] ?? '');

            continue;
        }
        if (! is_string($body) || $status === 0) {
            throw new RuntimeException("Download failed ({$status}): {$url}");
        }

        return [$status, $received, $body];
    }
    throw new RuntimeException("Too many redirects: {$url}");
}

/**
 * One piece of a download – the bytes $from to $to (a Range request): [status, body, size of the whole file or null].
 * A server that ignores the range answers 200 with the whole file.
 *
 * @return array{0: int, 1: string, 2: ?int}
 */
function ks_http_range(string $url, int $from, int $to, int $timeout = 60): array
{
    [$status, $headers, $body] = ks_http_request($url, $timeout, ['Range: bytes='.$from.'-'.$to]);
    $total = preg_match('#/(\d+)\s*$#', (string) ($headers['content-range'] ?? ''), $m) === 1 ? (int) $m[1] : ($status === 200 ? strlen($body) : null);

    return [$status, $body, $total];
}

/**
 * A download in stages – used by this script and by the self-update of Kasmin (App\Support\System\Updater), one
 * implementation. Every call of ks_job_step() does one short piece of work and returns the new state, which the caller keeps
 * (here: the state file; the self-update: a file in storage/), so that a stopped request or a closed browser goes on where it
 * stopped:
 *
 *   download  pieces of KASMIN_CHUNK_BYTES with a Range request, appended to <work>/package.zip (resumed at its size)
 *   verify    SHA-256 checksum and – with KASMIN_RELEASE_KEYS – the minisign signature; every path of the package checked
 *   extract   KASMIN_EXTRACT_BLOCK entries per call into <work>/unpack
 *   check     (files already there, the package unpacked by hand) KASMIN_CHECK_BLOCK files per call against the list of
 *             checksums of the package (installer/files.sha256)
 *   unpacked  done: the caller moves the files (this script) or swaps them with a backup (the self-update)
 *
 * $source: zip (HTTPS address or file), sha (checksum, file or address), sig (.minisig file or address, or null), name (the file
 * name the signature must name), allow_unsigned.
 *
 * @param  array{zip: string, sha: ?string, sig: ?string, name: ?string, allow_unsigned: bool}  $source
 * @return array<string, mixed>
 */
function ks_job_new(string $work, array $source): array
{
    return ['phase' => 'download', 'work' => $work, 'source' => $source, 'offset' => 0, 'total' => null, 'index' => 0, 'count' => null, 'started' => time()];
}

/**
 * A job that checks the files of a package unpacked by hand (the ZIP way) against its list of checksums instead of
 * downloading anything.
 *
 * @return array<string, mixed>
 */
function ks_job_check(string $root): array
{
    return ['phase' => 'check', 'work' => $root, 'source' => null, 'offset' => 0, 'total' => null, 'index' => 0, 'count' => null, 'started' => time(), 'bad' => []];
}

/**
 * Drops the working folder of a job of the set-up script – only that of a download (ks_job_new(): a folder
 * KASMIN_WORK_PREFIX… of its own). A check of files already there (ks_job_check(), the ZIP way) works in the folder of Kasmin
 * itself, which is never deleted (going back to step 2 or choosing again deleted the whole unpacked package).
 *
 * @param  array<string, mixed>  $job
 */
function ks_job_drop(array $job): void
{
    $work = (string) ($job['work'] ?? '');
    if (is_array($job['source'] ?? null) && str_starts_with(basename($work), KASMIN_WORK_PREFIX)) {
        ks_remove_tree($work);
    }
}

/**
 * One piece of work of the job (see ks_job_new()). $range and $get replace the downloads in tests and in the self-update (which
 * downloads with the HTTP client of Laravel); $verify replaces the check of checksum and signature (the self-update checks with
 * the keys of its configuration and records a failure in the audit log).
 *
 * @param  array<string, mixed>  $job
 * @param  (callable(string, int, int): array{0: int, 1: string, 2: ?int})|null  $range
 * @param  (callable(string): string)|null  $get
 * @param  (callable(string): void)|null  $verify
 * @return array<string, mixed>
 */
function ks_job_step(array $job, ?callable $range = null, ?callable $get = null, ?callable $verify = null): array
{
    $work = (string) $job['work'];
    $source = is_array($job['source'] ?? null) ? $job['source'] : [];
    $package = $work.'/package.zip';
    switch ($job['phase']) {
        case 'download':
            if (! is_dir($work) && ! @mkdir($work, 0700, true)) {
                throw new RuntimeException("The folder {$work} cannot be written. / Der Ordner {$work} ist nicht beschreibbar.");
            }
            $zip = (string) $source['zip'];
            if (! str_starts_with($zip, 'https://')) { // a local package (--source): copied in one step
                if (! is_file($zip) || ! copy($zip, $package)) {
                    throw new RuntimeException("The package cannot be read: {$zip}");
                }
                clearstatcache(true, $package);

                return ['phase' => 'verify', 'offset' => (int) filesize($package), 'total' => (int) filesize($package)] + $job;
            }
            clearstatcache(true, $package);
            $offset = is_file($package) ? (int) filesize($package) : 0; // what really arrived – also after a stopped request
            [$status, $body, $total] = ($range ?? 'ks_http_range')($zip, $offset, $offset + KASMIN_CHUNK_BYTES - 1);
            if ($status === 206 && $total !== null) {
                file_put_contents($package, $body, FILE_APPEND | LOCK_EX);
            } elseif ($status === 200) { // the server ignored the range: the whole file at once
                file_put_contents($package, $body, LOCK_EX);
                $total = strlen($body);
            } elseif ($status === 416 && $offset > 0 && $total !== null && $total <= $offset) {
                // nothing left to fetch
            } else {
                throw new RuntimeException("Download failed ({$status}): {$zip}");
            }
            clearstatcache(true, $package);
            $size = (int) filesize($package);
            if ($total !== null && $size > $total) {
                @unlink($package);
                throw new RuntimeException('The download is longer than the package. It is started again. / Der Download ist länger als das Paket und beginnt neu.');
            }

            return ['phase' => $total !== null && $size >= $total ? 'verify' : 'download', 'offset' => $size, 'total' => $total] + $job;
        case 'verify':
            if ($verify !== null) {
                $verify($package);
            } else {
                ks_verify_package($package, $source['sha'] ?? null, $source['sig'] ?? null, $source['name'] ?? null, (bool) ($source['allow_unsigned'] ?? false), $get);
            }

            return ['phase' => 'extract', 'index' => 0, 'count' => null] + $job;
        case 'extract':
            if ($job['count'] === null) { // first every path of the package, and nothing in the way in the folder
                $names = ks_package_names($package);
                if (isset($job['target'])) {
                    ks_check_collisions($names, (string) $job['target'], (array) ($job['keep'] ?? []));
                }

                return ['count' => count($names)] + $job;
            }
            $zip = new ZipArchive;
            if ($zip->open($package) !== true) {
                throw new RuntimeException('The package cannot be opened.');
            }
            $index = (int) $job['index'];
            $count = (int) $zip->numFiles;
            $names = [];
            for ($i = $index; $i < min($count, $index + KASMIN_EXTRACT_BLOCK); $i++) {
                $names[] = (string) $zip->getNameIndex($i);
            }
            @mkdir($work.'/unpack', 0755, true);
            if ($names !== [] && ! $zip->extractTo($work.'/unpack', $names)) {
                $zip->close();
                throw new RuntimeException('The package cannot be unpacked (disk full or no permission?). / Das Paket lässt sich nicht entpacken (Speicher voll oder keine Rechte?).');
            }
            $zip->close();
            $index += count($names);

            return ['phase' => $index >= $count ? 'unpacked' : 'extract', 'index' => $index, 'count' => $count] + $job;
        case 'check':
            $list = $work.'/'.KASMIN_MANIFEST;
            $lines = is_file($list) ? (array) file($list, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
            // Without the list nothing was checked and every folder passed – now it is a damaged package.
            if ($lines === []) {
                throw new RuntimeException('The list of checksums '.KASMIN_MANIFEST.' is missing or empty, so the files cannot be checked. Unpack the whole package of the release again (kasmin-vX.Y.Z.zip). / Die Liste der Prüfsummen '.KASMIN_MANIFEST.' fehlt oder ist leer, daher lassen sich die Dateien nicht prüfen. Entpacken Sie das ganze Paket des Releases erneut (kasmin-vX.Y.Z.zip).');
            }
            $bad = (array) ($job['bad'] ?? []);
            $index = (int) $job['index'];
            foreach (array_slice($lines, $index, KASMIN_CHECK_BLOCK) as $line) {
                if (preg_match('/^([0-9a-f]{64}) [ *](.+)$/', (string) $line, $m) !== 1 || str_contains($m[2], '..')) {
                    $bad[] = substr((string) preg_replace('/^[0-9a-f]{64} [ *]/', '', (string) $line), 0, 200); // no checksum of a file of the package

                    continue;
                }
                // Only the "./" of find in front – ltrim($name, './') also took the dot of .htaccess and .env.example,
                // so every package failed the check.
                $name = (string) preg_replace('#^(\./)+#', '', $m[2]);
                $file = $work.'/'.$name;
                if (! is_file($file) || ! hash_equals($m[1], (string) hash_file('sha256', $file))) {
                    $bad[] = $name;
                }
            }
            $index = min(count($lines), $index + KASMIN_CHECK_BLOCK);

            return ['phase' => $index >= count($lines) ? 'checked' : 'check', 'index' => $index, 'count' => count($lines), 'bad' => array_slice($bad, 0, 200)] + $job;
        default:
            return $job;
    }
}

/**
 * How far the job is, 0–100: the download 0–60, the check 60–65, the unpacking 65–100 (a check of files already there 0–100).
 *
 * @param  array<string, mixed>  $job
 */
function ks_job_percent(array $job): int
{
    $part = static fn (mixed $done, mixed $of): float => is_numeric($of) && (float) $of > 0 ? min(1.0, (float) $done / (float) $of) : 0.0;

    return (int) floor(match ($job['phase']) {
        'download' => 60 * $part($job['offset'] ?? 0, $job['total'] ?? 0),
        'verify' => 60,
        'extract' => 65 + 35 * $part($job['index'] ?? 0, $job['count'] ?? 0),
        'check' => 100 * $part($job['index'] ?? 0, $job['count'] ?? 0),
        default => 100,
    });
}

/**
 * The checksum and the signature of a downloaded package (ks_job_step(), ks_download_and_verify()). $sha: the checksum itself
 * (64 hexadecimal characters), a file or an HTTPS address of a .sha256 file. Without a checksum nothing is installed (0.46.2).
 * With KASMIN_RELEASE_KEYS the signature $signature must verify and name $name; without one only with $allowUnsigned.
 *
 * @param  (callable(string): string)|null  $get
 */
function ks_verify_package(string $file, ?string $sha, ?string $signature, ?string $name, bool $allowUnsigned, ?callable $get = null): void
{
    $get ??= static fn (string $url): string => ks_http_get($url, 30);
    if ($sha === null || trim($sha) === '') {
        @unlink($file);
        throw new RuntimeException('The package has no SHA-256 checksum, so it cannot be checked. Nothing was installed. / Das Paket hat keine SHA-256-Prüfsumme und kann nicht geprüft werden. Es wurde nichts installiert.');
    }
    $signed = KASMIN_RELEASE_KEYS !== [] && $signature !== null && trim($signature) !== '';
    if (KASMIN_RELEASE_KEYS !== [] && ! $signed && ! $allowUnsigned) {
        @unlink($file);
        throw new RuntimeException('The package has no signature, so nobody can tell whether it comes from the Kasmin project. Nothing was installed. / Das Paket hat keine Signatur, daher lässt sich nicht prüfen, ob es vom Kasmin-Projekt stammt. Es wurde nichts installiert.');
    }
    if ($signed && ! ks_sodium_available()) {
        throw new RuntimeException('The PHP extension sodium is missing, so the signature of the package cannot be checked. Ask your hoster to switch it on. Nothing was installed. / Die PHP-Erweiterung sodium fehlt, daher lässt sich die Signatur des Pakets nicht prüfen. Bitten Sie Ihren Hoster, sie einzuschalten. Es wurde nichts installiert.');
    }
    $text = preg_match('/^[0-9a-fA-F]{64}$/', trim($sha)) === 1 ? trim($sha) : (is_file($sha) ? (string) file_get_contents($sha) : $get($sha));
    $expected = strtolower(strtok(trim($text), " \t\r\n") ?: '');
    if (preg_match('/^[0-9a-f]{64}$/', $expected) !== 1 || ! hash_equals($expected, (string) hash_file('sha256', $file))) {
        @unlink($file);
        throw new RuntimeException('Checksum mismatch – the download is damaged or was manipulated. Nothing was installed. / Prüfsumme falsch – der Download ist beschädigt oder wurde verändert. Es wurde nichts installiert.');
    }
    if ($signed) {
        try {
            ks_minisign_verify($file, is_file((string) $signature) ? (string) file_get_contents((string) $signature) : $get((string) $signature), $name);
        } catch (Throwable $e) {
            @unlink($file);
            throw new RuntimeException('Signature invalid – '.$e->getMessage().'. The package does not come unchanged from the Kasmin project. Nothing was installed. / Signatur ungültig – das Paket stammt nicht unverändert vom Kasmin-Projekt. Es wurde nichts installiert.');
        }
    }
}

/**
 * The entries of a package, every path checked: none leaves the folder it is unpacked into.
 *
 * @return list<string>
 */
function ks_package_names(string $file): array
{
    $zip = new ZipArchive;
    if ($zip->open($file) !== true) {
        throw new RuntimeException('The package cannot be opened.');
    }
    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);
        if (str_contains($name, '..') || str_starts_with($name, '/') || str_contains($name, '\\')) {
            $zip->close();
            throw new RuntimeException('The package contains an unsafe path.');
        }
        $names[] = $name;
    }
    $zip->close();

    return $names;
}

/**
 * The package and the folder must not both have a file at the top level (except .htaccess, which is merged): checked before
 * anything is unpacked.
 *
 * @param  list<string>  $names
 * @param  list<string>  $keep
 */
function ks_check_collisions(array $names, string $target, array $keep = []): void
{
    $existing = ks_check_target($target, $keep);
    $top = array_keys(array_flip(array_map(static fn (string $n): string => explode('/', $n, 2)[0], $names)));
    $collisions = array_values(array_diff(array_intersect($top, $existing), ['.htaccess']));
    if ($collisions !== []) {
        throw new RuntimeException('These files are in the folder and in the package: '.implode(', ', $collisions).'. Delete them via FTP and run the setup again. / Diese Dateien liegen im Ordner und im Paket: '.implode(', ', $collisions).'. Löschen Sie sie per FTP und starten Sie die Einrichtung erneut.');
    }
}

/**
 * Kasmin is unpacked already – the package was unpacked by hand (ZIP way) and this is its copy public/setup.php. The
 * version (VERSION), or null when the folder holds no Kasmin.
 */
function ks_unpacked_version(string $target): ?string
{
    if (! is_file($target.'/artisan') || ! is_file($target.'/vendor/autoload.php') || ! is_file($target.'/VERSION')) {
        return null;
    }
    $version = trim((string) file_get_contents($target.'/VERSION'));

    return preg_match('/^\d+\.\d+\.\d+(-[0-9A-Za-z.-]+)?$/', $version) === 1 ? $version : null;
}

/**
 * Whether the copy public/setup.php in the folder $target must open nothing – Kasmin is set up there (.env, or the
 * mark ks_write_env() leaves in storage/, which stays when .env goes missing), or it runs in a container.
 */
function ks_setup_locked(string $target, ?string $runtime = null): bool
{
    $runtime ??= (string) getenv('KASMIN_RUNTIME');

    return is_file($target.'/.env') || is_file($target.'/'.KASMIN_CONFIGURED_MARKER) || $runtime === 'docker';
}

/**
 * The bytes in a human form for the progress: "12.5 MB".
 */
function ks_megabytes(int|float|null $bytes): string
{
    return number_format(((float) $bytes) / 1048576, 1).' MB';
}

/**
 * The TLS options of PDO for a connection to the database ($db['tls'] === 'tls'): the certificate of the server is checked
 * with the CA file $db['ca'] or, without one, with the certificates of the system. Names of PHP 8.4+ (Pdo\Mysql) where they
 * exist.
 *
 * @param  array<string, string>  $db
 * @return array<int, mixed>
 */
function ks_database_tls_options(array $db): array
{
    if (($db['tls'] ?? 'none') !== 'tls') {
        return [];
    }
    $ca = trim((string) ($db['ca'] ?? ''));
    if ($ca !== '' && (! is_file($ca) || ! is_readable($ca))) {
        throw new RuntimeException("The CA certificate {$ca} cannot be read on this server. Upload it via FTP and enter its full path, or leave the field empty. / Das CA-Zertifikat {$ca} lässt sich auf diesem Server nicht lesen. Laden Sie es per FTP hoch und geben Sie den vollständigen Pfad an, oder lassen Sie das Feld leer.");
    }
    $attr = static fn (string $name): int => (int) constant(defined('Pdo\Mysql::ATTR_'.$name) ? 'Pdo\Mysql::ATTR_'.$name : 'PDO::MYSQL_ATTR_'.$name);
    // PDO asks for TLS only when a CA (or key, certificate, cipher) is given – "verify the certificate" alone
    // connected unencrypted. So there is always a CA file: the one entered, else the one of the system.
    $ca = $ca !== '' ? $ca : ks_default_ca();
    if ($ca === '') {
        throw new RuntimeException('This server has no list of certificate authorities, so the certificate of the database server cannot be checked. Enter the path of the CA certificate of your database server (ask your hoster for it, upload it via FTP). / Dieser Server hat keine Liste von Zertifizierungsstellen, daher lässt sich das Zertifikat des Datenbankservers nicht prüfen. Geben Sie den Pfad des CA-Zertifikats Ihres Datenbankservers an (beim Hosting erfragen, per FTP hochladen).');
    }

    return [$attr('SSL_CA') => $ca, $attr('SSL_VERIFY_SERVER_CERT') => true];
}

/**
 * The CA file of the system for TLS: openssl.cafile of php.ini, SSL_CERT_FILE, or the file OpenSSL was built with
 * (e.g. /etc/ssl/certs/ca-certificates.crt) – the first one that can be read; "" when there is none. config/database.php looks
 * for it the same way.
 */
function ks_default_ca(): string
{
    $locations = function_exists('openssl_get_cert_locations') ? openssl_get_cert_locations() : [];
    foreach ([ini_get('openssl.cafile'), getenv('SSL_CERT_FILE'), $locations['default_cert_file'] ?? null] as $file) {
        if (is_string($file) && $file !== '' && is_file($file) && is_readable($file)) {
            return $file;
        }
    }

    return '';
}

/**
 * What Kasmin needs of a database server – InnoDB and the minimum version – checked on an open connection. The set-up
 * script and Kasmin (App\Support\System\DatabaseCheck) use this function. Returns [kind, version].
 *
 * @param  array<string, string>|null  $minimums  mariadb/mysql => version; null: the ones of this version
 * @return array{0: string, 1: string}
 */
function ks_check_database_server(PDO $pdo, ?array $minimums = null): array
{
    $minimums ??= ks_requirements_spec()['database'];
    // Kasmin needs InnoDB (transactions, row locks, foreign keys); stop before anything is downloaded.
    $support = $pdo->query("select SUPPORT from information_schema.ENGINES where ENGINE = 'InnoDB'");
    $value = $support !== false ? strtoupper((string) $support->fetchColumn()) : '';
    if (! in_array($value, ['YES', 'DEFAULT'], true)) {
        throw new RuntimeException('The database server cannot store tables with InnoDB, which Kasmin needs. Ask your hoster for a database with InnoDB (the standard of MariaDB and MySQL). / Der Datenbankserver kann keine Tabellen mit InnoDB anlegen, die Kasmin braucht. Fragen Sie Ihr Hosting nach einer Datenbank mit InnoDB (Standard bei MariaDB und MySQL).');
    }
    $version = $pdo->query('select version()');
    [$kind, $number] = ks_database_version($version !== false ? (string) $version->fetchColumn() : '');
    $mariadb = $minimums['mariadb'] ?? KASMIN_MIN_MARIADB;
    $mysql = $minimums['mysql'] ?? KASMIN_MIN_MYSQL;
    if (version_compare($number, $kind === 'MariaDB' ? $mariadb : $mysql, '<')) {
        throw new RuntimeException("The database server is {$kind} {$number}. Kasmin needs MariaDB {$mariadb} or MySQL {$mysql} or newer (older versions no longer receive security updates). Ask your hoster for a newer database server. / Der Datenbankserver ist {$kind} {$number}. Kasmin braucht MariaDB {$mariadb} oder MySQL {$mysql} oder neuer (ältere Versionen erhalten keine Sicherheitsupdates mehr). Fragen Sie Ihr Hosting nach einem neueren Datenbankserver.");
    }

    return [$kind, $number];
}

/**
 * The page the access code file shows when somebody opens it in the browser – that it can only be read via FTP, with a link
 * to the documentation. Never the code.
 */
function ks_code_file_page(): string
{
    return '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="robots" content="noindex"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Kasmin</title></head>'
        .'<body style="font-family:system-ui,sans-serif;max-width:40rem;margin:2rem auto;padding:0 1rem">'
        .'<p lang="de"><strong>Diese Datei ist nur per FTP abrufbar.</strong> Sie enthält den Zugangscode des Setup-Skripts. Laden Sie sie mit einem FTP(S)-Programm oder dem Dateimanager Ihres Hostings herunter und öffnen Sie sie dort – im Browser zeigt sie den Code aus Sicherheitsgründen nicht.</p>'
        .'<p lang="en"><strong>This file can only be read via FTP.</strong> It holds the access code of the set-up script. Download it with an FTP(S) program or the file manager of your hoster and open it there – in the browser it never shows the code, for security.</p>'
        .'<p><a href="'.ks_docs_url('installation/web-hosting', 'en').'#access-code" target="_blank" rel="noopener">Dokumentation / documentation</a></p></body></html>';
}

/**
 * The step 2 of the form – the fields of the database, as entered (never the password).
 *
 * @param  array<string, mixed>  $post
 * @return array<string, string>
 */
function ks_database_input(array $post): array
{
    return [
        'driver' => ($post['db_driver'] ?? '') === 'mysql' ? 'mysql' : 'mariadb', 'host' => trim((string) ($post['db_host'] ?? '')),
        'port' => ($port = trim((string) ($post['db_port'] ?? ''))) === '' ? '3306' : $port, 'name' => trim((string) ($post['db_name'] ?? '')),
        'user' => (string) ($post['db_user'] ?? ''), 'password' => (string) ($post['db_password'] ?? ''),
        'prefix' => trim((string) ($post['db_prefix'] ?? KASMIN_DEFAULT_PREFIX)),
        'tls' => ($post['db_tls'] ?? '') === 'tls' ? 'tls' : 'none', 'ca' => ($post['db_tls'] ?? '') === 'tls' ? trim((string) ($post['db_ca'] ?? '')) : '',
    ];
}

/**
 * Moves what ks_job_step() unpacked into $target – the .htaccess first, so that from the moment the other files arrive
 * nothing outside public/ is delivered; a .htaccess of the hoster is kept on top of Kasmin's rules (ks_merge_htaccess()). Creates
 * the empty folders Laravel needs (a ZIP file has none).
 */
function ks_move_unpacked(string $staging, string $target): void
{
    foreach (['storage/app/private', 'storage/app/public', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache'] as $dir) {
        @mkdir($staging.'/'.$dir, 0775, true);
    }
    @mkdir($target, 0755, true);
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

// Tests load only the functions above (tests/Feature/Install/SetupScriptTest.php).
if (defined('KASMIN_SETUP_FUNCTIONS_ONLY')) {
    return;
}

// ---------------------------------------------------------------------------------------------------------------
// Command line
// ---------------------------------------------------------------------------------------------------------------

if (PHP_SAPI === 'cli' && ! defined('KASMIN_SETUP_TARGET')) {
    $o = getopt('', ['target:', 'release:', 'branch:', 'source:', 'sha256:', 'signature:', 'allow-unsigned', 'db-driver:', 'db-host:', 'db-port:', 'db-name:', 'db-user:', 'db-password:', 'db-prefix:',
        'db-tls', 'db-ca:', 'app-url:', 'list', 'list-branches']);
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
        $signature = isset($o['signature']) ? (string) $o['signature'] : null; // A .minisig file or its HTTPS address
        $allowUnsigned = false;
        if (isset($o['source'])) {
            $source = (string) $o['source'];
            $sha ??= is_file($source.'.sha256') ? $source.'.sha256' : null;
            $signature ??= is_file($source.'.minisig') ? $source.'.minisig' : null;
            // The signature must name the file as it is called (kasmin-v1.3.0.zip) – before, a local package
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
            // --db-prefix= (empty) for none; without the option the proposed kasmin_.
            'prefix' => (string) ($o['db-prefix'] ?? KASMIN_DEFAULT_PREFIX),
            // --db-tls for an encrypted connection, --db-ca=<file> for the CA certificate that checks the server.
            'tls' => isset($o['db-tls']) || isset($o['db-ca']) ? 'tls' : 'none', 'ca' => (string) ($o['db-ca'] ?? ''),
        ];
        $appUrl = rtrim((string) ($o['app-url'] ?? 'http://localhost'), '/');
        // A database that is not empty is used all the same – with a note on what is there.
        if (ks_valid_prefix($db['prefix'])) {
            ks_test_database($db);
            $notice = ks_tables_notice(ks_database_tables($db), $db['prefix'], 'en');
            if ($notice !== null) {
                echo 'Note: '.str_replace("\n\n", "\nNote: ", $notice)."\n";
            }
        }
        $token = ks_install($source, $sha, $target, $db, $appUrl, signature: $signature, name: $name, allowUnsigned: $allowUnsigned);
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

// The copy public/setup.php in the package (the ZIP way) sets KASMIN_SETUP_TARGET – Kasmin is unpacked in the folder
// above already; the script checks its files instead of downloading anything. Uploaded on its own, it unpacks Kasmin into
// its own folder.
$packaged = defined('KASMIN_SETUP_TARGET');
$target = $packaged ? (string) KASMIN_SETUP_TARGET : __DIR__;
$scriptFile = $packaged && defined('KASMIN_SETUP_SCRIPT') ? (string) KASMIN_SETUP_SCRIPT : __FILE__;
$dir = $target; // where the files of the script are: access code, state, counters

// The session holds the token of the form, the steps that are done and, since 0.47.1, the release list. A
// cookie of its own (not the PHPSESSID of another application on the same domain), not readable by JavaScript, never sent along
// by other sites, only over HTTPS when the page is, and no session id that PHP did not create itself.
session_name('kasmin_setup');
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Strict', 'use_strict_mode' => true, 'use_only_cookies' => true,
    'cookie_secure' => (! empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443']);
$lang = ($_GET['lang'] ?? $_SESSION['lang'] ?? 'de') === 'en' ? 'en' : 'de';
$_SESSION['lang'] = $lang;
$h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES);
$tt = static fn (string $key, array $replace = []): string => htmlspecialchars(ks_t($key, $lang, $replace), ENT_QUOTES);
$paragraphs = static fn (string $text): string => '<p>'.implode('</p><p>', array_map($h, explode("\n\n", $text))).'</p>';
$docs = ks_docs_url('installation/web-hosting', $lang);
// Every reference to the documentation is a link (new tab) to its section, in the language of the page.
$docsAt = static fn (string $page, string $anchor, ?string $tag = null): string => ks_docs_url($page, $lang, $tag).'#'.ks_t('anchors.'.$anchor, $lang);

// Once Kasmin is configured (.env written, or the mark of ks_write_env() in storage/) the copy in the package opens nothing
// any more – an installed Kasmin keeps public/setup.php (updates bring it back), so it must never set anything up again. In a
// container it never runs.
if (ks_setup_locked($target)) { // Also the script uploaded on its own, should it not have deleted itself
    http_response_code(403);
    if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) { // a piece of step 3 sent again
        header('Content-Type: application/json');
        echo json_encode(['phase' => 'error', 'percent' => 0, 'text' => '', 'nonce' => '', 'error' => ks_t('locked.text', $lang)]);
        exit;
    }
    echo '<!DOCTYPE html><html lang="'.$lang.'"><head><meta charset="utf-8"><meta name="robots" content="noindex"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Kasmin Setup</title></head>'
        .'<body style="font-family:system-ui,sans-serif;max-width:40rem;margin:2rem auto;padding:0 1rem"><h1>Kasmin Setup</h1><p data-setup-locked>'.$tt('locked.text').'</p><p><a href="/install">/install</a> · <a href="'.$h($docs).'">'.$tt('common.docs').'</a></p></body></html>';
    exit;
}

// In the first 60 minutes after the upload (the modification time of the script) a local database needs no access code.
$window = ks_upload_window($scriptFile);
$subfolder = ks_subfolder((string) ($_SERVER['SCRIPT_NAME'] ?? '/'));
if ($packaged) {
    $subfolder = (string) preg_replace('#/public$#', '', $subfolder); // the .htaccess of Kasmin passes /setup.php to public/
}
$ignoresHtaccess = ks_ignores_htaccess((string) ($_SERVER['SERVER_SOFTWARE'] ?? ''));
$error = $needCode = $tablesNotice = $tablesAck = null;
$left = [];
// Access code: only someone with access to the web space (FTP) can read it (see ks_access_code()).
$accessCode = ''; // the current code: a session opened with another one is closed (ks_unlocked())
try {
    $accessCode = ks_access_code($dir)['code'];
} catch (Throwable $e) {
    $error = $e->getMessage();
}
$_SESSION['csrf'] ??= bin2hex(random_bytes(16));
$_SESSION['kasmin_owner'] ??= bin2hex(random_bytes(16));
$_SESSION['kasmin_nonce'] ??= bin2hex(random_bytes(16));
$development = ! empty($_REQUEST['development']);
$done = array_values(array_filter((array) ($_SESSION['kasmin_done'] ?? []), is_int(...)));
$state = ks_state_read($dir);
$owned = hash_equals((string) ($state['owner'] ?? ''), (string) $_SESSION['kasmin_owner']);
if (! $owned) {
    $done = array_values(array_intersect($done, [1])); // the database of another browser (or none): step 2 again
}
$checks = ks_requirements($target, lang: $lang);
$groups = ks_requirements_groups($checks);
$requirementsOk = array_reduce($checks, static fn (bool $ok, array $c): bool => $ok && $c['ok'], true);
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$step = isset($_REQUEST['step']) && ctype_digit((string) $_REQUEST['step']) ? (int) $_REQUEST['step'] : null;
$work = $post ? ($_POST['action'] ?? '') === 'work' : isset($_GET['work']);
$json = str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');

if ($post) {
    try {
        if (! hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
            throw new RuntimeException($lang === 'en' ? 'Session expired, please reload the page.' : 'Die Sitzung ist abgelaufen, bitte laden Sie die Seite neu.');
        }
        if (trim((string) ($_POST['code'] ?? '')) !== '') {
            // The access code opens the session; a new session id, so that one known before does not count.
            if (! ks_check_access_code($dir, (string) $_POST['code'], ks_client_address($_SERVER, $dir))) {
                throw new RuntimeException($lang === 'en' ? 'Wrong access code.' : 'Falscher Zugangscode.');
            }
            session_regenerate_id(true);
            ks_unlock($_SESSION, $accessCode);
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
        $step = $step ?? 2;
        $work = false;
    }
}
$unlocked = ks_unlocked($_SESSION, $accessCode);

// Step 1: the requirements and the disclaimer (already in the very first installer).
if ($post && $error === null && $step === 1 && ($_POST['action'] ?? '') === 'next') {
    try {
        if (! $requirementsOk) {
            throw new RuntimeException(ks_t('step1.not_met', $lang));
        }
        if ($subfolder !== '') {
            throw new RuntimeException(ks_t('step1.subfolder_short', $lang));
        }
        if ($ignoresHtaccess && empty($_POST['server_configured'])) {
            throw new RuntimeException(ks_t('step1.htaccess_short', $lang));
        }
        if (empty($_POST['disclaimer'])) {
            throw new RuntimeException(ks_t('step1.disclaimer_required', $lang));
        }
        $_SESSION['kasmin_done'] = $done = array_values(array_unique([...$done, 1]));
        header('Location: ?step=2', true, 303);
        exit;
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

// Step 2: the database – checked with "Check and continue"; only then the list of versions.
$known = $owned && is_array($state['db'] ?? null) ? $state['db'] : []; // never the database of another browser
$db = ks_database_input($post && $step === 2 ? $_POST : ['db_driver' => $known['driver'] ?? '', 'db_host' => $known['host'] ?? '',
    'db_port' => $known['port'] ?? '', 'db_name' => $known['name'] ?? '', 'db_user' => $known['user'] ?? '', 'db_prefix' => $known['prefix'] ?? KASMIN_DEFAULT_PREFIX,
    'db_tls' => $known['tls'] ?? 'none', 'db_ca' => $known['ca'] ?? '']);
if ($post && $error === null && $step === 2 && ($_POST['action'] ?? '') === 'next') {
    try {
        if (! in_array(1, $done, true)) {
            throw new RuntimeException(ks_t('steps.locked', $lang));
        }
        if (! ks_valid_prefix($db['prefix'])) {
            throw new RuntimeException(ks_t('step2.wrong.prefix', $lang, ['max' => KASMIN_MAX_PREFIX]));
        }
        foreach (['host' => KASMIN_HOST_PATTERN, 'port' => KASMIN_PORT_PATTERN] as $field => $pattern) {
            if (preg_match('/^(?:'.$pattern.')$/D', $db[$field]) !== 1) {
                throw new RuntimeException(ks_t('step2.wrong.'.$field, $lang));
            }
        }
        // Before the database is asked: the values must come back from .env as they were entered.
        ks_check_env_values(['DB_HOST' => $db['host'], 'DB_PORT' => $db['port'], 'DB_DATABASE' => $db['name'], 'DB_USERNAME' => $db['user'], 'DB_PASSWORD' => $db['password']]);
        // Without the access code only with a local database – else the page explains why the code is needed.
        $locality = $unlocked ? null : ks_database_locality($db['host'], ks_own_addresses($_SERVER));
        if ($locality !== null && ! $locality['local']) {
            $needCode = ks_locality_message($locality, $lang);
        } elseif (! $unlocked && $window === 0) {
            $needCode = ks_window_message($lang, @filemtime($scriptFile) ?: null);
        } else {
            // Without the code, a host name is tested at the address that was found local (no second DNS answer).
            $address = $locality !== null && $locality['kind'] === 'name' ? (string) array_key_first($locality['addresses']) : null;
            // Counted (and refused when used up) before the database is asked.
            if (! $unlocked) {
                $until = ks_database_test_allowed($dir, ks_client_address($_SERVER, $dir), $accessCode);
                if ($until !== null) {
                    throw new RuntimeException(ks_database_tests_message($until, $lang));
                }
            }
            $server = ks_test_database($db, $address);
            // A database with tables in it is used all the same, but only after a note on what is there (once per list of
            // tables and prefix: the second click goes on).
            $found = ks_database_tables($db, $address);
            $notice = ks_tables_notice($found, $db['prefix'], $lang);
            $ack = hash('sha256', $db['prefix'].'|'.implode(',', $found));
            if ($notice !== null && ! hash_equals($ack, (string) ($_POST['tables_ack'] ?? ''))) {
                throw new KasminTablesNotice($notice, $ack);
            }
            ks_mark_database_checked($_SESSION, max($window, $unlocked ? KASMIN_UNLOCK_TTL : 0));
            // A new database starts the version step again: a download of before is dropped.
            if (is_array($state['job'] ?? null)) {
                ks_job_drop($state['job']);
            }
            $state = ['owner' => $_SESSION['kasmin_owner'], 'db' => $db, 'address' => $address, 'server' => $server];
            ks_state_write($dir, $state);
            $_SESSION['kasmin_done'] = $done = [1, 2];
            header('Location: ?step=3', true, 303);
            exit;
        }
    } catch (KasminTablesNotice $e) {
        [$tablesNotice, $tablesAck] = [$e->getMessage(), $e->ack];
    } catch (Throwable $e) {
        $error = ks_database_problem($e, $lang);
    }
}

// The release list: only after the database answered, at most one request to GitHub per call, kept for 10 minutes in the
// session (0.47.1). A reached limit of GitHub says when it ends.
$databaseChecked = in_array(2, $done, true) && ($unlocked || ks_database_checked($_SESSION));
$githubReleases = $githubError = null;
$unpacked = $packaged ? ks_unpacked_version($target) : null;
$showStep = ks_current_step($work ? 3 : $step, $done);
if ($showStep === 3 && $unpacked === null) {
    [$githubReleases, $githubError] = ks_web_releases($_SESSION, $lang, $accessCode, null, null, $databaseChecked);
}
$releases = $githubReleases === null ? [] : ks_release_list($development, null, $githubReleases);
$server = is_array($state['server'] ?? null) ? $state['server'] : null;

/**
 * The requirements of a release against this server, kept in the session (one download of its requirements.json).
 *
 * @param  array<string, mixed>  $release
 * @return list<string>
 */
$problemsOf = static function (array $release) use ($server, $lang): array {
    $key = 'kasmin_req_'.$release['tag'];
    if (! array_key_exists($key, $_SESSION)) {
        $_SESSION[$key] = ks_release_requirements($release);
    }

    return ks_release_problems(is_array($_SESSION[$key]) ? $_SESSION[$key] : ks_requirements_spec(), $server, $lang);
};

// Step 3: the version – downloaded, checked and unpacked in stages, or the files of the package checked (ZIP way).
if ($post && $error === null && $step === 3 && ($_POST['action'] ?? '') === 'next') {
    try {
        if (! $databaseChecked || ! $owned) {
            throw new RuntimeException(ks_t('steps.locked', $lang));
        }
        // The public address of the installation (the address of this page, from the browser) becomes APP_URL; /install
        // shows it once more.
        $appUrl = rtrim(trim((string) ($_POST['app_url'] ?? '')), '/');
        if ($appUrl === '') {
            $appUrl = ks_detected_url($_SERVER);
        }
        if (($problem = ks_public_url_problem($appUrl, $lang)) !== null) {
            throw new RuntimeException($problem);
        }
        @mkdir($target, 0755, true);
        ks_remove_old_work($target);
        if ($unpacked !== null) {
            $job = ks_job_check($target);
        } else {
            if ($githubReleases === null) {
                throw new RuntimeException((string) $githubError);
            }
            $release = ks_pick_release($releases, (string) ($_POST['release'] ?? ''));
            if ($release === null) {
                throw new RuntimeException('Release not found.');
            }
            // A version this server cannot run is never downloaded – the page names why, an older one can be chosen.
            if (($problems = $problemsOf($release)) !== []) {
                throw new RuntimeException(ks_t('version.red', $lang, ['version' => $release['name']])."\n\n".implode("\n\n", $problems));
            }
            // A release without a signature only after the warning in the form, and only one from before the signatures.
            $allowUnsigned = ! empty($_POST['allow_unsigned']) && ks_unsigned_allowed($release['tag']);
            if (KASMIN_RELEASE_KEYS !== [] && $release['sig'] === null && ! ks_unsigned_allowed($release['tag'])) {
                throw new RuntimeException('The package has no signature, so nobody can tell whether it comes from the Kasmin project. Nothing was installed. / Das Paket hat keine Signatur, daher lässt sich nicht prüfen, ob es vom Kasmin-Projekt stammt. Es wurde nichts installiert.');
            }
            // A development build, a pre-release or an older release only after the box "Not signed" was ticked – never silently.
            $signature = ks_signature_kind($release);
            if (ks_needs_unsigned_confirmation($signature) && ! $allowUnsigned) {
                throw new RuntimeException(ks_t('step3.unsigned_required', $lang, ['version' => $release['name']]));
            }
            ks_check_target($target, [basename($scriptFile)]);
            $job = ks_job_new($target.'/'.KASMIN_WORK_PREFIX.bin2hex(random_bytes(8)), ['zip' => $release['zip'], 'sha' => $release['sha'], 'sig' => $release['sig'],
                'name' => ks_package_name($release['tag']), 'allow_unsigned' => $allowUnsigned]) + ['target' => $target, 'keep' => [basename($scriptFile)], 'version' => $release['name'], 'signature' => $signature];
        }
        if (is_array($state['job'] ?? null)) {
            ks_job_drop($state['job']);
        }
        $state['job'] = $job;
        $state['app_url'] = $appUrl;
        ks_state_write($dir, $state);
        header('Location: ?step=3', true, 303);
        exit;
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
// Back from the version: the download of before is dropped (a new choice starts it again).
if ($post && $error === null && $step === 3 && ($_POST['action'] ?? '') === 'cancel' && $owned && is_array($state['job'] ?? null)) {
    ks_job_drop($state['job']);
    unset($state['job']);
    ks_state_write($dir, $state);
    header('Location: ?step=3', true, 303);
    exit;
}

/**
 * One piece of work of the running job: a POST of the page (fetch, with the token of the form) or – without JavaScript –
 * the address of the automatic reload with the one-time value of the last answer. Only one at a time (a lock on the state file).
 * At the end the files are moved into the folder, .env is written, the script deletes itself and hands over to /install.
 *
 * @return array{phase: string, percent: int, text: string, nonce: string, error?: string, handover?: string, left?: list<string>, verified?: string}
 */
/**
 * The result of the check of the package, once it is checked – "Checksum ✓, signature ✓" or why there is no signature
 * (ks_signature_kind()); "" while it is being downloaded or for the files of the ZIP way.
 *
 * @param  array<string, mixed>  $job
 */
$verified = static function (array $job) use ($lang): string {
    $kind = $job['signature'] ?? null;

    return is_string($kind) && in_array($job['phase'] ?? '', ['extract', 'unpacked'], true) ? ks_t('progress.verified_'.$kind, $lang) : '';
};
$runStep = static function () use (&$state, $dir, $target, $scriptFile, $packaged, $lang, $done, $owned, $databaseChecked, $verified): array {
    if (! in_array(2, $done, true) || ! $owned || ! $databaseChecked || ! is_array($state['job'] ?? null)) {
        throw new RuntimeException(ks_t('steps.locked', $lang));
    }
    // A lock file of its own: ks_state_write() locks the state file itself while it writes.
    $lock = fopen($dir.'/'.KASMIN_WORK_PREFIX.'lock', 'c');
    if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
        return ['phase' => 'busy', 'percent' => ks_job_percent($state['job']), 'text' => ks_t('progress.busy', $lang), 'nonce' => (string) $_SESSION['kasmin_nonce']];
    }
    try {
        @set_time_limit(60);
        $state = ks_state_read($dir); // what another request may have done in the meantime
        $job = $state['job'];
        $start = microtime(true);
        do { // several small pieces while there is time (a piece of the download is one request to GitHub)
            try {
                $job = ks_job_step($job);
            } catch (Throwable $e) {
                // A damaged download starts again; the message says why.
                ks_job_drop($job);
                unset($state['job']);
                ks_state_write($dir, $state);

                throw $e;
            }
        } while (in_array($job['phase'], ['extract', 'check'], true) && microtime(true) - $start < 8);
        $state['job'] = $job;
        ks_state_write($dir, $state);
        $_SESSION['kasmin_nonce'] = bin2hex(random_bytes(16));
        if (! in_array($job['phase'], ['unpacked', 'checked'], true)) {
            $text = match ($job['phase']) {
                'download' => ks_t('progress.download', $lang, ['done' => ks_megabytes($job['offset']), 'total' => ks_megabytes($job['total'])]),
                'verify' => ks_t('progress.verify', $lang),
                'extract' => ks_t('progress.extract', $lang, ['done' => (int) $job['index'], 'total' => (int) $job['count']]),
                default => ks_t('progress.check', $lang, ['done' => (int) $job['index'], 'total' => (int) $job['count']]),
            };

            return ['phase' => (string) $job['phase'], 'percent' => ks_job_percent($job), 'text' => $text, 'nonce' => (string) $_SESSION['kasmin_nonce'], 'verified' => $verified($job)];
        }
        if ($job['phase'] === 'checked' && $job['bad'] !== []) {
            unset($state['job']);
            ks_state_write($dir, $state);
            throw new RuntimeException(ks_t('progress.damaged', $lang, ['count' => count($job['bad']), 'files' => implode(', ', array_slice($job['bad'], 0, 10))]));
        }
        if ($job['phase'] === 'unpacked') {
            ks_move_unpacked($job['work'].'/unpack', $target);
            ks_remove_tree((string) $job['work']);
        }
        // The database once more, as it will be used: then .env with the one-time token of /install.
        $token = ks_write_env($target, $state['db'], (string) $state['app_url'], true);
        @unlink($dir.'/'.KASMIN_WORK_PREFIX.'lock');
        $left = ks_cleanup($dir, $packaged ? $dir.'/'.KASMIN_STATE_FILE : $scriptFile);

        return ['phase' => 'done', 'percent' => 100, 'text' => ks_t('progress.done', $lang), 'nonce' => '', 'handover' => ks_handover_form((string) $state['app_url'], $token, $lang), 'left' => $left,
            'verified' => $verified($job)];
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
};

$result = null;
if ($work && $error === null) {
    try {
        if (! $post && ! hash_equals((string) $_SESSION['kasmin_nonce'], (string) $_GET['work'])) {
            throw new RuntimeException(ks_t('progress.reload', $lang));
        }
        $result = $runStep();
    } catch (Throwable $e) {
        $result = ['phase' => 'error', 'percent' => 0, 'text' => '', 'nonce' => (string) $_SESSION['kasmin_nonce'], 'error' => $e->getMessage()];
        $error = $e->getMessage();
    }
    if ($result['phase'] === 'done') {
        // The script and its files go, and so does the session of the script; the token goes to /install in a POST request.
        $_SESSION = [];
        session_destroy();
        setcookie('kasmin_setup', '', ['expires' => 1, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict']);
    }
    if ($post && $json) {
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        echo json_encode($result);
        exit;
    }
}

if ($showStep === 3 && $githubReleases === null && $unpacked === null && $result === null) {
    $error ??= $githubError;
}
$job = is_array($state['job'] ?? null) && $owned ? $state['job'] : null;
$running = $job !== null && $error === null && ($result === null || ! in_array($result['phase'], ['done', 'error'], true));
$askCode = ! $unlocked && ($needCode !== null || ($window === 0 && $showStep === 2));
$selected = (string) ($_POST['release'] ?? $_GET['release'] ?? '');
$current = $showStep === 3 && $unpacked === null && ! $running ? ks_pick_release($releases, $selected) : null;
$currentProblems = $current !== null ? $problemsOf($current) : [];
$newNonce = (string) ($_SESSION['kasmin_nonce'] ?? '');
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="no-referrer">
    <title>Kasmin Setup</title>
    <?php if ($running) { // without JavaScript the page reloads itself for the next piece of work?>
    <noscript><meta http-equiv="refresh" content="1;url=?step=3&amp;work=<?= $h($newNonce) ?>"></noscript>
    <?php } ?>
    <style>
        /* Neutral background, dark text, the green of Kasmin for buttons, links and active elements
           only; the values and their contrast in ks_palette_css(), the same in the web installer (/install). */
        <?= ks_palette_css() ?>

        body { font-family: system-ui, sans-serif; margin: 0; padding: 1.5rem 1rem; background: var(--ks-page); color: var(--ks-text); line-height: 1.45; }
        main { max-width: 42rem; margin: 0 auto; background: var(--ks-surface); border: 1px solid var(--ks-line); border-radius: 1rem; padding: 1.25rem 1.5rem; box-shadow: 0 1px 3px rgba(0,0,0,.06); }
        a { color: var(--ks-link); text-underline-offset: .15em; }
        a:hover { text-decoration-thickness: 2px; }
        a:focus-visible, button:focus-visible, .button:focus-visible, input:focus-visible, select:focus-visible, summary:focus-visible { outline: 3px solid var(--ks-focus); outline-offset: 2px; }
        label { display: block; margin: .75rem 0 .25rem; font-weight: 600; }
        input, select { width: 100%; box-sizing: border-box; padding: .6rem; border: 1px solid var(--ks-field); border-radius: .5rem; font-size: 1rem; background: var(--ks-surface); color: var(--ks-text); }
        input[type=checkbox] { width: 1.25rem; height: 1.25rem; flex-shrink: 0; accent-color: var(--ks-primary); }
        button, .button { display: inline-block; box-sizing: border-box; min-height: 2.75rem; margin-top: 1.25rem; padding: .75rem 1.2rem; border: 2px solid var(--ks-primary); border-radius: .5rem; background: var(--ks-primary); color: var(--ks-on-primary); font-size: 1rem; font-weight: 600; text-decoration: none; cursor: pointer; }
        button:hover:not(:disabled), .button:hover { background: var(--ks-primary-hover); border-color: var(--ks-primary-hover); }
        button:disabled { opacity: .55; cursor: not-allowed; }
        button.secondary, .button.secondary { background: var(--ks-surface); color: var(--ks-text); border: 2px solid var(--ks-field); }
        button.secondary:hover:not(:disabled), .button.secondary:hover { background: var(--ks-page); color: var(--ks-text); border-color: var(--ks-text); }
        .actions { display: flex; justify-content: space-between; gap: .75rem; flex-wrap: wrap; }
        .error, .red { background: var(--ks-error-bg); color: var(--ks-error-text); border-left: 4px solid var(--ks-error-edge); padding: .75rem; border-radius: .5rem; }
        .error { white-space: pre-line; }
        .red { padding: .5rem .75rem; margin-top: .5rem; }
        .field-error { margin: .25rem 0 0; color: var(--ks-error-text); font-weight: 600; font-size: .95rem; }
        .field-error::before { content: '✕ '; content: '✕ ' / ''; }
        [aria-invalid=true] { border-color: var(--ks-error-edge); box-shadow: 0 0 0 1px var(--ks-error-edge); }
        .notice { background: var(--ks-warning-bg); color: var(--ks-warning-text); border-left: 4px solid var(--ks-warning-edge); padding: .25rem .75rem; border-radius: .5rem; margin: .75rem 0; }
        .ok { background: var(--ks-success-bg); color: var(--ks-success-text); border-left: 4px solid var(--ks-success-edge); padding: .75rem; border-radius: .5rem; }
        .explain { background: var(--ks-info-bg); color: var(--ks-info-text); border-left: 4px solid var(--ks-info-edge); border-radius: .5rem; padding: .25rem .75rem; margin: .5rem 0 1rem; font-size: .95rem; }
        .error a, .red a, .notice a, .ok a, .explain a { color: inherit; }
        .row { display: flex; gap: .5rem; align-items: center; }
        .row label { margin: 0; }
        .grid { display: grid; grid-template-columns: 1fr 7rem; gap: .5rem; }
        .grid label { margin-top: .75rem; }
        small, .hint { color: var(--ks-muted); }
        .checks { list-style: none; padding: 0; }
        .checks li { padding: .35rem 0; border-bottom: 1px solid var(--ks-line); }
        .checks .bad { color: var(--ks-error-text); font-weight: 600; }
        details summary { cursor: pointer; }
        .bar { height: 1.2rem; background: var(--ks-step-current-bg); border: 1px solid var(--ks-field); border-radius: .6rem; overflow: hidden; }
        .bar > div { height: 100%; background: var(--ks-primary); transition: width .3s; }
        .verified { font-weight: 600; }
        .sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
        pre { white-space: pre-wrap; font-size: .85rem; }
    </style>
</head>
<body>
<main>
    <p style="text-align:right"><a href="?lang=de&amp;step=<?= $showStep ?>">Deutsch</a> · <a href="?lang=en&amp;step=<?= $showStep ?>">English</a></p>
    <h1>Kasmin Setup</h1>
    <?= ks_step_bar($result !== null && $result['phase'] === 'done' ? 4 : $showStep, $result !== null && $result['phase'] === 'done' ? [1, 2, 3] : $done, $lang, $running || ($result['phase'] ?? '') === 'done') ?>
    <?php if ($error && ! $running) { ?><div class="error" role="alert"><?= $paragraphs($error) ?></div><?php } ?>
    <?php if ($result !== null && $result['phase'] === 'done') { ?>
        <div class="ok" data-handover>
            <?php if (($result['verified'] ?? '') !== '') { ?><p class="verified" data-verified><?= $h((string) $result['verified']) ?></p><?php } ?>
            <p><?= $tt($packaged ? 'done.text_packaged' : 'done.text') ?></p>
            <?php if (($result['left'] ?? []) !== []) { ?><p class="error"><?= $tt('done.left') ?> <code><?= $h(implode(', ', $result['left'])) ?></code></p><?php } ?>
            <?= (string) $result['handover'] ?>
            <p><small><?= $tt('done.fallback') ?></small></p>
        </div>
    <?php } elseif ($showStep === 1) { ?>
        <h2><?= $tt('step1.title') ?></h2>
        <div class="explain"><?= $paragraphs(ks_t('step1.explain', $lang)) ?><p><a href="<?= $h($docs) ?>" target="_blank" rel="noopener"><?= $tt('common.docs') ?></a></p></div>
        <ul class="checks" data-requirements>
            <?php foreach ($groups['php']['items'] as $c) { ?><li class="<?= $c['ok'] ? '' : 'bad' ?>"><?= $c['ok'] ? '✓' : '✗' ?> <?= $h($c['label']) ?></li><?php } ?>
            <li class="<?= $groups['extensions']['ok'] ? '' : 'bad' ?>" data-extensions>
                <details<?= $groups['extensions']['ok'] ? '' : ' open' ?>>
                    <summary><?= $groups['extensions']['ok'] ? '✓' : '✗' ?> <?= $tt('step1.extensions', ['ok' => count(array_filter($groups['extensions']['items'], static fn ($c) => $c['ok'])), 'total' => count($groups['extensions']['items'])]) ?></summary>
                    <ul><?php foreach ($groups['extensions']['items'] as $c) { ?><li class="<?= $c['ok'] ? '' : 'bad' ?>"><?= $c['ok'] ? '✓' : '✗' ?> <?= $h($c['label']) ?></li><?php } ?></ul>
                </details>
            </li>
            <?php foreach ($groups['writable']['items'] as $c) { ?><li class="<?= $c['ok'] ? '' : 'bad' ?>"><?= $c['ok'] ? '✓' : '✗' ?> <?= $tt('step1.writable') ?> <code><?= $h($target) ?></code></li><?php } ?>
        </ul>
        <?php if ($subfolder !== '') { ?>
            <div class="error" role="alert" data-subfolder><?= $paragraphs(ks_t('step1.subfolder', $lang, ['folder' => $subfolder])) ?></div>
        <?php } ?>
        <form method="post" action="?step=1">
            <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
            <input type="hidden" name="step" value="1">
            <input type="hidden" name="action" value="next">
            <?php if ($ignoresHtaccess) { ?>
                <div class="error" role="alert" data-htaccess><?= $paragraphs(ks_t('step1.htaccess', $lang, ['server' => (string) ($_SERVER['SERVER_SOFTWARE'] ?? ''), 'public' => $target.'/public'])) ?>
                    <p><a href="<?= $h($docsAt('installation/troubleshooting', 'htaccess')) ?>" target="_blank" rel="noopener" data-htaccess-docs><?= $tt('step1.htaccess_docs') ?></a></p>
                    <div class="row"><input type="checkbox" id="server_configured" name="server_configured" value="1"><label for="server_configured" style="margin:0"><?= $tt('step1.htaccess_done') ?></label></div>
                </div>
            <?php } ?>
            <h3><?= $tt('step1.disclaimer_title') ?></h3>
            <p><small><?= $tt('step1.disclaimer') ?></small></p>
            <div class="row" data-disclaimer><input type="checkbox" id="disclaimer" name="disclaimer" value="1" required <?= in_array(1, $done, true) ? 'checked' : '' ?>><label for="disclaimer" style="margin:0"><?= $tt('step1.disclaimer_accept') ?></label></div>
            <div class="actions"><span></span><button type="submit" <?= $requirementsOk ? '' : 'disabled' ?>><?= $tt('common.next') ?></button></div>
        </form>
    <?php } elseif ($showStep === 2) { ?>
        <h2><?= $tt('step2.title') ?></h2>
        <div class="explain"><?= $paragraphs(ks_t('step2.explain', $lang)) ?><p><a href="<?= $h($docsAt('installation/web-hosting', 'database')) ?>" target="_blank" rel="noopener"><?= $tt('common.docs') ?></a></p></div>
        <?php if (! $unlocked && $window > 0 && $needCode === null) { ?>
            <div class="notice" data-window><p><?= $tt('step2.window', ['minutes' => max(1, (int) ceil($window / 60))]) ?></p></div>
        <?php } ?>
        <form method="post" action="?step=2">
            <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
            <input type="hidden" name="step" value="2">
            <input type="hidden" name="action" value="next">
            <?php if ($askCode) { ?>
                <div class="notice" role="alert" data-code-needed>
                    <?= $needCode !== null ? $paragraphs($needCode) : ($window === 0 ? $paragraphs(ks_window_message($lang, @filemtime($scriptFile) ?: null)) : '') ?>
                    <h3><?= $tt('code.title') ?></h3>
                    <?= $paragraphs(ks_t('code.explain', $lang, ['file' => KASMIN_CODE_FILE])) ?>
                    <p><a href="<?= $h($docsAt('installation/technical/installer', 'access_code')) ?>" target="_blank" rel="noopener"><?= $tt('code.docs') ?></a></p>
                    <label for="code"><?= $tt('code.label') ?></label>
                    <input id="code" name="code" autocomplete="off" <?= $window === 0 ? 'required' : '' ?>>
                </div>
            <?php } ?>
            <?php if ($tablesNotice !== null) { ?>
                <div class="notice" role="status" data-tables-notice><?= $paragraphs($tablesNotice) ?>
                    <p><strong><?= $tt('step2.tables_again') ?></strong></p>
                    <input type="hidden" name="tables_ack" value="<?= $h((string) $tablesAck) ?>">
                </div>
            <?php } ?>
            <label for="db_driver"><?= $tt('step2.driver') ?></label>
            <select id="db_driver" name="db_driver"><option value="mariadb">MariaDB</option><option value="mysql" <?= $db['driver'] === 'mysql' ? 'selected' : '' ?>>MySQL</option></select>
            <div class="grid">
                <div><label for="db_host"><?= $tt('step2.host') ?></label><input id="db_host" name="db_host" value="<?= $h($db['host'] !== '' ? $db['host'] : 'localhost') ?>" required pattern="<?= $h(KASMIN_HOST_PATTERN) ?>" data-wrong="<?= $tt('step2.wrong.host') ?>"></div>
                <div><label for="db_port"><?= $tt('step2.port') ?></label><input id="db_port" name="db_port" inputmode="numeric" value="<?= $h($db['port']) ?>" pattern="<?= $h(KASMIN_PORT_PATTERN) ?>" data-wrong="<?= $tt('step2.wrong.port') ?>"></div>
            </div>
            <label for="db_name"><?= $tt('step2.name') ?></label><input id="db_name" name="db_name" value="<?= $h($db['name']) ?>" required>
            <label for="db_user"><?= $tt('step2.user') ?></label><input id="db_user" name="db_user" value="<?= $h($db['user']) ?>" required autocomplete="off">
            <label for="db_password"><?= $tt('step2.password') ?></label><input id="db_password" type="password" name="db_password" autocomplete="new-password">
            <small><?= $tt('step2.password_hint') ?></small>
            <label for="db_tls"><?= $tt('step2.tls') ?></label>
            <select id="db_tls" name="db_tls" data-db-tls>
                <option value="none"><?= $tt('step2.tls_none') ?></option>
                <option value="tls" <?= $db['tls'] === 'tls' ? 'selected' : '' ?>><?= $tt('step2.tls_tls') ?></option>
            </select>
            <small><?= $tt('step2.tls_hint') ?></small>
            <div id="db_ca_box" data-db-ca <?= $db['tls'] === 'tls' ? '' : 'hidden' ?>>
                <label for="db_ca"><?= $tt('step2.ca') ?></label><input id="db_ca" name="db_ca" value="<?= $h($db['ca']) ?>" autocomplete="off" placeholder="/home/…/ca.pem">
                <small><?= $tt('step2.ca_hint') ?></small>
            </div>
            <noscript><style>#db_ca_box { display: block !important; }</style></noscript>
            <label for="db_prefix"><?= $tt('step2.prefix') ?></label>
            <input id="db_prefix" name="db_prefix" value="<?= $h($db['prefix']) ?>" maxlength="<?= KASMIN_MAX_PREFIX ?>" pattern="[a-z_][a-z0-9_]*" data-wrong="<?= $tt('step2.wrong.prefix', ['max' => KASMIN_MAX_PREFIX]) ?>" autocomplete="off">
            <small><?= $tt('step2.prefix_hint') ?></small>
            <div class="actions"><a class="button secondary" href="?step=1"><?= $tt('common.back') ?></a><button type="submit"><?= $tt('step2.check') ?></button></div>
        </form>
        <script>(function () { var s = document.getElementById('db_tls'), b = document.getElementById('db_ca_box'); if (s && b) { s.addEventListener('change', function () { b.hidden = s.value !== 'tls'; }); } })();</script>
    <?php } else { ?>
        <h2><?= $tt('step3.title') ?></h2>
        <?php if (! $running) { ?>
            <div class="explain"><?= $paragraphs(ks_t($unpacked !== null ? 'step3.explain_unpacked' : 'step3.explain', $lang)) ?><p><a href="<?= $h($docsAt('installation/web-hosting', 'version', $current['tag'] ?? null)) ?>" target="_blank" rel="noopener"><?= $tt('common.docs') ?></a></p></div>
        <?php } ?>
        <?php if ($running) { ?>
            <div id="progress" data-progress>
                <p><strong><?= $h(isset($job['version']) ? ks_t('progress.title', $lang, ['version' => (string) $job['version']]) : ks_t('progress.title_check', $lang, ['version' => (string) $unpacked])) ?></strong></p>
                <div class="bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int) ($result['percent'] ?? ks_job_percent($job)) ?>"><div id="bar" style="width:<?= (int) ($result['percent'] ?? ks_job_percent($job)) ?>%"></div></div>
                <p id="status" role="status"><?= $h((string) ($result['text'] ?? ks_t('progress.resume', $lang))) ?></p>
                <p id="verified" class="ok verified" role="status" data-verified <?= $verified($job) === '' ? 'hidden' : '' ?>><?= $h($verified($job)) ?></p>
                <p id="problem" class="error" role="alert" hidden></p>
                <form method="post" action="?step=3" id="work">
                    <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
                    <input type="hidden" name="step" value="3">
                    <input type="hidden" name="action" value="work">
                    <noscript><p><small><?= $tt('progress.noscript') ?></small></p></noscript>
                </form>
                <form method="post" action="?step=3">
                    <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
                    <input type="hidden" name="step" value="3">
                    <input type="hidden" name="action" value="cancel">
                    <button type="submit" class="secondary"><?= $tt('progress.cancel') ?></button>
                </form>
            </div>
            <script>
            (function () {
                var form = document.getElementById('work'), bar = document.getElementById('bar'), status = document.getElementById('status'), problem = document.getElementById('problem'), verified = document.getElementById('verified'), failures = 0;
                if (!window.fetch || !window.FormData) { form.submit(); return; } // the fallback: the form sends itself, piece by piece
                function next() {
                    fetch(location.pathname + '?step=3', { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
                        .then(function (r) { return r.json(); })
                        .then(function (j) {
                            failures = 0;
                            bar.style.width = j.percent + '%';
                            bar.parentNode.setAttribute('aria-valuenow', j.percent);
                            if (j.text) { status.textContent = j.text; }
                            if (j.error) { problem.textContent = j.error; problem.hidden = false; setTimeout(function () { location.href = '?step=3'; }, 6000); return; }
                            if (j.verified) { verified.textContent = j.verified; verified.hidden = false; }
                            if (j.handover) {
                                // The result of the check stays in view during the countdown to /install.
                                var box = document.getElementById('progress'), script, run = document.createElement('script');
                                box.innerHTML = j.handover;
                                box.insertAdjacentElement('afterbegin', verified);
                                script = box.querySelector('script'); // a script set with innerHTML does not run
                                run.textContent = script.textContent;
                                script.replaceWith(run);
                                return;
                            }
                            setTimeout(next, j.phase === 'busy' ? 2000 : 50);
                        })
                        .catch(function () {
                            failures++;
                            status.textContent = <?= json_encode(ks_t('progress.retry', $lang)) ?>;
                            setTimeout(next, Math.min(30000, 2000 * failures)); // a stopped request goes on where it stopped
                        });
                }
                next();
            })();
            </script>
        <?php } else { ?>
        <form method="post" action="?step=3">
            <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
            <input type="hidden" name="step" value="3">
            <input type="hidden" name="action" value="next">
            <input type="hidden" name="app_url" id="app_url" value="<?= $h(ks_detected_url($_SERVER)) ?>">
            <script>document.getElementById('app_url').value = location.origin;</script>
            <?php if ($unpacked !== null) { ?>
                <p class="ok" data-unpacked><?= $tt('step3.found', ['version' => $unpacked]) ?></p>
            <?php } else { ?>
                <label for="release"><?= $development ? $tt('step3.branch') : $tt('step3.version') ?></label>
                <select id="release" name="release" required onchange="location.search='?step=3&release='+encodeURIComponent(this.value)<?= $development ? "+'&development=1'" : '' ?>">
                    <?php foreach ($releases as $r) { ?>
                        <option value="<?= $h($r['tag']) ?>" <?= $current !== null && $current['tag'] === $r['tag'] ? 'selected' : '' ?>><?= $h($r['name']) ?> (<?= $h($r['date']) ?>)<?= ks_needs_unsigned_confirmation(ks_signature_kind($r)) ? ' – '.$tt('step3.unsigned_mark') : '' ?></option>
                    <?php } ?>
                </select>
                <?php if ($currentProblems !== []) { ?>
                    <div class="red" role="alert" data-release-problems><?= $paragraphs(ks_t('version.red', $lang, ['version' => (string) $current['name']])."\n\n".implode("\n\n", $currentProblems)) ?></div>
                <?php } ?>
                <?php // Development builds only while GitHub lists one (or the mode is switched on); the choice changes the list above.
                if ($development || ($githubReleases !== null && ks_release_list(true, null, $githubReleases) !== [])) { ?>
                <div class="row" style="margin-top:1rem">
                    <input type="checkbox" id="dev" name="development" value="1" <?= $development ? 'checked' : '' ?> onchange="location.search='?step=3&development='+(this.checked?1:'')">
                    <label for="dev"><?= $tt('step3.development') ?></label>
                </div>
                <?php } ?>
                <?php if ($releases !== []) { // A label in front of the links, in both modes?>
                    <p data-changes><small><?= $tt('step3.changes') ?> <?= implode(' · ', array_map(static fn (array $r): string => '<a href="'.$h($r['url']).'" target="_blank" rel="noopener">'.$h($r['name']).'</a>', array_slice($releases, 0, KASMIN_MAX_RELEASES))) ?></small></p>
                <?php } ?>
                <?php if ($current !== null && ks_needs_unsigned_confirmation($kind = ks_signature_kind($current)) && ks_unsigned_allowed($current['tag'])) { ?>
                    <div class="notice" role="alert" data-allow-unsigned>
                        <p><strong><?= $tt('step3.unsigned_title') ?></strong></p>
                        <p><?= $tt('step3.unsigned_'.$kind, ['version' => (string) $current['name']]) ?></p>
                        <div class="row"><input type="checkbox" id="unsigned" name="allow_unsigned" value="1" required><label for="unsigned" style="font-weight:400"><?= $tt('step3.unsigned_confirm') ?></label></div>
                        <p><a href="<?= $h($docsAt('installation/technical/signature', 'signature')) ?>" target="_blank" rel="noopener"><?= $tt('step3.signature_docs') ?></a></p>
                    </div>
                <?php } ?>
                <p><small><?= $tt('step3.folder') ?> <code><?= $h($target) ?></code></small></p>
            <?php } ?>
            <div class="actions"><a class="button secondary" href="?step=2"><?= $tt('common.back') ?></a><button type="submit" <?= $currentProblems !== [] || ($unpacked === null && $releases === []) ? 'disabled' : '' ?>><?= $unpacked !== null ? $tt('step3.check_files') : $tt('step3.start') ?></button></div>
        </form>
        <?php } ?>
    <?php } ?>
</main>
<?php /* Every field is checked when it is left: the message below it, gone as soon as the value is right. Without JavaScript the browser checks before
         sending; this script always does. Nothing is said about a field that is unchanged and filled in. */ ?>
<script>(function () {
    var needed = <?= json_encode(ks_t('common.needed', $lang), JSON_HEX_TAG | JSON_HEX_AMP) ?>, tick = <?= json_encode(ks_t('common.needed_tick', $lang), JSON_HEX_TAG | JSON_HEX_AMP) ?>, pressed = false, later = null;
    function wrong(f) {
        if (f.type === 'checkbox') { return f.required && !f.checked ? tick : ''; }
        var v = f.value.trim();
        if (v === '') { return f.required ? needed : ''; }
        return f.pattern && !new RegExp('^(?:' + f.pattern + ')$').test(v) ? f.dataset.wrong || needed : '';
    }
    function say(f, text) {
        var id = f.id + '-error', p = document.getElementById(id);
        if (!p) {
            p = document.createElement('p'); p.id = id; p.className = 'field-error'; p.setAttribute('aria-live', 'polite');
            (f.closest('.row') || f).insertAdjacentElement('afterend', p); f.setAttribute('aria-describedby', id);
        }
        p.textContent = text; p.hidden = text === '';
        text ? f.setAttribute('aria-invalid', 'true') : f.removeAttribute('aria-invalid');
        return text === '';
    }
    // A message that comes while the mouse button is held down would move what is being clicked.
    document.addEventListener('pointerdown', function () { pressed = true; }, true);
    ['pointerup', 'pointercancel'].forEach(function (name) { document.addEventListener(name, function () { setTimeout(function () { pressed = false; if (later) { later(); later = null; } }, 0); }, true); });
    [].forEach.call(document.querySelectorAll('form'), function (form) {
        var fields = [].filter.call(form.elements, function (f) { return f.id && f.type !== 'hidden' && f.type !== 'submit'; });
        form.noValidate = true;
        fields.forEach(function (f) {
            f.addEventListener('blur', function () {
                function check() { if (document.activeElement !== f && (f.value !== f.defaultValue || f.value === '' || f.type === 'checkbox')) { say(f, wrong(f)); } }
                pressed ? later = check : check();
            });
            ['input', 'change'].forEach(function (name) { f.addEventListener(name, function () { if (f.getAttribute('aria-invalid') === 'true') { say(f, wrong(f)); } }); });
        });
        form.addEventListener('submit', function (event) {
            var first = fields.filter(function (f) { return f.offsetParent !== null && !say(f, wrong(f)); })[0];
            if (first) { event.preventDefault(); event.stopImmediatePropagation(); first.focus(); }
        }, true);
    });
})();</script>
</body>
</html>

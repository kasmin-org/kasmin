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
 * the file kasmin-setup-code.php next to the script (a PHP file that shows nothing when it is called over HTTP). After
 * 5 wrong codes the script locks; deleting kasmin-setup-code.php via FTP creates a new code.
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
const KASMIN_MAX_CODE_ATTEMPTS = 5;
// The oldest database servers Kasmin supports (0.46.2): the oldest versions that still receive security updates.
const KASMIN_MIN_MARIADB = '10.11';
const KASMIN_MIN_MYSQL = '8.4';

// ---------------------------------------------------------------------------------------------------------------
// Shared functions
// ---------------------------------------------------------------------------------------------------------------

/** Downloads over HTTPS only – also every redirect – with the certificate checked. */
function ks_http_get(string $url): string
{
    $headers = ['User-Agent: kasmin-setup', 'Accept: application/vnd.github+json'];
    if (function_exists('curl_init')) {
        if (! str_starts_with($url, 'https://')) {
            throw new RuntimeException("Only HTTPS downloads are allowed: {$url}");
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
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
        if (! is_string($body) || $status === 0 || $status >= 400) {
            throw new RuntimeException("Download failed ({$status}): {$url}");
        }

        return $body;
    }
    throw new RuntimeException("Too many redirects: {$url}");
}

/**
 * The releases, always fresh from GitHub: no cache, in particular none in the temporary folder, which other customers of
 * a shared server can write to (0.46.2) – the list says where the package comes from.
 *
 * @param  (callable(string): string)|null  $get  for tests
 * @return list<array<string, mixed>>
 */
function ks_github_releases(?callable $get = null): array
{
    $data = json_decode(($get ?? 'ks_http_get')('https://api.github.com/repos/'.KASMIN_REPO.'/releases?per_page=50'), true);
    if (! is_array($data)) {
        throw new RuntimeException('GitHub did not return a release list. Please try again later.');
    }

    return array_values(array_filter($data, 'is_array'));
}

/**
 * Official releases (newest first, at most 10) or development builds (one per branch). A package or checksum that is not
 * a download of a release of the Kasmin repository is ignored.
 *
 * @param  (callable(string): string)|null  $get  for tests
 * @return list<array{tag: string, name: string, date: string, url: string, zip: ?string, sha: ?string}>
 */
function ks_release_list(bool $development, ?callable $get = null): array
{
    $list = [];
    foreach (ks_github_releases($get) as $release) {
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
    foreach ($values as $key => $value) {
        $line = $key.'='.(preg_match('/[\s#"\'\\\\$]/', $value) ? '"'.addcslashes($value, '"\\$').'"' : $value);
        $pattern = '/^#?\s*'.preg_quote($key, '/').'=.*$/m';
        $env = preg_match($pattern, $env) ? (string) preg_replace($pattern, $line, $env, 1) : $env."\n".$line;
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
 * also counts wrong codes: after KASMIN_MAX_CODE_ATTEMPTS the script is locked until the file is deleted.
 *
 * @return array{code: string, attempts: int}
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
        if (file_put_contents($file, ks_code_file_content($code, 0), LOCK_EX) === false) {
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

function ks_code_file_content(string $code, int $attempts): string
{
    return "<?php exit; /* Kasmin set-up – this file shows nothing in the browser. Read it via FTP.\n"
        ."Access code: {$code}\n"
        ."Wrong codes: {$attempts} (after ".KASMIN_MAX_CODE_ATTEMPTS." the set-up is locked; delete this file for a new code)\n*/\n";
}

/** @return array{code: string, attempts: int} */
function ks_parse_code_file(string $content): array
{
    preg_match('/Access code: ([A-Z0-9-]+)/', $content, $code);
    preg_match('/Wrong codes: (\d+)/', $content, $attempts);

    return ['code' => $code[1] ?? '', 'attempts' => (int) ($attempts[1] ?? 0)];
}

/**
 * Checks a code typed in the browser (upper/lower case and dashes do not matter) and counts a wrong one – under a lock,
 * so parallel requests cannot try more codes than allowed. Throws when the script is locked.
 */
function ks_check_access_code(string $dir, string $input): bool
{
    ks_access_code($dir); // creates the file if it is missing
    $handle = fopen($dir.'/'.KASMIN_CODE_FILE, 'r+');
    if ($handle === false || ! flock($handle, LOCK_EX)) {
        throw new RuntimeException('The access code cannot be read.');
    }
    try {
        ['code' => $code, 'attempts' => $attempts] = ks_parse_code_file((string) stream_get_contents($handle));
        if ($code === '') {
            throw new RuntimeException('The file '.KASMIN_CODE_FILE.' is damaged. Delete it via FTP; the next call creates a new code.');
        }
        if ($attempts >= KASMIN_MAX_CODE_ATTEMPTS) {
            throw new RuntimeException('Too many wrong access codes: the set-up is locked. Delete the file '.KASMIN_CODE_FILE.' next to this script via FTP; the next call creates a new code. / Zu viele falsche Zugangscodes: Das Setup ist gesperrt. Löschen Sie die Datei '.KASMIN_CODE_FILE.' neben diesem Skript per FTP; der nächste Aufruf erzeugt einen neuen Code.');
        }
        $normal = static fn (string $value): string => (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($value));
        $ok = hash_equals($normal($code), $normal($input));
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, ks_code_file_content($code, $ok ? 0 : $attempts + 1));
        fflush($handle);

        return $ok;
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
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
        fwrite(STDERR, 'Error: '.$e->getMessage()."\n");
        exit(1);
    }
}

// ---------------------------------------------------------------------------------------------------------------
// Web
// ---------------------------------------------------------------------------------------------------------------

session_start();
$lang = ($_GET['lang'] ?? $_SESSION['lang'] ?? 'de') === 'en' ? 'en' : 'de';
$_SESSION['lang'] = $lang;
$t = static fn (string $de, string $en): string => htmlspecialchars($lang === 'en' ? $en : $de, ENT_QUOTES);
$h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES);

// Access code: only someone with access to the web space (FTP) can read it (see ks_access_code()).
$codeFile = __DIR__.'/'.KASMIN_CODE_FILE;
$error = $message = $installLink = null;
try {
    ks_access_code(__DIR__);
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
        if (! ks_check_access_code(__DIR__, (string) ($_POST['code'] ?? ''))) {
            throw new RuntimeException($lang === 'en' ? 'Wrong access code.' : 'Falscher Zugangscode.');
        }
        $target = rtrim((string) ($_POST['target'] ?? $target), '/');
        $tag = (string) ($_POST['release'] ?? '');
        $release = array_values(array_filter(ks_release_list($development), fn ($r) => $r['tag'] === $tag))[0] ?? null;
        if ($release === null || $release['zip'] === null) {
            throw new RuntimeException('Release not found.');
        }
        $db = [
            'driver' => ($_POST['db_driver'] ?? '') === 'mysql' ? 'mysql' : 'mariadb', 'host' => (string) $_POST['db_host'],
            'port' => (string) ($_POST['db_port'] ?: '3306'), 'name' => (string) $_POST['db_name'],
            'user' => (string) $_POST['db_user'], 'password' => (string) $_POST['db_password'],
        ];
        $scheme = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $appUrl = rtrim((string) ($_POST['app_url'] ?: $scheme.'://'.$_SERVER['HTTP_HOST']), '/');
        $installLink = $appUrl.'/install?token='.ks_install($release['zip'], $release['sha'], $target, $db, $appUrl);
        if (! empty($_POST['delete_self'])) {
            @unlink($codeFile);
            @unlink(__FILE__);
        }
        $message = $target;
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

try {
    $releases = ks_release_list($development);
} catch (Throwable $e) {
    $releases = [];
    $error ??= ($lang === 'en' ? 'GitHub is not reachable: ' : 'GitHub ist nicht erreichbar: ').$e->getMessage();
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
        <form method="post">
            <input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
            <label><?= $t('Zugangscode', 'Access code') ?></label>
            <input name="code" required autocomplete="off">
            <small><?= $t('Steht in der Datei kasmin-setup-code.php neben diesem Skript (per FTP lesen; im Browser zeigt sie nichts). Nach '.KASMIN_MAX_CODE_ATTEMPTS.' falschen Codes ist das Setup gesperrt, bis Sie die Datei löschen.', 'Found in the file kasmin-setup-code.php next to this script (read it via FTP; in the browser it shows nothing). After '.KASMIN_MAX_CODE_ATTEMPTS.' wrong codes the set-up is locked until you delete the file.') ?></small>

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
</main>
</body>
</html>

<?php

/*
 * The start file of a new installation of a demo instance (.github/workflows/deploy-demo.yml, "reinstall"; tests/ci/demo/reinstall.sh). It
 * stands in for the person who clicks through the set-up script: the functions of the signed kasmin-setup.php of the release download the
 * package on the server, check its signature and unpack it; this file only calls them, one short piece per request, and writes the settings
 * of a demo into .env. It is for the demos alone and not part of the package.
 *
 *   <root>/public/kasmin-start-<id>.php    this file, unchanged; the domain points to public/
 *   <root>/.kasmin-setup-<id>/             kasmin-setup.php, key.sha256 (the checksum of the key), the state, the download
 *
 * Every request is a POST with the key in X-Kasmin-Start and {"action": …, "settings": {…}} as JSON:
 *
 *   check   is there an empty web space with an empty database that can run Kasmin?
 *   step    one piece of work; again until the phase is "done"
 *   clean   removes this file and its folder, nothing else
 *
 * A web space or a database that is not empty is refused, and nothing in it is changed.
 */

declare(strict_types=1);

const DEMO_START = '/^kasmin-start-([0-9a-f]{32})\.php$/D';
const DEMO_WORK = '/^\.kasmin-setup-[0-9a-f]{32}$/D'; // the set-up script itself names its folders with 16 characters
// What a hoster may have put into public/. Not .htaccess or .user.ini: the package brings its own.
const DEMO_TOLERATED = ['.well-known', 'cgi-bin', '.ftpquota', 'error_log'];
// Cloudflare ends a request after 100 seconds, and one piece of a download may take 60.
const DEMO_SECONDS = 20;

/**
 * One call. $tables (the tables of the database) and $step (ks_job_step()) are replaced in the tests.
 *
 * @param  array<array-key, mixed>  $settings
 * @param  (callable(array<string, string>): list<string>)|null  $tables
 * @param  (callable(array<string, mixed>): array<string, mixed>)|null  $step
 * @return array{phase: string, percent: int}
 */
function demo_start(string $root, string $id, string $action, array $settings, ?callable $tables = null, ?callable $step = null): array
{
    $work = $root.'/'.KASMIN_WORK_PREFIX.$id;
    $settings = demo_settings($settings);
    $tables ??= demo_tables(...);
    if ($action === 'check') {
        demo_check($root, $id, $settings, $tables);
        demo_remove_leftovers($root, $id);
        $zip = KASMIN_DOWNLOAD_PREFIX.$settings['tag'].'/'.ks_package_name($settings['tag']);
        ks_state_write($work, ks_job_new($work, ['zip' => $zip, 'sha' => $zip.'.sha256', 'sig' => $zip.'.minisig', 'name' => ks_package_name($settings['tag']), 'allow_unsigned' => false]));

        return ['phase' => 'download', 'percent' => 0];
    }
    if ($action !== 'step') {
        throw new RuntimeException('Unknown action.');
    }
    $job = ks_state_read($work);
    if (! is_string($job['phase'] ?? null)) {
        throw new RuntimeException('Nothing was checked yet.');
    }
    $end = microtime(true) + DEMO_SECONDS;
    do {
        if ($job['phase'] === 'moving') {
            throw new RuntimeException('The set-up stopped while Kasmin was moved into the web space. Empty the web space and start again.');
        }
        if ($job['phase'] === 'unpacked') {
            demo_check($root, $id, $settings, $tables); // it took minutes: still empty?
            ks_state_write($work, ['phase' => 'moving'] + $job);
            demo_move($work, $root, $settings);
            $job = ks_job_check($root); // every file against the list of checksums of the package
        } elseif ($job['phase'] === 'checked') {
            // A .htaccess of the hoster was merged with the one of the package (ks_merge_htaccess()).
            $merged = str_contains((string) @file_get_contents($root.'/.htaccess'), 'kasmin-managed') ? [] : ['.htaccess'];
            $bad = array_diff(array_filter((array) ($job['bad'] ?? []), is_string(...)), $merged);
            if ($bad !== []) {
                throw new RuntimeException('These files are not as in the package: '.implode(', ', array_slice($bad, 0, 10)));
            }
            $job['phase'] = 'done';
        } elseif ($job['phase'] !== 'done') {
            $job = ($step ?? ks_job_step(...))($job);
        }
        ks_state_write($work, $job);
        $phase = is_string($job['phase'] ?? null) ? $job['phase'] : '';
        // Before the files are moved the request ends: only a workflow that is still there asks for that.
    } while (! in_array($phase, ['unpacked', 'done'], true) && microtime(true) < $end && ! is_file($work.'/stop'));

    return ['phase' => $phase, 'percent' => ks_job_percent($job)];
}

/**
 * The settings the workflow sends, each a text.
 *
 * @param  array<array-key, mixed>  $given
 * @return array<string, string>
 */
function demo_settings(array $given): array
{
    $settings = [];
    foreach (['tag', 'locale', 'url', 'app_key', 'db_name', 'db_user', 'db_password', 'mail_host', 'mail_user', 'mail_password', 'hook_token'] as $name) {
        $value = $given[$name] ?? null;
        if (! is_string($value) || $value === '') {
            throw new RuntimeException("The setting {$name} is missing.");
        }
        $settings[$name] = $value;
    }
    if (preg_match('/^v\d+\.\d+\.\d+$/D', $settings['tag']) !== 1 || ! in_array($settings['locale'], ['de', 'en'], true)) {
        throw new RuntimeException('The release or the language is not valid.');
    }
    ks_check_env_values($settings);

    return $settings;
}

/**
 * @param  array<string, string>  $settings
 * @return array<string, string>
 */
function demo_database(array $settings): array
{
    return ['driver' => 'mysql', 'host' => 'localhost', 'port' => '3306', 'name' => $settings['db_name'], 'user' => $settings['db_user'], 'password' => $settings['db_password'], 'prefix' => ''];
}

/**
 * The tables of the database; throws when it cannot be used.
 *
 * @param  array<string, string>  $db
 * @return list<string>
 */
function demo_tables(array $db): array
{
    ks_test_database($db);

    return ks_database_tables($db);
}

/**
 * Stops unless the web space and the database are empty and the server can run Kasmin. Changes nothing.
 *
 * @param  array<string, string>  $settings
 * @param  callable(array<string, string>): list<string>  $tables
 */
function demo_check(string $root, string $id, array $settings, callable $tables): void
{
    ks_check_target($root, ['public']);
    $foreign = array_filter(array_diff((array) scandir($root.'/public'), ['.', '..', ...DEMO_TOLERATED]), static fn (mixed $name): bool => preg_match(DEMO_START, (string) $name) !== 1);
    if ($foreign !== []) {
        throw new RuntimeException('The folder public is not empty: '.implode(', ', array_slice($foreign, 0, 10)).'. A demo is only installed on an empty web space.');
    }
    foreach (ks_requirements($root) as $check) {
        if (! $check['ok']) {
            throw new RuntimeException('Missing on this server: '.$check['label']);
        }
    }
    $found = $tables(demo_database($settings));
    if ($found !== []) {
        throw new RuntimeException('The database is not empty: '.count($found).' tables ('.implode(', ', array_slice($found, 0, 5)).', …). A demo is only installed into an empty database.');
    }
}

/** What an earlier run that was killed left behind – only names that this file and reinstall.sh use. */
function demo_remove_leftovers(string $root, string $id): void
{
    foreach ((array) scandir($root.'/public') as $name) {
        if (preg_match(DEMO_START, (string) $name, $m) === 1 && $m[1] !== $id) {
            @unlink($root.'/public/'.$name);
        }
    }
    foreach ((array) scandir($root) as $name) {
        if (preg_match(DEMO_WORK, (string) $name) === 1 && $name !== KASMIN_WORK_PREFIX.$id) {
            demo_remove($root.'/'.$name);
        }
    }
}

/**
 * Removes the folder of a run. A request of it may still be at work (the workflow was cancelled): it is told to stop and waited for,
 * otherwise it would go on writing. False: it did not end in time, nothing was removed.
 */
function demo_remove(string $work, int $seconds = 70): bool
{
    @touch($work.'/stop');
    $lock = @fopen($work.'/lock', 'c');
    for ($i = 0; $lock !== false && ! flock($lock, LOCK_EX | LOCK_NB); $i++) {
        if ($i >= $seconds) {
            return false;
        }
        sleep(1);
    }
    ks_remove_tree($work);

    return ! is_dir($work);
}

/**
 * Moves what was unpacked into the web space and writes .env – public/ last, so that no page is called before everything else is there.
 *
 * @param  array<string, string>  $settings
 */
function demo_move(string $work, string $root, array $settings): void
{
    if (! @rename($work.'/unpack/public', $work.'/public')) {
        throw new RuntimeException('The package has no folder public.');
    }
    ks_move_unpacked($work.'/unpack', $root);
    ks_write_env($root, demo_database($settings), $settings['url']);
    $env = demo_env((string) file_get_contents($root.'/.env'), $settings);
    if (file_put_contents($root.'/.env', $env, LOCK_EX) !== strlen($env)) {
        throw new RuntimeException('.env cannot be written.');
    }
    foreach (array_diff((array) scandir($work.'/public'), ['.', '..', 'index.php']) as $name) {
        demo_rename($work.'/public/'.$name, $root.'/public/'.$name);
    }
    demo_rename($work.'/public/index.php', $root.'/public/index.php');
}

function demo_rename(string $from, string $to): void
{
    if (file_exists($to) || ! @rename($from, $to)) {
        throw new RuntimeException(basename($to).' cannot be moved into the folder public.');
    }
}

/**
 * .env as ks_write_env() wrote it, with the settings of a demo.
 *
 * @param  array<string, string>  $settings
 */
function demo_env(string $env, array $settings): string
{
    $values = [
        'APP_NAME' => 'Kasmin Demo', 'APP_ENV' => 'demo', 'APP_LOCALE' => $settings['locale'], 'APP_FALLBACK_LOCALE' => 'en', 'APP_KEY' => $settings['app_key'],
        'SESSION_DRIVER' => 'database', 'SESSION_SECURE_COOKIE' => 'true', 'CACHE_STORE' => 'database',
        'MAIL_MAILER' => 'smtp', 'MAIL_SCHEME' => 'smtps', 'MAIL_HOST' => $settings['mail_host'], 'MAIL_PORT' => '465', 'MAIL_USERNAME' => $settings['mail_user'],
        'MAIL_PASSWORD' => $settings['mail_password'], 'MAIL_FROM_ADDRESS' => 'demo@demo.kasmin.org', 'MAIL_FROM_NAME' => 'Kasmin Demo',
        'KASMIN_HOOK_TOKEN' => $settings['hook_token'], 'KASMIN_DEMO_LOCALE' => $settings['locale'], 'KASMIN_DEMO_ADMIN_EMAIL' => 'admin@demo.kasmin.org', 'KASMIN_DEMO_EMAIL_DOMAIN' => 'demo.kasmin.org',
    ];
    // These two are for a person who goes on with /install; a demo is set up by its hook (POST /system/hooks/demo).
    $env = (string) preg_replace('/^(KASMIN_INSTALL_TOKEN|KASMIN_SETUP)=.*\R?/m', '', $env);
    foreach ($values as $name => $value) {
        // The first line of a name counts, so the line of the example goes. Quoted as ks_write_env() does it.
        $env = (string) preg_replace('/^'.$name.'=.*\R?/m', '', $env);
        $env = rtrim($env, "\n")."\n".$name.'='.(preg_match('/^[\w.:\/@+=-]+$/D', $value) === 1 ? $value : '"'.addcslashes($value, '"\\$').'"')."\n";
    }

    return $env;
}

// The tests load the functions only.
if (defined('DEMO_FUNCTIONS_ONLY')) {
    return;
}

$root = dirname(__DIR__);
$work = preg_match(DEMO_START, basename(__FILE__), $m) === 1 ? $root.'/.kasmin-setup-'.$m[1] : '';
$hash = $work === '' ? '' : trim((string) @file_get_contents($work.'/key.sha256'));
$key = $_SERVER['HTTP_X_KASMIN_START'] ?? '';
if (basename(__DIR__) !== 'public' || strlen($hash) !== 64 || ! is_string($key) || ! hash_equals($hash, hash('sha256', $key))) {
    http_response_code(404);

    return;
}
ignore_user_abort(true); // a request that was cut off ends its piece, the next one goes on
@set_time_limit(95);
ini_set('display_errors', '0');
header('Content-Type: application/json');
header('Cache-Control: no-store');
define('KASMIN_SETUP_FUNCTIONS_ONLY', true);
require $work.'/kasmin-setup.php';

$input = json_decode((string) file_get_contents('php://input'), true);
$input = is_array($input) ? $input : [];
$action = is_string($input['action'] ?? null) ? $input['action'] : '';
$busy = static function (): void {
    http_response_code(409); // the request before is still at work
    echo json_encode(['phase' => 'busy', 'percent' => 0]);
};
if ($action === 'clean') {
    if (! demo_remove($work)) {
        $busy();

        return;
    }
    @unlink(__FILE__);
    echo json_encode(['phase' => 'cleaned', 'percent' => 100]);

    return;
}
$lock = fopen($work.'/lock', 'c');
if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
    $busy();

    return;
}
try {
    echo json_encode(demo_start($root, $m[1], $action, (array) ($input['settings'] ?? [])));
} catch (Throwable $e) {
    http_response_code(422);
    echo json_encode(['phase' => 'error', 'percent' => 0, 'error' => $e->getMessage()], JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

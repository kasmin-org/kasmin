<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Support\Audit\Audit;
use App\Support\Demo\DemoData;
use App\Support\Install\Installer;
use App\Support\Mail\MailLinks;
use App\Support\Proxy\ProxyMonitor;
use App\Support\Schema\SchemaGuard;
use App\Support\Schema\SchemaStatus;
use App\Support\Schema\Tables;
use App\Support\Settings;
use App\Support\System\Cron;
use App\Support\System\CronCaller;
use App\Support\System\Releases;
use App\Support\System\Updater;
use App\Support\System\WebCronBrake;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * HTTP endpoints for hosting without a command line (e.g. shared hosting whose cron jobs can only call URLs):
 *
 * - POST /system/hooks/upgrade   – runs kasmin:upgrade (used by deployment pipelines after uploading a new release)
 * - POST /system/hooks/update    – the installation updates itself to the latest or the named version; the answer
 *                                  names the address that finishes the update
 * - POST /system/hooks/demo      – demo instances only: installs Kasmin with demo data if the database is empty;
 *                                  with ?reset=1 everything is deleted first
 * - GET|POST /system/cron        – runs the scheduler once (web cron)
 *
 * The hooks are disabled unless KASMIN_HOOK_TOKEN is set (at least 32 characters). The token is sent as
 * "Authorization: Bearer <token>" (or ?token= for services that cannot send headers).
 *
 * The web cron needs no token, like wp-cron.php: it only starts what is due, its answer says nothing about the
 * installation, and WebCronBrake lets a run start at most once a minute – and none at all while a cron job of the command
 * line runs (CronCaller). With the hook token the answer names the details
 * of the run. A token that does not fit is ignored, so an older cron job with "?token=…" goes on working.
 */
class HookController extends Controller
{
    public function upgrade(Request $request): JsonResponse
    {
        $this->authorizeHook($request);
        $code = Artisan::call('kasmin:upgrade');

        return response()->json(['ok' => $code === 0, 'output' => trim(Artisan::output())], $code === 0 ? 200 : 500);
    }

    /**
     * Lets the installation update itself – what the "Update" button of the system status does, for deployment
     * pipelines: download and verify the release, back up, replace the files. ?version=0.29.0 names the version;
     * without it the latest one is installed. The answer holds the address that finishes the update (database) with the
     * new code; call it next. Already on that version: ok with "updated": false.
     */
    public function update(Request $request, Updater $updater, Releases $releases): JsonResponse
    {
        $this->authorizeHook($request);
        $installed = (string) preg_replace('/[-+].*$/', '', (string) config('kasmin.version'));
        $version = ltrim((string) $request->input('version', ''), 'v');
        if ($version !== '' && preg_match('/^\d+\.\d+\.\d+$/', $version) !== 1) {
            return response()->json(['ok' => false, 'message' => 'version must look like 1.2.3'], 422);
        }
        if (! $updater->available()) {
            return response()->json(['ok' => false, 'message' => (string) __('system.update.docker')], 409);
        }
        // A pipeline calls right after the release: GitHub is always asked (counted; since 0.47.2 – before at
        // most once a minute, so a check of the cron job in the minute before hid the new release). Only a reached limit of
        // GitHub stops it; then the list of the last check answers, and the answer says so.
        $asked = $releases->check(Releases::BY_HOOK);
        // 0.48: every check that did not bring a fresh list is named – a reached limit, an error of
        // GitHub (HTTP 500), no answer (timeout, no connection), an answer that is no list –, so that a pipeline sees why
        // nothing newer was found.
        $github = $asked ? [] : ['github' => self::githubProblem($releases)];
        $target = $version !== '' ? $version : (string) ($releases->latest()['version'] ?? '');
        if ($target === '' || ! version_compare($target, $installed, '>')) {
            return response()->json(['ok' => true, 'updated' => false, 'installed' => $installed, 'message' => 'Nothing newer to install.'] + $github);
        }
        Audit::record('system.update_started', null, null, ['from' => $installed, 'to' => $target, 'by' => 'hook'], 'system');
        try {
            $finish = $updater->run($target);
        } catch (Throwable $e) {
            Audit::record('system.update_failed', null, null, ['error' => $e->getMessage()], 'system');

            return response()->json(['ok' => false, 'installed' => $installed, 'message' => $e->getMessage()] + $github, 500);
        }

        return response()->json(['ok' => true, 'updated' => true, 'from' => $installed, 'version' => $target, 'finish' => $finish] + $github);
    }

    /** Why the check of GitHub of this call brought no fresh list (the answer of the update hook, for pipelines). */
    private static function githubProblem(Releases $releases): string
    {
        $checks = $releases->checks();
        $used = '; the list of the last check was used.';
        if ($checks['limited_until'] !== null) {
            return 'GitHub rate limit reached until '.$checks['limited_until']->toIso8601String().$used;
        }
        $error = (string) $checks['error'];
        if ($checks['at'] === null || $checks['ok'] || $error === '' || $checks['at']->lt(now()->subMinute())) {
            return 'GitHub was not asked (another check was running at the same time)'.$used;
        }
        $why = match (true) {
            str_starts_with($error, 'HTTP ') => 'GitHub answered with '.$error,
            $error === 'invalid answer' => 'GitHub answered with something that is no list of releases (a proxy or a portal of the network?)',
            $error === 'ConnectionException' => 'no answer from GitHub (timeout or no connection: '.$error.')',
            default => 'the request to GitHub failed ('.$error.')',
        };

        return 'Check of GitHub failed: '.$why.$used;
    }

    public function demo(Request $request, Installer $installer, DemoData $demo): JsonResponse
    {
        $this->authorizeHook($request);
        abort_unless(app()->environment('demo'), 404);

        // Demo instances can be emptied and filled again (never anywhere else).
        if ($request->boolean('reset') && $installer->isInstalled()) {
            rescue(fn () => Cache::flush(), report: false); // before the tables go: the cache may live in the database
            Tables::dropOwn(); // Only the tables of Kasmin – the database may be shared
        }
        if ($installer->isInstalled()) {
            Settings::set('auto_update_days', '1'); // demos follow a release after one day, also without a pipeline

            return response()->json(['ok' => true, 'installed' => false, 'message' => 'Already installed.']);
        }
        $locale = (string) config('kasmin.demo.locale', 'en') === 'de' ? 'de' : 'en';
        $installer->install(
            $locale === 'de' ? 'Kasmin Demo (Deutsch)' : 'Kasmin Demo (English)',
            $locale,
            'Demo',
            'Admin',
            (string) config('kasmin.demo.admin_email'),
            country: $locale === 'de' ? 'AT' : null, // the health insurances of the health form
        );
        Settings::set('auto_update_days', '1');
        $result = $demo->generate($locale, 30, 15, 2026, (string) config('kasmin.demo.email_domain'));

        return response()->json(['ok' => true, 'installed' => true] + $result);
    }

    public function cron(Request $request): JsonResponse
    {
        // Also while the web installer still creates the database: nothing runs on half of it.
        if (app(SchemaGuard::class)->status() === SchemaStatus::NotInstalled) {
            return response()->json(['ok' => false, 'message' => 'Not installed.'], 503);
        }
        // A cron service that stops waiting for the answer must not stop the tasks half way (0.45): they finish, and their
        // locks are released.
        ignore_user_abort(true);
        try {
            // While a cron job of the command line works, the address does nothing: no run, nothing counted.
            $brake = CronCaller::commandLineRuns() ? null : WebCronBrake::claim();
        } catch (Throwable $e) {
            report($e); // without the brake nothing runs

            return response()->json(['ok' => false], 503);
        }
        if ($brake === null) {
            return response()->json(['ok' => true, 'message' => 'Nothing to do now: Kasmin ran a moment ago or is still working.']);
        }
        // 0.48: Kasmin's runner directly (no "schedule:run", which needs proc_open() for every command): the tasks within the
        // shared budget, as own PHP commands or – without proc_open() – in this request.
        $cron = app(Cron::class);
        // Tasks that run in this request (without proc_open()) build the links of their mails as on the
        // command line – on the address of the installation, not on the host and scheme the cron service called (an "http://"
        // address or the name of the server would put login links into mails that way).
        MailLinks::useInstallationAddress();
        // Anybody may call, with any Host header: without a usable address of the installation, links are built as on the command
        // line, never on the host of the call.
        if (! in_array(parse_url((string) config('app.url'), PHP_URL_SCHEME), ['http', 'https'], true)) {
            URL::useOrigin('http://localhost');
        }
        // Cloudflare ends a request without an answer after 100 seconds – a call through it gets at most 90 seconds (10 %
        // below, as a measured stop of a hoster). The measurement after the answer is not affected.
        try {
            $result = $cron->run(probeNow: false, maxSeconds: ProxyMonitor::throughCloudflare($request) ? ProxyMonitor::CLOUDFLARE_BUDGET : null, brake: $brake);
        } catch (Throwable $e) {
            $brake->release();
            throw $e;
        }
        // The names of the tasks and the budget only for whoever holds the hook token (pipelines, support).
        $response = response()->json(['ok' => true] + ($this->holdsHookToken($request) ? $result : []));
        if ($result['probe']) {
            // The daily measurement only waits: after the answer (PHP-FPM sends it and goes on), so that the cron service gets
            // its "ok" at once and does not report a timeout; the hoster's limit still counts for the process.
            app()->terminating(fn () => $cron->probe());
            // Apache with mod_php (and any server without fastcgi_finish_request()) only flushes the answer: without its length
            // the cron service would wait for the end of the probe – minutes – and report a timeout every day (before
            // 0.48). With Content-Length and "Connection: close" it knows the answer is complete; mod_deflate would hold it
            // back, so it is switched off for this answer.
            $response->headers->set('Content-Length', (string) strlen((string) $response->getContent()));
            $response->headers->set('Connection', 'close');
            if (function_exists('apache_setenv')) {
                @apache_setenv('no-gzip', '1');
            }
        }

        return $response;
    }

    public function finishUpdate(Request $request): Response
    {
        $updater = app(Updater::class);
        $ok = $updater->finish((string) $request->query('token'));
        abort_unless($ok, 404);
        Audit::record('system.updated', null, null, ['version' => config('kasmin.version')], 'system');

        return response()->view('system.updated', ['version' => config('kasmin.version'), 'report' => $updater->report]);
    }

    private function holdsHookToken(Request $request): bool
    {
        $given = $request->bearerToken() ?? $request->query('token');
        $expected = config('kasmin.hook_token');

        return is_string($expected) && strlen($expected) >= 32 && is_string($given) && hash_equals($expected, $given);
    }

    private function authorizeHook(Request $request): void
    {
        abort_unless($this->holdsHookToken($request), 404);
        // The schema check would block the upgrade itself.
        app(SchemaGuard::class)->status(fresh: true);
    }
}

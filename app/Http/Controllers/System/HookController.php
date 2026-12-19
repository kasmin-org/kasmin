<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Support\Audit\Audit;
use App\Support\Demo\DemoData;
use App\Support\Install\Installer;
use App\Support\Mail\MailLinks;
use App\Support\Proxy\ProxyMonitor;
use App\Support\Schema\SchemaGuard;
use App\Support\Schema\Tables;
use App\Support\Settings;
use App\Support\System\Cron;
use App\Support\System\Releases;
use App\Support\System\Updater;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * HTTP endpoints for hosting without a command line (e.g. shared hosting whose cron jobs can only call URLs):
 *
 * - POST /system/hooks/upgrade   – runs kasmin:upgrade (used by deployment pipelines after uploading a new release)
 * - POST /system/hooks/update    – the installation updates itself to the latest or the named version; the answer
 *                                  names the address that finishes the update
 * - POST /system/hooks/demo      – demo instances only: installs Kasmin with demo data if the database is empty;
 *                                  with ?reset=1 everything is deleted first
 * - GET|POST /system/cron        – runs the scheduler once (web cron, P03)
 *
 * All endpoints are disabled unless KASMIN_HOOK_TOKEN is set (at least 32 characters) – the web cron also opens with its own
 * KASMIN_CRON_TOKEN (review of N2), which opens nothing else. The token is sent as "Authorization: Bearer <token>" (or ?token=
 * for cron services that cannot send headers).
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
     * Lets the installation update itself (UP01) – what the "Update" button of the system status does, for deployment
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
        // A pipeline calls right after the release: GitHub is always asked (counted; 0.47.2, review 0.47.1 / 8B – before at
        // most once a minute, so a check of the cron job in the minute before hid the new release). Only a reached limit of
        // GitHub stops it; then the list of the last check answers, and the answer says so.
        $asked = $releases->check(Releases::BY_HOOK);
        // 0.48 (review 0.47.2 / 6B): every check that did not bring a fresh list is named – a reached limit, an error of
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
            Tables::dropOwn(); // 96A: only the tables of Kasmin – the database may be shared
        }
        if ($installer->isInstalled()) {
            Settings::set('auto_update_days', '1'); // demos follow a release after one day, also without a pipeline

            return response()->json(['ok' => true, 'installed' => false, 'message' => 'Already installed.']);
        }
        $locale = (string) config('kasmin.demo.locale', 'en') === 'de' ? 'de' : 'en';
        $installer->install(
            $locale === 'de' ? 'Kasmin Demo (Deutsch)' : 'Kasmin Demo (English)',
            $locale,
            'Demo Admin',
            (string) config('kasmin.demo.admin_email'),
            country: $locale === 'de' ? 'AT' : null, // the health insurances of the safety sheet
        );
        Settings::set('auto_update_days', '1');
        $result = $demo->generate($locale, 30, 15, 2026, (string) config('kasmin.demo.email_domain'));

        return response()->json(['ok' => true, 'installed' => true] + $result);
    }

    public function cron(Request $request): JsonResponse
    {
        // Review of N2: the token of the web cron (KASMIN_CRON_TOKEN) opens only this address; KASMIN_HOOK_TOKEN opens it as well.
        $this->authorizeHook($request, is_string($cronToken = config('kasmin.cron_token')) ? $cronToken : '');
        if (! Schema::hasTable('migrations')) {
            return response()->json(['ok' => false, 'message' => 'Not installed.'], 503);
        }
        // A cron service that stops waiting for the answer must not stop the tasks half way (0.45): they finish, and their
        // locks are released.
        ignore_user_abort(true);
        // 0.48: Kasmin's runner directly (no "schedule:run", which needs proc_open() for every command): the tasks within the
        // shared budget, as own PHP commands or – without proc_open() – in this request (review 0.45 / 1A, 13B).
        $cron = app(Cron::class);
        // Review after 0.52: tasks that run in this request (without proc_open()) build the links of their mails as on the
        // command line – on the address of the installation, not on the host and scheme the cron service called (an "http://"
        // address or the name of the server would put login links into mails that way).
        MailLinks::useInstallationAddress();
        // 02g: Cloudflare ends a request without an answer after 100 seconds – a call through it gets at most 90 seconds (10 %
        // below, as a measured stop of a hoster). The measurement after the answer is not affected.
        $result = $cron->run(probeNow: false, maxSeconds: ProxyMonitor::throughCloudflare($request) ? ProxyMonitor::CLOUDFLARE_BUDGET : null);
        $response = response()->json(['ok' => true] + $result);
        if ($result['probe']) {
            // The daily measurement only waits: after the answer (PHP-FPM sends it and goes on), so that the cron service gets
            // its "ok" at once and does not report a timeout; the hoster's limit still counts for the process.
            app()->terminating(fn () => $cron->probe());
            // Apache with mod_php (and any server without fastcgi_finish_request()) only flushes the answer: without its length
            // the cron service would wait for the end of the probe – minutes – and report a timeout every day (review before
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

    /** @param  string  $also  a further token that opens this hook (the web cron: KASMIN_CRON_TOKEN) */
    private function authorizeHook(Request $request, string $also = ''): void
    {
        $given = (string) ($request->bearerToken() ?? $request->query('token', ''));
        $valid = false;
        foreach ([(string) config('kasmin.hook_token'), $also] as $expected) {
            $valid = $valid || (strlen($expected) >= 32 && hash_equals($expected, $given));
        }
        abort_unless($valid, 404);
        // The schema check would block the upgrade itself.
        app(SchemaGuard::class)->status(fresh: true);
    }
}

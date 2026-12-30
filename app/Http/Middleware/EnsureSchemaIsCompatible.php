<?php

namespace App\Http\Middleware;

use App\Providers\AppServiceProvider;
use App\Support\Install\InstallSessionHandler;
use App\Support\Schema\SchemaGuard;
use App\Support\Schema\SchemaStatus;
use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Session\SessionManager;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stops every request (pages, admin interface, API, Livewire) while the database does not match the code (see SchemaGuard).
 */
class EnsureSchemaIsCompatible
{
    /** Hooks (upgrade, second step of the update), the web cron and the health check. */
    public const ALWAYS = ['system/hooks/*', 'system/cron', 'system/update/finish', 'up'];

    /** Pages that work while an upgrade is pending. */
    public const DURING_UPGRADE = ['login', 'login/*', 'logout', 'system/upgrade'];

    public function __construct(private readonly SchemaGuard $guard) {}

    public function handle(Request $request, Closure $next): Response
    {
        $status = $this->guard->status();
        view()->share('upgradePending', $status === SchemaStatus::UpgradeRequired);

        if ($status === SchemaStatus::Ok || $request->is(...self::ALWAYS)) {
            return $next($request);
        }

        // The API never works on a database that does not match the code.
        if ($request->is('api/*', 'mcp')) {
            return response()->json(['message' => __('system.schema.title.'.$status->value)], 503, ['Retry-After' => $status === SchemaStatus::Unreachable ? '60' : '300']);
        }

        // The database does not answer – a page of its own, never the installer (that is only for an empty database that
        // answers). Nothing is read from the database and nobody is mailed: it is mostly a short outage of the hoster.
        if ($status === SchemaStatus::Unreachable) {
            return $request->expectsJson()
                ? response()->json(['message' => __('system.schema.title.unreachable')], 503, ['Retry-After' => '60'])
                : response()->view('system.database-unreachable', [], 503, ['Retry-After' => '60']);
        }

        // Files of a new version are installed: the login stays open for administrators, who run the upgrade in the browser.
        if ($status === SchemaStatus::UpgradeRequired) {
            if ($request->is(...self::DURING_UPGRADE)) {
                return $next($request);
            }

            return $request->expectsJson() ? response()->json(['message' => __('system.schema.title.upgrade_required')], 503) : redirect('/system/upgrade');
        }

        if ($status === SchemaStatus::NotInstalled) {
            // Before installation there are no session/cache tables yet: use files for session, cache and
            // the rate limiter of the installer routes.
            config(['session.after_installation' => config('session.after_installation', config('session.driver')), 'session.driver' => 'file',
                // A record in the DNS (SPF, DKIM) may take hours: whoever closes the installer meanwhile goes on in the same browser within a day.
                'session.lifetime' => max(config()->integer('session.lifetime'), 24 * 60), 'cache.default' => 'file', 'cache.limiter' => 'file']);
            app(SessionManager::class)->extend('file', fn (): InstallSessionHandler => new InstallSessionHandler(app(Filesystem::class), config()->string('session.files'), config()->integer('session.lifetime')));
            app()->forgetInstance('cache');
            app()->forgetInstance('cache.store');
            app()->forgetInstance(RateLimiter::class);
            AppServiceProvider::defineRateLimiters();

            return $request->is('install', 'install/handover', 'install/run', 'install/mail-host') ? $next($request) : redirect('/install');
        }

        return response()->view('system.schema', [
            'status' => $status,
            'codeVersion' => $this->guard->codeVersion(),
            'databaseVersion' => $this->guard->databaseVersion(),
        ], 503);
    }
}

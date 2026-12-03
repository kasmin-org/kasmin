<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kasmin can only be shown in frames of other websites on the public pages meant for it (EE07, RG09): since the feedback
 * round 02e any website may embed them (frame-ancestors *, no list of websites in the settings any more), every other
 * page only Kasmin itself. An embedded page always acts as a guest: the session cookie is SameSite=Lax (enforced in
 * AppServiceProvider), so browsers never send it into a frame of another website, and the public forms work without
 * it (no CSRF token: the route is excepted; proof of work, honeypot and rate limit protect them instead). Addresses with one-time links are never passed on as referrer. Pages load scripts, styles,
 * images and fonts only from Kasmin itself and send forms only to it; they are not kept by browsers or proxies (Q05,
 * checked by the CI job "dast", see tests/zap).
 */
class SecurityHeaders
{
    /**
     * Routes that may be embedded with ?embed=1: public event pages, public forms (also the answer to sending one) and the
     * list of dates. The same pages without ?embed (with the logo and the full page) stay for Kasmin itself.
     */
    public const EMBEDDABLE = ['public.form', 'public.form.store', 'public.event', 'public.calendar'];

    /** Features of the device that no page of Kasmin uses. */
    public const PERMISSIONS = 'accelerometer=(), camera=(), geolocation=(), gyroscope=(), magnetometer=(), microphone=(), payment=(), usb=()';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $embedded = self::embedded($request);
        $response->headers->set('Content-Security-Policy', self::policy($request, $embedded), true);
        if (! $embedded) {
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        } else {
            $response->headers->remove('X-Frame-Options');
        }
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('Permissions-Policy', self::PERMISSIONS);
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        // Pages hold personal data or a form token: nothing is stored unless the answer itself allows caching.
        if (array_filter(['public', 'max-age', 's-maxage', 'no-store'], fn (string $d) => $response->headers->hasCacheControlDirective($d)) === []) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }

    /**
     * The admin interface (Filament, Livewire, Alpine) needs inline scripts and styles and evaluates expressions written
     * in the HTML; the other pages use inline event handlers and styles. So the policy cannot forbid inline scripts, but
     * it keeps out everything from other servers, plugins, a changed base address and forms sent elsewhere.
     */
    public static function policy(Request $request, bool $embedded = false): string
    {
        $dev = self::devServer();
        $script = ["'self'", "'unsafe-inline'", ...($request->is('admin', 'admin/*') ? ["'unsafe-eval'"] : []), ...$dev];

        return implode('; ', [
            "default-src 'self'",
            'script-src '.implode(' ', $script),
            'style-src '.implode(' ', ["'self'", "'unsafe-inline'", ...$dev]),
            "img-src 'self' data: blob:",
            "font-src 'self' data:",
            'connect-src '.implode(' ', ["'self'", ...$dev, ...array_map(fn (string $o) => (string) preg_replace('#^http#', 'ws', $o), $dev)]),
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            'frame-ancestors '.($embedded ? '*' : "'self'"),
        ]);
    }

    /** @return list<string> the address of the Vite development server while "npm run dev" runs, never in a release */
    private static function devServer(): array
    {
        if (! Vite::isRunningHot()) {
            return [];
        }
        $origin = rtrim(trim((string) @file_get_contents(Vite::hotFile())), '/');

        return preg_match('#^https?://[a-z0-9.\[\]:-]+$#i', $origin) === 1 ? [$origin] : [];
    }

    /** Whether this is one of the public pages in embed mode, which every website may show in a frame. */
    public static function embedded(Request $request): bool
    {
        return $request->boolean('embed') && $request->routeIs(...self::EMBEDDABLE);
    }
}

<?php

use App\Http\Middleware\AnswerBeforeWork;
use App\Http\Middleware\EnsureSchemaIsCompatible;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\TrustProxies;
use App\Support\Accounting\AccountingException;
use App\Support\Input\TrimInput;
use App\Support\Mail\Direct\DirectDeliveryFailed;
use App\Support\System\BootCache;
use App\Support\System\DatabaseErrors;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

// A new release must not run with the package list cached by the previous one.
BootCache::refresh(dirname(__DIR__));

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::group([], base_path('routes/hooks.php'));
            // Replaces the health page of the framework, which loads a script and fonts from other servers.
            Route::get('/up', function () {
                Event::dispatch(new DiagnosingHealth);

                return response('OK', 200, ['Content-Type' => 'text/plain; charset=utf-8']);
            });
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind a reverse proxy or Cloudflare – the setting of the global settings and KASMIN_TRUSTED_PROXIES decide which
        // addresses and headers are trusted (App\Support\Proxy\Proxy).
        $middleware->replace(Illuminate\Http\Middleware\TrustProxies::class, TrustProxies::class);
        // For every request, also the admin interface, the API and Livewire.
        $middleware->prepend(EnsureSchemaIsCompatible::class);
        $middleware->append(SetLocale::class); // web, API and hooks: the language of the installation
        $middleware->append(SecurityHeaders::class);
        $middleware->append(AnswerBeforeWork::class);
        // Spaces at the beginning and end of every field are removed – except in secrets (TrimInput).
        $middleware->trimStrings(except: TrimInput::HTTP_EXCEPT);
        // Public forms work in frames of other websites, where browsers send no cookies. They change nothing before the
        // address is confirmed by mail, and they never use a login.
        // Unsubscribing uses signed links, and mail programs send no form token (one-click, RFC 8058).
        // The set-up script hands the one-time token of /install over from its own page, before Kasmin has a session; the
        // token itself is the secret – without the right one the request changes nothing.
        $middleware->validateCsrfTokens(except: ['f/*', 'mail/preferences/*', 'newsletter/unsubscribe/*', 'install/handover']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A wrong field of the installer brings the form back with what was entered – never with the password of the mail server.
        $exceptions->dontFlash(['smtp_password']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // A booking or change of the accounting that is not allowed: in the API 422 with the reason the admin
        // interface shows as a message.
        $exceptions->render(fn (AccountingException $e, Request $request) => $request->is('api/*') ? response()->json(['message' => $e->getMessage()], 422) : null);
        // The form of the installer outlived its session: the page opens again where the session is, or asks for the one-time token.
        $exceptions->render(fn (HttpException $e, Request $request) => $e->getStatusCode() === 419 && $request->is('install') && ! $request->expectsJson() ? redirect('/install') : null);
        // Direct delivery talks to the mail server of the address somebody just typed: what is wrong with it is said at the field.
        $exceptions->render(fn (DirectDeliveryFailed $e, Request $request) => match (true) {
            $request->is('api/*') => response()->json(['message' => $e->sentenceForVisitors()], 502),
            $request->hasHeader('X-Livewire') => null,
            default => back()->withInput()->withErrors(['email' => $e->sentenceForVisitors()]),
        });
        // A database error is logged without the values of the query (names, addresses, dates of birth) – also when
        // another exception wraps it (an error in a template, after 0.46.2).
        $exceptions->report(function (Throwable $e): ?bool {
            $query = DatabaseErrors::inChain($e);
            if ($query === null) {
                return null; // logged as usual
            }
            DatabaseErrors::reportWrapped($e, $query);

            return false;
        });
    })->create();

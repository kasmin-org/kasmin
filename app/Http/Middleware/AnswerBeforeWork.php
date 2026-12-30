<?php

namespace App\Http\Middleware;

use App\Support\Mail\PersonalMails;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A request that still works after its answer (PersonalMails): with PHP-FPM and LiteSpeed the answer is gone by then. Other servers (Apache with
 * mod_php) only flush it, and the browser would wait for the end of the work – unless it knows the length of the answer and that nothing else
 * comes. mod_deflate would hold the answer back, so it is switched off for it.
 */
class AnswerBeforeWork
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);
        $content = $request->attributes->get(PersonalMails::AFTER_ANSWER) === true ? $response->getContent() : false;
        if ($content !== false && ! function_exists('fastcgi_finish_request') && ! function_exists('litespeed_finish_request')) {
            $response->headers->set('Content-Length', (string) strlen($content));
            $response->headers->set('Connection', 'close');
            if (function_exists('apache_setenv')) {
                @apache_setenv('no-gzip', '1');
            }
        }

        return $response;
    }
}

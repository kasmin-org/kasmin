<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Support\Api\ApiContext;
use App\Support\Audit\Audit;
use App\Support\Mail\HeldMails;
use App\Support\Settings;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bearer token authentication for the REST API and the MCP endpoint (X03, X04). The request acts on behalf of the
 * token's person (an administrator who may log in), limited to the token's scopes. MCP needs a token marked for MCP and the AI setting not "none" (MI12).
 * A token for AI assistants follows the AI setting on both ways (parity, Q41): while it is "none" the token is refused via REST as well.
 */
class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next, string $channel = 'api'): Response
    {
        // Internal calls of MCP tools to the REST API (App\Mcp\ApiTool) keep the MCP channel.
        if ($request->attributes->get('kasmin_channel') === 'mcp') {
            $channel = 'mcp';
        }
        $plain = (string) $request->bearerToken();
        $token = $plain !== '' ? ApiToken::findValid($plain) : null;
        if ($token === null) {
            Audit::record('api.auth_failed', null, null, ['channel' => $channel], 'system');

            return response()->json(['message' => 'Unauthenticated.'], 401, ['WWW-Authenticate' => 'Bearer']);
        }
        if ($channel === 'mcp' && ! $token->mcp) {
            return response()->json(['message' => 'This token may not be used via MCP: the switch "May be used by AI assistants (MCP)" is off.'], 403);
        }
        if ($token->mcp && Settings::get('ai_processing', 'none') === 'none') {
            return response()->json(['message' => 'This token is for AI assistants, and AI processing is switched off in the settings.'], 403);
        }
        $previous = [ApiContext::token(), ApiContext::viaMcp()];
        ApiContext::set($token, $channel === 'mcp');
        Auth::setUser($token->person ?? abort(401));
        if ($token->last_used_at === null || $token->last_used_at->lt(now()->subMinute())) {
            $token->forceFill(['last_used_at' => now(), 'last_used_ip' => $request->ip()])->saveQuietly();
        }

        try {
            return self::withHeldMails($next($request));
        } finally {
            ApiContext::set(...$previous);
        }
    }

    /** Says in the answer that mails wait for an approval (N11, F43): whoever asked must not believe that they are sent. */
    private static function withHeldMails(mixed $response): mixed
    {
        $held = HeldMails::take();
        if ($held > 0 && $response instanceof JsonResponse && is_array($data = $response->getData(true)) && ! array_is_list($data)) {
            $response->setData($data + ['mails_held' => $held, 'mails_held_note' => trans_choice('mail.held.api', $held, ['count' => $held], 'en')]);
        }

        return $response;
    }
}

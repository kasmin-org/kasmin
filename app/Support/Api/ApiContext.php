<?php

namespace App\Support\Api;

use App\Models\ApiToken;
use App\Support\Settings;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * The API token of the current request (REST or MCP), for scope checks and the audit log (AU02, AU03).
 *
 * Parity (Q41, 0.40): every decision depends on the token only, never on the way it came in. The channel (viaMcp) only
 * names the source in the audit log; what a token for AI assistants may not do (forAi) applies to it on both ways.
 */
class ApiContext
{
    /** The scopes of health and safety data: they count only with the switch "Health and safety data" of the token. */
    public const SAFETY_SCOPES = ['health:read', 'health:write'];

    private static ?ApiToken $token = null;

    private static bool $viaMcp = false;

    public static function set(?ApiToken $token, bool $viaMcp = false): void
    {
        self::$token = $token;
        self::$viaMcp = $viaMcp;
    }

    public static function token(): ?ApiToken
    {
        return self::$token;
    }

    /** Whether the request came through the MCP endpoint: only for the audit log, never for a decision (parity). */
    public static function viaMcp(): bool
    {
        return self::$viaMcp;
    }

    /** Whether the token may be used by AI assistants (switch "May be used by AI assistants (MCP)"), on any way. */
    public static function forAi(): bool
    {
        return self::$token !== null && self::$token->mcp;
    }

    public static function allows(string $scope): bool
    {
        if (self::$token === null || ! self::$token->can($scope)) {
            return false;
        }
        // Health and safety data (MI12, Q41): only with the switch of the token, and for a token of AI assistants only
        // while the organisation allows the AI processing of all data – on REST as on MCP.
        if (in_array($scope, self::SAFETY_SCOPES, true)) {
            return self::$token->safety_data && (! self::$token->mcp || Settings::get('ai_processing') === 'all');
        }

        return true;
    }

    /** @throws AuthorizationException */
    public static function require(string $scope): void
    {
        if (! self::allows($scope)) {
            throw new AuthorizationException("The token lacks the scope {$scope}.");
        }
    }

    /**
     * Releasing money (Q43: approving expense claims, recording payouts and supplier payments) needs approvals:decide in
     * addition to finance:write, for every token and on REST as on MCP.
     *
     * @throws AuthorizationException
     */
    public static function requireMoneyRelease(string $what): void
    {
        if (! self::allows('approvals:decide')) {
            throw new AuthorizationException("Releasing money needs the scope approvals:decide in addition to finance:write: {$what}.");
        }
    }

    /**
     * A token for AI assistants needs approvals:decide for what could switch an approval off, give rights or send money
     * elsewhere (X05, MI12, Q41) – on REST as on MCP. Tokens without the switch "May be used by AI assistants" do not.
     *
     * @throws AuthorizationException
     */
    public static function requireApprovalRightForAi(string $what): void
    {
        if (self::forAi() && ! self::allows('approvals:decide')) {
            throw new AuthorizationException("A token for AI assistants needs the scope approvals:decide to {$what}.");
        }
    }
}

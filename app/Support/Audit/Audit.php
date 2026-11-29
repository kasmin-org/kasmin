<?php

namespace App\Support\Audit;

use App\Models\AuditEvent;
use App\Support\Api\ApiContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Writes entries to the append-only audit log.
 */
class Audit
{
    private static ?string $requestId = null;

    /**
     * @param  array<string, mixed>|null  $changes
     * @param  array<string, mixed>|null  $meta
     */
    public static function record(string $action, ?Model $subject = null, ?array $changes = null, ?array $meta = null, ?string $actorType = null, ?int $actorId = null): AuditEvent
    {
        $request = app()->runningInConsole() ? null : request();
        $personId = Auth::id();
        $token = ApiContext::token();
        if ($token !== null && $actorType === null) {
            // API and MCP calls: the token is the actor, the person it acts for is kept in the meta data (AU02, AU03).
            $actorType = ApiContext::viaMcp() ? 'mcp' : 'api';
            $actorId = $token->id;
            $meta = ($meta ?? []) + ['on_behalf_of' => $personId];
        }

        return AuditEvent::query()->create([
            'occurred_at' => now(),
            // The logged-in person (0.34: the person is the login; entries before have been moved from "user").
            'actor_type' => $actorType ?? ($personId !== null ? 'person' : 'system'),
            'actor_id' => $actorId ?? (is_int($personId) ? $personId : null),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'changes' => $changes,
            'meta' => $meta,
            'ip' => $request?->ip(),
            'user_agent' => $request !== null ? Str::limit((string) $request->userAgent(), 250, '') : null,
            'request_id' => self::requestId(),
        ]);
    }

    public static function requestId(): string
    {
        return self::$requestId ??= (string) Str::uuid();
    }
}

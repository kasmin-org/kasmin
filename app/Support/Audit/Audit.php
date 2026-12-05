<?php

namespace App\Support\Audit;

use App\Models\AuditEvent;
use App\Support\Api\ApiContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Writes entries to the append-only audit log, each with its category (AuditCategories).
 */
class Audit
{
    private static ?string $requestId = null;

    private const string CATEGORIES = 'kasmin.audit.categories';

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

        // Filled directly: the columns of the model are known from before an update that adds one (the category, 0.34).
        $event = new AuditEvent;
        $event->forceFill([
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
        ] + (self::withCategories() ? ['category' => AuditCategories::of($action, $meta)] : [])); // Q6: one category, derived from the action
        $event->save();

        return $event;
    }

    /**
     * Whether the log has its categories (Q6); not during an update before the migration that adds them. Asked once per
     * request (kept in the container, not in a static, so that a new application asks again).
     */
    private static function withCategories(): bool
    {
        $app = app();
        if (! $app->bound(self::CATEGORIES)) {
            $app->instance(self::CATEGORIES, Schema::hasColumn('audit_events', 'category'));
        }

        return (bool) $app->make(self::CATEGORIES);
    }

    /** For the migration that adds the categories: entries written after it in the same run get theirs. */
    public static function forgetSchema(): void
    {
        app()->forgetInstance(self::CATEGORIES);
    }

    public static function requestId(): string
    {
        return self::$requestId ??= (string) Str::uuid();
    }
}

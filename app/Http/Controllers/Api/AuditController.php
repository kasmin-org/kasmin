<?php

namespace App\Http\Controllers\Api;

use App\Models\AuditEvent;
use App\Models\Person;
use App\Support\Api\ApiContext;
use App\Support\Audit\AuditCategories;
use App\Support\LocalTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Audit log, read only (AU05). Scope: audit:read. Only the categories the person of the token may see (Q6). The reason of a
 * login lock is free text of an administrator and not for a token for AI assistants (Q41), here as in GET /people/{id}/login.
 */
class AuditController extends ApiController
{
    /**
     * Filter by category (one or more keys, as a list or separated by commas), action (prefix, e.g. "login."), actor type
     * and time range. Every entry has its category.
     */
    public function index(Request $request): JsonResponse
    {
        $this->scope('audit:read');
        $category = $request->input('category');
        $request->merge(['category' => is_string($category) ? array_values(array_filter(array_map(trim(...), explode(',', $category)))) : $category]);
        $data = $request->validate([
            'category' => ['nullable', 'array'], 'category.*' => ['string', Rule::in(AuditCategories::CATEGORIES)],
            'action' => ['nullable', 'string', 'max:64'], 'actor_type' => ['nullable', 'string', 'max:16'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'],
        ]);
        /** @var Person $person */
        $person = $request->user();
        $page = AuditCategories::visible(AuditEvent::query(), $person)
            ->when($data['category'] ?? null, fn ($q, $c) => $q->whereIn('category', $c))
            ->when($data['action'] ?? null, fn ($q, $a) => $q->where('action', 'like', $a.'%'))
            ->when($data['actor_type'] ?? null, fn ($q, $t) => $q->where('actor_type', $t))
            // Package 11: without an offset a local time of the settings, stored times are UTC.
            ->when(LocalTime::parse($data['from'] ?? null), fn ($q, $f) => $q->where('occurred_at', '>=', $f))
            ->when(LocalTime::parse($data['to'] ?? null), fn ($q, $t) => $q->where('occurred_at', '<=', $t))
            ->orderByDesc('id')->paginate($this->perPage(), ['id', 'occurred_at', 'actor_type', 'actor_id', 'action', 'category', 'subject_type', 'subject_id', 'meta']);

        $items = ApiContext::forAi() ? array_map(self::withoutLockReason(...), $page->items()) : $page->items();
        // Package 11: the time with the offset of the time zone, as in every other answer (a model alone gives UTC with "Z").
        $items = array_map(fn (AuditEvent $e) => [...$e->toArray(), 'occurred_at' => LocalTime::iso($e->occurred_at)], $items);

        return response()->json(['data' => $items, 'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    /** The entry without the reason of a login lock (login.locked: reason; login.unlocked: the lock before, with its reason). */
    private static function withoutLockReason(AuditEvent $event): AuditEvent
    {
        $meta = $event->meta;
        if (is_array($meta) && $event->action === 'login.locked' && array_key_exists('reason', $meta)) {
            $meta['reason'] = null;
        }
        if (is_array($meta) && $event->action === 'login.unlocked' && is_array($meta['locked'] ?? null) && array_key_exists('reason', $meta['locked'])) {
            $meta['locked']['reason'] = null;
        }
        $event->meta = $meta;

        return $event;
    }
}

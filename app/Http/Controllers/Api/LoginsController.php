<?php

namespace App\Http\Controllers\Api;

use App\Models\Person;
use App\Support\Api\ApiContext;
use App\Support\Auth\LoginLock;
use App\Support\Auth\Logins;
use App\Support\People\Overview;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The login of a person (0.34: the person is the login). Scopes: people:read to read it; people:write to allow a child the
 * login before the minimum age (R26); logins:write for the emergency lock (V17) – tokens belong to administrators
 * anyway, and via MCP the lock also needs approvals:decide: an AI assistant must not lock somebody out on its own.
 */
class LoginsController extends ApiController
{
    /**
     * May the person log in now, and if not, why (locked, no_address, too_young; an anonymised person is not found: 404);
     * its login addresses and whether each is confirmed, the last login, the second factor, a lock (with the reason, tokens
     * are an administrator's; not for AI assistants via MCP) and an early login of a child.
     */
    public function show(string $person): JsonResponse
    {
        $this->scope('people:read');

        return $this->status($this->person($person));
    }

    /**
     * Locks the login for now (emergency action): reason is required (at most 500 characters) and kept in the audit log.
     * Ends at once all sessions, links in mails, login codes, approval links and API tokens of the person. Refused for the
     * own login (403) and for the last administrator who can log in (403); 422 if it is locked already.
     */
    public function lock(Request $request, string $person): JsonResponse
    {
        $this->scope('logins:write');
        $this->protect();
        $data = $request->validate(['reason' => ['required', 'string', 'max:'.LoginLock::REASON_MAX]]);
        $model = $this->person($person);
        app(LoginLock::class)->lock($model, $this->me(), (string) $data['reason']);

        return $this->status($model->refresh());
    }

    /** Lifts the lock (with an optional note for the audit log); 422 if the login is not locked. */
    public function unlock(Request $request, string $person): JsonResponse
    {
        $this->scope('logins:write');
        $this->protect();
        $data = $request->validate(['note' => ['nullable', 'string', 'max:'.LoginLock::REASON_MAX]]);
        $model = $this->person($person);
        app(LoginLock::class)->unlock($model, $this->me(), $data['note'] ?? null);

        return $this->status($model->refresh());
    }

    /**
     * allowed: true lets a child log in before the minimum age of the settings (it differs from them – only on purpose),
     * false withdraws it (the child is logged out everywhere). 422 if the person has reached the minimum age.
     */
    public function early(Request $request, string $person): JsonResponse
    {
        $this->scope('people:write');
        $data = $request->validate(['allowed' => ['required', 'boolean']]);
        $model = $this->person($person);
        $data['allowed'] ? Logins::allowEarly($model, $this->me()) : Logins::withdrawEarly($model, $this->me());

        return $this->status($model->refresh());
    }

    private function status(Person $person): JsonResponse
    {
        $login = Overview::login($person, $this->me());

        return response()->json(['data' => [
            'may_log_in' => $login['allowed'], 'refusal' => $login['refusal'],
            'addresses' => array_map(fn (array $a) => ['address' => $a['address'], 'confirmed' => $a['confirmed']], $login['addresses']),
            'last_login_at' => $login['last']?->toIso8601String(), 'second_factor' => $login['second_factor'],
            // The reason is free text of an administrator: not to AI assistants (MCP).
            'locked' => $login['locked'] !== null ? ['at' => $login['locked']['at']->toIso8601String(), 'reason' => ApiContext::viaMcp() ? null : $login['locked']['reason'], 'by' => $login['locked']['by']] : null,
            'early_login_allowed_at' => $login['early']?->toIso8601String(), 'minimum_age' => Logins::minimumAge(),
        ]]);
    }

    private function me(): Person
    {
        $person = auth()->user();

        return $person instanceof Person ? $person : abort(401);
    }

    private function protect(): void
    {
        if (ApiContext::viaMcp() && ! ApiContext::allows('approvals:decide')) {
            throw new AuthorizationException('Via MCP, locking a login and lifting the lock need the scope approvals:decide.');
        }
    }
}

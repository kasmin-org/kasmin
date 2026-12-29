<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * API/MCP token: acts on behalf of a person (an administrator), limited to its scopes; only the hash is stored.
 *
 * @property int $id
 * @property int $person_id
 * @property string $name
 * @property string $token_hash
 * @property string $prefix
 * @property list<string> $scopes
 * @property bool $mcp
 * @property bool $health_data
 * @property bool $hold_mails what its requests would send waits for an approval (HeldMails)
 * @property Carbon|null $expires_at
 * @property Carbon|null $last_used_at
 * @property Carbon|null $revoked_at
 */
class ApiToken extends BaseModel
{
    /**
     * Scopes; health data, the own notes on the dashboard, deciding approvals, settings, roles, anonymising, locking logins and SEPA files are separate and
     * off by default. Tokens are only made in the admin interface, so only a human gives them.
     */
    public const SCOPES = [
        'people:read', 'people:write', 'events:read', 'events:write', 'finance:read', 'finance:write', 'finance:sepa',
        'mail:read', 'mail:write', 'automations:read', 'automations:write', 'automations:run', 'approvals:decide',
        'import:write', 'audit:read', 'health:read', 'health:write', 'settings:write', 'roles:write', 'privacy:write', 'logins:write',
        'notes:read', 'notes:write',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['scopes' => 'array', 'mcp' => 'boolean', 'health_data' => 'boolean', 'hold_mails' => 'boolean', 'expires_at' => 'datetime', 'last_used_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /**
     * Creates a token; the plain value is returned once and never stored. $healthData is the switch "Health
     * data": the scopes health:read and health:write count only with it; null switches it on when one of them is given.
     * $holdMails is the switch "Send mails only after approval"; null: on for a token of AI assistants.
     *
     * @param  list<string>  $scopes
     * @return array{token: ApiToken, plain: string}
     */
    public static function issue(Person $person, string $name, array $scopes, bool $mcp = false, ?Carbon $expiresAt = null, ?bool $healthData = null, ?bool $holdMails = null): array
    {
        $plain = 'kas_'.Str::random(48);
        $scopes = array_values(array_intersect($scopes, self::SCOPES));
        $token = self::query()->create([
            'person_id' => $person->id, 'name' => $name, 'token_hash' => hash('sha256', $plain), 'prefix' => substr($plain, 0, 10),
            'scopes' => $scopes, 'mcp' => $mcp, 'expires_at' => $expiresAt,
            'hold_mails' => $holdMails ?? $mcp,
            'health_data' => $healthData ?? array_intersect($scopes, ['health:read', 'health:write']) !== [],
        ]);

        return ['token' => $token, 'plain' => $plain];
    }

    public static function findValid(string $plain): ?self
    {
        $token = self::query()->where('token_hash', hash('sha256', $plain))->with('person')->first();

        return $token !== null && $token->isUsable() ? $token : null;
    }

    public function isUsable(): bool
    {
        return $this->revoked_at === null && ($this->expires_at === null || $this->expires_at->isFuture())
            // not after the owner lost the role or may no longer log in (locked, anonymised, no login address)
            && $this->person !== null && $this->person->isAdministrator() && $this->person->mayLogIn();
    }

    public function can(string $scope): bool
    {
        return in_array($scope, $this->scopes, true);
    }
}

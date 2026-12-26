<?php

namespace App\Support\Api;

use App\Models\ApiToken;

/**
 * The scopes of an API token by area: the grid of the dialog "Create token" shows them in rows
 * (areas) and columns (read, write, admin), with presets and a summary in plain words. Tokens still store single scopes
 * (ApiToken::SCOPES); every one of them belongs to exactly one cell (a test keeps it so).
 *
 * Rules: writing needs reading, admin needs reading and writing – a tick of a column of an area also ticks the columns to
 * its left, unticking one removes those to its right. "Global / everything" sets a column in every area except the
 * protected scopes (health data, SEPA files, the own notes): those are only ticked on their own, with a warning.
 */
final class TokenScopes
{
    public const array COLUMNS = ['read', 'write', 'admin'];

    /** @var array<string, array{read: list<string>, write: list<string>, admin: list<string>}> area => column => scopes */
    public const array AREAS = [
        'people' => ['read' => ['people:read'], 'write' => ['people:write', 'import:write'], 'admin' => ['logins:write', 'privacy:write']],
        'events' => ['read' => ['events:read'], 'write' => ['events:write'], 'admin' => []],
        'health' => ['read' => ['health:read'], 'write' => ['health:write'], 'admin' => []],
        'mail' => ['read' => ['mail:read'], 'write' => ['mail:write'], 'admin' => []],
        'finance' => ['read' => ['finance:read'], 'write' => ['finance:write'], 'admin' => ['finance:sepa']],
        'automations' => ['read' => ['automations:read'], 'write' => ['automations:write', 'automations:run'], 'admin' => ['approvals:decide']],
        'administration' => ['read' => ['audit:read'], 'write' => [], 'admin' => ['settings:write', 'roles:write']],
        'notes' => ['read' => ['notes:read'], 'write' => ['notes:write'], 'admin' => []],
    ];

    /** Never set by "Global / everything" or the box of a whole area – only by their own tick, with a warning. */
    public const array PROTECTED = ['health:read', 'health:write', 'finance:sepa', 'notes:read', 'notes:write'];

    /** The areas whose rows show a warning (all of their scopes or one are protected). */
    public const array WARNINGS = ['health', 'finance', 'notes'];

    /**
     * Presets that fill in the ticks (they can be changed afterwards); none has health data, SEPA or the own notes. The assistant also
     * switches "May be used by AI assistants (MCP)" on.
     *
     * @var array<string, list<string>>
     */
    public const array PRESETS = [
        'read_only' => ['people:read', 'events:read', 'finance:read', 'mail:read', 'automations:read', 'audit:read'],
        'website' => ['events:read'],
        'assistant' => ['people:read', 'events:read', 'finance:read', 'mail:read', 'automations:read', 'automations:run'],
    ];

    public const array MCP_PRESETS = ['assistant'];

    /** The area of a scope. */
    public static function areaOf(string $scope): ?string
    {
        foreach (self::AREAS as $area => $columns) {
            foreach ($columns as $scopes) {
                if (in_array($scope, $scopes, true)) {
                    return $area;
                }
            }
        }

        return null;
    }

    /**
     * Writing and admin need reading: the scopes with the read scopes of every area that has another scope; in the order of
     * ApiToken::SCOPES, unknown ones left out.
     *
     * @param  array<int, mixed>  $scopes
     * @return list<string>
     */
    public static function complete(array $scopes): array
    {
        $scopes = array_values(array_intersect(ApiToken::SCOPES, array_map(strval(...), $scopes)));
        foreach (self::AREAS as $columns) {
            if (array_intersect($scopes, [...$columns['write'], ...$columns['admin']]) !== []) {
                $scopes = [...$scopes, ...$columns['read']];
            }
        }

        return array_values(array_intersect(ApiToken::SCOPES, $scopes));
    }

    /**
     * What the grid needs in the browser: per area its label, its columns, its scopes with a help text and a warning.
     *
     * @return list<array{key: string, label: string, warning: string|null, columns: array<string, list<string>>, scopes: list<array{scope: string, help: string, protected: bool}>}>
     */
    public static function grid(): array
    {
        $rows = [];
        foreach (self::AREAS as $area => $columns) {
            $scopes = [];
            foreach (self::COLUMNS as $column) {
                foreach ($columns[$column] as $scope) {
                    $scopes[] = ['scope' => $scope, 'help' => (string) __('api.scope_help.'.$scope), 'protected' => in_array($scope, self::PROTECTED, true)];
                }
            }
            $rows[] = ['key' => $area, 'label' => (string) __('api.grid.areas.'.$area), 'columns' => $columns, 'scopes' => $scopes,
                'warning' => in_array($area, self::WARNINGS, true) ? (string) __('api.grid.warnings.'.$area) : null];
        }

        return $rows;
    }

    /**
     * The summary below the grid in plain words: what the token may do, area by area, and what it may not (health data, SEPA).
     *
     * @param  array<int, mixed>  $scopes
     */
    public static function summary(array $scopes, bool $mcp = false, ?string $locale = null): string
    {
        $scopes = array_values(array_intersect(ApiToken::SCOPES, array_map(strval(...), $scopes)));
        if ($scopes === []) {
            return (string) __('api.grid.summary.nothing', [], $locale);
        }
        $lines = [(string) __('api.grid.summary.may', [], $locale)];
        foreach (self::AREAS as $area => $columns) {
            $verbs = [];
            foreach (self::COLUMNS as $column) {
                foreach ($columns[$column] as $scope) {
                    if (in_array($scope, $scopes, true)) {
                        $verbs[] = (string) __('api.grid.verbs.'.$scope, [], $locale);
                    }
                }
            }
            if ($verbs !== []) {
                $lines[] = '• '.__('api.grid.areas.'.$area, [], $locale).': '.implode(', ', $verbs);
            }
        }
        if (array_intersect($scopes, ['health:read', 'health:write']) === []) {
            $lines[] = (string) __('api.grid.summary.no_health', [], $locale);
        }
        if (in_array('finance:write', $scopes, true) && ! in_array('finance:sepa', $scopes, true)) {
            $lines[] = (string) __('api.grid.summary.no_sepa', [], $locale);
        }
        $lines[] = (string) __($mcp ? 'api.grid.summary.mcp' : 'api.grid.summary.no_mcp', [], $locale);

        return implode("\n", $lines);
    }
}

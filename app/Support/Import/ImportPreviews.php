<?php

namespace App\Support\Import;

use App\Support\Api\ApiContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The rows of a dry run of REST or MCP, kept for the import that follows: the import names the dry run instead of sending the
 * same rows a second time (for an AI assistant half the text). Personal data: encrypted, for one day at most, only for the
 * token that made the dry run, and gone once the import has started.
 */
final class ImportPreviews
{
    public const int HOURS = 24;

    /** @param  list<array<string, mixed>>  $rows */
    public static function put(string $source, array $rows): string
    {
        $id = (string) Str::uuid();
        Cache::put(self::key($id), Crypt::encryptString((string) json_encode(['token' => ApiContext::token()?->id, 'source' => $source, 'rows' => $rows])), now()->addHours(self::HOURS));

        return $id;
    }

    /**
     * The source and the rows of a dry run.
     *
     * @return array{source: string, rows: list<array<string, mixed>>}
     *
     * @throws ValidationException when it is unknown, expired or of another token
     */
    public static function get(string $id): array
    {
        $stored = Cache::get(self::key($id));
        $data = is_string($stored) ? json_decode(Crypt::decryptString($stored), true) : null;
        if (! is_array($data) || ($data['token'] ?? null) !== ApiContext::token()?->id || ! is_string($data['source'] ?? null) || ! is_array($data['rows'] ?? null)) {
            throw ValidationException::withMessages(['preview_id' => 'Unknown or expired dry run (kept for '.self::HOURS.' hours, for the token that made it): send the rows again.']);
        }
        $rows = [];
        foreach ($data['rows'] as $row) {
            $rows[] = is_array($row) ? self::keys($row) : [];
        }

        return ['source' => $data['source'], 'rows' => $rows];
    }

    public static function forget(string $id): void
    {
        Cache::forget(self::key($id));
    }

    /**
     * @param  array<mixed>  $row
     * @return array<string, mixed>
     */
    private static function keys(array $row): array
    {
        $out = [];
        foreach ($row as $key => $value) {
            $out[(string) $key] = $value;
        }

        return $out;
    }

    private static function key(string $id): string
    {
        return 'import-preview:'.$id;
    }
}

<?php

namespace Tests\Feature\Api;

use Tests\TestCase;

/**
 * The OpenAPI document of the REST API, fetched from /docs/api.json once per test process (0.47). Generating it takes
 * about 15 seconds, and it depends only on the code and the table structure, which are the same for every test of a
 * process – the five tests that read it took more than a minute together.
 */
final class OpenApiDocument
{
    /** @var array<mixed>|null */
    private static ?array $document = null;

    /** @return array<mixed> */
    public static function of(TestCase $test): array
    {
        return self::$document ??= (array) $test->getJson('/docs/api.json')->assertOk()->json();
    }

    /** @return array<mixed> */
    public static function paths(TestCase $test): array
    {
        return (array) (self::of($test)['paths'] ?? []);
    }
}

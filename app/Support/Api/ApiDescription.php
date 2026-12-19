<?php

namespace App\Support\Api;

use Dedoc\Scramble\CacheableGenerator;
use stdClass;

/**
 * The OpenAPI description of the REST API (X02), public at /docs/api and /docs/api.json. To work it out takes the server
 * many seconds, so the release package and the Docker image bring it along (scramble:export) and the web server only
 * hands it out; it is worked out on demand only while somebody develops Kasmin.
 */
final class ApiDescription
{
    /** The description with the address of this installation; null: the file is missing. */
    public static function document(): ?stdClass
    {
        $document = json_decode(app()->environment('local', 'testing') ? self::workedOut() : self::delivered());
        if (! $document instanceof stdClass) {
            return null;
        }
        $document->servers = [(object) ['url' => self::address()]];

        return $document;
    }

    /** Where the API answers: what the settings say, never the address of the request – that one can be forged. */
    public static function address(): string
    {
        return rtrim(config()->string('app.url'), '/').'/'.config()->string('scramble.api_path');
    }

    private static function delivered(): string
    {
        return (string) @file_get_contents(base_path(config()->string('scramble.export_path')));
    }

    private static function workedOut(): string
    {
        return (string) json_encode(app(CacheableGenerator::class)());
    }
}

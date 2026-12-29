<?php

namespace App\Support\Api;

use App\Mcp\ApiTool;
use App\Mcp\KasminServer;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\JsonSchema\Types\Type;
use ReflectionClass;

/**
 * The descriptions of the parameters that the MCP tools give, by the endpoint a tool calls. The OpenAPI document takes them for a field
 * of a request body that has no description of its own, so a field is described once for REST and MCP.
 */
final class ToolDescriptions
{
    /** @var array<string, array<string, string>>|null */
    private static ?array $byEndpoint = null;

    /**
     * @param  string  $method  e.g. POST
     * @param  string  $uri  the path of the route without api/v1, e.g. /people/{person}/memberships
     * @return array<string, string> description by parameter name
     */
    public static function for(string $method, string $uri): array
    {
        return (self::$byEndpoint ??= self::load())[strtoupper($method).' '.self::normalise($uri)] ?? [];
    }

    private static function normalise(string $uri): string
    {
        return (string) preg_replace('/\{\w+\??\}/', '{}', '/'.ltrim($uri, '/'));
    }

    /** @return array<string, array<string, string>> */
    private static function load(): array
    {
        /** @var list<class-string<ApiTool>> $tools */
        $tools = (new ReflectionClass(KasminServer::class))->getProperty('tools')->getDefaultValue();
        $out = [];
        foreach ($tools as $class) {
            [$method, $uri] = $class::ENDPOINT;
            if ($method === '') {
                continue;
            }
            $key = $method.' '.self::normalise($uri);
            /** @var array<string, Type> $schema */
            $schema = (new $class)->schema(new JsonSchemaTypeFactory);
            foreach ($schema as $name => $type) {
                $description = $type->toArray()['description'] ?? null;
                if (is_string($description) && $description !== '') {
                    $out[$key][$name] ??= $description;
                }
            }
        }

        return $out;
    }
}

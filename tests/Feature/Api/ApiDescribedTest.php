<?php

namespace Tests\Feature\Api;

use App\Mcp\KasminServer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use ReflectionClass;
use Tests\TestCase;

/**
 * An assistant and a developer only know what the description says: every endpoint of the OpenAPI document has a summary and
 * every parameter of a body a description, and every MCP tool has a description and a description for each of its parameters.
 */
class ApiDescribedTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_endpoint_has_a_summary_and_every_body_field_a_description(): void
    {
        $missing = [];
        foreach (OpenApiDocument::paths($this) as $path => $operations) {
            foreach ((array) $operations as $method => $operation) {
                $operation = (array) $operation;
                if ($this->text($operation['summary'] ?? '').$this->text($operation['description'] ?? '') === '') {
                    $missing[] = strtoupper((string) $method).' '.$path.' (no summary)';
                }
                foreach ((array) data_get($operation, 'requestBody.content.application/json.schema.properties', []) as $name => $property) {
                    if ($this->text(data_get($property, 'description')) === '') {
                        $missing[] = strtoupper((string) $method).' '.$path.' '.$name;
                    }
                }
            }
        }
        $this->assertSame([], $missing, 'Without a description: '.implode('; ', $missing));
    }

    public function test_every_mcp_tool_and_every_parameter_has_a_description(): void
    {
        $missing = [];
        /** @var list<class-string<Tool>> $tools */
        $tools = (new ReflectionClass(KasminServer::class))->getProperty('tools')->getDefaultValue();
        foreach ($tools as $class) {
            $description = (new ReflectionClass($class))->getAttributes(Description::class)[0] ?? null;
            if ($description === null || strlen($this->text($description->newInstance()->value)) < 20) {
                $missing[] = $class.' (tool)';
            }
            /** @var array<string, Type> $schema */
            $schema = (new $class)->schema(new JsonSchemaTypeFactory);
            foreach ($schema as $name => $type) {
                if ($this->text($type->toArray()['description'] ?? '') === '') {
                    $missing[] = $class.' '.$name;
                }
            }
        }
        $this->assertSame([], $missing, 'Without a description: '.implode('; ', $missing));
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}

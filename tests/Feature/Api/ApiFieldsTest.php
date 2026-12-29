<?php

namespace Tests\Feature\Api;

use App\Mcp\Tools\CreateMembershipType;
use App\Mcp\Tools\CreatePersonField;
use App\Mcp\Tools\CreateRecurrence;
use App\Mcp\Tools\UpdateMembershipType;
use App\Mcp\Tools\UpdatePersonField;
use App\Mcp\Tools\UpdateRecurrence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Server\Tool;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Creating and changing describe their fields once (app/Support/Api/Fields). The generated OpenAPI document and the MCP
 * schemas must name the same fields with the same descriptions and the same required ones – they cannot drift apart.
 */
class ApiFieldsTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: string, 1: string, 2: class-string, 3: bool, 4: list<string>}> */
    public static function operations(): array
    {
        return [
            'create membership type' => ['/membership-types', 'post', CreateMembershipType::class, true, []],
            'update membership type' => ['/membership-types/{type}', 'patch', UpdateMembershipType::class, false, ['type']],
            'create person field' => ['/person-fields', 'post', CreatePersonField::class, true, []],
            'update person field' => ['/person-fields/{field}', 'patch', UpdatePersonField::class, false, ['field', 'clear']],
            'create recurrence' => ['/recurrences', 'post', CreateRecurrence::class, true, []],
            'update recurrence' => ['/recurrences/{recurrence}', 'patch', UpdateRecurrence::class, false, ['id']],
        ];
    }

    /**
     * @param  class-string  $tool
     * @param  list<string>  $toolOnly  parameters only the tool has (the record to change, "clear")
     */
    #[DataProvider('operations')]
    public function test_openapi_and_mcp_describe_the_same_fields(string $path, string $method, string $tool, bool $create, array $toolOnly): void
    {
        $body = (array) data_get(OpenApiDocument::paths($this), [$path, $method, 'requestBody', 'content', 'application/json', 'schema'], []);
        $properties = (array) ($body['properties'] ?? []);
        $this->assertNotEmpty($properties, "{$method} {$path} has no documented body");

        $mcp = $this->schemaOf($tool);
        $mcp = array_diff_key($mcp, array_flip($toolOnly));
        $this->assertEqualsCanonicalizing(array_keys($mcp), array_keys($properties), "{$method} {$path}: fields");

        foreach ($mcp as $name => $type) {
            $schema = $type->toArray();
            $this->assertSame(data_get($properties, [$name, 'description']), $schema['description'], "{$method} {$path}: description of {$name}");
            $this->assertSame(data_get($properties, [$name, 'enum']), $schema['enum'] ?? null, "{$method} {$path}: values of {$name}");
        }
        $this->assertEqualsCanonicalizing((array) ($body['required'] ?? []), $this->requiredOf($tool, $toolOnly), "{$method} {$path}: required");
    }

    /**
     * @param  class-string  $tool
     * @param  list<string>  $toolOnly
     * @return list<string>
     */
    private function requiredOf(string $tool, array $toolOnly): array
    {
        $out = [];
        foreach ($this->schemaOf($tool) as $name => $type) {
            if (! in_array($name, $toolOnly, true) && $this->isRequired($type)) {
                $out[] = $name;
            }
        }

        return $out;
    }

    /**
     * @param  class-string  $tool
     * @return array<string, Type>
     */
    private function schemaOf(string $tool): array
    {
        $instance = new $tool;
        $this->assertInstanceOf(Tool::class, $instance);

        /** @var array<string, Type> $fields */
        $fields = $instance->schema(new JsonSchemaTypeFactory);

        return $fields;
    }

    private function isRequired(Type $type): bool
    {
        return (fn (): bool => $this->required ?? false)->call($type);
    }
}

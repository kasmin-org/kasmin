<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('read_audit_log')]
#[Description('Reads the audit log (who did what when), newest first. Every entry has exactly one category: security (login and security), people (people and memberships), events (events and registrations), forms, health (health data: reading and changing forms with health data, emergency contacts), finance (finance and accounting), mail (mail and mailings), automations (automations and approvals), privacy (data protection) or system (settings and system). Only the categories whose area the token may read: people, forms and privacy need people:read, events events:read, health health:read, finance finance:read, mail mail:read, automations automations:read, security and system settings:write; asking for another category is refused.')]
#[IsReadOnly]
class ReadAuditLog extends ApiTool
{
    public const ENDPOINT = ['GET', '/audit'];

    protected string $scope = 'audit:read';

    public function handle(Request $request): Response
    {
        $args = $this->args($request);
        $path = '/audit';

        return $this->call('GET', $path, $args);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'category' => $schema->string()->description('only these categories: one key or several separated by commas, e.g. finance or security,privacy'),
            'action' => $schema->string()->description('action prefix, e.g. login. or import.'),
            'from' => $schema->string()->description('from: a date YYYY-MM-DD (from its local midnight) or a time; without an offset in the time zone of the settings'),
            'to' => $schema->string()->description('to: a date YYYY-MM-DD includes that whole local day; a time (with or without offset) is the moment itself, included'),
        ];
    }
}

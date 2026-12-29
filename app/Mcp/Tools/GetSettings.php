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

#[Name('get_settings')]
#[Description('The settings that can be changed via the API: organisation (name, address, e-mail, website, logo, footer), invoices (number format and next number, due days, reminders, which template prints what), the colour of the mails, children and legal guardians (use_children), approval of mailings, digest time, the switches of the accounting, the four-eyes principle of expense claims, and – to read only – the retention of receipt files (retention_receipt_years) and IBAN copies (retention_iban_days: deleted once the bank statement confirms the payout, at the latest these days after it; null = kept for good). Retention periods, bank data, public address, mail test mode, the age from which children log in themselves, how long a role for the own events keeps its rights, updates, the reverse proxy and the AI settings are changed only in the admin interface.')]
#[IsReadOnly]
class GetSettings extends ApiTool
{
    public const ENDPOINT = ['GET', '/settings'];

    protected string $scope = 'settings:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
        ];
    }
}

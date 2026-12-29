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

#[Name('get_report_pack')]
#[Description('The report pack of a period for the audit, as the admin interface prints it: cover (period with status, created at and by, key figures in the currency of the installation, checks that must be 0) and every report as a table – income and expenditure account, statement of assets, balance sheet and income statement (only while use_balance_sheet, "Anlagen und Abgrenzungen", is on), cost centres, statement of funds, open items and the journal (these two name people). Period default the current one. Every pack is recorded in the audit log.')]
#[IsReadOnly]
class GetReportPack extends ApiTool
{
    public const ENDPOINT = ['GET', '/accounting/report-pack'];

    protected string $scope = 'finance:read';

    public function handle(Request $request): Response
    {
        $args = $this->args($request);
        unset($args['format']); // the PDF is not for a tool answer

        return $this->callEndpoint($args);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'period' => $schema->string()->description('period: id or exact name'),
        ];
    }
}

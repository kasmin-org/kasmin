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

#[Name('export_journal')]
#[Description('The journal of a period for the tax adviser, as headers and rows in a documented layout: kasmin (one row per line of a booking: date, booking number, receipt, account number and name, counter account where the other side has one line, debit, credit, cost centre, fund, person, text, note, kind, reversed booking) or bmd_datev (one row per account and counter account, close to the imports of BMD and DATEV). Persons only by their public id unless names is true. Every export is recorded in the audit log.')]
#[IsReadOnly]
class ExportJournal extends ApiTool
{
    public const ENDPOINT = ['GET', '/accounting/journal-export'];

    protected string $scope = 'finance:read';

    public function handle(Request $request): Response
    {
        $args = $this->args($request);
        $args['format'] = 'json'; // the CSV file is for the admin interface and REST

        return $this->callEndpoint($args);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'period' => $schema->string()->description('period: id or exact name (default the current one)'),
            'from' => $schema->string()->description('instead of a period: first day (YYYY-MM-DD), with to'),
            'to' => $schema->string()->description('instead of a period: last day (YYYY-MM-DD), with from'),
            'layout' => $schema->string()->description('kasmin (default) or bmd_datev'),
            'names' => $schema->boolean()->description('true: names of persons and notes of the lines; default: only the public id'),
        ];
    }
}

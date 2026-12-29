<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use App\Support\Finance\BankStatement;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('import_bank_statement')]
#[Description('Takes in a bank statement as the text of a CSV file: incoming lines become payments and are matched with the open invoices, outgoing ones with the payouts booked. A fully paid invoice sends its confirmation to the payer, unless quiet is true (a statement of the past, e.g. when taking over from another system). Lines known already are skipped, so the same file can be sent again – do that while remaining is above 0. Say first which file and which columns you take, and afterwards what was matched and what is unclear (list_payments with match suggested or unmatched). An XLSX file is imported in the admin interface or via REST.')]
class ImportBankStatement extends ApiTool
{
    public const ENDPOINT = ['POST', '/bank-statements'];

    protected string $scope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->args($request));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'content' => $schema->string()->description('the text of the CSV file with its heading')->required(),
            'account' => $schema->string()->description('id, name or IBAN of the bank account; needed when there are several'),
            'columns' => $schema->object(array_map(fn (): Type => $schema->integer()->description('number of the column, counted from 1'), array_flip(BankStatement::COLUMNS)))
                ->description('where date, amount, reference, name and iban are; left out: as in the last file of the interface'),
            'skip_rows' => $schema->integer()->description('number of heading lines'),
            'delimiter' => $schema->string()->enum([';', ',', 'tab'])->description('what separates the columns'),
            'date_format' => $schema->string()->enum(array_keys(BankStatement::DATE_FORMATS))->description('how dates are written: d.m.Y for 31.12.2027'),
            'quiet' => $schema->boolean()->description('true: no payment confirmations for the invoices it pays (a statement of the past); default false'),
        ];
    }
}

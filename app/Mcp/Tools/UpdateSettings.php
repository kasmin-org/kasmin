<?php

namespace App\Mcp\Tools;

use App\Mcp\ApiTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('update_settings')]
#[Description('Changes settings of the organisation; only the fields that are sent change. They apply to everybody at once (e.g. the name and legal footer on all invoices and mails). Via MCP, changing mailing_approval_above (from how many recipients a mailing needs an approval) or expense_four_eyes (expense claims approved by a second person) also needs the permission approvals:decide. A shorter retention of receipt files or IBAN copies that deletes something is refused with the numbers until confirm_receipt_files and confirm_iban_copies repeat them. Show the human the change and ask first.')]
#[IsDestructive]
class UpdateSettings extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/settings'];

    protected string $scope = 'settings:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->argsWithClear($request, ['organisation_address', 'organisation_email', 'organisation_website', 'organisation_legal_footer', 'digest_time', 'approval_days', 'approval_summary_time',
            'retention_receipt_years', 'retention_iban_days']));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'organisation_name' => $schema->string()->description('name of the organisation'),
            'organisation_address' => $schema->string()->description('address'),
            'organisation_email' => $schema->string()->description('e-mail address'),
            'organisation_website' => $schema->string()->description('website (URL)'),
            'organisation_legal_footer' => $schema->string()->description('legal footer of invoices and mails'),
            'invoice_due_days' => $schema->integer()->description('days until an invoice is due'),
            'invoice_reminder_days_before' => $schema->integer()->description('days before the due date for the reminder'),
            'invoice_overdue_days' => $schema->string()->description('days after the due date for the overdue reminders, separated by commas, e.g. "7,21"'),
            'invoice_attach_paid' => $schema->boolean()->description('attach the paid invoice to the payment confirmation'),
            'max_guardians' => $schema->integer()->description('running legal guardians per child at most (default 3; global, no exception per child)'),
            'use_children' => $schema->boolean()->description('use children and legal guardians: false = no legal guardians, no children in the portal, no sibling discount, no settings and automations for children; switched off only while no person has a running legal guardian'),
            'mailing_approval_above' => $schema->integer()->description('mailings to more recipients need an approval; 0 = never. Needs approvals:decide'),
            'digest_time' => $schema->string()->description('time of the daily digest HH:MM'),
            'approval_days' => $schema->integer()->description('days an approval request stays open'),
            'approval_summary_time' => $schema->string()->description('time(s) of day HH:MM, comma separated, at which approvers get one mail with all open approvals; empty = each request at once'),
            'use_accounting' => $schema->boolean()->description('use the accounting: false = only invoices, payments and refunds (no periods, bookings, expense claims, reports); switched off only while nothing is booked'),
            'use_cost_centers' => $schema->boolean()->description('use cost centres; switched off only with one cost centre that carries its result and without funds'),
            'use_funds' => $schema->boolean()->description('use funds (needs cost centres); switched off only with the general fund alone'),
            'use_budgets' => $schema->boolean()->description('use budgets of the periods: false = no budgets, no report budget and no budget columns (the budget tools answer HTTP 409); stored budgets stay and are back when switched on'),
            'expense_four_eyes' => $schema->boolean()->description('expense claims are approved by a second person (not the one who entered it, not the person it is for); switched on only with at least two people who can approve. Needs approvals:decide'),
            'retention_receipt_years' => $schema->integer()->description('years receipt files of expense claims and typed bookings are kept, 1-30, counted from the end of the calendar year in which the period of the booking ends; put the name in clear to keep them for good'),
            'retention_iban_days' => $schema->integer()->description('IBAN copies of paid expense claims are deleted once the bank statement confirms the payout, at the latest these days after the payout (0 = the night after; default 60); put the name in clear to keep them for good'),
            'confirm_receipt_files' => $schema->integer()->description('with a shorter retention: the number of receipt files the refusal named, only after the human has seen it'),
            'confirm_iban_copies' => $schema->integer()->description('with a shorter retention: the number of IBAN copies the refusal named, only after the human has seen it'),
            'clear' => $schema->array()->items($schema->string())->description('names of fields to empty: organisation_address, organisation_email, organisation_website, organisation_legal_footer, digest_time, approval_days, approval_summary_time; retention_receipt_years and retention_iban_days: kept for good'),
        ];
    }
}

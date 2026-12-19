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
#[Description('Changes settings of the organisation; only the fields that are sent change. They apply to everybody at once (e.g. the name and legal footer on all invoices and mails). Changing mailing_approval_above (from how many recipients a mailing needs an approval) or expense_four_eyes (expense claims approved by a second person) also needs the permission approvals:decide. use_accounting alone also works with finance:write. Retention periods, bank data and other settings that delete something or redirect money or data are changed only in the admin interface (refused here). Show the human the change and ask first.')]
#[IsDestructive]
class UpdateSettings extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/settings'];

    protected string $scope = 'settings:write';

    /** use_accounting alone also with finance:write (Q47). */
    protected string $orScope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->argsWithClear($request, ['organisation_address', 'organisation_email', 'organisation_website', 'organisation_country', 'privacy_policy_url', 'public_logo', 'organisation_legal_footer', 'digest_time', 'approval_days', 'approval_summary_time']));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'organisation_name' => $schema->string()->description('name of the organisation'),
            'organisation_address' => $schema->string()->description('address'),
            'organisation_email' => $schema->string()->description('e-mail address'),
            'organisation_website' => $schema->string()->description('website (URL)'),
            'currency' => $schema->string()->enum(['EUR', 'CHF'])->description('currency of every amount; only until something is invoiced, paid or booked'),
            'organisation_country' => $schema->string()->description('country of the organisation (ISO code, e.g. AT), proposed for a new person'),
            'privacy_policy_url' => $schema->string()->description('address (URL) of the privacy policy, linked at the consent of the public forms; empty: the system status warns'),
            'public_logo' => $schema->string()->description('public logo next to the name in the head of the portal and the public forms: base64 of a PNG, JPEG or WebP image (at most 1 MB, also a data URI); visible to everybody. get_settings returns its address'),
            'organisation_legal_footer' => $schema->string()->description('legal footer of invoices and mails'),
            'invoice_due_days' => $schema->integer()->description('days until an invoice is due'),
            'invoice_reminder_days_before' => $schema->integer()->description('days before the due date for the reminder'),
            'invoice_overdue_days' => $schema->string()->description('days after the due date for the overdue reminders, separated by commas, e.g. "7,21"'),
            'invoice_attach_paid' => $schema->boolean()->description('attach the paid invoice to the payment confirmation'),
            'use_children' => $schema->boolean()->description('use children and legal guardians: false = no legal guardians, no children in the portal, no sibling discount, no settings and automations for children; switched off only while no person has a running legal guardian'),
            'use_letters' => $schema->boolean()->description('use letters by post for people and organisations without e-mail (print queue, address labels); switched off only while no letter waits'),
            'mailing_approval_above' => $schema->integer()->description('mailings to more recipients need an approval; 0 = never. Needs approvals:decide'),
            'digest_time' => $schema->string()->description('time of the daily digest HH:MM'),
            'approval_days' => $schema->integer()->description('days an approval request stays open'),
            'approval_summary_time' => $schema->string()->description('time(s) of day HH:MM, comma separated, at which approvers get one mail with all open approvals; empty = each request at once'),
            'use_accounting' => $schema->boolean()->description('use the accounting: false = only invoices, payments and refunds (no periods, bookings, expense claims, reports); switched off only while nothing is booked; with finance:write alone send only this field'),
            'use_cost_centers' => $schema->boolean()->description('use cost centres; switched off only with one cost centre that carries its result and without funds. Switched on later (bookings exist) it is refused while a series has no cost centre or booking lines would move: use cost_centers_switch_on_preview and switch_on_cost_centers'),
            'use_funds' => $schema->boolean()->description('use funds (needs cost centres); switched off only with the general fund alone'),
            'use_budgets' => $schema->boolean()->description('use budgets of the periods: false = no budgets, no report budget and no budget columns (the budget tools answer HTTP 409); stored budgets stay and are back when switched on'),
            'use_expenses' => $schema->boolean()->description('use expense claims of the team: false = the tools of the expense claims answer HTTP 409 and the portal has no page for them; off only while no claim is open'),
            'use_balance_sheet' => $schema->boolean()->description('fixed assets with depreciation, and amounts for later periods wait for them (for a balance sheet): false = their tools answer HTTP 409 and an amount counts when it is booked; off only while there is neither a fixed asset nor a deferred amount'),
            'expense_four_eyes' => $schema->boolean()->description('expense claims are approved by a second person (not the one who entered it, not the person it is for); switched on only with at least two people who can approve. Needs approvals:decide'),
            'clear' => $schema->array()->items($schema->string())->description('names of fields to empty: organisation_address, organisation_email, organisation_website, organisation_country, privacy_policy_url, public_logo, organisation_legal_footer, digest_time, approval_days, approval_summary_time'),
        ];
    }
}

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
#[Description('Changes settings of the organisation; only the fields that are sent change. They apply to everybody at once (e.g. the name and footer on all invoices and mails). Changing expense_four_eyes (expense claims approved by a second person) also needs the permission approvals:decide. The switches of the accounting and the settings of the invoices alone also work with finance:write. Retention periods, bank data, the age from which children log in themselves, how long a role for the own events keeps its rights and other settings that delete something or redirect money, logins or data are changed only in the admin interface (refused here); the newsletter with update_newsletter. Show the human the change and ask first.')]
#[IsDestructive]
class UpdateSettings extends ApiTool
{
    public const ENDPOINT = ['PATCH', '/settings'];

    protected string $scope = 'settings:write';

    /** The switches of the accounting and the settings of the invoices alone also with finance:write. */
    protected string $orScope = 'finance:write';

    public function handle(Request $request): Response
    {
        return $this->callEndpoint($this->argsWithClear($request, ['organisation_address', 'organisation_email', 'organisation_website', 'organisation_country', 'privacy_policy_url', 'logo', 'organisation_footer', 'digest_time', 'approval_days', 'approval_summary_time', 'invoice_reminder_days_before', 'invoice_overdue_days',
            'document_template_membership', 'document_template_event', 'document_template_reminder', 'document_template_credit_note']));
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
            'logo' => $schema->string()->description('logo of the organisation – head of the portal and the public forms, the mails and documents whose template shows it: base64 of a PNG or JPEG image (at most 1 MB, also a data URI); visible to everybody. get_settings returns its address'),
            'organisation_footer' => $schema->string()->description('footer of every mail and of the documents whose template shows it (legal notice: seat, register number, contact)'),
            'mail_color' => $schema->string()->description('colour of the buttons and the head of the mails, #rrggbb'),
            'invoice_number_format' => $schema->string()->description('number format of invoices; needs {number}, with {year} the numbers start anew every year, e.g. "{year}-{number}"'),
            'invoice_next_number' => $schema->integer()->description('the next invoice number (of the current year when the format has {year}); numbers taken already are skipped. To go on with the numbers of an earlier program'),
            'document_template_invoice' => $schema->integer()->description('id of the invoice template for every invoice (list_document_templates)'),
            'document_template_membership' => $schema->integer()->description('id of the invoice template for membership fees; clear = the one of the invoices'),
            'document_template_event' => $schema->integer()->description('id of the invoice template for invoices of events; clear = the one of the invoices'),
            'document_template_reminder' => $schema->integer()->description('id of the invoice template attached to payment reminders; clear = the one of the invoices'),
            'document_template_credit_note' => $schema->integer()->description('id of the invoice template for credit notes; clear = the one of the invoices'),
            'document_template_letter' => $schema->integer()->description('id of the letter template for letters by post'),
            'invoice_due_days' => $schema->integer()->description('days until an invoice is due'),
            'invoice_reminder_days_before' => $schema->integer()->description('days before the due date for the reminder; 0 or clear = no reminder before the due date'),
            'invoice_overdue_days' => $schema->string()->description('days after the due date for the overdue reminders, separated by commas, e.g. "7,21"; clear = no reminders after the due date'),
            'invoice_attach_paid' => $schema->boolean()->description('attach the paid invoice to the payment confirmation'),
            'use_children' => $schema->boolean()->description('use children and legal guardians: false = no legal guardians, no children in the portal, no sibling discount, no settings and automations for children; switched off only while no person has a running legal guardian'),
            'use_place_directory' => $schema->boolean()->description('suggest the town for a postal code and the postal codes for a town wherever an address is typed (Austria, Germany, Switzerland, Liechtenstein)'),
            'use_letters' => $schema->boolean()->description('use letters by post for people and organisations without e-mail (print queue, address labels); switched off only while no letter waits'),
            'use_webhooks' => $schema->boolean()->description('use webhooks (off by default): false = the webhook tools are not there, nothing is sent and automations have no step that calls one; stored webhooks stay. Switched off only while no active automation calls one'),
            'digest_time' => $schema->string()->description('time of the daily digest HH:MM'),
            'approval_days' => $schema->integer()->description('days an approval request stays open'),
            'approval_summary_time' => $schema->string()->description('time(s) of day HH:MM, comma separated, at which approvers get one mail with all open approvals; empty = each request at once'),
            'use_accounting' => $schema->boolean()->description('use the accounting: false = only invoices, payments and refunds (no periods, bookings, expense claims, reports); switched off only while nothing is booked; with finance:write alone send only this field'),
            'use_cost_centers' => $schema->boolean()->description('use cost centres; switched off only with one cost centre that carries its result and without funds. Switched on later, nothing booked so far changes'),
            'use_funds' => $schema->boolean()->description('use funds (needs cost centres); switched off only with the general fund alone'),
            'use_budgets' => $schema->boolean()->description('use budgets of the periods: false = no budgets, no report budget and no budget columns (the budget tools answer HTTP 409); stored budgets stay and are back when switched on'),
            'use_expenses' => $schema->boolean()->description('use expense claims of the team: false = the tools of the expense claims answer HTTP 409 and the portal has no page for them; off only while no claim is open'),
            'use_balance_sheet' => $schema->boolean()->description('fixed assets with depreciation, and amounts for later periods wait for them (for a balance sheet): false = their tools answer HTTP 409 and an amount counts when it is booked; off only while there is neither a fixed asset nor a deferred amount'),
            'expense_four_eyes' => $schema->boolean()->description('expense claims are approved by a second person (not the one who entered it, not the person it is for); switched on only with at least two people who can approve. Needs approvals:decide'),
            'clear' => $schema->array()->items($schema->string())->description('names of fields to empty: organisation_address, organisation_email, organisation_website, organisation_country, privacy_policy_url, logo, organisation_footer, digest_time, approval_days, approval_summary_time, invoice_reminder_days_before, invoice_overdue_days, document_template_membership, document_template_event, document_template_reminder, document_template_credit_note'),
        ];
    }
}

<?php

namespace App\Support\Automations\Actions;

use App\Models\Automation;
use App\Models\Event;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Support\Automations\Action;
use App\Support\Automations\ApprovalPerItem;
use App\Support\Automations\RemembersLeftOut;
use App\Support\Finance\FeePeriod;
use App\Support\Finance\InvoiceMail;
use App\Support\Finance\Invoices;
use App\Support\Finance\MembershipFees;

/**
 * Package 17: invoices of the membership fee per period (month, quarter, half year, year) for the types that invoice by
 * themselves – on the first day of a period or some days before it (MembershipFees::pendingPeriods()). One invoice per paying
 * person, membership type and period. 148B (package 17b): the automation runs in the mode "automatic"; the invoices of a type
 * with the switch "Approve the invoices first" wait for the approvers (ApprovalPerItem), as with the payment reminders.
 */
class MembershipPeriodInvoices implements Action, ApprovalPerItem, RemembersLeftOut
{
    public function __construct(private readonly MembershipFees $fees, private readonly Invoices $invoices) {}

    public function plan(Automation $automation, ?Event $event): array
    {
        $items = [];
        foreach ($this->fees->pendingPeriods() as $key => $group) {
            $period = FeePeriod::fromKey(explode('|', $key)[0]);
            $items[] = ['key' => 'group:'.$key, 'label' => $group->map(fn (Membership $m) => $m->person?->fullName())->unique()->implode(', '),
                'details' => (string) __('memberships.fee_of_period', ['period' => $period?->label() ?? '?'])];
        }

        return $items;
    }

    /** 148B (package 17b): the invoices of a type with the switch "Approve the invoices first" wait for the approvers. */
    public function needsApproval(Automation $automation, array $item): bool
    {
        return preg_match('/\|type:(\d+)\|/', $item['key'], $m) !== 1 || (bool) (MembershipType::query()->whereKey((int) $m[1])->value('fee_approval') ?? true);
    }

    public function execute(Automation $automation, array $item, ?Event $event): string
    {
        // group:2027-03|type:3|payer:12 – only this group is computed again (150B: one invoice per membership type); "|late": the
        // last period of the previous year in January (153B), only for the memberships it was proposed for.
        if (preg_match('/^group:([0-9QH-]+)\|(type:\d+\|)?payer:(\d+)(\|late)?$/', $item['key'], $m) !== 1 || ($period = FeePeriod::fromKey($m[1])) === null) {
            return 'skipped: unknown item';
        }
        $group = $this->fees->pendingPeriods((int) $m[3], $m[1], late: ($m[4] ?? '') !== '')->get(substr($item['key'], 6));
        $draft = $group !== null ? $this->fees->draft($period, $group) : null;
        if ($draft === null) {
            return 'skipped: already invoiced';
        }
        $invoice = $this->invoices->issue($draft);
        $sent = ! (bool) $automation->setting('send', true) || $this->invoices->send($invoice);

        return 'invoice '.$invoice->number.($sent ? '' : InvoiceMail::NOT_SENT);
    }
}

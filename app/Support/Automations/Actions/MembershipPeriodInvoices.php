<?php

namespace App\Support\Automations\Actions;

use App\Models\Automation;
use App\Models\Event;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Support\Automations\Action;
use App\Support\Automations\ApprovalPerItem;
use App\Support\Automations\ExplainsSkipped;
use App\Support\Automations\RemembersLeftOut;
use App\Support\Finance\FeePeriod;
use App\Support\Finance\InvoiceMail;
use App\Support\Finance\Invoices;
use App\Support\Finance\MembershipFees;
use App\Support\LocalTime;

/**
 * Invoices of the membership fee per period (month, quarter, half year, year) for the types that invoice by
 * themselves – on the first day of a period or some days before it (MembershipFees::pendingPeriods()). One invoice per paying
 * person, membership type and period. The automation runs in the mode "automatic"; the invoices of a type
 * with the switch "Approve the invoices first" wait for the approvers (ApprovalPerItem), as with the payment reminders.
 */
class MembershipPeriodInvoices implements Action, ApprovalPerItem, ExplainsSkipped, RemembersLeftOut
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

    /** Who the period of the run leaves out because the fee of its year was paid in the system used before. */
    public function skipped(Automation $automation, ?Event $event): array
    {
        $today = LocalTime::today();
        $skipped = [];
        foreach (MembershipType::query()->where('fee_run', '!=', 'manual')->orderBy('sort')->orderBy('id')->get() as $type) {
            // The period of the run: the newest one whose day has come (the earlier ones of the year had their runs).
            $due = MembershipFees::duePeriods($type, $today);
            if ($due === []) {
                continue;
            }
            $period = $due[count($due) - 1];
            foreach ($this->fees->skipped($period, $type->id) as $s) {
                $skipped[$s['membership']->id] = ['label' => (string) $s['membership']->person?->fullName(),
                    'details' => $type->label().' · '.$period->label().' · '.__('memberships.fee_paid_until_skip', ['year' => $s['year']])];
            }
        }

        return array_values($skipped);
    }

    /** The invoices of a type with the switch "Approve the invoices first" wait for the approvers. */
    public function needsApproval(Automation $automation, array $item): bool
    {
        return preg_match('/\|type:(\d+)\|/', $item['key'], $m) !== 1 || (bool) (MembershipType::query()->whereKey((int) $m[1])->value('fee_approval') ?? true);
    }

    public function execute(Automation $automation, array $item, ?Event $event): string
    {
        // group:2027-03|type:3|payer:12 – only this group is computed again (one invoice per membership type); "|late": the
        // last period of the previous year in January, only for the memberships it was proposed for.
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

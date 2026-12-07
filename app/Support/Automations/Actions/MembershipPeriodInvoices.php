<?php

namespace App\Support\Automations\Actions;

use App\Models\Automation;
use App\Models\Event;
use App\Models\Membership;
use App\Support\Automations\Action;
use App\Support\Finance\FeePeriod;
use App\Support\Finance\Invoices;
use App\Support\Finance\MembershipFees;

/**
 * Package 17: invoices of the membership fee per period (month, quarter, half year, year) for the types that invoice by
 * themselves – on the first day of a period or some days before it (MembershipFees::pendingPeriods()). One invoice per paying
 * person and period; with the mode "confirm" the approvers see the list first, as with the payment reminders.
 */
class MembershipPeriodInvoices implements Action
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

    public function execute(Automation $automation, array $item, ?Event $event): string
    {
        // group:2027-03|payer:12 – only this group is computed again.
        if (preg_match('/^group:([0-9QH-]+)\|payer:(\d+)$/', $item['key'], $m) !== 1 || ($period = FeePeriod::fromKey($m[1])) === null) {
            return 'skipped: unknown item';
        }
        $group = $this->fees->pendingPeriods((int) $m[2], $m[1])->get($m[1].'|payer:'.$m[2]);
        $draft = $group !== null ? $this->fees->draft($period, $group) : null;
        if ($draft === null) {
            return 'skipped: already invoiced';
        }
        $invoice = $this->invoices->issue($draft);
        if ((bool) $automation->setting('send', true)) {
            $this->invoices->send($invoice);
        }

        return 'invoice '.$invoice->number;
    }
}

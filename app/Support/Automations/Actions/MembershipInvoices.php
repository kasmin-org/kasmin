<?php

namespace App\Support\Automations\Actions;

use App\Models\Automation;
use App\Models\Event;
use App\Models\Membership;
use App\Support\Automations\Action;
use App\Support\Finance\Invoices;
use App\Support\Finance\MembershipFees;
use App\Support\LocalTime;

/**
 * PR04: invoices for the yearly membership fee of a chosen year per paying person (a child's legal guardian) – the run by hand
 * for the types with the yearly interval, e.g. in January or in autumn as a prepayment of the next year. Types that invoice
 * per month, quarter or half year, and those that invoice by themselves on a day, have MembershipPeriodInvoices (package 17);
 * a yearly type can still be invoiced here as well – nothing is invoiced twice.
 */
class MembershipInvoices implements Action
{
    public function __construct(private readonly MembershipFees $fees, private readonly Invoices $invoices) {}

    public function plan(Automation $automation, ?Event $event): array
    {
        $year = $this->year($automation);
        $items = [];
        foreach ($this->fees->pending($year) as $key => $group) {
            $items[] = ['key' => 'group:'.$key, 'label' => $group->map(fn (Membership $m) => $m->person?->fullName())->implode(', '), 'details' => (string) __('finance.membership_fee', ['year' => $year])];
        }

        return $items;
    }

    public function execute(Automation $automation, array $item, ?Event $event): string
    {
        $key = substr($item['key'], 6);
        // Only the group of this item is computed again (not every member for every item): "type:3|payer:12" (150B, one invoice
        // per membership type), or "payer:12" of a request made before package 17b – then every type of that paying person.
        $payer = preg_match('/(?:^|\|)payer:(\d+)$/', $key, $m) === 1 ? (int) $m[1] : null;
        $groups = $this->fees->pending($this->year($automation), $payer);
        $groups = str_starts_with($key, 'type:') ? $groups->only([$key]) : $groups->filter(fn ($g, string $k) => str_ends_with($k, '|'.$key));
        $numbers = [];
        foreach ($groups as $group) {
            $draft = $this->fees->draft($this->year($automation), $group);
            if ($draft === null) {
                continue;
            }
            $invoice = $this->invoices->issue($draft);
            if ((bool) $automation->setting('send', true)) {
                $this->invoices->send($invoice);
            }
            $numbers[] = $invoice->number;
        }

        return $numbers === [] ? 'skipped: already invoiced' : 'invoice '.implode(', ', $numbers);
    }

    private function year(Automation $automation): int
    {
        return (int) ($automation->setting('year') ?: LocalTime::now()->format('Y'));
    }
}

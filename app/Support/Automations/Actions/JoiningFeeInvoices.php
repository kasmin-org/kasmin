<?php

namespace App\Support\Automations\Actions;

use App\Models\Automation;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\Membership;
use App\Support\Automations\Action;
use App\Support\Finance\InvoiceMail;
use App\Support\Finance\Invoices;
use App\Support\Finance\MembershipFees;

/**
 * Package 17: the invoice of the joining fee at once when somebody joins – started by a new membership (trigger "New
 * membership": person page, REST/MCP, the confirmed application form). Only the first instalment; later instalments come
 * with the membership fees of the following years. Started by the button, it lists every membership whose first instalment is
 * not invoiced yet.
 */
class JoiningFeeInvoices implements Action
{
    public function __construct(private readonly MembershipFees $fees, private readonly Invoices $invoices) {}

    public function plan(Automation $automation, ?Event $event): array
    {
        return array_values($this->fees->joiningPending($automation->context['membership_id'] ?? null)->map(fn (Membership $m) => [
            'key' => 'membership:'.$m->id, 'label' => (string) $m->person?->fullName(),
            'details' => $m->type?->label().' · '.Invoice::money($m->joining_fee_cents).($m->joining_fee_installments > 1 ? ' / '.$m->joining_fee_installments : ''),
        ])->all());
    }

    public function execute(Automation $automation, array $item, ?Event $event): string
    {
        $membership = preg_match('/^membership:(\d+)$/', $item['key'], $m) === 1 ? Membership::query()->with('type', 'person')->find((int) $m[1]) : null;
        $draft = $membership !== null ? $this->fees->joiningDraft($membership) : null;
        if ($draft === null) {
            return 'skipped: already invoiced';
        }
        $invoice = $this->invoices->issue($draft);
        $sent = ! (bool) $automation->setting('send', true) || $this->invoices->send($invoice);

        return 'invoice '.$invoice->number.($sent ? '' : InvoiceMail::NOT_SENT);
    }
}

<?php

namespace App\Support\Automations\Actions;

use App\Models\Automation;
use App\Models\Event;
use App\Support\Automations\Action;
use App\Support\Automations\Families;
use App\Support\Automations\InstallmentPosition;
use App\Support\Finance\Billing;
use App\Support\Finance\Invoices;

/**
 * A02/A07: invoices for one instalment per paying person (R2), issued and sent with the PDF. The setting "installment" is the
 * position of the instalment in the payment plan of the event (pos:1, pos:2 … pos:last, see InstallmentPosition).
 */
class InvoiceRun implements Action
{
    public function __construct(private readonly Invoices $invoices) {}

    public function plan(Automation $automation, ?Event $event): array
    {
        $installment = InstallmentPosition::resolve($event, $automation->setting('installment'));
        if ($event === null || $installment === null) {
            return [];
        }
        $items = [];
        foreach ($this->invoices->pendingGroups($event, $installment) as $key => $group) {
            $first = $group->first();
            $payer = $first !== null ? Billing::payer($first) : null;
            $items[] = ['key' => 'group:'.$key, 'label' => ($payer?->fullName() ?? '–').' ('.Families::label(['children' => array_values($group->map(fn ($p) => $p->person)->filter()->all())]).')', 'details' => $installment->labelText()];
        }

        return $items;
    }

    public function execute(Automation $automation, array $item, ?Event $event): string
    {
        $installment = InstallmentPosition::resolve($event, $automation->setting('installment'));
        if ($event === null || $installment === null) {
            return 'skipped: no instalment';
        }
        $group = $this->invoices->pendingGroups($event, $installment)->get(substr($item['key'], 6));
        if ($group === null) {
            return 'skipped: already invoiced';
        }
        $draft = $this->invoices->draftFor($event, $installment, $group);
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

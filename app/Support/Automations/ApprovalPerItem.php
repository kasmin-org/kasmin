<?php

namespace App\Support\Automations;

use App\Models\Automation;

/**
 * Package 17b (148B): an action whose items decide themselves whether they wait for the approvers – in the mode "automatic" the
 * others run at once (e.g. the invoices of a membership type without the switch "Approve the invoices first").
 */
interface ApprovalPerItem
{
    /** @param  array{key: string, label: string, details?: string|null}  $item */
    public function needsApproval(Automation $automation, array $item): bool;
}

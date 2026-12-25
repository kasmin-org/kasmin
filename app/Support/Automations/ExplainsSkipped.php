<?php

namespace App\Support\Automations;

use App\Models\Automation;
use App\Models\Event;

/**
 * An action that leaves somebody out on purpose and says so: the dry run, the run and its approval list who is not part of
 * it and why (e.g. "paid until 2027": the fee was paid in the system used before), so the approvers see it. Read only, like
 * plan().
 */
interface ExplainsSkipped
{
    /** @return list<array{label: string, details: string}> */
    public function skipped(Automation $automation, ?Event $event): array;
}

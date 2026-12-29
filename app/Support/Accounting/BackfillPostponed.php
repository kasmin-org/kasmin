<?php

namespace App\Support\Accounting;

use RuntimeException;
use Throwable;

/**
 * A block of the backfill stops at a document or unit because the database is locked by another request
 * (BackfillWalk::unlessBusy()): no failure of the document, the next block takes it again.
 */
final class BackfillPostponed extends RuntimeException
{
    public function __construct(Throwable $lock)
    {
        parent::__construct('The database is busy; the next block goes on here.', 0, $lock);
    }
}

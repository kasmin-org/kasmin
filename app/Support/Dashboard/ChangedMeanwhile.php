<?php

namespace App\Support\Dashboard;

use RuntimeException;

/** Somebody else, or another window, changed the block since it was read: nothing is stored, and the newer content is here to show. */
final class ChangedMeanwhile extends RuntimeException
{
    public function __construct(public readonly Block $block)
    {
        parent::__construct('The block was changed meanwhile.');
    }
}

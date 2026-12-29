<?php

namespace App\Support\Finance;

use RuntimeException;

/** The invoice is no draft (any more), e.g. because somebody else has issued it at the same moment. */
final class NoDraft extends RuntimeException
{
    public function __construct()
    {
        parent::__construct((string) __('finance.no_draft'));
    }
}

<?php

namespace Tests\Support;

use App\Support\Accounting\Accounting;
use App\Support\Settings;

/** For tests of the accounting with all its parts: expense claims, fixed assets and deferrals are off in a new installation (N11). */
trait WholeAccounting
{
    protected function setUpWholeAccounting(): void
    {
        Settings::set(Accounting::EXPENSES, '1');
        Settings::set(Accounting::BALANCE_SHEET, '1');
    }
}

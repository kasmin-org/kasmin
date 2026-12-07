<?php

namespace App\Filament\Support;

use UnitEnum;

/**
 * A page or resource of one of the five areas (B11): it appears in the navigation on the left only while its area is
 * open, in the group and order that Areas gives it – except the pages of the area Accounting, whose menu is FinanceMenu.
 */
trait InArea
{
    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return Areas::group(static::class);
    }

    public static function getNavigationSort(): ?int
    {
        return Areas::sort(static::class);
    }

    /** Package 19b: the area Accounting has a menu of its own (FinanceMenu), its pages register no entries of their own. */
    public static function shouldRegisterNavigation(): bool
    {
        $area = Areas::of(static::class);

        return $area !== null && $area !== 'finance' && $area === Areas::current();
    }
}

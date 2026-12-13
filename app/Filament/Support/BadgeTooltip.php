<?php

namespace App\Filament\Support;

/**
 * G23 (GUI review 12/2026): a number at a menu entry says what it counts – "1 refund is waiting" as its tooltip (and for
 * screen readers), not only "1".
 */
final class BadgeTooltip
{
    /** The tooltip of a badge: the text of admin.badges.<key> for its number, or null without a number. */
    public static function for(string $key, ?string $badge): ?string
    {
        if ($badge === null || ! is_numeric($badge) || (int) $badge <= 0) {
            return null;
        }

        return trans_choice('admin.badges.'.$key, (int) $badge, ['count' => (int) $badge]);
    }
}

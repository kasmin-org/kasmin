<?php

namespace App\Filament\Support\Switches;

use Closure;
use Filament\Notifications\Notification;

/**
 * Package N5: the notifications of the admin interface at the top right (Filament's place) – "Saved" and other news for
 * about five seconds, errors until they are closed. Bound in place of Filament's notification, so that every
 * Notification::make() follows the rule; the region of the notifications has role="status" (announced by screen readers).
 */
class TimedNotification extends Notification
{
    /** How long a notification stays (milliseconds); errors stay until they are closed. */
    public const int DURATION = 5000;

    protected int|string|Closure $duration = self::DURATION;

    public function getDuration(): int|string
    {
        return $this->getStatus() === 'danger' ? 'persistent' : parent::getDuration();
    }
}

<?php

namespace App\Support\Calendar;

use App\Models\Event;

/**
 * One entry of a calendar feed: an event, with the text shown for it (V14).
 */
final class FeedEntry
{
    /**
     * @param  string  $uidSuffix  tells two entries of the same event apart (e.g. two children registered for it)
     */
    public function __construct(
        public readonly Event $event,
        public readonly string $summary,
        public readonly ?string $url = null,
        public readonly ?string $note = null,
        public readonly bool $tentative = false,
        public readonly string $uidSuffix = '',
    ) {}
}

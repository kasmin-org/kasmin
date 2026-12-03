<?php

namespace App\Support\Calendar;

use App\Models\Event;

/**
 * One entry of a calendar feed: an event, with the text shown for it (V14).
 */
final readonly class FeedEntry
{
    /**
     * @param  string  $uidSuffix  tells two entries of the same event apart (e.g. two children registered for it)
     */
    public function __construct(
        public Event $event,
        public string $summary,
        public ?string $url = null,
        public ?string $note = null,
        public bool $tentative = false,
        public string $uidSuffix = '',
    ) {}
}

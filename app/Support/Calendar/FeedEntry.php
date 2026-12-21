<?php

namespace App\Support\Calendar;

use App\Models\Event;

/**
 * One entry of a calendar feed: an event, with the text shown for it.
 */
final readonly class FeedEntry
{
    public function __construct(
        public Event $event,
        public string $summary,
        public ?string $url = null,
    ) {}
}

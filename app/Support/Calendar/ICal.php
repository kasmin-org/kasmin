<?php

namespace App\Support\Calendar;

use App\Support\Events\Organisers;
use App\Support\LocalTime;
use App\Support\Mail\Placeholders;
use Carbon\CarbonInterface;

/**
 * Writes events as an iCalendar feed (RFC 5545) for calendar programs to subscribe to (V14). Times are written in UTC, so
 * every program shows them right in its own time zone; X-WR-TIMEZONE names the time zone of the settings for programs that
 * show the feed in it. Each event has a stable UID (its id), so a moved or cancelled date updates the entry in the
 * calendar instead of adding a new one; a cancelled event is STATUS:CANCELLED.
 */
final class ICal
{
    /**
     * @param  iterable<FeedEntry>  $entries
     */
    public function render(string $name, iterable $entries): string
    {
        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Kasmin//Kasmin '.self::version().'//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'X-WR-CALNAME:'.self::text($name), 'X-WR-TIMEZONE:'.LocalTime::timezone(),
            // How often a program should look for changes.
            'REFRESH-INTERVAL;VALUE=DURATION:PT6H', 'X-PUBLISHED-TTL:PT6H',
        ];
        $host = (string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'kasmin');
        foreach ($entries as $entry) {
            $lines = [...$lines, ...$this->event($entry, $host)];
        }
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    /** @return list<string> */
    private function event(FeedEntry $entry, string $host): array
    {
        $event = $entry->event;
        $description = array_filter([
            $entry->note,
            ($organiser = Organisers::name($event)) !== null ? __('calendar.organiser.label').': '.$organiser : null,
            $event->status === 'cancelled' ? (string) __('events.event_status.cancelled') : null,
            (string) $event->getAttribute('description'),
            $entry->url,
        ], fn (?string $part) => $part !== null && trim($part) !== '');
        $lines = [
            'BEGIN:VEVENT',
            'UID:'.$event->public_id.($entry->uidSuffix !== '' ? '-'.$entry->uidSuffix : '').'@'.$host,
            'DTSTAMP:'.self::utc($event->updated_at ?? now()),
            'DTSTART:'.self::utc($event->starts_at),
            'DTEND:'.self::utc($event->ends_at->gt($event->starts_at) ? $event->ends_at : $event->starts_at->copy()->addHour()),
            'SUMMARY:'.self::text($entry->summary),
            'STATUS:'.($event->status === 'cancelled' ? 'CANCELLED' : ($entry->tentative ? 'TENTATIVE' : 'CONFIRMED')),
        ];
        $place = implode(', ', array_filter([(string) $event->getAttribute('location'), (string) $event->getAttribute('address')], fn (string $p) => trim($p) !== ''));
        if ($place !== '') {
            $lines[] = 'LOCATION:'.self::text($place);
        }
        if ($description !== []) {
            $lines[] = 'DESCRIPTION:'.self::text(implode("\n\n", $description));
        }
        if ($entry->url !== null) {
            $lines[] = 'URL:'.$entry->url;
        }
        if ($event->updated_at !== null) {
            $lines[] = 'LAST-MODIFIED:'.self::utc($event->updated_at);
        }
        $lines[] = 'END:VEVENT';

        return $lines;
    }

    private static function utc(CarbonInterface $time): string
    {
        return $time->copy()->utc()->format('Ymd\THis\Z');
    }

    /**
     * Text values: backslash, semicolon, comma and line breaks are escaped (RFC 5545, 3.3.11); other control characters,
     * which the standard does not allow in text and some programs stop reading at, are left out (tabs stay).
     */
    public static function text(string $value): string
    {
        $value = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', str_replace(["\r\n", "\r"], "\n", $value));

        return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\\;', '\\,', '\\n'], $value);
    }

    /** Lines longer than 75 octets are folded: CRLF and a space, never inside a UTF-8 character (RFC 5545, 3.1). */
    public static function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }
        $parts = [];
        $current = '';
        foreach (mb_str_split($line) as $char) {
            if (strlen($current) + strlen($char) > ($parts === [] ? 75 : 74)) {
                $parts[] = $current;
                $current = '';
            }
            $current .= $char;
        }
        $parts[] = $current;

        return implode("\r\n ", $parts);
    }

    private static function version(): string
    {
        $file = base_path('VERSION');

        return is_file($file) ? trim((string) file_get_contents($file)) : 'dev';
    }

    /** The name of a feed: the organisation and what it shows. */
    public static function name(string $what): string
    {
        $organisation = Placeholders::organisationName();

        return trim($organisation) !== '' ? $organisation.' – '.$what : $what;
    }
}

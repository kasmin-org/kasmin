<?php

namespace Tests\Unit;

use App\Support\Input\DateText;
use Tests\TestCase;

/** N11 (33): the server reads dates as the date field in the browser does (tests/js/date-text.test.mjs, the same cases). */
class DateTextTest extends TestCase
{
    /** @return array{today: string, dates: list<array{string, string|null}>, past: list<array{string, string|null}>, times: list<array{string, string|null}>} */
    private static function cases(): array
    {
        /** @var array{today: string, dates: list<array{string, string|null}>, past: list<array{string, string|null}>, times: list<array{string, string|null}>} */
        return json_decode((string) file_get_contents(__DIR__.'/../Fixtures/date-texts.json'), true, 8, JSON_THROW_ON_ERROR);
    }

    public function test_dates_as_people_type_them(): void
    {
        $cases = self::cases();
        foreach ($cases['dates'] as [$text, $date]) {
            $this->assertSame($date, DateText::parse($text, today: $cases['today']), $text);
        }
        foreach ($cases['past'] as [$text, $date]) {
            $this->assertSame($date, DateText::parse($text, past: true, today: $cases['today']), $text);
        }
        $this->assertNull(DateText::parse(null));
    }

    public function test_times(): void
    {
        foreach (self::cases()['times'] as [$text, $time]) {
            $this->assertSame($time, DateText::time($text), $text);
        }
    }

    public function test_a_date_is_shown_in_the_format_of_the_language(): void
    {
        app()->setLocale('de');
        $this->assertSame('18.12.2026', DateText::show('2026-12-18'));
        app()->setLocale('en');
        $this->assertSame('18/12/2026', DateText::show('2026-12-18'));
        $this->assertSame('31.02.2026', DateText::show('31.02.2026'), 'what is no date comes back as it was typed');
        $this->assertSame('', DateText::show(null));
    }
}

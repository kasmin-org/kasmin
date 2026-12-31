<?php

namespace Tests\Unit\Auth;

use App\Support\Auth\Base32H;
use PHPUnit\Framework\TestCase;

class Base32HTest extends TestCase
{
    public function test_random_codes_use_only_the_32_digits(): void
    {
        for ($i = 0; $i < 200; $i++) {
            $code = Base32H::random(6);
            $this->assertMatchesRegularExpression('/^[0-9A-HJ-NP-RTV-Z]{6}$/', $code);
        }
        $this->assertSame(32, strlen(Base32H::DIGITS));
        $this->assertSame(32, count(array_unique(str_split(Base32H::DIGITS))));
    }

    public function test_reading_is_lenient(): void
    {
        $this->assertSame('K7M2QX', Base32H::normalize('k7m-2qx'));
        $this->assertSame('K7M2QX', Base32H::normalize(' K7M 2QX '));
        $this->assertSame('015V00', Base32H::normalize('OIsu-o0'));
        $this->assertSame('', Base32H::normalize('ä€!'));
        $this->assertSame('482913', Base32H::normalize('482913'));
    }

    public function test_codes_are_shown_in_groups_of_three(): void
    {
        $this->assertSame('K7M-2QX', Base32H::format('k7m2qx'));
    }

    /** The field in the browser reads the same (tests/js/code-text.test.mjs). */
    public function test_a_code_is_found_in_what_was_typed_or_pasted_and_nothing_is_cut_off(): void
    {
        /** @var array{codes: list<array{string, string}>, none: list<string>} $cases */
        $cases = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/typed-codes.json'), true, 8, JSON_THROW_ON_ERROR);
        foreach ($cases['codes'] as [$text, $code]) {
            $this->assertSame($code, Base32H::code($text), $text);
        }
        foreach ($cases['none'] as $text) {
            $this->assertNull(Base32H::code($text), $text);
        }
        $this->assertNull(Base32H::code(str_repeat('x ', 2000).'K7M-2QX'));
        $this->assertSame('K7M2QX', Base32H::code("\xff\xfe K7M-2QX and more"), 'broken characters are no error');
        for ($i = 0; $i < 200; $i++) {
            $code = Base32H::random();
            $this->assertSame($code, Base32H::code(Base32H::format($code).' ist Ihr Code für die Installation von Kasmin'));
        }
    }
}

<?php

namespace Tests\Unit;

use App\Support\Api\Amount;
use App\Support\Finance\BicCode;
use App\Support\Finance\IbanNumber;
use App\Support\Input\EmailWithDomain;
use App\Support\Input\PhoneNumber;
use App\Support\Input\WebAddress;
use Tests\TestCase;

/** The server takes and refuses the same texts as the browser when a field is left (resources/js/field-rules.js, tests/js/field-rules.test.mjs). */
class FieldChecksFixtureTest extends TestCase
{
    public function test_the_server_checks_the_same_as_the_browser(): void
    {
        $rules = ['email' => ['email', new EmailWithDomain], 'phone' => [new PhoneNumber], 'iban' => [new IbanNumber], 'bic' => [new BicCode], 'url' => [new WebAddress], 'amount' => ['numeric', Amount::rule()]];
        /** @var array<string, array{right: list<string>, wrong: list<string>}> $fixtures */
        $fixtures = json_decode((string) file_get_contents(base_path('tests/Fixtures/field-checks.json')), true, 8, JSON_THROW_ON_ERROR);
        $this->assertSame(array_keys($rules), array_keys($fixtures));
        foreach ($fixtures as $kind => $values) {
            foreach ($values['right'] as $value) {
                $this->assertTrue(validator(['x' => $value], ['x' => $rules[$kind]])->passes(), "{$kind}: {$value}");
            }
            foreach ($values['wrong'] as $value) {
                $this->assertFalse(validator(['x' => $value], ['x' => $rules[$kind]])->passes(), "{$kind}: {$value}");
            }
        }
    }

    /** One rule for every telephone number: digits, spaces, a + only at the beginning, and / ( ) - . – never letters. */
    public function test_what_is_stored_is_never_complained_about(): void
    {
        foreach ([new PhoneNumber('0664 (abends)'), new PhoneNumber(['144', '0664 (abends)'])] as $rule) {
            $this->assertTrue(validator(['x' => ' 0664 (abends) '], ['x' => $rule])->passes());
            $this->assertFalse(validator(['x' => '0664 (morgens)'], ['x' => $rule])->passes());
        }
        $this->assertTrue(PhoneNumber::valid(null) && PhoneNumber::valid('') && PhoneNumber::valid(6641234567) && PhoneNumber::valid(' 0664 1 '));
        $this->assertFalse(PhoneNumber::valid(['1']) || PhoneNumber::valid(str_repeat('1', 41)));
        $this->assertTrue(validator(['x' => 'Board@Intranet'], ['x' => new EmailWithDomain('board@intranet')])->passes());
        $this->assertTrue(validator(['x' => 'AT00 1'], ['x' => new IbanNumber('AT001')])->passes() && validator(['x' => 'giba'], ['x' => new BicCode('GIBA')])->passes());
    }

    public function test_days_and_numbers_in_messages_are_written_as_on_the_page(): void
    {
        app()->setLocale('de');
        $first = fn (array $data, array $rules): string => validator($data, $rules, [], ['x' => 'Ende', 'start' => 'Beginn'])->errors()->first('x');
        $this->assertSame('Das Feld Ende muss ein Datum am oder vor 31.12.2026 sein.', $first(['x' => '2027-01-01'], ['x' => 'before_or_equal:2026-12-31 23:59:59']));
        $this->assertSame('Das Feld Ende muss ein Datum nach 31.12.2026 14:30 sein.', $first(['x' => '2026-01-01'], ['x' => 'after:2026-12-31 14:30']));
        $this->assertSame('Das Feld Ende muss ein Datum nach Beginn sein.', $first(['x' => '2026-01-01', 'start' => '2026-01-02'], ['x' => 'after:start']));
        $this->assertSame('Das Feld Ende muss mindestens 0,01 sein.', $first(['x' => 0], ['x' => 'numeric|min:0.01']));
        app()->setLocale('en');
        $this->assertStringContainsString('31/12/2026', $first(['x' => '2027-01-01'], ['x' => 'before_or_equal:2026-12-31']));
        $this->assertStringContainsString('at least 0.01', $first(['x' => 0], ['x' => 'numeric|min:0.01']));
    }
}

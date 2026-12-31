<?php

namespace App\Support\Input;

use Illuminate\Contracts\Validation\Validator as Checking;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * Days and numbers in Laravel's messages as the pages write them: "am oder vor 31.12.2026" and "mindestens 0,01", not "2026-12-31 23:59:59" and
 * "0.01". REST and MCP keep the form their clients send.
 */
final class RuleTexts
{
    public static function configure(): void
    {
        foreach (['after', 'after_or_equal', 'before', 'before_or_equal'] as $rule) {
            Validator::replacer($rule, fn (string $message, string $attribute, string $rule, array $parameters, Checking $validator): string => str_replace(':date', self::day(is_scalar($parameters[0] ?? null) ? (string) $parameters[0] : '', $validator), $message));
        }
        foreach (['min', 'max'] as $rule) {
            Validator::replacer($rule, fn (string $message, string $attribute, string $rule, array $parameters): string => str_replace(':'.strtolower($rule), self::number(is_scalar($parameters[0] ?? null) ? (string) $parameters[0] : ''), $message));
        }
    }

    private static function forPrograms(): bool
    {
        return request()->is('api/*', 'mcp');
    }

    private static function number(string $number): string
    {
        return app()->getLocale() === 'de' && ! self::forPrograms() ? str_replace('.', ',', $number) : $number;
    }

    private static function day(string $day, Checking $validator): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $day) !== 1) {
            // The name of another field, or "today".
            $name = strtotime($day) === false && method_exists($validator, 'getDisplayableAttribute') ? $validator->getDisplayableAttribute($day) : $day;

            return is_string($name) ? $name : $day;
        }
        if (self::forPrograms()) {
            return $day;
        }
        try {
            $time = Carbon::parse($day);
        } catch (Throwable) {
            return $day;
        }

        return trim(DateText::show($time->format('Y-m-d')).' '.(in_array($time->format('H:i'), ['00:00', '23:59'], true) ? '' : $time->format('H:i')));
    }
}

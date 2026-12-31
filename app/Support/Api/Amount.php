<?php

namespace App\Support\Api;

use App\Support\Input\BrowserCheck;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Amounts of money in the REST API and MCP: in euros with at most two decimal places. An amount like 12.345 is
 * refused with 422 instead of being rounded to whole cents silently – the one central rule for every field that takes
 * money (prices, fees, discounts, invoice lines, payments, bookings, budgets, claims, assets …). Kasmin keeps
 * money in cents; cents() turns a checked amount into them.
 */
final class Amount implements BrowserCheck, ValidationRule
{
    /**
     * An amount as sent: whole euros or euros with one or two decimal places, optionally negative; zeros at the end of the
     * decimal places change nothing ("120.500" is 120.50, as the JSON number 120.500 is).
     */
    private const string PATTERN = '/^-?\d+(\.\d{1,2}0*)?$/';

    /** The rule for a field of money, after 'numeric', 'min' and 'max'. */
    public static function rule(): self
    {
        return new self;
    }

    /** Whether the value has at most two decimal places; a JSON number is read as it was sent (12.30 → 12.3). */
    public static function valid(mixed $value): bool
    {
        if (is_int($value)) {
            return true;
        }
        if (is_float($value)) {
            $value = is_finite($value) ? (string) json_encode($value) : '';
        }

        return is_string($value) && preg_match(self::PATTERN, trim($value)) === 1;
    }

    /** A checked amount in cents (12.3 → 1230). */
    public static function cents(mixed $value): int
    {
        return (int) round(((float) $value) * 100);
    }

    public function browserCheck(): array
    {
        return ['amount', null, (string) __('api.amount_decimals', ['value' => ':value'])];
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value !== null && is_scalar($value) && is_numeric($value) && ! self::valid($value)) {
            $fail((string) __('api.amount_decimals', ['value' => (string) (is_float($value) ? json_encode($value) : $value)]));
        }
    }
}

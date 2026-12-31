<?php

namespace App\Support\Input;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;

/**
 * The second value of a pair ("from – to"), two numbers or two days, is not smaller than the first one; where one of them is empty there is nothing to
 * compare. A pair that is stored the wrong way round is only complained about when somebody changes one of the two.
 */
final class NotBelow implements BrowserCheck, DataAwareRule, KeepsStored, ValidationRule
{
    /** @var array<mixed> */
    private array $data = [];

    /**
     * @param  string  $first  the path of the first value in the data that is checked
     * @param  string  $firstName  its name on the page
     * @param  string|null  $message  in place of "must not be smaller than …"
     * @param  array{0: mixed, 1: mixed}|null  $stored  the first and the second value as they are stored
     */
    public function __construct(private readonly string $first, private readonly string $firstName, private readonly ?string $message = null, private readonly ?array $stored = null) {}

    /** @param  array<mixed>  $data */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $first = Arr::get($this->data, $this->first);
        if (self::wrong($first, $value) && ! ($this->stored !== null && self::same($first, $this->stored[0]) && self::same($value, $this->stored[1]))) {
            $fail($this->text());
        }
    }

    public function browserCheck(): array
    {
        return ['not_below', '@'.$this->first, $this->text()];
    }

    public function kept(): array
    {
        return $this->stored !== null && self::wrong(...$this->stored) ? $this->stored : [];
    }

    private static function wrong(mixed $first, mixed $second): bool
    {
        return match (true) {
            is_numeric($first) && is_numeric($second) => (float) $second < (float) $first,
            self::isDay($first) && self::isDay($second) => $second < $first,
            default => false,
        };
    }

    private static function same(mixed $one, mixed $other): bool
    {
        return is_numeric($one) && is_numeric($other) ? (float) $one === (float) $other : $one === $other;
    }

    /** @phpstan-assert-if-true string $value */
    private static function isDay(mixed $value): bool
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) === 1;
    }

    private function text(): string
    {
        return $this->message ?? (string) __('check.not_below', ['first' => $this->firstName]);
    }
}

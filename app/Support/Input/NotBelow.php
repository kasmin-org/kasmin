<?php

namespace App\Support\Input;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;

/** The second number of a pair ("from – to") is not smaller than the first one; where one of them is empty there is nothing to compare. */
final class NotBelow implements BrowserCheck, DataAwareRule, ValidationRule
{
    /** @var array<mixed> */
    private array $data = [];

    /**
     * @param  string  $first  the path of the first number in the data that is checked
     * @param  string  $firstName  its name on the page
     * @param  string|null  $message  in place of "must not be smaller than …"
     */
    public function __construct(private readonly string $first, private readonly string $firstName, private readonly ?string $message = null) {}

    /** @param  array<mixed>  $data */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $first = Arr::get($this->data, $this->first);
        if (is_numeric($value) && is_numeric($first) && (float) $value < (float) $first) {
            $fail($this->text());
        }
    }

    public function browserCheck(): array
    {
        return ['not_below', '@'.$this->first, $this->text()];
    }

    private function text(): string
    {
        return $this->message ?? (string) __('check.not_below', ['first' => $this->firstName]);
    }
}

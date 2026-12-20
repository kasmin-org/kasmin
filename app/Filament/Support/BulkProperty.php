<?php

namespace App\Filament\Support;

use Closure;
use Filament\Schemas\Components\Component;
use Illuminate\Database\Eloquent\Model;

/**
 * One property that "Change several" (BulkEdit) can set for all selected rows: its fields, who may change it, why a row
 * cannot get it and how it is applied – always through the service that changes it one by one, with its rules. A new
 * property of a list is one entry of about ten lines.
 */
final class BulkProperty
{
    /** @var Closure(Closure): list<Component> */
    private Closure $fields;

    /** @var Closure(): bool */
    private Closure $allowed;

    /** @var Closure(Model, array<string, mixed>): ?string */
    private Closure $why;

    /** @var Closure(Model, array<string, mixed>): void */
    private Closure $apply;

    private ?string $hint = null;

    private function __construct(public readonly string $key, public readonly string $label)
    {
        $this->fields = fn (Closure $on): array => [];
        $this->allowed = fn (): bool => true;
        $this->why = fn (Model $record, array $data): ?string => null;
        $this->apply = function (Model $record, array $data): void {};
    }

    public static function make(string $key, string $label): self
    {
        return new self($key, $label);
    }

    /**
     * The fields of the property; they are shown while its tick is set. $on tells a closure of a field whether it is ticked
     * (for required()).
     *
     * @param  Closure(Closure): list<Component>  $fields
     */
    public function fields(Closure $fields): self
    {
        return $this->with('fields', $fields);
    }

    /** @param  Closure(): bool  $allowed  who may change it; the others do not see it */
    public function allowed(Closure $allowed): self
    {
        return $this->with('allowed', $allowed);
    }

    /** @param  Closure(Model, array<string, mixed>): ?string  $why  why a row cannot get it (null: it can), in plain words */
    public function why(Closure $why): self
    {
        return $this->with('why', $why);
    }

    /** @param  Closure(Model, array<string, mixed>): void  $apply  sets it for one row, through the service of the row */
    public function apply(Closure $apply): self
    {
        return $this->with('apply', $apply);
    }

    /** A sentence shown below the tick, e.g. that automations start. */
    public function hint(string $hint): self
    {
        return $this->with('hint', $hint);
    }

    private function with(string $property, mixed $value): self
    {
        $copy = clone $this;
        $copy->{$property} = $value;

        return $copy;
    }

    /** @return list<Component> */
    public function components(Closure $on): array
    {
        return ($this->fields)($on);
    }

    public function isAllowed(): bool
    {
        return ($this->allowed)();
    }

    /** @param  array<string, mixed>  $data */
    public function whyNot(Model $record, array $data): ?string
    {
        return ($this->why)($record, $data);
    }

    /** @param  array<string, mixed>  $data */
    public function applyTo(Model $record, array $data): void
    {
        ($this->apply)($record, $data);
    }

    public function getHint(): ?string
    {
        return $this->hint;
    }
}

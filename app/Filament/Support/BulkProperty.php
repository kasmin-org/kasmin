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
    private Closure $fields;

    private Closure $allowed;

    private Closure $why;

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
     * The fields of the property, as fn (Closure $on): list<Component>; they are shown while its tick is set. $on tells a
     * closure of a field whether it is ticked (for required()).
     */
    public function fields(Closure $fields): self
    {
        $copy = clone $this;
        $copy->fields = $fields;

        return $copy;
    }

    /** Who may change it, as fn (): bool; the others do not see it. */
    public function allowed(Closure $allowed): self
    {
        $copy = clone $this;
        $copy->allowed = $allowed;

        return $copy;
    }

    /** Why a row cannot get it, as fn (Model $record, array $data): ?string – null: it can; in plain words. */
    public function why(Closure $why): self
    {
        $copy = clone $this;
        $copy->why = $why;

        return $copy;
    }

    /** Sets it for one row, as fn (Model $record, array $data), through the service of the row. */
    public function apply(Closure $apply): self
    {
        $copy = clone $this;
        $copy->apply = $apply;

        return $copy;
    }

    /** A sentence shown below the tick, e.g. that automations start. */
    public function hint(string $hint): self
    {
        $copy = clone $this;
        $copy->hint = $hint;

        return $copy;
    }

    /** @return list<Component> */
    public function components(Closure $on): array
    {
        $fields = ($this->fields)($on);

        return is_array($fields) ? array_values(array_filter($fields, fn (mixed $c) => $c instanceof Component)) : [];
    }

    public function isAllowed(): bool
    {
        return ($this->allowed)() === true;
    }

    /** @param  array<string, mixed>  $data */
    public function whyNot(Model $record, array $data): ?string
    {
        $why = ($this->why)($record, $data);

        return is_string($why) ? $why : null;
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

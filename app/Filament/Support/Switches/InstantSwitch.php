<?php

namespace App\Filament\Support\Switches;

use Closure;
use Filament\Schemas\Components\Component;

/**
 * Package N5: a switch of a settings page that takes effect at once. It saves when it is flipped, shows "Saved" with
 * "Undo" and goes through the same service (checks, audit log) as the REST API. Three kinds:
 *
 * - plain: flipped = saved;
 * - with consequences: a dialog names them first ({@see confirm()}), "Cancel" lets the switch spring back;
 * - with values ({@see values()}): switching on opens a dialog with the values, filled in with a proposal, and saves switch
 *   and values together; while on, the summary ("after 7 years") and "change" stand next to it; switching off asks briefly.
 */
final class InstantSwitch
{
    /** @var (Closure(bool): mixed)|null */
    private ?Closure $confirm = null;

    /** @var (Closure(): bool)|null */
    private ?Closure $allowed = null;

    /** @var (Closure(): array<mixed>)|null */
    private ?Closure $fields = null;

    /** @var (Closure(): array<string, mixed>)|null */
    private ?Closure $fill = null;

    /** @var (Closure(): mixed)|null */
    private ?Closure $summary = null;

    /** @var (Closure(): ?string)|null a dialog of its own (action name) that switches it on, e.g. the set-up of cost centres */
    private ?Closure $onAction = null;

    private bool $reloads = false;

    private ?string $offQuestion = null;

    /**
     * @param  Closure(): bool  $current  whether it is on now (stored)
     * @param  Closure(bool, array<string, mixed>): void  $apply  switches it (and saves its values); throws with the reason when refused
     */
    private function __construct(public readonly string $key, private readonly Closure $current, private readonly Closure $apply) {}

    /**
     * @param  Closure(): bool  $current
     * @param  Closure(bool, array<string, mixed>): void  $apply
     */
    public static function make(string $key, Closure $current, Closure $apply): self
    {
        return new self($key, $current, $apply);
    }

    /**
     * A dialog before the switch takes effect, with the consequences: the closure returns the text for on or off, or null
     * (no dialog in that direction).
     *
     * @param  Closure(bool): mixed  $text  a string, or null
     */
    public function confirm(Closure $text): self
    {
        $this->confirm = $text;

        return $this;
    }

    /**
     * A switch with values: the fields of its dialog, their proposal (or the stored values) and the short summary while it
     * is on. $offQuestion is the short question before switching off.
     *
     * @param  Closure(): array<mixed>  $fields
     * @param  Closure(): array<string, mixed>  $fill
     * @param  Closure(): mixed  $summary  a string, or null
     */
    public function values(Closure $fields, Closure $fill, Closure $summary, string $offQuestion): self
    {
        $this->fields = $fields;
        $this->fill = $fill;
        $this->summary = $summary;
        $this->offQuestion = $offQuestion;

        return $this;
    }

    /**
     * Switching on opens another dialog of the page (e.g. the set-up of cost centres); the closure names the action or
     * returns null when it is not needed now.
     *
     * @param  Closure(): ?string  $action
     */
    public function onAction(Closure $action): self
    {
        $this->onAction = $action;

        return $this;
    }

    /** @param  Closure(): bool  $allowed  whether the person may flip it (the page may be open to more people) */
    public function allowed(Closure $allowed): self
    {
        $this->allowed = $allowed;

        return $this;
    }

    /** Pages or menu items appear or disappear with it: the page is loaded again, so that the menu is right at once. */
    public function reloads(bool $reloads = true): self
    {
        $this->reloads = $reloads;

        return $this;
    }

    public function isOn(): bool
    {
        return ($this->current)();
    }

    public function mayChange(): bool
    {
        return $this->allowed === null || ($this->allowed)();
    }

    /** @param  array<string, mixed>  $values */
    public function apply(bool $on, array $values = []): void
    {
        ($this->apply)($on, $values);
    }

    /** The text of the dialog before switching on or off, or null. */
    public function confirmation(bool $on): ?string
    {
        if ($this->hasValues() && ! $on) {
            return $this->offQuestion;
        }

        $text = $this->confirm === null ? null : ($this->confirm)($on);

        return is_string($text) ? $text : null;
    }

    public function hasValues(): bool
    {
        return $this->fields !== null;
    }

    /** @return list<Component> */
    public function fields(): array
    {
        $fields = $this->fields === null ? [] : ($this->fields)();

        return array_values(array_filter($fields, fn (mixed $f) => $f instanceof Component));
    }

    /** @return array<string, mixed> */
    public function fill(): array
    {
        return $this->fill === null ? [] : ($this->fill)();
    }

    public function summary(): ?string
    {
        $summary = $this->summary === null ? null : ($this->summary)();

        return is_string($summary) ? $summary : null;
    }

    public function onActionName(): ?string
    {
        return $this->onAction === null ? null : ($this->onAction)();
    }

    public function reloadsPage(): bool
    {
        return $this->reloads;
    }
}

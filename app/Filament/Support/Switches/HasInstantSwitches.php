<?php

namespace App\Filament\Support\Switches;

use App\Support\Accounting\AccountingException;
use Filament\Actions\Action;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use RuntimeException;

/**
 * Switches that take effect at once on a page with a form in $data (settings pages, the mail page). A switch
 * is a Toggle given to {@see instantToggle()}; what it does is an {@see InstantSwitch} of {@see instantSwitches()}.
 *
 * Flipped, it is saved at once ("Saved" with "Undo" at the top right), after a dialog for consequences or values; refused
 * (a rule of the service), it springs back and the reason stays until it is closed. The rest of the form keeps its own
 * "Save"; the warning about unsaved changes counts a saved switch as saved ($savedData), and what is typed in other fields stays.
 */
trait HasInstantSwitches
{
    /** @var array<string, mixed> the form as it was saved last – compared with the browser for the warning about unsaved changes */
    #[Locked]
    public array $savedData = [];

    /** @var list<string> the fields that are switches – the floating "Save" leaves them out (they take effect at once) */
    #[Locked]
    public array $instantSwitchKeys = [];

    /** @return array<string, InstantSwitch> */
    protected function instantSwitches(): array
    {
        return [];
    }

    /** Whether a switch has changed the menu while other fields held unsaved changes: the page is loaded again once they are saved. */
    #[Locked]
    public bool $menuOutdated = false;

    /** @var array<string, bool> the switches that change the menu, as they were when the page was loaded with it */
    #[Locked]
    public array $menuShows = [];

    public function mountHasInstantSwitches(): void
    {
        $this->menuShows = $this->menuSwitches();
    }

    /** @return array<string, bool> */
    private function menuSwitches(): array
    {
        return array_map(fn (InstantSwitch $switch): bool => $switch->isOn(), array_filter($this->instantSwitches(), fn (InstantSwitch $switch): bool => $switch->reloadsPage()));
    }

    /** Whether the person may use the page now (asked again for every switch). */
    abstract protected function maySwitch(): bool;

    protected function instantSwitch(string $key): ?InstantSwitch
    {
        return $this->instantSwitches()[$key] ?? null;
    }

    /** Makes a toggle of the form a switch that takes effect at once (not saved with the form). */
    protected function instantToggle(Toggle $toggle): Toggle
    {
        $key = $toggle->getName();

        return $toggle->live()->dehydrated(false)
            ->afterStateUpdated(fn (mixed $state) => $this->switchChanged($key, (bool) $state))
            ->disabled(fn () => ! ($this->instantSwitch($key)?->mayChange() ?? false))
            ->hint(fn () => ($switch = $this->instantSwitch($key)) !== null && $switch->hasValues() && $switch->isOn() ? $switch->summary() : null)
            ->hintAction(Action::make('change_'.$key)->label(__('switches.change'))->link()
                ->visible(fn () => ($switch = $this->instantSwitch($key)) !== null && $switch->hasValues() && $switch->isOn() && $switch->mayChange())
                ->action(fn () => $this->replaceMountedAction('switchValues', ['key' => $key])));
    }

    /**
     * The toggle was flipped: a dialog first, or saved at once. While a dialog asks, the switch shows what is stored –
     * it moves only once the dialog is confirmed, and the floating "Save" does not appear for it.
     */
    protected function switchChanged(string $key, bool $on): void
    {
        $switch = $this->instantSwitch($key);
        if ($switch === null || ! $this->maySwitch() || ! $switch->mayChange()) {
            $this->resyncSwitches();

            return;
        }
        if ($switch->isOn() === $on) {
            return;
        }
        if (($on && $switch->hasValues()) || $switch->confirmation($on) !== null) {
            $this->resyncSwitches();
        }
        if ($on && $switch->hasValues()) {
            $this->mountAction('switchValues', ['key' => $key]);
        } elseif ($switch->confirmation($on) !== null) {
            $this->mountAction('confirmSwitch', ['key' => $key, 'on' => $on]);
        } else {
            $this->applySwitch($key, $on);
        }
    }

    /** Whether the switch is being set back by "Undo" (a service can word its refusal for it). */
    protected bool $undoingSwitch = false;

    /**
     * Switches through its service; refused, the toggle springs back and the reason is shown until it is closed.
     *
     * @param  array<string, mixed>  $values
     */
    protected function applySwitch(string $key, bool $on, array $values = [], bool $undo = false): bool
    {
        $switch = $this->instantSwitch($key);
        abort_unless($switch !== null && $this->maySwitch() && $switch->mayChange(), 403);
        $before = ['on' => $switch->isOn(), 'values' => $switch->hasValues() ? $switch->fill() : []];
        $this->undoingSwitch = $undo;
        try {
            $switch->apply($on, $values);
        } catch (AccountingException|RuntimeException $e) {
            return $this->switchRefused($e->getMessage());
        } catch (ValidationException $e) {
            $first = collect($e->errors())->flatten()->first();

            return $this->switchRefused(is_string($first) ? $first : $e->getMessage());
        } finally {
            $this->undoingSwitch = false;
        }
        $this->resyncSwitches();
        $keys = [$key];
        $data = $this->data ?? [];
        foreach ($switch->hasValues() ? $switch->fill() : [] as $field => $value) {
            if (array_key_exists($field, $data)) {
                $data[$field] = $value;
                $keys[] = $field;
            }
        }
        $this->data = $data;
        $this->markSaved($keys);
        $this->switched($key, $switch->isOn());
        // Loading the page again would lose what is typed in other fields: then the menu follows after they are saved.
        $reload = $switch->reloadsPage() && ! $this->hasUnsavedFields();
        $this->menuOutdated = ! $reload && $this->menuSwitches() !== $this->menuShows; // flipped back ("Undo"), the menu is right again
        $later = $this->menuOutdated && $switch->reloadsPage() ? (string) __('switches.menu_later') : null;
        $title = $undo ? __('switches.undone') : ($switch->isOn() ? __('switches.saved_on') : __('switches.saved_off'));
        if ($undo) {
            Notification::make()->title($title)->body($later)->success()->send();
        } else {
            Undo::saved($title, Undo::remember(static::class, ['key' => $key] + $before), $later);
        }
        if ($reload) {
            $this->redirect($this->switchReloadUrl());
        }

        return true;
    }

    /** After a switch was flipped and before the page is shown again (a page forgets here what was typed into the settings of a switch that is off). */
    protected function switched(string $key, bool $on): void {}

    /** Whether a field holds something that is not saved – the same check as in the browser (floating "Save"). */
    protected function hasUnsavedFields(): bool
    {
        return self::hashOf($this->data ?? []) !== self::hashOf($this->savedData);
    }

    /** Loads the page again for the menu, once nothing unsaved is left (after "Save"). */
    protected function refreshOutdatedMenu(): void
    {
        if ($this->menuOutdated && ! $this->hasUnsavedFields()) {
            $this->menuOutdated = false;
            $this->redirect($this->switchReloadUrl());
        }
    }

    /** The address the page is loaded again from after a switch that changes the menu. */
    protected function switchReloadUrl(): string
    {
        return url()->previous();
    }

    private function switchRefused(string $reason): bool
    {
        $this->resyncSwitches();
        Notification::make()->title(__('switches.refused'))->body($reason)->danger()->send();

        return false;
    }

    /** "Undo" of the notification: switches back through the same checks (the token names what, kept on the server). */
    #[On('kasmin-undo')]
    public function undoSwitch(string $token): void
    {
        $entry = Undo::take(static::class, $token);
        if ($entry === null || ! is_string($entry['key'] ?? null)) {
            return;
        }
        $values = is_array($entry['values'] ?? null) ? $entry['values'] : [];
        $this->applySwitch($entry['key'], ($entry['on'] ?? false) === true, array_filter($values, is_string(...), ARRAY_FILTER_USE_KEY), undo: true);
    }

    /** The dialog that names the consequences before a switch takes effect. */
    public function confirmSwitchAction(): Action
    {
        return Action::make('confirmSwitch')->requiresConfirmation()
            ->modalHeading(fn (array $arguments) => __(self::argumentOn($arguments) ? 'switches.confirm_on' : 'switches.confirm_off'))
            ->modalDescription(fn (array $arguments) => $this->instantSwitch(self::argumentKey($arguments))?->confirmation(self::argumentOn($arguments)))
            ->modalSubmitActionLabel(fn (array $arguments) => __(self::argumentOn($arguments) ? 'switches.switch_on' : 'switches.switch_off'))
            ->color(fn (array $arguments) => self::argumentOn($arguments) ? 'primary' : 'danger')
            ->action(fn (array $arguments) => $this->applySwitch(self::argumentKey($arguments), self::argumentOn($arguments)));
    }

    /** The dialog of a switch with values: switching on, or changing the values while it is on. */
    public function switchValuesAction(): Action
    {
        $isOn = fn (array $arguments): bool => $this->instantSwitch(self::argumentKey($arguments))?->isOn() === true;

        return Action::make('switchValues')
            ->modalHeading(fn (array $arguments) => __($isOn($arguments) ? 'switches.values_change' : 'switches.values_on'))
            ->modalWidth('lg')
            ->fillForm(fn (array $arguments) => $this->instantSwitch(self::argumentKey($arguments))?->fill() ?? [])
            ->schema(fn (array $arguments) => $this->instantSwitch(self::argumentKey($arguments))?->fields() ?? [])
            ->modalSubmitActionLabel(fn (array $arguments) => __($isOn($arguments) ? 'switches.save' : 'switches.switch_on'))
            ->action(fn (array $data, array $arguments) => $this->applySwitch(self::argumentKey($arguments), true, array_filter($data, is_string(...), ARRAY_FILTER_USE_KEY)));
    }

    /** @param  array<mixed>  $arguments */
    private static function argumentKey(array $arguments): string
    {
        return is_string($arguments['key'] ?? null) ? $arguments['key'] : '';
    }

    /** @param  array<mixed>  $arguments */
    private static function argumentOn(array $arguments): bool
    {
        return ($arguments['on'] ?? false) === true;
    }

    /** A dialog was closed – cancelled or done: every switch shows what is stored. */
    public function unmountAction(bool|string|null $cancelParentActions = null): void
    {
        parent::unmountAction($cancelParentActions);
        $this->resyncSwitches();
    }

    protected function resyncSwitches(): void
    {
        $data = $this->data ?? [];
        $changed = [];
        foreach ($this->instantSwitches() as $key => $switch) {
            if (array_key_exists($key, $data) && $data[$key] !== $switch->isOn()) {
                $data[$key] = $switch->isOn();
                $changed[] = $key;
            }
        }
        if ($changed !== []) {
            $this->data = $data;
            $this->markSaved($changed);
        }
    }

    /** Remembers the whole form as saved (after mount and after saving all of it). */
    protected function rememberSavedData(): void
    {
        $this->savedData = $this->data ?? [];
        $this->instantSwitchKeys = array_keys($this->instantSwitches());
        $this->rehashSavedData();
    }

    /**
     * Remembers these fields as saved; the others keep their state (unsaved changes elsewhere still warn).
     *
     * @param  list<string>  $keys
     */
    protected function markSaved(array $keys): void
    {
        $data = $this->data ?? [];
        foreach ($keys as $key) {
            if (array_key_exists($key, $this->savedData) && array_key_exists($key, $data)) {
                $this->savedData[$key] = $data[$key];
            }
        }
        $this->rehashSavedData();
    }

    private function rehashSavedData(): void
    {
        // As Filament's HasUnsavedDataChangesAlert (used by every page with this trait), which the browser compares with its form.
        $this->savedDataHash = self::hashOf($this->savedData);
    }

    /** @param  array<string, mixed>  $data */
    private static function hashOf(array $data): string
    {
        return md5((string) str((string) json_encode($data, JSON_UNESCAPED_UNICODE))->replace('\\', ''));
    }
}

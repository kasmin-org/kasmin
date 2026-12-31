<?php

namespace App\Filament\Support;

use App\Filament\Support\Switches\HasInstantSwitches;
use App\Support\Audit\Audit;
use App\Support\Settings;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Livewire\Attributes\Locked;

/**
 * A page of settings: fields stored in system_meta and a search over the fields. The settings are on
 * several pages – organisation and global settings (Administration), invoices and accounting (Finance), newsletter.
 *
 * One rule for every settings page: at the top the switches, which take effect at once (HasInstantSwitches:
 * "Saved" with "Undo", a dialog for consequences or values); below them sections of fields, each with its own "Save"
 * (Enter in a field saves all of them). Leaving the page with unsaved changes asks first.
 *
 * @property-read Schema $form
 */
abstract class SettingsPage extends Page
{
    use HasInstantSwitches;
    use HasUnsavedDataChangesAlert;

    /** Key prefix of a section that holds only switches. */
    protected const string SWITCHES = 'switches';

    protected string $view = 'filament.pages.organisation-settings';

    /** @var array<string, mixed> */
    public array $data = [];

    /**
     * What was stored when the page was opened or last saved, as a check sum: a value that somebody else – or Kasmin itself, as the next number of an
     * invoice – has changed since is only written over when it was changed on this page as well.
     *
     * @var array<string, string>
     */
    #[Locked]
    public array $opened = [];

    /** @var list<int> the sections of switches built for this request (spl_object_id) – they have no "Save" */
    private array $switchSections = [];

    /** @return list<string> the settings on this page */
    abstract protected static function keys(): array;

    /** @return list<string> settings that are check boxes of a section (stored as "1"/"0") */
    protected static function switches(): array
    {
        return [];
    }

    /** The section for the audit log. */
    abstract protected static function section(): string;

    /** @return array<int, mixed> */
    abstract protected function sections(): array;

    /** @param  array<string, mixed>  $data */
    protected function filling(array &$data): void {}

    /** Turns the value of a field into what is stored. */
    protected function storing(string $key, mixed $value): mixed
    {
        return $value;
    }

    /** @param  array<string, mixed>  $data */
    protected function saved(array $data): void {}

    public function mount(): void
    {
        $data = [];
        foreach (static::keys() as $key) {
            $data[$key] = Settings::get($key);
        }
        foreach (static::switches() as $key) {
            $data[$key] = Settings::bool($key);
        }
        foreach ($this->instantSwitches() as $key => $switch) {
            $data[$key] = $switch->isOn();
        }
        $this->filling($data);
        $this->form->fill($data);
        $this->rememberSavedData();
        $this->opened = self::stored([...static::keys(), ...static::switches()]);
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    private static function stored(array $keys): array
    {
        return array_combine($keys, array_map(fn (string $key): string => hash('xxh128', (string) Settings::get($key)), $keys));
    }

    /** Whether the value was changed elsewhere since this page was opened, and not on this page. */
    private function changedElsewhere(string $key): bool
    {
        $flag = OptionalEnd::flag($key);

        return array_key_exists($key, $this->savedData) && ($this->data[$key] ?? null) === $this->savedData[$key]
            && ($this->data[$flag] ?? null) === ($this->savedData[$flag] ?? null) // unticking changes the value as well
            && isset($this->opened[$key]) && $this->opened[$key] !== self::stored([$key])[$key];
    }

    protected function maySwitch(): bool
    {
        return static::canAccess();
    }

    protected function switchReloadUrl(): string
    {
        return static::getUrl();
    }

    /** As Filament's, but knowing the switches saved at once (HasInstantSwitches). */
    protected function rememberData(): void
    {
        $this->rememberSavedData();
    }

    public function form(Schema $schema): Schema
    {
        $index = 0;
        $components = array_map(function (mixed $component) use (&$index) {
            if (! $component instanceof Section) {
                return $component;
            }
            if (in_array(spl_object_id($component), $this->switchSections, true)) {
                return $component;
            }
            $key = 'section-'.$index++;

            // Every section of fields has its own "Save" (the warning about unsaved changes knows what is saved).
            return $component->key($key, isInheritable: false)->footerActions([
                Action::make('save_'.$key)->label(__('admin.settings.save'))->action(fn () => $this->save($key)),
            ]);
        }, $this->sections());

        return $schema->statePath('data')->components($components);
    }

    /**
     * A section of switches – they take effect at once; at the top of the page.
     *
     * @param  array<int, Toggle|Component>  $components
     */
    protected function switchesSection(array $components, ?string $heading = null, string|Closure|null $description = null, string $key = 'top'): Section
    {
        $section = Section::make($heading ?? __('switches.section'))->key(self::SWITCHES.'-'.$key, isInheritable: false)
            ->description($description ?? (string) trans('switches.section_hint'))
            ->schema(array_map(fn (mixed $c) => $c instanceof Toggle && $this->instantSwitch($c->getName()) !== null ? $this->instantToggle($c) : $c, $components));
        $this->switchSections[] = spl_object_id($section);

        return $section;
    }

    /** A section that only shows something: there is nothing to save, so it has no "Save" of its own. */
    protected function withoutSave(Section $section): Section
    {
        $this->switchSections[] = spl_object_id($section);

        return $section;
    }

    /** @return array{0: string, 1: string} icon and text of a hint */
    protected static function hint(string $key): array
    {
        return ['heroicon-m-question-mark-circle', __('admin.settings.'.$key.'_hint')];
    }

    /** Saves one section (its own "Save") or, without a name, every section of the page (Enter in a field). */
    public function save(?string $section = null): void
    {
        abort_unless(static::canAccess(), 403);
        if ($section === null) {
            $data = $this->form->getState();
        } else {
            $component = str_starts_with($section, 'section-') ? $this->form->getComponent($section) : null;
            abort_unless($component instanceof Section, 404);
            $data = $component->getChildSchema()?->getState() ?? [];
        }
        $this->persist($data);
        if ($section === null) {
            $this->rememberSavedData();
        } else {
            // The ticks beside values that may be empty are saved with their value (OptionalEnd).
            $this->markSaved([...array_keys($data), ...array_map(OptionalEnd::flag(...), array_keys($data))]);
        }
    }

    /** @param  array<string, mixed>  $data */
    protected function persist(array $data): void
    {
        foreach (array_unique([...static::keys(), ...static::switches()]) as $key) {
            if (! array_key_exists($key, $data) || $this->changedElsewhere($key)) {
                continue; // sections this person may not change, or not saved now
            }
            $value = $data[$key];
            if (in_array($key, static::switches(), true)) {
                $value = $value ? '1' : '0';
            }
            $value = $this->storing($key, $value);
            Settings::set($key, $value === null ? null : (string) $value);
        }
        $this->saved($data);
        Audit::record('settings.updated', null, null, ['section' => static::section()]);
        Notification::make()->title(__('admin.settings.saved'))->success()->send();
    }
}

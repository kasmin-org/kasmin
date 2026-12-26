<?php

namespace App\Livewire;

use App\Filament\Support\Switches\Undo;
use App\Support\Dashboard\Block;
use App\Support\Dashboard\BlockData;
use App\Support\Dashboard\BlockTypes;
use App\Support\Dashboard\Dashboards;
use App\Support\Input\TrimInput;
use Closure;
use Filament\Notifications\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The content of one block of the dashboard. Each is a component of its own: a tick or a note reloads only its block, moving the blocks
 * reloads none, and blocks whose figures take long come right after the page, all with one request.
 *
 * Names only the area and the id; what it shows and may change is read and checked again with every request (Dashboards).
 */
class DashboardBlock extends Component
{
    #[Locked]
    public string $area = Dashboards::PERSONAL;

    #[Locked]
    public string $block = '';

    public string $newTodo = '';

    /** @return array<string, string> only a list of to-dos has something to take back */
    protected function getListeners(): array
    {
        return $this->found()?->type === 'todo' ? ['kasmin-undo' => 'undo'] : [];
    }

    public function placeholder(): View
    {
        return view('filament.dashboard.loading');
    }

    /** The note, saved while it is written: the field stays as it is. */
    public function saveNote(string $text): void
    {
        $this->save(fn (Dashboards $dashboards): array => $dashboards->configure($this->area, $this->block, ['text' => $text] + ($this->found()->settings ?? [])));
        $this->skipRender();
    }

    public function addTodo(): void
    {
        $text = TrimInput::text($this->newTodo);
        if ($text === '') {
            return;
        }
        if ($this->change(fn (array $items): array => [...$items, ['id' => Str::lower(Str::random(8)), 'text' => $text, 'done' => false]])) {
            $this->newTodo = '';
        }
    }

    public function tick(string $id, bool $done): void
    {
        $this->change(fn (array $items): array => array_map(fn (array $item): array => ($item['id'] ?? null) === $id ? ['done' => $done] + $item : $item, $items));
    }

    public function removeTodo(string $id): void
    {
        $this->change(fn (array $items): array => array_values(array_filter($items, fn (array $item): bool => ($item['id'] ?? null) !== $id)), undo: true);
    }

    public function removeDone(): void
    {
        $this->change(fn (array $items): array => array_values(array_filter($items, fn (array $item): bool => ($item['done'] ?? false) !== true)), undo: true);
    }

    /** "Undo" of a removed to-do. */
    public function undo(string $token): void
    {
        $entry = Undo::take($this->owner(), $token);
        if ($entry === null) {
            $this->skipRender();

            return;
        }
        app(Dashboards::class)->restore($entry);
        Notification::make()->title(__('switches.undone'))->success()->send();
    }

    public function render(): View
    {
        $found = $this->found();

        return view('filament.dashboard.block', [
            'found' => $found, 'data' => $found !== null ? app(BlockData::class)->for($found) : [],
            'mayChange' => Dashboards::mayChange($this->area),
        ]);
    }

    /** The block, if the person sees it now: a right taken away or a function switched off counts at once. */
    private function found(): ?Block
    {
        $dashboards = app(Dashboards::class);
        $block = in_array($this->area, Dashboards::AREAS, true) ? $dashboards->find($this->area, $this->block) : null;

        return $block !== null && $dashboards->hidden($this->area, $block) === null ? $block : null;
    }

    /**
     * Changes the to-dos as they are stored at this moment, so two ticks right after each other both count.
     *
     * @param  Closure(list<array<string, mixed>>): list<array<string, mixed>>  $items
     */
    private function change(Closure $items, bool $undo = false): bool
    {
        return $this->save(fn (Dashboards $dashboards): array => $dashboards->update($this->area, $this->block,
            fn (Block $block): array => BlockTypes::settings($block->type, ['items' => $items($block->items())] + $block->settings)), $undo);
    }

    /** @param  Closure(Dashboards): array<string, mixed>  $change */
    private function save(Closure $change, bool $undo = false): bool
    {
        abort_unless($this->found() !== null, 403);
        try {
            $entry = $change(app(Dashboards::class));
        } catch (ValidationException $e) {
            $first = collect($e->errors())->flatten()->first();
            Notification::make()->title(__('switches.refused'))->body(is_string($first) ? $first : null)->danger()->send();

            return false;
        }
        if ($undo) {
            Undo::saved((string) __('dashboard.todo_removed'), Undo::remember($this->owner(), $entry));
        }

        return true;
    }

    private function owner(): string
    {
        return self::class.':'.$this->area.':'.$this->block;
    }
}

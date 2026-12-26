<?php

namespace App\Filament\Pages;

use App\Filament\Support\DashboardBlockForm;
use App\Filament\Support\Switches\Undo;
use App\Support\Dashboard\Block;
use App\Support\Dashboard\BlockTypes;
use App\Support\Dashboard\ChangedMeanwhile;
use App\Support\Dashboard\Dashboards;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

/**
 * The start page of the admin interface. It belongs to no area: it opens with the logo or "Dashboard" at the
 * top left, not from the navigation of an area.
 *
 * It has a general area for everybody and a personal one (Dashboards). "Arrange dashboard" shows handles and menus at the blocks the
 * person may change; every change is saved at once, with "Undo". The page only knows the places: what a block shows is a component of its
 * own (App\Livewire\DashboardBlock), so moving one asks for no figures again.
 */
class Dashboard extends BaseDashboard
{
    protected string $view = 'filament.dashboard.page';

    #[Locked]
    public bool $arranging = false;

    /** The message of the last change, closed when the next one comes: moving a block ten times leaves one, not ten. */
    #[Locked]
    public ?string $lastNotice = null;

    /** The mark of the settings the open dialog began with (Dashboards::version()). */
    #[Locked]
    public string $seen = '';

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    protected function getHeaderActions(): array
    {
        return [
            // While arranging, "Done" stands in the bar that stays in sight.
            Action::make('arrange')->label(__('dashboard.arrange'))->icon(Heroicon::OutlinedSquares2x2)->color('gray')->hidden(fn (): bool => $this->arranging)
                ->action(fn () => $this->arranging = true),
        ];
    }

    public function finish(): void
    {
        $this->arranging = false;
    }

    /**
     * The blocks were moved or resized in the browser.
     *
     * @param  array<array-key, mixed>  $places
     */
    public function arrangeBlocks(string $area, array $places): void
    {
        $this->change(fn (Dashboards $dashboards): array => $dashboards->arrange($area, $places));
    }

    public function removeBlock(string $area, string $id): void
    {
        $this->change(fn (Dashboards $dashboards): array => $dashboards->remove($area, $id), 'dashboard.removed');
    }

    /** A block chosen in the dialog; one that is empty at first opens its own dialog right away. */
    public function addBlock(string $area, string $type): void
    {
        $id = null;
        $added = $this->change(function (Dashboards $dashboards) use ($area, $type, &$id): array {
            ['id' => $id, 'undo' => $undo] = $dashboards->add($area, $type);

            return $undo;
        }, 'dashboard.added');
        if ($added && $id !== null && (BlockTypes::of($type)['empty'] ?? false)) {
            $this->replaceMountedAction('configureBlock', ['area' => $area, 'id' => $id]);
        } else {
            $this->unmountAction();
        }
        $this->dispatch('kasmin-block-added', id: $id);
    }

    public function addBlockAction(): Action
    {
        return Action::make('addBlock')->label(__('dashboard.add'))->icon(Heroicon::OutlinedPlus)->color('gray')
            ->modalHeading(__('dashboard.add'))->modalWidth(Width::ThreeExtraLarge)
            ->modalContent(fn (array $arguments): View => view('filament.dashboard.choose', ['area' => self::argument($arguments, 'area'), 'types' => $this->choice(self::argument($arguments, 'area'))]))
            ->modalSubmitAction(false);
    }

    public function configureBlockAction(): Action
    {
        return Action::make('configureBlock')
            ->modalHeading(fn (array $arguments): string => ($block = $this->block($arguments)) !== null ? (string) __('dashboard.configure_block', ['name' => BlockTypes::heading($block)]) : '')
            ->modalWidth(Width::TwoExtraLarge)
            ->fillForm(function (array $arguments): array {
                $block = $this->block($arguments);
                $this->seen = $block !== null ? Dashboards::version(Dashboards::ofDialog($block)) : '';

                return $block !== null ? DashboardBlockForm::fill($block) : [];
            })
            ->schema(fn (array $arguments): array => ($block = $this->block($arguments)) !== null ? DashboardBlockForm::fields($block->type) : [])
            ->modalSubmitActionLabel(__('switches.save'))
            ->action(function (Action $action, array $arguments, array $data): void {
                $block = $this->block($arguments);
                if ($block === null) {
                    Notification::make()->title(__('switches.refused'))->body(__('dashboard.gone'))->danger()->send();

                    return;
                }
                try {
                    $this->change(fn (Dashboards $dashboards): array => $dashboards->configure(self::argument($arguments, 'area'), $block->id, DashboardBlockForm::settings($data), $this->seen));
                } catch (ChangedMeanwhile $e) {
                    // The dialog stays open with what was entered; saving once more is then a decision.
                    $this->seen = Dashboards::version(Dashboards::ofDialog($e->block));
                    Notification::make()->title(__('switches.refused'))->body(__('dashboard.changed_dialog'))->warning()->persistent()->send();
                    $action->halt();
                }
            });
    }

    public function resetAreaAction(): Action
    {
        return Action::make('resetArea')->label(__('dashboard.reset'))->icon(Heroicon::OutlinedArrowUturnLeft)->color('gray')
            ->requiresConfirmation()->modalHeading(fn (array $arguments): string => (string) __('dashboard.reset_heading', ['area' => __('dashboard.areas.'.self::argument($arguments, 'area'))]))
            ->modalDescription(fn (array $arguments): string => (string) __('dashboard.reset_text.'.self::argument($arguments, 'area')))
            ->action(fn (array $arguments): bool => $this->change(fn (Dashboards $dashboards): array => $dashboards->reset(self::argument($arguments, 'area'))));
    }

    /** "Undo" of the message: the token names what, kept on the server. */
    #[On('kasmin-undo')]
    public function undoChange(string $token): void
    {
        $entry = Undo::take(self::class, $token);
        if ($entry === null) {
            $this->skipRender();

            return;
        }
        Undo::told(app(Dashboards::class)->restore($entry));
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $dashboards = app(Dashboards::class);
        $areas = [];
        foreach (Dashboards::AREAS as $area) {
            $changing = $this->arranging && Dashboards::mayChange($area);
            $blocks = [];
            foreach ($changing ? $dashboards->blocks($area) : $dashboards->visible($area) as $block) {
                $hidden = $changing ? $dashboards->hidden($area, $block) : null;
                $type = BlockTypes::of($block->type);
                $blocks[] = ['block' => $block, 'icon' => $type['icon'], 'later' => $type['later'] ?? false, 'hidden' => $hidden,
                    // The title may name a group: only for who sees the block.
                    'heading' => $hidden === 'right' ? (string) __('dashboard.blocks.'.$block->type.'.name') : BlockTypes::heading($block),
                    // Other settings are another component: it is loaded anew, everything else stays as it is.
                    'key' => $area.'-'.$block->id.'-'.substr(md5((string) json_encode($block->settings)), 0, 8)];
            }
            $areas[$area] = ['blocks' => $blocks, 'changing' => $changing, 'changed' => $changing && $dashboards->changed($area)];
        }

        return ['areas' => $areas, 'headings' => $this->arranging || $areas[Dashboards::GENERAL]['blocks'] !== []];
    }

    /**
     * The types to choose from: what the person may see, and not again what one area has only once.
     *
     * @return array<string, array{icon: string, there: bool}>
     */
    private function choice(string $area): array
    {
        $there = array_map(fn (Block $block): string => $block->type, app(Dashboards::class)->blocks($area));
        $types = [];
        foreach (BlockTypes::ALL as $type => $about) {
            if (BlockTypes::hidden($type) === null) {
                $types[$type] = ['icon' => $about['icon'], 'there' => BlockTypes::once($type) && in_array($type, $there, true)];
            }
        }

        return $types;
    }

    /** @param  array<array-key, mixed>  $arguments */
    private function block(array $arguments): ?Block
    {
        $area = self::argument($arguments, 'area');
        $dashboards = app(Dashboards::class);
        $block = in_array($area, Dashboards::AREAS, true) && Dashboards::mayChange($area) ? $dashboards->find($area, self::argument($arguments, 'id')) : null;

        return $block !== null && BlockTypes::hidden($block->type) !== 'right' ? $block : null;
    }

    /** @param  array<array-key, mixed>  $arguments */
    private static function argument(array $arguments, string $key): string
    {
        return is_string($arguments[$key] ?? null) ? $arguments[$key] : '';
    }

    /**
     * Saves a change and says so, with "Undo"; a rule that refuses it says why.
     *
     * @param  Closure(Dashboards): array<string, mixed>  $change
     */
    private function change(Closure $change, string $title = 'dashboard.saved'): bool
    {
        try {
            $entry = $change(app(Dashboards::class));
        } catch (ValidationException $e) {
            $first = collect($e->errors())->flatten()->first();
            Notification::make()->title(__('switches.refused'))->body(is_string($first) ? $first : null)->danger()->send();

            return false;
        }
        if ($this->lastNotice !== null) {
            $this->dispatch('close-notification', id: $this->lastNotice);
        }
        $this->lastNotice = Undo::saved((string) __($title), Undo::remember(self::class, $entry));

        return true;
    }
}

<?php

namespace App\Filament\Pages;

use App\Filament\Support\InArea;
use App\Models\Person;
use App\Support\System\SystemNotifications;
use App\Support\System\SystemStatus;
use App\Support\System\UpdateHistory;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Update of Kasmin for administrators (B11): newer versions, their changes and the update in the browser; below, the history
 * of the updates with their reports (N7, 238).
 */
class UpdatePage extends Page
{
    use InArea;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPathRoundedSquare;

    protected static ?string $slug = 'updates';

    protected string $view = 'filament.pages.update';

    public static function getNavigationLabel(): string
    {
        return __('system.update.title');
    }

    public function getTitle(): string
    {
        return __('system.update.title');
    }

    public static function canAccess(): bool
    {
        $person = auth()->user();

        return $person instanceof Person && app(SystemNotifications::class)->administrators()->contains('id', $person->id);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        // N7 (238): the history – the page is only for administrators, who may see the names in a report.
        return ['docker' => SystemStatus::runsInDocker(), 'history' => UpdateHistory::latest()];
    }
}

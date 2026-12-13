<?php

namespace App\Filament\Widgets;

use App\Models\Person;
use App\Support\Auth\Permissions;
use App\Support\Reports\DashboardData;
use Filament\Widgets\Widget;

/**
 * To-dos, finance, safety sheets and automations at a glance (AD02–AD05).
 */
class TodoOverview extends Widget
{
    protected string $view = 'filament.widgets.todo-overview';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 2;

    protected static bool $isLazy = false;

    /** The overview is about the whole organisation; roles for the own events do not see it (RO01). */
    public static function canView(): bool
    {
        foreach (Permissions::AREAS as $area) {
            if (Permissions::current($area)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $data = app(DashboardData::class);
        $person = auth()->user();
        $finance = $person instanceof Person && $person->canViewFinance();

        $own = Permissions::restriction();

        return [
            'todos' => $data->todos(),
            // G25: warnings of the events the person may open, at the top of "To do today".
            'warnings' => $own === null || $own !== [] ? $data->warnings($own === null ? null : array_map(intval(...), $own)) : [],
            'finance' => $finance ? $data->finance() : null,
            'safety' => $data->safetySheets(),
            'automations' => $data->automations(),
        ];
    }
}

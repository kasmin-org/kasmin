<?php

namespace App\Filament\Pages;

use App\Filament\Support\InArea;
use App\Http\Middleware\SecurityHeaders;
use App\Models\EventSeries;
use App\Support\Auth\Permissions;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Calendar and website (V14): the addresses of the public calendar feed and of the list of dates for the website of the
 * organisation – for all public events and per series – with the code to embed the list.
 */
class CalendarPage extends Page
{
    use InArea;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendar;

    protected static ?string $slug = 'calendar';

    protected string $view = 'filament.pages.calendar';

    public static function getNavigationLabel(): string
    {
        return __('calendar.admin.title');
    }

    public function getTitle(): string
    {
        return __('calendar.admin.title');
    }

    public static function canAccess(): bool
    {
        return Permissions::current('events');
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $rows = [['name' => __('calendar.admin.all'), 'feed' => route('public.calendar.ics'), 'list' => route('public.calendar')]];
        foreach (EventSeries::query()->orderBy('name')->get() as $series) {
            $rows[] = ['name' => $series->name, 'feed' => route('public.calendar.ics', ['series' => $series->id]), 'list' => route('public.calendar', ['series' => $series->id])];
        }

        return ['rows' => $rows, 'origins' => SecurityHeaders::origins(), 'admin' => Permissions::administrator()];
    }
}

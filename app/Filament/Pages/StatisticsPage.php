<?php

namespace App\Filament\Pages;

use App\Filament\Support\InArea;
use App\Models\Event;
use App\Models\Person;
use App\Support\Auth\Permissions;
use App\Support\People\EventMemberships;
use App\Support\Reports\Statistics;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;

/**
 * Reports per event (AD60, AD62–AD65): age distribution, age groups for activities, costs and income, discounts,
 * participants per year.
 */
class StatisticsPage extends Page
{
    use InArea;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?string $slug = 'reports';

    protected string $view = 'filament.pages.statistics';

    public ?int $event = null;

    public int $groups = 3;

    public string $role = 'participants';

    /** Members on a day (V3); members for the duration of an event are left out unless asked for. */
    public ?string $membersOn = null;

    public bool $eventMembers = false;

    public static function getNavigationLabel(): string
    {
        return __('reports.title');
    }

    public function getTitle(): string
    {
        return __('reports.title');
    }

    public static function canAccess(): bool
    {
        $person = auth()->user();

        return $person instanceof Person && (Permissions::allows($person, 'events') || Permissions::allows($person, 'finance'));
    }

    public function mount(): void
    {
        // The next event with participants, otherwise the next or the latest one.
        $this->event = Event::query()->whereNotIn('status', ['draft', 'cancelled'])->where('ends_at', '>=', now()->subMonths(2))->whereHas('participations')->orderBy('starts_at')->value('id')
            ?? Event::query()->whereNotIn('status', ['draft', 'cancelled'])->where('ends_at', '>=', now()->subMonths(2))->oldest('starts_at')->value('id')
            ?? Event::query()->latest('starts_at')->value('id');
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $stats = app(Statistics::class);
        $event = $this->event !== null ? Event::query()->with('roles')->find($this->event) : null;
        $person = auth()->user();
        $roles = $event !== null && ($this->role === 'participants' || $event->roles->contains('role_key', $this->role)) ? Statistics::roleKeys($event, $this->role) : [];

        return [
            'events' => Event::query()->latest('starts_at')->limit(100)->pluck('title', 'id')->all(),
            'model' => $event,
            'roleOptions' => $event?->roles->mapWithKeys(fn ($r) => [$r->role_key => $r->label()])->all() ?? [],
            'ages' => $event ? $stats->ageDistribution($event, $roles) : [],
            'ageGroups' => $event && Permissions::current('events') ? $stats->ageGroups($event, $this->groups, $roles) : [],
            'costs' => $event && $person instanceof Person && $person->canViewFinance() ? $stats->costs($event) : null,
            'discounts' => $event && $person instanceof Person && $person->canViewFinance() ? $stats->discounts($event) : null,
            'years' => $stats->years(),
            'eventTypes' => EventMemberships::offered(),
            'members' => Permissions::current('people') ? $stats->members(filled($this->membersOn) ? Carbon::parse((string) $this->membersOn) : null, $this->eventMembers) : null,
            'mayExport' => Permissions::current('events') && Permissions::current('people'),
            'exportFields' => Statistics::AGE_GROUP_FIELDS,
        ];
    }
}

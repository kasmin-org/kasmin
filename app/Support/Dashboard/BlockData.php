<?php

namespace App\Support\Dashboard;

use App\Filament\Pages\DuplicatesPage;
use App\Filament\Pages\PrivacyPage;
use App\Filament\Resources\AutomationRuns\AutomationRunResource;
use App\Filament\Resources\BadAddresses\BadAddressResource;
use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\HeldMails\HeldMailResource;
use App\Filament\Resources\OutgoingMails\OutgoingMailResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\People\PersonResource;
use App\Filament\Resources\PublicSubmissions\PublicSubmissionResource;
use App\Models\Event;
use App\Models\EventRole;
use App\Models\Group;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Auth\Permissions;
use App\Support\LocalTime;
use App\Support\People\GroupTree;
use App\Support\People\MemberDates;
use App\Support\Reports\DashboardData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * What the blocks of the dashboard show, always worked out for the person who looks: a role for the own events gets only these events
 * and their people, a task only who may open its list. No health data in any block.
 */
final readonly class BlockData
{
    public function __construct(private DashboardData $figures) {}

    /** @return array<string, mixed> for the view of the block (resources/views/filament/dashboard/blocks) */
    public function for(Block $block): array
    {
        return match ($block->type) {
            'text' => ['html' => $block->text('html') !== '' ? BlockText::html($block->text('html')) : null],
            'notes' => ['text' => $block->text('text')],
            'todo', 'links' => ['items' => $block->items()],
            'birthdays' => $this->birthdays($block->int('days', 30, 366), $block->int('limit', 10, 50), $this->group($block)),
            'calendar' => $this->calendar($block->int('days', 60, 366), $block->int('limit', 8, 50)),
            'counter' => $this->counter($block),
            'tasks' => $this->tasks(),
            'events' => ['blocks' => $this->events()],
            'registrations' => $this->registrations($block->int('days', 7, 90), $block->int('limit', 6, 50)),
            'finance' => ['finance' => $this->figures->finance()],
            'forms' => ['forms' => $this->figures->forms(BlockTypes::eventsOfForms())],
            'automations' => ['automations' => $this->figures->automations()],
            'news' => KasminNews::latest($block->int('limit', 3, 10)),
            default => [],
        };
    }

    /**
     * The events a role for the own events is limited to; null: all.
     *
     * @return list<int>|null
     */
    private function ownEvents(): ?array
    {
        $own = Permissions::restriction();

        return $own === null ? null : array_map(intval(...), $own);
    }

    /**
     * What waits, with the way to its list: the warnings first, then the numbers above 0 – only of lists the person may open.
     *
     * @return array<string, mixed>
     */
    private function tasks(): array
    {
        // Every row is named like the menu entry it opens; the undeliverable mails open the mail log filtered.
        $lists = [
            'approvals' => [AutomationRunResource::canAccess(...), fn (): string => AutomationRunResource::getUrl('index')],
            'held_mails' => [HeldMailResource::canAccess(...), fn (): string => HeldMailResource::getUrl('index')],
            'submissions' => [PublicSubmissionResource::canAccess(...), fn (): string => PublicSubmissionResource::getUrl('index')],
            'duplicates' => [DuplicatesPage::canAccess(...), fn (): string => DuplicatesPage::getUrl()],
            'bad_addresses' => [BadAddressResource::canAccess(...), fn (): string => BadAddressResource::getUrl('index')],
            'deletion_requests' => [PrivacyPage::canAccess(...), fn (): string => PrivacyPage::getUrl()],
            'bounced' => [OutgoingMailResource::canAccess(...), fn (): string => OutgoingMailResource::getUrl('index', ['filters' => ['undeliverable' => ['isActive' => true]]])],
            'unmatched_payments' => [PaymentResource::canAccess(...), fn (): string => PaymentResource::getUrl('index')],
        ];
        $open = array_keys(array_filter($lists, fn (array $list): bool => $list[0]()));
        $tasks = [];
        foreach ($this->figures->todos($open) as $key => $count) {
            if ($count > 0) {
                $tasks[] = ['key' => $key, 'count' => $count, 'url' => $lists[$key][1]()];
            }
        }
        $own = $this->ownEvents();

        return ['tasks' => $tasks, 'warnings' => $own === [] ? [] : $this->figures->warnings($own)];
    }

    /** @return list<array<string, mixed>> the next event of every series with its places */
    private function events(): array
    {
        $own = Permissions::current('finance') ? null : $this->ownEvents();

        return $own === null ? $this->figures->series(Permissions::current('finance'))
            : $this->figures->blocks(Event::query()->whereIn('id', $own)->with('series')->orderBy('starts_at')->get(), false);
    }

    /** @return array<string, mixed> */
    private function calendar(int $days, int $limit): array
    {
        $own = $this->ownEvents();
        $events = Event::query()->whereNotIn('status', ['cancelled', 'draft'])->where('ends_at', '>=', now())->where('starts_at', '<=', LocalTime::today()->addDays($days + 1))
            ->when($own !== null, fn (Builder $q) => $q->whereIn('id', $own))->oldest('starts_at')->orderBy('id')->limit($limit + 1)->get();

        return ['days' => $days, 'more' => $events->count() > $limit, 'events' => $events->take($limit)->map(fn (Event $event): array => [
            'title' => $event->title, 'starts_at' => $event->starts_at, 'ends_at' => $event->ends_at, 'location' => $event->location,
            'url' => EventResource::getUrl('registrations', ['record' => $event]),
        ])->all()];
    }

    /** @return array<string, mixed> */
    private function registrations(int $days, int $limit): array
    {
        $own = $this->ownEvents();
        $query = Participation::query()->where('registered_at', '>=', now()->subDays($days))->whereNotIn('status', ['cancelled', 'declined'])
            ->when($own !== null, fn (Builder $q) => $q->whereIn('event_id', $own));

        return ['days' => $days, 'count' => (clone $query)->count(), 'registrations' => $query->with('person', 'event.roles')->orderByDesc('registered_at')->orderByDesc('id')->limit($limit)->get()
            ->map(fn (Participation $p): array => [
                'name' => $p->person?->fullName(), 'at' => $p->registered_at, 'status' => $p->status, 'event' => $p->event?->title,
                'role' => $p->event !== null ? EventRole::nameIn($p->event, $p->role_key) : null, 'url' => $p->event !== null ? EventResource::getUrl('registrations', ['record' => $p->event]) : null,
            ])->all()];
    }

    /** The group a block is about; false: it was deleted meanwhile; null: none was chosen. */
    private function group(Block $block): Group|false|null
    {
        $id = $block->settings['group'] ?? null;

        return is_int($id) ? (Group::query()->find($id) ?? false) : null;
    }

    /**
     * The people the viewer may see, those of a group only with its subgroups when wanted.
     *
     * @return Builder<Person>
     */
    private function people(Group|false|null $group, bool $subgroups = false): Builder
    {
        $query = PersonResource::getEloquentQuery()->whereNull('people.anonymised_at');
        if ($group === null) {
            return $query;
        }
        if ($group === false) {
            return $query->whereRaw('1 = 0');
        }
        $ids = [$group->id, ...($subgroups ? array_column(GroupTree::below($group), 'id') : [])];

        return $query->whereHas('groups', fn (Builder $q) => $q->whereIn('groups.id', $ids));
    }

    /** @return array<string, mixed> */
    private function counter(Block $block): array
    {
        $count = $block->count();
        $group = $count === 'group' ? ($this->group($block) ?? false) : null;
        $query = $this->people($group, ($block->settings['subgroups'] ?? true) === true);

        return ['group' => $group, 'count' => ($count === 'members' ? MemberDates::memberForYears($query, 0) : $query)->count()];
    }

    /**
     * Whose birthday is next: month by month, until enough are found – no list of everybody is read for ten names. Who was born on
     * 29 February has the 28th in other years.
     *
     * @return array<string, mixed>
     */
    private function birthdays(int $days, int $limit, Group|false|null $group): array
    {
        $found = [];
        $last = LocalTime::today()->addDays($days);
        for ($from = LocalTime::today(); $from->lte($last) && count($found) < $limit; $from = $from->copy()->addMonthNoOverflow()->startOfMonth()) {
            $to = $from->copy()->endOfMonth()->startOfDay()->min($last);
            $until = $to->month === 2 && $to->day === 28 && ! $to->isLeapYear() ? 29 : $to->day;
            $month = [];
            $people = $this->people($group)->whereNotNull('birth_date')->whereMonth('birth_date', $from->month)->whereDay('birth_date', '>=', $from->day)->whereDay('birth_date', '<=', $until)
                ->get(['people.id', 'public_id', 'first_name', 'last_name', 'birth_date']);
            foreach ($people as $person) {
                $born = $person->birth_date;
                if ($born instanceof Carbon) {
                    $on = $from->copy()->day(min($born->day, $from->daysInMonth));
                    $month[] = ['name' => $person->fullName(), 'on' => $on, 'today' => $on->isSameDay(LocalTime::today()), 'age' => $on->year - $born->year, 'url' => PersonResource::getUrl('view', ['record' => $person])];
                }
            }
            usort($month, fn (array $a, array $b): int => [$a['on']->day, $a['name']] <=> [$b['on']->day, $b['name']]);
            $found = [...$found, ...$month];
        }

        return ['days' => $days, 'group' => $group, 'birthdays' => array_slice($found, 0, $limit), 'more' => count($found) > $limit];
    }
}

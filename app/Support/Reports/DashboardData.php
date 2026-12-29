<?php

namespace App\Support\Reports;

use App\Models\AutomationRun;
use App\Models\BankImport;
use App\Models\Consent;
use App\Models\ContactPoint;
use App\Models\Event;
use App\Models\EventRole;
use App\Models\EventSeries;
use App\Models\Form;
use App\Models\Invoice;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Payment;
use App\Models\PublicSubmission;
use App\Support\Automations\Engine;
use App\Support\Automations\Schedule;
use App\Support\Events\Bus;
use App\Support\Forms\Forms;
use App\Support\LocalTime;
use App\Support\Mail\HeldMails;
use App\Support\People\Duplicates;
use Closure;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Figures for the dashboard. Only counts and names – no confidential values.
 */
class DashboardData
{
    /**
     * The next event of every series (or the latest one if none is upcoming), plus upcoming events without series.
     *
     * @return list<array<string, mixed>>
     */
    public function series(bool $withFinance): array
    {
        $events = new EloquentCollection;
        foreach (EventSeries::query()->orderBy('name')->get() as $series) {
            $event = Event::query()->where('event_series_id', $series->id)->whereNotIn('status', ['cancelled', 'draft'])->where('ends_at', '>=', now())->oldest('starts_at')->first()
                ?? Event::query()->where('event_series_id', $series->id)->latest('starts_at')->first();
            if ($event !== null) {
                $events->push($event->setRelation('series', $series));
            }
        }
        foreach (Event::query()->whereNull('event_series_id')->whereNotIn('status', ['cancelled', 'draft'])->where('ends_at', '>=', now())->oldest('starts_at')->limit(3)->get() as $event) {
            $events->push($event->setRelation('series', null));
        }

        return $this->blocks($events, $withFinance);
    }

    /**
     * The blocks of several events, with the places of all their roles counted at once.
     *
     * @param  EloquentCollection<int, Event>  $events  with their series
     * @return list<array<string, mixed>>
     */
    public function blocks(EloquentCollection $events, bool $withFinance): array
    {
        $events->loadMissing('roles');
        $counts = EventRole::countsOf($events->flatMap(fn (Event $event) => $event->roles));

        return array_values($events->map(fn (Event $event): array => $this->eventBlock($event, $event->series?->name, $withFinance, $counts))->all());
    }

    /**
     * @param  array<int, array{regular: int, reserve: int, waiting: int}>|null  $counts  the places of the roles when several blocks are made (blocks())
     * @return array<string, mixed>
     */
    public function eventBlock(Event $event, ?string $series, bool $withFinance, ?array $counts = null): array
    {
        $event->loadMissing('roles');
        $counts ??= EventRole::countsOf($event->roles);
        $occupying = ['registered', 'confirmed', 'offered', 'attended'];
        $roles = $event->roles->map(fn (EventRole $r) => [
            'role' => $r->label(), 'role_id' => $r->id, 'capacity' => $r->capacity, 'occupied' => $r->occupied($counts[$r->id] ?? null), 'bookable_left' => $r->bookableLeft($counts[$r->id] ?? null),
            'reserve_left' => $r->reserveLeft($counts[$r->id] ?? null), 'waitlist' => $r->waitlistLength($counts[$r->id] ?? null),
        ])->values()->all();
        $bus = Bus::status($event);
        $block = [
            'id' => $event->id, 'series' => $series, 'title' => $event->title, 'starts_at' => $event->starts_at, 'status' => $event->status,
            'days' => (int) LocalTime::today()->diffInDays(LocalTime::date($event->starts_at), false),
            'registrations' => Participation::query()->where('event_id', $event->id)->whereIn('status', $occupying)->count(),
            'waitlist' => array_sum(array_column($roles, 'waitlist')),
            'open_places' => collect($roles)->contains(fn ($r) => $r['capacity'] !== null) ? (int) collect($roles)->sum(fn ($r) => $r['bookable_left'] ?? 0) : null, // roles without a limit do not count
            'reserve_left' => array_sum(array_column($roles, 'reserve_left')),
            'roles' => $roles,
            'bus' => $bus,
            'bus_summary' => Bus::line($bus),
            'latest' => Participation::query()->where('event_id', $event->id)->whereNotIn('status', ['cancelled', 'declined'])->with('person')
                ->orderByDesc('registered_at')->limit(3)->get()
                ->map(fn (Participation $p) => ['name' => $p->person?->fullName(), 'at' => $p->registered_at, 'role' => EventRole::nameIn($event, $p->role_key), 'status' => $p->status])->all(),
        ];
        if ($withFinance) {
            $invoices = Invoice::query()->where('event_id', $event->id)->where('type', 'invoice')->whereNotIn('status', ['draft', 'cancelled', 'corrected'])->get();
            $block['finance'] = $this->invoiceFigures($invoices);
        }

        return $block;
    }

    /**
     * @param  Collection<int, Invoice>  $invoices
     * @return array<string, array{count: int, cents: int}>
     */
    public function invoiceFigures(Collection $invoices): array
    {
        $paid = $invoices->where('status', 'paid');
        $overdue = $invoices->filter(fn (Invoice $i) => $i->isOverdue());
        $open = $invoices->filter(fn (Invoice $i) => in_array($i->status, ['issued', 'partially_paid'], true) && ! $i->isOverdue());

        return [
            'paid' => ['count' => $paid->count(), 'cents' => (int) $paid->sum('total_cents')],
            'open' => ['count' => $open->count(), 'cents' => (int) $open->sum(fn (Invoice $i) => $i->openCents())],
            'overdue' => ['count' => $overdue->count(), 'cents' => (int) $overdue->sum(fn (Invoice $i) => $i->openCents())],
        ];
    }

    /** A registration that closes within this many days is a warning at the top of the dashboard. */
    public const int CLOSING_DAYS = 7;

    /**
     * Warnings at the top of "To do today" – a bus with more riders than seats, the registration of an event that closes
     * within a week. Only for events the person may open (also roles for the own events); counts and titles only.
     *
     * @param  list<int>|null  $only  the events the person may open, null = all
     * @return list<array{text: string, event: int}>
     */
    public function warnings(?array $only = null): array
    {
        $warnings = [];
        $events = Event::query()->whereNotIn('status', ['cancelled', 'draft', 'finished', 'archived'])->where('ends_at', '>=', now())
            ->when($only !== null, fn ($q) => $q->whereIn('id', $only))->oldest('starts_at')->limit(20)->get();
        foreach ($events as $event) {
            $over = Bus::status($event)['over'] ?? 0;
            if ($over > 0) {
                $warnings[] = ['text' => (string) __('dashboard.warnings.bus', ['event' => $event->title, 'over' => $over]), 'event' => $event->id];
            }
            $closes = $event->registration_closes_at;
            // Without an end of its own the registration closes at the start (41): that is no deadline to warn of.
            if ($closes !== null && ! $closes->equalTo($event->starts_at) && $closes->isFuture() && $closes->lte(now()->addDays(self::CLOSING_DAYS))) {
                $days = (int) LocalTime::today()->diffInDays(LocalTime::date($closes), false);
                $warnings[] = ['text' => trans_choice('dashboard.warnings.closes', $days, ['event' => $event->title, 'days' => $days]), 'event' => $event->id];
            }
        }

        return $warnings;
    }

    /**
     * The to-dos with their numbers.
     *
     * @param  list<string>|null  $only  counts only these; null = all
     * @return array<string, int>
     */
    public function todos(?array $only = null): array
    {
        $counts = [
            'approvals' => fn (): int => AutomationRun::query()->where('status', 'pending_approval')->where('expires_at', '>', now())->count(),
            'held_mails' => fn (): int => HeldMails::waiting()->count(),
            'new_registrations' => fn (): int => Participation::query()->where('registered_at', '>=', now()->subDays(7))->count(),
            'submissions' => fn (): int => PublicSubmission::query()->where('status', 'pending')->count(),
            'duplicates' => fn (): int => count(app(Duplicates::class)->all()),
            'bad_addresses' => fn (): int => ContactPoint::query()->where('type', 'email')->whereNotNull('bounced_at')->count(),
            'deletion_requests' => fn (): int => Consent::query()->where('kind', 'deletion_request')->where('granted', true)->count(),
            'bounced' => fn (): int => OutgoingMail::undeliverableRecently(OutgoingMail::query())->count(),
            'unmatched_payments' => fn (): int => Payment::query()->whereIn('match', ['suggested', 'unmatched'])->count(),
        ];

        return array_map(fn (Closure $count): int => $count(), $only === null ? $counts : array_intersect_key($counts, array_flip($only)));
    }

    /** @return array<string, mixed> */
    public function finance(): array
    {
        $invoices = Invoice::query()->where('type', 'invoice')->whereIn('status', ['issued', 'partially_paid'])->get();
        $figures = $this->invoiceFigures($invoices);

        return [
            'open' => $figures['open'], 'overdue' => $figures['overdue'],
            'unmatched' => Payment::query()->whereIn('match', ['suggested', 'unmatched'])->count(),
            'last_import' => BankImport::query()->latest('id')->value('created_at'),
        ];
    }

    /**
     * The forms asked for for events (every active form with "Ask for it for events") per
     * upcoming event: confirmed / missing or expired – counts only.
     *
     * @param  list<int>|null  $only  the events the person may open, null = all
     * @return list<array{id: int, event: string, form: string, confirmed: int, missing: int, changed: int}>
     */
    public function forms(?array $only = null): array
    {
        $forms = Form::withSetting('track_missing')->with('fields')->get();
        if ($forms->isEmpty()) {
            return [];
        }
        $result = [];
        $events = Event::query()->where('starts_at', '>', now())->where('starts_at', '<=', now()->addDays(120))->whereNotIn('status', ['cancelled', 'draft'])
            ->when($only !== null, fn ($q) => $q->whereIn('id', $only))->oldest('starts_at')->limit(4)->get();
        // The people of all these events and what they have filled in, read at once and not once per event.
        $byEvent = $all = [];
        foreach (Participation::query()->whereIn('event_id', $events->modelKeys())->whereIn('status', ['registered', 'confirmed', 'offered'])->with('person.guardians')->orderBy('id')->get() as $p) {
            if ($p->person !== null) {
                $byEvent[$p->event_id][] = $all[$p->person->id] = $p->person;
            }
        }
        $status = app(Forms::class)->forPeople(array_values($all));
        foreach ($events as $event) {
            $people = $byEvent[$event->id] ?? [];
            foreach ($forms as $form) {
                $counts = ['confirmed' => 0, 'missing' => 0, 'changed' => 0];
                foreach ($people as $person) {
                    $state = $status->status($form, $person);
                    if ($state === 'confirmed') {
                        $counts['confirmed']++;
                        $counts['changed'] += (int) (($status->changedSince($form, $person, $event) ?? []) !== []);
                    } elseif ($state !== 'not_applicable') {
                        $counts['missing']++;
                    }
                }
                $result[] = ['id' => $event->id, 'event' => $event->title, 'form' => $form->label()] + $counts;
            }
        }

        return $result;
    }

    /**
     * Automation runs due in the next 14 days and failed runs of the last 14 days.
     *
     * @return array{upcoming: list<array{name: string, at: Carbon, event: string|null}>, failed: int}
     */
    public function automations(): array
    {
        return [
            'upcoming' => app(Schedule::class)->upcoming(),
            'failed' => AutomationRun::query()->where('status', 'failed')->where('created_at', '>=', now()->subDays(14))->count(),
        ];
    }

    /** @return list<string> */
    public static function actions(): array
    {
        return array_keys(Engine::ACTIONS);
    }
}

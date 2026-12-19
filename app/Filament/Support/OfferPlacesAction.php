<?php

namespace App\Filament\Support;

use App\Models\Event;
use App\Models\EventRole;
use App\Models\Person;
use App\Support\Auth\Permissions;
use App\Support\Events\Offers;
use App\Support\LocalTime;
use App\Support\People\Children;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as Records;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * "Offer places" for selected people (N11): event, role, deadline and reason. The dialog shows before anything is sent who gets an
 * offer, who is left out and why, and how many places are free; more offers than free places only with a tick. The offers are made
 * by App\Support\Events\Offers, as over REST and MCP.
 */
final class OfferPlacesAction
{
    /** Days until the answer is proposed for. */
    private const int DAYS = 14;

    /** @param  Closure(Records<int, Model>): list<int>  $ids  person ids of the selected rows */
    public static function make(Closure $ids): BulkAction
    {
        $action = BulkAction::make('offer_places');
        $people = null; // loaded once per request: every change in the dialog draws the preview again
        $selected = function () use ($action, $ids, &$people): Collection {
            $rows = $action->getSelectedRecords();

            return $people ??= Person::query()->whereKey($rows instanceof Records ? $ids($rows) : [])->orderBy('last_name')->orderBy('first_name')->orderBy('id')->get()->toBase();
        };
        $plan = fn (): ?array => self::plan($action->getRawData(), $selected());

        return $action->label(__('events.offer_many.label'))->icon('heroicon-o-gift')
            // The rows are people the person may see (the list limits them); the event is one it may edit.
            ->visible(fn () => Permissions::restriction('people') !== [] && Permissions::restriction('events', 'edit') !== [])
            ->modalDescription(fn (): string => Children::text('events.offer_many.hint'))
            ->fillForm(fn () => ['event_id' => count($events = self::events()) === 1 ? array_key_first($events) : null, 'until' => LocalTime::today()->addDays(self::DAYS)->toDateString()]
                + (count($events) === 1 ? ['role_key' => self::onlyRole(array_key_first($events))] : []))
            ->schema([
                Select::make('event_id')->label(__('admin.event.singular'))->placeholder(__('events.offer_many.choose_event'))->options(fn () => self::events())->searchable()->required()->live()
                    ->helperText(fn () => self::events() === [] ? __('events.offer_many.no_event') : null)
                    ->afterStateUpdated(fn (mixed $state, Set $set) => $set('role_key', self::onlyRole($state))),
                Select::make('role_key')->label(__('admin.event.role'))->placeholder(__('events.offer_many.choose_role'))->options(fn (Get $get) => EventRole::optionsOf(self::event($get('event_id'))?->id))->required()->live(),
                DatePicker::make('until')->label(__('admin.event.offer_until'))->required()->minDate(LocalTime::today()),
                Textarea::make('reason')->label(__('admin.finance.reason'))->required()->maxLength(250)->helperText(__('events.reason_hint')),
                View::make('filament.offer-preview')->viewData(fn () => ['plan' => $plan(), 'count' => $selected()->count()]),
                Checkbox::make('more_than_free')->label(fn () => ($p = $plan()) !== null ? __('events.offer_many.more_than_free', ['offers' => $p['offers'], 'free' => $p['free']]) : '')
                    ->helperText(__('events.offer_many.more_than_free_hint'))->visible(fn () => ($p = $plan()) !== null && Offers::tooMany($p))->accepted()->validationMessages(['accepted' => __('events.offer_many.more_than_free_needed')]),
            ])
            ->modalSubmitAction(fn (Action $action) => $action->label(fn () => trans_choice('events.offer_many.submit', $n = $plan()['offers'] ?? 0, ['count' => $n]))->disabled(fn () => ($plan()['offers'] ?? 0) === 0))
            ->action(function (array $data) use ($selected): void {
                $event = self::event($data['event_id'] ?? null);
                abort_if($event === null || Permissions::restriction('people') === [], 403);
                if ($selected()->count() > Offers::MAX) {
                    Notification::make()->title(__('events.offer_many.too_many', ['max' => Offers::MAX]))->danger()->send();

                    return;
                }
                [$role, $until, $reason] = array_map(fn (string $key) => is_string($data[$key] ?? null) ? $data[$key] : '', ['role_key', 'until', 'reason']);
                self::report(app(Offers::class)->offerAll($event, $role, $selected(), Carbon::parse($until, LocalTime::timezone())->endOfDay(), $reason, (bool) ($data['more_than_free'] ?? false)));
            })->deselectRecordsAfterCompletion();
    }

    /**
     * Events that places can be offered for and that the person may edit: id => title.
     *
     * @return array<int, string>
     */
    private static function events(): array
    {
        return self::open()->oldest('starts_at')->get()->mapWithKeys(fn (Event $e) => [$e->id => $e->title.' ('.$e->starts_at->isoFormat('L').')'])->all();
    }

    /** The event chosen, while places can be offered for it and the person may edit it. */
    private static function event(mixed $id): ?Event
    {
        return is_numeric($id) ? self::open()->with('roles')->find((int) $id) : null;
    }

    /** @return Builder<Event> */
    private static function open(): Builder
    {
        $own = Permissions::restriction('events', 'edit');

        return Event::query()->whereIn('status', Offers::STATUSES)->where('ends_at', '>', now())->when($own !== null, fn (Builder $q) => $q->whereKey($own ?? []));
    }

    /** The role of an event that has only one. */
    private static function onlyRole(mixed $event): ?string
    {
        $roles = EventRole::optionsOf(self::event($event)?->id);

        return count($roles) === 1 ? array_key_first($roles) : null;
    }

    /**
     * @param  array<array-key, mixed>  $data  what the dialog holds now
     * @param  Collection<int, Person>  $people
     * @return array{free: int|null, waiting: int, people: list<array{person: Person, reason: string|null}>, offers: int}|null
     */
    private static function plan(array $data, Collection $people): ?array
    {
        $event = self::event($data['event_id'] ?? null);
        $role = $event?->roles->firstWhere('role_key', $data['role_key'] ?? null);

        return $event === null || $role === null || $people->count() > Offers::MAX ? null : app(Offers::class)->plan($event, $role, $people);
    }

    /** @param  list<array{person: Person, offer: mixed, reason: string|null, mails: int}>  $results */
    private static function report(array $results): void
    {
        $offered = count(array_filter($results, fn (array $r) => $r['reason'] === null));
        $body = view('filament.offer-result', ['results' => collect($results)])->render();
        $note = Notification::make()->title(trans_choice('events.offer_many.done', $offered, ['count' => $offered]))->body(new HtmlString($body));
        // Everybody got an offer and a mail: a short message. Else it stays until it is closed, with the names.
        $all = collect($results)->every(fn (array $r) => $r['reason'] === null && $r['mails'] > 0);
        ($all ? $note->success() : ($offered > 0 ? $note->warning() : $note->danger())->persistent())->send();
    }
}

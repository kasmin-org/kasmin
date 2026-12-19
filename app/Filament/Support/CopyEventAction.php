<?php

namespace App\Filament\Support;

use App\Filament\Resources\Events\EventResource;
use App\Models\Event;
use App\Support\Auth\Permissions;
use App\Support\Events\TakeOver;
use App\Support\People\Children;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Components\Wizard\Step;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * "Copy" at an event and "Create event → use an existing event" (N11, S12): the new title and start, then – if wanted – who of the
 * participants comes along, role by role and by name. Nothing is made before the last button; the work is done by TakeOver, as over REST and
 * MCP.
 *
 * @phpstan-import-type Part from TakeOver
 * @phpstan-import-type Entry from TakeOver
 */
final class CopyEventAction
{
    /** "Copy" in the row of an event. */
    public static function ofRecord(): Action
    {
        return self::build(Action::make('copy')->label(__('admin.event.copy')), fn (?Event $record) => $record)
            ->fillForm(fn (Event $record): array => self::proposal($record));
    }

    /** In "Create event": the event is chosen first. */
    public static function ofList(): Action
    {
        return self::build(Action::make('from_event')->label(__('admin.event.from_event_choice')), null)->fillForm(['once' => (string) Str::ulid()]);
    }

    /** @param  (Closure(?Event): ?Event)|null  $record  the event of the row, null: it is chosen in the first step */
    private static function build(Action $copy, ?Closure $record): Action
    {
        $source = fn (): ?Event => $record !== null ? $record(($row = $copy->getRecord()) instanceof Event ? $row : null) : self::chosen($copy->getRawData()['event'] ?? null);

        return $copy->icon('heroicon-o-document-duplicate')->visible(fn (?Event $record): bool => EventResource::canCreate() && ($record === null || EventResource::canView($record)))->modalWidth('3xl')
            ->steps([
                Step::make(__('admin.event.singular'))->icon('heroicon-o-calendar-days')->schema([
                    ...($record === null ? [self::event()] : []),
                    TextInput::make('title')->label(__('admin.event.title'))->required()->maxLength(200),
                    DatePicker::make('starts_on')->label(__('admin.event.starts_at'))->required()->helperText(__('admin.event.copy_hint'))
                        ->live(onBlur: true)->afterStateUpdated(fn (Set $set) => self::nobody($set)), // another day, other ages
                    Hidden::make('once'),
                ]),
                Step::make(__('events.take_over.title'))->icon('heroicon-o-users')->visible(fn (): bool => self::offered($source()))->schema([
                    CheckboxList::make('roles')->label(__('events.take_over.roles'))->helperText(__('events.take_over.hint'))->options(fn (Get $get): array => self::roles($source(), $get('starts_on')))->live()
                        ->afterStateUpdated(fn (mixed $state, mixed $old, Get $get, Set $set) => self::chooseNew($source(), $get, $set, self::strings($state), self::strings($old))),
                    Group::make(fn (Get $get): array => self::names($source(), $get)),
                    Checkbox::make('confirm')->label(__('events.take_over.confirm'))->helperText(fn (): string => Children::text('events.take_over.confirm_hint'))->visible(fn (Get $get): bool => self::strings($get('roles')) !== []),
                ]),
            ])
            ->modalSubmitAction(fn (Action $action): Action => $action->label(function () use ($copy, $source): string { // the last button, not "Copy" itself
                $count = count(self::people($source(), $copy->getRawData()));

                return $count > 0 ? trans_choice('events.take_over.submit', $count, ['count' => $count]) : __('admin.event.create');
            }))
            ->action(function (array $data) use ($copy, $source): void {
                $event = $source();
                abort_if($event === null || ! EventResource::canCreate() || ! EventResource::canView($event), 403);
                $done = app(TakeOver::class)->copy($event, self::text($data['title'] ?? null), Carbon::parse(self::text($data['starts_on'] ?? null)), self::people($event, $data),
                    ($data['confirm'] ?? false) === true, self::text($data['once'] ?? null));
                if ($done['places'] + $done['waitlist'] > 0) {
                    Notification::make()->title(__('events.take_over.done', ['places' => $done['places'], 'waitlist' => $done['waitlist']]))
                        ->body($done['mails'] > 0 ? trans_choice('events.take_over.mails', $done['mails'], ['count' => $done['mails']]) : __('events.take_over.no_mails'))->success()->send();
                }
                $copy->redirect(EventResource::getUrl('edit', ['record' => $done['event']]));
            });
    }

    private static function event(): Select
    {
        $options = fn (?string $search = null): array => EventResource::getEloquentQuery()->when($search !== null, fn ($q) => $q->where('title', 'like', '%'.$search.'%'))
            ->latest('starts_at')->limit(30)->get()->mapWithKeys(fn (Event $e) => [$e->id => $e->title.' ('.$e->starts_at->isoFormat('L').')'])->all();

        return Select::make('event')->searchable()->label(__('admin.event.singular'))->placeholder(__('events.offer_many.choose_event'))->required()->live()->getSearchResultsUsing(fn (string $search): array => $options($search))->options(fn (): array => $options())
            ->getOptionLabelUsing(fn (mixed $value): ?string => self::chosen($value)?->title)
            ->afterStateUpdated(function (mixed $state, Set $set): void {
                foreach (($event = self::chosen($state)) !== null ? self::proposal($event) : [] as $field => $value) {
                    $set($field, $value);
                }
                self::nobody($set);
            });
    }

    /** @return array{title: string, starts_on: string, once: string} "Camp 2027" becomes "Camp 2028", a year later on the same weekday */
    private static function proposal(Event $event): array
    {
        $year = $event->starts_at->year;

        return ['title' => str_replace((string) $year, (string) ($year + 1), $event->title), 'starts_on' => $event->starts_at->copy()->addWeeks(52)->toDateString(), 'once' => (string) Str::ulid()];
    }

    private static function chosen(mixed $id): ?Event
    {
        return is_numeric($id) ? EventResource::getEloquentQuery()->find((int) $id) : null;
    }

    /** The registrations belong to who may edit the event; who only copies it gets the copy without people. */
    private static function offered(?Event $source): bool
    {
        return $source !== null && Permissions::currentEvent($source->id, 'edit') && TakeOver::possible($source);
    }

    private static function nobody(Set $set): void
    {
        $set('roles', []);
        $set('people', []);
    }

    /** @return array<string, string> role => its name and how many took part and waited */
    private static function roles(?Event $source, mixed $day): array
    {
        $options = [];
        foreach (self::plan($source, $day) as $part) {
            $waited = count(array_filter($part['entries'], fn (array $e): bool => $e['waited']));
            $options[$part['role']->role_key] = __('events.take_over.role', ['role' => $part['role']->label(), 'took' => count($part['entries']) - $waited, 'waited' => $waited]);
        }

        return $options;
    }

    /**
     * A role that was ticked just now: everybody whose age fits is ticked.
     *
     * @param  list<string>  $roles
     * @param  list<string>  $before
     */
    private static function chooseNew(?Event $source, Get $get, Set $set, array $roles, array $before): void
    {
        foreach (self::plan($source, $get('starts_on')) as $part) {
            if (in_array($part['role']->role_key, array_diff($roles, $before), true)) {
                $set('people.'.$part['role']->role_key, array_values(array_map(fn (array $e): string => (string) $e['participation']->id, array_filter($part['entries'], fn (array $e): bool => $e['result'] !== null))));
            }
        }
    }

    /** @return list<Component> for each role chosen its people to tick, and what becomes of them */
    private static function names(?Event $source, Get $get): array
    {
        $data = ['roles' => $get('roles'), 'people' => $get('people')];
        $sections = [];
        foreach (self::plan($source, $get('starts_on'), self::people($source, $data)) as $part) {
            $key = $part['role']->role_key;
            if (! in_array($key, self::strings($data['roles']), true)) {
                continue;
            }
            $open = array_values(array_filter($part['entries'], fn (array $e): bool => $e['reason'] === null || in_array($e['reason'], TakeOver::BY_CHOICE, true)));
            $sections[] = Section::make($part['role']->label())->key('take-over-'.$key)->compact()->schema([
                CheckboxList::make('people.'.$key)->hiddenLabel()->label($part['role']->label())->live()->bulkToggleable()->searchable(count($open) > 12)->columns(['md' => 2])
                    ->options(array_combine(array_map(fn (array $e): int => $e['participation']->id, $open), array_map(self::name(...), $open)))
                    ->descriptions(array_filter(array_combine(array_map(fn (array $e): int => $e['participation']->id, $open), array_map(fn (array $e): ?string => self::note($e, $part), $open)), is_string(...))),
                View::make('filament.events.take-over')->viewData(['part' => $part]),
            ]);
        }

        return $sections;
    }

    /** @param  Entry  $entry */
    private static function name(array $entry): string
    {
        return $entry['person']->fullName().($entry['age'] !== null ? ', '.trans_choice('events.take_over.years', $entry['age'], ['count' => $entry['age']]) : '');
    }

    /**
     * What has to be known of a person before it is ticked: waited since when, does not fit the ages of the role.
     *
     * @param  Entry  $entry
     * @param  Part  $part
     */
    private static function note(array $entry, array $part): ?string
    {
        $notes = [];
        if ($entry['reason'] !== null) {
            $notes[] = __('events.take_over.reasons.'.$entry['reason'], ['min' => $part['role']->min_age ?? 0, 'max' => $part['role']->max_age ?? '…']);
        }
        if ($entry['waited']) {
            $notes[] = __('events.take_over.waited', ['date' => $entry['participation']->registered_at->isoFormat('L')]);
        }

        return $notes === [] ? null : implode(' · ', $notes);
    }

    /**
     * The registrations ticked in the roles chosen.
     *
     * @param  array<array-key, mixed>  $data
     * @return list<int>
     */
    private static function people(?Event $source, array $data): array
    {
        $people = is_array($data['people'] ?? null) ? $data['people'] : [];

        return ! self::offered($source) ? [] : array_map(intval(...), array_merge(...array_map(fn (string $role): array => self::strings($people[$role] ?? null), self::strings($data['roles'] ?? null))));
    }

    /**
     * @param  list<int>|null  $chosen
     * @return list<Part>
     */
    private static function plan(?Event $source, mixed $day, ?array $chosen = null): array
    {
        $start = is_string($day) && $day !== '' && validator(['day' => $day], ['day' => 'date'])->passes() ? Carbon::parse($day) : null;

        return $source === null || $start === null ? [] : app(TakeOver::class)->plan($source, $start, $chosen);
    }

    /** @return list<string> */
    private static function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_map(strval(...), array_filter($value, is_scalar(...)))) : [];
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}

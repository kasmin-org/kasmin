<?php

namespace App\Filament\Support;

use App\Filament\Pages\DeferralsPage;
use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Filament\Resources\Events\EventResource;
use App\Models\Account;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\EventRecurrence;
use App\Models\Person;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\Money;
use App\Support\Auth\Permissions;
use App\Support\Calendar\RecurrenceRule;
use App\Support\Calendar\Recurrences;
use App\Support\Events\Cancellation;
use App\Support\Finance\Reminders;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Text;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * The actions of recurring dates (V14) on the page of an event and on the page of its recurrence: repeat, save for other
 * dates, change the rule, make single events, cancel a date and let it take place after all.
 */
final class RecurrenceActions
{
    /** @return list<Action> for the page of an event */
    public static function forEvent(EditRecord $page): array
    {
        $event = fn (): Event => self::event($page->getRecord());

        return [
            Action::make('recurrence')->label(__('calendar.recurrence.open'))->icon('heroicon-o-arrow-path')->color('gray')
                ->visible(fn () => $event()->getAttribute('recurrence_id') !== null)
                ->url(fn () => EventResource::getUrl('recurrence', ['record' => $event()])),
            self::repeat($event),
            self::apply($page, $event),
            self::cancel($event),
            self::reinstate($event),
        ];
    }

    /** @param  \Closure(): Event  $event */
    private static function repeat(\Closure $event): Action
    {
        return Action::make('repeat')->label(__('calendar.recurrence.repeat'))->icon('heroicon-o-arrow-path')->color('gray')
            ->visible(fn () => $event()->getAttribute('recurrence_id') === null && EventResource::canCreate() && EventResource::canEdit($event()))
            ->modalDescription(__('calendar.recurrence.repeat_hint'))->modalWidth('2xl')
            ->fillForm(fn () => self::defaults($event()->starts_at))
            ->schema(fn () => [...self::ruleFields(), self::preview(fn () => $event()->starts_at)])
            ->action(function (array $data) use ($event) {
                $recurrence = app(Recurrences::class)->create($event(), self::rule($data));
                $count = max(0, $recurrence->events()->count() - 1);
                Notification::make()->title(trans_choice('calendar.recurrence.created', $count, ['count' => $count]))->success()->send();
            });
    }

    /**
     * Saves the date and carries the changes – or all details – over to the following or all dates.
     *
     * @param  \Closure(): Event  $event
     */
    private static function apply(EditRecord $page, \Closure $event): Action
    {
        return Action::make('apply_recurrence')->label(__('calendar.recurrence.apply'))->icon('heroicon-o-document-duplicate')->color('gray')
            ->visible(fn () => $event()->getAttribute('recurrence_id') !== null && EventResource::canEdit($event()))
            ->modalDescription(__('calendar.recurrence.apply_hint'))
            ->schema([
                Radio::make('scope')->label(__('calendar.recurrence.scope'))->options(__('calendar.recurrence.scopes'))->default('following')->required(),
                Radio::make('what')->label(__('calendar.recurrence.what'))->options(__('calendar.recurrence.whats'))->default('changed')->required(),
                Toggle::make('configuration')->label(__('calendar.recurrence.configuration'))->helperText(__('calendar.recurrence.configuration_hint')),
            ])
            ->action(function (array $data) use ($page, $event) {
                $before = $event()->getAttributes();
                $page->save(shouldRedirect: false, shouldSendSavedNotification: false);
                $record = $event()->refresh();
                $changed = [];
                foreach ($record->getAttributes() as $key => $value) {
                    if ($key !== 'updated_at' && ($before[$key] ?? null) != $value) {
                        $changed[] = (string) $key;
                    }
                }
                if (array_intersect($changed, ['starts_at', 'ends_at']) !== []) {
                    $changed[] = 'time';
                }
                $fields = ($data['what'] ?? 'changed') === 'all' ? ['*'] : $changed;
                $result = app(Recurrences::class)->apply($record, (string) $data['scope'], $fields, (bool) ($data['configuration'] ?? false));
                self::report($result['changed'], [...$result['skipped'], ...$result['configuration_kept']]);
            });
    }

    /**
     * Cancelling (feedback round 02e): the dialog names the consequences with the real numbers, the button says how many mails
     * go out ("Yes, cancel the event and send 38 e-mails"), and it is only active once the confirmation word is typed – the
     * field checks it on the server as well.
     *
     * The numbers are counted once, when the dialog opens, and kept in the arguments of the mounted action (package 09): the
     * confirmation field is live, and every keystroke renders the dialog again – with several hundred registrations counting
     * the mails and letters each time would make typing slow. The action itself counts again when it sends.
     *
     * @param  \Closure(): Event  $event
     */
    private static function cancel(\Closure $event): Action
    {
        $cancel = Action::make('cancel_event');
        $counted = null; // within the request that opens the dialog
        $consequences = function () use ($cancel, $event, &$counted): array {
            $kept = $cancel->getArguments()['consequences'] ?? null;

            return is_array($kept) ? self::numbers($kept) : $counted ??= app(Cancellation::class)->consequences($event());
        };
        $typed = fn (Action $cancel): bool => self::confirmed((string) ($cancel->getRawData()['confirm'] ?? ''));
        // Without the toggle (nobody to tell) nothing is sent anyway.
        $notify = fn (Action $cancel): bool => (bool) ($cancel->getRawData()['notify'] ?? true);

        return $cancel->label(fn () => __($event()->getAttribute('recurrence_id') !== null ? 'calendar.recurrence.cancel' : 'calendar.recurrence.cancel_event'))
            ->icon('heroicon-o-x-circle')->color('danger')->requiresConfirmation()
            ->visible(fn () => ! $event()->is_template && $event()->status !== 'cancelled' && self::mayEdit($event()))
            ->beforeFormFilled(fn (HasActions $livewire) => $livewire->mergeMountedActionArguments(['consequences' => $consequences()]))
            ->modalHeading(fn () => __('calendar.recurrence.cancel_heading', ['event' => $event()->title]))
            ->modalDescription(function () use ($consequences) {
                $c = $consequences();

                return __('calendar.recurrence.cancel_hint').' '.self::consequenceText($c);
            })
            // 0.42 (Q36): "Book deposits into the result now?" – the deposits deferred for the event with a tick each (finance:
            // edit); the others stay deferred and held.
            ->schema(function () use ($event, $consequences) {
                $c = $consequences();
                $fields = self::depositFields($event());
                if ($c['mails'] + $c['letters'] > 0) {
                    $fields[] = Toggle::make('notify')->label(__('calendar.recurrence.cancel_notify'))->helperText(__('calendar.recurrence.cancel_notify_hint'))->default(true)->live();
                }
                // Review 0.35, K2: also cancel the registrations and the open invoices (with a credit note); off by default.
                if ($c['registrations'] + $c['open_invoices'] > 0) {
                    $allowed = $c['open_invoices'] === 0 || Permissions::current('finance', 'edit');
                    $fields[] = Toggle::make('cancel_registrations')->label(__('calendar.recurrence.cancel_with_registrations'))->default(false)->disabled(! $allowed)
                        ->helperText(__('calendar.recurrence.cancel_with_registrations_hint').($allowed ? '' : ' '.__('calendar.recurrence.cancel_with_registrations_no_right')));
                }
                $fields[] = TextInput::make('confirm')->label(__('calendar.recurrence.cancel_confirm', ['word' => __('calendar.recurrence.cancel_word')]))
                    ->validationAttribute(__('calendar.recurrence.cancel_word'))->required()->live(debounce: 250)->autocomplete(false)
                    ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                        if (! self::confirmed((string) $value)) {
                            $fail(__('calendar.recurrence.cancel_confirm_wrong', ['word' => __('calendar.recurrence.cancel_word')]));
                        }
                    });

                return $fields;
            })
            ->modalSubmitAction(fn (Action $action) => $action
                ->label(function () use ($consequences, $cancel, $notify) {
                    $c = $consequences();

                    return self::buttonLabel($notify($cancel) ? $c['mails'] : 0, $notify($cancel) ? $c['letters'] : 0);
                })
                ->disabled(fn () => ! $typed($cancel)))
            ->action(function (array $data) use ($event) {
                abort_unless(self::mayEdit($event()), 403);
                $keys = DeferralsPage::canEdit() ? array_values(array_map(strval(...), (array) ($data['deposits'] ?? []))) : [];
                $person = auth()->user();
                $withRegistrations = (bool) ($data['cancel_registrations'] ?? false);
                // The open invoices are cancelled with them: Finance: edit, checked here as well (the toggle is disabled without).
                abort_if($withRegistrations && Reminders::heldFor($event()) > 0 && ! Permissions::current('finance', 'edit'), 403);
                $done = CostCenterResource::attempt(fn () => app(Cancellation::class)->cancel($event(), $keys, $data['date'] ?? null, (string) ($data['reason'] ?? ''),
                    $person instanceof Person ? $person : null, notify: (bool) ($data['notify'] ?? true), cancelRegistrations: $withRegistrations));
                if ($done !== null) {
                    $sent = $done['mails'] + $done['letters'] > 0 ? trans_choice('calendar.recurrence.cancel_sent', $done['mails'], ['count' => $done['mails']])
                        .($done['letters'] > 0 ? ' '.trans_choice('calendar.recurrence.cancel_letters_queued', $done['letters'], ['count' => $done['letters']]) : '') : null;
                    $parts = array_filter([$sent,
                        $done['registrations_cancelled'] > 0 ? trans_choice('calendar.recurrence.cancel_registrations_done', $done['registrations_cancelled'], ['count' => $done['registrations_cancelled']]) : null,
                        $done['invoices_cancelled'] > 0 ? trans_choice('calendar.recurrence.cancel_invoices_done', $done['invoices_cancelled'], ['count' => $done['invoices_cancelled']]) : null,
                        $done['held'] ? (string) __('calendar.recurrence.deposits_held') : null], fn (?string $part) => $part !== null);
                    $body = implode(' ', $parts);
                    Notification::make()->title(__('calendar.recurrence.cancelled_done'))->body($body !== '' ? $body : null)->success()->send();
                }
            });
    }

    /**
     * The numbers kept in the arguments of the dialog, as consequences() gives them.
     *
     * @param  array<mixed>  $kept
     * @return array{registrations: int, mails: int, letters: int, open_invoices: int}
     */
    private static function numbers(array $kept): array
    {
        $int = fn (string $key): int => is_numeric($kept[$key] ?? null) ? (int) $kept[$key] : 0;

        return ['registrations' => $int('registrations'), 'mails' => $int('mails'), 'letters' => $int('letters'), 'open_invoices' => $int('open_invoices')];
    }

    /** Whether the confirmation word was typed (case and spaces around it do not matter). */
    public static function confirmed(string $typed): bool
    {
        return mb_strtolower(trim($typed)) === mb_strtolower((string) __('calendar.recurrence.cancel_word'));
    }

    /** "Yes, cancel the event and send 38 e-mails" – or without mails, or with letters as well. */
    public static function buttonLabel(int $mails, int $letters): string
    {
        if ($mails === 0 && $letters === 0) {
            return (string) __('calendar.recurrence.cancel_submit_silent');
        }
        if ($letters === 0) {
            return trans_choice('calendar.recurrence.cancel_submit', $mails, ['count' => $mails]);
        }

        return trans_choice('calendar.recurrence.cancel_submit_letters', $letters, ['count' => $letters, 'mails' => trans_choice('calendar.recurrence.cancel_mails', $mails, ['count' => $mails])]);
    }

    /**
     * The consequences in words, with the numbers.
     *
     * @param  array{registrations: int, mails: int, letters: int, open_invoices: int}  $c
     */
    private static function consequenceText(array $c): string
    {
        $text = [];
        if ($c['registrations'] > 0) {
            $text[] = trans_choice('calendar.recurrence.cancel_registrations', $c['registrations'], ['count' => $c['registrations']]);
            $text[] = $c['mails'] + $c['letters'] > 0
                ? trans_choice('calendar.recurrence.cancel_notices', $c['mails'] + $c['letters'], ['count' => $c['mails'] + $c['letters']])
                : (string) __('calendar.recurrence.cancel_no_notices');
        }
        if ($c['open_invoices'] > 0) {
            $text[] = trans_choice('calendar.recurrence.cancel_invoices', $c['open_invoices'], ['count' => $c['open_invoices']]);
        }

        return implode(' ', $text);
    }

    /**
     * The deposits of the event for the dialog of cancelling: a list with ticks, the day and the reason of the booking – or
     * only a hint for somebody without Finance: edit.
     *
     * @return list<Component|Field>
     */
    private static function depositFields(Event $event): array
    {
        $options = self::depositOptions($event);
        if ($options === []) {
            return [];
        }
        if (! DeferralsPage::canEdit()) {
            return [Text::make(__('calendar.recurrence.deposits_no_right', ['list' => implode('; ', $options)]))];
        }
        $ticked = fn ($get) => filled($get('deposits'));

        return [
            CheckboxList::make('deposits')->label(__('calendar.recurrence.deposits'))->helperText(__('calendar.recurrence.deposits_hint'))->options($options)->live(),
            BookingDate::make('date', __('accounting.deferrals.date'))->default(LocalTime::today())->visible($ticked)->required($ticked),
            TextInput::make('reason')->label(__('accounting.deferrals.reason'))->maxLength(200)->default(__('calendar.recurrence.deposits_reason', ['event' => mb_substr($event->title, 0, 150)]))
                ->visible($ticked)->required($ticked),
        ];
    }

    /**
     * The deposits deferred for the event as the dialog lists them: key => "Prepaid expenses → Accommodation (Summer camp): 1,000.00".
     *
     * @return array<string, string>
     */
    public static function depositOptions(Event $event): array
    {
        $deposits = app(Cancellation::class)->deposits($event);
        if ($deposits === []) {
            return [];
        }
        $accounts = Account::query()->whereIn('id', array_merge(array_column($deposits, 'deferral_id'), array_column($deposits, 'account_id')))->pluck('name', 'id');
        $centers = CostCenter::query()->pluck('name', 'id');
        $options = [];
        foreach ($deposits as $d) {
            $options[$d['key']] = $accounts[$d['deferral_id']].' → '.$accounts[$d['account_id']].($d['cost_center_id'] !== null && Accounting::costCenters() ? ' ('.$centers[$d['cost_center_id']].')' : '')
                .': '.Money::format(abs($d['balance']));
        }

        return $options;
    }

    /** @param  \Closure(): Event  $event */
    private static function reinstate(\Closure $event): Action
    {
        return Action::make('reinstate_event')->label(__('calendar.recurrence.reinstate'))->icon('heroicon-o-arrow-uturn-left')->color('gray')
            ->visible(fn () => $event()->status === 'cancelled' && self::mayEdit($event()))
            ->schema([Select::make('status')->label(__('admin.event.status'))->options(collect(__('events.event_status'))->except('cancelled')->all())->default('announced')->required()])
            ->modalDescription(__('calendar.recurrence.reinstate_hint'))
            ->action(function (array $data) use ($event) {
                abort_unless(self::mayEdit($event()), 403);
                try {
                    app(Cancellation::class)->reinstate($event(), (string) $data['status']); // 88B: with an audit entry
                } catch (ValidationException $e) {
                    Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();

                    return;
                }
                Notification::make()->title(__('calendar.recurrence.reinstated', ['status' => __('events.event_status.'.$data['status'])]))->success()->send();
            });
    }

    /**
     * @param  \Closure(): EventRecurrence  $recurrence
     * @param  \Closure(): Event  $first  the date the change is offered from
     */
    public static function change(\Closure $recurrence, \Closure $first): Action
    {
        return Action::make('change_rule')->label(__('calendar.recurrence.change'))->icon('heroicon-o-adjustments-horizontal')
            ->modalDescription(__('calendar.recurrence.change_hint'))->modalWidth('2xl')
            ->fillForm(fn () => ['from' => $first()->starts_at->toDateString()] + self::defaults(Carbon::parse($recurrence()->starts_on), $recurrence()))
            ->schema(fn () => [
                DatePicker::make('from')->label(__('calendar.recurrence.from'))->required()->live(),
                ...self::ruleFields(),
                Text::make(function ($get) use ($recurrence) {
                    try {
                        $plan = app(Recurrences::class)->change($recurrence(), self::rule($get), Carbon::parse((string) $get('from')), dryRun: true);
                    } catch (\Throwable) {
                        return ''; // not complete yet
                    }

                    return self::changes($plan);
                }),
            ])
            ->action(function (array $data) use ($recurrence) {
                $plan = app(Recurrences::class)->change($recurrence(), self::rule($data), Carbon::parse((string) $data['from']));
                Notification::make()->title(__('calendar.recurrence.title'))->body(self::changes($plan))->success()->send();
            });
    }

    /** @param  \Closure(): EventRecurrence  $recurrence */
    public static function dissolve(\Closure $recurrence, string $redirect): Action
    {
        return Action::make('dissolve')->label(__('calendar.recurrence.dissolve'))->icon('heroicon-o-scissors')->color('gray')->requiresConfirmation()
            ->modalDescription(__('calendar.recurrence.dissolve_hint'))
            ->action(function ($livewire) use ($recurrence, $redirect) {
                app(Recurrences::class)->dissolve($recurrence());
                Notification::make()->title(__('calendar.recurrence.dissolved'))->success()->send();
                $livewire->redirect($redirect);
            });
    }

    /**
     * The fields of a rule; the defaults (fillForm) follow the first day.
     *
     * @return list<Component|Field>
     */
    public static function ruleFields(): array
    {
        $weekly = fn ($get) => $get('frequency') === 'weekly';
        $monthly = fn ($get) => $get('frequency') === 'monthly';
        $byWeekday = fn ($get) => $get('frequency') === 'monthly' && $get('monthly_by') !== 'day';

        return [
            Select::make('frequency')->label(__('calendar.recurrence.frequency'))->options(__('calendar.recurrence.frequencies'))->required()->live(),
            TextInput::make('interval')->label(__('calendar.recurrence.interval'))->numeric()->integer()->minValue(1)->maxValue(99)->required()->live(onBlur: true)
                ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('calendar.recurrence.interval_hint')),
            CheckboxList::make('weekdays')->label(__('calendar.recurrence.weekdays_label'))->options(__('calendar.weekdays'))->columns(['sm' => 4])->visible($weekly)->required($weekly)->live(),
            Radio::make('monthly_by')->label(__('calendar.recurrence.monthly_by'))->options(__('calendar.recurrence.monthly_by_options'))->visible($monthly)->required($monthly)->live(),
            TextInput::make('month_day')->label(__('calendar.recurrence.month_day'))->numeric()->integer()->minValue(1)->maxValue(31)
                ->visible(fn ($get) => $monthly($get) && $get('monthly_by') === 'day')->required(fn ($get) => $monthly($get) && $get('monthly_by') === 'day')->live(onBlur: true),
            Select::make('week_of_month')->label(__('calendar.recurrence.week_of_month'))->options(__('calendar.positions'))->visible($byWeekday)->required($byWeekday)->live(),
            Select::make('weekday')->label(__('calendar.recurrence.weekday'))->options(__('calendar.weekdays'))->visible($byWeekday)->required($byWeekday)->live(),
            Radio::make('end')->label(__('calendar.recurrence.end'))->options(__('calendar.recurrence.ends'))->required()->inline()->live(),
            DatePicker::make('until')->label(__('calendar.recurrence.until'))->visible(fn ($get) => $get('end') === 'until')->required(fn ($get) => $get('end') === 'until')->live(),
            TextInput::make('count')->label(__('calendar.recurrence.count'))->numeric()->integer()->minValue(1)->maxValue(RecurrenceRule::MAX_DATES)
                ->visible(fn ($get) => $get('end') === 'count')->required(fn ($get) => $get('end') === 'count')->live(onBlur: true),
        ];
    }

    /** @param  \Closure(): Carbon  $first */
    private static function preview(\Closure $first): Text
    {
        return Text::make(function ($get) use ($first) {
            try {
                $dates = RecurrenceRule::fromInput(self::rule($get), $first())->dates();
            } catch (ValidationException) {
                return '';
            }
            if (count($dates) < 2) {
                return (string) __('calendar.recurrence.preview_none');
            }
            $shown = array_map(fn (CarbonImmutable $d) => $d->isoFormat('dd L'), array_slice($dates, 0, 12));

            return __('calendar.recurrence.preview').' ('.count($dates).'): '.implode(' · ', $shown).(count($dates) > 12 ? ' '.__('calendar.recurrence.preview_more', ['count' => count($dates) - 12]) : '');
        });
    }

    /** @return array<string, mixed> the fields of a rule as defaults: weekly on the weekday of the first day, or the stored rule */
    private static function defaults(Carbon $first, ?EventRecurrence $recurrence = null): array
    {
        $rule = $recurrence?->rule();
        $position = (int) ceil($first->day / 7);

        return [
            'frequency' => $rule->frequency ?? 'weekly', 'interval' => $rule->interval ?? 1, 'weekdays' => $rule !== null && $rule->weekdays !== [] ? $rule->weekdays : [$first->dayOfWeekIso],
            'monthly_by' => $rule->monthlyBy ?? 'weekday', 'month_day' => $rule->monthDay ?? $first->day, 'week_of_month' => $rule->weekOfMonth ?? ($position > 4 ? -1 : $position),
            'weekday' => $rule->weekday ?? $first->dayOfWeekIso, 'end' => $rule?->count !== null ? 'count' : 'until',
            'until' => $rule?->until?->toDateString() ?? $first->copy()->addMonths(3)->toDateString(), 'count' => $rule->count ?? 10,
        ];
    }

    /**
     * The rule from the fields of a form (an array of data, or the $get of a live form).
     *
     * @param  array<string, mixed>|callable  $data
     * @return array<string, mixed>
     */
    public static function rule(array|callable $data): array
    {
        $value = fn (string $key) => is_array($data) ? ($data[$key] ?? null) : $data($key);
        $end = $value('end');

        return [
            'frequency' => $value('frequency'), 'interval' => $value('interval'), 'weekdays' => (array) ($value('weekdays') ?? []),
            'monthly_by' => $value('monthly_by'), 'month_day' => $value('month_day'), 'week_of_month' => $value('week_of_month'), 'weekday' => $value('weekday'),
            'until' => $end === 'until' ? $value('until') : null, 'count' => $end === 'count' ? $value('count') : null,
        ];
    }

    /**
     * @param  list<string>  $changed
     * @param  list<array{date: string, title: string, reason: string}>  $skipped
     */
    private static function report(array $changed, array $skipped): void
    {
        $body = $skipped !== [] ? (string) __('calendar.recurrence.skipped_list', ['list' => implode('; ', array_map(fn (array $s) => Carbon::parse($s['date'])->isoFormat('L').' ('.$s['reason'].')', $skipped))]) : null;
        Notification::make()->title(trans_choice('calendar.recurrence.applied', count($changed), ['count' => count($changed)]))->body($body)->success()->send();
    }

    /** @param  array{added: list<string>, removed: list<string>, kept: list<array{date: string, title: string, reason: string}>}  $plan */
    private static function changes(array $plan): string
    {
        $days = fn (array $list) => $list === [] ? '–' : implode(', ', array_map(fn (string $d) => Carbon::parse($d)->isoFormat('L'), $list));

        return (string) __('calendar.recurrence.changed', [
            'added' => $days($plan['added']), 'removed' => $days($plan['removed']),
            'kept' => $plan['kept'] === [] ? '–' : implode(', ', array_map(fn (array $k) => Carbon::parse($k['date'])->isoFormat('L').' ('.$k['reason'].')', $plan['kept'])),
        ]);
    }

    /**
     * Whether the logged-in person may change the event itself (Events: edit, also for the own events). EventResource::canEdit
     * also lets finance roles in for the prices; the status of the event is not theirs.
     */
    private static function mayEdit(Event $event): bool
    {
        return Permissions::currentEvent($event->id, 'edit');
    }

    private static function event(mixed $record): Event
    {
        return $record instanceof Event ? $record : throw new \LogicException('Not an event');
    }
}

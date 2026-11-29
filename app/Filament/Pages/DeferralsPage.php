<?php

namespace App\Filament\Pages;

use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Filament\Support\BookingDate;
use App\Filament\Support\InArea;
use App\Models\Event;
use App\Models\User;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\Deferrals;
use App\Support\Auth\Permissions;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Deposits for later events (0.33): what is deferred per event – on "Prepaid expenses" and "Deferred income" – with the
 * day Kasmin moves it into the period of the event. An event that is cancelled is held (Kasmin no longer moves it), and
 * what is lost is booked into the result by hand. Finance: view; holding and booking need Finance: edit.
 */
class DeferralsPage extends Page
{
    use InArea;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?string $slug = 'accounting/deposits';

    protected string $view = 'filament.accounting.deferrals';

    public static function getNavigationLabel(): string
    {
        return __('accounting.deferrals.page');
    }

    public function getTitle(): string
    {
        return __('accounting.deferrals.title');
    }

    public static function canAccess(): bool
    {
        return Accounting::used() && Permissions::current('finance');
    }

    public static function canEdit(): bool
    {
        $user = auth()->user();

        return $user instanceof User && Permissions::allows($user, 'finance', 'edit');
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['rows' => app(Deferrals::class)->overview(), 'edit' => self::canEdit()];
    }

    public function holdAction(): Action
    {
        return Action::make('hold')->label(fn (array $arguments) => $this->event($arguments)->deferrals_held ? __('accounting.deferrals.resume') : __('accounting.deferrals.hold'))
            ->color('gray')->size('sm')->requiresConfirmation()->visible(fn () => self::canEdit())
            ->modalDescription(fn (array $arguments) => $this->event($arguments)->deferrals_held ? __('accounting.deferrals.resume_hint') : __('accounting.deferrals.hold_hint'))
            ->action(function (array $arguments) {
                $event = $this->event($arguments);
                app(Deferrals::class)->hold($event, ! $event->deferrals_held);
                Notification::make()->title($event->deferrals_held ? __('accounting.deferrals.held_done') : __('accounting.deferrals.resumed_done'))->success()->send();
            });
    }

    public function writeOffAction(): Action
    {
        return Action::make('writeOff')->label(__('accounting.deferrals.write_off'))->color('danger')->size('sm')->visible(fn () => self::canEdit())
            ->modalDescription(__('accounting.deferrals.write_off_hint'))
            ->schema([
                BookingDate::make('date', __('accounting.deferrals.date'))->required()->default(now()),
                TextInput::make('reason')->label(__('accounting.deferrals.reason'))->required()->maxLength(200),
            ])
            ->action(function (array $arguments, array $data) {
                $done = CostCenterResource::attempt(fn () => app(Deferrals::class)->writeOff($this->event($arguments), $data['date'], (string) $data['reason'], $this->user()));
                if ($done !== null) {
                    Notification::make()->title(__('accounting.deferrals.written_off'))->success()->send();
                }
            });
    }

    /** @param  array<string, mixed>  $arguments */
    private function event(array $arguments): Event
    {
        return Event::query()->findOrFail((int) ($arguments['event'] ?? 0));
    }

    private function user(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }
}

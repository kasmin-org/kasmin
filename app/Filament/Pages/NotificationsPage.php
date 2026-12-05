<?php

namespace App\Filament\Pages;

use App\Models\NotificationEvent;
use App\Models\NotificationSubscription;
use App\Models\Person;
use App\Support\Auth\Permissions;
use App\Support\Finance\BankImportNotice;
use App\Support\Mail\Notifier;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Notifications of the logged-in person: which topics at once or as a digest (NT01), and the latest ones (NT05). Only
 * topics the person has the rights for.
 */
class NotificationsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBell;

    protected static ?string $slug = 'notifications';

    protected string $view = 'filament.pages.notifications';

    /** @var array<string, string> */
    public array $choices = [];

    /** In the user menu (top right), not in an area (B11). */
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getNavigationLabel(): string
    {
        return __('mail.notifications');
    }

    public function getTitle(): string
    {
        return __('mail.notifications');
    }

    public static function canAccess(): bool
    {
        $person = auth()->user();

        return $person instanceof Person && NotificationSubscription::topicsFor($person) !== [];
    }

    public function mount(): void
    {
        $person = $this->user();
        Notifier::unread($person)->update(['read_at' => now()]); // seen here as at the bell (0.46)
        $chosen = NotificationSubscription::query()->where('person_id', $person->id)->pluck('frequency', 'topic');
        foreach (NotificationSubscription::topicsFor($person) as $topic) {
            $this->choices[$topic] = (string) ($chosen[$topic] ?? ($person->isAdministrator() ? NotificationSubscription::ADMINISTRATOR_DEFAULTS[$topic] ?? 'off' : 'off'));
        }
    }

    public function save(): void
    {
        $person = $this->user();
        foreach (NotificationSubscription::topicsFor($person) as $topic) {
            $frequency = $this->choices[$topic] ?? 'off';
            if (! in_array($frequency, NotificationSubscription::FREQUENCIES, true)) {
                continue;
            }
            $subscription = NotificationSubscription::query()->firstOrNew(['person_id' => $person->id, 'topic' => $topic]);
            // A digest starts now, not with everything from before.
            $subscription->fill(['frequency' => $frequency, 'last_sent_at' => $subscription->last_sent_at ?? now()])->save();
        }
        Notification::make()->title(__('admin.settings.saved'))->success()->send();
    }

    /** "Done" at an entry of an incomplete bank import (65B): removes the person's own entry. */
    public function dismiss(int $id): void
    {
        BankImportNotice::dismiss($this->user(), $id);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $topics = NotificationSubscription::topicsFor($this->user());

        // The topics of the person and what is for this person only (0.46: a letters PDF is ready); never those of others.
        $person = $this->user();
        $latest = NotificationEvent::query()->where(fn ($q) => $q->where(fn ($q) => $q->whereIn('topic', $topics)->whereNull('person_id'))->orWhere('person_id', $person->id));

        return ['topics' => $topics, 'latest' => $latest->latest('id')->limit(50)->get()->filter(fn (NotificationEvent $e) => Notifier::mayRead($this->user(), $e))->values(),
            'mayOpen' => fn (?string $url) => $url !== null && $url !== '' && self::mayOpen($url)];
    }

    /** A link to the page of an event is only shown to people who may open that page (it needs the right to change). */
    public static function mayOpen(string $url): bool
    {
        return preg_match('~/admin/events/(\d+)/edit~', $url, $m) !== 1 || Permissions::currentEvent((int) $m[1], 'edit');
    }

    private function user(): Person
    {
        $person = auth()->user();
        abort_unless($person instanceof Person, 403);

        return $person;
    }
}

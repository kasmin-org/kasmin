<?php

namespace App\Livewire;

use App\Models\Person;
use App\Models\SystemNotification;
use App\Support\System\SystemNotifications;
use App\Support\System\SystemStatus;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Pops up open system notifications for administrators in the admin interface until they are dismissed.
 * The checks also run here (at most every five minutes), so a missing cron job is noticed without the scheduler.
 *
 * Each card has a button that names its goal (NotificationTargets). On the dashboard a line says how many dismissed
 * notifications are still open; "show" lists them, dimmed, each with "Show again" – only for the person itself.
 */
class SystemNotificationsPopup extends Component
{
    /** Shown on the dashboard: with the line about the dismissed notifications. */
    public bool $dashboard = false;

    /** In a block of the dashboard: says so when nothing is open. */
    public bool $inBlock = false;

    /** The dismissed notifications are listed (dashboard). */
    public bool $showHidden = false;

    public function dismiss(int $id): void
    {
        $person = auth()->user();
        if ($person instanceof Person) {
            app(SystemNotifications::class)->dismiss(SystemNotification::query()->findOrFail($id), $person);
        }
    }

    /** "Show again" – a normal card again, for this person only. */
    public function restore(int $id): void
    {
        $person = auth()->user();
        if ($person instanceof Person) {
            app(SystemNotifications::class)->restore(SystemNotification::query()->findOrFail($id), $person);
        }
    }

    public function toggleHidden(): void
    {
        $this->showHidden = ! $this->showHidden;
    }

    /** The page has dealt with the cause of a notification without being loaded again (saving the key): only shows what is left. */
    #[On('system-notifications-changed')]
    public function refresh(): void {}

    public function render(): View
    {
        $person = auth()->user();
        $items = $hidden = collect();
        if ($person instanceof Person) {
            $service = app(SystemNotifications::class);
            if ($service->administrators()->contains('id', $person->id)) {
                Cache::remember('kasmin.system_check', now()->addMinutes(5), function () use ($service) {
                    app(SystemStatus::class)->notify($service);

                    return true;
                });
                $items = $service->openFor($person);
                $hidden = $this->dashboard ? $service->hiddenFor($person) : collect();
            }
        }

        return view('livewire.system-notifications-popup', ['items' => $items, 'hidden' => $hidden]);
    }
}

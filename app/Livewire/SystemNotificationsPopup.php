<?php

namespace App\Livewire;

use App\Models\Person;
use App\Models\SystemNotification;
use App\Support\System\SystemNotifications;
use App\Support\System\SystemStatus;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Pops up open system notifications for administrators in the admin interface until they are dismissed (SN01).
 * The checks also run here (at most every five minutes), so a missing cron job is noticed without the scheduler.
 */
class SystemNotificationsPopup extends Component
{
    public function dismiss(int $id): void
    {
        $person = auth()->user();
        if ($person instanceof Person) {
            app(SystemNotifications::class)->dismiss(SystemNotification::query()->findOrFail($id), $person);
        }
    }

    public function render(): View
    {
        $person = auth()->user();
        $items = collect();
        if ($person instanceof Person) {
            $service = app(SystemNotifications::class);
            if ($service->administrators()->contains('id', $person->id)) {
                Cache::remember('kasmin.system_check', now()->addMinutes(5), function () use ($service) {
                    app(SystemStatus::class)->notify($service);

                    return true;
                });
                $items = $service->openFor($person);
            }
        }

        return view('livewire.system-notifications-popup', ['items' => $items]);
    }
}

<?php

namespace App\Livewire;

use App\Filament\Pages\NotificationsPage;
use App\Models\NotificationEvent;
use App\Models\Person;
use App\Models\PrintJob;
use App\Support\Finance\BankImportNotice;
use App\Support\Mail\Notifier;
use App\Support\Mail\PrintJobs;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The bell in the top bar of the admin interface (0.46): the notifications for the logged-in person only – "your letters
 * PDF is ready" with its download, or that it failed – with the number not seen yet. Polling only (no websocket), and only
 * while a PDF of the person is being made; otherwise the number is read with every page.
 */
class NotificationBell extends Component
{
    public const POLL_SECONDS = 15;

    /**
     * A PDF was started on this page (review 0.46): the bell renders again and polls from now on. Before, it was rendered
     * with the page only, so on the page where the PDF was started it never asked and never showed "ready".
     */
    #[On('print-jobs-changed')]
    public function refreshBell(): void {}

    /** Opening the list: what it shows counts as seen. */
    public function markRead(): void
    {
        $person = auth()->user();
        if ($person instanceof Person) {
            Notifier::unread($person)->update(['read_at' => now()]);
        }
    }

    /** "Done" at an entry of an incomplete bank import (65B): removes the person's own entry. */
    public function dismiss(int $id): void
    {
        $person = auth()->user();
        if ($person instanceof Person) {
            BankImportNotice::dismiss($person, $id);
        }
    }

    public function render(): View
    {
        $person = auth()->user();
        $items = collect();
        $unread = 0;
        $waiting = false;
        if ($person instanceof Person) {
            $items = NotificationEvent::query()->where('person_id', $person->id)->latest('id')->limit(8)->get();
            $unread = Notifier::unread($person)->count();
            $waiting = PrintJob::query()->where('status', PrintJobs::RUNNING)->get(['id', 'created_by_id', 'watchers'])
                ->contains(fn (PrintJob $job) => $job->created_by_id === $person->id || in_array($person->id, array_map(intval(...), (array) $job->watchers), true));
        }

        return view('livewire.notification-bell', ['items' => $items, 'unread' => $unread, 'polling' => $waiting, 'seconds' => self::POLL_SECONDS,
            'all' => $person instanceof Person && NotificationsPage::canAccess() ? NotificationsPage::getUrl() : null]);
    }
}

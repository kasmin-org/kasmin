<?php

namespace App\Livewire;

use App\Models\Event;
use App\Models\Person;
use App\Support\Lists\EventFolderJobs;
use App\Support\Lists\EventLists;
use App\Support\Mail\PrintJobs;
use Filament\Notifications\Notification;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use RuntimeException;

/**
 * The event folder of a larger camp on the lists page (0.49): the button "Make event folder" (a POST of the page, never a
 * link), then "Event folder is being made … (block 2 of 10)" and the download. While it is made, this part of the page asks
 * by itself every few seconds (Livewire poll, no websocket) and makes the next block itself – a component of its own, so
 * that the list of the page is not built again with every question. Everything only for who may see the health data of
 * the event; the job checks the rights of who started it again for every block.
 */
class EventFolderJob extends Component
{
    /** Seconds between two questions of the page while the event folder is made. */
    public const POLL_SECONDS = 5;

    #[Locked]
    public int $event;

    /** The event, when the person may see its health data. */
    private function event(): ?Event
    {
        $person = auth()->user();
        $event = Event::query()->find($this->event);

        return $person instanceof Person && $event !== null && EventLists::mayViewHealth($person, $event->id) ? $event : null;
    }

    /** Starts the event folder in the background, or gives the running one; the first blocks are made in this request. */
    public function start(): void
    {
        $event = $this->event();
        abort_unless($event !== null, 403);
        try {
            $job = app(EventFolderJobs::class)->start($event);
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->warning()->send();

            return;
        }
        $this->dispatch('print-jobs-changed'); // the bell asks from now on (review 0.46)
        if ($job->status === PrintJobs::RUNNING) {
            Notification::make()->title(__('lists.folder_jobs.started', ['count' => count((array) $job->person_ids), 'blocks' => $job->blocks]))
                ->body(__('lists.folder_jobs.started_hint'))->info()->duration(10000)->send();
        } elseif ($job->status === 'failed') {
            Notification::make()->title(__('lists.folder_jobs.failed'))->body($job->error)->danger()->send();
        }
    }

    /** The next blocks of the running event folder of the event (with the rights of who started it). */
    public function tick(): void
    {
        $event = $this->event();
        $job = $event !== null ? EventFolderJobs::latest($event) : null;
        if ($job !== null && $job->status === PrintJobs::RUNNING) {
            app(PrintJobs::class)->continue($job);
        }
    }

    public function render(): View
    {
        $event = $this->event();
        $job = $event !== null ? EventFolderJobs::latest($event) : null;

        return view('livewire.event-folder-job', ['allowed' => $event !== null, 'job' => $job, 'data' => $job !== null ? EventFolderJobs::data($job) : null,
            'seconds' => self::POLL_SECONDS, 'max' => EventFolderJobs::$perBlock]);
    }
}

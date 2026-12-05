<?php

namespace App\Filament\Resources\Letters\Widgets;

use App\Filament\Resources\Letters\LetterResource;
use App\Models\Person;
use App\Models\PrintJob;
use App\Support\LocalTime;
use App\Support\Mail\PrintJobs;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;
use Livewire\Attributes\On;
use RuntimeException;

/**
 * The letters PDFs in the background on the page "To print" (0.46): "PDF is being made … (block 2 of 3)", then the
 * download. While one of them runs, the widget asks by itself every few seconds (Livewire poll, no websocket) and makes the
 * next block itself – with the page open, a PDF of 120 letters is ready in about half a minute. A finished letters PDF has the
 * button "Mark as printed" next to its download (0.46.1): a Livewire call (POST with the token of the page), never the
 * download link.
 */
class PrintJobsWidget extends Widget
{
    /** Seconds between two questions of the page while a job runs. */
    public const POLL_SECONDS = 5;

    protected string $view = 'filament.widgets.print-jobs';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    public static function canView(): bool
    {
        return LetterResource::canViewAny();
    }

    /** A new job was started on the page. */
    #[On('print-jobs-changed')]
    public function refreshJobs(): void {}

    /** The next blocks of the oldest running job (with the rights of who started it). */
    public function tick(): void
    {
        $job = $this->jobs()->first(fn (PrintJob $job) => $job->status === PrintJobs::RUNNING);
        if ($job !== null) {
            app(PrintJobs::class)->continue($job);
        }
    }

    /**
     * The button "Mark as printed" (0.46.1): the letters of the file, by who presses it – who may mark letters and see every
     * letter of the file (the rights of the download). Once per file; the job is named by the page, so it is checked here.
     */
    public function markPrinted(int $job): void
    {
        $person = auth()->user();
        $model = PrintJob::query()->find($job);
        abort_unless($person instanceof Person && $model !== null && LetterResource::mayMark() && PrintJobs::maySee($model, LetterResource::seesAll()), 403);
        try {
            $result = app(PrintJobs::class)->markPrinted($model, $person);
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->warning()->send();

            return;
        }
        $at = (LocalTime::fromDatabase((string) ($model->stats['marked_at'] ?? '')) ?? LocalTime::now())->isoFormat('L LT');
        $result['already']
            ? Notification::make()->title(__('letters.jobs.mark_already', ['at' => $at]))->warning()->send()
            : Notification::make()->title(trans_choice('letters.marked', $result['changed'], ['count' => $result['changed']]))->success()->send();
    }

    /** @return Collection<int, PrintJob> */
    private function jobs(): Collection
    {
        $person = auth()->user();

        return $person instanceof Person ? PrintJobs::forPerson($person, LetterResource::seesAll())->sortBy('id')->values() : collect();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $jobs = $this->jobs();

        // Review before 0.47.2: whether the letters of each line still wait for the mark – one query for all lines, not one each.
        return ['jobs' => $jobs->sortByDesc('id')->values(), 'polling' => $jobs->contains(fn (PrintJob $job) => $job->status === PrintJobs::RUNNING), 'seconds' => self::POLL_SECONDS,
            'mayMark' => LetterResource::mayMark(), 'waiting' => PrintJobs::awaitingMarking($jobs)];
    }
}

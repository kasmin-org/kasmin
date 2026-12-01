<?php

namespace App\Filament\Resources\Letters\Widgets;

use App\Filament\Resources\Letters\LetterResource;
use App\Models\Person;
use App\Models\PrintJob;
use App\Support\Mail\PrintJobs;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;
use Livewire\Attributes\On;

/**
 * The letters PDFs in the background on the page "To print" (0.46): "PDF is being made … (block 2 of 3)", then the
 * download. While one of them runs, the widget asks by itself every few seconds (Livewire poll, no websocket) and makes the
 * next block itself – with the page open, a PDF of 120 letters is ready in about half a minute.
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

        return ['jobs' => $jobs->sortByDesc('id')->values(), 'polling' => $jobs->contains(fn (PrintJob $job) => $job->status === PrintJobs::RUNNING), 'seconds' => self::POLL_SECONDS];
    }
}

<?php

namespace App\Livewire;

use App\Support\Accounting\Accounting;
use App\Support\Accounting\Backfill;
use App\Support\Auth\Permissions;
use App\Support\System\TimeBudget;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Throwable;

/**
 * The band at the top of the pages of the finance area while documents are still being booked (Backfill): "120 of 560
 * documents booked", with a bar. While a run is open the band asks by itself every few seconds (Livewire poll, no
 * websocket) and books the next block itself – a component of its own, so that the page below is not built again with
 * every question. Nobody on a page: the cron job goes on. Nothing is shown while every document is booked.
 */
class BackfillProgress extends Component
{
    /** Seconds between two questions of the page while a run is open. */
    public const int POLL_SECONDS = 3;

    /** One question books at most this long (seconds): the number on the page moves every few seconds. */
    public const float TICK_SECONDS = 5.0;

    /** On the page of the periods: also what the last run could not book, with the names. */
    #[Locked]
    public bool $details = false;

    /** This page saw the run open: it says so when it is done (until the page is loaded again). */
    public bool $watched = false;

    private function allowed(): bool
    {
        return Accounting::used() && Permissions::current('finance');
    }

    /** A page asked for a run (a new period, "Book missing documents"): the band shows it from now on. */
    #[On('backfill-changed')]
    public function changed(): void {}

    /** The next block of the open run. */
    public function tick(): void
    {
        if (! $this->allowed()) {
            return;
        }
        try {
            app(Backfill::class)->work(new TimeBudget(min(self::TICK_SECONDS, TimeBudget::seconds())));
        } catch (Throwable $e) {
            report($e); // the page asks again in a few seconds; an error here would open a dialog over the page every time
        }
    }

    public function render(): View
    {
        $status = $this->allowed() ? app(Backfill::class)->status() : null;
        $this->watched = $this->watched || ($status !== null && $status['pending']);

        return view('livewire.backfill-progress', ['status' => $status, 'seconds' => self::POLL_SECONDS]);
    }
}

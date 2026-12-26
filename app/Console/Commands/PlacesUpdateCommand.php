<?php

namespace App\Console\Commands;

use App\Support\Places\PlaceSource;
use App\Support\Places\PlaceUpdate;
use App\Support\System\TimeBudget;
use Illuminate\Console\Command;

/** The lists of postal codes and places: the cron job renews the one that is due, --now all of them. */
class PlacesUpdateCommand extends Command
{
    protected $signature = 'kasmin:places:update {--now : all sources now, not only the one that is due}';

    protected $description = 'Download newer lists of postal codes and places';

    public function handle(): int
    {
        if (! $this->option('now') && (new TimeBudget)->remaining() < 10) {
            return self::SUCCESS; // little time left in this call of the cron job: an hour later
        }
        $failed = false;
        foreach ($this->option('now') ? PlaceSource::renewed() : array_filter([PlaceUpdate::due()]) as $source) {
            $ok = PlaceUpdate::refresh($source);
            $this->line($source->key.': '.($ok ? 'up to date' : PlaceUpdate::state($source)['error']));
            $failed = $failed || ! $ok;
        }

        return $failed && $this->option('now') ? self::FAILURE : self::SUCCESS; // one that fails is no failure of the cron job
    }
}

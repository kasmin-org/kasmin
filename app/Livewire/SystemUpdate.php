<?php

namespace App\Livewire;

use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\LocalTime;
use App\Support\System\Releases;
use App\Support\System\SystemNotifications;
use App\Support\System\Updater;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Livewire\Component;
use Throwable;

/**
 * Update section of the system page (UP01): any administrator can look for newer versions, choose one of them, read
 * what changes up to it and start the self-update.
 */
class SystemUpdate extends Component
{
    /** @var array{release: ?array<string, mixed>, checks: list<array{label: string, ok: bool}>, passes: bool, problem: ?string}|null */
    public ?array $precheck = null;

    /** @var array<string, string> version => label, newest first */
    public array $versions = [];

    /** The version that was chosen; the newest one to begin with. */
    public ?string $target = null;

    public ?string $error = null;

    /** 0.47.1: why GitHub was not asked (its limit is reached), with the time of the next check. */
    public ?string $notice = null;

    public function check(): void
    {
        $this->authorizeAdmin();
        $this->error = null;
        $this->versions = [];
        // "Check for updates": one request to GitHub (counted, at most once a minute), never while its limit is reached –
        // then the list of the last check (0.47.1).
        $releases = app(Releases::class);
        $releases->check(Releases::BY_HAND);
        $state = $releases->checks();
        $this->notice = $state['limited_until'] !== null ? (string) __('system.github.limited', ['time' => self::time($state['limited_until'])]) : null;
        foreach ($releases->newer() as $i => $release) {
            $date = $release['published_at'] !== null ? ' – '.LocalTime::fromDatabase($release['published_at'])?->isoFormat('LL') : '';
            $this->versions[$release['version']] = $release['version'].$date.($i === 0 ? ' ('.__('system.update.newest').')' : '');
        }
        $this->target = array_key_first($this->versions);
        $this->precheck = app(Updater::class)->precheck($this->target);
    }

    /** Another version was chosen: its requirements and its changes. */
    public function updatedTarget(): void
    {
        $this->authorizeAdmin();
        if (! isset($this->versions[(string) $this->target])) {
            $this->target = array_key_first($this->versions);
        }
        $this->precheck = app(Updater::class)->precheck($this->target);
    }

    public function update(): void
    {
        $this->authorizeAdmin();
        if ($this->target === null || ! isset($this->versions[$this->target])) {
            return;
        }
        Audit::record('system.update_started', null, null, ['from' => config('kasmin.version'), 'to' => $this->target]);
        try {
            $this->redirect(app(Updater::class)->run($this->target));
        } catch (Throwable $e) {
            $this->error = $e->getMessage();
            Audit::record('system.update_failed', null, null, ['error' => $e->getMessage()]);
        }
    }

    public function render(): View
    {
        return view('livewire.system-update', [
            'current' => config('kasmin.version'),
            // Everything between the installed and the chosen version, read from the changelog of the chosen one.
            'changes' => $this->precheck !== null && $this->target !== null ? app(Releases::class)->changes($this->target) : '',
        ]);
    }

    /** A time of today as "14:37", another day with its date. */
    public static function time(Carbon $at): string
    {
        $local = $at->copy()->setTimezone(LocalTime::timezone());

        return $local->isSameDay(now()->setTimezone(LocalTime::timezone())) ? $local->isoFormat('LT') : $local->isoFormat('L LT');
    }

    private function authorizeAdmin(): void
    {
        $person = auth()->user();
        abort_unless($person instanceof Person && app(SystemNotifications::class)->administrators()->contains('id', $person->id), 403);
    }
}

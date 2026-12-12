<?php

namespace App\Support\System;

use App\Models\Person;
use App\Models\UpdateRun;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * N7 (238): the history of the updates. Every way of updating ends in kasmin:upgrade – the automatic update, the update in
 * Kasmin (page or hook of a pipeline: Updater::finish()), files replaced by hand and the database upgraded on the upgrade page
 * or on the command line – so kasmin:upgrade writes one entry per update: from → to, how, when, done or failed, and the whole
 * report (backup, what the migrations changed in the data, what changed in .env). Running kasmin:upgrade again without a
 * change writes nothing. Entries are kept for good.
 *
 * The report can name people (e.g. people whose address became the same), so only administrators see the history – the page
 * Administration → Updates and REST/MCP (a token always belongs to an administrator, and needs audit:read).
 */
final class UpdateHistory
{
    /** @var list<string> lines of the report of this request that kasmin:upgrade does not print itself (Updater::finish()) */
    private static array $carried = [];

    private static ?string $kind = null;

    private static ?Carbon $startedAt = null;

    /**
     * Updater::finish(): the update in Kasmin – what it changed in .env before it runs kasmin:upgrade belongs to the report.
     *
     * @param  list<string>  $lines
     */
    public static function selfUpdate(array $lines, ?Carbon $startedAt = null): void
    {
        self::$kind = 'self_update';
        self::$carried = $lines;
        self::$startedAt = $startedAt;
    }

    /** How long a later step of the same update (the finish step after the first request) adds to its entry. */
    private const int SAME_UPDATE_MINUTES = 120;

    /**
     * Writes the entry of an update. kasmin:upgrade writes it with its report; SchemaGuard writes the version of an update
     * without migrations, which the first request after the new files notices (no kasmin:upgrade may follow). A later step of
     * the same update – the same version, no new migration – adds its lines to the entry of that version instead of a second
     * one; a run without any change writes nothing.
     *
     * @param  list<string>  $lines
     */
    public static function record(?string $from, string $to, bool $done, array $lines, bool $migrated): void
    {
        $lines = array_values(array_filter([...self::$carried, ...$lines], fn (string $l) => trim($l) !== ''));
        [$kind, $started] = self::kind();
        [self::$carried, self::$kind, self::$startedAt] = [[], null, null];
        try {
            if (! Schema::hasTable('update_history')) {
                return; // the migration that creates it failed or has not run (an upgrade that fails before it)
            }
            if ($from === $to && ! $migrated) {
                $same = UpdateRun::query()->where('to_version', mb_substr($to, 0, 40))->where('finished_at', '>=', now()->subMinutes(self::SAME_UPDATE_MINUTES))
                    ->latest('finished_at')->orderByDesc('id')->first();
                if ($same !== null) {
                    $report = $same->report ?? [];
                    $same->forceFill(['report' => array_values(array_unique([...$report, ...$lines])), 'status' => $done && $same->status === 'done' ? 'done' : 'failed',
                        'kind' => $same->kind === 'manual' ? $kind : $same->kind, 'started_at' => $same->started_at ?? $started, 'finished_at' => now()])->save();

                    return;
                }
                if ($done && array_filter($lines, fn (string $l) => ! str_starts_with($l, 'Database is at version ')) === []) {
                    return; // nothing happened
                }
            }
            UpdateRun::query()->create(['from_version' => $from !== null ? mb_substr($from, 0, 40) : null, 'to_version' => mb_substr($to, 0, 40), 'kind' => $kind,
                'status' => $done ? 'done' : 'failed', 'report' => $lines, 'started_at' => $started, 'finished_at' => now()]);
        } catch (Throwable $e) {
            report($e); // the history never stops an update
        }
    }

    /** While kasmin:upgrade runs it writes the entry itself (SchemaGuard does not). */
    public static bool $upgrading = false;

    /**
     * How this update came – the automatic update (its state says it is installing), the update in Kasmin, or by hand – and
     * when it started (null: unknown, e.g. files replaced by hand).
     *
     * @return array{0: string, 1: ?Carbon}
     */
    private static function kind(): array
    {
        $state = json_decode((string) Settings::get(AutoUpdate::STATE), true);
        if (is_array($state) && ($state['installing'] ?? null) !== null) {
            return ['automatic', is_string($state['started_at'] ?? null) ? Carbon::parse($state['started_at']) : self::$startedAt];
        }

        return [self::$kind ?? 'manual', self::$startedAt];
    }

    /** Whether the person sees the history: the administrators who see the page Updates. */
    public static function mayView(?Person $person): bool
    {
        return $person !== null && app(SystemNotifications::class)->administrators()->contains('id', $person->id);
    }

    /**
     * The newest entries first.
     *
     * @return Collection<int, UpdateRun>
     */
    public static function latest(int $limit = 100): Collection
    {
        return Schema::hasTable('update_history') ? UpdateRun::query()->latest('finished_at')->orderByDesc('id')->limit($limit)->get() : new Collection;
    }

    /**
     * An entry for REST/MCP and the page: the changes of the versions in between come from CHANGELOG.md of this version.
     *
     * @return array{id: int, from: ?string, to: string, kind: string, status: string, started_at: ?string, finished_at: ?string, report: list<string>}
     */
    public static function present(UpdateRun $run): array
    {
        return ['id' => $run->id, 'from' => $run->from_version, 'to' => $run->to_version, 'kind' => $run->kind, 'status' => $run->status,
            'started_at' => $run->started_at?->toIso8601String(), 'finished_at' => $run->finished_at->toIso8601String(), 'report' => array_map(strval(...), $run->report ?? [])];
    }

    /** The changes between the two versions of the entry, as simple HTML (empty when CHANGELOG.md does not name them). */
    public static function changes(UpdateRun $run): string
    {
        $markdown = is_file(base_path('CHANGELOG.md')) ? (string) file_get_contents(base_path('CHANGELOG.md')) : '';

        return $run->from_version !== null ? Changelog::between($markdown, $run->from_version, $run->to_version) : Changelog::of($markdown, $run->to_version);
    }
}

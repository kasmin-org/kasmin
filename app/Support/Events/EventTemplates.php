<?php

namespace App\Support\Events;

use App\Models\Event;
use App\Models\EventTemplate;
use App\Support\LocalTime;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Carbon;

/**
 * "Template (optional)" in the form "Create event" (N4): choosing a template fills the form with its settings; its dates
 * move with the start of the new event, as a copy moves them (EventCopier). Without a start yet, the dates are left
 * empty and follow once the start is chosen. Roles, prices, payment plan, rounds, documents and flat rates are copied
 * when the event is created (CreateEvent).
 *
 *   template: starts 01.07.2026, registration opens 01.03.2026
 *   new start 06.07.2027 (+370 days)  ──►  registration opens 06.03.2027
 */
final class EventTemplates
{
    /** Settings that are not taken over: the new event has its own title and status; files are copied with the event. */
    private const array NOT_TAKEN = ['id', 'public_id', 'title', 'status', 'is_template', 'public_page', 'image_path', 'created_at', 'updated_at',
        'status_checked_at', 'reserve_reminded_at', 'deferrals_held', 'recurrence_id', 'recurrence_date', 'organiser_id'];

    /** Date fields without a time (DatePicker); the others are points in time shown in the local time zone. */
    private const array DAYS = ['age_reference_date', 'answers_until', 'reserve_reminder_on'];

    /** @param  array<array-key, mixed>  $state  the state of the form: only its fields are filled */
    public static function fill(Get $get, Set $set, array $state, bool $withValues): void
    {
        $id = $get('template');
        $template = is_numeric($id) ? EventTemplate::query()->find((int) $id) : null;
        if (! $template instanceof Event) {
            return;
        }
        if ($withValues) {
            foreach (array_keys($template->getAttributes()) as $key) {
                if (array_key_exists($key, $state) && ! in_array($key, [...self::NOT_TAKEN, ...EventCopier::DATES], true)) {
                    $set($key, $template->getAttribute($key));
                }
            }
        }
        $start = $get('starts_at');
        if (! is_string($start) || $start === '') {
            return;
        }
        $days = self::days($template->starts_at, Carbon::parse($start, LocalTime::timezone()));
        foreach (EventCopier::DATES as $field) {
            $date = $template->getAttribute($field);
            if ($field === 'starts_at' || ! $date instanceof Carbon) {
                continue;
            }
            $moved = $date->copy()->addDays($days);
            $set($field, in_array($field, self::DAYS, true) ? $moved->format('Y-m-d') : LocalTime::local($moved)?->format('Y-m-d H:i:s'));
        }
    }

    /** Calendar days between the local day of the template's start and the chosen day, as EventCopier counts them. */
    private static function days(Carbon $templateStart, Carbon $start): int
    {
        $from = LocalTime::local($templateStart) ?? $templateStart;

        return (int) Carbon::parse($from->toDateString(), 'UTC')->diffInDays(Carbon::parse($start->toDateString(), 'UTC'), false);
    }
}

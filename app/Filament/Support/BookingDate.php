<?php

namespace App\Filament\Support;

use App\Models\Period;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\Opening;
use App\Support\Accounting\Periods;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Components\Text;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * A date that is booked in the accounting (R12). Right below the field, while the date is typed, the period it belongs to
 * with its dates; a day without an open period – before the first period, after the last one, in a closed one – is an
 * error at once that names the period in the way with its start and end, and saving is refused with the same message
 * (Periods::refusal(), the message REST and MCP answer as well).
 *
 * The date of a document (a payment, a refund) is never refused: the document is saved anyway and its booking waits for
 * the period (DocumentBookings). For such a date the field shows the same reason as a warning instead.
 *
 * $beforeStart: a day before the start of the accounting is allowed – for the payout of expense claims from before the
 * start, which are part of the opening and get no booking then (R36), and for supplier invoices and their payments from
 * before the start, which are not booked either; the field says so with the text $beforeStartText.
 */
final class BookingDate
{
    public static function make(string $name, string $label, bool $document = false, bool $beforeStart = false, string $beforeStartText = 'accounting.periods.before_start_payout'): DatePicker
    {
        return DatePicker::make($name)->label($label)->live()
            ->afterStateUpdated(function (DatePicker $component) use ($document): void {
                if (! $document) {
                    // The error at once, not only when saving.
                    $component->getLivewire()->validateOnly($component->getStatePath());
                }
            })
            ->belowContent(fn (mixed $state) => self::hint($state, $document, $beforeStart, $beforeStartText))
            ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) use ($document, $beforeStart): void {
                $reason = $document || ($beforeStart && self::beforeStart($value)) ? null : self::refusal($value);
                if ($reason !== null) {
                    $fail($reason);
                }
            });
    }

    /** Why the day cannot be booked, or null (also for an empty or unreadable date, which other rules refuse). */
    public static function refusal(mixed $value): ?string
    {
        if (! Accounting::used()) {
            return null; // nothing is booked: no period to check (0.33)
        }
        $day = self::day($value);

        return $day === null ? null : app(Periods::class)->refusal($day);
    }

    /** The period of the day (name and dates); for a document whose day cannot be booked yet, why it waits. */
    public static function hint(mixed $state, bool $document = false, bool $beforeStart = false, string $beforeStartText = 'accounting.periods.before_start_payout'): ?Text
    {
        $day = self::day($state);
        if ($day === null || ! Accounting::used()) {
            return null;
        }
        if ($beforeStart && self::beforeStart($day)) {
            return Text::make((string) __($beforeStartText))->color('warning')->icon('heroicon-m-exclamation-triangle');
        }
        $reason = app(Periods::class)->refusal($day);
        $period = Period::of($day);
        if ($reason === null && $period !== null) {
            return Text::make((string) __('accounting.periods.in_period', Periods::describe($period)))->color('success')->icon('heroicon-m-calendar-days');
        }

        // A refused day shows the error of the field; a document is saved anyway and waits.
        return $document && $reason !== null ? Text::make((string) __('accounting.periods.waits', ['reason' => $reason]))->color('warning')->icon('heroicon-m-exclamation-triangle') : null;
    }

    private static function beforeStart(mixed $value): bool
    {
        $day = self::day($value);

        return $day !== null && app(Opening::class)->before($day);
    }

    private static function day(mixed $value): ?Carbon
    {
        if (! is_string($value) && ! $value instanceof \DateTimeInterface) {
            return null;
        }
        if (is_string($value) && trim($value) === '') {
            return null;
        }
        try {
            return Carbon::parse($value)->startOfDay();
        } catch (Throwable) {
            return null;
        }
    }
}

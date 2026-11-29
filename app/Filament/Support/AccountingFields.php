<?php

namespace App\Filament\Support;

use App\Models\Account;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\JournalLine;
use App\Support\Accounting\Accounting;
use App\Support\Settings;
use Filament\Forms\Components\Select;

/**
 * The income account and the cost centre that invoices of an event, an instalment or a membership type are booked on
 * (E1). Only while the accounting is used (0.33); the cost centre only while cost centres are used (E1e.5); empty means the
 * next rule applies.
 */
class AccountingFields
{
    public static function revenueAccount(string $hint): Select
    {
        return Select::make('revenue_account_id')->label(__('accounting.fields.revenue_account'))
            ->options(fn () => Account::query()->where('type', 'income')->where('active', true)->where(fn ($q) => $q->whereNull('system_key')->orWhere('system_key', '!=', 'discounts'))
                ->orderBy('sort')->orderBy('name')->get()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all())
            ->searchable()->visible(fn () => Accounting::used())->hintIcon('heroicon-m-question-mark-circle', tooltip: $hint);
    }

    /**
     * The events a booking can be for (0.33): not templates, not ended more than a year ago, also years ahead (a deposit
     * for a later camp); with $center only those of that cost centre – the one of their series, else the standard one. All
     * of them: the window keeps the list short, and a limit would leave out the events furthest ahead first.
     *
     * @return array<int, string>
     */
    public static function events(?int $center = null): array
    {
        $standard = CostCenter::default()->id;

        return Event::query()->with('series')->where('ends_at', '>=', now()->subYear())->orderBy('starts_at')->get()
            ->filter(fn (Event $e) => $center === null || ! Accounting::costCenters() || ($e->costCenterId() ?? $standard) === $center)
            ->mapWithKeys(fn (Event $e) => [$e->id => self::label($e)])->all();
    }

    /**
     * The events bookings name, newest first – for the filter of the bookings, also events that ended long ago.
     *
     * @return array<int, string>
     */
    public static function bookedEvents(): array
    {
        return Event::query()->whereIn('id', JournalLine::query()->whereNotNull('event_id')->select('event_id'))->orderByDesc('starts_at')->get()
            ->mapWithKeys(fn (Event $e) => [$e->id => self::label($e)])->all();
    }

    private static function label(Event $event): string
    {
        return $event->title.' ('.$event->starts_at->isoFormat('L').')';
    }

    public static function costCenter(string $hint): Select
    {
        return Select::make('cost_center_id')->label(__('accounting.fields.cost_center'))
            ->options(fn () => CostCenter::query()->orderBy('sort')->orderBy('name')->pluck('name', 'id')->all())
            ->searchable()->visible(fn () => Accounting::used() && Settings::bool('use_cost_centers'))->hintIcon('heroicon-m-question-mark-circle', tooltip: $hint);
    }
}

<?php

namespace App\Support\Accounting;

use App\Models\JournalEntry;
use Illuminate\Database\Eloquent\Builder;

/**
 * Package 19b: where a booking comes from – typed in, an invoice, a payment, an expense claim, an advance, a supplier invoice, the
 * bank statement, a fixed asset, a deposit for a later event (deferral), the opening or the closing. The list of the bookings shows
 * it as a symbol, filters by it, and opens the document behind it; REST and MCP give it as `origin`. Derived from the kind of the
 * booking (JournalEntry::KINDS) – only the purchase of a fixed asset is of the typed-in kind (JournalEntry::acquiredAsset). The page of
 * the document behind a booking: App\Filament\Support\BookingLinks.
 */
final class Origins
{
    /** @var array<string, list<string>> origin => the kinds of booking it covers */
    public const array KINDS = [
        'manual' => ['manual', 'fund_transfer'],
        'invoice' => ['invoice', 'credit_note'],
        'payment' => ['payment', 'credit'],
        'refund' => ['refund'],
        'expense' => ['expense', 'expense_payout', 'donation'],
        'advance' => ['advance', 'advance_return', 'write_off'],
        'supplier_invoice' => ['supplier_invoice', 'supplier_payment', 'supplier_cancel'],
        'bank' => ['bank_line'],
        'asset' => ['depreciation', 'asset_disposal'],
        'deferral' => ['deferral', 'deferral_manual', 'deferral_postponed'],
        'opening' => ['opening'],
        'closing' => ['allocation', 'closing', 'cost_center_move'],
    ];

    /** @var array<string, string> origin => icon (Heroicons, outline) */
    public const array ICONS = [
        'manual' => 'heroicon-o-pencil-square',
        'invoice' => 'heroicon-o-document-text',
        'payment' => 'heroicon-o-banknotes',
        'refund' => 'heroicon-o-arrow-uturn-left',
        'expense' => 'heroicon-o-receipt-percent',
        'advance' => 'heroicon-o-hand-raised',
        'supplier_invoice' => 'heroicon-o-inbox-arrow-down',
        'bank' => 'heroicon-o-building-library',
        'asset' => 'heroicon-o-truck',
        'deferral' => 'heroicon-o-clock',
        'opening' => 'heroicon-o-flag',
        'closing' => 'heroicon-o-lock-closed',
    ];

    /** The origin of a booking. */
    public static function of(JournalEntry $entry): string
    {
        if ($entry->kind === 'manual' && $entry->acquiredAsset !== null) {
            return 'asset'; // the purchase of a fixed asset, booked from its form like a typed-in booking
        }
        foreach (self::KINDS as $origin => $kinds) {
            if (in_array($entry->kind, $kinds, true)) {
                return $origin;
            }
        }

        return 'manual';
    }

    /** The name of an origin, e.g. "Supplier invoice". */
    public static function label(string $origin): string
    {
        return (string) __('bookings.origins.'.$origin);
    }

    /** @return array<string, string> origin => name, for a filter */
    public static function options(): array
    {
        $options = [];
        foreach (array_keys(self::KINDS) as $origin) {
            $options[$origin] = self::label($origin);
        }

        return $options;
    }

    /**
     * Narrows a query of bookings to an origin.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function filter(Builder $query, string $origin): Builder
    {
        return match ($origin) {
            'asset' => $query->where(fn (Builder $q) => $q->whereIn('kind', self::KINDS['asset'])
                ->orWhere(fn (Builder $m) => $m->where('kind', 'manual')->whereHas('acquiredAsset'))),
            'manual' => $query->whereIn('kind', self::KINDS['manual'])->whereDoesntHave('acquiredAsset'),
            default => $query->whereIn('kind', self::KINDS[$origin] ?? ['-']),
        };
    }
}

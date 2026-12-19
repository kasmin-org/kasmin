<?php

namespace App\Support\Finance;

use App\Models\ArchivedInvoice;
use App\Models\ExpenseClaim;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\OutgoingPayment;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\SupplierInvoice;
use App\Support\Accounting\AccountingException;
use App\Support\Audit\Audit;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Model;

/**
 * The one currency of the installation (N11, F37): euro or Swiss franc. Every amount is in it; an invoice keeps the currency it was
 * issued in. It can be chosen until the first amount is invoiced, paid or booked – nothing is ever converted.
 */
final class Currency
{
    public const string SETTING = 'currency';

    public const array CODES = ['EUR', 'CHF'];

    public static function code(): string
    {
        $code = Settings::get(self::SETTING);

        return in_array($code, self::CODES, true) ? $code : 'EUR';
    }

    /** What stands next to a field for an amount: € or CHF. */
    public static function symbol(?string $code = null): string
    {
        $code ??= self::code();

        return $code === 'EUR' ? '€' : $code;
    }

    /** An amount as it is written where the currency is used: 1.234,50 € or CHF 1’234.50. */
    public static function format(int $cents, ?string $code = null): string
    {
        $code ??= self::code();

        return $code === 'CHF' ? 'CHF '.number_format($cents / 100, 2, '.', '’') : number_format($cents / 100, 2, ',', '.').' '.self::symbol($code);
    }

    /** A new document is in the currency of the installation, and keeps it. */
    public static function stamp(Model $document): void
    {
        if ($document->getAttribute(self::SETTING) === null) {
            $document->setAttribute(self::SETTING, self::code());
        }
    }

    /** The currency a country uses, proposed with the country of the organisation. */
    public static function ofCountry(?string $country): string
    {
        return in_array($country, ['CH', 'LI'], true) ? 'CHF' : 'EUR';
    }

    /** Why the currency cannot be changed any more, or null. */
    public static function whyStays(): ?string
    {
        foreach ([Invoice::class, Payment::class, OutgoingPayment::class, Refund::class, SupplierInvoice::class, ExpenseClaim::class, JournalEntry::class, ArchivedInvoice::class] as $amounts) {
            if ($amounts::query()->exists()) {
                return (string) __('finance.currency.stays', ['currency' => self::code()]);
            }
        }

        return null;
    }

    /** @throws AccountingException with the reason */
    public static function set(string $code, string $section): void
    {
        $before = self::code();
        if (! in_array($code, self::CODES, true) || $code === $before) {
            return;
        }
        if (($why = self::whyStays()) !== null) {
            throw new AccountingException($why);
        }
        Settings::set(self::SETTING, $code);
        Audit::record('settings.currency_changed', null, [self::SETTING => ['old' => $before, 'new' => $code]], ['section' => $section]);
    }
}

<?php

namespace App\Filament\Support;

use App\Filament\Pages\AccountingReportsPage;
use App\Filament\Pages\DeferralsPage;
use App\Filament\Pages\OpeningBalancePage;
use App\Filament\Resources\Advances\AdvanceResource;
use App\Filament\Resources\ExpenseClaims\ExpenseClaimResource;
use App\Filament\Resources\FixedAssets\FixedAssetResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\OutgoingPayments\OutgoingPaymentResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\Periods\PeriodResource;
use App\Filament\Resources\Refunds\RefundResource;
use App\Filament\Resources\SupplierInvoices\SupplierInvoiceResource;
use App\Models\Account;
use App\Models\Advance;
use App\Models\Event;
use App\Models\ExpenseClaim;
use App\Models\FixedAsset;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\OutgoingPayment;
use App\Models\Payment;
use App\Models\Period;
use App\Models\Refund;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Support\Accounting\Origins;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Package 19b: the links of the list of bookings – an account to its ledger, a booking to the document it comes from (the invoice,
 * the expense claim, the supplier invoice …). A link is only given when the person may open the page it leads to.
 */
final class BookingLinks
{
    /** The ledger of an account for the period of a day (without a period: the calendar year of the day). */
    public static function ledger(Account $account, Carbon $day): ?string
    {
        if (! AccountingReportsPage::canAccess()) {
            return null;
        }
        $period = self::periodOf($day);

        return AccountingReportsPage::getUrl(['report' => 'ledger', 'account' => $account->id,
            'from' => ($period->starts_on ?? $day->copy()->startOfYear())->toDateString(),
            'to' => ($period->ends_on ?? $day->copy()->endOfYear())->toDateString()]);
    }

    /**
     * The period of a day among all periods, read once per request: the list asks it for every account of every row, which
     * was a query each (review of package 19b).
     */
    private static function periodOf(Carbon $day): ?Period
    {
        $date = $day->toDateString();

        return self::periods()->first(fn (Period $p) => $p->starts_on->toDateString() <= $date && $p->ends_on->toDateString() >= $date);
    }

    /** @return Collection<int, Period> */
    private static function periods(): Collection
    {
        return once(fn () => Period::query()->get());
    }

    /**
     * The document behind a booking for the person looking at it: the page that shows it, if they may open that page, with a
     * name for the link ("Open invoice R-2027-0012"). Typed-in bookings have none – their receipt file is on the booking itself.
     *
     * @return array{url: string, label: string}|null
     */
    public static function document(JournalEntry $entry): ?array
    {
        $origin = Origins::of($entry);
        $source = $entry->source_type !== null && $entry->source_id !== null && is_subclass_of($entry->source_type, Model::class) ? $entry->source
            : ($origin === 'asset' ? $entry->acquiredAsset : null);
        $link = match (true) {
            $origin === 'closing' => PeriodResource::canAccess() ? [PeriodResource::getUrl(), null] : null,
            $origin === 'deferral' || $source instanceof Event => DeferralsPage::canAccess() ? [DeferralsPage::getUrl(), null] : null,
            // Typed in on the opening balance sheet, or the opening of the open items on the start day (its source is the first period).
            $origin === 'opening' && ($source === null || $source instanceof Period) => OpeningBalancePage::canAccess() ? [OpeningBalancePage::getUrl(), null] : null,
            $source instanceof Model => self::source($source),
            default => null,
        };
        if ($link === null) {
            return null;
        }
        [$url, $name] = $link;

        return ['url' => $url, 'label' => (string) (filled($name)
            ? __('bookings.open_document_named', ['what' => Origins::label($origin), 'name' => $name])
            : __('bookings.open_document', ['what' => Origins::label($origin)]))];
    }

    /** @return array{0: string, 1: string|null}|null the page of a source document and its name; null when the person may not open it */
    private static function source(Model $source): ?array
    {
        return match (true) {
            $source instanceof Invoice => InvoiceResource::canViewAny() ? [InvoiceResource::getUrl('view', ['record' => $source]), $source->number] : null,
            // A payment of an invoice: the invoice with its payments; else the list of the payments.
            $source instanceof Payment => $source->invoice_id !== null && InvoiceResource::canViewAny()
                ? [InvoiceResource::getUrl('view', ['record' => $source->invoice_id]), null]
                : (PaymentResource::canViewAny() ? [PaymentResource::getUrl('index', self::search($source->payer_name)), $source->payer_name] : null),
            $source instanceof Refund => RefundResource::canViewAny() ? [RefundResource::getUrl('index'), $source->payer_name] : null,
            $source instanceof ExpenseClaim => ExpenseClaimResource::canViewAny() ? [ExpenseClaimResource::getUrl('index', ['search' => $source->purpose]), $source->purpose] : null,
            $source instanceof Advance => AdvanceResource::canViewAny() ? [AdvanceResource::getUrl('index', ['search' => $source->person->last_name]), $source->person->fullName()] : null,
            $source instanceof SupplierInvoice => SupplierInvoiceResource::canViewAny() ? [SupplierInvoiceResource::getUrl('index', ['search' => $source->number]), $source->number] : null,
            $source instanceof SupplierPayment => SupplierInvoiceResource::canViewAny() ? [SupplierInvoiceResource::getUrl('index', ['search' => $source->invoice->number]), $source->invoice->number] : null,
            $source instanceof FixedAsset => FixedAssetResource::canViewAny() ? [FixedAssetResource::getUrl('index', ['search' => $source->name]), $source->name] : null,
            $source instanceof OutgoingPayment => OutgoingPaymentResource::canViewAny() ? [OutgoingPaymentResource::getUrl('index', self::search($source->name)), $source->name] : null,
            default => null,
        };
    }

    /** @return array<string, string> the search of a list, none for an empty text */
    private static function search(?string $text): array
    {
        return $text !== null && $text !== '' ? ['search' => $text] : [];
    }
}

<?php

namespace App\Filament\Support;

use App\Filament\Pages;
use App\Filament\Resources;
use App\Support\System\Docs;
use Filament\Resources\Pages\Page as ResourcePage;

/**
 * Every page of the area Accounting has a button "Guide" at the top right that opens the matching section of
 * the documentation, in the language of the installation. The sections carry an anchor of their own (`<a id="…">`), the same
 * in the German and the English documentation, so the link works in both. Every page and resource of the area is listed;
 * a test makes sure that none is missing.
 */
final class AccountingGuide
{
    /** @var array<class-string, array{0: string, 1: string|null}> class => [page of the documentation, anchor] */
    public const array SECTIONS = [
        Resources\Invoices\InvoiceResource::class => ['money/invoices', null],
        Resources\Payments\PaymentResource::class => ['money/payments', 'payments'],
        Resources\OutgoingPayments\OutgoingPaymentResource::class => ['money/payments', 'outgoing'],
        Resources\Refunds\RefundResource::class => ['money/payments', 'refunds'],
        Resources\ArchivedInvoices\ArchivedInvoiceResource::class => ['people/import', 'invoice-archive'],
        Resources\JournalEntries\JournalEntryResource::class => ['accounting/bookings', 'bookings'],
        Resources\ExpenseClaims\ExpenseClaimResource::class => ['money/expenses', null],
        Resources\SupplierInvoices\SupplierInvoiceResource::class => ['money/organisations', null],
        Resources\Organisations\OrganisationResource::class => ['money/organisations', null],
        Resources\FixedAssets\FixedAssetResource::class => ['accounting/advanced', null],
        Pages\OpeningBalancePage::class => ['accounting/closing', 'opening-balance'],
        Pages\DeferralsPage::class => ['accounting/advanced', 'deferrals'],
        Pages\AccountingReportsPage::class => ['accounting/reports', 'reports'],
        Resources\Accounts\AccountResource::class => ['accounting/chart-of-accounts', 'chart-of-accounts'],
        Resources\CostCenters\CostCenterResource::class => ['accounting/chart-of-accounts', 'cost-centres'],
        Resources\Funds\FundResource::class => ['accounting/chart-of-accounts', 'funds'],
        Resources\Periods\PeriodResource::class => ['accounting/bookings', 'periods'],
        Pages\InvoiceSettingsPage::class => ['money/invoices', 'invoice-settings'],
        Resources\DocumentTemplates\DocumentTemplateResource::class => ['communication/templates', null],
        Pages\AccountingSettingsPage::class => ['accounting/chart-of-accounts', 'accounting-settings'],
    ];

    /** The link for a page or resource of the area, or null for any other one. */
    public static function url(string $class, ?string $locale = null): ?string
    {
        $section = self::SECTIONS[$class] ?? null;
        if ($section === null) {
            return null;
        }

        return Docs::url($section[0], $locale).($section[1] !== null ? '#'.$section[1] : '');
    }

    /**
     * The link for the page with these render hook scopes: a page of its own, or any page of a resource (list, create, edit,
     * view).
     *
     * @param  array<mixed>  $scopes
     */
    public static function forScopes(array $scopes): ?string
    {
        $page = $scopes[0] ?? null;
        if (! is_string($page) || ! class_exists($page)) {
            return null;
        }

        return self::url(is_subclass_of($page, ResourcePage::class) ? $page::getResource() : $page);
    }
}

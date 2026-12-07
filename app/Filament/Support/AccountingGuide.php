<?php

namespace App\Filament\Support;

use App\Filament\Pages;
use App\Filament\Resources;
use App\Support\System\Docs;
use Filament\Resources\Pages\Page as ResourcePage;

/**
 * Package 16 (4b): every page of the area Accounting has a button "Guide" at the top right that opens the matching section of
 * the documentation, in the language of the installation. The sections carry an anchor of their own (`<a id="…">`), the same
 * in the German and the English documentation, so the link works in both. Every page and resource of the area is listed;
 * a test makes sure that none is missing.
 */
final class AccountingGuide
{
    /** @var array<class-string, array{0: string, 1: string|null}> class => [page of the documentation, anchor] */
    public const array SECTIONS = [
        Resources\Invoices\InvoiceResource::class => ['admin/invoices', null],
        Resources\Payments\PaymentResource::class => ['admin/invoices', 'payments'],
        Resources\OutgoingPayments\OutgoingPaymentResource::class => ['admin/bank-reconciliation', null],
        Resources\Refunds\RefundResource::class => ['admin/invoices', 'credit-notes'],
        Resources\ArchivedInvoices\ArchivedInvoiceResource::class => ['admin/import', 'invoice-archive'],
        Resources\JournalEntries\JournalEntryResource::class => ['admin/accounting', 'bookings'],
        Resources\ExpenseClaims\ExpenseClaimResource::class => ['admin/expenses', null],
        Resources\Advances\AdvanceResource::class => ['admin/expenses', 'advances'],
        Resources\SupplierInvoices\SupplierInvoiceResource::class => ['admin/supplier-invoices', null],
        Resources\Organisations\OrganisationResource::class => ['admin/organisations', null],
        Resources\FixedAssets\FixedAssetResource::class => ['admin/fixed-assets', null],
        Pages\OpeningBalancePage::class => ['admin/accounting', 'opening-balance'],
        Pages\DeferralsPage::class => ['admin/accounting', 'deferrals'],
        Pages\AccountingReportsPage::class => ['admin/accounting', 'reports'],
        Resources\Accounts\AccountResource::class => ['admin/accounting', 'chart-of-accounts'],
        Resources\CostCenters\CostCenterResource::class => ['admin/accounting', 'cost-centres'],
        Resources\Funds\FundResource::class => ['admin/accounting', 'funds'],
        Resources\Periods\PeriodResource::class => ['admin/accounting', 'periods'],
        Pages\InvoiceSettingsPage::class => ['admin/invoices', 'invoice-settings'],
        Resources\DocumentTemplates\DocumentTemplateResource::class => ['admin/templates', null],
        Pages\AccountingSettingsPage::class => ['admin/accounting', 'accounting-settings'],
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

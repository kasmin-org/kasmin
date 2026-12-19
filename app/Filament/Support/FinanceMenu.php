<?php

namespace App\Filament\Support;

use App\Filament\Pages;
use App\Filament\Resources;
use App\Models\ArchivedInvoice;
use App\Support\Accounting\Accounting;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Filament\Resources\Pages\Page as ResourcePage;
use Filament\Resources\Resource;

/**
 * Package 19b: the menu of the area Accounting – ten entries instead of about twenty. Each entry is a section; the pages of a
 * section are tabs at the top of each of its pages (e.g. Bank: incoming and outgoing payments). The addresses of the pages stay
 * as they were, so links and bookmarks keep working; the entry of the section is marked on every page of it.
 *
 *   Overview · Chart of accounts · Budget · Bookings · Invoices · Bank · Expense claims · Reports · Periods · Settings
 *
 * Without "Use accounting" only the sections Invoices, Bank and Settings remain (their other tabs need the accounting). Every
 * page keeps its own permission check: a tab, and a section, is only shown to whom may open it.
 */
final class FinanceMenu
{
    /**
     * section => [icon, tabs]; a tab: key => [class, page of a resource (null: any) or report of the reports page, shown as a tab].
     * A tab that is not shown (the opening balance sheet) still marks its section.
     *
     * @var array<string, array{0: string, 1: array<string, array{0: class-string, 1?: string|null, 2?: bool}>}>
     */
    public const array SECTIONS = [
        'overview' => ['heroicon-o-presentation-chart-bar', [
            'overview' => [Resources\Accounts\AccountResource::class, 'index'],
            'opening' => [Pages\OpeningBalancePage::class, null, false],
        ]],
        'chart' => ['heroicon-o-list-bullet', ['chart' => [Resources\Accounts\AccountResource::class, 'edit-chart']]],
        'budget' => ['heroicon-o-chart-pie', ['budget' => [Pages\AccountingReportsPage::class, 'budget']]],
        'journal' => ['heroicon-o-book-open', [
            'journal' => [Resources\JournalEntries\JournalEntryResource::class],
            'supplier_invoices' => [Resources\SupplierInvoices\SupplierInvoiceResource::class],
            'assets' => [Resources\FixedAssets\FixedAssetResource::class],
            'deposits' => [Pages\DeferralsPage::class],
        ]],
        'invoices' => ['heroicon-o-document-text', [
            'invoices' => [Resources\Invoices\InvoiceResource::class],
            'refunds' => [Resources\Refunds\RefundResource::class],
            'archive' => [Resources\ArchivedInvoices\ArchivedInvoiceResource::class],
            'organisations' => [Resources\Organisations\OrganisationResource::class],
        ]],
        'bank' => ['heroicon-o-building-library', [
            'incoming' => [Resources\Payments\PaymentResource::class],
            'outgoing' => [Resources\OutgoingPayments\OutgoingPaymentResource::class],
        ]],
        'expenses' => ['heroicon-o-receipt-percent', [
            'expense_claims' => [Resources\ExpenseClaims\ExpenseClaimResource::class],
        ]],
        'reports' => ['heroicon-o-chart-bar', ['reports' => [Pages\AccountingReportsPage::class]]],
        'periods' => ['heroicon-o-calendar', ['periods' => [Resources\Periods\PeriodResource::class]]],
        'settings' => ['heroicon-o-cog-6-tooth', [
            'invoice_settings' => [Pages\InvoiceSettingsPage::class],
            'document_templates' => [Resources\DocumentTemplates\DocumentTemplateResource::class],
            'accounting_settings' => [Pages\AccountingSettingsPage::class],
            'cost_centers' => [Resources\CostCenters\CostCenterResource::class],
            'funds' => [Resources\Funds\FundResource::class],
        ]],
    ];

    /**
     * The entries of the menu, for the panel: each shown only while the area Accounting is open and one of its tabs may be opened.
     *
     * @return list<NavigationItem>
     */
    public static function navigationItems(): array
    {
        $items = [];
        $sort = 0;
        foreach (self::SECTIONS as $section => [$icon]) {
            $items[] = NavigationItem::make(fn (): string => (string) __('finance_nav.sections.'.$section))
                ->key('finance.'.$section)
                ->icon($icon)
                ->sort($sort += 10)
                ->url(fn (): string => self::url($section) ?? '#')
                ->visible(fn (): bool => Areas::current() === 'finance' && self::url($section) !== null)
                ->isActiveWhen(fn (): bool => self::current() === $section)
                ->badge(fn (): ?string => self::badge($section))
                ->badgeTooltip(fn (): ?string => self::badgeTooltip($section)) // G23: what the number counts
                ->extraAttributes(['data-finance-section' => $section]);
        }

        return $items;
    }

    /** The address of a section: its first tab the person may open, null when there is none. */
    public static function url(string $section): ?string
    {
        foreach (self::tabs($section) as $tab) {
            return $tab['url'];
        }

        return null;
    }

    /** The first page of the area for the person (the entry of the area at the top), null when they may open none. */
    public static function first(): ?string
    {
        foreach (array_keys(self::SECTIONS) as $section) {
            if (($url = self::url($section)) !== null) {
                return $url;
            }
        }

        return null;
    }

    /**
     * The tabs of a section the person may open, in their order; with their numbers (e.g. payments to assign) only when asked,
     * as these cost a query each.
     *
     * @return array<string, array{label: string, url: string, badge: string|null, tooltip: string|null, shown: bool}>
     */
    public static function tabs(string $section, bool $badges = false): array
    {
        $tabs = [];
        foreach (self::SECTIONS[$section][1] ?? [] as $key => $tab) {
            [$class, $page, $shown] = $tab + [1 => null, 2 => true];
            if (! self::open($class, $page)) {
                continue;
            }
            $badge = $badges && method_exists($class, 'getNavigationBadge') ? $class::getNavigationBadge() : null;
            $tooltip = $badge !== null && method_exists($class, 'getNavigationBadgeTooltip') ? $class::getNavigationBadgeTooltip() : null;
            $tabs[$key] = ['label' => (string) __('finance_nav.tabs.'.$key), 'url' => self::tabUrl($class, $page), 'shown' => $shown,
                'badge' => $badge, 'tooltip' => is_string($tooltip) ? $tooltip : null];
        }

        return $tabs;
    }

    /**
     * The section and tab of a page: the class of the page (a page of its own, or a page of a resource) and, for the reports, the
     * report shown.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function find(string $pageClass, ?string $report = null): ?array
    {
        [$class, $page] = self::resourceOf($pageClass);
        foreach (self::SECTIONS as $section => [, $tabs]) {
            foreach ($tabs as $key => $tab) {
                if ($tab[0] !== $class) {
                    continue;
                }
                $wanted = $tab[1] ?? null;
                $matches = $class === Pages\AccountingReportsPage::class
                    ? ($wanted === 'budget') === ($report === 'budget')
                    : $wanted === null || $wanted === $page;
                if ($matches) {
                    return [$section, $key];
                }
            }
        }

        return null;
    }

    /** The section of the page open now (by its route: the menu is drawn when a page is loaded). */
    public static function current(): ?string
    {
        $class = request()->route()?->getControllerClass();
        if (! is_string($class) || ! class_exists($class)) {
            return null;
        }
        $report = request()->query('report');

        return self::find($class, is_string($report) ? $report : null)[0] ?? null;
    }

    /**
     * The tabs at the top of a page of a section with more than one tab (render hook PAGE_START, also on later Livewire requests:
     * the class of the page comes from its scopes).
     *
     * @param  array<mixed>  $scopes
     * @return array{section: string, active: string, tabs: array<string, array{label: string, url: string, badge: string|null, tooltip: string|null, shown: bool}>}|null
     */
    public static function forScopes(array $scopes): ?array
    {
        $page = $scopes[0] ?? null;
        if (! is_string($page) || ! class_exists($page) || ($found = self::find($page)) === null) {
            return null;
        }
        [$section, $active] = $found;
        $tabs = array_filter(self::tabs($section, true), fn (array $tab) => $tab['shown']);

        return count($tabs) > 1 ? ['section' => $section, 'active' => $active, 'tabs' => $tabs] : null;
    }

    /** The sum of the numbers of the tabs (e.g. Bank: unmatched incoming plus outgoing payments). */
    private static function badge(string $section): ?string
    {
        $sum = 0;
        foreach (self::tabs($section, true) as $tab) {
            $sum += (int) $tab['badge'];
        }

        return $sum > 0 ? (string) $sum : null;
    }

    /** G23: what the number of a section counts – the texts of its tabs ("1 refund is waiting · 2 payments to assign"). */
    private static function badgeTooltip(string $section): ?string
    {
        $texts = array_values(array_filter(array_map(fn (array $tab) => $tab['tooltip'], self::tabs($section, true)), fn (?string $text) => $text !== null));

        return $texts === [] ? null : implode(' · ', $texts);
    }

    /** Whether the person may open the tab now; cost centres, funds and the budget only while switched on, the archive only with something in it. */
    private static function open(string $class, ?string $page): bool
    {
        $switched = match (true) {
            $class === Resources\ArchivedInvoices\ArchivedInvoiceResource::class => once(fn (): bool => ArchivedInvoice::query()->exists()),
            $class === Resources\CostCenters\CostCenterResource::class => Accounting::costCenters(),
            $class === Resources\Funds\FundResource::class => Accounting::funds(),
            $class === Pages\AccountingReportsPage::class && $page === 'budget' => Accounting::budgets(),
            default => true,
        };
        if (! $switched) {
            return false;
        }
        if (is_subclass_of($class, Resource::class) && $page !== null) {
            $registration = $class::getPages()[$page] ?? null;
            $pageClass = $registration?->getPage();

            return $pageClass !== null && $class::canAccess() && $pageClass::canAccess();
        }

        return (is_subclass_of($class, Resource::class) || is_subclass_of($class, Page::class)) && $class::canAccess();
    }

    private static function tabUrl(string $class, ?string $page): string
    {
        $url = is_subclass_of($class, Resource::class) ? $class::getUrl($page ?? 'index')
            : (is_subclass_of($class, Page::class) ? $class::getUrl($page !== null ? ['report' => $page] : []) : null);

        return is_string($url) ? $url : '#';
    }

    /**
     * A page of a resource as [resource, key of the page]; any other page as [page, null].
     *
     * @return array{0: string, 1: string|null}
     */
    private static function resourceOf(string $pageClass): array
    {
        if (! is_subclass_of($pageClass, ResourcePage::class)) {
            return [$pageClass, null];
        }
        $resource = $pageClass::getResource();
        if (! is_subclass_of($resource, Resource::class)) {
            return [$pageClass, null];
        }
        foreach ($resource::getPages() as $key => $registration) {
            if ($registration->getPage() === $pageClass) {
                return [$resource, $key];
            }
        }

        return [$resource, null];
    }
}

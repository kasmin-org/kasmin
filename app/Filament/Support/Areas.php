<?php

namespace App\Filament\Support;

use App\Filament\Pages;
use App\Filament\Resources;
use App\Support\Accounting\Accounting;
use Filament\Pages\Page;
use Filament\Resources\Pages\Page as ResourcePage;
use Filament\Resources\Resource;

/**
 * The five areas of the admin interface (B11): People, Events, Communication, Accounting and Administration. The bar
 * at the top switches the area, the navigation on the left shows only the pages of the chosen area. This is the one
 * place where every page is put into an area, a group within it and an order.
 */
final class Areas
{
    public const array AREAS = [
        'people' => 'heroicon-o-users',
        'events' => 'heroicon-o-calendar-days',
        'communication' => 'heroicon-o-envelope',
        'finance' => 'heroicon-o-banknotes',
        'administration' => 'heroicon-o-cog-6-tooth',
    ];

    /** Groups within the areas, in this order after the pages without a group. */
    public const array GROUPS = ['people_care', 'forms', 'automations', 'event_templates', 'system'];

    /** @var array<class-string, array{0: string, 1: string|null, 2: int}> class => [area, group, sort] */
    public const array ITEMS = [
        Resources\People\PersonResource::class => ['people', null, 10],
        Resources\Groups\GroupResource::class => ['people', null, 30],
        Resources\MembershipTypes\MembershipTypeResource::class => ['people', null, 40],
        Resources\PersonFields\PersonFieldResource::class => ['people', null, 50],
        Pages\DuplicatesPage::class => ['people', 'people_care', 10],
        Pages\ImportPeoplePage::class => ['people', 'people_care', 20],
        Resources\ImportBatches\ImportBatchResource::class => ['people', 'people_care', 30],
        Resources\Forms\FormResource::class => ['people', 'forms', 10],
        Resources\PublicForms\PublicFormResource::class => ['people', 'forms', 20],
        Resources\PublicSubmissions\PublicSubmissionResource::class => ['people', 'forms', 30],

        Resources\Events\EventResource::class => ['events', null, 10],
        Resources\EventSeries\EventSeriesResource::class => ['events', null, 20],
        Pages\SeasonWizardPage::class => ['events', null, 30],
        Pages\EventListsPage::class => ['events', null, 40],
        Pages\CalendarPage::class => ['events', null, 45],
        Pages\StatisticsPage::class => ['events', null, 50],
        Resources\EventTemplates\EventTemplateResource::class => ['events', 'event_templates', 10],

        Resources\Mailings\MailingResource::class => ['communication', null, 10],
        Resources\MailTemplates\MailTemplateResource::class => ['communication', null, 20],
        Resources\OutgoingMails\OutgoingMailResource::class => ['communication', null, 30],
        Resources\HeldMails\HeldMailResource::class => ['communication', null, 33],
        Resources\Letters\LetterResource::class => ['communication', null, 35],
        Resources\BadAddresses\BadAddressResource::class => ['communication', null, 40],
        Resources\Consents\ConsentResource::class => ['communication', null, 50],
        Pages\NewsletterSettingsPage::class => ['communication', null, 60],

        // Package 19b: the area Accounting has its own menu of ten sections with tabs (FinanceMenu); here only which pages belong to it.
        Resources\Accounts\AccountResource::class => ['finance', null, 10],
        Pages\OpeningBalancePage::class => ['finance', null, 15],
        Pages\AccountingReportsPage::class => ['finance', null, 20],
        Resources\JournalEntries\JournalEntryResource::class => ['finance', null, 30],
        Resources\SupplierInvoices\SupplierInvoiceResource::class => ['finance', null, 31],
        Resources\FixedAssets\FixedAssetResource::class => ['finance', null, 32],
        Pages\DeferralsPage::class => ['finance', null, 33],
        Resources\Invoices\InvoiceResource::class => ['finance', null, 40],
        Resources\Refunds\RefundResource::class => ['finance', null, 41],
        Resources\ArchivedInvoices\ArchivedInvoiceResource::class => ['finance', null, 42],
        Resources\Organisations\OrganisationResource::class => ['finance', null, 43],
        Resources\Payments\PaymentResource::class => ['finance', null, 50],
        Resources\OutgoingPayments\OutgoingPaymentResource::class => ['finance', null, 51],
        Resources\ExpenseClaims\ExpenseClaimResource::class => ['finance', null, 60],
        Resources\Periods\PeriodResource::class => ['finance', null, 80],
        Pages\InvoiceSettingsPage::class => ['finance', null, 90],
        Resources\DocumentTemplates\DocumentTemplateResource::class => ['finance', null, 90],
        Pages\AccountingSettingsPage::class => ['finance', null, 91],
        Resources\CostCenters\CostCenterResource::class => ['finance', null, 92],
        Resources\Funds\FundResource::class => ['finance', null, 93],

        Pages\GlobalSettingsPage::class => ['administration', null, 10],
        Pages\OrganisationSettingsPage::class => ['administration', null, 20],
        Resources\Roles\RoleResource::class => ['administration', null, 30],
        Resources\MailAccounts\MailAccountResource::class => ['administration', null, 40],
        Pages\PrivacyPage::class => ['administration', null, 50],
        Resources\AuditEvents\AuditEventResource::class => ['administration', null, 60],
        Resources\ApiTokens\ApiTokenResource::class => ['administration', null, 70],
        Resources\Webhooks\WebhookResource::class => ['administration', null, 80],
        Resources\Automations\AutomationResource::class => ['administration', 'automations', 10],
        Resources\AutomationRuns\AutomationRunResource::class => ['administration', 'automations', 20],
        Pages\SystemStatusPage::class => ['administration', 'system', 10],
        Pages\BackupsPage::class => ['administration', 'system', 20],
        Pages\UpdatePage::class => ['administration', 'system', 30],
    ];

    /**
     * The pages of the accounting (0.33): while "Use accounting" is off they are gone – only invoices, payments, refunds,
     * the invoice archive and the invoice and accounting settings stay in the area Accounting.
     *
     * @var list<class-string>
     */
    public const array NEEDS_ACCOUNTING = [
        Resources\OutgoingPayments\OutgoingPaymentResource::class, Resources\JournalEntries\JournalEntryResource::class,
        Resources\ExpenseClaims\ExpenseClaimResource::class, Resources\SupplierInvoices\SupplierInvoiceResource::class,
        Resources\FixedAssets\FixedAssetResource::class, Pages\OpeningBalancePage::class, Pages\DeferralsPage::class,
        Pages\AccountingReportsPage::class, Resources\Accounts\AccountResource::class, Resources\CostCenters\CostCenterResource::class,
        Resources\Funds\FundResource::class, Resources\Periods\PeriodResource::class,
    ];

    /** Whether the page or resource is hidden because "Use accounting" is off. */
    public static function withoutAccounting(string $class): bool
    {
        return in_array($class, self::NEEDS_ACCOUNTING, true) && ! Accounting::used();
    }

    /**
     * Whether the page or resource is gone because its part of the accounting is switched off (N5: cost centres, funds; N11: expense
     * claims, fixed assets and deferrals) – also when its address is typed in; the menu leaves it out anyway (FinanceMenu).
     */
    public static function switchedOff(string $class): bool
    {
        return match ($class) {
            Resources\CostCenters\CostCenterResource::class => ! Accounting::costCenters(),
            Resources\Funds\FundResource::class => ! Accounting::funds(),
            Resources\ExpenseClaims\ExpenseClaimResource::class => ! Accounting::expenses(),
            Resources\FixedAssets\FixedAssetResource::class, Pages\DeferralsPage::class => ! Accounting::balanceSheet(),
            default => false,
        };
    }

    /** The area of a page or resource, or null (dashboard, user menu). */
    public static function of(string $class): ?string
    {
        return self::ITEMS[$class][0] ?? null;
    }

    public static function group(string $class): ?string
    {
        $group = self::ITEMS[$class][1] ?? null;

        return $group === null ? null : (string) __('admin.nav.'.$group);
    }

    public static function sort(string $class): ?int
    {
        return self::ITEMS[$class][2] ?? null;
    }

    /** The area of the page that is open now. */
    public static function current(): ?string
    {
        $class = request()->route()?->getControllerClass();
        if (! is_string($class) || ! class_exists($class)) {
            return null;
        }
        if (is_subclass_of($class, ResourcePage::class)) {
            $class = $class::getResource();
        }

        return self::of($class);
    }

    /** Whether the person may open the page or resource. */
    public static function allowed(string $class): bool
    {
        if (is_subclass_of($class, Resource::class) || is_subclass_of($class, Page::class)) {
            return $class::canAccess();
        }

        return false;
    }

    /**
     * The areas the person can open, each with its first page.
     *
     * @return array<string, array{label: string, icon: string, url: string, active: bool}>
     */
    public static function visible(): array
    {
        $current = self::current();
        $areas = [];
        foreach (self::AREAS as $area => $icon) {
            if ($area === 'finance') { // package 19b: the first section of its own menu the person may open
                $url = FinanceMenu::first();
                if ($url !== null) {
                    $areas[$area] = ['label' => (string) __('admin.areas.'.$area), 'icon' => $icon, 'url' => $url, 'active' => $current === $area];
                }

                continue;
            }
            $first = collect(self::ITEMS)->filter(fn (array $item) => $item[0] === $area)
                ->sortBy(fn (array $item) => [array_search($item[1], [null, ...self::GROUPS], true), $item[2]])
                ->keys()->first(fn (string $class) => self::allowed($class));
            $url = $first !== null ? $first::getUrl() : null;
            if (is_string($url)) {
                $areas[$area] = ['label' => (string) __('admin.areas.'.$area), 'icon' => $icon, 'url' => $url, 'active' => $current === $area];
            }
        }

        return $areas;
    }
}

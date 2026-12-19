<?php

namespace App\Support\System;

use App\Support\Schema\SchemaGuard;
use Filament\Pages\Page;

/**
 * Links to the documentation of the installed version (H03, V04). The website publishes the documentation of every
 * release under its full version number (docs/0.46.2/…) and of the development branch under docs/dev/…; links of the
 * old form with only the minor version (docs/0.46/…) redirect to the newest patch of that minor version.
 */
class Docs
{
    public const BASE = 'https://www.kasmin.org/docs/';

    /** Admin pages by the start of their route name (after "filament.admin."); the first match counts. */
    public const PAGES = [
        'pages.dashboard' => 'admin/dashboard-and-reports',
        'pages.reports' => 'admin/dashboard-and-reports',
        'pages.duplicates' => 'admin/registration',
        'pages.import' => 'admin/import',
        'resources.import-batches' => 'admin/import',
        'pages.notifications' => 'admin/mail',
        'pages.privacy' => 'admin/privacy',
        'resources.consents' => 'admin/privacy',
        'resources.audit-events' => 'admin/privacy',
        'resources.events.schedule' => 'admin/event-planning',
        'resources.events.groups' => 'admin/events',
        'resources.events.lists' => 'admin/lists',
        'resources.events.recurrence' => 'admin/calendar',
        'pages.calendar' => 'admin/calendar',
        'resources.event-templates' => 'admin/event-planning',
        'pages.settings.invoices' => 'admin/invoices',
        'pages.settings.accounting' => 'admin/accounting',
        'pages.settings.newsletter' => 'admin/newsletter',
        'pages.settings' => 'admin/system',
        'pages.system' => 'admin/system',
        'pages.backups' => 'admin/system',
        'pages.updates' => 'admin/system',
        'resources.api-tokens' => 'admin/api',
        'resources.webhooks' => 'admin/api',
        'resources.automation' => 'admin/automations',
        'resources.event' => 'admin/events',
        'resources.forms' => 'admin/forms',
        'resources.public-' => 'admin/registration',
        'resources.groups' => 'admin/groups',
        'resources.membership-types' => 'admin/memberships',
        'resources.person-fields' => 'admin/person-fields',
        'resources.people' => 'admin/registration',
        'resources.journal-entries' => 'admin/accounting',
        'resources.expense-claims' => 'admin/expenses',
        'resources.supplier' => 'admin/supplier-invoices',
        'resources.organisations' => 'admin/organisations',
        'resources.fixed-assets' => 'admin/fixed-assets',
        'resources.accounts' => 'admin/accounting',
        'resources.cost-centers' => 'admin/accounting',
        'resources.funds' => 'admin/accounting',
        'resources.periods' => 'admin/accounting',
        'pages.accounting' => 'admin/accounting',
        'resources.invoices' => 'admin/invoices',
        'resources.archived-invoices' => 'admin/import',
        'resources.payments' => 'admin/invoices',
        'resources.outgoing-payments' => 'admin/bank-reconciliation',
        'resources.refunds' => 'admin/invoices',
        'resources.roles' => 'admin/roles',
        'resources.mail' => 'admin/mail',
        'resources.outgoing-mails' => 'admin/mail',
        'resources.held-mails' => 'admin/mail',
        'resources.letters' => 'admin/letters',
        'resources.document-templates' => 'admin/templates',
        'resources.bad-addresses' => 'admin/mail',
    ];

    /**
     * Portal pages by their route name: the name itself or a name below it ("portal.child" also covers
     * "portal.child.answers"); the first match counts, so the more specific names come first.
     */
    public const PORTAL_PAGES = [
        'portal.profile' => 'portal/my-data',
        'portal.child.create' => 'portal/children',
        'portal.child.register' => 'portal/registrations',
        'portal.child.answers' => 'portal/registrations',
        'portal.child' => 'portal/children',
        'portal.form' => 'portal/forms',
        'portal.emergency' => 'portal/emergency-contacts',
        'portal.expenses' => 'portal/expenses',
        'portal.team' => 'portal/team',
        'portal.mail' => 'portal/messages',
        'portal' => 'portal/overview',
    ];

    /** The page in the language the interface is shown in: German readers get the German documentation. */
    public static function url(string $page, ?string $locale = null): string
    {
        $base = ($locale ?? app()->getLocale()) === 'de' ? str_replace('/docs/', '/de/docs/', self::BASE) : self::BASE;

        return $base.self::versionSlug().'/'.trim($page, '/').'/';
    }

    /** The full version, e.g. "0.46.2" for 0.46.2; "dev" for a development version (0.47.0-dev, 0.46.2+branch.abc1234). */
    public static function versionSlug(?string $version = null): string
    {
        $version ??= app(SchemaGuard::class)->codeVersion();

        return preg_match('/^\d+\.\d+\.\d+$/', $version) === 1 ? $version : 'dev';
    }

    /**
     * The documentation page for an admin page by its class – not by the route of the request: that is the one of Livewire as soon as somebody sorts a
     * table or opens a dialog, and the link "Help for this page" was gone.
     */
    public static function forPage(mixed $page): ?string
    {
        return is_string($page) && is_subclass_of($page, Page::class) ? self::forRoute($page::getRouteName()) : null;
    }

    /** The documentation page for an admin route, or null if there is none. */
    public static function forRoute(?string $route): ?string
    {
        $name = preg_replace('/^filament\.admin\./', '', (string) $route);
        foreach (self::PAGES as $prefix => $page) {
            if (str_starts_with((string) $name, $prefix)) {
                return self::url($page);
            }
        }

        return null;
    }

    /** The documentation page for a portal route (help link of the portal pages), or null for any other route. */
    public static function forPortalRoute(?string $route): ?string
    {
        $route = (string) $route;
        foreach (self::PORTAL_PAGES as $name => $page) {
            if ($route === $name || str_starts_with($route, $name.'.')) {
                return self::url($page);
            }
        }

        return null;
    }
}

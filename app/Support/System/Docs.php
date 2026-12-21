<?php

namespace App\Support\System;

use App\Support\Schema\SchemaGuard;
use Filament\Pages\Page;

/**
 * Links to the documentation of the installed version. The website publishes the documentation of every
 * release under its full version number (docs/0.46.2/…) and of the development branch under docs/dev/…; links of the
 * old form with only the minor version (docs/0.46/…) redirect to the newest patch of that minor version.
 */
class Docs
{
    public const BASE = 'https://www.kasmin.org/docs/';

    /** Admin pages by the start of their route name (after "filament.admin."); the first match counts. */
    public const PAGES = [
        'pages.dashboard' => 'administration/dashboard',
        'pages.reports' => 'administration/dashboard',
        'pages.duplicates' => 'people/people',
        'pages.import' => 'people/import',
        'resources.import-batches' => 'people/import',
        'pages.notifications' => 'communication/mail',
        'pages.privacy' => 'administration/privacy',
        'resources.audit-events' => 'administration/privacy',
        'resources.events.schedule' => 'events/templates',
        'resources.events.groups' => 'events/events',
        'resources.events.lists' => 'events/lists',
        'resources.events.recurrence' => 'events/calendar',
        'pages.calendar' => 'events/calendar',
        'resources.event-templates' => 'events/templates',
        'pages.settings.invoices' => 'money/invoices',
        'pages.settings.accounting' => 'accounting/chart-of-accounts',
        'pages.settings.newsletter' => 'communication/newsletter',
        'pages.settings' => 'administration/system',
        'pages.system' => 'administration/system',
        'pages.backups' => 'installation/backup',
        'pages.updates' => 'installation/upgrading',
        'resources.api-tokens' => 'api/tokens',
        'resources.webhooks' => 'api/webhooks',
        'resources.automation' => 'administration/automations',
        'resources.event' => 'events/events',
        'resources.forms' => 'events/forms',
        'resources.public-' => 'events/registration',
        'resources.groups' => 'people/groups',
        'resources.membership-types' => 'people/memberships',
        'resources.person-fields' => 'people/person-fields',
        'resources.people' => 'people/people',
        'resources.journal-entries' => 'accounting/bookings',
        'resources.expense-claims' => 'money/expenses',
        'resources.supplier' => 'money/organisations',
        'resources.organisations' => 'money/organisations',
        'resources.fixed-assets' => 'accounting/advanced',
        'resources.accounts' => 'accounting/chart-of-accounts',
        'resources.cost-centers' => 'accounting/chart-of-accounts',
        'resources.funds' => 'accounting/chart-of-accounts',
        'resources.periods' => 'accounting/bookings',
        'pages.accounting.deposits' => 'accounting/advanced',
        'pages.accounting.opening-balance' => 'accounting/closing',
        'pages.accounting' => 'accounting/reports',
        'resources.invoices' => 'money/invoices',
        'resources.archived-invoices' => 'people/import',
        'resources.payments' => 'money/payments',
        'resources.outgoing-payments' => 'money/payments',
        'resources.refunds' => 'money/invoices',
        'resources.roles' => 'administration/roles',
        'resources.mail-accounts' => 'installation/mail-server',
        'resources.mailings' => 'communication/mailings',
        'resources.mail' => 'communication/mail',
        'resources.outgoing-mails' => 'communication/mail',
        'resources.held-mails' => 'communication/mail',
        'resources.letters' => 'communication/letters',
        'resources.document-templates' => 'communication/templates',
        'resources.bad-addresses' => 'communication/mail',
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

    /** The page in the language the interface is shown in: German readers get the German documentation, except for the API, which is English only. */
    public static function url(string $page, ?string $locale = null): string
    {
        $german = ($locale ?? app()->getLocale()) === 'de' && ! str_starts_with(trim($page, '/'), 'api/');
        $base = $german ? str_replace('/docs/', '/de/docs/', self::BASE) : self::BASE;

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

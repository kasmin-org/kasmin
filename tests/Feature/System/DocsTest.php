<?php

namespace Tests\Feature\System;

use App\Support\System\Docs;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Context help: every admin page and every portal page links to the documentation of the installed version.
 */
class DocsTest extends TestCase
{
    public function test_the_version_decides_the_documentation(): void
    {
        // The website publishes every release under its full number (docs/0.46.2/…), not per minor version.
        $this->assertSame('0.22.3', Docs::versionSlug('0.22.3'));
        $this->assertSame('0.46.2', Docs::versionSlug('0.46.2'));
        $this->assertSame('dev', Docs::versionSlug('0.23.0-dev'));
        $this->assertSame('dev', Docs::versionSlug('0.46.2+feature-x.abc1234'));
        $this->assertSame('dev', Docs::versionSlug('unknown'));
        $this->assertStringEndsWith('/communication/mail/', Docs::url('communication/mail'));
        config(['kasmin.version' => '0.46.2']);
        $this->assertSame('https://www.kasmin.org/docs/0.46.2/communication/mail/', Docs::url('communication/mail', 'en'));
        $this->assertSame('https://www.kasmin.org/de/docs/0.46.2/communication/mail/', Docs::url('communication/mail', 'de'));
        // The API documentation is English only: German help links go to the English page.
        $this->assertSame('https://www.kasmin.org/docs/0.46.2/api/tokens/', Docs::url('api/tokens', 'de'));
    }

    public function test_every_admin_page_has_a_help_page_that_exists(): void
    {
        $missing = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = (string) $route->getName();
            if (! str_starts_with($name, 'filament.admin.pages.') && ! str_starts_with($name, 'filament.admin.resources.')) {
                continue;
            }
            $url = Docs::forRoute($name);
            if ($url === null) {
                $missing[] = $name;

                continue;
            }
            $page = trim(substr($url, strlen(Docs::BASE.Docs::versionSlug())), '/');
            $this->assertFileExists(base_path('docs/'.$page.'.md'), $name);
        }
        $this->assertSame([], $missing, 'admin pages without a help page');
    }

    public function test_every_portal_page_has_a_help_page_that_exists_in_both_languages(): void
    {
        $checked = 0;
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = (string) $route->getName();
            if ($name !== 'portal' && ! str_starts_with($name, 'portal.')) {
                continue;
            }
            $url = Docs::forPortalRoute($name);
            $this->assertNotNull($url, $name.' has no help page');
            $page = trim(substr((string) $url, strlen(Docs::BASE.Docs::versionSlug())), '/');
            $this->assertStringStartsWith('portal/', $page, $name);
            $this->assertFileExists(base_path('docs/'.$page.'.md'), $name);
            $this->assertFileExists(base_path('docs/de/'.$page.'.md'), $name);
            $checked++;
        }
        $this->assertGreaterThan(20, $checked, 'the portal routes were not found');
        foreach (Docs::PORTAL_PAGES as $page) {
            $this->assertFileExists(base_path('docs/'.$page.'.md'));
            $this->assertFileExists(base_path('docs/de/'.$page.'.md'));
        }
    }

    public function test_portal_routes_lead_to_their_page_of_the_handbook(): void
    {
        config(['kasmin.version' => '0.50.0']);
        $this->assertSame('https://www.kasmin.org/docs/0.50.0/portal/overview/', Docs::forPortalRoute('portal'));
        $this->assertSame('https://www.kasmin.org/docs/0.50.0/portal/my-data/', Docs::forPortalRoute('portal.profile'));
        $this->assertStringEndsWith('/portal/children/', (string) Docs::forPortalRoute('portal.child'));
        $this->assertStringEndsWith('/portal/children/', (string) Docs::forPortalRoute('portal.child.create'));
        $this->assertStringEndsWith('/portal/registrations/', (string) Docs::forPortalRoute('portal.child.register.form'));
        $this->assertStringEndsWith('/portal/registrations/', (string) Docs::forPortalRoute('portal.child.answers'));
        $this->assertStringEndsWith('/portal/forms/', (string) Docs::forPortalRoute('portal.form.edit'));
        $this->assertStringEndsWith('/portal/emergency-contacts/', (string) Docs::forPortalRoute('portal.emergency'));
        $this->assertStringEndsWith('/portal/expenses/', (string) Docs::forPortalRoute('portal.expenses'));
        $this->assertStringEndsWith('/portal/team/', (string) Docs::forPortalRoute('portal.team'));
        $this->assertStringEndsWith('/portal/messages/', (string) Docs::forPortalRoute('portal.mail'));
        // Only portal routes: not a route that merely starts with the same letters, not the login or a public form.
        $this->assertNull(Docs::forPortalRoute('portals'));
        $this->assertNull(Docs::forPortalRoute('login'));
        $this->assertNull(Docs::forPortalRoute('public.form'));
        $this->assertNull(Docs::forPortalRoute(null));
    }
}

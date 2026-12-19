<?php

namespace Tests\Feature\System;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\NotificationsPage;
use App\Filament\Support\Areas;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Filament\Facades\Filament;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Five areas at the top, the navigation on the left only of the open area (B11). */
class AreasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
    }

    private function user(string $role): Person
    {
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return self::loginAddress($person->id, $role.'@example.org');
    }

    public function test_every_page_of_the_admin_interface_belongs_to_an_area(): void
    {
        $panel = Filament::getPanel('admin');
        $this->assertNotNull($panel);
        $classes = [...$panel->getResources(), ...$panel->getPages()];
        $outside = array_values(array_diff($classes, array_keys(Areas::ITEMS), [Dashboard::class, NotificationsPage::class, \Filament\Pages\Dashboard::class]));
        $this->assertSame([], $outside, 'pages without an area');
        foreach (array_keys(Areas::ITEMS) as $class) {
            $this->assertTrue(class_exists($class), $class);
        }
    }

    /** @return array<string, array{0: string, 1: list<string>, 2: list<string>}> page, links in the navigation, links not in it */
    public static function areaPages(): array
    {
        return [
            'people' => ['/admin/people', ['/admin/groups', '/admin/duplicates', '/admin/membership-types', '/admin/forms', '/admin/public-submissions'], ['/admin/roles', '/admin/refunds', '/admin/households']],
            'events' => ['/admin/events', ['/admin/event-series', '/admin/event-templates', '/admin/reports'], ['/admin/refunds', '/admin/forms', '/admin/automations']],
            'communication' => ['/admin/mailings', ['/admin/mail-templates', '/admin/outgoing-mails', '/admin/consents'], ['/admin/event-series']],
            'finance' => ['/admin/invoices', ['/admin/refunds', '/admin/settings/invoices'], ['/admin/groups']],
            'administration' => ['/admin/roles', ['/admin/settings/global', '/admin/settings/organisation', '/admin/system', '/admin/backups', '/admin/updates', '/admin/api-tokens', '/admin/automations'], ['/admin/refunds']],
        ];
    }

    /**
     * @param  list<string>  $in
     * @param  list<string>  $out
     */
    #[DataProvider('areaPages')]
    public function test_the_left_navigation_shows_only_the_open_area(string $page, array $in, array $out): void
    {
        $html = (string) $this->actingAs($this->user('administrator'))->withSession(['two_factor_passed' => true])->get($page)->assertOk()->getContent();
        foreach (array_keys(Areas::AREAS) as $area) {
            $this->assertStringContainsString('data-area="'.$area.'"', $html, $area);
        }
        foreach ($in as $link) {
            $this->assertStringContainsString('href="'.url($link).'"', $html, $link);
        }
        foreach ($out as $link) {
            $this->assertStringNotContainsString('href="'.url($link).'"', $html, $link);
        }
    }

    public function test_the_dashboard_shows_the_areas_and_the_notifications_are_in_the_user_menu(): void
    {
        $html = (string) $this->actingAs($this->user('administrator'))->withSession(['two_factor_passed' => true])->get('/admin')->assertOk()->getContent();
        $this->assertStringContainsString('data-areas-menu', $html);
        $this->assertStringContainsString(url('/admin/notifications'), $html);
    }

    /** 02d: the dashboard has no entry among the areas at the top; the logo leads to it and says so. */
    public function test_the_logo_leads_to_the_dashboard_and_the_top_bar_has_only_the_areas(): void
    {
        $html = (string) $this->actingAs($this->user('administrator'))->withSession(['two_factor_passed' => true])->get('/admin/people')->assertOk()->getContent();
        $xpath = $this->dom($html);

        $top = $xpath->query('//*[@data-areas]//a');
        $this->assertNotFalse($top);
        $links = [];
        foreach ($top as $a) {
            $links[] = $a instanceof DOMElement ? $a->getAttribute('href') : '';
        }
        $this->assertCount(count(Areas::AREAS), $links);
        $this->assertNotContains(Dashboard::getUrl(), $links);
        $this->assertNotContains(url('/admin'), $links);
        $this->assertStringNotContainsString('Dashboard', (string) $xpath->evaluate('string(//*[@data-areas])'));

        $brand = $xpath->query('//nav[contains(@class, "fi-topbar")]//a[.//img[@data-brand]]');
        $this->assertNotFalse($brand);
        $this->assertSame(1, $brand->length);
        $link = $brand->item(0);
        $this->assertInstanceOf(DOMElement::class, $link);
        $this->assertSame(Dashboard::getUrl(), $link->getAttribute('href'));
        $this->assertSame(url('/admin'), Dashboard::getUrl());
        $this->assertSame('Kasmin – go to the dashboard', $xpath->evaluate('string(.//img[@data-brand]/@alt)', $link));

        // On the phone the dashboard stays in the menu with the areas.
        $menu = $xpath->query('//*[@data-areas-menu]//a[@href="'.url('/admin').'"]');
        $this->assertNotFalse($menu);
        $this->assertSame(1, $menu->length);
    }

    /** 02d: next to the search field there is a button for small screens; Ctrl+K / Cmd+K opens the search. */
    public function test_the_search_can_shrink_to_a_button(): void
    {
        $html = (string) $this->actingAs($this->user('administrator'))->withSession(['two_factor_passed' => true])->get('/admin/people')->assertOk()->getContent();
        $xpath = $this->dom($html);
        $toggle = $xpath->query('//*[contains(@class, "fi-global-search-ctn")]/button[@data-search-toggle]');
        $this->assertNotFalse($toggle);
        $this->assertSame(1, $toggle->length);
        $button = $toggle->item(0);
        $this->assertInstanceOf(DOMElement::class, $button);
        // Only for the mouse: keyboard and screen reader users reach the search field itself.
        $this->assertSame('-1', $button->getAttribute('tabindex'));
        $this->assertSame('true', $button->getAttribute('aria-hidden'));
        $field = $xpath->query('//*[contains(@class, "fi-global-search-ctn")]//input[@type="search"]');
        $this->assertNotFalse($field);
        $this->assertSame(1, $field->length);
        $this->assertSame(['mod+k'], Filament::getPanel('admin')?->getGlobalSearchKeyBindings());
    }

    private function dom(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();

        return new DOMXPath($dom);
    }

    public function test_administration_is_not_shown_to_roles_without_any_page_of_it(): void
    {
        $treasurer = $this->user('treasurer');
        $this->actingAs($treasurer)->withSession(['two_factor_passed' => true]);
        $areas = array_keys(Areas::visible());
        $this->assertContains('finance', $areas);
        $this->assertNotContains('administration', $areas);
        $html = (string) $this->withSession(['two_factor_passed' => true])->get('/admin/invoices')->assertOk()->getContent();
        $this->assertStringNotContainsString('data-area="administration"', $html);
        $this->assertStringContainsString('data-area="finance"', $html);
    }
}

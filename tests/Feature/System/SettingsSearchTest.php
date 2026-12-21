<?php

namespace Tests\Feature\System;

use App\Filament\Pages\AccountingSettingsPage;
use App\Filament\Pages\GlobalSettingsPage;
use App\Filament\Pages\InvoiceSettingsPage;
use App\Filament\Pages\OrganisationSettingsPage;
use App\Filament\Pages\PrivacyPage;
use App\Filament\Resources\MailAccounts\MailAccountResource;
use App\Filament\Support\SettingsSearch;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The search field of the settings pages finds matches on the other settings pages – read from
 * the page schemas once per language and version, only the pages a person may open.
 */
class SettingsSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
    }

    private function person(string $role, string $email): Person
    {
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return self::loginAddress($person->id, $email);
    }

    public function test_the_index_holds_sections_and_fields_of_every_settings_page(): void
    {
        $index = SettingsSearch::index();
        $pages = array_unique(array_column($index, 'page'));
        foreach (SettingsSearch::PAGES as $class) {
            $this->assertContains($class, $pages, $class.' is missing in the index');
        }
        // A field with its section, label and hint (hint icon) – from the schema, not a rendered page.
        $public = collect($index)->firstWhere('field', __('admin.settings.public_url'));
        $this->assertNotNull($public);
        $this->assertSame(GlobalSettingsPage::class, $public['page']);
        $this->assertSame(__('admin.settings.system'), $public['section']);
        $this->assertStringContainsString(mb_strtolower(__('admin.settings.public_url_hint')), $public['text']);
        // A section heading of its own, and a field of the mail sending page (a resource form).
        $this->assertNotNull(collect($index)->first(fn ($e) => $e['page'] === OrganisationSettingsPage::class && $e['field'] === null && $e['section'] === __('admin.settings.retention')));
        $this->assertNotNull(collect($index)->first(fn ($e) => $e['page'] === MailAccountResource::class && $e['field'] === __('admin.mail.from_address')));
        $this->assertNotNull(collect($index)->first(fn ($e) => $e['page'] === PrivacyPage::class && $e['section'] === __('privacy.requests')));
    }

    public function test_the_index_is_built_once_per_language_and_version(): void
    {
        SettingsSearch::index();
        $this->assertTrue(Cache::has(SettingsSearch::cacheKey()));
        $this->assertStringContainsString(':'.config('kasmin.version').':en:', SettingsSearch::cacheKey());
        app()->setLocale('de');
        $german = SettingsSearch::index();
        $this->assertNotNull(collect($german)->firstWhere('field', __('admin.settings.public_url', [], 'de')));
        $this->assertNull(collect($german)->firstWhere('field', __('admin.settings.public_url', [], 'en')));
    }

    public function test_only_pages_the_person_may_open_and_never_the_open_one(): void
    {
        $this->actingAs($this->person('administrator', 'admin@example.org'));
        $all = SettingsSearch::forBrowser(OrganisationSettingsPage::class);
        $this->assertNotContains(OrganisationSettingsPage::getUrl(), array_column($all, 'url'));
        $this->assertContains(GlobalSettingsPage::getUrl(), array_column($all, 'url'));

        // A treasurer opens the invoice and accounting settings, not the global ones or the mail sending.
        $this->actingAs($this->person('treasurer', 'money@example.org'));
        $urls = array_unique(array_column(SettingsSearch::forBrowser(InvoiceSettingsPage::class), 'url'));
        $this->assertContains(AccountingSettingsPage::getUrl(), $urls);
        $this->assertNotContains(GlobalSettingsPage::getUrl(), $urls);
        $this->assertNotContains(MailAccountResource::getUrl(), $urls);
        $this->assertSame([], SettingsSearch::search(SettingsSearch::forBrowser(InvoiceSettingsPage::class), __('admin.settings.public_url')));
    }

    public function test_the_board_edits_the_settings_but_not_the_mail_accounts(): void
    {
        // Whoever edits a mail account could point its server elsewhere and get the stored password: administrators only.
        $this->actingAs($this->person('board', 'board@example.org'));
        $this->get(OrganisationSettingsPage::getUrl())->assertOk();
        $this->get(MailAccountResource::getUrl())->assertForbidden();
        $this->get(MailAccountResource::getUrl('create'))->assertForbidden();
        $this->assertNotContains(MailAccountResource::getUrl(), array_column(SettingsSearch::forBrowser(OrganisationSettingsPage::class), 'url'));
    }

    public function test_a_search_finds_the_field_with_its_page_and_section(): void
    {
        $this->actingAs($this->person('administrator', 'admin@example.org'));
        $found = SettingsSearch::search(SettingsSearch::forBrowser(OrganisationSettingsPage::class), 'public address');
        $this->assertNotEmpty($found);
        $this->assertSame(__('admin.settings.global_page'), $found[0]['page']);
        $this->assertSame(__('admin.settings.system'), $found[0]['section']);
        $this->assertSame(__('admin.settings.public_url'), $found[0]['field']);
        // A word of the hint finds the field as well; every word must match.
        $this->assertNotEmpty(SettingsSearch::search(SettingsSearch::forBrowser(null), 'links mails certificate'));
        $this->assertSame([], SettingsSearch::search(SettingsSearch::forBrowser(null), 'public zzzz'));
        $this->assertLessThanOrEqual(SettingsSearch::MAX_RESULTS, count(SettingsSearch::search(SettingsSearch::forBrowser(null), 'e')));
        $this->assertSame('#in=System&find=Public%20URL', SettingsSearch::fragment('System', 'Public URL'));
    }

    public function test_the_settings_pages_show_the_field_with_the_index_of_the_other_pages(): void
    {
        $this->actingAs($this->person('administrator', 'admin@example.org'));
        $this->get('/admin/settings/organisation')->assertOk()->assertSeeHtml('data-settings-search')->assertSeeHtml(__('admin.settings.search_elsewhere'));
        // The mail sending (a resource) has the field, the data-protection page only reads the link to a section.
        $this->get(MailAccountResource::getUrl('create'))->assertOk()->assertSeeHtml('data-settings-search');
        $this->get(PrivacyPage::getUrl())->assertOk()->assertSeeHtml('data-settings-search-box')->assertDontSeeHtml('data-settings-search ');
    }
}

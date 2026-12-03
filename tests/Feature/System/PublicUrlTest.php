<?php

namespace Tests\Feature\System;

use App\Filament\Pages\GlobalSettingsPage;
use App\Models\Person;
use App\Models\Role;
use App\Models\SystemNotification;
use App\Support\Install\Defaults;
use App\Support\Settings;
use App\Support\System\PublicUrl;
use App\Support\System\SystemNotifications;
use App\Support\System\SystemStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Feedback round 02e, item 5: the public address is required. The global settings refuse an empty or unusable one; an
 * installation without one gets a proposal, a red line in the system status and one notification until it is confirmed.
 */
class PublicUrlTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        config(['kasmin.app_url' => 'https://env.example.org']);
    }

    private function administrator(): Person
    {
        $person = Person::factory()->create(['locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);

        return self::loginAddress($person->id, 'admin@example.org');
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public static function addresses(): array
    {
        return [
            'https' => ['https://camp.example.org', true], 'slash at the end' => ['https://camp.example.org/', true], 'port' => ['https://camp.example.org:8443', true],
            'folder' => ['https://example.org/camp', true], 'localhost' => ['http://localhost:8080', true], 'dev host' => ['http://kasmin.localhost', true],
            'http' => ['http://camp.example.org', false], 'no scheme' => ['camp.example.org', false], 'ftp' => ['ftp://camp.example.org', false],
            'query' => ['https://camp.example.org/?x=1', false], 'fragment' => ['https://camp.example.org/#a', false], 'user' => ['https://me:pw@camp.example.org', false],
            'admin page' => ['https://camp.example.org/admin/settings', false], 'public folder' => ['https://camp.example.org/public', false],
            'install' => ['https://camp.example.org/install', false], 'space' => ['https://camp example.org', false], 'empty' => ['', false],
        ];
    }

    #[DataProvider('addresses')]
    public function test_which_addresses_can_be_the_public_address(string $url, bool $valid): void
    {
        $this->assertSame($valid, PublicUrl::problem($url) === null, $url.': '.PublicUrl::problem($url));
    }

    public function test_without_an_address_the_system_status_is_red_with_the_proposal_and_admins_are_told_once(): void
    {
        $this->administrator();
        $check = collect(app(SystemStatus::class)->checks())->firstWhere('key', 'public_url');
        $this->assertIsArray($check);
        $this->assertSame('error', $check['status']);
        $this->assertStringContainsString('https://env.example.org', $check['detail'], 'APP_URL is the proposal');
        $this->assertStringContainsString('#in=System&find=Public%20URL', $check['url']);

        app(SystemStatus::class)->notify(app(SystemNotifications::class));
        app(SystemStatus::class)->notify(app(SystemNotifications::class));
        $notification = SystemNotification::query()->where('key', 'public_url_missing')->sole();
        $this->assertSame('danger', $notification->level);
        $this->assertNull($notification->resolved_at);
        $this->assertSame(1, DB::table('system_notification_person')->where('system_notification_id', $notification->id)->whereNotNull('mailed_at')->count(), 'mailed once');

        PublicUrl::confirm('https://camp.example.org');
        app(SystemStatus::class)->notify(app(SystemNotifications::class));
        $this->assertNotNull($notification->fresh()?->resolved_at);
        $this->assertSame('ok', PublicUrl::check()['status']);
        $this->assertStringContainsString('https://env.example.org', PublicUrl::check()['detail'], 'APP_URL differs and is named');
    }

    public function test_the_address_an_administrator_used_is_the_proposal_while_none_is_set(): void
    {
        $this->actingAs($this->administrator())->withSession(['two_factor_passed' => true]);
        $this->get('https://camp.example.org/admin')->assertOk();
        $this->assertSame('https://camp.example.org', Settings::get(PublicUrl::SEEN));
        $this->assertSame('https://camp.example.org', PublicUrl::proposal());

        // Set: nothing is remembered any more.
        PublicUrl::confirm('https://camp.example.org');
        $this->get('https://other.example.org/admin')->assertOk();
        $this->assertNull(Settings::get(PublicUrl::SEEN));
    }

    public function test_the_global_settings_need_a_usable_address_and_offer_the_proposal(): void
    {
        $this->actingAs($this->administrator())->withSession(['two_factor_passed' => true]);
        app(SystemNotifications::class)->raise('public_url_missing', 'danger', ['de' => 'x', 'en' => 'x'], ['de' => 'x', 'en' => 'x']);
        $page = Livewire::test(GlobalSettingsPage::class)->assertSet('data.public_url', 'https://env.example.org')
            ->assertSee(__('system.public_url.proposed'));
        $page->set('data.public_url', '')->call('save')->assertHasFormErrors(['public_url' => 'required']);
        $page->set('data.public_url', 'http://camp.example.org')->call('save')->assertHasFormErrors(['public_url']);
        $page->set('data.public_url', 'https://camp.example.org/admin')->call('save')->assertHasFormErrors(['public_url']);
        $page->set('data.public_url', ' https://camp.example.org/ ')->call('save')->assertHasNoFormErrors();
        Settings::flush();
        $this->assertSame('https://camp.example.org', Settings::get('public_url'));
        $this->assertNotNull(SystemNotification::query()->where('key', 'public_url_missing')->value('resolved_at'), 'confirmed: the notification is done');
        Livewire::test(GlobalSettingsPage::class)->assertSet('data.public_url', 'https://camp.example.org')->assertDontSee(__('system.public_url.proposed'));
    }

    public function test_an_address_stored_before_that_is_not_allowed_any_more_stays_in_use_but_is_red(): void
    {
        Settings::set('public_url', 'http://camp.example.org');
        $this->assertSame('http://camp.example.org', PublicUrl::forLinks());
        $this->assertSame('error', PublicUrl::check()['status']);
        $this->assertStringContainsString('https://', PublicUrl::check()['detail']);
    }

    public function test_the_web_cron_makes_links_with_the_public_address(): void
    {
        PublicUrl::confirm('https://camp.example.org');
        PublicUrl::useForLinks();
        $this->assertSame('https://camp.example.org/portal', url('/portal'));
        URL::useOrigin(null);
        URL::forceScheme(null);
    }
}

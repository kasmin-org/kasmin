<?php

namespace Tests\Feature\System;

use App\Filament\Pages\SystemStatusPage;
use App\Filament\Resources\People\Pages\ListPeople;
use App\Livewire\SystemNotificationsPopup;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Models\Role;
use App\Models\SystemNotification;
use App\Support\Accounting\FourEyes;
use App\Support\Accounting\Retention;
use App\Support\Forms\FieldLabels;
use App\Support\Install\Defaults;
use App\Support\People\MembershipOverlaps;
use App\Support\Proxy\ProxyMonitor;
use App\Support\Settings;
use App\Support\System\Docs;
use App\Support\System\NotificationTargets;
use App\Support\System\Releases;
use App\Support\System\SystemNotifications;
use App\Support\System\SystemStatus;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Lang;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Package 16: the buttons of the system notifications name their goal (3), no notification twice on the dashboard (2),
 * dismissed notifications can be shown again (4).
 */
class NotificationButtonsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->artisan('kasmin:upgrade', ['--no-backup' => true])->run(); // @phpstan-ignore method.nonObject
        Http::fake([
            'endoflife.date/*' => Http::response([['cycle' => PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION, 'eol' => now()->addYears(2)->toDateString()],
                ['cycle' => '1.0', 'eol' => now()->subYears(9)->toDateString()]]),
            'api.github.com/*' => Http::response([['tag_name' => 'v99.0.0', 'html_url' => 'https://github.com/kasmin-org/kasmin/releases/tag/v99.0.0', 'assets' => []]]),
        ]);
        Cache::flush();
        app(Releases::class)->check();
        $this->withoutMiddleware(AuthenticateSession::class);
    }

    private function administrator(string $email): Person
    {
        $person = Person::factory()->create(['locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);

        return self::loginAddress($person->id, $email);
    }

    private static function html(OutgoingMail $mail): string
    {
        $html = $mail->getAttribute('html');

        return is_string($html) ? $html : '';
    }

    /** @return array{de: string, en: string} */
    private static function text(string $en): array
    {
        return ['de' => $en, 'en' => $en];
    }

    public function test_every_notification_kasmin_raises_has_a_button_that_names_its_goal(): void
    {
        // Every key passed to raise() in the code, as a string or a constant.
        $keys = [];
        foreach (File::allFiles(app_path()) as $file) {
            preg_match_all('/raise\(\s*(?:\'([a-z_]+:?)\'?|self::([A-Z_]+)|([A-Za-z]+)::([A-Z_]+))/', $file->getContents(), $m, PREG_SET_ORDER);
            foreach ($m as $match) {
                $keys[] = match (true) {
                    ($match[1] ?? '') !== '' => $match[1],
                    ($match[2] ?? '') !== '' => basename($file->getFilename(), '.php').'::'.$match[2],
                    default => ($match[3] ?? '').'::'.($match[4] ?? ''),
                };
            }
        }
        $constants = ['ProxyMonitor::UNSET' => ProxyMonitor::UNSET, 'ProxyMonitor::DIRECT' => ProxyMonitor::DIRECT, 'ProxyMonitor::STALE' => ProxyMonitor::STALE,
            'FourEyes::NOTIFICATION' => FourEyes::NOTIFICATION, 'DocumentBookings::NOTIFICATION' => 'accounting_booking', 'FieldLabels::NOTIFICATION' => FieldLabels::NOTIFICATION,
            'MembershipOverlaps::NOTIFICATION' => MembershipOverlaps::NOTIFICATION, 'Retention::CHOOSE' => Retention::CHOOSE];
        $keys = array_map(fn (string $k) => $constants[$k] ?? (str_contains($k, '::') ? $this->fail('unknown constant '.$k) : $k), array_unique($keys));
        // Raised with a suffix (php_lowest:8.3, kasmin_update:1.2.3), and the notifications of earlier updates (migrations).
        $keys = [...$keys, 'php_lowest:8.3', 'kasmin_update:1.2.3', 'signup_form_off', 'expense_flat_rates_moved', 'one_legal_guardian_per_child', 'email_case_collisions', Retention::CHOOSE];
        $this->assertGreaterThanOrEqual(15, count($keys));
        foreach ($keys as $key) {
            $links = NotificationTargets::for($key);
            $this->assertNotNull($links['url'], $key);
            $this->assertContains($links['action'], NotificationTargets::ACTIONS, $key);
            foreach (['de', 'en'] as $locale) {
                $this->assertTrue(Lang::has('system.notification_actions.'.$links['action'], $locale, false), $key.' '.$locale);
            }
        }
        // Where Kasmin has the setting, the button leads there – the guide is only the small second link.
        $this->assertStringEndsWith('/admin/settings/global#proxy', (string) NotificationTargets::for(ProxyMonitor::DIRECT)['url']);
        $this->assertSame(['key_backup', 'guide'], [NotificationTargets::for('app_key_not_saved')['action'], NotificationTargets::for('app_key_not_saved')['second_action']]);
        $this->assertSame(url('/admin/updates'), NotificationTargets::for('kasmin_update:99.0.0')['url'], 'the update page, not GitHub');
        // Nothing to set in Kasmin: the guide and the system status.
        foreach (['cron_missing', 'cron_too_short', 'php_lowest:8.3', 'app_debug', 'database_version', 'files_exposed'] as $key) {
            $links = NotificationTargets::for($key);
            $this->assertSame(['guide_open', url('/admin/system'), 'system_status'], [$links['action'], $links['second_url'], $links['second_action']], $key);
            $this->assertStringStartsWith(Docs::BASE, (string) $links['url'], $key);
        }
        $this->assertNull(NotificationTargets::for('something_else')['url']);
    }

    public function test_cards_and_mails_show_the_button_and_the_second_link_instead_of_learn_more(): void
    {
        $admin = $this->administrator('admin@example.org');
        app(SystemStatus::class)->notify(app(SystemNotifications::class));
        $key = SystemNotification::query()->where('key', 'app_key_not_saved')->sole();
        $this->assertSame([url('/admin/backups').'#key-backup', 'key_backup'], [$key->url, $key->action]);
        $this->assertSame([['url' => url('/admin/backups').'#key-backup', 'label' => 'Save the key', 'external' => false],
            ['url' => (string) $key->second_url, 'label' => 'Guide', 'external' => true]], $key->links());
        $this->assertSame('Schlüssel sichern', $key->links('de')[0]['label']);
        $update = SystemNotification::query()->where('key', 'kasmin_update:99.0.0')->sole();
        $this->assertSame([['url' => url('/admin/updates'), 'label' => 'Open the update', 'external' => false]], $update->links());

        $mail = OutgoingMail::query()->where('to_address', 'admin@example.org')->where('subject', 'like', '%'.$key->text('title', 'en'))->sole();
        $this->assertStringContainsString('Save the key: <a href="'.url('/admin/backups').'#key-backup">', self::html($mail));
        $this->assertStringContainsString('Guide: <a href="'.e((string) $key->second_url).'">', self::html($mail));
        $cron = OutgoingMail::query()->where('to_address', 'admin@example.org')->where('subject', 'like', '%Cron job not configured')->sole();
        $this->assertStringContainsString('Open the guide: ', self::html($cron));
        $this->assertStringContainsString('Open the system status: <a href="'.url('/admin/system').'">', self::html($cron));

        $this->actingAs($admin)->withSession(['two_factor_passed' => true])->get('/admin')->assertOk()
            ->assertSeeHtml('data-notification-button')->assertSee('Save the key')->assertSee('Open the update')->assertSee('Open the guide')
            ->assertDontSee('Learn more');
    }

    public function test_the_update_gives_the_open_notifications_their_buttons(): void
    {
        $row = fn (string $key, ?string $url, ?string $resolved = null) => ['key' => $key, 'level' => 'warning', 'title' => '{"de":"x","en":"x"}', 'message' => '{"de":"x","en":"x"}',
            'url' => $url, 'resolved_at' => $resolved, 'created_at' => now(), 'updated_at' => now()];
        DB::table('system_notifications')->insert([
            $row('cron_missing', 'https://www.kasmin.org/docs/0.40.0/admin/hosting/'),
            $row('kasmin_update:99.0.0', 'https://github.com/kasmin-org/kasmin/releases/tag/v99.0.0'),
            $row('signup_form_off', '/admin/public-forms'),
            $row(MembershipOverlaps::NOTIFICATION, url('/admin/system')),
            $row('from_a_newer_version', '/admin/somewhere'),
            $row('app_debug', 'https://www.kasmin.org/docs/0.40.0/admin/system/', '2027-01-01 00:00:00'),
        ]);
        (require database_path('migrations/2028_02_20_000100_name_the_goal_of_system_notifications.php'))->up(); // @phpstan-ignore method.nonObject
        $get = fn (string $key) => SystemNotification::query()->where('key', $key)->sole();
        $this->assertSame(['guide_open', url('/admin/system'), 'system_status'], [$get('cron_missing')->action, $get('cron_missing')->second_url, $get('cron_missing')->second_action]);
        $this->assertTrue(str_starts_with((string) $get('cron_missing')->url, Docs::url('admin/hosting')), 'the guide of the installed version');
        $this->assertSame([url('/admin/updates'), 'update'], [$get('kasmin_update:99.0.0')->url, $get('kasmin_update:99.0.0')->action]);
        $this->assertSame([url('/admin/public-forms'), 'public_forms'], [$get('signup_form_off')->url, $get('signup_form_off')->action]);
        $this->assertSame(MembershipOverlaps::peopleUrl(), $get(MembershipOverlaps::NOTIFICATION)->url);
        $this->assertSame(['/admin/somewhere', null], [$get('from_a_newer_version')->url, $get('from_a_newer_version')->action]);
        $this->assertSame('Open', $get('from_a_newer_version')->links()[0]['label']);
        $this->assertNull($get('app_debug')->action, 'a resolved one stays as it was');
        // A second run changes nothing.
        (require database_path('migrations/2028_02_20_000100_name_the_goal_of_system_notifications.php'))->up(); // @phpstan-ignore method.nonObject
        $this->assertSame('update', $get('kasmin_update:99.0.0')->action);
    }

    public function test_the_button_about_overlapping_memberships_opens_the_filtered_list_of_people(): void
    {
        $admin = $this->administrator('admin@example.org');
        $type = MembershipType::query()->create(['name' => 'Member', 'validity' => 'year']);
        $other = MembershipType::query()->create(['name' => 'Supporter', 'validity' => 'year']);
        $both = Person::factory()->create(['first_name' => 'Overlapping', 'last_name' => 'Twice']);
        $fine = Person::factory()->create(['first_name' => 'Single', 'last_name' => 'Once']);
        Membership::query()->insert([
            ['person_id' => $both->id, 'membership_type_id' => $type->id, 'starts_on' => '2026-01-01', 'created_at' => now(), 'updated_at' => now()],
            ['person_id' => $both->id, 'membership_type_id' => $other->id, 'starts_on' => '2026-06-01', 'created_at' => now(), 'updated_at' => now()],
            ['person_id' => $fine->id, 'membership_type_id' => $type->id, 'starts_on' => '2026-01-01', 'created_at' => now(), 'updated_at' => now()],
        ]);
        MembershipOverlaps::notify(app(SystemNotifications::class));
        $notification = SystemNotification::query()->where('key', MembershipOverlaps::NOTIFICATION)->sole();
        $this->assertSame([MembershipOverlaps::peopleUrl(), 'overlapping_people', url('/admin/system')], [$notification->url, $notification->action, $notification->second_url]);

        $this->actingAs($admin)->withSession(['two_factor_passed' => true]);
        Livewire::withQueryParams(['filters' => [MembershipOverlaps::FILTER => ['isActive' => 'true']]])->test(ListPeople::class)
            ->assertCanSeeTableRecords([$both])->assertCanNotSeeTableRecords([$fine]);
        $this->get(MembershipOverlaps::peopleUrl())->assertOk()->assertSee('Twice')->assertDontSee('Once');
    }

    public function test_dismissed_notifications_are_counted_and_can_be_shown_again_by_the_person_itself(): void
    {
        $ada = $this->administrator('ada@example.org');
        $ben = $this->administrator('ben@example.org');
        $service = app(SystemNotifications::class);
        $cron = $service->raise('cron_missing', 'danger', self::text('Cron job not configured'), self::text('No cron job.'));
        $key = $service->raise('app_key_not_saved', 'warning', self::text('Key not saved'), self::text('Save the key.'));
        Cache::put('kasmin.system_check', true, 600); // the checks of the page are not part of this test

        $this->actingAs($ada)->withSession(['two_factor_passed' => true]);
        $this->assertNull(SystemStatusPage::getNavigationBadge());
        Livewire::test(SystemNotificationsPopup::class, ['dashboard' => true])->assertSee('Cron job not configured')->assertDontSeeHtml('data-hidden-notifications')
            ->call('dismiss', $cron->id)->assertDontSee('Cron job not configured')
            ->assertSee('1 dismissed notification is still open')->assertDontSee('No cron job.')
            ->call('toggleHidden')->assertSeeHtml('data-hidden-notification="cron_missing"')->assertSee('No cron job.')->assertSee('Show again')
            ->call('restore', $cron->id)->assertSeeHtml('data-system-notification="cron_missing"')->assertDontSeeHtml('data-hidden-notifications');
        // Only on the dashboard the line about the dismissed ones.
        $service->dismiss($cron, $ada);
        Livewire::test(SystemNotificationsPopup::class)->assertDontSee('Cron job not configured')->assertDontSeeHtml('data-hidden-notifications');
        $this->get('/admin')->assertOk()->assertSee('1 dismissed notification is still open');

        // The counter at the menu item, only for the person itself.
        $this->assertSame('1', SystemStatusPage::getNavigationBadge());
        $this->assertSame('1 dismissed system notification is still open', SystemStatusPage::getNavigationBadgeTooltip());
        $this->assertCount(2, $service->openFor($ben));
        $this->assertSame(0, $service->hiddenCount($ben));

        // The system status lists every open one, with "Dismiss" / "Show again", and no cards above it.
        $this->get('/admin/system')->assertOk()->assertSeeHtml('data-status-notification="cron_missing"')->assertSeeHtml('data-status-restore')
            ->assertSeeHtml('data-status-dismiss')->assertDontSeeHtml('data-system-notification=');
        Livewire::test(SystemStatusPage::class)->call('dismissNotification', $key->id);
        $this->assertSame('2', SystemStatusPage::getNavigationBadge());
        Livewire::test(SystemStatusPage::class)->call('restoreNotification', $cron->id);
        $this->assertSame(['app_key_not_saved'], $service->hiddenFor($ada)->pluck('key')->all());
        $this->assertSame(1, DB::table('system_notification_person')->where('person_id', $ada->id)->whereNotNull('mailed_at')->where('system_notification_id', $cron->id)->count(),
            'showing it again sends no second mail');

        // Resolved: gone for everybody, also from the counter; raised again: a card for everybody.
        $service->resolve('app_key_not_saved');
        $this->assertNull(SystemStatusPage::getNavigationBadge());
        $service->raise('app_key_not_saved', 'warning', self::text('Key not saved'), self::text('Save the key.'));
        $this->assertTrue($service->openFor($ada)->contains('key', 'app_key_not_saved'));

        // Somebody who is no administrator sees nothing and has no counter.
        $board = Person::factory()->create();
        $board->roleAssignments()->create(['role_id' => Role::query()->where('key', 'board')->value('id')]);
        $this->assertSame([0, 0], [$service->hiddenCount($board), $service->hiddenFor($board)->count()]);
    }

    /**
     * Review of package 16 (accessibility): the dismissed cards are dimmed by grey text and a dashed border, not by opacity (the
     * text keeps its contrast, also in the dark mode); links to the documentation and the button "Guide" tell screen readers that
     * they open a new tab.
     */
    public function test_review_p16_dimmed_cards_keep_their_contrast_and_new_tabs_are_announced(): void
    {
        $admin = $this->administrator('ada@example.org');
        $service = app(SystemNotifications::class);
        $cron = $service->raise('cron_missing', 'danger', self::text('Cron job not configured'), self::text('No cron job.'));
        Cache::put('kasmin.system_check', true, 600);
        $this->actingAs($admin)->withSession(['two_factor_passed' => true]);
        $service->dismiss($cron, $admin);

        $hidden = Livewire::test(SystemNotificationsPopup::class, ['dashboard' => true])->call('toggleHidden')->html();
        $this->assertStringContainsString('data-hidden-notification="cron_missing"', $hidden);
        $this->assertStringNotContainsString('opacity', $hidden);
        $this->assertStringNotContainsString('color:#4b5563', $hidden);
        $this->assertStringContainsString('dark:text-gray-300', $hidden);
        // "Open the guide" leads to the documentation (new tab), "Open the system status" stays in Kasmin.
        $this->assertSame(1, substr_count($hidden, '<span class="sr-only"> (opens in a new tab)</span>'));

        $status = (string) $this->get('/admin/system')->assertOk()->getContent();
        $this->assertStringNotContainsString('style="opacity:.75"', $status);
        $this->assertStringContainsString('(opens in a new tab)', $status);

        Settings::set('use_accounting', '1');
        $this->get('/admin/periods')->assertOk()->assertSeeHtml('data-guide-button')->assertSee('(opens in a new tab)');
        $this->assertSame('(öffnet in einem neuen Tab)', __('system.notifications.new_tab', [], 'de'));
    }

    public function test_the_yellow_band_of_the_proxy_is_left_out_on_the_dashboard_while_the_same_card_stands_there(): void
    {
        $admin = $this->administrator('admin@example.org');
        $warning = app(SystemNotifications::class)->raise(ProxyMonitor::UNSET, 'warning', self::text('Requests come through Cloudflare'), self::text('Choose Cloudflare.'));
        Cache::put('kasmin.system_check', true, 600);
        $this->actingAs($admin)->withSession(['two_factor_passed' => true]);
        $bands = fn (string $html) => substr_count($html, 'role="status" style="margin:1rem;padding:.75rem 1rem;border-radius:.5rem;background:#fff2b3');

        $dashboard = (string) $this->get('/admin')->assertOk()->getContent();
        $this->assertSame([0, 1], [$bands($dashboard), substr_count($dashboard, 'data-system-notification="'.ProxyMonitor::UNSET.'"')], 'only the card');
        $this->assertSame(1, $bands((string) $this->get('/admin/people')->assertOk()->getContent()), 'other pages keep the band');

        app(SystemNotifications::class)->dismiss($warning, $admin);
        $this->assertSame(1, $bands((string) $this->get('/admin')->assertOk()->getContent()), 'card dismissed: the band again');
        $this->assertSame(1, ProxyMonitor::band(false)->count());
        $this->assertSame(1, ProxyMonitor::band(true)->count());
    }
}

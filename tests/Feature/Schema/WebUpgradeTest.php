<?php

namespace Tests\Feature\Schema;

use App\Mail\LoginLinkMail;
use App\Models\Person;
use App\Models\Role;
use App\Support\Auth\LoginLinks;
use App\Support\Install\Defaults;
use App\Support\Schema\SchemaGuard;
use App\Support\Schema\SchemaStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Upgrade in the browser: the login stays open for administrators, who start the upgrade with a button.
 */
class WebUpgradeTest extends TestCase
{
    use RefreshDatabase;

    /** A migration that only changes data, so it can run again. */
    private const string MIGRATION = '2026_12_11_000100_remove_approval_links_from_stored_mails';

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        Storage::fake('local');
    }

    private function user(string $role): Person
    {
        $person = Person::factory()->create(['locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return self::loginAddress($person->id, $role.'@example.org');
    }

    private function newFilesInstalled(): void
    {
        DB::table('migrations')->where('migration', self::MIGRATION)->delete();
        $this->assertSame(SchemaStatus::UpgradeRequired, app(SchemaGuard::class)->status(fresh: true));
    }

    private function link(Person $user, string $purpose = 'login', string $scope = 'full'): string
    {
        return '/login/link/'.app(LoginLinks::class)->issue($user, $purpose, $scope)['token'];
    }

    public function test_login_page_stays_with_a_notice_and_everything_else_waits(): void
    {
        $this->newFilesInstalled();
        $this->get('/login')->assertOk()->assertSee('only administrators can log in')->assertSeeHtml('name="email"');
        $this->get('/')->assertRedirect('/system/upgrade');
        $this->get('/system/upgrade')->assertRedirect('/login');
        $this->get('/portal')->assertRedirect('/system/upgrade');
        $this->get('/register')->assertRedirect('/system/upgrade');
        $this->getJson('/api/v1/public/events')->assertStatus(503);
        $this->post('/livewire/update', [], ['X-Livewire' => 'true', 'Accept' => 'application/json'])->assertStatus(503);
        $this->get('/up')->assertOk();
        $this->post('/system/upgrade')->assertRedirect('/login');
        $this->assertSame(SchemaStatus::UpgradeRequired, app(SchemaGuard::class)->status(fresh: true));
    }

    public function test_only_administrators_get_a_link_and_can_log_in(): void
    {
        $admin = $this->user('administrator');
        $board = $this->user('board');
        $this->newFilesInstalled();
        Mail::fake();
        $this->post('/login', ['email' => $board->loginEmail()])->assertRedirect('/login/code');
        Mail::assertNothingSent();
        $this->post('/login', ['email' => $admin->loginEmail()])->assertRedirect('/login/code');
        Mail::assertSent(LoginLinkMail::class, 1);

        $this->post($this->link($board))->assertRedirect('/login')->assertSessionHasErrors('email');
        $this->assertGuest();
        // A link from an older mail is not enough.
        $this->post($this->link($admin, 'mail_link', 'limited'))->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_an_administrator_logs_in_and_upgrades_with_a_button(): void
    {
        $admin = $this->user('administrator');
        $this->newFilesInstalled();
        $this->post($this->link($admin))->assertRedirect('/system/upgrade');
        $this->get('/system/upgrade')->assertOk()->assertSee('Upgrade now')->assertSee('1 step')->assertDontSee('php artisan');
        $this->get('/admin')->assertRedirect('/system/upgrade');
        $this->post('/system/upgrade')->assertOk()->assertSee('Everybody can log in again')->assertDontSee('Upgrade now');
        $this->assertSame(SchemaStatus::Ok, app(SchemaGuard::class)->status(fresh: true));
        $this->assertNotEmpty(Storage::disk('local')->allFiles(), 'a backup was made first');
        $this->get('/system/upgrade')->assertRedirect('/admin');
        $this->get('/login')->assertDontSee('only administrators can log in');
    }

    public function test_an_administrator_enters_the_second_factor_before_the_upgrade(): void
    {
        config(['kasmin.second_factor' => true]);
        $admin = $this->user('administrator');
        $secret = (new Google2FA)->generateSecretKey(32);
        $admin->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->saveQuietly();
        $this->newFilesInstalled();
        // Whoever read the mailbox of an administrator but has no authenticator app does not run the upgrade.
        $this->post($this->link($admin))->assertRedirect(route('two-factor'));
        $this->post('/system/upgrade')->assertRedirect(route('two-factor'));
        $this->assertSame(SchemaStatus::UpgradeRequired, app(SchemaGuard::class)->status(fresh: true));
        $this->post(route('two-factor.verify'), ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertRedirect('/system/upgrade');
        $this->post('/system/upgrade')->assertOk();
        $this->assertSame(SchemaStatus::Ok, app(SchemaGuard::class)->status(fresh: true));
    }

    public function test_people_who_were_logged_in_before_cannot_upgrade(): void
    {
        $board = $this->user('board');
        $this->newFilesInstalled();
        $this->actingAs($board)->withSession(['login_scope' => 'full'])->post('/system/upgrade')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertSame(SchemaStatus::UpgradeRequired, app(SchemaGuard::class)->status(fresh: true));
        $this->actingAs($this->user('administrator'))->withSession(['login_scope' => 'limited'])->post('/system/upgrade')->assertRedirect('/login');
        $this->assertSame(SchemaStatus::UpgradeRequired, app(SchemaGuard::class)->status(fresh: true));
    }

    public function test_a_newer_database_still_stops_everything(): void
    {
        DB::table('migrations')->insert(['migration' => '2999_01_01_000000_from_a_newer_version', 'batch' => 99]);
        app(SchemaGuard::class)->status(fresh: true);
        $this->get('/login')->assertStatus(503)->assertDontSee('php artisan');
        $this->get('/system/upgrade')->assertStatus(503);
        $this->actingAs($this->user('administrator'))->get('/admin')->assertStatus(503);
        $this->getJson('/api/v1/public/events')->assertStatus(503);
    }

    public function test_old_installations_get_the_missing_standard_content_but_not_those_without(): void
    {
        $migration = '2026_12_14_000000_install_missing_defaults';
        $again = function () use ($migration): void {
            DB::table('migrations')->where('migration', $migration)->delete();
            $this->artisan('migrate', ['--force' => true]);
        };
        // Installed before the mail templates existed: the choice is recorded, the content is missing.
        DB::table('system_meta')->updateOrInsert(['key' => 'installed_defaults'], ['value' => 'en']);
        DB::table('mail_templates')->delete();
        DB::table('automations')->where('key', 'waitlist_offers')->delete();
        $again();
        $this->assertTrue(DB::table('mail_templates')->where('key', 'registration_confirmation')->exists());
        $this->assertTrue(DB::table('automations')->where('key', 'waitlist_offers')->exists());

        DB::table('system_meta')->where('key', 'installed_defaults')->update(['value' => 'none']);
        DB::table('mail_templates')->delete();
        $again();
        $this->assertSame(0, DB::table('mail_templates')->count());
    }
}

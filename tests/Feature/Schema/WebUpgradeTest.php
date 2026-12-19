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
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\LaterVersion;
use Tests\TestCase;

/**
 * Upgrade in the browser: the login stays open for administrators, who start the upgrade with a button.
 */
class WebUpgradeTest extends TestCase
{
    use LaterVersion, RefreshDatabase;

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

    /** N11 (51): a database of a version before 0.66 is neither upgraded nor used, and nothing in it changes. */
    public function test_a_database_of_a_version_before_0_66_is_refused(): void
    {
        DB::table('migrations')->insert(['migration' => SchemaGuard::FIRST_MIGRATION_BEFORE, 'batch' => 1]);
        $this->assertSame(SchemaStatus::DatabaseTooOld, app(SchemaGuard::class)->status(fresh: true));
        $this->get('/login')->assertStatus(503)->assertSee('created by a version of Kasmin before 0.66')->assertSee('Nothing was deleted');
        $this->get('/install')->assertStatus(503);
        $this->get('/system/upgrade')->assertStatus(503);
        $this->getJson('/api/v1/public/events')->assertStatus(503);
        $this->assertSame(1, Artisan::call('kasmin:upgrade', ['--no-backup' => true]));
        $this->assertStringContainsString('before 0.66', Artisan::output());
        $this->assertSame(1, Artisan::call('kasmin:container:setup'));
        $this->assertStringContainsString('before 0.66', Artisan::output());
    }
}

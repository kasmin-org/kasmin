<?php

namespace Tests\Feature\Auth;

use App\Models\Person;
use App\Models\RememberedDevice;
use App\Models\Role;
use App\Support\Auth\LoginLinks;
use App\Support\Auth\LoginLock;
use App\Support\Auth\PersonGuard;
use App\Support\Auth\RememberedDevices;
use App\Support\Install\Defaults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * 02b (c): a full portal login stays for 30 days from the last use of the device (sliding), not Laravel's 400 days.
 */
class RememberedDevicesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
    }

    private function guardian(string $email = 'kim@example.org'): Person
    {
        return self::loginAddress(Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'locale' => 'en']), $email);
    }

    private function recallerName(): string
    {
        /** @var PersonGuard $guard */
        $guard = auth()->guard();

        return $guard->getRecallerName();
    }

    /** Logs in with a login link (a full login) and returns the value of the remember cookie. */
    private function logIn(Person $person): string
    {
        ['token' => $token] = app(LoginLinks::class)->issue($person);
        $response = $this->post('/login/link/'.$token)->assertRedirect('/portal');

        return $this->cookieOf($response);
    }

    /** @param  TestResponse<Response>  $response */
    private function cookieOf(TestResponse $response): string
    {
        $cookie = $response->getCookie($this->recallerName());
        $this->assertNotNull($cookie, 'remember cookie sent');

        return (string) $cookie->getValue();
    }

    /** Cookies queued by an earlier request of the test stay in the jar; a real request starts without. */
    private function fresh(): void
    {
        app('cookie')->flushQueuedCookies();
    }

    /**
     * The next request in the same session (a real request builds the guard anew).
     *
     * @return TestResponse<Response>
     */
    private function again(string $uri = '/portal'): TestResponse
    {
        $this->fresh();
        auth()->forgetGuards();

        return $this->get($uri);
    }

    /**
     * A new request of the browser after its session ended: only the remember cookie is left.
     *
     * @return TestResponse<Response>
     */
    private function laterWith(string $cookie): TestResponse
    {
        $this->fresh();
        auth()->forgetGuards();
        $this->flushSession();

        return $this->withCookie($this->recallerName(), $cookie)->get('/portal');
    }

    public function test_a_full_login_is_remembered_for_thirty_days_not_four_hundred(): void
    {
        $person = $this->guardian();
        ['token' => $token] = app(LoginLinks::class)->issue($person);
        $response = $this->post('/login/link/'.$token)->assertRedirect('/portal');
        $cookie = $response->getCookie($this->recallerName(), false);
        $this->assertNotNull($cookie);
        // The browser keeps the cookie 30 days, not 400.
        $this->assertEqualsWithDelta(now()->addDays(30)->getTimestamp(), $cookie->getExpiresTime(), 5);
        $device = RememberedDevice::query()->sole();
        $this->assertSame($person->id, $device->person_id);
        $this->assertEqualsWithDelta(now()->addDays(30)->getTimestamp(), $device->expires_at?->getTimestamp(), 5);
        $this->assertEmpty($person->refresh()->getRememberToken(), 'no token of the person any more: one per device');
        $this->assertStringNotContainsString(explode('.', explode('|', $this->cookieOf($response))[1])[1], (string) $device->token_hash, 'only the hash is stored');
    }

    public function test_the_login_expires_thirty_days_after_the_last_use(): void
    {
        $person = $this->guardian();
        $cookie = $this->logIn($person);

        $this->travel(29)->days();
        $this->laterWith($cookie)->assertOk();
        $this->assertAuthenticatedAs($person);
        // Used on day 29: renewed with a new secret; the old cookie value is no longer the one the browser keeps.
        $device = RememberedDevice::query()->sole();
        $this->assertEqualsWithDelta(now()->addDays(30)->getTimestamp(), $device->expires_at?->getTimestamp(), 5);

        $this->travel(31)->days(); // day 60, not used since day 29
        $this->laterWith($cookie)->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_every_use_starts_the_thirty_days_again_and_rotates_the_secret(): void
    {
        $person = $this->guardian();
        $cookie = $this->logIn($person);
        $first = RememberedDevice::query()->sole()->token_hash;

        foreach ([20, 20, 20] as $days) { // days 20, 40 and 60: more than 30 days after the login, each within 30 days of the last use
            $this->travel($days)->days();
            $response = $this->laterWith($cookie)->assertOk();
            $this->assertAuthenticatedAs($person);
            $cookie = $this->cookieOf($response); // the renewed cookie
        }
        $device = RememberedDevice::query()->sole();
        $this->assertNotSame($first, $device->token_hash);
        $this->assertEqualsWithDelta(now()->addDays(30)->getTimestamp(), $device->expires_at?->getTimestamp(), 5);

        // The secret before the renewal works two more minutes (requests on their way), then no longer.
        $this->travel(3)->minutes();
        $old = $cookie;
        $this->travel(2)->days();
        $cookie = $this->cookieOf($this->laterWith($cookie)->assertOk());
        $this->assertNotSame($old, $cookie);
        $this->travel(3)->minutes();
        $this->laterWith($old)->assertRedirect('/login');
        $this->laterWith($cookie)->assertOk();
    }

    public function test_renewed_at_most_once_a_day(): void
    {
        $person = $this->guardian();
        $cookie = $this->logIn($person);
        $this->travel(5)->days();
        $cookie = $this->cookieOf($this->laterWith($cookie)->assertOk());
        $renewed = RememberedDevice::query()->sole()->renewed_at;
        $this->assertNotNull($renewed);

        // In the same session and in a new one on the same day: no new secret, no cookie, no write of the renewal.
        $hash = RememberedDevice::query()->sole()->token_hash;
        $this->travel(3)->hours();
        $this->again()->assertOk()->assertCookieMissing($this->recallerName());
        $this->laterWith($cookie)->assertOk()->assertCookieMissing($this->recallerName());
        $this->assertEquals($renewed, RememberedDevice::query()->sole()->renewed_at);
        $this->assertSame($hash, RememberedDevice::query()->sole()->token_hash);

        // A day later, still in the open session: renewed without a new login.
        $this->travel(22)->hours();
        $this->again()->assertOk()->assertCookie($this->recallerName());
        $this->assertNotSame($hash, RememberedDevice::query()->sole()->token_hash);
        $this->assertTrue(RememberedDevice::query()->sole()->renewed_at?->gt($renewed));
    }

    public function test_administrators_and_mail_links_are_never_remembered(): void
    {
        $admin = $this->guardian('admin@example.org');
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        ['token' => $token] = app(LoginLinks::class)->issue($admin);
        $this->post('/login/link/'.$token)->assertCookieMissing($this->recallerName());
        auth()->logout();

        $person = $this->guardian();
        ['token' => $mail] = app(LoginLinks::class)->issue($person, 'mail_link', 'limited');
        $this->post('/login/link/'.$mail)->assertRedirect('/portal')->assertCookieMissing($this->recallerName());
        $this->assertSame(0, RememberedDevice::query()->count());
    }

    public function test_somebody_who_got_an_administrative_role_is_no_longer_remembered(): void
    {
        $person = $this->guardian();
        $cookie = $this->logIn($person);
        auth()->forgetGuards();
        $this->flushSession();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->laterWith($cookie)->assertRedirect('/login');
        $this->assertSame(0, RememberedDevice::query()->count());
    }

    public function test_logging_out_ends_only_this_device_and_a_lock_ends_all(): void
    {
        $person = $this->guardian();
        $phone = $this->logIn($person);
        auth()->forgetGuards();
        $this->flushSession();
        $laptop = $this->logIn($person);
        $this->assertSame(2, RememberedDevice::query()->count());

        $this->post('/logout')->assertRedirect('/login');
        $this->assertSame(1, RememberedDevice::query()->count());
        $this->laterWith($laptop)->assertRedirect('/login');
        $this->laterWith($phone)->assertOk();

        LoginLock::endEverything($person);
        $this->assertSame(0, RememberedDevice::query()->count());
        $this->laterWith($phone)->assertRedirect('/login');
    }

    public function test_a_cookie_of_an_older_version_is_taken_over_with_thirty_days(): void
    {
        $person = $this->guardian();
        $person->forceFill(['remember_token' => 'old-token-of-the-person-0123456789'])->saveQuietly();
        /** @var PersonGuard $guard */
        $guard = auth()->guard();
        $old = $person->id.'|old-token-of-the-person-0123456789|'.$guard->hashPasswordForCookie('');

        $new = $this->cookieOf($this->laterWith($old)->assertOk());
        $this->assertAuthenticatedAs($person);
        $this->assertStringContainsString('.', explode('|', $new)[1]);
        $this->assertEqualsWithDelta(now()->addDays(30)->getTimestamp(), RememberedDevice::query()->sole()->expires_at?->getTimestamp(), 5);
        $this->laterWith($new)->assertOk();
    }

    public function test_the_list_of_devices_shows_until_when_and_logs_out_the_others(): void
    {
        config(['session.driver' => 'database']);
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = $this->guardian();
        // A phone remembered on 1 March 2027 and last used then; its session has ended.
        $this->travelTo('2027-03-01 10:00');
        [$phone] = RememberedDevices::create($person, null);
        $phone->forceFill(['device' => 'Safari, iOS'])->save();
        // This browser, remembered on 10 March at 9:00; a tablet without "remembered" (a link from a mail) used an hour ago.
        $this->travelTo('2027-03-10 09:00');
        [$laptop] = RememberedDevices::create($person, null);
        DB::table('sessions')->insert(['id' => 'tablet', 'user_id' => $person->id, 'ip_address' => '203.0.113.5',
            'user_agent' => 'Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0', 'payload' => '', 'last_activity' => now()->subHour()->timestamp]);
        $at = fn (int $day, int $hour, int $minute = 0) => 'logged in until '.now()->setDate(2027, 3, 1)->addDays($day - 1)->setTime($hour, $minute)->isoFormat('LLL');

        $this->actingAs($person)->withSession([PersonGuard::DEVICE => ['id' => $laptop->id, 'checked' => now()->getTimestamp(), 'session' => null]])
            ->get(route('portal.profile'))->assertOk()
            ->assertSee('Safari, iOS')
            ->assertSee($at(31, 10), false)        // the phone: 30 days after 1 March, 10:00
            ->assertSee($at(40, 9), false)         // this browser: 9 April, 9:00
            ->assertSee($at(10, 10), false)        // the tablet: two hours after its last request at 8:00
            ->assertSee('30 days from its last use');

        // The same browser (its session cookie), so that the session of the page counts as this device.
        $this->withCookie((string) config('session.cookie'), session()->getId())->post(route('portal.profile.sessions'))->assertRedirect()->assertSessionHas('status', '2 other devices were logged out.');
        $this->assertSame([$laptop->id], RememberedDevice::query()->pluck('id')->all());
        $this->assertFalse(DB::table('sessions')->where('id', 'tablet')->exists());
    }
}

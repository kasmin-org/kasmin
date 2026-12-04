<?php

namespace Tests\Feature\System;

use App\Models\Event;
use App\Models\PublicForm;
use App\Models\PublicSubmission;
use App\Providers\AppServiceProvider;
use App\Support\Auth\ProofOfWork;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Feedback round 02e, item 12: no list of websites that may embed any more. The public pages in embed mode (?embed=1 on
 * public event pages, public forms and the list of dates) may be shown in a frame of any website (frame-ancestors *);
 * every other page – and the same pages without ?embed – only by Kasmin itself. An embedded page acts as a guest: the
 * session cookie is SameSite=Lax (never "none"), and the public forms work without it (no CSRF token, proof of work and
 * rate limit instead); a sign-up continues in the whole window.
 */
class EmbedFramingTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Mail::fake();
        Settings::set('newsletter_enabled', '1');
        PublicForm::query()->create(['slug' => 'news', 'kind' => 'newsletter', 'title' => ['en' => 'News'], 'active' => true]);
        PublicForm::query()->create(['slug' => 'join', 'kind' => 'signup', 'title' => ['en' => 'Join us'], 'active' => true]);
        $this->event = Event::query()->create(['title' => 'Camp 2027', 'starts_at' => '2027-07-20 10:00', 'ends_at' => '2027-07-27 16:00', 'status' => 'open', 'public_page' => true]);
    }

    /** @param  TestResponse<Response>  $response */
    private function framing(TestResponse $response): string
    {
        preg_match('/frame-ancestors ([^;]+)/', (string) $response->headers->get('Content-Security-Policy'), $m);

        return trim($m[1] ?? '');
    }

    /** @param  TestResponse<Response>  $response */
    private function assertEmbeddable(TestResponse $response, string $what): void
    {
        $this->assertSame('*', $this->framing($response), $what);
        $this->assertFalse($response->headers->has('X-Frame-Options'), $what);
    }

    /** @param  TestResponse<Response>  $response */
    private function assertOnlyKasmin(TestResponse $response, string $what): void
    {
        $this->assertSame("'self'", $this->framing($response), $what);
        $this->assertSame('SAMEORIGIN', $response->headers->get('X-Frame-Options'), $what);
    }

    public function test_the_public_pages_in_embed_mode_may_be_embedded_by_any_website(): void
    {
        $event = '/events/'.$this->event->public_id;
        foreach ([$event, '/f/news', '/f/join', '/calendar', '/calendar?series=1'] as $page) {
            $this->assertEmbeddable($this->get($page.(str_contains($page, '?') ? '&' : '?').'embed=1')->assertOk(), $page);
            $this->assertOnlyKasmin($this->get($page)->assertOk(), $page.' without embed');
        }
        // The answer to a form sent in a frame is shown in the frame as well.
        $this->assertEmbeddable($this->post('/f/news?embed=1', ['first_name' => ''])->assertOk(), 'answer of the form');
        $this->assertOnlyKasmin($this->get($event.'?embed=0'), 'embed=0');
        // A form that is gone answers in the frame too, instead of a page the browser refuses to show there.
        $this->assertEmbeddable($this->get('/f/no-such-form?embed=1')->assertNotFound(), 'missing form');
    }

    public function test_every_other_page_stays_with_kasmin_also_with_embed(): void
    {
        $pages = ['/login', '/register', '/portal', '/admin', '/admin/login', '/install', '/system/cron', '/up', '/calendar.ics',
            '/events/'.$this->event->public_id.'/image', '/no-such-page', '/api/v1/public/events'];
        foreach ($pages as $page) {
            $this->assertOnlyKasmin($this->get($page.'?embed=1'), $page);
        }
    }

    public function test_the_setting_and_its_field_are_gone(): void
    {
        $this->assertArrayNotHasKey('embed_origins', Settings::DEFAULTS);
        DB::table('system_meta')->insert(['key' => 'embed_origins', 'value' => 'https://www.example.org', 'created_at' => now(), 'updated_at' => now()]);
        $migration = require database_path('migrations/2028_01_05_000400_forget_the_websites_that_may_embed_public_pages.php');
        $migration->up();
        $migration->up(); // safe to run again
        $this->assertFalse(DB::table('system_meta')->where('key', 'embed_origins')->exists());
        $this->assertStringNotContainsString('embed_origins', (string) file_get_contents(app_path('Filament/Pages/GlobalSettingsPage.php')));
        $this->assertSame('Any website can embed the list with the code below – no setting needed. Embedded, Kasmin always shows it as to a guest, without a login.', __('calendar.admin.embed_any'));
    }

    public function test_the_session_cookie_never_reaches_a_frame_of_another_website(): void
    {
        $this->assertSame('lax', config('session.same_site'));
        $cookie = collect($this->get('/f/news?embed=1')->headers->getCookies())->first(fn ($c) => $c->getName() === config('session.cookie'));
        $this->assertNotNull($cookie);
        $this->assertSame('lax', $cookie->getSameSite());

        // "none" from .env (or nothing) would send it into frames: Kasmin keeps "lax"; "strict" stays.
        foreach (['none' => 'lax', '' => 'lax', 'strict' => 'strict', 'Lax' => 'Lax'] as $env => $expected) {
            config(['session.same_site' => $env === '' ? null : $env]);
            AppServiceProvider::keepTheSessionOutOfFrames();
            $this->assertSame($expected, config('session.same_site'), "SESSION_SAME_SITE={$env}");
        }
    }

    public function test_a_form_in_a_frame_works_without_the_session_and_keeps_its_protections(): void
    {
        config(['kasmin.proof_of_work' => true]);
        $data = ['first_name' => 'Alex', 'last_name' => 'Example', 'email' => 'alex@example.org', 'privacy' => '1', 'age_confirmed' => '1'];

        // No cookie, no CSRF token: the answer comes in the frame itself, with the error of the proof of work.
        $this->post('/f/news?embed=1', $data)->assertOk()->assertSeeHtml('data-pow')->assertSee(__('public.check_failed'))->assertDontSee('Thank you');
        $this->assertSame(0, PublicSubmission::query()->count());
        $this->post('/f/news?embed=1', $data + ['pow' => $this->solve(ProofOfWork::challenge())])->assertOk()->assertSee('Thank you');
        $this->assertSame(1, PublicSubmission::query()->count());

        // The rate limit counts the address of the browser, embedded or not.
        for ($i = 0; $i < 3; $i++) {
            $this->post('/f/news?embed=1', ['first_name' => '']);
        }
        $this->post('/f/news?embed=1', ['first_name' => ''])->assertStatus(Response::HTTP_TOO_MANY_REQUESTS);
    }

    public function test_csrf_lets_the_public_forms_through_from_another_website_but_nothing_else(): void
    {
        // The tests skip the CSRF check; here it runs as on a server, for a POST from a frame of another website.
        $middleware = new class(app(), app(Encrypter::class)) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        };
        $post = function (string $uri) use ($middleware): string {
            $request = Request::create($uri, 'POST', ['first_name' => 'Alex']);
            $request->headers->set('Sec-Fetch-Site', 'cross-site');
            $request->setLaravelSession(app('session.store'));
            try {
                return (string) $middleware->handle($request, fn () => response('passed'))->getContent();
            } catch (TokenMismatchException) {
                return 'refused';
            }
        };
        $this->assertSame('passed', $post('/f/news?embed=1'));
        $this->assertSame('passed', $post('/f/join'));
        $this->assertSame('refused', $post('/login'));
        $this->assertSame('refused', $post('/guest/abc'));
    }

    public function test_a_sign_up_in_a_frame_continues_in_the_whole_window(): void
    {
        $page = $this->get('/f/join?embed=1')->assertOk()->assertSeeHtml('target="_top"')->assertSeeHtml('data-embed-top');
        $this->assertStringContainsString('action="'.route('public.form.store', 'join').'"', (string) $page->getContent());
        $this->get('/f/join')->assertOk()->assertDontSeeHtml('data-embed-top');
    }

    private function solve(string $challenge): string
    {
        for ($n = 0; ; $n++) {
            if (ProofOfWork::leadingZeros($challenge.':'.$n, ProofOfWork::BITS)) {
                return $challenge.':'.$n;
            }
        }
    }
}

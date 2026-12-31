<?php

namespace Tests\Feature\System;

use App\Filament\Pages\OrganisationSettingsPage;
use App\Filament\Resources\People\Pages\CreatePerson;
use App\Models\ApiToken;
use App\Models\Person;
use App\Models\PublicForm;
use App\Models\Role;
use App\Support\Documents\DocumentContext;
use App\Support\Documents\Images;
use App\Support\Install\Defaults;
use App\Support\Mail\Composer;
use App\Support\Organisation\Logo;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * One logo and one footer of the organisation – settings of the organisation (admin interface, REST, MCP). The logo takes
 * only real images, is served without login and shown in the head of the portal and of the public forms, in the mails and in
 * documents; the footer is in every mail and on the invoices. The country of the organisation is proposed for a new person.
 */
class LogoTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('organisation_name', 'Hillside Scouts');
        $this->withoutMiddleware(AuthenticateSession::class);
        $admin = Person::factory()->create(['birth_date' => '1980-01-01']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($admin->id, 'admin@example.org');
    }

    protected function tearDown(): void
    {
        Storage::disk('local')->deleteDirectory(Logo::DIRECTORY);
        parent::tearDown();
    }

    private static function png(): string
    {
        $image = imagecreatetruecolor(40, 20);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    public function test_rest_and_mcp_set_the_logo_and_the_head_of_the_public_pages_shows_it(): void
    {
        $token = ApiToken::issue($this->admin, 'test', ['settings:write'])['plain'];
        $this->withToken($token)->getJson('/api/v1/settings')->assertOk()->assertJsonPath('data.logo', null);

        // Only real images: SVG (could carry script), text named like an image and broken data are refused.
        foreach (['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'not an image', "\x89PNG\r\n\x1a\nbroken"] as $bytes) {
            $this->withToken($token)->patchJson('/api/v1/settings', ['logo' => base64_encode($bytes)])->assertJsonValidationErrors('logo');
        }
        $this->withToken($token)->patchJson('/api/v1/settings', ['logo' => str_repeat('A', 2_000_000)])->assertJsonValidationErrors('logo');
        $this->assertNull(Logo::url());

        $url = $this->withToken($token)->patchJson('/api/v1/settings', ['logo' => 'data:image/png;base64,'.base64_encode(self::png())])->assertOk()->json('data.logo');
        $this->assertIsString($url);
        $this->assertSame(Logo::url(), $url);
        $file = basename((string) parse_url($url, PHP_URL_PATH));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{32}\.png$/', $file);
        auth()->forgetUser();
        $this->get('/logo/'.$file)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/logo/../.env')->assertNotFound();
        $this->get('/logo/'.str_repeat('a', 32).'.png')->assertNotFound();

        // In the head of the public forms and the portal, next to the name.
        $signup = PublicForm::query()->where('kind', 'signup')->sole();
        $signup->update(['active' => true]);
        $this->get('/f/'.$signup->slug)->assertOk()->assertSeeHtml('src="'.$url.'"')->assertSeeHtml('data-organisation-name>Hillside Scouts</p>');

        // MCP passes it on to REST; removing it deletes the file.
        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($this->admin, 'assistant', ['settings:write'], true)['plain'];
        $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'update_settings', 'arguments' => ['clear' => ['logo']]]])->assertOk();
        $this->assertNull(Logo::url());
        $this->assertFalse(Storage::disk('local')->exists(Logo::DIRECTORY.'/'.$file));
        $this->get('/f/'.$signup->slug)->assertOk()->assertDontSeeHtml('data-public-logo');
    }

    public function test_the_settings_page_takes_only_images_and_the_country_is_proposed_for_a_new_person(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(OrganisationSettingsPage::class)->set('data.logo', UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'))
            ->call('save', 'section-1')->assertHasFormErrors(['logo']);
        $this->assertNull(Logo::url());
        Livewire::test(OrganisationSettingsPage::class)->set('data.logo', UploadedFile::fake()->createWithContent('logo.png', self::png()))
            ->call('save', 'section-1')->assertHasNoFormErrors()->set('data.organisation_country', 'AT')->call('save', 'section-0')->assertHasNoFormErrors();
        $this->assertNotNull(Logo::url());
        $this->assertStringStartsWith(Logo::DIRECTORY.'/', (string) Settings::get(Logo::SETTING));

        // The country of the organisation is the proposal of a new person; REST takes only an ISO code.
        $this->assertSame('AT', Settings::get('organisation_country'));
        Livewire::test(CreatePerson::class)->assertSet('data.country', 'AT');
        $token = ApiToken::issue($this->admin, 'test', ['settings:write'])['plain'];
        $this->withToken($token)->patchJson('/api/v1/settings', ['organisation_country' => 'XX'])->assertJsonValidationErrors('organisation_country');
        $this->withToken($token)->patchJson('/api/v1/settings', ['organisation_country' => 'de'])->assertOk()->assertJsonPath('data.organisation_country', 'DE');
    }

    public function test_one_logo_and_one_footer_serve_the_mails_and_the_documents_and_the_old_keys_are_refused(): void
    {
        $token = ApiToken::issue($this->admin, 'test', ['settings:write'])['plain'];
        $this->withToken($token)->patchJson('/api/v1/settings', ['logo' => base64_encode(self::png()), 'organisation_footer' => 'Hillside Scouts · Register no. 4711'])->assertOk()
            ->assertJsonPath('data.organisation_footer', 'Hillside Scouts · Register no. 4711');
        // Only PNG and JPEG, which every mail program and the PDF documents show: no GIF (or WebP) any more.
        $image = imagecreatetruecolor(20, 20);
        ob_start();
        imagegif($image);
        $this->withToken($token)->patchJson('/api/v1/settings', ['logo' => base64_encode((string) ob_get_clean())])->assertJsonValidationErrors('logo');
        // The two fields each before are gone; a request with one of them changes nothing.
        foreach (['public_logo' => base64_encode(self::png()), 'mail_logo' => 'x', 'organisation_legal_footer' => 'Old', 'mail_footer' => 'Old'] as $key => $value) {
            $this->withToken($token)->patchJson('/api/v1/settings', [$key => $value])->assertStatus(422);
        }
        $this->assertSame('Hillside Scouts · Register no. 4711', Settings::get('organisation_footer'));

        // The mail has the logo in its head and the footer at its end.
        $mail = app(Composer::class)->layout('Hello', '<p>Text</p>', 'en', null);
        $this->assertStringContainsString('src="'.Logo::url().'"', $mail);
        $this->assertStringContainsString('Register no. 4711', $mail);
        // The documents take the same logo and footer.
        $this->assertStringStartsWith('data:image/png;base64,', (string) Images::logo());
        $this->assertStringContainsString('Register no. 4711', DocumentContext::sample('invoice')['org']['footer']);
    }
}

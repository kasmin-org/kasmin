<?php

namespace Tests\Feature\System;

use App\Filament\Pages\OrganisationSettingsPage;
use App\Filament\Resources\People\Pages\CreatePerson;
use App\Models\ApiToken;
use App\Models\Person;
use App\Models\PublicForm;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\Organisation\PublicLogo;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 247B: a public logo of the organisation – a setting of the organisation (admin interface, REST, MCP), only real images,
 * served without login and shown in the head of the portal and of the public forms. G6: the country of the organisation is
 * proposed for a new person.
 */
class PublicLogoTest extends TestCase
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
        Storage::disk('local')->deleteDirectory(PublicLogo::DIRECTORY);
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
        $this->withToken($token)->getJson('/api/v1/settings')->assertOk()->assertJsonPath('data.public_logo', null);

        // Only real images: SVG (could carry script), text named like an image and broken data are refused.
        foreach (['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'not an image', "\x89PNG\r\n\x1a\nbroken"] as $bytes) {
            $this->withToken($token)->patchJson('/api/v1/settings', ['public_logo' => base64_encode($bytes)])->assertJsonValidationErrors('public_logo');
        }
        $this->withToken($token)->patchJson('/api/v1/settings', ['public_logo' => str_repeat('A', 2_000_000)])->assertJsonValidationErrors('public_logo');
        $this->assertNull(PublicLogo::url());

        $url = $this->withToken($token)->patchJson('/api/v1/settings', ['public_logo' => 'data:image/png;base64,'.base64_encode(self::png())])->assertOk()->json('data.public_logo');
        $this->assertIsString($url);
        $this->assertSame(PublicLogo::url(), $url);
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
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'update_settings', 'arguments' => ['clear' => ['public_logo']]]])->assertOk();
        $this->assertNull(PublicLogo::url());
        $this->assertFalse(Storage::disk('local')->exists(PublicLogo::DIRECTORY.'/'.$file));
        $this->get('/f/'.$signup->slug)->assertOk()->assertDontSeeHtml('data-public-logo');
    }

    public function test_the_settings_page_takes_only_images_and_the_country_is_proposed_for_a_new_person(): void
    {
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        Livewire::test(OrganisationSettingsPage::class)->set('data.public_logo', UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'))
            ->call('save', 'section-0')->assertHasFormErrors(['public_logo']);
        $this->assertNull(PublicLogo::url());
        Livewire::test(OrganisationSettingsPage::class)->set('data.public_logo', UploadedFile::fake()->createWithContent('logo.png', self::png()))
            ->set('data.organisation_country', 'AT')->call('save', 'section-0')->assertHasNoFormErrors();
        $this->assertNotNull(PublicLogo::url());
        $this->assertStringStartsWith(PublicLogo::DIRECTORY.'/', (string) Settings::get('public_logo'));

        // G6: the country of the organisation is the proposal of a new person; REST takes only an ISO code.
        $this->assertSame('AT', Settings::get('organisation_country'));
        Livewire::test(CreatePerson::class)->assertSet('data.country', 'AT');
        $token = ApiToken::issue($this->admin, 'test', ['settings:write'])['plain'];
        $this->withToken($token)->patchJson('/api/v1/settings', ['organisation_country' => 'XX'])->assertJsonValidationErrors('organisation_country');
        $this->withToken($token)->patchJson('/api/v1/settings', ['organisation_country' => 'de'])->assertOk()->assertJsonPath('data.organisation_country', 'DE');
    }
}

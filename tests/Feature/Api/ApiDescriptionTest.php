<?php

namespace Tests\Feature\Api;

use Dedoc\Scramble\CacheableGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** The pages that show what the REST API offers: the release brings the description, the web server never works it out. */
class ApiDescriptionTest extends TestCase
{
    use RefreshDatabase;

    private const string FILE = 'storage/framework/testing/openapi.json';

    protected function setUp(): void
    {
        parent::setUp();
        app()->detectEnvironment(fn (): string => 'production');
        config(['scramble.export_path' => self::FILE, 'app.url' => 'https://camp.example/kasmin/']);
        $this->app->bind(CacheableGenerator::class, fn () => $this->fail('The web server works the description out itself.'));
    }

    protected function tearDown(): void
    {
        File::delete(base_path(self::FILE));
        parent::tearDown();
    }

    public function test_the_description_of_the_release_names_the_address_of_the_installation(): void
    {
        File::put(base_path(self::FILE), (string) json_encode([
            'openapi' => '3.1.0', 'info' => ['title' => 'Kasmin', 'version' => '1.0.0 (Kasmin 9.9.9)'], 'servers' => [['url' => 'http://localhost/api/v1']],
            'paths' => ['/people' => ['get' => ['summary' => 'All people', 'responses' => (object) []]]],
        ]));

        // A forged address of the request must not decide where programs send their tokens.
        $json = $this->getJson('http://evil.example/docs/api.json')->assertOk()->assertJsonPath('servers', [['url' => 'https://camp.example/kasmin/api/v1']])
            ->assertJsonPath('info.version', '1.0.0 (Kasmin 9.9.9)');
        $this->assertStringContainsString('"responses": {}', (string) $json->getContent()); // an empty object stays one

        $this->get('http://evil.example/docs/api')->assertOk()->assertSeeText('All people')->assertSeeText('https://camp.example/kasmin/api/v1')->assertDontSee('evil.example/api/v1');
    }

    public function test_a_missing_description_is_not_worked_out_for_visitors(): void
    {
        $this->getJson('/docs/api.json')->assertNotFound()->assertJsonPath('message', 'The description of the API is missing: run "php artisan scramble:export".');
        $this->get('/docs/api')->assertNotFound();
    }
}

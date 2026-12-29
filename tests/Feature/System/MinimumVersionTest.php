<?php

namespace Tests\Feature\System;

use App\Livewire\SystemUpdate;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\Install\Requirements;
use App\Support\Schema\SchemaGuard;
use App\Support\System\Releases;
use App\Support\System\SetupFunctions;
use App\Support\System\Updater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * The oldest version a release can be installed over ("minimum_from" in requirements.json). The updaters of versions
 * before 0.66 do not know it – for them the published file has a line among the extensions, which they refuse.
 */
class MinimumVersionTest extends TestCase
{
    use RefreshDatabase;

    private const string LINE = 'Kasmin 0.66 needs a new installation, see docs/installation/upgrading.md';

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        Cache::flush();
        config(['kasmin.version' => '0.66.0', 'kasmin.runtime' => null, 'kasmin.release_keys' => []]); // the invented releases are not signed
    }

    /** @param  array<string, mixed>  $requirements  what the requirements.json of the release 1.2.0 says */
    private function release(array $requirements): void
    {
        $url = 'https://github.com/kasmin-org/kasmin/releases/download/v1.2.0/';
        Http::swap(new Factory);
        Http::fake([
            'api.github.com/repos/kasmin-org/kasmin/releases*' => Http::response([['tag_name' => 'v1.2.0', 'html_url' => 'https://example.org/1.2.0', 'published_at' => '2027-02-01T10:00:00Z',
                'assets' => array_map(fn (string $name): array => ['name' => $name, 'browser_download_url' => $url.$name], ['kasmin-v1.2.0.zip', 'kasmin-v1.2.0.zip.sha256', 'requirements.json'])]]),
            $url.'requirements.json' => Http::response($requirements),
            'raw.githubusercontent.com/*' => Http::response(''),
        ]);
        app(Releases::class)->check(); // the updater reads the stored list
    }

    public function test_the_published_requirements_stop_the_updater_of_a_version_before_0_66(): void
    {
        $this->assertSame(SchemaGuard::BASELINE, Requirements::spec()['minimum_from'], 'one answer to "what can be upgraded"');
        Artisan::call('kasmin:requirements');
        /** @var array<string, mixed> $json */
        $json = (array) json_decode(Artisan::output(), true);
        $this->assertSame(['0.66.0', '0.66.0'], [$json['version'] ?? null, $json['minimum_from'] ?? null]);

        // Up to 0.65 the updater asks for every entry whether PHP has the extension, and shows the list.
        $extensions = array_map(fn (mixed $name): string => is_string($name) ? $name : '', (array) ($json['extensions'] ?? []));
        $this->assertSame([self::LINE], array_values(array_filter($extensions, fn (string $name): bool => ! extension_loaded($name) && ! in_array($name, Requirements::extensions(), true))));
        // The set-up script and the updater from 0.66 on leave out what is no name of an extension.
        SetupFunctions::load();
        $this->assertSame(Requirements::extensions(), \ks_normal_requirements($json)['extensions']);
        $this->release(['version' => '1.2.0'] + $json);
        $labels = array_column(app(Updater::class)->precheck()['checks'], 'label');
        $this->assertContains('PHP extension intl', $labels);
        $this->assertContains('Kasmin 0.66.0 >= 0.66.0', $labels);
        $this->assertStringNotContainsString('new installation', implode(' ', $labels));
    }

    public function test_a_release_that_needs_a_version_in_between_is_refused_with_the_way(): void
    {
        $this->release(['version' => '1.2.0', 'minimum_from' => '0.70.0'] + Requirements::spec());
        $message = 'Kasmin 1.2.0 can only be installed over version 0.70.0 or newer; this installation has 0.66.0. Update to a version in between first, then to 1.2.0.';
        $pre = app(Updater::class)->precheck();
        $this->assertContains(['label' => 'Kasmin 0.66.0 >= 0.70.0', 'ok' => false], $pre['checks']);
        $this->assertSame([false, 'minimum_from', $message], [$pre['passes'], $pre['reason'], $pre['problem']]);

        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($person->id, 'admin@example.org'));
        Livewire::test(SystemUpdate::class)->call('check')->assertSeeHtml('data-update-problem="minimum_from"')
            ->assertSee('The update is not possible in one step')->assertSee($message)->assertDontSee('Update to 1.2.0 now');

        app()->setLocale('de');
        $this->assertSame('Kasmin 1.2.0 lässt sich nur über Version 0.70.0 oder neuer installieren; diese Installation hat 0.66.0. Aktualisieren Sie zuerst auf eine Version dazwischen, danach auf 1.2.0.',
            app(Updater::class)->precheck()['problem']);
        app()->setLocale('en');
        // The automatic update and the hook of a pipeline get the same text.
        $this->expectExceptionObject(new RuntimeException($message));
        app(Updater::class)->run();
    }

    public function test_a_development_build_before_0_66_counts_as_0_66(): void
    {
        config(['kasmin.version' => '0.65.4-dev.20261219']); // the code has the migrations of 0.66, only its number is older
        $this->release(['version' => '1.2.0'] + Requirements::spec());
        $this->assertContains(['label' => 'Kasmin 0.66.0 >= 0.66.0', 'ok' => true], app(Updater::class)->precheck()['checks']);
        // Without a (usable) minimum nothing is asked.
        $this->release(['version' => '1.2.0', 'minimum_from' => 'soon'] + Requirements::spec());
        $this->assertNull(app(Updater::class)->precheck()['reason']);
    }
}

<?php

namespace Tests\Feature\System;

use App\Filament\Pages\UpdatePage;
use App\Models\ApiToken;
use App\Models\Person;
use App\Models\Role;
use App\Models\UpdateRun;
use App\Support\Install\ConfiguredMarker;
use App\Support\Install\Defaults;
use App\Support\Schema\SchemaGuard;
use App\Support\Settings;
use App\Support\System\AutoUpdate;
use App\Support\System\UpdateHistory;
use App\Support\System\UpgradeReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * N7 (238): the history of the updates – one entry per update from kasmin:upgrade (every way of updating ends there), with
 * from → to, how, the report; nothing for a run that changed nothing; only administrators see it (page, REST, MCP). N7 (211B):
 * kasmin:upgrade leaves the marker that locks the set-up script.
 */
class UpdateHistoryTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        config(['kasmin.version' => '1.2.0']);
        $person = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'alex@example.org');
    }

    private function databaseAt(string $version): void
    {
        DB::table('system_meta')->updateOrInsert(['key' => SchemaGuard::VERSION_KEY], ['value' => $version]);
    }

    public function test_every_update_is_kept_with_its_report_and_a_run_without_a_change_is_not(): void
    {
        @unlink(ConfiguredMarker::path());
        $this->databaseAt('1.1.0');
        UpgradeReport::add('countries_invalid', ['count' => 3]);
        $this->artisan('kasmin:upgrade', ['--no-backup' => true])->assertSuccessful(); // @phpstan-ignore method.nonObject
        $run = UpdateRun::query()->sole();
        $this->assertSame(['1.1.0', '1.2.0', 'manual', 'done'], [$run->from_version, $run->to_version, $run->kind, $run->status]);
        $this->assertContains('Database is at version 1.2.0.', $run->report ?? []);
        $this->assertContains((string) __('system.upgrade_report.countries_invalid', ['count' => 3]), $run->report ?? []);
        // 211B: an installation of before N2 (or without the set-up script) gets the marker from the update.
        $this->assertFileExists(ConfiguredMarker::path());
        $this->assertSame('storage/app/private/kasmin-configured.txt', ConfiguredMarker::PATH);

        // Again, with nothing to do: no entry.
        $this->artisan('kasmin:upgrade', ['--no-backup' => true])->assertSuccessful(); // @phpstan-ignore method.nonObject
        $this->assertSame(1, UpdateRun::query()->count());

        // The automatic update (its state says it is installing) and the update in Kasmin say so.
        $this->databaseAt('1.1.5');
        Settings::set(AutoUpdate::STATE, (string) json_encode(['installing' => '1.2.0', 'from' => '1.1.5', 'started_at' => '2027-03-01T03:00:00Z']));
        $this->artisan('kasmin:upgrade', ['--no-backup' => true])->assertSuccessful(); // @phpstan-ignore method.nonObject
        $auto = UpdateRun::query()->latest('id')->firstOrFail();
        $this->assertSame(['1.1.5', 'automatic', '2027-03-01'], [$auto->from_version, $auto->kind, $auto->started_at?->toDateString()]);
        Settings::set(AutoUpdate::STATE, null);
        $this->databaseAt('1.1.9');
        UpdateHistory::selfUpdate(['File .env: LOG_LEVEL changed from debug to warning']);
        $this->artisan('kasmin:upgrade', ['--no-backup' => true])->assertSuccessful(); // @phpstan-ignore method.nonObject
        $self = UpdateRun::query()->latest('id')->firstOrFail();
        $this->assertSame(['self_update', 'File .env: LOG_LEVEL changed from debug to warning'], [$self->kind, ($self->report ?? [])[0] ?? null]);
    }

    public function test_an_update_without_migrations_is_noticed_by_the_first_request_and_the_finish_step_adds_to_it(): void
    {
        $this->databaseAt('1.1.0');
        app(SchemaGuard::class)->status(fresh: true); // a request after the files were replaced: no migration, the version is written
        $this->assertSame(['1.1.0', '1.2.0', 'manual'], [UpdateRun::query()->sole()->from_version, UpdateRun::query()->sole()->to_version, UpdateRun::query()->sole()->kind]);
        UpdateHistory::selfUpdate(['File .env: KASMIN_INSTALL_TOKEN removed']);
        $this->artisan('kasmin:upgrade', ['--no-backup' => true])->assertSuccessful(); // @phpstan-ignore method.nonObject
        $run = UpdateRun::query()->sole();
        $this->assertSame(['1.1.0', 'self_update', 'done'], [$run->from_version, $run->kind, $run->status]);
        $this->assertContains('File .env: KASMIN_INSTALL_TOKEN removed', $run->report ?? []);
    }

    public function test_only_administrators_see_the_history(): void
    {
        UpdateRun::query()->create(['from_version' => '1.1.0', 'to_version' => '1.2.0', 'kind' => 'manual', 'status' => 'done', 'report' => ['2 people have the same address: Kim Ash, Robin Ash'], 'finished_at' => now()]);
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true])->get(UpdatePage::getUrl())->assertOk()
            ->assertSee('Update history')->assertSee('1.1.0 → 1.2.0')->assertSee('Files replaced by hand')->assertSee('Kim Ash, Robin Ash');

        $board = Person::factory()->create();
        $board->roleAssignments()->create(['role_id' => Role::query()->where('key', 'board')->value('id')]);
        $this->actingAs(self::loginAddress($board->id, 'board@example.org'));
        $this->assertFalse(UpdatePage::canAccess());
        $this->assertFalse(UpdateHistory::mayView($board));

        // REST: audit:read, and the owner of the token an administrator (every token's owner is one); MCP the same.
        $token = ApiToken::issue($this->admin, 'test', ['audit:read'])['plain'];
        $this->withToken(ApiToken::issue($this->admin, 'test', ['people:read'])['plain'])->getJson('/api/v1/system/updates')->assertForbidden();
        $rest = $this->withToken($token)->getJson('/api/v1/system/updates')->assertOk()->assertJsonPath('data.0.to', '1.2.0')->assertJsonPath('data.0.report.0', '2 people have the same address: Kim Ash, Robin Ash');
        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($this->admin, 'mcp', ['audit:read'], true)['plain'];
        $text = $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'list_update_history', 'arguments' => []]])->assertOk()->json('result.content.0.text');
        $this->assertEquals($rest->json('data'), data_get(json_decode(is_string($text) ? $text : '', true), 'data'));
    }
}

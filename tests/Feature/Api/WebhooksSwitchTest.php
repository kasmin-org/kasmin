<?php

namespace Tests\Feature\Api;

use App\Filament\Pages\GlobalSettingsPage;
use App\Filament\Resources\Automations\Pages\CreateAutomation;
use App\Filament\Resources\Automations\Pages\EditAutomation;
use App\Filament\Resources\Automations\Pages\ListAutomations;
use App\Filament\Resources\Webhooks\WebhookResource;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Automation;
use App\Models\Person;
use App\Models\Role;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Support\Backup\RemoteBackup;
use App\Support\Install\Defaults;
use App\Support\Settings;
use App\Support\System\UpgradeReport;
use App\Support\Webhooks\Webhooks;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * "Use webhooks" is off in a new installation: no page, no endpoint, no tool, no step of an automation, nothing queued or sent. An
 * installation that has webhooks keeps them on with the update; switched off, everything stays stored.
 */
class WebhooksSwitchTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'ada@example.org');
        Settings::set('ai_processing', 'all');
    }

    private function hook(): Webhook
    {
        return Webhook::query()->create(['name' => 'crm', 'url' => 'https://hooks.example.org/kasmin', 'events' => ['person.created', 'automation.custom'], 'secret' => 'secret', 'active' => true]);
    }

    /** @param  array<string, mixed>  $with */
    private function calling(array $with = []): Automation
    {
        return Automation::query()->create($with + ['key' => 'own_call', 'name' => 'Tell the CRM', 'action' => 'custom', 'trigger' => 'on_person_created', 'mode' => 'automatic', 'active' => true,
            'config' => ['target' => ['source' => 'subject'], 'conditions' => ['match' => 'all', 'rules' => []], 'steps' => [['type' => 'webhook', 'name' => 'sync']]]]);
    }

    /** @return list<string> the tools an assistant with this token sees */
    private function tools(string $token): array
    {
        $names = [];
        $cursor = null;
        do {
            $answer = $this->rpc($token, 'tools/list', $cursor === null ? [] : ['cursor' => $cursor]);
            $names = [...$names, ...array_column((array) $answer->json('result.tools'), 'name')];
            $cursor = $answer->json('result.nextCursor');
        } while (is_string($cursor));

        return array_values(array_filter($names, is_string(...)));
    }

    /**
     * @param  array<string, mixed>  $params
     * @return TestResponse<JsonResponse>
     */
    private function rpc(string $token, string $method, array $params): TestResponse
    {
        return $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params]);
    }

    public function test_off_by_default_nothing_about_webhooks_is_there(): void
    {
        $this->assertFalse(Webhooks::used());
        $hook = $this->hook();
        $this->actingAs($this->admin);
        foreach (['/admin/webhooks', '/admin/webhooks/create', "/admin/webhooks/{$hook->id}/edit"] as $page) {
            $this->get($page)->assertForbidden();
        }
        $this->get('/admin/settings/global')->assertOk()->assertDontSeeHtml('href="'.WebhookResource::getUrl().'"');

        $token = ApiToken::issue($this->admin, 'rest', ['settings:write', 'people:write'])['plain'];
        $body = ['name' => 'x', 'url' => 'https://hooks.example.org/x', 'events' => ['person.created']];
        foreach ([['GET', '/webhooks'], ['POST', '/webhooks'], ['PATCH', "/webhooks/{$hook->id}"], ['POST', "/webhooks/{$hook->id}/secret"], ['DELETE', "/webhooks/{$hook->id}"]] as [$method, $path]) {
            $this->withToken($token)->json($method, '/api/v1'.$path, $body)->assertStatus(409)->assertJsonPath('message', __('webhooks.switch.off_api'));
        }
        $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.features.webhooks', false);
        $assistant = ApiToken::issue($this->admin, 'ai', ['settings:write'], true)['plain'];
        $tools = $this->tools($assistant);
        $this->assertContains('update_settings', $tools);
        $this->assertSame([], array_values(array_intersect(['list_webhooks', 'update_webhook', 'delete_webhook'], $tools)));

        // Nothing is queued, and what waits from before is not sent.
        Person::factory()->create();
        $this->assertSame(0, WebhookDelivery::query()->count());
        $hook->deliveries()->create(['uuid' => (string) Str::uuid(), 'event' => 'person.created', 'status' => 'pending', 'next_attempt_at' => now(), 'payload' => []]);
        Http::fake();
        $this->assertSame(0, Artisan::call('kasmin:webhooks:deliver'));
        Http::assertNothingSent();
        $this->assertSame('pending', WebhookDelivery::query()->sole()->status);
        $this->assertSame(1, Webhook::query()->count(), 'what is stored stays');
    }

    public function test_switched_on_in_the_global_settings_everything_is_there_again(): void
    {
        $this->hook();
        $this->actingAs($this->admin);
        Livewire::test(GlobalSettingsPage::class)->set('data.'.Webhooks::SETTING, true)->assertNotified(__('switches.saved_on'))->assertRedirect(GlobalSettingsPage::getUrl());
        $this->assertTrue(Webhooks::used());
        $this->assertSame(1, AuditEvent::query()->where('action', 'settings.switch_changed')->count());
        $this->get('/admin/webhooks')->assertOk()->assertSee('crm');
        $this->get('/admin/settings/global')->assertOk()->assertSeeHtml('href="'.WebhookResource::getUrl().'"');
        $this->assertContains('list_webhooks', $this->tools(ApiToken::issue($this->admin, 'ai', ['settings:write'], true)['plain']));
        Person::factory()->create();
        $this->assertSame(1, WebhookDelivery::query()->count());

        // Off again: asked first, with their number; without a webhook there is nothing to ask.
        $page = Livewire::test(GlobalSettingsPage::class)->set('data.'.Webhooks::SETTING, false)->assertActionMounted('confirmSwitch');
        $this->assertStringContainsString('The webhook you have set up gets nothing any more.', (string) Webhooks::consequences());
        $this->assertTrue(Webhooks::used());
        $page->callMountedAction();
        $this->assertFalse(Webhooks::used());
        Webhook::query()->delete();
        Settings::set(Webhooks::SETTING, '1');
        Livewire::test(GlobalSettingsPage::class)->set('data.'.Webhooks::SETTING, false)->assertRedirect(GlobalSettingsPage::getUrl());
        $this->assertFalse(Webhooks::used());
    }

    public function test_it_stays_on_while_an_active_automation_calls_a_webhook(): void
    {
        Settings::set(Webhooks::SETTING, '1');
        $automation = $this->calling();
        $this->assertStringContainsString('“Tell the CRM”', (string) Webhooks::whyStays());
        try {
            Webhooks::set(false, 'test');
            $this->fail('switched off while an automation calls a webhook');
        } catch (RuntimeException) {
            $this->assertTrue(Webhooks::used());
        }
        $this->actingAs($this->admin);
        Livewire::test(GlobalSettingsPage::class)->set('data.'.Webhooks::SETTING, false)->assertNotified(__('switches.refused'))->assertSet('data.'.Webhooks::SETTING, true);
        $token = ApiToken::issue($this->admin, 'rest', ['settings:write'])['plain'];
        $this->withToken($token)->patchJson('/api/v1/settings', [Webhooks::SETTING => false])->assertUnprocessable()->assertJsonPath('errors.use_webhooks.0', Webhooks::whyStays());

        $automation->update(['active' => false]);
        $this->withToken($token)->patchJson('/api/v1/settings', [Webhooks::SETTING => false])->assertOk()->assertJsonPath('data.use_webhooks', '0');
        $this->withToken($token)->patchJson('/api/v1/settings', [Webhooks::SETTING => true])->assertOk()->assertJsonPath('data.use_webhooks', '1');
    }

    public function test_no_automation_gets_the_step_while_webhooks_are_off(): void
    {
        $this->actingAs($this->admin);
        $steps = fn (?Automation $record): array => $this->offeredSteps($record);
        $this->assertNotContains('webhook', $steps(null));

        // One that has the step from before can be changed, but not switched on – in no way.
        Settings::set(Webhooks::SETTING, '1');
        $this->assertContains('webhook', $steps(null));
        $automation = $this->calling(['active' => false]);
        Settings::set(Webhooks::SETTING, '0');
        $this->assertContains('webhook', $steps($automation), 'its own step can still be seen');
        Livewire::test(EditAutomation::class, ['record' => $automation->id])->assertSee(__('webhooks.switch.step'))->fillForm(['name' => 'Tell nobody'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('Tell nobody', $automation->refresh()->name);
        Livewire::test(EditAutomation::class, ['record' => $automation->id])->fillForm(['active' => true])->call('save')->assertSee(__('webhooks.switch.automation'));
        Livewire::test(ListAutomations::class)->call('updateTableColumnState', 'active', (string) $automation->id, true)->assertNotified(__('switches.refused'));
        $this->assertFalse($automation->refresh()->active);
        $token = ApiToken::issue($this->admin, 'rest', ['automations:read', 'automations:write', 'people:read'])['plain'];
        $this->withToken($token)->patchJson('/api/v1/automations/'.$automation->id, ['active' => true])->assertUnprocessable()->assertJsonValidationErrors('active');
        $this->withToken($token)->patchJson('/api/v1/automations/'.$automation->id, ['name' => 'Tell someone'])->assertOk();

        // A new one with the step, over REST and in the model.
        $new = ['name' => 'Call', 'trigger' => 'on_person_created', 'config' => ['target' => ['source' => 'subject'], 'steps' => [['type' => 'webhook', 'name' => 'x']]]];
        $this->withToken($token)->postJson('/api/v1/automations', $new)->assertUnprocessable()->assertJsonValidationErrors('config.steps');
        $this->expectException(ValidationException::class);
        $this->calling(['key' => 'own_other', 'name' => 'Other']);
    }

    /** @return list<string> the kinds of steps the form of an automation offers */
    private function offeredSteps(?Automation $record): array
    {
        $undo = Repeater::fake();
        $page = $record === null ? Livewire::test(CreateAutomation::class)->fillForm(['action' => 'custom', 'config' => ['steps' => [['type' => null]]]])
            : Livewire::test(EditAutomation::class, ['record' => $record->id]);
        $undo();
        $offered = [];
        $instance = $page->instance();
        $this->assertTrue($instance instanceof CreateAutomation || $instance instanceof EditAutomation);
        foreach ($instance->form->getFlatFields() as $field) {
            if ($field instanceof Select && $field->getName() === 'type') {
                $offered = array_keys($field->getOptions());
            }
        }

        return array_map(strval(...), $offered);
    }

    private function migrate(): void
    {
        $migration = require database_path('migrations/2026_12_31_000100_switch_webhooks_and_remote_backup.php');
        $this->assertInstanceOf(Migration::class, $migration);
        $this->assertTrue(method_exists($migration, 'up'));
        $migration->up();
        Settings::flush();
    }

    public function test_the_update_switches_webhooks_on_where_they_are_used(): void
    {
        // Neither a webhook nor a step that calls one: off, and nothing to say.
        $this->migrate();
        $this->assertFalse(Webhooks::used());
        $this->assertSame([], UpgradeReport::pull());

        // A webhook, also one that is not active.
        $hook = $this->hook();
        $hook->update(['active' => false]);
        $this->migrate();
        $this->assertTrue(Webhooks::used());
        $this->assertSame([__('system.upgrade_report.webhooks_on', ['count' => 1])], UpgradeReport::pull());

        // Run again (the update was stopped in the middle): what somebody chose since stays.
        Settings::set(Webhooks::SETTING, '0');
        $this->migrate();
        $this->assertFalse(Webhooks::used());

        // Only an automation with the step.
        DB::table('webhooks')->delete();
        Settings::set(Webhooks::SETTING, '1');
        $this->calling();
        DB::table('system_meta')->where('key', Webhooks::SETTING)->delete();
        $this->migrate();
        $this->assertTrue(Webhooks::used());
    }

    public function test_the_update_keeps_the_copy_outside_the_server_exactly_as_it_worked(): void
    {
        // Address and passphrase: a copy was sent, also in the time before the database is upgraded.
        Settings::set('backup_remote_url', 'https://storage.example.org/dav');
        RemoteBackup::storeSecret('backup_passphrase', 'correct horse battery');
        $this->assertTrue(RemoteBackup::configured(), 'new files, old database');
        $this->migrate();
        $this->assertSame('1', Settings::get(RemoteBackup::ENABLED));
        $this->assertTrue(RemoteBackup::configured());
        $this->assertSame([], UpgradeReport::pull());

        // An address alone never sent anything: off, and the update says it – a passphrase entered later for a download does not switch it on.
        DB::table('system_meta')->whereIn('key', [RemoteBackup::ENABLED, 'backup_passphrase'])->delete();
        $this->migrate();
        $this->assertSame('0', Settings::get(RemoteBackup::ENABLED));
        $this->assertSame([__('system.upgrade_report.backup_remote_without_passphrase')], UpgradeReport::pull());
        RemoteBackup::storeSecret('backup_passphrase', 'correct horse battery');
        $this->assertFalse(RemoteBackup::configured());

        // A passphrase of another key cannot be read: no copy was sent.
        DB::table('system_meta')->where('key', RemoteBackup::ENABLED)->delete();
        Settings::set('backup_passphrase', 'not readable');
        $this->migrate();
        $this->assertSame('0', Settings::get(RemoteBackup::ENABLED));

        // A new installation has neither: nothing is stored.
        DB::table('system_meta')->whereIn('key', [RemoteBackup::ENABLED, 'backup_remote_url', 'backup_passphrase'])->delete();
        $this->migrate();
        $this->assertNull(Settings::get(RemoteBackup::ENABLED));
        $this->assertFalse(RemoteBackup::enabled());
    }
}

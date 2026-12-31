<?php

namespace Tests\Feature\Api;

use App\Filament\Pages\GlobalSettingsPage;
use App\Filament\Pages\InvoiceSettingsPage;
use App\Filament\Pages\OrganisationSettingsPage;
use App\Http\Controllers\Api\SettingsController;
use App\Models\ApiToken;
use App\Models\DocumentTemplate;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\Retention;
use App\Support\Documents\DocumentTemplates;
use App\Support\Install\Defaults;
use App\Support\LocalTime;
use App\Support\Mail\Newsletter;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use ReflectionMethod;
use Tests\TestCase;

/**
 * GET and PATCH /settings against the pages of the settings: every setting an administrator changes there is in the API, or
 * is refused with its reason (interface only) or with the endpoint that changes it.
 */
class SettingsApiTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'owner@example.org');
    }

    /** @param  list<string>  $scopes */
    private function token(array $scopes, bool $mcp = false): string
    {
        return ApiToken::issue($this->admin, 'test', $scopes, $mcp)['plain'];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return TestResponse<JsonResponse>
     */
    private function tool(string $token, string $name, array $arguments): TestResponse
    {
        return $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]]);
    }

    public function test_every_setting_of_the_pages_is_in_the_api_or_refused_with_a_reason(): void
    {
        $keys = [];
        foreach ([GlobalSettingsPage::class, InvoiceSettingsPage::class, OrganisationSettingsPage::class] as $page) {
            $method = new ReflectionMethod($page, 'keys');
            $keys = [...$keys, ...array_map(strval(...), array_filter((array) $method->invoke(null), is_string(...)))];
        }
        // The switches that take effect at once, the secrets of the backups and the retention of the accounting.
        $keys = [...$keys, 'invoice_attach_paid', 'use_children', 'use_letters', 'use_webhooks', 'backup_remote_enabled', 'proxy_enabled', 'proxy_type', 'proxy_addresses', 'auto_update',
            'backup_passphrase', 'backup_remote_password', Newsletter::ENABLED, Newsletter::FORM, 'newsletter_ask', 'use_accounting', 'use_cost_centers',
            'use_funds', 'use_budgets', 'use_expenses', 'use_balance_sheet', 'expense_four_eyes', Retention::RECEIPT_YEARS, Retention::IBAN_DAYS];
        $readable = array_keys((array) $this->withToken($this->token(['settings:write']))->getJson('/api/v1/settings')->assertOk()->json('data'));
        foreach (array_unique($keys) as $key) {
            $this->assertTrue(in_array($key, $readable, true) || isset(SettingsController::INTERFACE_ONLY[$key]) || isset(SettingsController::ELSEWHERE[$key]),
                "{$key} is in GET /settings, interface only with a reason, or names its endpoint");
        }
    }

    public function test_what_get_answers_can_be_sent_back_as_it_is(): void
    {
        $token = $this->token(['settings:write', 'finance:write']);
        $data = (array) $this->withToken($token)->getJson('/api/v1/settings')->assertOk()->json('data');
        $this->assertNotNull($data['document_template_invoice'] ?? null, 'invoices always print with a template');
        $this->assertNotNull($data['document_template_letter'] ?? null, 'letters always print with a template');
        $writable = array_intersect_key($data, array_flip(['document_template_invoice', 'document_template_letter', 'document_template_membership', 'invoice_due_days', 'mail_color']));
        $this->withToken($token)->patchJson('/api/v1/settings', $writable)->assertOk();
    }

    public function test_the_age_of_the_own_login_and_the_rights_of_the_own_events_are_refused_with_their_reason(): void
    {
        Settings::set('min_login_age', '14');
        Settings::set('own_event_days', '30');
        $token = $this->token(['settings:write']);
        foreach (['min_login_age' => 6, 'own_event_days' => 0] as $key => $value) {
            $refused = $this->withToken($token)->patchJson('/api/v1/settings', [$key => $value, 'organisation_name' => 'Changed'])->assertStatus(422)
                ->assertJsonPath('interface_only', [$key]);
            $this->assertSame(SettingsController::INTERFACE_ONLY[$key], $refused->json('reasons.'.$key));
            $this->assertStringContainsString('only in the admin interface', (string) json_encode($refused->json('message')));
        }
        $this->assertSame(['14', '30'], [Settings::get('min_login_age'), Settings::get('own_event_days')]);
        $this->assertNotSame('Changed', Settings::get('organisation_name'), 'nothing of the request is saved');
        // The updates, the language and the secrets of the backups as well; the newsletter names its endpoint.
        foreach (['backup_remote_enabled' => true, 'auto_update' => true, 'auto_update_days' => 3, 'auto_update_time' => '03:00', 'default_locale' => 'de', 'backup_passphrase' => 'a-long-passphrase', 'backup_remote_password' => 'x'] as $key => $value) {
            $this->withToken($token)->patchJson('/api/v1/settings', [$key => $value])->assertStatus(422)->assertJsonPath('interface_only', [$key]);
        }
        $this->withToken($token)->patchJson('/api/v1/settings', ['newsletter_ask' => true])->assertUnprocessable()
            ->assertJsonValidationErrors(['newsletter_ask' => 'PATCH /newsletter']);
        // MCP passes the call on: refused alike.
        Settings::set('ai_processing', 'all');
        $answer = $this->tool($this->token(['settings:write'], true), 'update_settings', ['own_event_days' => 0]);
        $this->assertTrue((bool) $answer->json('result.isError'));
        $this->assertStringContainsString('own_event_days', (string) json_encode($answer->json('result.content')));
        $this->assertSame('30', Settings::get('own_event_days'));
    }

    public function test_the_numbers_of_the_invoices_go_on_as_on_their_page(): void
    {
        Settings::set('invoice_number_format', 'R-{number}');
        Settings::set('invoice_next_number', '1');
        $token = $this->token(['settings:write']);
        $this->withToken($token)->patchJson('/api/v1/settings', ['invoice_number_format' => 'R-{year}'])->assertUnprocessable()->assertJsonValidationErrors('invoice_number_format');
        $this->withToken($token)->patchJson('/api/v1/settings', ['invoice_next_number' => 0])->assertUnprocessable()->assertJsonValidationErrors('invoice_next_number');
        $this->withToken($token)->patchJson('/api/v1/settings', ['invoice_next_number' => 1250])->assertOk()->assertJsonPath('data.invoice_next_number', 1250);
        $this->assertSame('1250', Settings::get('invoice_next_number'));

        // With {year} the number is the one of the current year; the range over the years stays.
        $year = LocalTime::now()->format('Y');
        $this->withToken($token)->patchJson('/api/v1/settings', ['invoice_number_format' => '{year}-{number}', 'invoice_next_number' => 42])->assertOk()
            ->assertJsonPath('data.invoice_number_format', '{year}-{number}')->assertJsonPath('data.invoice_next_number', 42);
        $this->assertSame(['42', '1250'], [Settings::get('invoice_next_number_'.$year), Settings::get('invoice_next_number')]);

        // Treasurers change the settings of the invoices: finance:write alone is enough for them, not for others.
        $finance = $this->token(['finance:read', 'finance:write']);
        $this->withToken($finance)->patchJson('/api/v1/settings', ['invoice_next_number' => 50, 'invoice_due_days' => 21])->assertOk()->assertJsonPath('data.invoice_next_number', 50);
        $this->withToken($finance)->patchJson('/api/v1/settings', ['invoice_next_number' => 60, 'organisation_name' => 'Other'])->assertForbidden();
        $this->withToken($finance)->patchJson('/api/v1/settings', ['mail_color' => '#123456'])->assertForbidden();
        $this->withToken($this->token(['finance:read']))->patchJson('/api/v1/settings', ['invoice_next_number' => 70])->assertForbidden();
        $this->assertSame('50', Settings::get('invoice_next_number_'.$year));

        // MCP: the same.
        Settings::set('ai_processing', 'all');
        $answer = $this->tool($this->token(['finance:read', 'finance:write'], true), 'update_settings', ['invoice_next_number' => 77]);
        $this->assertFalse((bool) $answer->json('result.isError'), (string) json_encode($answer->json()));
        $this->assertSame('77', Settings::get('invoice_next_number_'.$year));
    }

    public function test_the_colour_of_the_mails_and_the_templates_by_purpose(): void
    {
        $token = $this->token(['settings:write']);
        $this->withToken($token)->patchJson('/api/v1/settings', ['mail_color' => 'green'])->assertUnprocessable()->assertJsonValidationErrors('mail_color');
        $this->withToken($token)->patchJson('/api/v1/settings', ['mail_color' => '#1a2b3c'])->assertOk()->assertJsonPath('data.mail_color', '#1a2b3c');

        $invoice = DocumentTemplate::query()->where('kind', 'invoice')->firstOrFail();
        $letter = DocumentTemplate::query()->where('kind', 'letter')->firstOrFail();
        $second = $invoice->replicate()->fill(['name' => 'Second invoice']);
        $second->save();
        $read = $this->withToken($token)->getJson('/api/v1/settings')->assertOk();
        foreach (array_keys(DocumentTemplates::PURPOSES) as $purpose) {
            $this->assertArrayHasKey(DocumentTemplates::setting($purpose), (array) $read->json('data'));
        }
        $this->withToken($token)->patchJson('/api/v1/settings', ['document_template_membership' => $second->id])->assertOk()->assertJsonPath('data.document_template_membership', $second->id);
        $this->assertSame($second->id, DocumentTemplates::for('membership')->id);
        $this->withToken($token)->patchJson('/api/v1/settings', ['document_template_membership' => null])->assertOk()->assertJsonPath('data.document_template_membership', null);
        // A template of the wrong kind, an unknown one, and no template for the invoices are refused.
        $this->withToken($token)->patchJson('/api/v1/settings', ['document_template_event' => $letter->id])->assertUnprocessable()->assertJsonValidationErrors('document_template_event');
        $this->withToken($token)->patchJson('/api/v1/settings', ['document_template_letter' => $invoice->id])->assertUnprocessable()->assertJsonValidationErrors('document_template_letter');
        $this->withToken($token)->patchJson('/api/v1/settings', ['document_template_reminder' => 999999])->assertUnprocessable()->assertJsonValidationErrors('document_template_reminder');
        $this->withToken($token)->patchJson('/api/v1/settings', ['document_template_invoice' => null])->assertUnprocessable()->assertJsonValidationErrors('document_template_invoice');
        $this->assertNull(Settings::get('document_template_event'));
    }
}

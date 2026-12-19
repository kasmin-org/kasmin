<?php

namespace Tests\Feature\Mail;

use App\Filament\Resources\ApiTokens\Pages\ListApiTokens;
use App\Filament\Resources\HeldMails\HeldMailResource;
use App\Filament\Resources\HeldMails\Pages\ListHeldMails;
use App\Filament\Widgets\TodoOverview;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Automation;
use App\Models\Event;
use App\Models\Group;
use App\Models\Invoice;
use App\Models\NotificationEvent;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Finance\Invoices;
use App\Support\Install\Defaults;
use App\Support\Mail\HeldMails;
use App\Support\People\RuleGroupRefresh;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

/** N11 (F43): what a token "Send mails only after approval" would send waits for a human. */
class HeldMailsTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 10:00'));
        app()->setLocale('de');
        app(Defaults::class)->install('de');
        Settings::set('ai_processing', 'all');
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'admin@example.org');
    }

    /** @param  list<string>  $more */
    private function token(array $more = [], bool $mcp = true, ?bool $hold = null): string
    {
        return ApiToken::issue($this->admin, 'Assistent', ['people:read', 'people:write', 'finance:read', 'finance:write', 'events:read', 'events:write', 'mail:read', 'mail:write', ...$more], $mcp, holdMails: $hold)['plain'];
    }

    private function person(string $name): Person
    {
        $person = Person::factory()->create(['first_name' => $name, 'last_name' => 'Muster', 'birth_date' => '1990-01-01']);
        $person->contactPoints()->create(['type' => 'email', 'value' => strtolower($name).'@example.org']);

        return $person;
    }

    private function invoice(string $name): Invoice
    {
        return app(Invoices::class)->issue(app(Invoices::class)->single($this->person($name), [['description' => 'Kurs', 'amount_cents' => 5000]]));
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return TestResponse<JsonResponse>
     */
    private function mcp(string $token, string $tool, array $arguments = []): TestResponse
    {
        return $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $arguments]])->assertOk();
    }

    private function inMenuOf(string $page): bool
    {
        app()->forgetScopedInstances(); // a new request builds its menu anew

        return str_contains((string) $this->actingAs($this->admin)->withSession(['two_factor_passed' => true])->get($page)->assertOk()->getContent(), HeldMailResource::getUrl());
    }

    public function test_the_mail_of_an_assistant_waits_until_a_human_approves_it(): void
    {
        $invoice = $this->invoice('Anna');
        $this->withToken($this->token())->postJson('/api/v1/invoices/'.$invoice->id.'/send')->assertStatus(202)->assertJsonPath('mails_held', 1)
            ->assertJsonPath('mails_held_note', '1 mail waits for an approval in Kasmin (Communication → Mails to approve) and is not sent before.');
        $mail = OutgoingMail::query()->where('person_id', $invoice->payer_id)->sole();
        $this->assertSame('held', $mail->status);
        $this->assertSame('Mails, die der Zugang „Assistent“ ausgelöst hat, warten auf Freigabe.', NotificationEvent::query()->where('topic', 'held_mails')->sole()->getAttribute('summary'));

        $this->actingAs($this->admin);
        $this->assertTrue($this->inMenuOf('/admin/mailings'));
        $this->assertFalse($this->inMenuOf('/admin/settings/global'), 'only in the menu of its area');
        $this->assertSame('1', HeldMailResource::getNavigationBadge());
        $page = Livewire::test(ListHeldMails::class)->assertCanSeeTableRecords([$mail])->assertSee('anna@example.org')->assertSee('Assistent');
        $page->mountTableAction('read', $mail)->assertMountedActionModalSee($mail->subject)->assertMountedActionModalSeeHtml('srcdoc=')->unmountAction();
        $page->callTableBulkAction('approve_all', [$mail])->assertNotified('Eine Mail freigegeben.');
        $this->assertSame('queued', $mail->refresh()->status);
        $this->assertSame('Assistent', data_get(AuditEvent::query()->where('action', 'mail.approved')->sole()->getAttribute('meta'), 'token'));
        $this->assertFalse(HeldMails::approve($mail), 'only once');
    }

    public function test_discarding_and_what_has_changed_meanwhile(): void
    {
        $anna = $this->invoice('Anna');
        $ben = $this->invoice('Ben');
        $token = $this->token();
        foreach ([$anna, $ben] as $invoice) {
            $this->withToken($token)->postJson('/api/v1/invoices/'.$invoice->id.'/send')->assertStatus(202);
        }
        $this->assertSame(1, NotificationEvent::query()->where('topic', 'held_mails')->count(), 'told once, not per mail');
        $this->travel(1)->hours();
        $anna->update(['status' => 'cancelled']);
        $this->actingAs($this->admin);
        $mails = HeldMails::waiting()->get();
        $page = Livewire::test(ListHeldMails::class)->assertSee('Seither geändert: Rechnung '.$anna->number.' – Storniert.')->assertDontSee('Rechnung '.$ben->number.' –');
        $page->callTableBulkAction('discard_all', $mails)->assertNotified('2 Mails verworfen.');
        $this->assertSame(['cancelled'], OutgoingMail::query()->whereNotNull('held_by_token_id')->distinct()->pluck('status')->all());
        $this->assertNull(HeldMailResource::getNavigationBadge());
    }

    public function test_a_corrected_invoice_and_another_address_are_named(): void
    {
        $invoice = $this->invoice('Kim');
        $this->withToken($this->token())->postJson('/api/v1/invoices/'.$invoice->id.'/send')->assertStatus(202);
        $mail = HeldMails::waiting()->sole();
        $this->assertSame([], HeldMails::changed($mail));
        $this->travel(1)->days();
        $invoice->refresh()->forceFill(['status' => 'corrected'])->save();
        $invoice->payer?->contactPoints()->where('type', 'email')->update(['value' => 'neu@example.org']);
        $this->assertSame(['Seither geändert: Rechnung '.$invoice->number.' – Korrigiert.', 'Seither geändert: die E-Mail-Adresse. Diese Mail geht noch an die alte; jetzt eingetragen ist neu@example.org.'], HeldMails::changed($mail->refresh()));
        $invoice->payer?->contactPoints()->delete();
        $this->assertContains('Seither geändert: Die E-Mail-Adresse ist nicht mehr eingetragen.', HeldMails::changed($mail->refresh()));
    }

    public function test_the_registration_changed_since(): void
    {
        $event = Event::query()->create(['title' => 'Lager', 'status' => 'open', 'starts_at' => '2027-07-01', 'ends_at' => '2027-07-08']);
        $anna = $this->person('Anna');
        $participation = Participation::query()->create(['event_id' => $event->id, 'person_id' => $anna->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);
        $mail = OutgoingMail::query()->create(['to_address' => 'anna@example.org', 'to_name' => 'Anna', 'subject' => 'x', 'html' => 'x', 'text' => 'x', 'person_id' => $anna->id, 'event_id' => $event->id]);
        $this->assertSame([], HeldMails::changed($mail));
        $this->travel(5)->minutes();
        $participation->update(['status' => 'cancelled']);
        $this->assertSame(['Seither geändert: Anmeldung von Anna Muster – Storniert.'], HeldMails::changed($mail));
    }

    public function test_what_an_automation_sends_because_of_the_request_is_held_as_well_also_through_groups_with_rules(): void
    {
        $group = Group::query()->create(['name' => 'Erwachsene', 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => [['field' => 'age', 'min' => 18]]]]);
        Automation::query()->create(['key' => 'own_hello', 'name' => 'Hallo', 'action' => 'custom', 'trigger' => 'on_group_joined', 'trigger_config' => ['group' => $group->id], 'mode' => 'automatic', 'active' => true,
            'config' => ['target' => ['source' => 'subject'], 'steps' => [['type' => 'send_mail', 'template' => 'newsletter', 'to' => 'person']]]]);
        app(RuleGroupRefresh::class)->forget();
        $this->withToken($this->token())->postJson('/api/v1/people', ['first_name' => 'Carl', 'last_name' => 'Muster', 'birth_date' => '1980-01-01', 'email' => 'carl@example.org'])->assertCreated();
        app(RuleGroupRefresh::class)->flush(); // the end of the request
        $this->assertSame(1, $group->people()->count());
        $this->assertSame('held', OutgoingMail::query()->where('to_address', 'carl@example.org')->sole()->status);
    }

    public function test_only_this_token_holds_and_the_switch_is_on_for_assistants(): void
    {
        $send = function (string $token, string $name): string {
            $invoice = $this->invoice($name);
            $this->withToken($token)->postJson('/api/v1/invoices/'.$invoice->id.'/send')->assertStatus(202);

            return OutgoingMail::query()->where('person_id', $invoice->payer_id)->sole()->status;
        };
        $this->assertSame('held', $send($this->token(), 'Anna'), 'an assistant: on by default');
        $this->assertSame('queued', $send($this->token(hold: false), 'Ben'), 'switched off');
        $this->assertSame('queued', $send($this->token(mcp: false), 'Cleo'), 'any other connection: off by default');
        $this->assertSame('held', $send($this->token(mcp: false, hold: true), 'Dora'));
        $this->assertTrue(app(Invoices::class)->send($this->invoice('Emil')), 'a human');
        $this->assertSame('queued', OutgoingMail::query()->where('to_address', 'emil@example.org')->sole()->status);

        $this->actingAs($this->admin);
        $page = Livewire::test(ListApiTokens::class)->mountAction('create')->assertSchemaStateSet(['mcp' => false, 'hold_mails' => false]);
        $page->fillForm(['name' => 'Neu', 'scopes' => ['mail:read']])->set('mountedActions.0.data.mcp', true)->assertSchemaStateSet(['hold_mails' => true])
            ->set('mountedActions.0.data.mcp', false)->assertSchemaStateSet(['hold_mails' => false])->set('mountedActions.0.data.mcp', true);
        $page->callMountedAction()->assertHasNoFormErrors();
        $token = ApiToken::query()->where('name', 'Neu')->sole();
        $this->assertTrue($token->hold_mails);
        Livewire::test(ListApiTokens::class)->callTableAction('hold_mails', $token);
        $this->assertFalse($token->refresh()->hold_mails);
        $this->assertTrue(AuditEvent::query()->where('action', 'api.token_hold_mails_changed')->exists());
    }

    public function test_rest_and_mcp_list_and_decide_only_with_the_right_to_approve(): void
    {
        $invoice = $this->invoice('Anna');
        $token = $this->token();
        $this->withToken($token)->postJson('/api/v1/invoices/'.$invoice->id.'/send')->assertStatus(202);
        $mail = HeldMails::waiting()->sole();
        $this->withToken($token)->getJson('/api/v1/held-mails')->assertOk()->assertJsonPath('data.0.id', $mail->id)->assertJsonPath('data.0.token', 'Assistent')->assertJsonPath('data.0.status', 'held');
        $this->withToken($token)->postJson('/api/v1/held-mails/'.$mail->id.'/approve')->assertForbidden();
        $this->mcp($token, 'list_held_mails')->assertSee('anna@example.org');
        $decider = $this->token(['approvals:decide']);
        $this->mcp($decider, 'approve_held_mail', ['id' => $mail->id])->assertJsonPath('result.isError', false);
        $this->assertSame('queued', $mail->refresh()->status);
        $this->withToken($decider)->postJson('/api/v1/held-mails/'.$mail->id.'/discard')->assertConflict();
    }

    public function test_a_waiting_mail_is_a_task_and_is_not_forgotten_when_its_token_is_deleted(): void
    {
        $this->withToken($this->token())->postJson('/api/v1/invoices/'.$this->invoice('Anna')->id.'/send')->assertStatus(202);
        ApiToken::query()->delete();
        $mail = HeldMails::waiting()->sole();
        $this->assertNull($mail->held_by_token_id);
        $this->actingAs($this->admin);
        $this->assertTrue($this->inMenuOf('/admin/mailings'), 'as long as one waits');
        Livewire::test(TodoOverview::class)->assertSeeHtml('data-todo="held_mails"')->assertSeeHtml(HeldMailResource::getUrl('index'));
        Livewire::test(ListHeldMails::class)->assertCanSeeTableRecords([$mail]);
        $this->assertTrue(HeldMails::discard($mail));
        $this->assertFalse($this->inMenuOf('/admin/mailings'));
        Livewire::test(TodoOverview::class)->assertDontSeeHtml('data-todo="held_mails"');
    }
}

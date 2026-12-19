<?php

namespace Tests\Feature\Events;

use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Support\RecurrenceActions;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Event;
use App\Models\MailTemplate;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Models\Role;
use App\Support\Events\Cancellation;
use App\Support\Events\EventStatus;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Feedback round 02e, item 1: cancelling an event tells the people registered with the mail "Event cancelled"; the dialog
 * names the consequences with the real numbers ("Yes, cancel the event and send 4 e-mails") and only cancels once the
 * confirmation word is typed. REST/MCP need confirm true, can preview with dry_run and answer how many mails were queued.
 */
class EventCancellationNoticeTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    private Event $camp;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::set('use_letters', '1'); // N11 (34): off by default
        $this->travelTo(Carbon::parse('2027-03-10 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'ada@example.org');
        $this->camp = Event::query()->create(['title' => 'Summer camp 2027', 'starts_at' => '2027-07-17 10:00', 'ends_at' => '2027-07-24 16:00', 'status' => 'open']);
        $this->camp->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 30]);

        // Ash: two legal guardians with an address (2 mails). Birch on the waitlist: one guardian (1 mail). Cedar registered
        // itself as an adult (1 mail). Dale: guardian wants letters (1 letter). Elm cancelled already and Fir without any
        // address: nothing.
        $this->register('Ash', 'registered', ['ash1@example.org', 'ash2@example.org']);
        $this->register('Birch', 'waitlist', ['birch@example.org']);
        $cedar = Person::factory()->create(['first_name' => 'Cedar', 'last_name' => 'Adult', 'birth_date' => '1995-01-01']);
        $cedar->contactPoints()->create(['type' => 'email', 'value' => 'cedar@example.org']);
        $this->camp->participations()->create(['person_id' => $cedar->id, 'role_key' => 'child', 'status' => 'confirmed', 'registered_by_id' => $cedar->id, 'registered_at' => now()]);
        $dale = $this->register('Dale', 'offered', []);
        $dale->guardians()->first()?->forceFill(['postal_mail' => true])->save();
        $this->register('Elm', 'cancelled', ['elm@example.org']);
        $this->register('Fir', 'requested', []);
    }

    /** @param  list<string>  $addresses  one legal guardian per address (one without an address if empty) */
    private function register(string $name, string $status, array $addresses): Person
    {
        $child = Person::factory()->create(['first_name' => 'Child', 'last_name' => $name, 'birth_date' => '2016-05-01']);
        foreach ($addresses === [] ? [null] : $addresses as $i => $address) {
            $guardian = Person::factory()->create(['first_name' => 'Guardian'.$i, 'last_name' => $name, 'birth_date' => '1985-01-01']);
            if ($address !== null) {
                $guardian->contactPoints()->create(['type' => 'email', 'value' => $address]);
            }
            $child->guardians()->attach($guardian->id);
        }
        $this->camp->participations()->create(['person_id' => $child->id, 'role_key' => 'child', 'status' => $status, 'registered_at' => now()]);

        return $child;
    }

    /** The mails "Event cancelled" (letters are outgoing mails with an empty address). */
    private function notices(): int
    {
        return OutgoingMail::query()->where('subject', 'Cancelled: Summer camp 2027')->where('to_address', '!=', '')->count();
    }

    public function test_the_consequences_count_the_real_mails_and_letters(): void
    {
        $this->assertSame(['registrations' => 5, 'mails' => 4, 'letters' => 1, 'open_invoices' => 0], app(Cancellation::class)->consequences($this->camp));

        // Without the active template nobody is told, and the button says so.
        MailTemplate::query()->where('key', 'event_cancelled')->update(['active' => false]);
        $this->assertSame(['registrations' => 5, 'mails' => 0, 'letters' => 0, 'open_invoices' => 0], app(Cancellation::class)->consequences($this->camp));
    }

    public function test_the_button_names_the_mails_in_both_languages(): void
    {
        $this->assertSame('Yes, cancel the event and send 38 e-mails', RecurrenceActions::buttonLabel(38, 0));
        $this->assertSame('Yes, cancel the event and send 1 e-mail', RecurrenceActions::buttonLabel(1, 0));
        $this->assertSame('Yes, cancel the event, send 4 e-mails and print 1 letter', RecurrenceActions::buttonLabel(4, 1));
        $this->assertSame('Yes, cancel the event without sending e-mails', RecurrenceActions::buttonLabel(0, 0));
        app()->setLocale('de');
        $this->assertSame('Ja, Veranstaltung absagen und 38 E-Mails verschicken', RecurrenceActions::buttonLabel(38, 0));
        $this->assertSame('Ja, Veranstaltung absagen, ohne E-Mails zu verschicken', RecurrenceActions::buttonLabel(0, 0));
        $this->assertTrue(RecurrenceActions::confirmed(' Absagen '));
        $this->assertFalse(RecurrenceActions::confirmed('cancel'));
    }

    public function test_the_dialog_needs_the_confirmation_word_and_sends_the_notices(): void
    {
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        $page = Livewire::test(EditEvent::class, ['record' => $this->camp->getRouteKey()])->mountAction('cancel_event')
            ->assertMountedActionModalSee('5 people are registered')->assertMountedActionModalSee('5 messages “Event cancelled”')
            ->assertMountedActionModalSee('Yes, cancel the event, send 4 e-mails and print 1 letter');
        // A wrong word is refused on the server as well (the button is disabled in the browser).
        $page->setActionData(['confirm' => 'yes'])->callMountedAction()->assertHasActionErrors(['confirm']);
        $this->assertSame('open', $this->camp->refresh()->status);

        $page->setActionData(['confirm' => 'cancel'])->callMountedAction()->assertHasNoActionErrors()->assertNotified();
        $this->assertSame('cancelled', $this->camp->refresh()->status);
        $this->assertSame(4, $this->notices());
        $this->assertSame(['ash1@example.org', 'ash2@example.org', 'birch@example.org', 'cedar@example.org'],
            OutgoingMail::query()->where('subject', 'Cancelled: Summer camp 2027')->where('to_address', '!=', '')->orderBy('to_address')->pluck('to_address')->all());
    }

    /**
     * Package 09: the numbers are counted when the dialog opens, not again on every keystroke in the live confirmation field
     * (several hundred registrations made typing slow); cancelling counts again and sends to who is registered then.
     */
    public function test_typing_the_confirmation_word_does_not_count_again(): void
    {
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        $counts = 0;
        DB::listen(function (QueryExecuted $query) use (&$counts) {
            // Counting asks first whether the template "Event cancelled" is active (Cancellation::notices()).
            if (str_contains($query->sql, 'exists') && str_contains($query->sql, 'mail_templates') && in_array(Cancellation::TEMPLATE, $query->bindings, true)) {
                $counts++;
            }
        });
        $page = Livewire::test(EditEvent::class, ['record' => $this->camp->getRouteKey()]);
        $page->mountAction('cancel_event');
        $page->assertMountedActionModalSee('Yes, cancel the event, send 4 e-mails and print 1 letter');
        $this->assertSame(1, $counts, 'counted once when the dialog opens');
        foreach (['c', 'ca', 'can', 'canc', 'cance', 'cancel'] as $typed) {
            $page->setActionData(['confirm' => $typed]);
        }
        $page->assertMountedActionModalSee('Yes, cancel the event, send 4 e-mails and print 1 letter');
        $this->assertSame(1, $counts, 'typing does not count again');

        // A registration that comes in meanwhile is told all the same: the action counts again.
        $this->register('Gale', 'registered', ['gale@example.org']);
        $page->callMountedAction();
        $page->assertHasNoActionErrors();
        $this->assertSame(5, $this->notices());
    }

    public function test_the_dialog_can_cancel_without_telling_anybody(): void
    {
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        Livewire::test(EditEvent::class, ['record' => $this->camp->getRouteKey()])->mountAction('cancel_event')
            ->setActionData(['notify' => false, 'confirm' => 'cancel'])->assertMountedActionModalSee('Yes, cancel the event without sending e-mails')
            ->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame(['cancelled', 0], [$this->camp->refresh()->status, $this->notices()]);
    }

    public function test_rest_needs_confirm_previews_with_dry_run_and_names_the_mails(): void
    {
        $token = ApiToken::issue($this->admin, 'test', ['events:write'])['plain'];
        $url = "/api/v1/events/{$this->camp->public_id}/cancel";
        $this->withToken($token)->postJson($url)->assertStatus(422)->assertJsonValidationErrors('confirm')
            ->assertJsonPath('errors.confirm.0', 'Send confirm: true to cancel the event. Registrations: 5; the message "Event cancelled" would go out as 4 e-mail(s) and 1 letter(s) (notify: false sends none).');
        $this->withToken($token)->postJson($url, ['dry_run' => true])->assertOk()
            ->assertJsonPath('data', ['dry_run' => true, 'registrations' => 5, 'mails' => 4, 'letters' => 1, 'open_invoices' => 0]);
        $this->withToken($token)->postJson($url, ['dry_run' => true, 'notify' => false])->assertOk()->assertJsonPath('data.mails', 0);
        $this->assertSame(['open', 0], [$this->camp->refresh()->status, $this->notices()]);

        $this->withToken($token)->postJson($url, ['confirm' => true])->assertOk()
            ->assertJsonPath('data.event.status', 'cancelled')->assertJsonPath('data.mails_queued', 4)->assertJsonPath('data.letters_queued', 1);
        $this->assertSame(4, $this->notices());
        $this->withToken($token)->postJson($url, ['dry_run' => true])->assertStatus(422);
    }

    public function test_rest_without_notify_sends_nothing(): void
    {
        $token = ApiToken::issue($this->admin, 'test', ['events:write'])['plain'];
        $this->withToken($token)->postJson("/api/v1/events/{$this->camp->public_id}/cancel", ['confirm' => true, 'notify' => false])->assertOk()
            ->assertJsonPath('data.mails_queued', 0)->assertJsonPath('data.letters_queued', 0);
        $this->assertSame(0, $this->notices());
    }

    /** 45B: "Cancelled" only with the action – the form of the event, PATCH and MCP update_event refuse the status. */
    public function test_the_status_cancelled_comes_only_with_the_action(): void
    {
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        Livewire::test(EditEvent::class, ['record' => $this->camp->getRouteKey()])
            ->assertSee(__('admin.event.status_hint')) // G36: one short sentence that names "More actions"
            ->fillForm(['status' => 'cancelled'])->call('save')->assertHasFormErrors(['status']);
        $this->assertSame('open', $this->camp->refresh()->status);

        $token = ApiToken::issue($this->admin, 'test', ['events:write'])['plain'];
        $this->withToken($token)->patchJson("/api/v1/events/{$this->camp->public_id}", ['status' => 'cancelled'])->assertStatus(422)
            ->assertJsonPath('errors.status.0', 'An event is cancelled with POST /api/v1/events/{id}/cancel (MCP cancel_event), which tells the people registered – not with the status.');
        $this->withToken($token)->postJson('/api/v1/events', ['title' => 'Cancelled at once', 'starts_at' => '2027-08-01 10:00', 'ends_at' => '2027-08-02 10:00', 'status' => 'cancelled'])
            ->assertStatus(422)->assertJsonValidationErrors('status');
        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($this->admin, 'assistant', ['events:write'], true)['plain'];
        $answer = $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'update_event', 'arguments' => ['id' => $this->camp->public_id, 'status' => 'cancelled']]])
            ->assertOk()->assertJsonPath('result.isError', true);
        $text = $answer->json('result.content.0.text');
        $this->assertIsString($text);
        $this->assertStringContainsString('(MCP cancel_event)', $text);
        $this->assertSame(['open', 0], [$this->camp->refresh()->status, $this->notices()]);

        // Cancelled by the action, the status may stay in the form and with PATCH.
        $this->withToken($token)->postJson("/api/v1/events/{$this->camp->public_id}/cancel", ['confirm' => true, 'notify' => false])->assertOk();
        $this->withToken($token)->patchJson("/api/v1/events/{$this->camp->public_id}", ['status' => 'cancelled', 'location' => 'Club house'])->assertOk();
        $this->withToken($token)->patchJson("/api/v1/events/{$this->camp->public_id}", ['location' => 'Camp site'])->assertOk(); // without the status
        Livewire::test(EditEvent::class, ['record' => $this->camp->getRouteKey()])->call('save')->assertHasNoFormErrors();
    }

    /**
     * 88B: back from "Cancelled" only with the action "Take place after all" (admin interface, POST /events/{id}/reinstate, MCP
     * reinstate_event), with an audit entry – the form of the event, PATCH and MCP update_event refuse another status.
     */
    public function test_back_from_cancelled_only_with_the_action_take_place_after_all(): void
    {
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        $token = ApiToken::issue($this->admin, 'test', ['events:write'])['plain'];
        $url = "/api/v1/events/{$this->camp->public_id}";
        $this->withToken($token)->postJson($url.'/reinstate', ['status' => 'open'])->assertStatus(422)->assertJsonValidationErrors('event'); // not cancelled
        $this->withToken($token)->postJson($url.'/cancel', ['confirm' => true, 'notify' => false])->assertOk();

        // The form shows only "Cancelled" and refuses another status; PATCH and MCP update_event too.
        Livewire::test(EditEvent::class, ['record' => $this->camp->getRouteKey()])
            ->assertSee('Take place after all')
            ->fillForm(['status' => 'open'])->call('save')->assertHasFormErrors(['status']);
        $this->withToken($token)->patchJson($url, ['status' => 'open'])->assertStatus(422)
            ->assertJsonPath('errors.status.0', 'The event is cancelled: it takes place again only with POST /api/v1/events/{id}/reinstate (MCP reinstate_event), which records it in the audit log – not with the status (88B).');
        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($this->admin, 'assistant', ['events:write'], true)['plain'];
        $call = fn (string $name, array $arguments) => $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]])->assertOk();
        $call('update_event', ['id' => $this->camp->public_id, 'status' => 'open'])->assertJsonPath('result.isError', true);
        $this->assertSame('cancelled', $this->camp->refresh()->status);

        // Not "cancelled" again, not an unknown status.
        $this->withToken($token)->postJson($url.'/reinstate', ['status' => 'cancelled'])->assertStatus(422)->assertJsonValidationErrors('status');
        $this->withToken($token)->postJson($url.'/reinstate', ['status' => 'postponed'])->assertStatus(422)->assertJsonValidationErrors('status');
        $this->withToken(ApiToken::issue($this->admin, 'read', ['events:read'])['plain'])->postJson($url.'/reinstate')->assertForbidden();

        // REST: the default status is "announced"; the audit log records it.
        $this->withToken($token)->postJson($url.'/reinstate')->assertOk()->assertJsonPath('data.status', 'announced');
        $audit = AuditEvent::query()->where('action', 'event.reinstated')->where('subject_id', $this->camp->id)->sole();
        $this->assertEquals(['status' => 'announced', 'on_behalf_of' => $this->admin->id], $audit->meta);
        $this->assertSame('api', $audit->actor_type);
        $this->assertSame(0, $this->notices(), 'no mail');

        // MCP passes the call on.
        $this->withToken($token)->postJson($url.'/cancel', ['confirm' => true, 'notify' => false])->assertOk();
        $text = $call('reinstate_event', ['event' => $this->camp->public_id, 'status' => 'open'])->assertJsonPath('result.isError', false)->json('result.content.0.text');
        $this->assertIsString($text);
        $this->assertStringContainsString('"status":"open"', $text);

        // The admin interface: the action, with an audit entry of the person.
        $this->withToken($token)->postJson($url.'/cancel', ['confirm' => true, 'notify' => false])->assertOk();
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        Livewire::test(EditEvent::class, ['record' => $this->camp->getRouteKey()])->callAction('reinstate_event', data: ['status' => 'closed'])->assertHasNoActionErrors();
        $this->assertSame('closed', $this->camp->refresh()->status);
        $this->assertSame(3, AuditEvent::query()->where('action', 'event.reinstated')->count());
        $this->assertSame('person', AuditEvent::query()->where('action', 'event.reinstated')->orderByDesc('id')->value('actor_type'));
    }

    /**
     * Review after 0.65: the status chosen with *Take place after all* stays. The status by date (EventStatus) skips cancelled
     * events, so their last check is from before the cancellation – the dates that passed while the event was cancelled
     * (here: registration opens) acted at the next run and opened the registration of an event set to "Announced" by hand.
     */
    public function test_review_after_065_the_status_chosen_when_taking_place_after_all_stays(): void
    {
        $this->camp->forceFill(['status' => 'announced', 'registration_opens_at' => '2027-04-01 08:00', 'registration_closes_at' => '2027-06-30 20:00'])->save();
        app(EventStatus::class)->tick(); // checked on 10 March: nothing due yet
        $this->assertSame('announced', $this->camp->refresh()->status);
        app(Cancellation::class)->cancel($this->camp);

        // Cancelled on 10 March; on 15 April (the registration opened on 1 April meanwhile) it takes place after all, announced.
        $this->travelTo(Carbon::parse('2027-04-15 09:00'));
        app(EventStatus::class)->tick();
        app(Cancellation::class)->reinstate($this->camp->refresh(), 'announced');
        app(EventStatus::class)->tick();
        $this->assertSame('announced', $this->camp->refresh()->status, 'a date before the reinstatement does not act afterwards');

        // Dates after it act as always.
        $this->travelTo(Carbon::parse('2027-07-01 09:00'));
        app(EventStatus::class)->tick();
        $this->assertSame('announced', $this->camp->refresh()->status, 'registration closes: only from open');
        $this->travelTo(Carbon::parse('2027-07-17 11:00'));
        app(EventStatus::class)->tick();
        $this->assertSame('running', $this->camp->refresh()->status);
    }

    /**
     * 105A (package 15): an event set back by hand from "Finished" (or "Archived") to an active status counts as checked then –
     * the dates that passed while it was finished do not override the status chosen at the next run; later dates act as always.
     * Through the form, PATCH and MCP update_event alike (the model sets it).
     */
    public function test_an_event_set_back_from_finished_by_hand_keeps_the_status_chosen(): void
    {
        $this->camp->forceFill(['status' => 'finished', 'registration_opens_at' => '2027-04-01 08:00', 'registration_closes_at' => '2027-06-30 20:00'])->save();
        $this->travelTo(Carbon::parse('2027-04-15 09:00')); // registration opened on 1 April meanwhile
        app(EventStatus::class)->tick();
        $this->assertSame('finished', $this->camp->refresh()->status, 'a finished event is left alone');

        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        Livewire::test(EditEvent::class, ['record' => $this->camp->getRouteKey()])->fillForm(['status' => 'announced'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('2027-04-15 09:00', $this->camp->refresh()->status_checked_at?->format('Y-m-d H:i'));
        app(EventStatus::class)->tick();
        $this->assertSame('announced', $this->camp->refresh()->status, 'the opening of the registration before does not act');

        // Over REST the same: archived, then announced again a day later.
        $this->camp->forceFill(['status' => 'archived'])->save();
        $this->travelTo(Carbon::parse('2027-04-16 09:00'));
        $token = ApiToken::issue($this->admin, 'test', ['events:read', 'events:write'])['plain'];
        $this->withToken($token)->patchJson("/api/v1/events/{$this->camp->public_id}", ['status' => 'announced'])->assertOk();
        app(EventStatus::class)->tick();
        $this->assertSame('announced', $this->camp->refresh()->status);
        $this->assertSame('2027-04-16 09:00', $this->camp->status_checked_at?->format('Y-m-d H:i'));

        // A change between active statuses does not count as a check; later dates act as always.
        $this->travelTo(Carbon::parse('2027-07-01 09:00'));
        app(EventStatus::class)->tick();
        $this->assertSame('announced', $this->camp->refresh()->status, 'registration closes: only from open');
        $this->travelTo(Carbon::parse('2027-07-17 11:00'));
        app(EventStatus::class)->tick();
        $this->assertSame('running', $this->camp->refresh()->status);
    }
}

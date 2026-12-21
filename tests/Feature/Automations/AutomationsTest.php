<?php

namespace Tests\Feature\Automations;

use App\Filament\Resources\Automations\Pages\EditAutomation;
use App\Models\Automation;
use App\Models\AutomationApprovalToken;
use App\Models\AutomationRun;
use App\Models\Event;
use App\Models\Form;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Automations\Approvals;
use App\Support\Automations\Engine;
use App\Support\Automations\Families;
use App\Support\Events\RegistrationException;
use App\Support\Events\Registrations;
use App\Support\Install\AutomationDefaults;
use App\Support\Install\Defaults;
use App\Support\Install\FormDefaults;
use App\Support\Install\MailTemplateDefaults;
use App\Support\Mail\MailLinks;
use App\Support\People\Guardianships;
use App\Support\Settings;
use Filament\Forms\Components\Select;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class AutomationsTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    private Person $board;

    protected function setUp(): void
    {
        parent::setUp();
        // Daily automations start after their configured time: tests run at a fixed time of day.
        $this->travelTo(now()->setTime(12, 0));
        app(Defaults::class)->installRoles();
        app(MailTemplateDefaults::class)->install();
        app(FormDefaults::class)->install(camp: true);
        app(AutomationDefaults::class)->install();
        app()->setLocale('en');
        Settings::set('organisation_name', 'Example Camp');
        Settings::set('approval_summary_time', ''); // these tests are about single requests; the summary has its own tests

        $this->event = Event::query()->create(['title' => 'Summer camp 2027', 'starts_at' => now()->addMonths(3), 'ends_at' => now()->addMonths(3)->addWeek(), 'status' => 'open']);
        $this->event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 2, 'price_cents' => 40000]);
        $this->event->installments()->create(['key' => 'deposit', 'label' => 'Deposit', 'kind' => 'fixed', 'amount_cents' => 10000, 'due_days' => 14, 'discounts_apply' => false]);

        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'board')->value('id')]);
        $this->board = self::loginAddress($person->id, 'board@example.org');
    }

    private function family(string $name): Participation
    {
        $guardian = $this->guardian($name);
        $child = Person::factory()->create(['first_name' => 'Kid', 'last_name' => $name, 'birth_date' => now()->subYears(10)->toDateString()]);
        app(Guardianships::class)->add($child, $guardian, 'test');

        return app(Registrations::class)->register($this->event, $child, 'child', $guardian);
    }

    private function guardian(string $name): Person
    {
        $guardian = Person::factory()->create(['first_name' => 'G', 'last_name' => $name, 'birth_date' => '1980-01-01']);
        $guardian->contactPoints()->create(['type' => 'email', 'value' => Str::lower($name).'@example.org']);

        return $guardian;
    }

    private function automation(string $key): Automation
    {
        $a = Automation::query()->where('key', $key)->firstOrFail();
        $a->update(['active' => true]);

        return $a;
    }

    /** An own automation that confirms the participants of an event, started by the button; asks the approvers first. */
    private function confirming(string $mode = 'confirm'): Automation
    {
        return Automation::query()->create(['name' => 'Confirm all', 'action' => 'custom', 'trigger' => 'manual', 'mode' => $mode, 'active' => true,
            'config' => ['target' => ['source' => 'event', 'statuses' => ['registered']], 'steps' => [['type' => 'set_status', 'status' => 'confirmed']]]]);
    }

    private function confirmed(): int
    {
        return Participation::query()->where('status', 'confirmed')->count();
    }

    /** What a button already does has no shipped automation: whoever wants it automatic builds an own one. */
    public function test_no_shipped_automation_repeats_a_button(): void
    {
        $this->assertSame([], array_values(array_intersect(['close_event', 'waitlist_positions', 'payment_followup', 'deposit_invoices', 'balance_invoices', 'event_information'],
            Automation::query()->pluck('key')->all())));
        $this->assertSame([], array_values(array_intersect(['close_event', 'waitlist_positions', 'payment_followup', 'invoice_run', 'send_template'], array_keys(Engine::ACTIONS))));
        $this->assertFalse(\App\Models\MailTemplate::query()->where('key', 'waitlist_position')->exists());
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('participations', 'notified_position'));
    }

    public function test_cancellation_offers_the_place_after_approval_by_mail_link(): void
    {
        $this->automation('waitlist_offers');
        $a = $this->family('Alpha');
        $this->family('Beta');
        $waiting = $this->family('Gamma');
        $this->assertSame('waitlist', $waiting->status);

        app(Registrations::class)->cancel($a->load('event'));
        $run = AutomationRun::query()->firstOrFail();
        $this->assertSame('pending_approval', $run->status);
        $this->assertCount(1, $run->plan);
        $this->assertSame('waitlist', $waiting->refresh()->status, 'nothing happens before the approval');
        $request = OutgoingMail::query()->where('to_address', 'board@example.org')->firstOrFail();
        $this->assertStringContainsString('Approval needed', $request->subject);

        // A link opens a page; GET does not decide.
        $this->assertSame(0, AutomationApprovalToken::query()->count(), 'the stored mail has no link that decides');
        $this->assertStringContainsString('/approvals/'.MailLinks::PLACEHOLDER, $request->html);
        $this->post('/approvals/'.MailLinks::PLACEHOLDER, ['decision' => 'approve']);
        $this->assertSame('pending_approval', $run->refresh()->status);
        $sent = MailLinks::resolve($request);
        $this->assertSame(1, preg_match('#/approvals/([A-Za-z0-9]{48})\?decision=approve#', $sent['html'], $m));
        $this->assertDoesNotMatchRegularExpression('#/approvals/[A-Za-z0-9]{48}#', $request->refresh()->html.$request->text);
        $token = $m[1] ?? '';
        $this->get('/approvals/'.$token)->assertOk()->assertSee('Yes, run it')->assertSee('Kid Gamma');
        $this->assertSame('pending_approval', $run->refresh()->status);

        $this->post('/approvals/'.$token, ['decision' => 'approve'])->assertRedirect('/approvals/done');
        $offered = Participation::query()->findOrFail($waiting->id);
        $this->assertSame('offered', $offered->status);
        $this->assertNotNull($offered->offer_expires_at);
        $this->assertSame('done', $run->refresh()->status);
        $this->assertSame($this->board->id, $run->refresh()->decided_by_id);
        $this->assertTrue(OutgoingMail::query()->where('to_address', 'gamma@example.org')->where('subject', 'like', 'A place is free%')->exists());

        // The link works only once.
        $this->get('/approvals/'.$token)->assertSee('Link no longer valid');
    }

    public function test_guardian_accepts_or_offer_expires_and_moves_on(): void
    {
        $this->automation('waitlist_offers')->update(['mode' => 'automatic']);
        $this->automation('offer_expiry');
        $a = $this->family('Alpha');
        $this->family('Beta');
        $c = $this->family('Gamma');
        $d = $this->family('Delta');

        app(Registrations::class)->cancel($a->load('event'));
        $this->assertSame('offered', $c->refresh()->status, 'automatic mode runs without approval');

        $this->travel(8)->days();
        app(Engine::class)->tick();
        $this->assertSame('declined', $c->refresh()->status);
        $this->assertSame('offered', $d->refresh()->status, 'the freed place goes to the next one');

        app(Registrations::class)->answerOffer(Participation::query()->findOrFail($d->id), true);
        $this->assertSame('registered', $d->refresh()->status);
    }

    public function test_portal_offer_buttons(): void
    {
        $this->automation('waitlist_offers')->update(['mode' => 'automatic']);
        $a = $this->family('Alpha');
        $this->family('Beta');
        $c = $this->family('Gamma');
        app(Registrations::class)->cancel($a->load('event'));
        $child = Person::query()->findOrFail($c->person_id);
        $guardian = $child->guardians()->firstOrFail();
        $user = self::loginAddress($guardian->id, 'gamma@example.org');

        $this->actingAs($user)->get('/portal/children/'.$child->public_id)->assertSee('A place has become free!');
        $this->post('/portal/children/'.$child->public_id.'/participations/'.$c->id.'/offer', ['answer' => 'decline'])->assertRedirect();
        $this->assertSame('declined', $c->refresh()->status);
    }

    /** Found by the replay of two years: an automation with nothing to do worked out its plan again every hour. */
    public function test_a_daily_automation_with_nothing_to_do_is_looked_at_once_per_day(): void
    {
        Automation::query()->update(['active' => false]);
        $reminders = Automation::query()->where('key', 'payment_reminders')->firstOrFail();
        $reminders->update(['active' => true]);
        $queries = function (): int {
            $count = 0;
            DB::listen(function () use (&$count): void {
                $count++;
            });
            app(Engine::class)->tick();
            DB::getEventDispatcher()?->forget(QueryExecuted::class);

            return $count;
        };
        $first = $queries();
        $second = $queries();
        $this->assertLessThan($first, $second, 'the second look of the day does not work out the plan again');

        $this->travel(1)->days();
        $this->assertSame($first, $queries(), 'the next day it is looked at again');
        $reminders->update(['description' => 'Changed']);
        $this->travel(1)->seconds();
        $this->assertGreaterThan($second, $queries(), 'and at once after the automation was changed');
    }

    public function test_dry_run_changes_nothing_and_manual_run_by_approver_executes(): void
    {
        $this->family('Alpha');
        $this->family('Beta');
        $automation = $this->confirming();
        $engine = app(Engine::class);

        $this->assertSame([], $engine->preview($automation), 'needs an event');
        $plan = $engine->preview($automation, $this->event);
        $this->assertCount(2, $plan);
        $this->assertSame(0, $this->confirmed());

        $pending = $engine->trigger($automation, 'scheduled', $this->event);
        $this->assertSame('pending_approval', $pending?->status, 'confirm mode never runs without a decision');
        $this->assertSame(0, $this->confirmed());
        $this->assertNull($engine->trigger($automation, 'scheduled', $this->event), 'no second request while one is open');

        $run = $engine->trigger($automation, 'manual', $this->event, null, $this->board);
        $this->assertSame('done', $run?->status, 'an approver pressing the button decides directly');
        $this->assertSame('expired', $pending->refresh()->status, 'the open request was replaced');
        $this->assertSame(2, $this->confirmed());
    }

    public function test_approve_with_changes_and_deny(): void
    {
        $this->family('Alpha');
        $this->family('Beta');
        $automation = $this->confirming();
        $engine = app(Engine::class);

        $run = $engine->trigger($automation, 'scheduled', $this->event, 'x');
        $this->assertNotNull($run);
        $first = $run->plan[0]['key'];
        $engine->decide($run, $this->board, true, [$first]);
        $this->assertSame(1, $this->confirmed());
        $this->assertSame([$first], $run->refresh()->excluded);

        $again = $engine->trigger($automation, 'scheduled', $this->event, 'y');
        $this->assertNotNull($again);
        $engine->decide($again, $this->board, false, [], 'not now');
        $this->assertSame(['denied', 'not now'], [$again->refresh()->status, $again->refresh()->comment]);
        $this->assertSame(1, $this->confirmed());

        $outsider = self::loginAddress(Person::factory()->create()->id, 'x@example.org');
        $third = $engine->trigger($automation, 'scheduled', $this->event, 'z');
        $this->assertNotNull($third);
        $this->expectException(\RuntimeException::class);
        $engine->decide($third, $outsider, true);
    }

    public function test_approval_links_only_for_the_approver_and_not_in_the_test_mode(): void
    {
        $this->family('Alpha');
        $run = app(Engine::class)->trigger($this->confirming(), 'scheduled', $this->event, 'x');
        $this->assertNotNull($run);
        $mail = OutgoingMail::query()->where('to_address', 'board@example.org')->latest('id')->firstOrFail();
        $safe = fn (): bool => ! preg_match('#/approvals/[A-Za-z0-9]{48}#', MailLinks::resolve($mail)['html']) && str_contains(MailLinks::resolve($mail)['html'], '/admin/automation-runs/');
        $other = Person::factory()->create();
        $person = $mail->person_id;
        $mail->forceFill(['person_id' => $other->id]);
        $this->assertTrue($safe(), 'somebody else');
        $mail->forceFill(['person_id' => $person, 'to_address' => 'else@example.org']);
        $this->assertTrue($safe(), 'another address');
        $mail->forceFill(['to_address' => 'board@example.org']);
        Settings::set('mail_test_address', 'test@example.org');
        $this->assertTrue($safe(), 'test mode');
        Settings::set('mail_test_address', '');
        app(Engine::class)->decide($run, $this->board, false);
        $this->assertTrue($safe(), 'already decided');
    }

    public function test_mail_link_is_invalid_once_someone_decided_elsewhere(): void
    {
        $this->family('Alpha');
        $run = app(Engine::class)->trigger($this->confirming(), 'scheduled', $this->event, 'x');
        $this->assertNotNull($run);
        $mail = OutgoingMail::query()->where('to_address', 'board@example.org')->latest('id')->firstOrFail();
        $this->assertSame(1, preg_match('#/approvals/([A-Za-z0-9]{48})#', MailLinks::resolve($mail)['html'], $m));
        $token = $m[1] ?? '';

        app(Engine::class)->decide($run, $this->board, false, [], 'decided in the inbox');
        $this->get('/approvals/'.$token)->assertOk()->assertSee('Link no longer valid')->assertDontSee('Yes, run it');
        $this->post('/approvals/'.$token, ['decision' => 'approve'])->assertRedirect('/approvals/'.$token);
        $this->assertSame('denied', $run->refresh()->status);
    }

    public function test_pending_requests_expire_and_are_reminded(): void
    {
        $this->family('Alpha');
        $automation = $this->confirming();
        $run = app(Engine::class)->trigger($automation, 'scheduled', $this->event, 'x');
        $this->assertNotNull($run);
        $mails = OutgoingMail::query()->count();

        $this->travel(4)->days();
        app(Approvals::class)->housekeeping();
        $this->assertNotNull($run->refresh()->reminded_at);
        $this->assertGreaterThan($mails, OutgoingMail::query()->count());

        $this->travel(4)->days();
        app(Approvals::class)->housekeeping();
        $this->assertSame('expired', $run->refresh()->status);
        $this->assertSame(0, $this->confirmed());
    }

    public function test_scheduled_reminders_respect_interval_and_maximum(): void
    {
        $this->family('Alpha');
        $automation = $this->automation('form_reminders');
        $automation->update(['mode' => 'automatic', 'config' => ['form' => 'safety_sheet', 'interval_days' => 7, 'max' => 2, 'window_days' => 120]]);
        $this->assertNotNull(Form::query()->where('key', 'safety_sheet')->first());
        $engine = app(Engine::class);
        $count = fn () => OutgoingMail::query()->where('subject', 'like', '%safety sheet%')->count();

        $this->travelTo(now()->setTime(19, 0));
        $engine->tick();
        $this->assertSame(1, $count());
        $engine->tick();
        $this->assertSame(1, $count(), 'once per day');
        $this->travel(1)->days();
        $engine->tick();
        $this->assertSame(1, $count(), 'interval of 7 days');
        $this->travel(7)->days();
        $engine->tick();
        $this->assertSame(2, $count());
        $this->travel(8)->days();
        $engine->tick();
        $this->assertSame(2, $count(), 'maximum reached');
    }

    public function test_each_legal_guardian_gets_one_mail_about_its_own_children(): void
    {
        // Kim's legal guardian is Alex; Sam and Lou have Robin – two families, even if Kim and Sam are half siblings.
        $alex = $this->guardian('Alex');
        $robin = $this->guardian('Robin');
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Alex', 'birth_date' => now()->subYears(10)->toDateString()]);
        $sam = Person::factory()->create(['first_name' => 'Sam', 'last_name' => 'Robin', 'birth_date' => now()->subYears(9)->toDateString()]);
        $lou = Person::factory()->create(['first_name' => 'Lou', 'last_name' => 'Robin', 'birth_date' => now()->subYears(9)->subMonth()->toDateString()]);
        app(Guardianships::class)->add($kim, $alex, 'test');
        app(Guardianships::class)->add($sam, $robin, 'test');
        app(Guardianships::class)->add($lou, $robin, 'test');
        $this->event->roles()->where('role_key', 'child')->update(['capacity' => 3]);
        $participations = collect([app(Registrations::class)->register($this->event, $kim, 'child', $alex), app(Registrations::class)->register($this->event, $sam, 'child', $robin),
            app(Registrations::class)->register($this->event, $lou, 'child', $robin)]);

        $families = Families::group($participations)->values();
        $this->assertCount(2, $families, 'two families');
        $this->assertSame([[$alex->id], [$robin->id]], $families->map(fn (array $f) => array_map(fn (Person $p) => $p->id, $f['recipients']))->all());
        $ofRobin = $families->get(1);
        $this->assertNotNull($ofRobin);
        $this->assertSame([$sam->id, $lou->id], array_map(fn (Person $p) => $p->id, Families::childrenFor($ofRobin, $robin)));

        $automation = $this->automation('form_reminders');
        $this->assertCount(2, app(Engine::class)->preview($automation, $this->event));
        $run = app(Engine::class)->trigger($automation, 'manual', $this->event, null, $this->board);
        $this->assertSame('done', $run?->status);
        $mails = OutgoingMail::query()->where('subject', 'like', '%safety sheet%')->get()->keyBy('to_address');
        $this->assertCount(2, $mails, 'one mail per legal guardian');
        [$toAlex, $toRobin] = [$mails->get('alex@example.org'), $mails->get('robin@example.org')];
        $this->assertNotNull($toAlex);
        $this->assertNotNull($toRobin);
        $this->assertStringContainsString('the form “Safety sheet” for Kim by', strip_tags((string) $toAlex->html));
        $this->assertStringNotContainsString('Sam', (string) $toAlex->html, 'not about a child of another legal guardian');
        $this->assertStringContainsString('the form “Safety sheet” for Sam and Lou by', strip_tags((string) $toRobin->html));
    }

    public function test_before_event_trigger_runs_once_per_event(): void
    {
        $this->family('Alpha');
        Automation::query()->create(['name' => 'Information', 'action' => 'custom', 'trigger' => 'before_event', 'trigger_config' => ['days' => 14], 'mode' => 'automatic', 'active' => true,
            'config' => ['target' => ['source' => 'event', 'statuses' => ['registered']], 'steps' => [['type' => 'send_mail', 'template' => 'event_information', 'to' => 'guardians']]]]);
        $engine = app(Engine::class);

        $engine->tick();
        $this->assertSame(0, AutomationRun::query()->count(), 'too early');
        $this->travelTo($this->event->starts_at->copy()->subDays(10));
        $engine->tick();
        $engine->tick();
        $this->assertSame(1, AutomationRun::query()->count());
        $this->assertSame(1, OutgoingMail::query()->where('subject', 'like', 'Information about%')->count());
    }

    /** The head of an automation is its name, whether it is active and whether it runs by itself or asks first – nothing about who decides or how many. */
    public function test_the_head_of_an_automation_is_name_active_and_mode(): void
    {
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs($this->board)->withSession(['two_factor_passed' => true]);
        $page = Livewire::test(EditAutomation::class, ['record' => $this->automation('waitlist_offers')->id])
            ->assertFormFieldExists('name')->assertFormFieldExists('active')
            ->assertFormFieldExists('mode', fn (Select $field) => array_keys($field->getOptions()) === ['automatic', 'confirm']);
        foreach (['max_items', 'approvals_needed', 'approver_roles'] as $gone) {
            $page->assertFormFieldDoesNotExist($gone);
        }
        $this->assertSame(['Runs by itself', 'Asks first'], array_values((array) __('automations.modes')));
    }

    public function test_admin_pages(): void
    {
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->family('Alpha');
        $run = app(Engine::class)->trigger($this->confirming(), 'scheduled', $this->event, 'x');
        $this->assertNotNull($run);
        $automation = Automation::query()->firstOrFail();
        foreach (['/admin/automations', '/admin/automations/'.$automation->id.'/edit', '/admin/automation-runs', '/admin/automation-runs/'.$run->id] as $page) {
            $this->actingAs($this->board)->withSession(['two_factor_passed' => true])->get($page)->assertOk();
        }
    }

    /**
     * A cancelled event (0.36) offers no place: a registration cancelled afterwards frees a place, but neither the automation
     * nor an offer made before the cancellation gives somebody a place in it; "takes place after all" goes on as before.
     */
    public function test_a_cancelled_event_offers_no_free_place(): void
    {
        $this->automation('waitlist_offers')->update(['mode' => 'automatic']);
        $a = $this->family('Alpha');
        $b = $this->family('Beta');
        $c = $this->family('Gamma');
        $this->assertSame('waitlist', $c->status);
        $this->event->update(['status' => 'cancelled']);

        app(Registrations::class)->cancel($a->load('event'));
        $this->assertSame('waitlist', $c->refresh()->status, 'no offer for a place of a cancelled event');
        $this->assertSame(0, AutomationRun::query()->count());

        // An offer from before the cancellation cannot be accepted while it is cancelled.
        $c->update(['status' => 'offered', 'offer_expires_at' => now()->addDays(7)]);
        try {
            app(Registrations::class)->answerOffer($c->refresh(), true);
            $this->fail('accepted an offer of a cancelled event');
        } catch (RegistrationException) {
            $this->assertSame('offered', $c->refresh()->status);
        }

        $this->event->update(['status' => 'open']);
        app(Registrations::class)->answerOffer($c->refresh(), true);
        $this->assertSame('registered', $c->refresh()->status);
        $this->assertSame('registered', $b->refresh()->status);
    }
}

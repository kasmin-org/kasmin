<?php

namespace Tests\Feature\People;

use App\Filament\Resources\AuditEvents\AuditEventResource;
use App\Filament\Resources\Groups\Pages\EditGroup;
use App\Filament\Resources\Groups\RelationManagers\PeopleRelationManager;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\People\Pages\PersonTimeline;
use App\Filament\Resources\People\Pages\ViewPerson;
use App\Mail\LoginLinkMail;
use App\Models\AuditEvent;
use App\Models\Consent;
use App\Models\Event;
use App\Models\Form;
use App\Models\Group;
use App\Models\Invoice;
use App\Models\MailTemplate;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Audit\AuditCategories;
use App\Support\Auth\Permissions;
use App\Support\Backup\Backups;
use App\Support\Events\Registrations;
use App\Support\Finance\Invoices;
use App\Support\Forms\Forms;
use App\Support\Install\Defaults;
use App\Support\Mail\Composer;
use App\Support\Mail\Optouts;
use App\Support\Mail\Routing;
use App\Support\People\GroupMembers;
use App\Support\Settings;
use App\Support\System\SystemStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\AnswersChoices;
use Tests\TestCase;

class TimelineAndBackupTest extends TestCase
{
    use AnswersChoices;
    use RefreshDatabase;

    private Person $child;

    private Person $guardian;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->guardian = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash']);
        $this->guardian->contactPoints()->create(['type' => 'email', 'value' => 'alex@example.org']);
        $this->child = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => now()->subYears(10)->toDateString()]);
        $this->child->guardians()->attach($this->guardian->id);
    }

    private function user(string $role): Person
    {
        auth()->forgetUser();
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return self::loginAddress($person->id, $role.'@example.org');
    }

    private function history(): void
    {
        $event = Event::query()->create(['title' => 'Timeline camp', 'starts_at' => now()->addMonths(3), 'ends_at' => now()->addMonths(3)->addWeek(), 'status' => 'open']);
        $event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 5]);
        app(Registrations::class)->register($event, $this->child, 'child', $this->guardian);
        GroupMembers::join(Group::query()->create(['name' => 'Choir', 'kind' => 'manual']), $this->child->id, 'manual');
        app(Forms::class)->save(Form::query()->where('key', 'safety_sheet')->with('fields')->firstOrFail(), $this->child, ['allergies' => self::yes('Secretnuts'), 'swimmer' => 'Yes'], $this->guardian);
        $invoice = app(Invoices::class)->issue(app(Invoices::class)->single($this->guardian, [['description' => 'Cap', 'amount_cents' => 1234]]));
        $invoice->lines()->update(['person_id' => $this->child->id]);
        app(Composer::class)->queue('newsletter', $this->child->contactPoints()->create(['type' => 'email', 'value' => 'kim@example.org'])->person ?? $this->child);
    }

    /**
     * The permission "Audit log" of a role for the own events counts for the registrations of those events only – not for
     * the events another role lets the person see without the audit log.
     */
    public function test_the_audit_log_of_a_leader_counts_for_its_own_events_only(): void
    {
        $this->history();
        $other = Event::query()->create(['title' => 'Other camp', 'starts_at' => now()->addMonths(4), 'ends_at' => now()->addMonths(4)->addWeek(), 'status' => 'open']);
        // The health officer sees every event, without the audit log; as camp leader of another camp it reads its audit log.
        $officer = $this->user('health_officer');
        $officer->roleAssignments()->create(['role_id' => Role::query()->where('key', 'leader')->value('id'), 'event_id' => $other->id]);
        Livewire::actingAs($officer)->test(PersonTimeline::class, ['record' => $this->child->id])->assertSee('Known allergies')->assertDontSee('Timeline camp');
        // Camp leader of the camp of the registration as well: now it sees it.
        auth()->forgetUser();
        $officer->roleAssignments()->create(['role_id' => Role::query()->where('key', 'leader')->value('id'), 'event_id' => Event::query()->where('title', 'Timeline camp')->value('id')]);
        Permissions::forget();
        Livewire::actingAs($officer->refresh())->test(PersonTimeline::class, ['record' => $this->child->id])->assertSee('Timeline camp');
    }

    public function test_timeline_shows_what_the_role_may_see(): void
    {
        $this->history();
        $page = fn (string $role) => Livewire::actingAs($this->user($role))->test(PersonTimeline::class, ['record' => $this->child->id]);
        $page('administrator')->assertSee('Timeline camp')->assertSee('Choir')->assertSee('12,34')->assertSee('Known allergies')->assertSee((string) OutgoingMail::query()->where('person_id', $this->child->id)->value('subject'))->assertDontSee('Secretnuts')
            ->set('type', 'group')->assertSee('Choir')->assertDontSee('Timeline camp');
        $page('treasurer')->assertSee('12,34')->assertDontSee('Timeline camp')->assertDontSee('Known allergies')->assertSee('My child can swim');
        $leader = $this->user('leader');
        $leader->roleAssignments()->toBase()->update(['event_id' => Event::query()->where('title', 'Timeline camp')->value('id')]);
        // The changes of registrations and logins come from the audit log: only who may read its categories sees them. The
        // camp leader has "Events and registrations" for its own events, but never the audit log page itself.
        AuditEvent::query()->create(['occurred_at' => now(), 'actor_type' => 'person', 'actor_id' => $this->child->id, 'action' => 'login.succeeded', 'category' => 'security']);
        Livewire::actingAs($leader)->test(PersonTimeline::class, ['record' => $this->child->id])->assertSee('Timeline camp')->assertDontSee('login.succeeded')->assertDontSee('12,34')->assertDontSee('Known allergies')->assertDontSee('Choir');
        $this->assertFalse(AuditCategories::visible(AuditEvent::query(), $leader)->exists(), 'no audit log of all events');
        $this->actingAs($leader);
        $this->assertFalse(AuditEventResource::canViewAny());
        $other = $this->user('leader');
        $other->roleAssignments()->toBase()->update(['event_id' => Event::query()->create(['title' => 'Other camp', 'starts_at' => now()->addMonths(4), 'ends_at' => now()->addMonths(4)->addWeek(), 'status' => 'open'])->id]);
        Livewire::actingAs($other)->test(PersonTimeline::class, ['record' => $this->child->id])->assertNotFound();
        // A camp leader whose permissions were changed without the audit log sees no registration changes.
        Role::query()->where('key', 'leader')->update(['permissions' => json_encode(['people' => 'view', 'events' => 'edit'])]);
        Livewire::actingAs($leader->refresh())->test(PersonTimeline::class, ['record' => $this->child->id])->assertDontSee('Timeline camp');
        Role::query()->where('key', 'leader')->update(['permissions' => null]);
        $events = Role::query()->create(['key' => 'event_log', 'name' => 'Event log', 'is_admin' => true, 'permissions' => ['people' => 'view', 'events' => 'view', 'audit' => 'view'], 'audit_categories' => ['events']]);
        $reader = $this->user('leader');
        $reader->roleAssignments()->create(['role_id' => $events->id]);
        Livewire::actingAs($reader)->test(PersonTimeline::class, ['record' => $this->child->id])->assertSee('Timeline camp')->assertDontSee('login.succeeded');
        $page('administrator')->assertSee('login.succeeded');
        $page('health_officer')->assertSee('Known allergies')->assertDontSee('12,34');
        $page('auditor')->assertNotFound();
    }

    /** Pages name where a membership or a consent came from and what it is about in words, never by the key that is stored. */
    public function test_sources_and_consents_are_shown_in_words(): void
    {
        $choir = Group::query()->create(['name' => 'Choir', 'kind' => 'manual']);
        GroupMembers::join($choir, $this->child->id, 'bulk', trigger: false);
        Optouts::set($this->child, 'optout_all', false, 'mail_link');
        // A kind Kasmin no longer knows (e.g. from an older copy) is shown as stored, not hidden.
        Consent::query()->create(['person_id' => $this->child->id, 'kind' => 'optout_group', 'granted' => false, 'source' => 'portal']);
        $this->child->refresh();

        $admin = $this->user('administrator');
        Livewire::actingAs($admin)->test(PersonTimeline::class, ['record' => $this->child->id])->assertSee('Joined Choir (by hand, several at once)')->assertDontSee('(bulk)');
        Livewire::actingAs($admin)->test(PeopleRelationManager::class, ['ownerRecord' => $choir, 'pageClass' => EditGroup::class])->assertSee('by hand, several at once')->assertDontSee('bulk');
        // The person page lists the consents in words, not by their keys.
        $consent = Consent::query()->where('person_id', $this->child->id)->where('kind', 'optout_all')->latest('id')->firstOrFail();
        $this->assertSame(['Messages by e-mail', 'link in a mail'], [$consent->label(), Consent::sourceLabel('mail_link')]);
        $this->assertSame(['a_kind_of_later', null], [Consent::kindLabel('a_kind_of_later'), Consent::sourceLabel(null)], 'what has no words yet stays as stored');

        auth()->forgetUser();
        $this->actingAs(self::loginAddress($this->guardian->id, 'alex@example.org'))->get(route('portal.child', $this->child->public_id))->assertOk()
            ->assertSee('Messages by e-mail: No')->assertSee('optout_group: No')->assertDontSee('optout_all');
    }

    public function test_login_link_goes_only_to_the_known_address(): void
    {
        Mail::fake();
        $user = self::loginAddress($this->guardian->id, 'alex@example.org');
        Livewire::actingAs($this->user('board'))->test(ViewPerson::class, ['record' => $this->guardian->id])->callAction('login_link')->assertHasNoActionErrors();
        Mail::assertSent(LoginLinkMail::class, fn (LoginLinkMail $mail) => $mail->hasTo((string) $user->loginEmail()));
        Livewire::actingAs($this->user('treasurer'))->test(ViewPerson::class, ['record' => $this->guardian->id])->assertActionHidden('login_link');
        Livewire::actingAs($this->user('administrator'))->test(ViewPerson::class, ['record' => $this->child->id])->assertActionHidden('login_link');
    }

    public function test_single_invoice_is_a_draft(): void
    {
        Livewire::actingAs($this->user('treasurer'))->test(ListInvoices::class)->callAction('single', data: ['payer_id' => $this->guardian->id, 'lines' => [['description' => 'Cap', 'amount' => '12.50'], ['description' => 'Scarf', 'amount' => '7.50']]])->assertHasNoActionErrors();
        $invoice = Invoice::query()->sole();
        $this->assertSame(['draft', 2000, 'Alex Ash', 2], [$invoice->status, $invoice->total_cents, $invoice->payer_name, $invoice->lines()->count()]);
        Livewire::actingAs($this->user('auditor'))->test(ListInvoices::class)->assertActionHidden('single');
    }

    public function test_mails_are_routed_as_the_template_says(): void
    {
        $names = fn (?Participation $p = null) => array_map(fn (Person $r) => $r->first_name, Routing::recipients('registration_confirmation', $this->child, $p));
        $template = MailTemplate::query()->where('key', 'registration_confirmation')->firstOrFail();
        $this->assertSame(['Alex'], $names());
        $template->update(['audience' => 'both']);
        $this->assertSame(['Alex'], $names(), 'the child has no address');
        $this->child->contactPoints()->create(['type' => 'email', 'value' => 'kim@example.org']);
        $this->assertSame(['Alex', 'Kim'], $names());
        $template->update(['audience' => 'person']);
        $this->assertSame(['Kim'], $names());
        $template->update(['audience' => 'both']);
        $own = new Participation(['person_id' => $this->child->id, 'registered_by_id' => $this->child->id]);
        $this->assertSame(['Kim', 'Alex'], $names($own), 'what a minor registered itself reaches its legal guardian as well');
        $this->child->forceFill(['birth_date' => now()->subYears(20)->toDateString()])->save();
        $this->assertSame(['Kim'], $names($own->setRelation('person', $this->child->fresh())), 'what an adult registered itself stays its own');
        $event = Event::query()->create(['title' => 'E', 'starts_at' => now()->addMonths(3), 'ends_at' => now()->addMonths(3)->addDay(), 'status' => 'open']);
        $event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 5]);
        app(Registrations::class)->register($event, $this->child, 'child', $this->guardian);
        $this->assertEqualsCanonicalizing(['alex@example.org', 'kim@example.org'], OutgoingMail::query()->where('kind', 'transactional')->pluck('to_address')->all());
    }

    public function test_daily_backups_are_kept_and_shown(): void
    {
        Storage::fake('local');
        $backups = app(Backups::class);
        $check = fn () => collect(app(SystemStatus::class)->checks())->where('key', 'backup')->value('status');
        $this->assertSame('warning', $check());
        Settings::set('backup_keep', '2');
        Storage::disk('local')->put('backups/kasmin-before-0.1-20260101-000000.sql.gz', 'x');
        foreach (['2027-01-01', '2027-01-02', '2027-01-03'] as $day) {
            $this->travelTo($day.' 02:30');
            $this->artisan('kasmin:backup')->assertSuccessful(); // @phpstan-ignore method.nonObject
        }
        $names = array_column($backups->all(), 'name');
        $this->assertCount(3, $names, 'two daily ones and the one before the upgrade');
        $this->assertContains('kasmin-before-0.1-20260101-000000.sql.gz', $names);
        $this->travelBack();
        $this->assertSame('ok', $check());
    }
}

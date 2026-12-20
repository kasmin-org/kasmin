<?php

namespace Tests\Feature\Events;

use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\Events\Pages\CreateEvent;
use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\Events\Pages\EventRegistrations;
use App\Filament\Resources\Events\Pages\ListEvents;
use App\Filament\Resources\Events\RelationManagers\ParticipationsRelationManager;
use App\Filament\Resources\Events\RelationManagers\WaitlistRelationManager;
use App\Filament\Resources\Events\Schemas\EventForm;
use App\Filament\Resources\People\Pages\EditPerson;
use App\Models\Event;
use App\Models\Person;
use App\Models\Role;
use App\Support\Events\Registrations;
use App\Support\Install\Defaults;
use App\Support\Lists\AttendanceList;
use App\Support\Lists\EventLists;
use App\Support\People\CoreFields;
use Filament\Actions\ActionGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Package N9b (GUI review 12/2026): the pages of an event – the registrations on a page of their own (G26), the dangerous
 * actions in "More actions" (G5), the form in tabs with the rare fields collapsed (G8), a draft in the browser (G13), and
 * the event lists without the columns of hidden fixed fields (243A).
 */
class EventPagesTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $admin = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($admin->id, 'alex@example.org'))->withSession(['two_factor_passed' => true]);
        $this->event = Event::query()->create(['title' => 'Camp 2027', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open']);
        $this->event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 20, 'min_age' => 8, 'max_age' => 13, 'price_cents' => 42000]);
    }

    public function test_the_registrations_have_a_page_of_their_own_one_click_from_the_list(): void
    {
        // G26: the page, the sub-navigation of the event, the row action of the list.
        $child = Person::factory()->create(['first_name' => 'Ann', 'last_name' => 'Ash', 'birth_date' => '2016-05-01', 'gender' => 'female']);
        app(Registrations::class)->register($this->event, $child, 'child');
        $this->get(EventResource::getUrl('registrations', ['record' => $this->event]))->assertOk()
            ->assertSee('Registrations: Camp 2027')
            ->assertSee(EventResource::getUrl('edit', ['record' => $this->event]))->assertSee(EventResource::getUrl('schedule', ['record' => $this->event]))
            ->assertSee(EventResource::getUrl('groups', ['record' => $this->event]));
        Livewire::test(ParticipationsRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EventRegistrations::class])->assertSee('Ann Ash');
        $registrations = Livewire::test(EventRegistrations::class, ['record' => $this->event->getRouteKey()])->instance();
        $this->assertInstanceOf(EventRegistrations::class, $registrations);
        $this->assertSame([ParticipationsRelationManager::class, WaitlistRelationManager::class], $registrations->getRelationManagers());
        $edit = Livewire::test(EditEvent::class, ['record' => $this->event->getRouteKey()])->instance();
        $this->assertInstanceOf(EditEvent::class, $edit);
        $this->assertSame([], $edit->getRelationManagers(), 'no table below the form');

        Livewire::test(ListEvents::class)->assertTableActionVisible('registrations', $this->event)
            ->assertTableActionHasUrl('registrations', EventResource::getUrl('registrations', ['record' => $this->event]), $this->event);
    }

    public function test_cancelling_and_deleting_are_in_more_actions(): void
    {
        // G5: no red buttons above the form – an event and a person.
        $page = Livewire::test(EditEvent::class, ['record' => $this->event->getRouteKey()])->assertSee('More actions')->assertActionExists('cancel_event')->assertActionExists('delete');
        $instance = $page->instance();
        $this->assertInstanceOf(EditEvent::class, $instance);
        $groups = array_values(array_filter($instance->getCachedHeaderActions(), fn ($a) => $a instanceof ActionGroup));
        $this->assertCount(1, $groups);
        $this->assertSame(['cancel_event', 'reinstate_event', 'delete'], array_keys($groups[0]->getFlatActions()));

        $person = Person::factory()->create();
        Livewire::test(EditPerson::class, ['record' => $person->id])->assertSee('More actions')->assertActionExists('delete');
    }

    public function test_the_form_is_in_tabs_with_the_rare_fields_collapsed_and_keeps_a_draft(): void
    {
        // G8: tabs, "More details" collapsed, a role collapsed with its summary.
        $this->get(EventResource::getUrl('edit', ['record' => $this->event]))->assertOk()->assertSeeHtml(['General', 'Roles and places', 'Prices and instalments', 'More details']);
        $this->assertSame('Child · 20 places · 8–13 years · 420,00 €', EventForm::roleSummary(['name' => 'Child', 'capacity' => '20', 'min_age' => 8, 'max_age' => 13, 'price_cents' => 42000]));
        $this->assertSame('Team', EventForm::roleSummary(['name' => 'Team', 'capacity' => null, 'price_cents' => 0]));
        $this->assertSame('Deposit · 80,00 € · due after 14 days', EventForm::installmentSummary(['label' => 'Deposit', 'kind' => 'fixed', 'amount_cents' => 8000, 'due_days' => '14']));
        $this->assertSame('Balance · rest · due on 01/05/2027', EventForm::installmentSummary(['label' => 'Balance', 'kind' => 'rest', 'due_date' => '2027-05-01']));
        Livewire::test(EditEvent::class, ['record' => $this->event->getRouteKey()])->assertSee('Child · 20 places · 8–13 years · 420,00 €');
        Livewire::test(EditEvent::class, ['record' => $this->event->getRouteKey()])->fillForm(['title' => 'Camp 2027 (new)', 'contact_name' => 'Kim'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame(['Camp 2027 (new)', 'Kim'], [$this->event->refresh()->title, $this->event->contact_name], 'fields in other tabs and in the collapsed section are saved');

        // G13: the page keeps a draft in the browser, the files left out.
        $this->get(EventResource::getUrl('create'))->assertOk()->assertSeeHtml('data-form-draft')->assertSeeHtml('kasmin-draft:'.str_replace('\\', '\\\\', CreateEvent::class));
    }

    public function test_the_event_lists_leave_out_the_columns_of_hidden_fixed_fields(): void
    {
        // 243A: as the list of people since N8 – the gender and the date of birth (with the age) of the participants list.
        $child = Person::factory()->create(['first_name' => 'Ann', 'last_name' => 'Ash', 'birth_date' => '2016-05-01', 'gender' => 'female']);
        app(Registrations::class)->register($this->event, $child, 'child');
        $headers = fn () => app(EventLists::class)->build($this->event, 'participants')->headers;
        $this->assertContains('Gender', $headers());
        CoreFields::update('gender', ['shown_in_admin' => false]);
        CoreFields::update('birth_date', ['shown_in_admin' => false]);
        $list = app(EventLists::class)->build($this->event, 'participants');
        $this->assertNotContains('Gender', $list->headers);
        $this->assertNotContains('Age', $list->headers);
        $this->assertCount(count($list->headers), $list->rows[0]);
        $this->assertNotContains('2016', array_map(fn (string $v) => substr($v, -4), $list->rows[0]));
        $this->assertArrayNotHasKey('gender', app(AttendanceList::class)->columns($this->event));
        $this->assertArrayNotHasKey('age', app(AttendanceList::class)->columns($this->event));
    }

    /** The contact of an event on its public page: whatever is entered is shown, a telephone number alone too. */
    public function test_the_public_page_shows_a_contact_telephone_number_by_itself(): void
    {
        auth()->logout();
        /** @param array<string, string> $details */
        $contact = function (array $details): string {
            $this->event->forceFill($details + ['public_page' => true, 'contact_name' => null, 'contact_email' => null, 'contact_phone' => null])->save();
            preg_match('/<p[^>]*data-contact[^>]*>(.*?)<\/p>/s', (string) $this->get('/events/'.$this->event->public_id)->assertOk()->getContent(), $found);

            return trim(html_entity_decode(strip_tags($found[1] ?? '')));
        };
        $this->assertSame('', $contact([]));
        $this->assertSame('Contact: +43 1 234', $contact(['contact_phone' => '+43 1 234']));
        $this->assertSame('Contact: kim@example.org · +43 1 234', $contact(['contact_email' => 'kim@example.org', 'contact_phone' => '+43 1 234']));
        $this->assertSame('Contact: Kim · kim@example.org · +43 1 234', $contact(['contact_name' => 'Kim', 'contact_email' => 'kim@example.org', 'contact_phone' => '+43 1 234']));
        $this->assertSame('Contact: Kim', $contact(['contact_name' => 'Kim']));
    }
}

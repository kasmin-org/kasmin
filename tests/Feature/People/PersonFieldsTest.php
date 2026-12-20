<?php

namespace Tests\Feature\People;

use App\Filament\Resources\People\Pages\EditPerson;
use App\Filament\Resources\People\Pages\ListPeople;
use App\Filament\Resources\People\Pages\ViewPerson;
use App\Filament\Resources\PersonFields\Pages\ManagePersonFields;
use App\Filament\Resources\PersonFields\PersonFieldResource;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\MembershipType;
use App\Models\NotificationEvent;
use App\Models\NotificationSubscription;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PersonFieldValue;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\Mail\Placeholders;
use App\Support\Mail\TemplateCatalogue;
use App\Support\Mail\TemplateRenderer;
use App\Support\People\Duplicates;
use App\Support\People\PersonFields;
use App\Support\Privacy\DataExport;
use App\Support\Privacy\Privacy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\AnswersChoices;
use Tests\TestCase;

/**
 * V8: own fields of people – managed by administration, on the person page, in the list (column, filter, export),
 * in mails, the data export, anonymising and merging, with reminders before a date expires and automatic numbers that
 * are never given twice.
 */
class PersonFieldsTest extends TestCase
{
    use AnswersChoices;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        PersonField::query()->delete(); // N10: the fields of the standard content (member number …); these tests make their own
        app()->setLocale('en');
    }

    private function actAs(string $role, string $mail): Person
    {
        $person = Person::factory()->create(['first_name' => ucfirst($role), 'last_name' => 'Holder']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);
        $user = self::loginAddress($person->id, $mail);
        $this->actingAs($user);

        return $user;
    }

    private function user(string $role, string $mail): Person
    {
        $person = Person::factory()->create(['first_name' => ucfirst($role), 'last_name' => 'Holder']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return self::loginAddress($person->id, $mail);
    }

    /** @param  array<string, mixed>  $attributes */
    private function field(string $name, string $type, array $attributes = []): PersonField
    {
        $field = new PersonField;
        $field->fill(['name' => $name, 'type' => $type] + $attributes)->save();

        return $field->refresh();
    }

    public function test_administration_creates_fields_on_their_page(): void
    {
        $this->actAs('administrator', 'a@example.org');
        $create = fn (array $data) => Livewire::test(ManagePersonFields::class)->callAction('create', data: $data + ['view_area' => 'people', 'edit_area' => 'people', 'active' => true]);
        $create(['name' => 'Spirit name', 'type' => 'text'])->assertHasNoActionErrors();
        $create(['name' => 'Uniform size', 'type' => 'choice', 'multiple' => true, 'choices' => [['label' => 'S'], ['label' => 'M'], ['label' => 'L']]])->assertHasNoActionErrors();
        $create(['name' => 'Member number', 'type' => 'auto_number', 'number_format' => 'M-{number:4}', 'next_number' => 7, 'auto_assign' => 'manual', 'edit_area' => 'settings'])->assertHasNoActionErrors();
        $create(['name' => 'spirit NAME', 'type' => 'text'])->assertHasActionErrors(['name']);
        $create(['name' => 'Locker', 'type' => 'auto_number', 'number_format' => 'L-{year}'])->assertHasActionErrors(['number_format']);
        $create(['name' => 'Rank', 'type' => 'choice', 'choices' => []])->assertHasActionErrors(['choices']);

        $this->assertSame(['Spirit name', 'Uniform size', 'Member number'], PersonField::query()->orderBy('id')->pluck('name')->all());
        $number = PersonField::query()->where('name', 'Member number')->sole();
        $this->assertSame(['M-{number:4}', 7, 'manual', 'settings', false, 0], [$number->number_format, $number->next_number, $number->auto_assign, $number->edit_area, $number->multiple, $number->choices->count()]);
        $this->assertSame('member_number', $number->key, 'an internal key from the name, never shown');
        $this->assertSame(['S', 'M', 'L'], PersonField::query()->where('name', 'Uniform size')->sole()->choices->pluck('label')->all());
        $this->assertTrue(AuditEvent::query()->where('action', 'PersonField.created')->exists());

        // The type stays while there are values (what happens to choices: ChoicesOfFieldsTest).
        $size = PersonField::query()->where('name', 'Uniform size')->sole();
        app(PersonFields::class)->setMany(Person::factory()->create(), [$size->id => ['M']]);
        Livewire::test(ManagePersonFields::class)->assertTableActionVisible('delete', $size)->mountTableAction('edit', $size)->assertFormFieldIsDisabled('type', 'mountedActionSchema0');

        // The page is for roles that edit the settings (board), not for the treasurer.
        $board = $this->user('board', 'b@example.org');
        $treasurer = $this->user('treasurer', 't@example.org');
        $this->actingAs($board)->withSession(['two_factor_passed' => true])->get('/admin/person-fields')->assertOk()->assertSee('Spirit name');
        $this->actingAs($treasurer);
        $this->assertFalse(PersonFieldResource::canViewAny());
        $this->assertFalse(PersonFieldResource::canCreate());
    }

    public function test_values_are_shown_and_edited_on_the_person_page(): void
    {
        $this->actAs('administrator', 'a@example.org');
        $spirit = $this->field('Spirit name', 'text', ['required' => true]);
        $size = $this->field('Shoe size', 'number');
        $aid = $this->field('First aid course until', 'date', ['reminder_days' => 30]);
        $rank = $this->field('Rank', 'choice', ['choices' => ['Private', 'Corporal']]);
        $duties = $this->field('Duties', 'choice', ['multiple' => true, 'choices' => ['Kitchen', 'Tents', 'First aid']]);
        $id = fn (PersonField $field, string $label): int => self::chosen($field, $label)['option'];
        $person = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash']);

        Livewire::test(EditPerson::class, ['record' => $person->getRouteKey()])
            ->set('data.person_fields.f'.$spirit->id, '')
            ->call('save')->assertHasFormErrors(['person_fields.f'.$spirit->id => 'required']);

        Livewire::test(EditPerson::class, ['record' => $person->getRouteKey()])
            ->set('data.person_fields.f'.$spirit->id, 'Swift Otter')
            ->set('data.person_fields.f'.$size->id, '42.5')
            ->set('data.person_fields.f'.$aid->id, now()->addDays(20)->toDateString())
            ->set('data.person_fields.f'.$rank->id, (string) $id($rank, 'Corporal')) // a select sends text
            ->set('data.person_fields.f'.$duties->id, [$id($duties, 'Tents'), $id($duties, 'Kitchen')])
            ->call('save')->assertHasNoFormErrors();

        $values = app(PersonFields::class)->values($person);
        $this->assertSame('Swift Otter', $values[$spirit->id]);
        $this->assertEquals(42.5, $values[$size->id]);
        $this->assertSame(now()->addDays(20)->toDateString(), $values[$aid->id]);
        $this->assertSame(self::chosen($rank, 'Corporal'), $values[$rank->id]);
        $this->assertSame('Kitchen; Tents', PersonFields::display($duties, $values[$duties->id]), 'in the order of the choices');
        $this->assertSame('Ash', $person->fresh()?->last_name);
        $audit = AuditEvent::query()->where('action', 'person.fields_changed')->sole();
        $this->assertEquals(['spirit_name', 'shoe_size', 'first_aid_course_until', 'rank', 'duties'], $audit->meta['fields'] ?? null);
        $this->assertStringNotContainsString('Swift Otter', (string) json_encode($audit->toArray()), 'the log names the fields, not the values');

        Livewire::test(EditPerson::class, ['record' => $person->getRouteKey()])->assertSet('data.person_fields.f'.$spirit->id, 'Swift Otter')
            ->assertSet('data.person_fields.f'.$duties->id, [$id($duties, 'Kitchen'), $id($duties, 'Tents')]);
        Livewire::test(ViewPerson::class, ['record' => $person->getRouteKey()])->assertOk()
            ->assertSee('More details')->assertSee('Swift Otter')->assertSee('42.5')->assertSee('Kitchen; Tents')->assertSee('expires in 20 days');

        // Emptying a field that is not required.
        Livewire::test(EditPerson::class, ['record' => $person->getRouteKey()])->set('data.person_fields.f'.$duties->id, [])->call('save')->assertHasNoFormErrors();
        $this->assertArrayNotHasKey($duties->id, app(PersonFields::class)->values($person));
        $this->assertSame(0, PersonFieldValue::query()->where('person_field_id', $duties->id)->count());
    }

    public function test_who_sees_and_edits_a_field(): void
    {
        $open = $this->field('Spirit name', 'text');
        $locked = $this->field('Insurance number', 'text', ['edit_area' => 'audit']);
        $hidden = $this->field('Swimmer badge', 'text', ['view_area' => 'health', 'edit_area' => 'health']);
        $person = Person::factory()->create();
        app(PersonFields::class)->setMany($person, [$open->id => 'Owl', $locked->id => 'INS-1', $hidden->id => 'Gold-7QX']);

        $admin = $this->user('administrator', 'a@example.org');
        $this->actAs('board', 'b@example.org'); // people, settings, finance – no audit log, no safety
        Livewire::test(ViewPerson::class, ['record' => $person->getRouteKey()])->assertSee('Owl')->assertSee('INS-1')->assertDontSee('Gold-7QX')->assertDontSee('Swimmer badge');
        Livewire::test(EditPerson::class, ['record' => $person->getRouteKey()])
            ->assertFormFieldIsDisabled('person_fields.f'.$locked->id)->assertFormFieldDoesNotExist('person_fields.f'.$hidden->id)
            ->set('data.person_fields.f'.$open->id, 'Eagle')
            ->set('data.person_fields.f'.$locked->id, 'tampered')
            ->call('save')->assertHasNoFormErrors();
        $values = app(PersonFields::class)->values($person);
        $this->assertSame(['Eagle', 'INS-1', 'Gold-7QX'], [$values[$open->id], $values[$locked->id], $values[$hidden->id]], 'a locked field is not changed, a hidden one not touched');
        Livewire::test(ListPeople::class)->assertTableColumnExists('person_field_'.$open->id)->assertTableColumnDoesNotExist('person_field_'.$hidden->id);

        $this->actingAs($admin);
        Livewire::test(ViewPerson::class, ['record' => $person->getRouteKey()])->assertSee('Gold-7QX');
        Livewire::test(EditPerson::class, ['record' => $person->getRouteKey()])->assertFormFieldIsEnabled('person_fields.f'.$locked->id);

        // Roles for the own events see the fields of "people" for the people of their events only (the page decides).
        $this->assertFalse(PersonFields::mayView(null, $open));
    }

    public function test_unique_values_and_automatic_numbers_are_never_given_twice(): void
    {
        $this->actAs('administrator', 'a@example.org');
        $number = $this->field('Member number', 'auto_number', ['number_format' => 'M-{number:4}', 'auto_assign' => 'new']);
        $passport = $this->field('Passport', 'text', ['is_unique' => true]);
        $fields = app(PersonFields::class);

        $ann = Person::factory()->create();
        $ben = Person::factory()->create();
        $this->assertSame('M-0001', $fields->values($ann)[$number->id] ?? null, 'a new person gets the next number');
        $this->assertSame('M-0002', $fields->values($ben)[$number->id] ?? null);
        $this->assertNull($fields->assignNumber($ann, $number), 'who has a number keeps it');

        // A number typed in by hand is skipped later; the same number twice is refused.
        $cem = Person::factory()->create();
        $this->assertSame('M-0003', $fields->values($cem)[$number->id] ?? null);
        $fields->setMany($cem, [$number->id => 'M-0004']);
        $this->assertSame('M-0005', $fields->values(Person::factory()->create())[$number->id] ?? null, 'M-0004 is taken and skipped');
        try {
            $fields->setMany($ben, [$number->id => 'm-0001']);
            $this->fail('a number twice must be refused');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('another person already has this value', (string) json_encode($e->errors()));
        }
        Livewire::test(EditPerson::class, ['record' => $ben->getRouteKey()])->set('data.person_fields.f'.$number->id, 'M-0001')->call('save')->assertHasFormErrors(['person_fields.f'.$number->id]);
        $this->assertSame('M-0002', $fields->values($ben)[$number->id] ?? null);

        $fields->setMany($ann, [$passport->id => 'P123']);
        try {
            $fields->setMany($ben, [$passport->id => 'p123']);
            $this->fail('a unique value twice must be refused');
        } catch (ValidationException) {
            $this->assertArrayNotHasKey($passport->id, $fields->values($ben));
        }

        // The database refuses it too, whatever the code does – also for two requests at the same moment.
        $this->expectException(QueryException::class);
        PersonFieldValue::query()->create(['person_id' => $ben->id, 'person_field_id' => $number->id, 'text_value' => 'M-0001', 'unique_value' => 'm-0001']);
    }

    public function test_numbers_with_the_first_membership_or_by_hand(): void
    {
        $this->actAs('administrator', 'a@example.org');
        $members = $this->field('Member number', 'auto_number', ['number_format' => '{year}-{number:3}', 'auto_assign' => 'year_membership', 'next_number' => 40]);
        $manual = $this->field('Locker', 'auto_number', ['auto_assign' => 'manual']);
        $fields = app(PersonFields::class);
        $type = MembershipType::query()->firstOrFail();

        $ann = Person::factory()->create();
        $this->assertSame([], $fields->values($ann));
        $ann->memberships()->create(['membership_type_id' => $type->id, 'starts_on' => now()->toDateString()]);
        $this->assertSame(now()->format('Y').'-040', $fields->values($ann)[$members->id] ?? null);
        $this->assertSame(41, $members->refresh()->next_number);
        $this->assertTrue(AuditEvent::query()->where('action', 'person.number_assigned')->exists());

        // By hand: the button on the person page, the bulk action of the list, or everybody without one.
        Livewire::test(ViewPerson::class, ['record' => $ann->getRouteKey()])->callInfolistAction('person_field_'.$manual->id, 'assign_'.$manual->id);
        $this->assertSame('1', $fields->values($ann)[$manual->id] ?? null);
        $ben = Person::factory()->create();
        $cem = Person::factory()->create();
        Livewire::test(ListPeople::class)->callTableBulkAction('assign_numbers_'.$manual->id, [$ben, $cem]);
        $this->assertSame(['2', '3'], [$fields->values($ben)[$manual->id] ?? null, $fields->values($cem)[$manual->id] ?? null]);
        $this->assertSame(1, $fields->assignMissing($manual), 'only the administrator of the test is left');
        $this->assertSame(0, $fields->assignMissing($manual));
        $this->assertSame(0, $fields->assignMissing($members), 'with the mode "members" only members get one');

        $anonymous = Person::factory()->create(['anonymised_at' => now()]);
        $this->assertNull($fields->assignNumber($anonymous, $manual));
    }

    public function test_the_list_shows_filters_and_exports_the_fields(): void
    {
        $this->actAs('administrator', 'a@example.org');
        $spirit = $this->field('Spirit name', 'text');
        $aid = $this->field('First aid course until', 'date');
        $duties = $this->field('Duties', 'choice', ['multiple' => true, 'choices' => ['Kitchen', 'Tents']]);
        $size = $this->field('Shoe size', 'number');
        $ann = Person::factory()->create(['last_name' => 'Ash']);
        $ben = Person::factory()->create(['last_name' => 'Birch']);
        $fields = app(PersonFields::class);
        $fields->setMany($ann, [$spirit->id => 'Owl', $aid->id => '2027-03-01', $duties->id => ['Kitchen'], $size->id => 38]);
        $fields->setMany($ben, [$spirit->id => 'Bear', $aid->id => '2028-06-30', $duties->id => ['Tents'], $size->id => 45]);
        $rule = fn (string $operator, array $settings, string $type) => ['type' => $type, 'data' => ['operator' => $operator, 'settings' => $settings]];

        Livewire::test(ListPeople::class)->set('tableFilters.queryBuilder.rules', ['r' => $rule('equals', ['text' => 'owl'], 'person_field_'.$spirit->id)])
            ->assertCanSeeTableRecords([$ann])->assertCanNotSeeTableRecords([$ben]);
        Livewire::test(ListPeople::class)->set('tableFilters.queryBuilder.rules', ['r' => $rule('isBefore', ['date' => '2027-12-31'], 'person_field_'.$aid->id)])
            ->assertCanSeeTableRecords([$ann])->assertCanNotSeeTableRecords([$ben]);
        Livewire::test(ListPeople::class)->set('tableFilters.queryBuilder.rules', ['r' => $rule('is', ['values' => [self::chosen($duties, 'Tents')['option']]], 'person_field_'.$duties->id)])
            ->assertCanSeeTableRecords([$ben])->assertCanNotSeeTableRecords([$ann]);
        Livewire::test(ListPeople::class)->set('tableFilters.queryBuilder.rules', ['r' => $rule('isMin', ['number' => 40], 'person_field_'.$size->id)])
            ->assertCanSeeTableRecords([$ben])->assertCanNotSeeTableRecords([$ann]);

        // The last filter stays for the session (G16): removed first.
        Livewire::test(ListPeople::class)->removeTableFilters()->toggleAllTableColumns()->sortTable('person_field_'.$spirit->id)->assertCanSeeTableRecords([$ben, $ann], inOrder: true)
            ->sortTable('person_field_'.$spirit->id, 'desc')->assertCanSeeTableRecords([$ann, $ben], inOrder: true);
        $component = Livewire::test(ListPeople::class)->toggleAllTableColumns()->callAction('export_csv');
        $csv = base64_decode((string) ($component->effects['download']['content'] ?? ''));
        $this->assertStringContainsString('Spirit name', $csv);
        $this->assertStringContainsString('Owl', $csv);
        $this->assertStringContainsString('Kitchen', $csv);
        $this->assertStringContainsString('1 March 2027', $csv);
    }

    public function test_mails_use_the_fields_as_placeholders(): void
    {
        $spirit = $this->field('Spirit name', 'text');
        $aid = $this->field('First aid course until', 'date');
        $guardian = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash', 'birth_date' => '1980-01-01']);
        $child = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => now()->subYears(10)->toDateString()]);
        app(PersonFields::class)->setMany($guardian, [$spirit->id => 'Owl', $aid->id => '2027-03-01']);
        app(PersonFields::class)->setMany($child, [$spirit->id => 'Little Owl']);

        $context = app(Placeholders::class)->for($guardian, 'en', ['children' => [$child]]);
        $this->assertSame(['spirit_name' => 'Owl', 'first_aid_course_until' => '1 March 2027'], $context['recipient']['fields']);
        $mail = app(TemplateRenderer::class)->renderStrings('Hello {{ recipient.fields.spirit_name }}', '<p>{{ children[0].fields.spirit_name|default(\'\') }} {{ recipient.fields.gone|default(\'–\') }}</p>', null, $context);
        $this->assertSame('Hello Owl', $mail['subject']);
        $this->assertStringContainsString('Little Owl –', $mail['html']);

        $catalogue = TemplateCatalogue::placeholders();
        $all = array_merge(...array_values($catalogue));
        $this->assertArrayHasKey("{{ recipient.fields.spirit_name|default('') }}", $all);
        $this->assertSame('Field: Spirit name', $all["{{ recipient.fields.spirit_name|default('') }}"]);
        $this->assertArrayHasKey("{{ children[0].fields.first_aid_course_until|default('') }}", $all);
        $this->assertContains("recipient.fields.spirit_name|default('')", array_keys(array_merge(...array_values(TemplateCatalogue::fields()))));
        $this->assertSame('{% if recipient.fields.spirit_name|default(\'\') == \'Owl\' %}Hi Owl{% endif %}', TemplateCatalogue::condition("recipient.fields.spirit_name|default('')", 'equals', 'Owl', 'Hi Owl'));
    }

    public function test_only_who_may_change_a_field_moves_it_to_another_area_or_deletes_it(): void
    {
        $badge = $this->field('Lifeguard badge until', 'date', ['view_area' => 'health', 'edit_area' => 'health']);
        $admin = $this->user('administrator', 'admin@example.org');
        // The board edits the settings but has no safety: it cannot open the field to itself, show it in the portal or delete it.
        $this->actAs('board', 'board@example.org');
        foreach ([['view_area' => 'people'], ['edit_area' => 'people'], ['portal' => 'visible']] as $change) {
            try {
                $badge->refresh()->update($change);
                $this->fail('changed '.array_key_first($change));
            } catch (AuthorizationException) {
            }
        }
        $badge->refresh()->update(['name' => 'Lifeguard until', 'help' => 'From the card']); // the rest of the field stays editable
        $this->assertSame(['health', 'health', 'hidden'], [$badge->refresh()->view_area, $badge->edit_area, $badge->portal]);
        Livewire::test(ManagePersonFields::class)->assertTableActionHidden('delete', $badge);
        // A token with settings:write but without health:* neither.
        $token = ApiToken::issue($admin, 'fields', ['settings:write', 'people:read'])['plain'];
        $this->withToken($token)->patchJson('/api/v1/person-fields/'.$badge->id, ['view_area' => 'people'])->assertForbidden();
        $this->withToken($token)->deleteJson('/api/v1/person-fields/'.$badge->id, ['confirm' => true])->assertForbidden();
        $this->assertSame('health', $badge->refresh()->view_area);
        // Who may change it may.
        $this->actingAs($admin);
        $badge->update(['view_area' => 'people', 'edit_area' => 'people']);
        $this->assertSame('people', $badge->refresh()->view_area);
    }

    public function test_the_copy_of_the_data_through_the_api_needs_the_scope_of_each_field(): void
    {
        $badge = $this->field('Lifeguard badge until', 'date', ['view_area' => 'health', 'edit_area' => 'health']);
        $spirit = $this->field('Spirit name', 'text');
        $alex = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash']);
        app(PersonFields::class)->setMany($alex, [$spirit->id => 'Owl']);
        $admin = $this->user('administrator', 'admin@example.org');
        $plain = ApiToken::issue($admin, 'export', ['audit:read', 'people:read'])['plain'];
        $this->withToken($plain)->getJson("/api/v1/people/{$alex->public_id}/export")->assertOk();
        app(PersonFields::class)->setMany($alex, [$badge->id => '2028-05-31']);
        $this->withToken($plain)->getJson("/api/v1/people/{$alex->public_id}/export")->assertForbidden();
        $health = ApiToken::issue($admin, 'export', ['audit:read', 'people:read', 'health:read'])['plain'];
        $this->assertStringContainsString('Lifeguard badge until', (string) $this->withToken($health)->getJson("/api/v1/people/{$alex->public_id}/export")->assertOk()->getContent());
    }

    public function test_fields_of_another_area_than_people_are_never_in_mails(): void
    {
        $spirit = $this->field('Spirit name', 'text');
        $badge = $this->field('Lifeguard badge until', 'date', ['view_area' => 'health', 'edit_area' => 'health']);
        $alex = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash', 'birth_date' => '1980-01-01']);
        app(PersonFields::class)->setMany($alex, [$spirit->id => 'Owl', $badge->id => '2027-03-01']);

        // The preview of the editor, a prepared mailing and the mail log are seen by people without the area Safety.
        $context = app(Placeholders::class)->for($alex, 'en');
        $this->assertSame(['spirit_name' => 'Owl'], $context['recipient']['fields']);
        $mail = app(TemplateRenderer::class)->renderStrings('Hi', '<p>{{ recipient.fields.lifeguard_badge_until|default(\'–\') }} {{ recipient.fields|join(\',\') }}</p>', null, $context);
        $this->assertStringNotContainsString('2027', $mail['html']);
        $all = array_merge(...array_values(TemplateCatalogue::placeholders()));
        $this->assertArrayNotHasKey("{{ recipient.fields.lifeguard_badge_until|default('') }}", $all);
        $this->assertArrayHasKey("{{ recipient.fields.spirit_name|default('') }}", $all);
    }

    public function test_reminders_before_a_date_expires_go_to_who_may_see_the_field(): void
    {
        $aid = $this->field('First aid course until', 'date', ['reminder_days' => 30]);
        $badge = $this->field('Lifeguard badge until', 'date', ['reminder_days' => 10, 'view_area' => 'health', 'edit_area' => 'health']);
        $fields = app(PersonFields::class);
        $ann = Person::factory()->create(['first_name' => 'Ann', 'last_name' => 'Ash']);
        $ben = Person::factory()->create(['first_name' => 'Ben', 'last_name' => 'Birch']);
        $fields->setMany($ann, [$aid->id => now()->addDays(20)->toDateString(), $badge->id => now()->addDays(5)->toDateString()]);
        $fields->setMany($ben, [$aid->id => now()->addDays(45)->toDateString(), $badge->id => now()->subDay()->toDateString()]);

        $board = $this->user('board', 'board@example.org');
        $health = $this->user('health_officer', 'safety@example.org');
        foreach ([$board, $health] as $user) {
            NotificationSubscription::query()->create(['person_id' => $user->id, 'topic' => 'field_reminders', 'frequency' => 'immediate', 'last_sent_at' => now()]);
        }

        $this->assertSame(2, $fields->remind(), 'Ann: both dates; Ben: one too far ahead, one already past');
        $this->assertSame(0, $fields->remind(), 'once per date');
        $events = NotificationEvent::query()->where('topic', 'field_reminders')->orderBy('id')->get();
        $this->assertSame('First aid course until of Ann Ash expires on '.PersonFields::display($aid, now()->addDays(20)->toDateString(), 'en').' (in 20 days).', $events->firstOrFail()->summary);
        $this->assertSame('health', $events->last()?->getAttribute('area'));
        $this->assertSame(1, OutgoingMail::query()->where('to_address', 'board@example.org')->count(), 'the board does not see the lifeguard badge');
        $this->assertSame(2, OutgoingMail::query()->where('to_address', 'safety@example.org')->count());

        // A renewed date is reminded of again when it comes near.
        $fields->setMany($ann, [$aid->id => now()->addDays(25)->toDateString()]);
        $this->assertSame(1, $fields->remind());
        $this->artisan('kasmin:person-fields:remind')->expectsOutput('0 reminder(s) sent.')->assertSuccessful(); // @phpstan-ignore method.nonObject
    }

    public function test_data_export_anonymising_and_merging(): void
    {
        $this->actAs('administrator', 'a@example.org');
        $spirit = $this->field('Spirit name', 'text');
        $number = $this->field('Member number', 'auto_number', ['auto_assign' => 'new']);
        $old = $this->field('Old field', 'text', ['active' => false]);
        $fields = app(PersonFields::class);
        $ann = Person::factory()->create();
        $fields->setMany($ann, [$spirit->id => 'Owl']);
        PersonFieldValue::query()->create(['person_id' => $ann->id, 'person_field_id' => $old->id, 'text_value' => 'kept']);

        $export = app(DataExport::class)->for($ann);
        $this->assertEquals([['field' => 'Spirit name', 'value' => 'Owl'], ['field' => 'Member number', 'value' => '1'], ['field' => 'Old field', 'value' => 'kept']], $export['person']['fields']);

        $plan = app(Privacy::class)->plan($ann);
        $this->assertSame(3, $plan['delete']['person_fields']);
        app(Privacy::class)->anonymise($ann, 'asked');
        $this->assertSame(0, PersonFieldValue::query()->where('person_id', $ann->id)->count(), 'everything goes, the member number too');

        // Merging: the value of the kept person wins, the others move.
        $keep = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Cedar']);
        $duplicate = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Cedar']);
        $fields->setMany($duplicate, [$spirit->id => 'Fox']);
        $keepNumber = $fields->values($keep)[$number->id];
        app(Duplicates::class)->merge($keep, $duplicate);
        $values = $fields->values($keep);
        $this->assertSame('Fox', $values[$spirit->id]);
        $this->assertSame($keepNumber, $values[$number->id]);
        $this->assertSame(1, PersonFieldValue::query()->where('person_id', $keep->id)->where('person_field_id', $number->id)->count());
    }

    public function test_values_are_checked(): void
    {
        $fields = app(PersonFields::class);
        $person = Person::factory()->create();
        $cases = [
            [$this->field('Shoe size', 'number'), 'big', 'is not a number'],
            [$this->field('Valid until', 'date'), '2027-02-30', 'is not a date'],
            [$this->field('Rank', 'choice', ['choices' => ['Private']]), 'General', 'Please choose one of: Private.'],
            [$this->field('Note', 'text'), str_repeat('x', 256), 'longer than 255'],
        ];
        foreach ($cases as [$field, $value, $message]) {
            try {
                $fields->setMany($person, [$field->id => $value]);
                $this->fail($field->name.' must refuse '.$value);
            } catch (ValidationException $e) {
                $this->assertStringContainsString($message, (string) json_encode($e->errors()));
            }
        }
        $this->assertSame(0, PersonFieldValue::query()->count(), 'nothing is stored when a value is wrong');
        $fields->setMany($person, ['shoe size' => '41,5', 'Valid until' => '2027-02-28', 'rank' => 'private']);
        [$size, $until, $rank] = [$cases[0][0], $cases[1][0], $cases[2][0]]; // ids of their own: MariaDB/MySQL do not start again at 1
        $this->assertEquals([$size->id => 41.5, $until->id => '2027-02-28', $rank->id => self::chosen($rank, 'Private')], array_intersect_key($fields->values($person), [$size->id => 1, $until->id => 1, $rank->id => 1]));
        $this->assertSame('41.5', PersonFields::display($size, 41.5, 'en'));
        $this->assertSame('41,5', PersonFields::display($size, 41.5, 'de'));
        $this->assertSame('28.02.2027', PersonFields::display($until, '2027-02-28', 'de'));
    }

    /** Fields are stored unencrypted: the help next to *Who sees it* sends health data to a form, in both languages. */
    public function test_the_help_of_the_areas_does_not_invite_health_data_into_a_field(): void
    {
        foreach (['en' => ['never belong into a field', 'for a field only the health officer needs'], 'de' => ['gehören nie in ein Feld', 'das nur die Rolle Gesundheitsdaten braucht']] as $locale => [$says, $gone]) {
            $hint = (string) trans('person_fields.areas_hint', [], $locale);
            $this->assertStringContainsString($says, $hint);
            $this->assertStringNotContainsString($gone, $hint);
        }
    }
}

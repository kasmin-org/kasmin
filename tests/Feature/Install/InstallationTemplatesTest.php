<?php

namespace Tests\Feature\Install;

use App\Filament\Pages\GlobalSettingsPage;
use App\Models\Automation;
use App\Models\EventRole;
use App\Models\EventTemplate;
use App\Models\Form;
use App\Models\MailTemplate;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\OwnList;
use App\Models\OwnListColumn;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PersonFieldValue;
use App\Models\Role;
use App\Support\Auth\Permissions;
use App\Support\Forms\Forms;
use App\Support\Install\AutomationDefaults;
use App\Support\Install\CampDefaults;
use App\Support\Install\ChildrenDefaults;
use App\Support\Install\Defaults;
use App\Support\Install\EnvConfig;
use App\Support\Install\Installer;
use App\Support\Install\MailTemplateDefaults;
use App\Support\Lists\ListColumns;
use App\Support\Lists\OwnLists;
use App\Support\People\Children;
use App\Support\People\MemberDates;
use App\Support\People\PersonFields;
use App\Support\Settings;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The installers ask for a template – "children's and youth camp" (what Kasmin installed before) or "club without
 * children" – and both are ordinary settings and records afterwards. A base for adults, with children the children
 * content on top of it (the web installer asks with one box), which the global settings can add later.
 */
class InstallationTemplatesTest extends TestCase
{
    use OpensWizardSteps;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Schema::dropAllTables();
    }

    protected function tearDown(): void
    {
        Schema::dropAllTables();
        RefreshDatabaseState::$migrated = false;
        putenv('KASMIN_TEMPLATE');
        parent::tearDown();
    }

    private function install(string $template, string $locale = 'en', ?string $country = null): void
    {
        app(Installer::class)->install('Example Club', $locale, 'Alex Example', 'admin@example.org', $template, country: $country);
        Settings::flush();
    }

    public function test_a_camp_has_everything(): void
    {
        $this->install('camp');
        $this->assertTrue(Children::used());
        $this->assertSame('camp', Settings::get('installed_template'));
        $sheet = Form::query()->sole();
        $this->assertSame(['safety_sheet', 'all', 15], [$sheet->key, $sheet->applies_to, $sheet->max_age]);
        $this->assertSame(['insurance_carrier', 'insurance_number', 'co_insured_with', 'diet', 'intolerances', 'allergies', 'medication', 'medical_needs', 'tetanus', 'tbe', 'swimmer', 'photos_internal', 'photos_public', 'notes'], $sheet->fields()->orderBy('sort')->pluck('key')->all());
        // What was confidential before (health, insurance and identity numbers) is confidential with the one tick; the rest was and is open.
        $this->assertSame(['swimmer', 'photos_internal', 'photos_public'], $sheet->fields()->where('confidential', false)->orderBy('sort')->pluck('key')->all());
        $this->assertCount(11, $sheet->fields()->where('confidential', true)->get());
        $this->assertSame(['form_reminder'], MailTemplate::query()->where('group', 'form')->pluck('key')->all(), 'one mail template for every form');
        $this->assertSame('guardians', Automation::query()->where('key', 'event_information')->firstOrFail()->config['to'] ?? null, 'the texts of a camp');
        // The base for adults, what every club with children has, and the camp.
        // The same three membership types everywhere: children and junior counsellors are members of one of them, for good or for a camp.
        $this->assertSame(['regular', 'associate', 'honorary'], MembershipType::query()->orderBy('sort')->pluck('key')->all());
        $this->assertSame(['Event with registration', 'Meeting (free)', 'General meeting', 'Event for children', 'Camp (children, overnight)'], EventTemplate::query()->orderBy('id')->pluck('title')->all());
        $camp = EventTemplate::query()->whereHas('roles', fn ($q) => $q->where('role_key', 'junior_counsellor'))->sole();
        $this->assertSame('staggered', $camp->getAttribute('sibling_mode'), 'the discount for siblings');
        $this->assertSame(['Member number'], PersonField::query()->pluck('name')->all());
        $this->assertSame('Leader', Role::query()->where('key', 'leader')->firstOrFail()->label(), 'N10: a generic name');
        $this->assertSame('Team', Role::query()->where('key', 'team')->firstOrFail()->label(), 'N10 (17): as without children');
        $this->assertFalse(MailTemplate::query()->where('key', 'like', 'safety_sheet_%')->exists());
    }

    /** What every club with children needs, without the vaccinations, the ages and the juniors of a camp. */
    public function test_a_club_with_children_is_slim(): void
    {
        $this->install('children');
        $this->assertTrue(Children::used());
        $sheet = Form::query()->sole();
        $this->assertSame(['safety_sheet', 'children', null, true], [$sheet->key, $sheet->applies_to, $sheet->max_age, $sheet->health_data]);
        $this->assertSame(['insurance_carrier', 'insurance_number', 'diet', 'intolerances', 'allergies', 'medication', 'medical_needs', 'photos_internal', 'photos_public', 'notes'], $sheet->fields()->orderBy('sort')->pluck('key')->all());
        $this->assertSame(['regular', 'associate', 'honorary'], MembershipType::query()->orderBy('sort')->pluck('key')->all());
        $event = EventTemplate::query()->where('title', 'Event for children')->with('roles')->sole();
        $this->assertSame([['child', null, null], ['staff', null, null]], $event->roles->sortBy('sort')->map(fn (EventRole $r): array => [$r->role_key, $r->min_age, $r->max_age])->values()->all());
        $this->assertFalse(EventTemplate::query()->whereHas('roles', fn ($q) => $q->where('role_key', 'junior_counsellor'))->exists());
        $this->assertFalse(MailTemplate::query()->where('key', 'like', 'safety_sheet_%')->exists());
    }

    /** The health insurances follow the country of the organisation, not the language or the time zone. */
    public function test_the_safety_sheet_offers_the_health_insurances_of_the_country(): void
    {
        $this->install('children', 'de', 'CH');
        $fields = Form::query()->sole()->fields()->with('choices')->get()->keyBy('key');
        $this->assertSame(['choice', 'CSS', 'Andere, und zwar:'], [$fields['insurance_carrier']->type, $fields['insurance_carrier']->choices->first()?->label, $fields['insurance_carrier']->choices->last()?->label]);
        $this->assertSame('ch_ahv', $fields['insurance_number']->options['format'] ?? null);
        Schema::dropAllTables();
        $this->install('camp', 'de', 'IT');
        $fields = Form::query()->sole()->fields()->get()->keyBy('key');
        $this->assertSame(['text', null, ['number' => true]], [$fields['insurance_carrier']->type, $fields['insurance_number']->options, $fields['co_insured_with']->options]);
    }

    public function test_without_children_the_base_for_adults(): void
    {
        $this->install('club', 'de');
        $this->assertFalse(Children::used());
        $this->assertSame('club', Settings::get('installed_template'));
        $this->assertSame(0, Form::query()->count(), 'N10 (16): no form for adults');
        $this->assertFalse(MailTemplate::query()->whereIn('key', MailTemplateDefaults::GUARDIANS)->exists());

        // The member number is the only field: the days of joining and leaving are worked out from the memberships.
        $number = PersonField::query()->sole();
        $this->assertSame(['Mitgliedsnummer', 'auto_number', 'year_membership', 'M-{number:4}', 'visible'], [$number->name, $number->type, $number->auto_assign, $number->number_format, $number->portal]);

        $this->assertEqualsCanonicalizing(array_keys(AutomationDefaults::definitions()), Automation::query()->pluck('key')->all(), 'the same automations as with children');
        $reminder = Automation::query()->where('key', 'form_reminders')->firstOrFail();
        $this->assertNull($reminder->config['form'] ?? null, 'every form with reminders');
        $this->assertStringNotContainsString('Sicherheitsblatt', (string) $reminder->getAttribute('description'));
        $this->assertTrue(Automation::query()->where('key', 'membership_invoices')->exists());
        $this->assertTrue(Automation::query()->where('key', 'payment_reminders')->exists());
        $this->assertSame('person', Automation::query()->where('key', 'event_information')->firstOrFail()->config['to'] ?? null);

        $templates = EventTemplate::query()->with('roles')->get();
        $this->assertSame(['Veranstaltung mit Anmeldung', 'Treffen (gratis)', 'Generalversammlung'], $templates->pluck('title')->all());
        $this->assertTrue($templates->every(fn (EventTemplate $t) => $t->getAttribute('sibling_mode') === null || $t->getAttribute('sibling_mode') === 'none'));
        $this->assertSame([], $templates->flatMap(fn (EventTemplate $t) => $t->roles->pluck('role_key'))->intersect(['child', 'junior_counsellor'])->values()->all());

        $types = MembershipType::query()->orderBy('sort')->get();
        $this->assertSame([['regular', 'Ordentliches Mitglied', true], ['associate', 'Außerordentliches Mitglied', true], ['honorary', 'Ehrenmitglied', false]],
            $types->map(fn (MembershipType $type): array => [$type->key, $type->name, $type->pays_fee])->all());
        $this->assertSame('Leitung', Role::query()->where('key', 'leader')->firstOrFail()->label(), 'N10: a generic name');
        $this->assertSame('Team', Role::query()->where('key', 'team')->firstOrFail()->label());
        $this->assertTrue(MailTemplate::query()->where('key', 'invoice')->exists());

        // Everything stays changeable: children can be switched on, the form is an ordinary form.
        Children::set(true, 'test');
        $this->assertTrue(Children::used());
    }

    /** Who installs Kasmin is no member by that: no membership is made, so no day of joining and no member number. */
    public function test_the_first_administrator_gets_no_membership(): void
    {
        $this->travelTo('2027-06-30 22:30:00');
        $this->install('club', 'de');
        $alex = Person::query()->with('memberships')->sole();
        $this->assertSame([0, []], [Membership::query()->count(), app(PersonFields::class)->values($alex)]);
        $this->assertSame(MemberDates::NEVER, MemberDates::of($alex));
        $this->assertTrue($alex->roleAssignments()->whereDate('starts_on', '2027-07-01')->exists(), 'the next day in Vienna');
    }

    public function test_without_standard_content_there_are_no_fields_and_no_types(): void
    {
        $this->install('none', 'de');
        $this->assertSame([0, 0, 0], [PersonField::query()->count(), PersonFieldValue::query()->count(), MembershipType::query()->count()]);
    }

    public function test_the_content_of_children_and_of_a_camp_can_be_created_later_once(): void
    {
        $nothing = ['forms' => 0, 'form_fields' => 0, 'mail_templates' => 0, 'event_templates' => 0, 'lists' => 0];
        $this->install('club', 'de');
        $this->assertSame(0, OwnList::query()->count(), 'no own lists without children');
        $this->assertEquals(['forms' => 1, 'mail_templates' => 1, 'event_templates' => 1, 'lists' => 4] + $nothing, app(ChildrenDefaults::class)->install('de'));
        $sheet = Form::query()->sole();
        $this->assertStringContainsString('Sicherheitsblatt', (string) $sheet->name);
        $this->assertSame(3, MembershipType::query()->count(), 'children need no membership type of their own');

        // Idempotent: nothing twice, and what was changed on purpose stays so.
        EventTemplate::query()->whereHas('roles', fn ($q) => $q->where('role_key', 'child'))->sole()->forceFill(['title' => 'Unser Ausflug'])->save();
        $sheet->update(['applies_to' => 'all', 'name' => 'Unser Blatt']);
        $sheet->fields()->where('key', 'allergies')->update(['label' => 'Allergien aller Art']);
        $columns = fn (string $list): array => OwnList::query()->where('name', $list)->sole()->columns->map(fn (OwnListColumn $column): string => $column->formField->key ?? (string) $column->field)->all();
        $this->assertSame(['first_name', 'last_name', 'intolerances', 'allergies', 'medical_needs', 'notes'], $columns('Medizinisches'));
        OwnList::query()->where('name', 'Einwilligungen')->sole()->update(['name' => 'Fotos']);
        OwnList::query()->where('name', 'Küche')->sole()->update(['only_filled' => false]);
        $this->assertEquals(['lists' => 1] + $nothing, app(ChildrenDefaults::class)->install('de'), 'only the list that is no longer there by its name');
        OwnList::query()->where('name', 'Fotos')->sole()->delete();

        // A child whose sheet is confirmed: the questions of a camp come into their places, and every answer stays. As with a question added
        // by hand, the new ones are asked at the next confirmation.
        $child = Person::factory()->create(['birth_date' => now()->subYears(9)->toDateString()]);
        $forms = app(Forms::class);
        $none = $sheet->fields()->where('key', 'allergies')->sole()->choices->firstWhere('means_none', true)?->id;
        $answers = [];
        foreach (['diet', 'intolerances', 'allergies', 'medical_needs'] as $key) {
            $answers[$key] = ['option' => $sheet->fields()->where('key', $key)->sole()->choices->firstWhere('means_none', true)?->id];
        }
        $forms->save($sheet->load('fields'), $child, $answers + ['photos_internal' => true, 'photos_public' => false, 'notes' => 'Schläft gern lang.'], null);
        $this->assertSame('confirmed', $forms->status($sheet, $child));
        $this->assertEquals(['form_fields' => 4, 'event_templates' => 1, 'lists' => 2] + $nothing, app(CampDefaults::class)->install('de'));
        // The lists of a camp, and its new questions on the list that shows such questions, at their places; the others stay as they are.
        $this->assertSame(['Einwilligungen', 'Küche', 'Medikamente', 'Medizinisches', 'Schwimmen', 'Versicherung'], OwnList::query()->orderBy('name')->pluck('name')->sort()->values()->all());
        $this->assertSame(['first_name', 'last_name', 'intolerances', 'allergies', 'medical_needs', 'tetanus', 'tbe', 'notes'], $columns('Medizinisches'));
        $this->assertSame(['first_name', 'last_name', 'insurance_carrier', 'insurance_number', 'co_insured_with'], $columns('Versicherung'));
        $this->assertFalse(OwnList::query()->where('name', 'Küche')->sole()->only_filled);
        $this->assertTrue(OwnList::query()->get()->every(fn (OwnList $list): bool => $list->isConfidential()), 'as before only for who may see health data');
        $sheet = Form::query()->with('fields')->sole();
        $this->assertSame(['insurance_carrier', 'insurance_number', 'co_insured_with', 'diet', 'intolerances', 'allergies', 'medication', 'medical_needs', 'tetanus', 'tbe', 'swimmer', 'photos_internal', 'photos_public', 'notes'], $sheet->fields->sortBy('sort')->pluck('key')->values()->all());
        $this->assertSame(['Unser Blatt', 'all', null, 'Allergien aller Art'], [$sheet->name, $sheet->applies_to, $sheet->max_age, $sheet->fields->firstWhere('key', 'allergies')?->label]);
        $kept = $forms->current($sheet, $child)->values ?? [];
        $this->assertSame([['option' => $none], 'Schläft gern lang.'], [$kept['allergies'] ?? null, $kept['notes'] ?? null]);
        $this->assertSame(['confirmed', 2], [$forms->status($sheet, $child), $sheet->version]);
        $this->assertTrue(validator(['values' => $kept], $forms->rules($sheet, $child))->errors()->has('values.tetanus'));

        $this->assertEquals($nothing, app(CampDefaults::class)->install('de'));
        $this->assertSame([3, 1, 1], [MembershipType::query()->count(), Form::query()->count(), EventTemplate::query()->whereHas('roles', fn ($q) => $q->where('role_key', 'junior_counsellor'))->count()]);
    }

    public function test_the_global_settings_offer_both_while_children_are_used(): void
    {
        $this->install('club');
        $admin = Person::query()->firstOrFail();
        $user = self::loginAddress($admin->id, 'admin@example.org');
        $this->actingAs($user)->withSession(['two_factor_passed' => true]);
        $this->get('/admin/settings/global')->assertOk()->assertDontSee('Create children content')->assertDontSee('Create camp content');
        Children::set(true, 'test');
        $this->get('/admin/settings/global')->assertOk()->assertSee('Create children content')->assertSee('Create camp content');
        $press = fn (string $button) => Livewire::test(GlobalSettingsPage::class)->callAction(TestAction::make($button)->schemaComponent('children-content'));
        $press('children_content')->assertNotified('Created');
        $this->assertSame(10, Form::query()->sole()->fields()->count());
        $press('camp_content')->assertNotified('Created');
        $this->assertSame(14, Form::query()->sole()->fields()->count());
        $press('camp_content')->assertNotified('Everything is there already; nothing was created.');

        $this->assertSame('one form, 4 mail templates.', GlobalSettingsPage::createdText(['forms' => 1, 'form_fields' => 0, 'mail_templates' => 4]));
        $this->assertSame('4 questions of the safety sheet, one event template.', GlobalSettingsPage::createdText(['form_fields' => 4, 'forms' => 0, 'event_templates' => 1]));
        $this->assertNull(GlobalSettingsPage::createdText(['forms' => 0]));
    }

    /**
     * The new questions of a camp come onto lists that show others of the safety sheet. Who creates the content may not be allowed to open such answers to
     * others: an open list becomes confidential with them. A list of your own that only has the same name stays as it is.
     */
    public function test_a_list_gets_the_questions_of_a_camp_only_when_it_is_made_from_the_safety_sheet(): void
    {
        $this->install('children');
        $photos = ListColumns::question(Form::query()->sole()->fields()->where('key', 'photos_public')->sole());
        $list = OwnLists::save(null, ['name' => 'swimmers', 'columns' => ['first_name', $photos]]); // a name in small letters is the same name
        $own = OwnLists::save(null, ['name' => 'Insurance', 'columns' => ['first_name', 'phone']]);
        $board = Person::factory()->create();
        $board->contactPoints()->create(['type' => 'email', 'value' => 'board@example.org', 'verified_at' => now()]);
        $board->roleAssignments()->create(['role_id' => Role::query()->where('key', 'board')->value('id')]);
        $this->actingAs(self::loginAddress($board->id, 'board@example.org'))->withSession(['two_factor_passed' => true]);
        $this->assertSame([false, true, false], [$list->isConfidential(), OwnLists::mayManage(), Permissions::current('health')]);

        $this->assertSame(0, app(CampDefaults::class)->install('en')['lists'], 'both names are taken');
        $now = fn (OwnList $list): array => [OwnList::query()->findOrFail($list->id)->columns()->count(), OwnList::query()->findOrFail($list->id)->isConfidential()];
        $this->assertSame([[3, true], [2, false]], [$now($list), $now($own)]);
    }

    public function test_a_member_of_a_club_gets_a_member_number(): void
    {
        $this->install('club');
        $person = Person::factory()->create(['first_name' => 'Kim', 'birth_date' => '1980-01-01']);
        $person->memberships()->create(['membership_type_id' => MembershipType::query()->where('key', 'regular')->value('id'), 'starts_on' => now()->toDateString()]);
        $number = PersonField::query()->where('type', 'auto_number')->firstOrFail();
        $this->assertSame('M-0001', app(PersonFields::class)->values($person)[$number->id] ?? null);
    }

    public function test_without_standard_content_only_what_is_always_there(): void
    {
        $this->install('none');
        $this->assertFalse(Children::used());
        $this->assertSame(0, Form::query()->count());
        $this->assertSame(0, PersonField::query()->count());
        $this->assertSame(9, Role::query()->count(), 'the roles are always created');
    }

    public function test_the_web_installer_asks_one_question(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class); // the limit of the installer is kept in a file before installing
        $this->wizardStep(7)->assertOk()->assertSee('What would you like to begin with?')->assertSeeInOrder(['Club', 'Club with children', 'Camp', 'No standard content'])
            ->assertSeeHtml('name="template" value="club" checked')->assertSee('Always created: the roles')
            ->assertSee('legal guardians register their children and fill in a short safety sheet')
            ->assertSee('You only need the accounting if you want to keep the books in Kasmin.');
        $this->post('/install', ['step' => 7, 'action' => 'next', 'template' => 'school', 'accounting' => 'no', 'disclaimer' => '1'])->assertSessionHasErrors('template');
        $this->assertInstalled($this->installInSteps(['template' => 'children', 'country' => 'AT']));
        $this->assertSame(['children', '1'], [DB::table('system_meta')->where('key', 'installed_template')->value('value'), DB::table('system_meta')->where('key', 'use_children')->value('value')]);
        $this->assertSame('ÖGK', Form::query()->sole()->fields()->where('key', 'insurance_carrier')->sole()->choices->first()?->label);
    }

    public function test_the_web_installer_installs_a_club(): void
    {
        $this->assertInstalled($this->installInSteps(['template' => 'club']));
        $this->assertSame('club', DB::table('system_meta')->where('key', 'installed_template')->value('value'));
        $this->assertSame('0', DB::table('system_meta')->where('key', 'use_children')->value('value'));
        $this->assertTrue(MembershipType::query()->where('key', 'regular')->exists());
    }

    public function test_the_command_line_and_the_container_ask_for_the_template(): void
    {
        $options = ['--organisation' => 'Example Club', '--locale' => 'en', '--admin-name' => 'Alex', '--admin-email' => 'admin@example.org', '--accept-disclaimer' => true, '--accounting' => 'yes', '--budgets' => 'no', '--cost-centers' => 'no', '--no-mail' => true];
        $this->artisan('kasmin:install', $options + ['--template' => 'school'])->assertFailed(); // @phpstan-ignore method.nonObject
        $this->artisan('kasmin:install', $options)->expectsChoice('What to begin with (club; children: a club with children; camp: children\'s and youth camp; none: no standard content)', 'children', Defaults::TEMPLATES)->assertSuccessful(); // @phpstan-ignore method.nonObject
        $this->assertSame('children', DB::table('system_meta')->where('key', 'installed_template')->value('value'));

        putenv('KASMIN_TEMPLATE=school');
        $this->assertContains('KASMIN_TEMPLATE: must be none, club, children or camp', EnvConfig::problems());
        putenv('KASMIN_TEMPLATE=children');
        $this->assertSame([], EnvConfig::problems());
    }
}

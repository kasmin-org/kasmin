<?php

namespace Tests\Feature\Install;

use App\Filament\Pages\GlobalSettingsPage;
use App\Models\Automation;
use App\Models\EventTemplate;
use App\Models\Form;
use App\Models\MailTemplate;
use App\Models\MembershipType;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\Role;
use App\Support\Forms\Forms;
use App\Support\Install\ChildrenDefaults;
use App\Support\Install\ClubDefaults;
use App\Support\Install\Defaults;
use App\Support\Install\EnvConfig;
use App\Support\Install\Installer;
use App\Support\Install\MailTemplateDefaults;
use App\Support\People\Children;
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
 * V8: the installers ask for a template – "children's and youth camp" (what Kasmin installed before) or "club without
 * children" – and both are ordinary settings and records afterwards. N10 (17, 18): a base for adults, with children the children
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

    private function install(string $template, string $locale = 'en', string $defaults = 'en'): void
    {
        app(Installer::class)->install('Example Club', $locale, $defaults, 'Alex Example', 'admin@example.org', $template);
        Settings::flush();
    }

    public function test_with_children_the_base_and_the_children_content(): void
    {
        $this->install('camp');
        $this->assertTrue(Children::used());
        $this->assertSame('camp', ClubDefaults::current());
        $sheet = Form::query()->where('key', 'safety_sheet')->firstOrFail();
        $this->assertSame(['all', 15], [$sheet->applies_to, $sheet->max_age]);
        $this->assertNotNull($sheet->reminder_template_id, 'the mails of the safety sheet are chosen in the form');
        $this->assertTrue(Form::query()->where('key', 'general_information')->exists());
        $this->assertFalse(Form::query()->where('key', ClubDefaults::FORM)->exists());
        $this->assertTrue(Automation::query()->where('key', 'start_season')->exists());
        $this->assertTrue(Automation::query()->where('key', 'age_notice')->exists());
        $this->assertSame('guardians', Automation::query()->where('key', 'event_information')->firstOrFail()->config['to'] ?? null, 'the texts of a camp');
        // N10 (17): the base for adults and on top of it the children content.
        $this->assertSame(['regular', 'supporting', 'honorary', 'former', 'child', 'junior_counsellor'], MembershipType::query()->orderBy('sort')->pluck('key')->all());
        $this->assertTrue(ChildrenDefaults::hasCampTemplate());
        $camp = EventTemplate::query()->whereHas('roles', fn ($q) => $q->where('role_key', 'child'))->firstOrFail();
        $this->assertSame('staggered', $camp->getAttribute('sibling_mode'), 'the discount for siblings');
        $this->assertSame(4, EventTemplate::query()->count(), 'three of the base and the camp');
        $this->assertSame(2, PersonField::query()->count());
        $this->assertSame('Leader', Role::query()->where('key', 'camp_leader')->firstOrFail()->label(), 'N10: a generic name');
        $this->assertSame('Team', Role::query()->where('key', 'counsellor')->firstOrFail()->label(), 'N10 (17): as without children');
        $this->assertTrue(MailTemplate::query()->where('key', 'safety_sheet_request')->exists());
    }

    public function test_without_children_the_base_for_adults(): void
    {
        $this->install('club', 'de', 'de');
        $this->assertFalse(Children::used());
        $this->assertSame('club', ClubDefaults::current());
        $this->assertFalse(Form::query()->where('key', 'safety_sheet')->exists());
        // N10 (16): no form "Emergency contact and health" for adults any more.
        $this->assertSame(0, Form::query()->count());
        $this->assertFalse(MailTemplate::query()->whereIn('key', MailTemplateDefaults::CHILDREN)->exists());

        $fields = PersonField::query()->orderBy('sort')->get();
        $this->assertSame(['Mitgliedsnummer', 'Eintrittsdatum'], $fields->pluck('name')->all());
        $number = $fields->firstOrFail();
        $this->assertSame(['auto_number', 'year_membership', 'M-{number:4}', 'visible'], [$number->type, $number->auto_assign, $number->number_format, $number->portal]);

        $this->assertFalse(Automation::query()->whereIn('key', ClubDefaults::WITHOUT)->exists());
        $reminder = Automation::query()->where('key', 'safety_sheet_reminders')->firstOrFail();
        $this->assertNull($reminder->config['form'] ?? null, 'every form with reminders');
        $this->assertStringNotContainsString('Sicherheitsblatt', (string) $reminder->getAttribute('description'));
        $this->assertTrue(Automation::query()->where('key', 'membership_invoices')->exists());
        $this->assertTrue(Automation::query()->where('key', 'payment_reminders')->exists());
        $this->assertSame('person', Automation::query()->where('key', 'event_information')->firstOrFail()->config['to'] ?? null);

        $templates = EventTemplate::query()->with('roles')->get();
        $this->assertSame(['Veranstaltung mit Anmeldung', 'Treffen (gratis)', 'Generalversammlung'], $templates->pluck('title')->all());
        $this->assertTrue($templates->every(fn (EventTemplate $t) => $t->getAttribute('sibling_mode') === null || $t->getAttribute('sibling_mode') === 'none'));
        $this->assertSame([], $templates->flatMap(fn (EventTemplate $t) => $t->roles->pluck('role_key'))->intersect(['child', 'junior_counsellor'])->values()->all());

        $this->assertSame(['regular', 'supporting', 'honorary', 'former'], MembershipType::query()->orderBy('sort')->pluck('key')->all());
        $this->assertSame('Leitung', Role::query()->where('key', 'camp_leader')->firstOrFail()->label(), 'N10: a generic name');
        $this->assertSame('Team', Role::query()->where('key', 'counsellor')->firstOrFail()->label());
        $this->assertTrue(MailTemplate::query()->where('key', 'invoice')->exists());

        // Everything stays changeable: children can be switched on, the form is an ordinary form.
        Children::set(true, 'test');
        $this->assertTrue(Children::used());
    }

    public function test_the_children_content_can_be_created_later_once(): void
    {
        $this->install('club', 'de', 'de');
        $created = app(ChildrenDefaults::class)->install('de');
        $this->assertSame(['forms' => 2, 'mail_templates' => 4, 'membership_types' => 2, 'automations' => 2, 'event_templates' => 1], $created);
        $sheet = Form::query()->where('key', 'safety_sheet')->firstOrFail();
        $this->assertStringContainsString('Sicherheitsblatt', self::str($sheet->getRawOriginal('name')));
        $this->assertNotNull($sheet->request_template_id);
        $this->assertSame('Kind (außerordentliches Mitglied)', self::str(MembershipType::query()->where('key', 'child')->value('name')));
        $this->assertTrue(ChildrenDefaults::hasCampTemplate());

        // Idempotent: nothing twice, and what was changed or deleted on purpose stays so.
        MembershipType::query()->where('key', 'child')->firstOrFail()->update(['name' => 'Kind']);
        EventTemplate::query()->whereHas('roles', fn ($q) => $q->where('role_key', 'child'))->firstOrFail()->forceFill(['title' => 'Unser Lager'])->save();
        $this->assertSame(['forms' => 0, 'mail_templates' => 0, 'membership_types' => 0, 'automations' => 0, 'event_templates' => 0], app(ChildrenDefaults::class)->install('de'));
        $this->assertSame('Kind', MembershipType::query()->where('key', 'child')->firstOrFail()->name);
        $this->assertSame(1, EventTemplate::query()->whereHas('roles', fn ($q) => $q->where('role_key', 'child'))->count());
        $this->assertSame(2, Form::query()->count());
    }

    public function test_the_global_settings_offer_the_children_content_while_children_are_used(): void
    {
        $this->install('club', 'en', 'en');
        $admin = Person::query()->firstOrFail();
        $user = self::loginAddress($admin->id, 'admin@example.org');
        $this->actingAs($user)->withSession(['two_factor_passed' => true]);
        $this->get('/admin/settings/global')->assertOk()->assertDontSee('Create children content');
        Children::set(true, 'test');
        $this->get('/admin/settings/global')->assertOk()->assertSee('Create children content');
        Livewire::test(GlobalSettingsPage::class)
            ->callAction(TestAction::make('children_content')->schemaComponent('children-content'))
            ->assertNotified('Children content created');
        $this->assertTrue(Form::query()->where('key', 'safety_sheet')->exists());
    }

    public function test_an_adult_of_a_club_fills_in_its_form_and_gets_a_member_number(): void
    {
        $this->install('club');
        app(ClubDefaults::class)->form(false); // installations from 0.34 until N10 have it
        $person = Person::factory()->create(['first_name' => 'Kim', 'birth_date' => '1980-01-01']);
        $user = self::loginAddress($person->id, 'kim@example.org');
        $form = Form::query()->where('key', ClubDefaults::FORM)->with('fields')->firstOrFail();
        $this->assertSame('missing', app(Forms::class)->status($form, $person));

        $this->actingAs($user)->post('/portal/children/'.$person->public_id.'/forms/'.$form->id, ['values' => [
            'diet' => 'vegan', 'intolerances' => ':none', 'allergies' => ':none', 'medical_needs' => 'Asthma',
        ]])->assertRedirect();
        $this->assertSame('confirmed', app(Forms::class)->status($form, $person));

        $person->memberships()->create(['membership_type_id' => MembershipType::query()->where('key', 'regular')->value('id'), 'starts_on' => now()->toDateString()]);
        $number = PersonField::query()->where('type', 'auto_number')->firstOrFail();
        $this->assertSame('M-0001', app(PersonFields::class)->values($person)[$number->id] ?? null);
    }

    public function test_without_standard_content_only_the_switch_of_children(): void
    {
        $this->install('club', 'en', 'none');
        $this->assertFalse(Children::used());
        $this->assertSame(0, Form::query()->count());
        $this->assertSame(0, PersonField::query()->count());
        $this->assertSame(9, Role::query()->count(), 'the roles are always created');
        Schema::dropAllTables();
        $this->install('camp', 'en', 'none');
        $this->assertTrue(Children::used());
        $this->assertSame(0, Form::query()->count());
    }

    public function test_the_web_installer_asks_with_one_box_for_children(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class); // the limit of the installer is kept in a file before installing
        $this->wizardStep(7)->assertOk()->assertSee('With children')->assertSeeHtml('name="children" value="1"')
            ->assertSee('Always created, also without standard content: the roles')
            ->assertSee('a form for safety information about the child (e.g. insurance number, allergies, vaccinations)')
            ->assertSee('You only need the accounting if you want to keep the books in Kasmin.')
            ->assertDontSee('Emergency contact and health');
        $data = ['organisation' => 'Example Club', 'locale' => 'en', 'defaults' => 'en', 'admin_name' => 'Alex Example', 'admin_email' => 'admin@example.org', 'disclaimer' => '1'];
        $this->post('/install', ['token' => self::INSTALL_TOKEN] + $data + ['template' => 'school'])->assertSessionHasErrors('template');
        $this->post('/install', ['token' => self::INSTALL_TOKEN, 'step' => 7, 'action' => 'next', 'children' => '1', 'defaults' => 'yes', 'accounting' => 'no', 'disclaimer' => '1'])
            ->assertRedirect('/install');
        $this->assertStringContainsString('Kasmin is installed', self::str($this->runInstallation()->json('html')));
        $this->assertSame('camp', DB::table('system_meta')->where('key', 'installed_template')->value('value'));
        $this->assertSame('1', DB::table('system_meta')->where('key', 'use_children')->value('value'));
        $this->assertTrue(Form::query()->where('key', 'safety_sheet')->exists());
    }

    public function test_the_form_of_all_fields_at_once_still_takes_the_template(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $data = ['organisation' => 'Example Club', 'locale' => 'en', 'defaults' => 'en', 'admin_name' => 'Alex Example', 'admin_email' => 'admin@example.org', 'disclaimer' => '1'];
        $this->post('/install', ['token' => self::INSTALL_TOKEN] + $data + ['template' => 'club'])->assertOk()->assertSee('Kasmin is installed');
        $this->assertSame('club', DB::table('system_meta')->where('key', 'installed_template')->value('value'));
        $this->assertSame('0', DB::table('system_meta')->where('key', 'use_children')->value('value'));
    }

    public function test_the_command_line_and_the_container_ask_for_the_template(): void
    {
        $options = ['--organisation' => 'Example Club', '--locale' => 'en', '--defaults' => 'en', '--admin-name' => 'Alex', '--admin-email' => 'admin@example.org', '--accept-disclaimer' => true, '--accounting' => 'yes', '--budgets' => 'no', '--cost-centers' => 'no', '--no-mail' => true];
        $this->artisan('kasmin:install', $options + ['--template' => 'school'])->assertFailed(); // @phpstan-ignore method.nonObject
        $this->artisan('kasmin:install', $options)->expectsChoice('Template (camp: children\'s and youth camp; club: club without children)', 'club', Defaults::TEMPLATES)->assertSuccessful(); // @phpstan-ignore method.nonObject
        $this->assertSame('club', DB::table('system_meta')->where('key', 'installed_template')->value('value'));

        putenv('KASMIN_TEMPLATE=school');
        $this->assertContains('KASMIN_TEMPLATE: must be camp or club', EnvConfig::problems());
        putenv('KASMIN_TEMPLATE=club');
        $this->assertNotContains('KASMIN_TEMPLATE: must be camp or club', EnvConfig::problems());
    }

    /** A value of the database or of a JSON answer as text (PHPStan: no cast of mixed). */
    private static function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}

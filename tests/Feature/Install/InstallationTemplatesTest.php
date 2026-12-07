<?php

namespace Tests\Feature\Install;

use App\Models\Automation;
use App\Models\EventTemplate;
use App\Models\Form;
use App\Models\MailTemplate;
use App\Models\MembershipType;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\Role;
use App\Support\Forms\Forms;
use App\Support\Install\ClubDefaults;
use App\Support\Install\Defaults;
use App\Support\Install\EnvConfig;
use App\Support\Install\Installer;
use App\Support\People\Children;
use App\Support\People\PersonFields;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * V8: the installers ask for a template – "children's and youth camp" (what Kasmin installed before) or "club without
 * children" – and both are ordinary settings and records afterwards.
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

    public function test_the_camp_is_what_kasmin_installed_before(): void
    {
        $this->install('camp');
        $this->assertTrue(Children::used());
        $this->assertSame('camp', ClubDefaults::current());
        $sheet = Form::query()->where('key', 'safety_sheet')->firstOrFail();
        $this->assertSame(['all', 16], [$sheet->applies_to, $sheet->applies_until_age]);
        $this->assertFalse(Form::query()->where('key', ClubDefaults::FORM)->exists());
        $this->assertTrue(Automation::query()->where('key', 'start_season')->exists());
        $this->assertTrue(Automation::query()->where('key', 'age_notice')->exists());
        $this->assertTrue(MembershipType::query()->where('key', 'child')->exists());
        $this->assertSame('staggered', EventTemplate::query()->orderBy('id')->firstOrFail()->getAttribute('sibling_mode'));
        $this->assertSame(0, PersonField::query()->count());
        $this->assertSame('Camp leader', Role::query()->where('key', 'camp_leader')->firstOrFail()->label());
    }

    public function test_the_club_without_children(): void
    {
        $this->install('club', 'de', 'de');
        $this->assertFalse(Children::used());
        $this->assertSame('club', ClubDefaults::current());
        $this->assertFalse(Form::query()->where('key', 'safety_sheet')->exists());
        $form = Form::query()->where('key', ClubDefaults::FORM)->with('fields')->firstOrFail();
        $this->assertSame(['Notfallkontakt und Gesundheit', 'adults', null, 365, true], [$form->label(), $form->applies_to, $form->applies_until_age, $form->confirm_every_days, $form->family_emergency_contacts]);
        $this->assertTrue($form->fields->every(fn ($f) => $f->helpText() !== null));
        $this->assertContains('kitchen', $form->fields->firstWhere('key', 'diet')->list_use ?? []);

        $fields = PersonField::query()->orderBy('sort')->get();
        $this->assertSame(['Mitgliedsnummer', 'Eintrittsdatum'], $fields->pluck('name')->all());
        $number = $fields->firstOrFail();
        $this->assertSame(['auto_number', 'year_membership', 'M-{number:4}', 'visible'], [$number->type, $number->auto_assign, $number->number_format, $number->portal]);

        $this->assertFalse(Automation::query()->whereIn('key', ClubDefaults::WITHOUT)->exists());
        $reminder = Automation::query()->where('key', 'safety_sheet_reminders')->firstOrFail();
        $this->assertSame(ClubDefaults::FORM, $reminder->config['form'] ?? null);
        $this->assertStringContainsString('Notfallkontakt', (string) $reminder->getAttribute('name'));
        $this->assertTrue(Automation::query()->where('key', 'membership_invoices')->exists());
        $this->assertTrue(Automation::query()->where('key', 'payment_reminders')->exists());
        $this->assertSame('person', Automation::query()->where('key', 'event_information')->firstOrFail()->config['to'] ?? null);

        $templates = EventTemplate::query()->with('roles')->get();
        $this->assertSame(['Veranstaltung mit Anmeldung', 'Treffen (gratis)', 'Generalversammlung'], $templates->pluck('title')->all());
        $this->assertTrue($templates->every(fn (EventTemplate $t) => $t->getAttribute('sibling_mode') === null || $t->getAttribute('sibling_mode') === 'none'));
        $this->assertSame([], $templates->flatMap(fn (EventTemplate $t) => $t->roles->pluck('role_key'))->intersect(['child', 'junior_counsellor'])->values()->all());

        $this->assertSame(['regular', 'supporting', 'honorary', 'former'], MembershipType::query()->orderBy('sort')->pluck('key')->all());
        $this->assertFalse(MembershipType::query()->where('key', 'child')->exists());
        $this->assertSame('Veranstaltungsleitung', Role::query()->where('key', 'camp_leader')->firstOrFail()->label());
        $this->assertTrue(MailTemplate::query()->where('key', 'invoice')->exists());

        // Everything stays changeable: children can be switched on, the form is an ordinary form.
        Children::set(true, 'test');
        $this->assertTrue(Children::used());
    }

    public function test_an_adult_of_a_club_fills_in_its_form_and_gets_a_member_number(): void
    {
        $this->install('club');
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

    public function test_without_standard_content_the_club_only_switches_children_off(): void
    {
        $this->install('club', 'en', 'none');
        $this->assertFalse(Children::used());
        $this->assertSame(0, Form::query()->count());
        $this->assertSame(0, PersonField::query()->count());
    }

    public function test_the_web_installer_asks_for_the_template(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class); // the limit of the installer is kept in a file before installing
        $this->wizardStep(7)->assertOk()->assertSee('Without children (club, adults)')->assertSee('With children (children\'s and youth camp)')
            ->assertSee('without a safety sheet and without children'); // N2: no safety sheet without children
        $data = ['organisation' => 'Example Club', 'locale' => 'en', 'defaults' => 'en', 'admin_name' => 'Alex Example', 'admin_email' => 'admin@example.org', 'disclaimer' => '1'];
        $this->post('/install', ['token' => self::INSTALL_TOKEN] + $data + ['template' => 'school'])->assertSessionHasErrors('template');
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
}

<?php

namespace Tests\Feature\Forms;

use App\Filament\Resources\Forms\Pages\CreateForm;
use App\Models\ApiToken;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Person;
use App\Models\Role;
use App\Models\SystemNotification;
use App\Models\User;
use App\Support\Forms\FieldLabels;
use App\Support\Install\Defaults;
use App\Support\System\SystemNotifications;
use App\Support\System\SystemStatus;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A label only once per form (R14) and portal addresses of forms by their number (R15).
 */
class FieldLabelsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']);
        $this->admin = User::query()->create(['name' => 'Ada', 'email' => 'ada@example.org', 'password' => 'x', 'person_id' => $person->id]);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
    }

    public function test_labels_count_as_the_same_without_case_and_spaces(): void
    {
        $this->assertSame(['Allergies'], FieldLabels::duplicates(['Allergies', 'Diet', ' allergies ', 'ALLERGIES']));
        $this->assertSame([], FieldLabels::duplicates(['Allergies', 'Allergies of the child', '', '']));
        $this->assertSame(['First  name'], FieldLabels::duplicates(['First  name', 'first name']));
    }

    public function test_the_form_builder_refuses_a_label_twice(): void
    {
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        $field = fn (string $label) => ['type' => 'text', 'label' => $label, 'sensitivity' => 'normal', 'scope' => 'participant', 'required' => false, 'carry_over' => true];
        Livewire::test(CreateForm::class)->fillForm(['name' => 'Kitchen', 'kind' => 'person', 'active' => true, 'fields' => [$field('Diet'), $field('diet ')]])
            ->call('create')->assertHasFormErrors(['fields']);
        $this->assertSame(2, Form::query()->count(), 'nothing created');
        Livewire::test(CreateForm::class)->fillForm(['name' => 'Kitchen', 'kind' => 'person', 'active' => true, 'fields' => [$field('Diet'), $field('Allergies')]])
            ->call('create')->assertHasNoFormErrors();
        $kitchen = Form::query()->latest('id')->firstOrFail();
        $this->assertSame(['Kitchen', 2], [$kitchen->label(), $kitchen->fields()->count()]);
    }

    public function test_the_api_refuses_a_label_twice(): void
    {
        $token = ApiToken::issue($this->admin, 'test', ['people:read', 'settings:write', 'health:read'])['plain'];
        $definition = $this->withToken($token)->getJson('/api/v1/forms/safety_sheet/definition')->assertOk()->json('data');
        $this->assertIsArray($definition);
        $fields = $definition['fields'];
        $fields[] = ['type' => 'text', 'label' => '  '.mb_strtoupper((string) $fields[0]['label']), 'sensitivity' => 'normal'];
        $this->withToken($token)->putJson('/api/v1/forms/safety_sheet/definition', ['fields' => $fields] + $definition)->assertUnprocessable()->assertJsonValidationErrors('fields');
    }

    public function test_existing_doubles_are_reported_not_renamed(): void
    {
        $form = Form::query()->where('key', 'safety_sheet')->firstOrFail();
        $first = $form->fields()->orderBy('sort')->firstOrFail();
        FormField::query()->create(['form_id' => $form->id, 'key' => 'copy', 'type' => 'text', 'label' => (string) $first->label, 'sort' => 999]);
        $this->assertContains('form_labels', array_column(app(SystemStatus::class)->checks(), 'key'));
        FieldLabels::notify(app(SystemNotifications::class));
        $notice = SystemNotification::query()->where('key', FieldLabels::NOTIFICATION)->sole();
        $this->assertNull($notice->resolved_at);
        $this->assertStringContainsString($form->label(), $notice->text('message', 'en'));
        $this->assertSame((string) $first->label, (string) FormField::query()->where('key', 'copy')->value('label'), 'nothing renamed');

        // The migration of the update reports it as well.
        $notice->delete();
        (include database_path('migrations/2027_04_20_000400_report_duplicate_form_labels.php'))->up();
        $this->assertSame('warning', SystemNotification::query()->where('key', FieldLabels::NOTIFICATION)->sole()->level);

        FormField::query()->where('key', 'copy')->update(['label' => 'Something else']);
        $this->assertNotContains('form_labels', array_column(app(SystemStatus::class)->checks(), 'key'));
        FieldLabels::notify(app(SystemNotifications::class));
        $this->assertNotNull(SystemNotification::query()->where('key', FieldLabels::NOTIFICATION)->sole()->resolved_at);
    }

    public function test_portal_addresses_use_the_number_of_the_form(): void
    {
        $form = Form::query()->where('key', 'safety_sheet')->firstOrFail();
        $guardian = Person::factory()->create(['first_name' => 'Gia', 'last_name' => 'Guardian', 'birth_date' => '1980-01-01']);
        $child = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Guardian', 'birth_date' => now()->subYears(9)->toDateString()]);
        $child->guardians()->attach($guardian->id);
        $user = User::query()->create(['name' => 'Gia', 'email' => 'gia@example.org', 'password' => 'x', 'person_id' => $guardian->id]);
        $this->assertStringEndsWith('/portal/children/'.$child->public_id.'/forms/'.$form->id, route('portal.form.edit', [$child->public_id, $form->id]));
        $this->actingAs($user)->get('/portal/children/'.$child->public_id.'/forms/'.$form->id)->assertOk();
        // The internal name no longer works and is not forwarded.
        $this->get('/portal/children/'.$child->public_id.'/forms/safety_sheet')->assertNotFound();
        $this->get('/portal/children/'.$child->public_id)->assertOk()->assertSee('/forms/'.$form->id, false)->assertDontSee('/forms/safety_sheet', false);
    }
}

<?php

namespace Tests\Feature\Forms;

use App\Filament\Resources\Forms\Pages\CreateForm;
use App\Models\ApiToken;
use App\Models\Form;
use App\Models\Person;
use App\Models\Role;
use App\Support\Forms\FieldLabels;
use App\Support\Install\Defaults;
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

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']);
        $this->admin = self::loginAddress($person->id, 'ada@example.org');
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
        $before = Form::query()->count();
        $field = fn (string $label) => ['type' => 'text', 'label' => $label, 'sensitivity' => 'normal', 'scope' => 'participant', 'required' => false, 'carry_over' => true];
        Livewire::test(CreateForm::class)->fillForm(['name' => 'Kitchen', 'kind' => 'person', 'active' => true, 'fields' => [$field('Diet'), $field('diet ')]])
            ->call('create')->assertHasFormErrors(['fields']);
        $this->assertSame($before, Form::query()->count(), 'nothing created');
        Livewire::test(CreateForm::class)->fillForm(['name' => 'Kitchen', 'kind' => 'person', 'active' => true, 'fields' => [$field('Diet'), $field('Allergies')]])
            ->call('create')->assertHasNoFormErrors();
        $kitchen = Form::query()->latest('id')->firstOrFail();
        $this->assertSame(['Kitchen', 2], [$kitchen->label(), $kitchen->fields()->count()]);
    }

    public function test_the_api_refuses_a_label_twice(): void
    {
        $token = ApiToken::issue($this->admin, 'test', ['people:read', 'settings:write', 'health:read'])['plain'];
        $definition = $this->withToken($token)->getJson('/api/v1/forms/Safety%20sheet/definition')->assertOk()->json('data');
        $this->assertIsArray($definition);
        $fields = $definition['fields'];
        $fields[] = ['type' => 'text', 'label' => '  '.mb_strtoupper((string) $fields[0]['label']), 'sensitivity' => 'normal'];
        $this->withToken($token)->putJson('/api/v1/forms/Safety%20sheet/definition', ['fields' => $fields] + $definition)->assertUnprocessable()->assertJsonValidationErrors('fields');
    }

    public function test_portal_addresses_use_the_number_of_the_form(): void
    {
        $form = Form::query()->where('key', 'safety_sheet')->firstOrFail();
        $guardian = Person::factory()->create(['first_name' => 'Gia', 'last_name' => 'Guardian', 'birth_date' => '1980-01-01']);
        $child = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Guardian', 'birth_date' => now()->subYears(9)->toDateString()]);
        $child->guardians()->attach($guardian->id);
        $user = self::loginAddress($guardian->id, 'gia@example.org');
        $this->assertStringEndsWith('/portal/children/'.$child->public_id.'/forms/'.$form->id, route('portal.form.edit', [$child->public_id, $form->id]));
        $this->actingAs($user)->get('/portal/children/'.$child->public_id.'/forms/'.$form->id)->assertOk();
        // The internal name no longer works and is not forwarded.
        $this->get('/portal/children/'.$child->public_id.'/forms/safety_sheet')->assertNotFound();
        $this->get('/portal/children/'.$child->public_id)->assertOk()->assertSeeHtml('/forms/'.$form->id)->assertDontSeeHtml('/forms/safety_sheet');
    }
}

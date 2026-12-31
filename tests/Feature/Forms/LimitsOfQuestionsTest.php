<?php

namespace Tests\Feature\Forms;

use App\Filament\Resources\Forms\Pages\CreateForm;
use App\Filament\Resources\Forms\Pages\EditForm;
use App\Models\Form;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The smallest and the largest value of a question stay when the form is saved, for numbers as for dates. */
class LimitsOfQuestionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($person->id, 'admin@example.org'));
    }

    public function test_saving_a_form_keeps_the_limits_of_a_number(): void
    {
        $form = $this->form();
        $number = $form->fields()->create(['key' => 'height', 'type' => 'number', 'label' => 'Height', 'options' => ['min' => '20', 'max' => '220.5'], 'sort' => 1]);
        $zero = $form->fields()->create(['key' => 'zero', 'type' => 'number', 'label' => 'Zero', 'options' => ['min' => 0], 'sort' => 2]);
        $text = $form->fields()->create(['key' => 'word', 'type' => 'text', 'label' => 'Word', 'options' => ['multiline' => true], 'sort' => 3]);
        $this->rename($form);

        $this->assertEquals(['min' => 20, 'max' => 220.5], $number->refresh()->options);
        $this->assertEquals(['min' => 0], $zero->refresh()->options);
        $this->assertEquals(['multiline' => true], $text->refresh()->options);
    }

    public function test_a_form_with_the_limits_of_a_date_can_be_saved_and_keeps_them(): void
    {
        $form = $this->form();
        $date = $form->fields()->create(['key' => 'since', 'type' => 'date', 'label' => 'Since', 'options' => ['min' => '2020-01-01', 'max' => '2030-12-31'], 'sort' => 1]);
        $this->rename($form);

        $this->assertEquals(['min' => '2020-01-01', 'max' => '2030-12-31'], $date->refresh()->options);
    }

    private function form(): Form
    {
        return Form::query()->create(['key' => 'size', 'name' => 'Size', 'kind' => 'person', 'active' => true]);
    }

    /** Saves the form with another name and nothing else changed. */
    private function rename(Form $form): void
    {
        Livewire::test(EditForm::class, ['record' => $form->getRouteKey()])->set('data.name', 'Sizes')->call('save')->assertHasNoFormErrors();
        $this->assertSame('Sizes', $form->refresh()->name);
    }

    public function test_limits_are_entered_changed_and_go_with_the_type(): void
    {
        Livewire::test(CreateForm::class)->fillForm(['name' => 'Size', 'kind' => 'person', 'fields' => [
            ['type' => 'number', 'label' => 'Height', 'options' => ['min_number' => '20', 'max_number' => '220']],
            ['type' => 'date', 'label' => 'Since', 'options' => ['min_date' => '2020-01-01']],
        ]])->call('create')->assertHasNoFormErrors();
        $form = Form::query()->where('name', 'Size')->sole();
        [$number, $date] = [$form->fields()->where('type', 'number')->sole(), $form->fields()->where('type', 'date')->sole()];
        $this->assertEquals(['min' => 20, 'max' => 220], $number->options);
        $this->assertEquals(['min' => '2020-01-01'], $date->options);

        $path = 'data.fields.record-'.$number->id;
        Livewire::test(EditForm::class, ['record' => $form->getRouteKey()])->assertSet($path.'.options.min_number', 20)
            ->set($path.'.options.min_number', '30')->set('data.fields.record-'.$date->id.'.options.min_date', '')->call('save')->assertHasNoFormErrors();
        $this->assertEquals(['min' => 30, 'max' => 220], $number->refresh()->options);
        $this->assertNull($date->refresh()->options);

        // Of another type now: a limit of 30 means nothing for a date.
        Livewire::test(EditForm::class, ['record' => $form->getRouteKey()])->set($path.'.type', 'date')->call('save')->assertHasNoFormErrors();
        $this->assertNull($number->refresh()->options);
    }
}

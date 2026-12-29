<?php

namespace Tests\Feature\Portal;

use App\Models\Event;
use App\Models\FieldChoice;
use App\Models\Form;
use App\Models\FormField;
use App\Models\FormResponse;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PublicForm;
use App\Models\PublicSubmission;
use App\Models\RegistrationAnswer;
use App\Support\Forms\Forms;
use App\Support\Install\Defaults;
use App\Support\People\Guardianships;
use App\Support\People\PersonFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Mail;
use Tests\Support\AnswersChoices;
use Tests\TestCase;

/**
 * Choices on the pages of the portal and the public forms, sent as a browser sends them – the ids as text, the texts beside them –, with and
 * without JavaScript.
 */
class ChoicesOnPagesTest extends TestCase
{
    use AnswersChoices;
    use RefreshDatabase;

    private Form $healthForm;

    private Person $kim;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        PersonField::query()->delete();
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->healthForm = Form::query()->where('key', 'health_form')->with('fields')->firstOrFail();
        $guardian = Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Ash', 'birth_date' => '1985-05-05']);
        $this->kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => now()->subYears(9)->toDateString()]);
        app(Guardianships::class)->add($this->kim, $guardian, 'test');
        $this->actingAs(self::loginAddress($guardian->id, 'robin@example.org'));
        $this->url = '/portal/children/'.$this->kim->public_id.'/forms/'.$this->healthForm->id;
    }

    private function field(string $key): FormField
    {
        return FormField::query()->where('form_id', $this->healthForm->id)->where('key', $key)->sole();
    }

    /** The id of a choice as the page sends it. */
    private function id(string $key, string $label): string
    {
        return (string) self::chosen($this->field($key), $label)['option'];
    }

    /** @return array<string, mixed> what the browser sends for a form with nothing to report */
    private function page(): array
    {
        return ['diet' => $this->id('diet', 'No restrictions'), 'intolerances' => $this->id('intolerances', 'None'), 'allergies' => $this->id('allergies', 'None'), 'medical_needs' => $this->id('medical_needs', 'None'),
            'tetanus' => '2024', 'tbe' => 'choice-'.$this->id('tbe', 'No'), 'swimmer' => $this->id('swimmer', 'Yes'), 'photos_internal' => 'yes', 'photos_public' => 'no'];
    }

    private function stored(string $key): mixed
    {
        return app(Forms::class)->current($this->healthForm, $this->kim)?->values[$key] ?? null;
    }

    public function test_a_question_is_a_group_with_its_choices_and_the_text_belongs_to_its_choice(): void
    {
        $yes = $this->id('allergies', 'Yes, namely:');
        $html = (string) $this->get($this->url)->assertOk()->getContent();
        $group = preg_match('~<fieldset role="radiogroup" aria-describedby="f_allergies-help f_allergies-error"\s+aria-required="true"\s*>.*?</fieldset>~s', $html, $match) === 1 ? $match[0] : $this->fail('no group for the question');
        $this->assertMatchesRegularExpression('~<legend[^>]*>Known allergies~', $group);
        $this->assertStringContainsString('<input type="radio" name="values[allergies]" value="'.$yes.'"', $group);
        $this->assertStringContainsString('name="texts[allergies]['.$yes.']"', $group);
        $this->assertStringContainsString('aria-label="Known allergies: Text for &quot;Yes, namely:&quot;"', $group);
        $this->assertStringContainsString('<p id="f_allergies-error"', $group);
        $this->assertStringNotContainsString('No answer', $group, 'a required question cannot be left empty');
        $this->assertDoesNotMatchRegularExpression('~<textarea[^>]*(hidden|disabled)~', $html, 'without JavaScript every text can be written');

        // Up to five choices stand open, more are a list; what may stay empty can be taken back.
        $this->assertStringNotContainsString('<select id="f_diet"', $html);
        $this->field('diet')->update(['choices' => ['No restrictions', 'Vegetarian', 'Vegan', 'Halal', 'Kosher', ['label' => 'Other, namely:', 'with_text' => true]], 'required' => false]);
        $html = (string) $this->get($this->url)->getContent();
        $this->assertStringContainsString('<select id="f_diet" name="values[diet]"', $html);
        $this->assertMatchesRegularExpression('~<label for="f_diet_\d+"[^>]*>Other, namely:</label>~', $html, 'the text below a list has a label of its own');
        $this->field('swimmer')->update(['required' => false]);
        $this->assertStringContainsString('<span>No answer</span>', (string) $this->get($this->url)->getContent());
    }

    public function test_the_page_stores_ids_with_their_texts_and_shows_them_again(): void
    {
        $yes = $this->id('allergies', 'Yes, namely:');
        $this->post($this->url, ['values' => ['allergies' => $yes] + $this->page(), 'texts' => ['allergies' => [$yes => " Nuts\nand milk "]]])->assertSessionHasNoErrors();
        $this->assertSame(['option' => (int) $yes, 'text' => "Nuts\nand milk"], $this->stored('allergies'));
        $this->assertSame([['year' => 2024], self::chosen($this->field('tbe'), 'No')], [$this->stored('tetanus'), $this->stored('tbe')]);
        $html = (string) $this->get($this->url)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('~value="'.$yes.'"\s+checked~', $html);
        $this->assertStringContainsString("Nuts\nand milk</textarea>", $html);

        // Sent again as it was: confirmed unchanged.
        $this->post($this->url, ['values' => ['allergies' => $yes] + $this->page(), 'texts' => ['allergies' => [$yes => "Nuts\nand milk"]]])->assertSessionHasNoErrors();
        $this->assertSame([], FormResponse::query()->latest('id')->firstOrFail()->changed_keys);
    }

    public function test_without_javascript_a_text_without_its_choice_is_asked_about_and_not_lost(): void
    {
        $yes = $this->id('allergies', 'Yes, namely:');
        $send = fn (array $values, array $texts) => $this->from($this->url)->post($this->url, ['values' => $values + $this->page(), 'texts' => $texts]);
        // "None" is chosen, but the text field beside "Yes" – always there without JavaScript – has something in it.
        $this->followingRedirects();
        $html = (string) $send([], ['allergies' => [$yes => 'Nuts']])->assertOk()->getContent();
        $this->assertSame(0, FormResponse::query()->count());
        $this->assertStringContainsString('data-field-error>You have entered a text without choosing what it belongs to. Please choose it, or empty the text.</p>', $html);
        $this->assertStringContainsString('Nuts</textarea>', $html, 'what was written is still there');
        $this->assertMatchesRegularExpression('~data-form-errors>.*<a [^>]*href="#q_allergies">Known allergies</a>~s', $html, 'the top of the page says where');
        $this->assertStringContainsString('<div id="q_allergies"', $html);
        $this->assertMatchesRegularExpression('~value="'.$this->id('allergies', 'None').'"\s+checked~', $html);
        $this->assertMatchesRegularExpression('~<fieldset role="radiogroup"[^>]*aria-invalid="true"[^>]*>\s*<legend[^>]*>Known allergies~', $html);

        // Chosen without a text, and nothing chosen at all: the message stands at the question, with its name.
        $send(['allergies' => $yes], [])->assertSessionHasErrors(['values.allergies' => 'Please add the text for "Yes, namely:".']);
        $send(['allergies' => null], [])->assertSessionHasErrors(['values.allergies' => 'The Known allergies field is required.']);
        // A choice that asks for no text any more (changed while the page was open): said, and what was written is still there to empty or move.
        $vegan = $this->id('diet', 'Vegan');
        $this->followingRedirects();
        $html = (string) $send(['diet' => $vegan], ['diet' => [$vegan => 'No eggs']])->assertSee('"Vegan" has no text field.')->getContent();
        $this->assertMatchesRegularExpression('~name="texts\[diet\]\['.$vegan.'\]"[^>]*>No eggs</textarea>~', $html);
        $send(['diet' => $vegan], ['diet' => [$vegan => '', '999999' => 'no choice of this question']])->assertSessionHasNoErrors();
        $this->assertSame(['option' => (int) $vegan], $this->stored('diet'));
    }

    public function test_several_choices_and_the_order_they_are_ticked_in(): void
    {
        $diet = $this->field('diet');
        $diet->update(['options' => ['multiple' => true]]);
        [$vegan, $other] = [$this->id('diet', 'Vegan'), $this->id('diet', 'Other, namely:')];
        $this->get($this->url)->assertSeeHtml('<fieldset role="group"')->assertSeeHtml('<input type="checkbox" name="values[diet][]" value="'.$vegan.'"');
        $this->post($this->url, ['values' => ['diet' => [$other, $vegan]] + $this->page(), 'texts' => ['diet' => [$other => 'No mushrooms']]])->assertSessionHasNoErrors();
        $this->assertSame([self::chosen($diet, 'Vegan'), self::chosen($diet, 'Other, namely:', 'No mushrooms')], $this->stored('diet'));
        $this->post($this->url, ['values' => array_diff_key($this->page(), ['diet' => 1])])->assertSessionHasErrors('values.diet'); // nothing ticked
    }

    public function test_a_choice_that_is_no_longer_offered_is_shown_only_to_who_has_it(): void
    {
        $vegan = $this->id('diet', 'Vegan');
        $this->post($this->url, ['values' => ['diet' => $vegan] + $this->page()])->assertSessionHasNoErrors();
        $this->field('diet')->update(['choices' => ['No restrictions', 'Vegetarian']]);
        $this->get($this->url)->assertSee('Vegan (no longer offered)')->assertDontSee('No pork');
        $this->post($this->url, ['values' => ['diet' => $vegan] + $this->page()])->assertSessionHasNoErrors();

        $lou = Person::factory()->create(['first_name' => 'Lou', 'last_name' => 'Ash', 'birth_date' => now()->subYears(8)->toDateString()]);
        $lou->guardians()->attach(Person::query()->where('first_name', 'Robin')->sole()->id);
        $url = '/portal/children/'.$lou->public_id.'/forms/'.$this->healthForm->id;
        $this->get($url)->assertDontSee('Vegan');
        $this->post($url, ['values' => ['diet' => $vegan] + $this->page()])->assertSessionHasErrors(['values.diet' => '"Vegan" is no longer offered. Please choose another one.']);

        // A choice without a text field by now keeps the text Kim wrote, and its field.
        $yes = $this->id('allergies', 'Yes, namely:');
        $this->post($this->url, ['values' => ['allergies' => $yes] + $this->page(), 'texts' => ['allergies' => [$yes => 'Nuts']]])->assertSessionHasNoErrors();
        FieldChoice::query()->whereKey((int) $yes)->update(['with_text' => false]);
        $this->get($this->url)->assertSeeHtml('name="texts[allergies]['.$yes.']"')->assertSee('Nuts');
        $this->get($url)->assertDontSeeHtml('name="texts[allergies]['.$yes.']"');
    }

    public function test_questions_of_a_registration_and_a_public_form(): void
    {
        Mail::fake();
        $questions = Form::query()->create(['kind' => 'registration', 'name' => 'Questions']);
        $diet = $questions->fields()->create(['key' => 'diet', 'label' => 'Diet', 'type' => 'choice', 'confidential' => true, 'required' => true, 'sort' => 1, 'choices' => [['label' => 'None', 'means_none' => true], ['label' => 'Yes, namely:', 'with_text' => true]]]);
        $event = Event::query()->create(['title' => 'Camp', 'starts_at' => now()->addMonth(), 'ends_at' => now()->addMonth()->addWeek(), 'status' => 'open']);
        $event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'registered_by' => 'guardian', 'registration_form_id' => $questions->id]);
        $event->roles()->create(['role_key' => 'guest', 'name' => 'Guest', 'registered_by' => 'self', 'registration_form_id' => $questions->id]);
        $yes = (string) self::chosen($diet, 'Yes, namely:')['option'];
        $this->post('/portal/children/'.$this->kim->public_id.'/register', ['event' => $event->public_id, 'role' => 'child', 'values' => ['diet' => $yes], 'texts' => ['diet' => [$yes => 'Coeliac disease']]])->assertSessionHasNoErrors();
        $answer = RegistrationAnswer::query()->sole();
        $this->assertSame([[], ['diet' => self::chosen($diet, 'Yes, namely:', 'Coeliac disease')]], [$answer->values, $answer->confidential], 'among the encrypted answers');
        $this->assertStringNotContainsString('Coeliac', (string) json_encode($answer->getRawOriginal()));

        PublicForm::query()->create(['slug' => 'camp', 'kind' => 'event', 'event_id' => $event->id, 'role_key' => 'guest', 'title' => 'Camp', 'active' => true, 'min_age' => 0]);
        $person = ['first_name' => 'Sam', 'last_name' => 'Doe', 'email' => 'sam@example.org', 'birth_date' => '1990-05-05', 'privacy' => '1'];
        $this->get('/f/camp')->assertOk()->assertSeeHtml('name="texts[diet]['.$yes.']"');
        // In a frame there is no session: the page comes back with everything in it.
        $this->post('/f/camp?embed=1', ['values' => ['diet' => (string) self::chosen($diet, 'None')['option']], 'texts' => ['diet' => [$yes => 'Nuts']]] + $person)->assertOk()
            ->assertSee('You have entered a text without choosing what it belongs to.')->assertSee('Nuts');
        $this->post('/f/camp', ['values' => ['diet' => $yes], 'texts' => ['diet' => [$yes => 'Nuts']]] + $person)->assertSessionHasNoErrors();
        $this->assertSame(self::chosen($diet, 'Yes, namely:', 'Nuts'), data_get(PublicSubmission::query()->sole()->data, 'values.diet'));
    }

    public function test_custom_fields_in_the_portal_have_the_same_choices(): void
    {
        $duties = PersonField::query()->create(['name' => 'Duties', 'type' => 'choice', 'multiple' => true, 'portal' => 'editable', 'help' => 'What you like to do', 'choices' => ['Kitchen', ['label' => 'Other, namely:', 'with_text' => true]]]);
        $size = PersonField::query()->create(['name' => 'Size', 'type' => 'choice', 'portal' => 'editable', 'required' => true, 'choices' => ['XS', 'S', 'M', 'L', 'XL', 'XXL']]);
        $id = fn (PersonField $field, string $label): string => (string) self::chosen($field, $label)['option'];
        $page = $this->get('/portal/children/'.$this->kim->public_id)->assertOk()->assertSeeHtml('<select id="pf_'.$size->id.'" name="fields['.$size->id.']"');
        $this->assertMatchesRegularExpression('~<fieldset role="group" aria-describedby="pf_'.$duties->id.'-help pf_'.$duties->id.'-error"~', (string) $page->getContent());
        $save = '/portal/people/'.$this->kim->public_id.'/fields';
        $this->followingRedirects()->from('/portal/children/'.$this->kim->public_id)->post($save, ['fields' => [$duties->id => [$id($duties, 'Other, namely:')], $size->id => ''], 'field_texts' => [$duties->id => [$id($duties, 'Other, namely:') => 'Music']]])
            ->assertSee('Music')->assertSeeHtml('data-field-error>Size: Please fill in this field.</p>');
        $this->post($save, ['fields' => [$duties->id => [$id($duties, 'Other, namely:'), $id($duties, 'Kitchen')], $size->id => $id($size, 'M')], 'field_texts' => [$duties->id => [$id($duties, 'Other, namely:') => 'Music']]])->assertSessionHasNoErrors();
        $values = app(PersonFields::class)->values($this->kim);
        $this->assertSame(['Kitchen; Other, namely: Music', 'M'], [PersonFields::display($duties, $values[$duties->id]), PersonFields::display($size, $values[$size->id])]);
        $this->post($save, ['fields' => [$duties->id => '', $size->id => $id($size, 'M')]])->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey($duties->id, app(PersonFields::class)->values($this->kim), 'nothing ticked: empty');
    }
}

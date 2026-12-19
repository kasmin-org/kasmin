<?php

namespace Tests\Feature\People;

use App\Filament\Resources\Groups\Pages\CreateGroup;
use App\Filament\Resources\People\Pages\EditPerson;
use App\Filament\Resources\People\Pages\ListPeople;
use App\Models\FieldChoice;
use App\Models\Group;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\Role;
use App\Support\Import\PeopleImporter;
use App\Support\Install\Defaults;
use App\Support\Mail\Placeholders;
use App\Support\People\Duplicates;
use App\Support\People\GroupMembers;
use App\Support\People\PersonFields;
use App\Support\People\RuleText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\AnswersChoices;
use Tests\TestCase;

/**
 * N11 (47): choices of custom fields wherever people are – rules of groups, filters, sorting, the person page, mails, import and merging. The id is stored, the label is shown.
 */
class ChoicesInRulesAndListsTest extends TestCase
{
    use AnswersChoices;
    use RefreshDatabase;

    private PersonField $rank;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        PersonField::query()->delete();
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->rank = PersonField::query()->create(['name' => 'Rank', 'type' => 'choice', 'choices' => ['Sergeant', 'Corporal', 'Private', ['label' => 'Other, namely:', 'with_text' => true]]]);
    }

    private function person(string $name, mixed $rank = null): Person
    {
        $person = Person::factory()->create(['first_name' => $name, 'last_name' => 'Doe', 'birth_date' => '1990-01-01']);
        app(PersonFields::class)->setMany($person, [$this->rank->id => $rank]);

        return $person;
    }

    private function admin(): Person
    {
        $person = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);

        return self::loginAddress($person->id, 'admin@example.org');
    }

    /** @param  array<string, mixed>  $rule */
    private function rule(array $rule): Group
    {
        return new Group(['name' => 'X', 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => [$rule + ['field' => 'person_field', 'person_field' => $this->rank->id, 'op' => 'equals']]]]);
    }

    /** @return list<string> */
    private static function members(Group $group): array
    {
        return array_values(Person::query()->whereIn('id', app(GroupMembers::class)->matching($group))->orderBy('first_name')->get()->map(fn (Person $p): string => $p->first_name)->all());
    }

    public function test_a_rule_holds_the_id_and_follows_a_new_label(): void
    {
        $this->person('Ann', 'Corporal');
        $this->person('Ben', 'Private');
        $this->person('Cid');
        $corporal = self::chosen($this->rank, 'Corporal')['option'];
        $rule = $this->rule(['field_value' => $corporal]);
        $this->assertSame([['Ann'], '"Rank" is "Corporal"'], [self::members($rule), RuleText::sentence($rule->filter ?? [])]);
        $this->rank->update(['choices' => ['Sergeant', ['id' => $corporal, 'label' => 'Lance corporal'], 'Private', 'Other, namely:']]);
        $this->app->forgetInstance(GroupMembers::class);
        $this->assertSame([['Ann'], '"Rank" is "Lance corporal"'], [self::members($rule), RuleText::sentence($rule->filter ?? [])]);

        // No longer offered: who has it still fits.
        $this->rank->update(['choices' => ['Sergeant', 'Private']]);
        $this->assertSame(['Ann'], self::members($rule));
        // Deleted: nobody fits, also not turned round – otherwise deleting a choice would put everybody into the group.
        $sergeant = $this->rule(['field_value' => self::chosen($this->rank, 'Sergeant')['option']]);
        $not = $this->rule(['field_value' => self::chosen($this->rank, 'Sergeant')['option'], 'not' => true]);
        $this->assertSame(['Ann', 'Ben', 'Cid'], array_values(array_intersect(self::members($not), ['Ann', 'Ben', 'Cid'])));
        $this->rank->update(['choices' => ['Private']]);
        $this->assertSame([[], []], [self::members($sergeant), self::members($not)]);
        $this->assertSame('"Rank" is a choice that no longer exists (fits nobody)', RuleText::sentence($sergeant->filter ?? []));
    }

    /** @param  Testable<covariant Component>  $page */
    private static function firstRule(Testable $page): string
    {
        $rows = $page->get('data.filter.rules');
        self::assertIsArray($rows);

        return 'data.filter.rules.'.array_keys($rows)[0];
    }

    public function test_the_rule_editor_offers_the_choices_and_stores_the_id(): void
    {
        $this->person('Ann', 'Corporal');
        $this->actingAs($this->admin());
        $page = Livewire::test(CreateGroup::class)->fillForm(['name' => 'Corporals', 'kind' => 'dynamic']);
        $rule = self::firstRule($page);
        $corporal = self::chosen($this->rank, 'Corporal')['option'];
        $page->set($rule.'.field', 'person_field')->set($rule.'.person_field', $this->rank->id)->set($rule.'.op', 'equals')
            ->set($rule.'.field_value', 999999)->call('create')->assertHasErrors([$rule.'.field_value']);
        $page->set($rule.'.field_value', (string) $corporal)->assertSee('"Rank" is "Corporal"')->assertSee('One person fits at the moment.')->call('create')->assertHasNoErrors();
        $group = Group::query()->where('name', 'Corporals')->sole();
        $this->assertEquals([['field' => 'person_field', 'person_field' => $this->rank->id, 'op' => 'equals', 'field_value' => $corporal]], $group->filter['rules'] ?? null);
        $this->assertSame(['Ann'], $group->people()->pluck('first_name')->all());
    }

    public function test_the_list_of_people_filters_by_choice_and_sorts_in_the_order_of_the_choices(): void
    {
        $this->actingAs($this->admin());
        [$ann, $ben, $cid, $dan] = [$this->person('Ann', 'Private'), $this->person('Ben', 'Sergeant'), $this->person('Cid', 'Corporal'), $this->person('Dan', ['option' => 'Other, namely:', 'text' => 'Cook'])];
        $column = 'person_field_'.$this->rank->id;
        $filter = fn (string $label): array => ['r' => ['type' => $column, 'data' => ['operator' => 'is', 'settings' => ['values' => [self::chosen($this->rank, $label)['option']]]]]];
        Livewire::test(ListPeople::class)->set('tableFilters.queryBuilder.rules', $filter('Corporal'))->assertCanSeeTableRecords([$cid])->assertCanNotSeeTableRecords([$ann, $ben, $dan]);
        $list = Livewire::test(ListPeople::class)->removeTableFilters()->toggleAllTableColumns();
        $list->assertTableColumnStateSet($column, 'Other, namely: Cook', $dan)->sortTable($column)->assertCanSeeTableRecords([$ben, $cid, $ann, $dan], inOrder: true);
        $list->sortTable($column, 'desc')->assertCanSeeTableRecords([$dan, $ann, $cid, $ben], inOrder: true);
        $content = data_get($list->callAction('export_csv')->effects, 'download.content'); // @phpstan-ignore property.notFound
        $this->assertStringContainsString('Other, namely: Cook', (string) base64_decode(is_string($content) ? $content : '', true));
        // Another order of the choices is another order of the list.
        $this->rank->update(['choices' => ['Private', 'Other, namely:', 'Corporal', 'Sergeant']]);
        Livewire::test(ListPeople::class)->toggleAllTableColumns()->sortTable($column, 'asc')->assertCanSeeTableRecords([$ann, $dan, $cid, $ben], inOrder: true);
    }

    public function test_the_person_page_asks_for_the_text_of_a_choice(): void
    {
        $this->actingAs($this->admin());
        $ann = $this->person('Ann', 'Private');
        $this->rank->update(['choices' => ['Sergeant', 'Corporal', 'Other, namely:']]); // "Private" is only kept for Ann
        $other = self::chosen($this->rank, 'Other, namely:')['option'];
        [$field, $text] = ['data.person_fields.f'.$this->rank->id, 'person_fields.t'.$this->rank->id.'.'.$other];
        $page = Livewire::test(EditPerson::class, ['record' => $ann->getRouteKey()])->assertSee('Private (no longer offered)')->assertFormFieldIsHidden($text);
        $page->call('save')->assertHasNoFormErrors();
        $page->set($field, (string) $other)->assertFormFieldIsVisible($text)->call('save')->assertHasFormErrors([$text => 'required']);
        $page->set('data.'.$text, 'Cook')->call('save')->assertHasNoFormErrors();
        $this->assertSame(self::chosen($this->rank, 'Other, namely:', 'Cook'), app(PersonFields::class)->values($ann)[$this->rank->id]);
        Livewire::test(EditPerson::class, ['record' => $ann->getRouteKey()])->assertSet($field, $other)->assertSet('data.'.$text, 'Cook')->set($field, null)->call('save')->assertHasNoFormErrors();
        $this->assertSame([], app(PersonFields::class)->values($ann));
        $this->assertSame('Rank: Other, namely: Cook', 'Rank: '.PersonFields::display($this->rank, self::chosen($this->rank, 'Other, namely:', 'Cook')));
    }

    public function test_mails_say_the_label(): void
    {
        $ann = $this->person('Ann', self::chosen($this->rank, 'Other, namely:', 'Cook'));
        $this->assertSame('Other, namely: Cook', data_get(app(Placeholders::class)->for($ann, 'en'), 'recipient.fields.rank'));
    }

    public function test_an_exported_list_can_be_imported_again_also_with_a_choice_that_is_no_longer_offered(): void
    {
        $importer = app(PeopleImporter::class);
        $row = fn (string $rank, string $id = '1', string $name = 'Ann'): array => ['source_id' => $id, 'first_name' => $name, 'last_name' => 'Doe', 'field:Rank' => $rank];
        $importer->import([$row('Private'), $row('other, namely: Cook', '2', 'Ben')], 'old');
        $ann = Person::query()->where('first_name', 'Ann')->sole();
        $ben = Person::query()->where('first_name', 'Ben')->sole();
        $value = fn (Person $p): string => PersonFields::display($this->rank->refresh(), app(PersonFields::class)->values($p)[$this->rank->id] ?? null);
        $this->assertSame(['Private', 'Other, namely: Cook'], [$value($ann), $value($ben)]);

        $this->rank->update(['choices' => ['Sergeant', 'Corporal', 'Other, namely:']]);
        $plan = app(PeopleImporter::class)->plan([$row('Private'), $row('Private', '3', 'Cid'), $row((string) self::chosen($this->rank, 'Corporal')['option'], '4', 'Dan')], 'old');
        $this->assertSame(['update', 'error', 'error'], array_column($plan['rows'], 'action'), 'Ann has it already; nobody gets it new; a number in a table is no id');
        $this->travel(1)->minutes();
        $batch = app(PeopleImporter::class)->import([$row('Sergeant')], 'old');
        $this->assertSame('Sergeant', $value($ann));

        // Taken back after "Private" was deleted (nobody had it any more): the rest is restored, the value cannot come back.
        $this->rank->update(['choices' => ['Sergeant', 'Corporal', 'Other, namely:']]);
        $this->assertSame(0, FieldChoice::query()->where('label', 'Private')->count());
        $this->travel(1)->minutes();
        app(PeopleImporter::class)->rollback($batch->refresh());
        $this->assertSame('', $value($ann));
    }

    public function test_merging_keeps_each_choice_once(): void
    {
        $this->rank->update(['multiple' => true]);
        $keep = $this->person('Kim', ['Corporal', ['option' => 'Other, namely:', 'text' => 'Cook']]);
        $duplicate = $this->person('Kim', ['Private', ['option' => 'Other, namely:', 'text' => 'Driver']]);
        app(Duplicates::class)->merge($keep, $duplicate);
        $this->assertSame('Corporal; Private; Other, namely: Cook', PersonFields::display($this->rank, app(PersonFields::class)->values($keep)[$this->rank->id]));
    }
}

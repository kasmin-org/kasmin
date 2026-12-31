<?php

namespace Tests\Feature\System;

use App\Filament\Pages\GlobalSettingsPage;
use App\Filament\Resources\ApiTokens\Pages\ListApiTokens;
use App\Filament\Resources\Automations\Pages\EditAutomation;
use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\Forms\Pages\EditForm;
use App\Filament\Resources\Organisations\Pages\ManageOrganisations;
use App\Filament\Resources\People\Pages\EditPerson;
use App\Filament\Resources\People\Pages\ViewPerson;
use App\Filament\Resources\People\RelationManagers\EmergencyContactsRelationManager;
use App\Filament\Resources\People\RelationManagers\RolesRelationManager;
use App\Filament\Support\FieldChecks;
use App\Models\Automation;
use App\Models\Event;
use App\Models\Form;
use App\Models\Group;
use App\Models\MailAccount;
use App\Models\Organisation;
use App\Models\Person;
use App\Models\Role;
use App\Models\Webhook;
use App\Support\Demo\DemoData;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\TextInput;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Pages\Page;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\ListRecords;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Resources\Resource;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\Livewire;
use ReflectionClass;
use Tests\TestCase;

/**
 * Every field of the administration is checked when it is left (FieldChecks, CheckOnBlur). The first tests walk through all pages, tables, lists of
 * records and dialogs that open with the content of the demo, and through the source of the others: a new field that misses the check fails here by name.
 */
class FieldChecksTest extends TestCase
{
    use RefreshDatabase;

    /** What only saving finds out, with the reason; the last part of the name of the field. */
    private const array SAID_WHEN_SAVED = [
        'name' => 'whether the name is taken', 'label' => 'whether the name is taken', 'slug' => 'whether the address is taken; the page shows it below the field while it is typed',
        'status' => 'what may follow the status it has', 'currency' => 'whether there are amounts already', 'type' => 'who may choose it', 'smtp_encryption' => 'one of the list', 'source' => 'fits the trigger',
        'subject' => 'the placeholders', 'html_source' => 'the placeholders', 'header_text' => 'the placeholders', 'footer_text' => 'the placeholders', 'sender_text' => 'the placeholders', 'content' => 'the placeholders', 'value' => 'the placeholders',
        'member_discount_cents' => 'the prices of the other roles', 'f*' => 'whether another person has the value (own fields)', 'number_format' => 'the placeholders',
        'min' => 'one of the two limits is needed', 'max' => 'one of the two limits is needed', 'confirm' => 'the word that is asked for', 'retention_confirmation' => 'the sentence that is asked for',
        'reason' => 'only with a price', 'fee_interval' => 'whether an event uses the fee', 'on' => 'the open periods',
    ];

    /** Names of fields of a kind everybody recognises => the check they need. */
    private const array KINDS = ['phone|mobile|tel' => 'phone', '(?<!by_)e?mail|mail_test_address|from_address|reply_to' => 'email', 'iban' => 'iban', 'bic' => 'bic', 'url|website|webling_url' => 'url', 'postal_code' => 'regex', '.*_time|time' => 'regex'];

    /** @var array<string, Field> page and path => field */
    private array $fields = [];

    /** @var list<array{0: string, 1: Schema}> page and form */
    private array $schemas = [];

    private Person $person;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('de');
        app()->setLocale('de');
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->person = self::loginAddress($person->id, 'admin@example.org');
    }

    public function test_every_field_of_every_page_is_checked_when_it_is_left(): void
    {
        $this->walk();
        $this->assertGreaterThan(500, count($this->fields));
        $missing = [];
        foreach ($this->fields as $where => $field) {
            if (! FieldChecks::typed($field) || $field->isDisabled()) {
                continue;
            }
            $attributes = $field->getExtraFieldWrapperAttributes();
            $name = Str::afterLast($field->getName(), '.');
            $left = isset($attributes['data-asks-server']) ? [] : FieldChecks::onlyOnTheServer($field);
            if ($left !== [] && array_filter(array_keys(self::SAID_WHEN_SAVED), fn (string $known): bool => Str::is($known, $name)) === []) {
                $missing[] = $where.': '.implode(', ', $left).' is checked neither in the browser (BrowserCheck) nor with CheckOnBlur';
            }
            if (FieldChecks::of($field) !== null && ! isset($attributes['data-check'])) {
                $missing[] = $where.': extraFieldWrapperAttributes() without merge: true takes the checks away';
            }
            if ($field->getRegexPattern() !== null && (! $field instanceof TextInput || ! $field->isTel()) && ! isset($field->getValidationMessages()['regex'])) {
                $missing[] = $where.': regex() needs validationMessages() that say what is expected';
            }
            $checks = array_column(FieldChecks::of($field)['r'] ?? [], 0);
            foreach (self::KINDS as $names => $check) {
                if ($field instanceof TextInput && ! $field->isPassword() && ! $field->isNumeric() && preg_match('/^(?:.*_)?(?:'.$names.')$/', $name) === 1 && ! in_array($check, $checks, true)) {
                    $missing[] = $where.': the name says "'.$check.'", the field does not check it';
                }
            }
            $shown = FieldChecks::name($field);
            if ($shown !== lcfirst($shown) && $field->getValidationAttribute() === lcfirst($shown)) {
                $missing[] = $where.': messages write its name in small letters';
            }
        }
        $this->assertSame([], array_values(array_unique($missing)));

        // A number and a date under one name read each other's values: what is stored is lost (Filament converts it once per name).
        $kinds = [];
        foreach ($this->schemas as [$where, $schema]) {
            foreach ($schema->getFlatComponents(withHidden: true) as $component) {
                if ($component instanceof Field && FieldChecks::typed($component)) {
                    $kind = $component instanceof DateTimePicker ? 'date' : ($component instanceof TextInput && ($component->isNumeric() || $component->isInteger()) ? 'number' : 'text');
                    $kinds[$where.' '.$component->getStatePath()][$kind] = true;
                }
            }
        }
        $this->assertSame([], array_keys(array_filter($kinds, fn (array $of): bool => count($of) > 1)));
    }

    /** Dialogs that did not open in the walk are declared the same way: what the walk checks on the field is looked up in the source here. */
    public function test_the_source_of_every_field_declares_its_kind(): void
    {
        $missing = [];
        $declared = ['phone' => '->tel()', 'email' => '->email()', 'iban' => 'new IbanNumber', 'bic' => 'new BicCode', 'url' => '->url()|new PublicAddress|->regex(BlockTypes::URL)', 'regex' => '->regex(|new TimeOfDay('];
        $count = 0;
        foreach (File::allFiles(app_path('Filament')) as $file) {
            foreach (array_slice(explode('TextInput::make(', $file->getContents()), 1) as $chain) {
                $count++;
                // Up to the next field or the end of the list it stands in.
                $chain = preg_replace('/(?:[A-Z]\w+::make\(|\n\s*\]\)).*$/s', '', $chain) ?? '';
                if (preg_match("/^'([\\w.]+)'\\)/", $chain, $match) !== 1 || str_contains($chain, '->password()')) {
                    continue;
                }
                $name = Str::afterLast($match[1], '.');
                foreach (self::KINDS as $names => $check) {
                    if (preg_match('/^(?:.*_)?(?:'.$names.')$/', $name) === 1 && ! Str::contains($chain, explode('|', $declared[$check]))) {
                        $missing[] = $file->getRelativePathname().': '.$match[1].' without '.$declared[$check];
                    }
                }
            }
            if (preg_match('/->extraFieldWrapperAttributes\((?!.*merge: true)/', $file->getContents()) === 1) {
                $missing[] = $file->getRelativePathname().': extraFieldWrapperAttributes() without merge: true';
            }
        }
        $this->assertGreaterThan(200, $count);
        $this->assertSame([], $missing);
    }

    public function test_every_dialog_names_its_record_in_the_language_of_the_page(): void
    {
        $wrong = [];
        foreach ($this->resources() as $resource) {
            if ($resource::getModelLabel() === str_replace('-', ' ', Str::kebab(class_basename($resource::getModel())))) { // Filament's own, from the name of the class
                $wrong[] = $resource;
            }
            foreach ($this->relations($resource) as $relation) {
                $source = (string) file_get_contents((string) (new ReflectionClass($relation))->getFileName());
                if (! str_contains($source, '->modelLabel(') || ! str_contains($source, '->pluralModelLabel(')) {
                    $wrong[] = $relation;
                }
            }
        }
        $this->assertSame([], $wrong);

        $this->actingAs($this->person);
        Livewire::test(RolesRelationManager::class, ['ownerRecord' => $this->person, 'pageClass' => ViewPerson::class])->mountTableAction('create')
            ->assertMountedActionModalSee('Rolle zuweisen')->assertMountedActionModalDontSee('Role Assignment')->assertMountedActionModalDontSee('role assignment');
    }

    public function test_the_checks_stand_at_the_field(): void
    {
        $this->actingAs($this->person);
        $check = 'data-check="'.e((string) json_encode(['n' => 'Name', 'p' => 'mountedActions.0.data.name', 'r' => [['required']]])).'"';
        Livewire::test(ListApiTokens::class)->mountAction('create')->assertMountedActionModalSeeHtml($check);
        $this->assertStringContainsString('data-texts="', $this->get('/admin/api-tokens')->assertOk()->content());
    }

    public function test_names_in_messages_are_written_as_the_page_shows_them(): void
    {
        $this->actingAs($this->person);
        $page = Livewire::test(ManageOrganisations::class)->mountAction('create')->setActionData(['name' => '', 'email' => 'eva@x', 'bic' => 'GIBA', 'iban' => 'AT61'])->callMountedAction();
        $errors = $page->errors();
        $this->assertInstanceOf(MessageBag::class, $errors);
        $this->assertSame('Das Feld Name ist ein Pflichtfeld.', $errors->first('mountedActions.0.data.name'));
        $this->assertSame(__('public.email_invalid'), $errors->first('mountedActions.0.data.email'));
        $this->assertSame([__('check.bic'), __('check.iban')], [$errors->first('mountedActions.0.data.bic'), $errors->first('mountedActions.0.data.iban')]);
    }

    /** What was stored before a rule came is only complained about when somebody changes this very field. */
    public function test_a_stored_value_never_keeps_the_rest_from_being_saved(): void
    {
        $this->actingAs($this->person);
        $kim = Person::factory()->create();
        $kim->contactPoints()->create(['type' => 'phone', 'value' => '0664 123 (abends)']);
        Livewire::test(EditPerson::class, ['record' => $kim->getRouteKey()])->set('data.city', 'Graz')->call('save')->assertHasNoFormErrors();
        $this->assertSame(['Graz', '0664 123 (abends)'], [$kim->refresh()->city, $kim->mobile]);
        Livewire::test(EditPerson::class, ['record' => $kim->getRouteKey()])->set('data.mobile', '0664 123 (morgens)')->call('save')->assertHasFormErrors(['mobile']);
        Livewire::test(EditPerson::class, ['record' => $kim->getRouteKey()])->set('data.mobile', '')->call('save')->assertHasNoFormErrors();
        $this->assertNull($kim->fresh()?->mobile);

        $contact = $kim->emergencyContacts()->create(['name' => 'Oma', 'phone' => 'abends 0664', 'email' => 'oma@intranet', 'sort' => 1]);
        $manager = ['ownerRecord' => $kim, 'pageClass' => ViewPerson::class];
        Livewire::test(EmergencyContactsRelationManager::class, $manager)->callTableAction('edit', $contact, ['note' => 'Nachbarin'])->assertHasNoTableActionErrors();
        $this->assertSame(['Nachbarin', 'abends 0664', 'oma@intranet'], array_values($contact->refresh()->only(['note', 'phone', 'email'])));
        Livewire::test(EmergencyContactsRelationManager::class, $manager)->callTableAction('edit', $contact, ['phone' => 'morgens 0664'])->assertHasTableActionErrors(['phone']);
    }

    /** Stored the wrong way round before the rule came: said only when one of the two is changed. The browser knows the stored pair as well. */
    public function test_a_stored_pair_or_time_that_breaks_a_rule_keeps_nothing_from_being_saved(): void
    {
        $this->actingAs($this->person);
        $event = Event::query()->create(['title' => 'Lager', 'starts_at' => '2027-07-05 09:00', 'ends_at' => '2027-07-12 18:00', 'status' => 'draft']);
        $role = $event->roles()->create(['role_key' => 'kid', 'name' => 'Kind', 'kind' => 'participant', 'registered_by' => 'self', 'min_age' => 14, 'max_age' => 8]);
        $page = Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()])->assertSeeHtml(e('"@data.roles.record-'.$role->id.'.min_age"'))->assertSeeHtml(e(',[14,8]]'));
        $page->set('data.title', 'Sommerlager')->call('save')->assertHasNoFormErrors();
        $this->assertSame(['Sommerlager', 14, 8], [$event->refresh()->title, $role->refresh()->min_age, $role->max_age]);
        Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()])->set('data.roles.record-'.$role->id.'.min_age', '15')->call('save')->assertHasFormErrors(['roles.record-'.$role->id.'.max_age']);
        Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()])->set('data.roles.record-'.$role->id.'.max_age', '18')->call('save')->assertHasNoFormErrors();

        $form = Form::query()->create(['key' => 'size', 'name' => 'Größe', 'kind' => 'person', 'active' => true]);
        $number = $form->fields()->create(['key' => 'height', 'type' => 'number', 'label' => 'Größe', 'options' => ['min' => '200', 'max' => '20'], 'sort' => 1]);
        $date = $form->fields()->create(['key' => 'since', 'type' => 'date', 'label' => 'Seit', 'options' => ['min' => '2030-01-01', 'max' => '2020-01-01'], 'sort' => 2]);
        Livewire::test(EditForm::class, ['record' => $form->getRouteKey()])->set('data.name', 'Größen')->call('save')->assertHasNoFormErrors();
        $this->assertEquals([['min' => 200, 'max' => 20], ['min' => '2030-01-01', 'max' => '2020-01-01']], [$number->refresh()->options, $date->refresh()->options]);
        Livewire::test(EditForm::class, ['record' => $form->getRouteKey()])->set('data.fields.record-'.$number->id.'.options.max_number', '30')->set('data.fields.record-'.$date->id.'.options.max_date', '2021-01-01')
            ->call('save')->assertHasFormErrors(['fields.record-'.$number->id.'.options.max_number', 'fields.record-'.$date->id.'.options.max_date']);

        $automation = Automation::query()->create(['name' => 'Nachts', 'trigger' => 'daily', 'trigger_config' => ['time' => '24:00'], 'action' => 'payment_reminders', 'mode' => 'confirm', 'active' => false]);
        Livewire::test(EditAutomation::class, ['record' => $automation->getRouteKey()])->set('data.name', 'Mitternacht')->call('save')->assertHasNoFormErrors();
        $this->assertSame('Mitternacht', $automation->refresh()->name);
        Livewire::test(EditAutomation::class, ['record' => $automation->getRouteKey()])->set('data.trigger_config.time', '25:00')->call('save')->assertHasFormErrors(['trigger_config.time']);
    }

    /** What the server gets of a number nobody can read is refused, and what is stored stays; the browser does not even send it (field-check-admin.js). */
    public function test_an_unreadable_number_never_replaces_a_stored_one(): void
    {
        $this->actingAs($this->person);
        $event = Event::query()->create(['title' => 'Lager', 'starts_at' => '2027-07-05 09:00', 'ends_at' => '2027-07-12 18:00', 'status' => 'draft']);
        $role = $event->roles()->create(['role_key' => 'kid', 'name' => 'Kind', 'kind' => 'participant', 'registered_by' => 'self', 'capacity' => 20]);
        foreach (['3-0', '10 Tage', '1e999'] as $text) {
            Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()])->set('data.roles.record-'.$role->id.'.capacity', $text)->call('save')->assertHasFormErrors(['roles.record-'.$role->id.'.capacity']);
        }
        $this->assertSame(20, $role->refresh()->capacity);
        Settings::set('approval_days', '10');
        Livewire::test(GlobalSettingsPage::class)->set('data.approval_days', '10-14')->call('save')->assertHasFormErrors(['approval_days']);
        $this->assertSame('10', Settings::get('approval_days'));
    }

    /** An old message goes with the value it was about: the answer to the next request does not bring it back. */
    public function test_the_message_goes_with_the_value_it_was_about(): void
    {
        $this->actingAs($this->person);
        $page = Livewire::test(EditPerson::class, ['record' => $this->person->getRouteKey()])->set('data.first_name', '')->set('data.last_name', '')->call('save')->assertHasFormErrors(['first_name', 'last_name']);
        $page->set('data.first_name', 'Kim')->assertHasNoFormErrors(['first_name'])->assertHasFormErrors(['last_name']);
    }

    /** Opens every page with the content of the demo, every list of records of a record and every dialog that is there, and collects the fields. */
    private function walk(): void
    {
        foreach (['use_accounting', 'use_expenses', 'use_children', 'use_letters', 'use_webhooks', 'use_cost_centers', 'use_funds', 'use_balance_sheet', 'auto_update', 'backup_remote_enabled'] as $switch) {
            Settings::set($switch, '1');
        }
        app(DemoData::class)->generate('de', 2, 1);
        Group::query()->create(['name' => 'Chor', 'kind' => 'manual']);
        Organisation::query()->create(['name' => 'Verlag', 'is_supplier' => true]);
        Webhook::query()->create(['name' => 'n8n', 'url' => 'https://n8n.example.org/hook', 'events' => ['person.created'], 'secret' => 'x', 'active' => true]);
        MailAccount::query()->create(['name' => 'Konto', 'delivery' => 'smtp', 'from_name' => 'Verein', 'from_address' => 'office@example.org', 'smtp_host' => 'smtp.example.org', 'smtp_port' => 587, 'smtp_encryption' => 'tls', 'active' => true]);
        app()->setLocale('de');
        $this->actingAs($this->person->fresh() ?? $this->person);

        foreach ($this->pages() as [$page, $parameters]) {
            $live = $this->open($page, $parameters);
            if ($live === null) {
                continue;
            }
            $this->collect($live, $page);
            foreach ($this->dialogs($live) as [$name, $context]) {
                $dialog = $this->open($page, $parameters);
                if ($dialog !== null && method_exists($dialog, 'mountAction')) {
                    $dialog->mountAction($name, [], $context);
                    $this->collect($dialog, $page.' '.$name);
                }
            }
        }
    }

    /** @return list<class-string<resource>> */
    private function resources(): array
    {
        return array_values(array_filter(Filament::getPanel('admin')?->getResources() ?? [], fn (string $resource): bool => is_subclass_of($resource, Resource::class)));
    }

    /**
     * @param  class-string<resource>  $resource
     * @return list<class-string<RelationManager>>
     */
    private function relations(string $resource): array
    {
        return array_values(array_filter($resource::getRelations(), fn (mixed $relation): bool => is_string($relation) && is_subclass_of($relation, RelationManager::class)));
    }

    /** @return list<array{0: string, 1: array<string, mixed>}> */
    private function pages(): array
    {
        $pages = array_map(fn (string $page): array => [$page, []], array_values(Filament::getPanel('admin')?->getPages() ?? []));
        foreach ($this->resources() as $resource) {
            $record = $resource::getModel()::query()->first();
            foreach ($resource::getPages() as $registration) {
                $page = $registration->getPage();
                if (is_subclass_of($page, CreateRecord::class) || is_subclass_of($page, ListRecords::class) || ! property_exists($page, 'record')) {
                    $pages[] = [$page, []];
                } elseif ($record instanceof Model) {
                    $pages[] = [$page, ['record' => $record->getRouteKey()]];
                }
            }
            foreach ($record instanceof Model ? $this->relations($resource) : [] as $relation) {
                $pages[] = [$relation, ['ownerRecord' => $record, 'pageClass' => array_values($resource::getPages())[0]->getPage()]];
            }
        }

        return $pages;
    }

    /** @param  array<string, mixed>  $parameters */
    private function open(string $page, array $parameters): ?Component
    {
        // The page of the backups needs a session and has no field of Filament.
        return str_ends_with($page, 'BackupsPage') ? null : Livewire::test($page, $parameters)->instance();
    }

    /** @return list<array{0: string, 1: array<string, mixed>}> name and context of the visible actions with a dialog */
    private function dialogs(Component $live): array
    {
        $asks = fn (Action $action): bool => ! str_starts_with((string) $action->getName(), 'export_') && $action->getUrl() === null && $action->isVisible();
        $dialogs = [];
        foreach ($live instanceof Page ? self::flat($live->getCachedHeaderActions()) : [] as $action) {
            if ($asks($action)) {
                $dialogs[] = [(string) $action->getName(), []];
            }
        }
        if ($live instanceof HasTable) {
            foreach (self::flat($live->getTable()->getHeaderActions()) as $action) {
                if ($asks($action)) {
                    $dialogs[] = [(string) $action->getName(), ['table' => true]];
                }
            }
            $records = $live->getTable()->getRecords();
            foreach (collect($records instanceof Paginator || $records instanceof CursorPaginator ? $records->items() : $records)->whereInstanceOf(Model::class) as $record) {
                // The first record an action is there for; a group of actions gets the record as a whole.
                foreach (self::flat(array_map(fn (Action|ActionGroup $action): Action|ActionGroup => $action->getClone()->record($record), $live->getTable()->getRecordActions())) as $action) {
                    if ($asks($action)) {
                        $key = $record->getKey();
                        $dialogs['record '.$action->getName()] ??= [(string) $action->getName(), ['table' => true, 'recordKey' => is_scalar($key) ? (string) $key : '']];
                    }
                }
            }
        }

        return array_values($dialogs);
    }

    /**
     * @param  array<Action|ActionGroup>  $actions
     * @return list<Action>
     */
    private static function flat(array $actions): array
    {
        $flat = [];
        foreach ($actions as $action) {
            array_push($flat, ...($action instanceof ActionGroup ? array_values($action->getFlatActions()) : [$action]));
        }

        return $flat;
    }

    private function collect(Component $live, string $where): void
    {
        $schemas = $live instanceof HasSchemas && method_exists($live, 'getCachedSchemas') ? $live->getCachedSchemas() : [];
        foreach (is_array($schemas) ? $schemas : [] as $schema) {
            if ($schema instanceof Schema) {
                $this->schemas[] = [Str::after($where, 'App\\Filament\\'), $schema];
            }
            foreach ($schema instanceof Schema ? $schema->getFlatFields(withHidden: true) : [] as $path => $field) {
                $this->fields[Str::after($where, 'App\\Filament\\').' '.$path] = $field;
            }
        }
    }
}

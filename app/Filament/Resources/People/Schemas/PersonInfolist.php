<?php

namespace App\Filament\Resources\People\Schemas;

use App\Models\Form;
use App\Models\Person;
use App\Models\User;
use App\Support\Auth\Permissions;
use App\Support\Forms\Forms;
use App\Support\Forms\FormValue;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PersonInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $sections = [
            Section::make(__('admin.person.section_person'))->columns(3)->schema([
                TextEntry::make('first_name')->label(__('admin.person.first_name')),
                TextEntry::make('last_name')->label(__('admin.person.last_name')),
                TextEntry::make('birth_date')->label(__('admin.person.birth_date'))->date()->placeholder('–'),
                TextEntry::make('guardians.last_name')->label(__('admin.household.guardians'))
                    ->formatStateUsing(fn ($state, Person $record) => $record->guardians->map->fullName()->implode(', '))->placeholder('–'),
                TextEntry::make('households.name')->label(__('admin.household.plural'))->badge()->placeholder('–'),
                TextEntry::make('contactPoints.value')->label(__('admin.person.section_contacts'))->listWithLineBreaks()->placeholder('–'),
            ]),
            Section::make(__('admin.overview.title'))->collapsible()->schema([ViewEntry::make('overview')->hiddenLabel()->view('filament.person-overview')]),
        ];

        $own = PersonFieldsSchema::infolist(); // own fields (V8), only those the user may see
        if ($own !== null) {
            $sections[] = $own;
        }

        // Safety sheet and other forms: only for the safety role and administrators (SF20); every view is logged.
        $user = auth()->user();
        $allowed = $user instanceof User && Permissions::allows($user, 'safety');
        if ($allowed) {
            foreach (Form::query()->where('kind', 'person')->where('active', true)->orderBy('sort')->with('fields')->get() as $form) {
                $sections[] = Section::make($form->label())->collapsible()->collapsed()->columns(2)
                    ->schema(fn (Person $record) => self::formEntries($form, $record));
            }
        }

        return $schema->components($sections);
    }

    /** @return list<TextEntry> */
    private static function formEntries(Form $form, Person $person): array
    {
        $forms = app(Forms::class);
        $current = $forms->current($form, $person);
        $forms->logView($form, $person);
        $entries = [TextEntry::make('status_'.$form->key)->label(__('admin.event.status'))
            ->state(__('forms.status.'.$forms->status($form, $person)).($current?->confirmed_at ? ' · '.$current->confirmed_at->isoFormat('LL') : ''))];
        if ($form->family_emergency_contacts) {
            $entries[] = TextEntry::make('emergency_'.$form->key)->label(__('forms.emergency_contacts'))->listWithLineBreaks()
                ->state(array_map(fn ($c) => $c['name'].' ('.$c['relation'].') '.$c['phone'], $forms->emergencyContacts($person)));
        }
        foreach ($form->fields as $field) {
            $entries[] = TextEntry::make('f_'.$form->key.'_'.$field->key)->label($field->labelText())->placeholder('–')
                ->state(FormValue::text($field, $current->values[$field->key] ?? null));
        }

        return $entries;
    }
}

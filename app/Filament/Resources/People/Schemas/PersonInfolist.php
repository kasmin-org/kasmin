<?php

namespace App\Filament\Resources\People\Schemas;

use App\Models\Form;
use App\Models\Person;
use App\Support\Auth\Permissions;
use App\Support\Forms\Forms;
use App\Support\Forms\FormValue;
use App\Support\People\AgeToday;
use App\Support\People\Children;
use App\Support\People\Guardianships;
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
                TextEntry::make('birth_date')->label(__('admin.person.birth_date'))->date()->placeholder('–')
                    ->helperText(fn (Person $record) => AgeToday::text($record->birth_date)), // package 12b
                // P38: exactly one legal guardian, who also pays for the child.
                TextEntry::make('legal_guardian')->label(__('people.guardianship.title'))->visible(fn () => Children::used())
                    ->state(fn (Person $record) => Guardianships::guardianOf($record)?->fullName())->placeholder('–'),
                TextEntry::make('address')->label(__('admin.person.address'))->state(fn (Person $record) => $record->addressLines() ?: null)->placeholder('–')
                    ->formatStateUsing(fn (?string $state) => nl2br(e((string) $state)))->html(),
            ]),
            // N3: one e-mail address and one mobile number, over the full width, one below the other on a phone.
            Section::make(__('admin.person.section_contacts'))->columnSpanFull()->columns(['default' => 1, 'md' => 3])->schema([
                TextEntry::make('email')->label(__('admin.person.email'))->placeholder('–')->copyable(),
                TextEntry::make('mobile')->label(__('admin.person.mobile'))->placeholder('–')->copyable(),
                // Letters instead of mails (V10); a hint where neither an e-mail address nor "by post" reaches the person.
                TextEntry::make('postal')->label(__('letters.postal_mail'))->badge()
                    ->state(fn (Person $record) => $record->postal_mail ? __('letters.by_post') : ($record->suggestsPostalMail() ? __('letters.unreachable') : null))
                    ->color(fn (Person $record) => $record->postal_mail ? 'info' : 'warning')->placeholder('–'),
                TextEntry::make('notes')->label(__('admin.person.notes'))->columnSpanFull()->visible(fn (Person $record) => filled($record->notes))
                    ->formatStateUsing(fn (?string $state) => nl2br(e((string) $state)))->html(),
            ]),
            Section::make(__('admin.overview.title'))->collapsible()->schema([ViewEntry::make('overview')->hiddenLabel()->view('filament.person-overview')]),
        ];

        // Own fields (V8) by section (P8), only those the user may see and that are for the person.
        array_push($sections, ...PersonFieldsSchema::infolist());

        // Safety sheet and other forms: only for the safety role and administrators (SF20); every view is logged.
        $user = auth()->user();
        $allowed = $user instanceof Person && Permissions::allows($user, 'safety');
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
            ->state($forms->statusText($form, $person).($current?->confirmed_at ? ' · '.$current->confirmed_at->isoFormat('LL') : ''))];
        if ($form->family_emergency_contacts) {
            $entries[] = TextEntry::make('emergency_'.$form->key)->label(__('forms.emergency_contacts'))->listWithLineBreaks()
                ->state(array_map(fn ($c) => $c['name'].($c['relation'] !== '' ? ' ('.$c['relation'].')' : '').' '.($c['phone'] !== '' ? $c['phone'] : $c['email']), $forms->emergencyContacts($person)));
        }
        foreach ($form->fields as $field) {
            $entries[] = TextEntry::make('f_'.$form->key.'_'.$field->key)->label($field->labelText())->placeholder('–')
                ->state(FormValue::text($field, $current->values[$field->key] ?? null, $person));
        }

        return $entries;
    }
}

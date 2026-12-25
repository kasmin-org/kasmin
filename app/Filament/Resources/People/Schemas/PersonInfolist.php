<?php

namespace App\Filament\Resources\People\Schemas;

use App\Filament\Resources\People\PersonResource;
use App\Models\Form;
use App\Models\MembershipType;
use App\Models\Person;
use App\Support\Auth\Permissions;
use App\Support\Forms\Forms;
use App\Support\Forms\FormValue;
use App\Support\Mail\Letters;
use App\Support\People\AgeToday;
use App\Support\People\Children;
use App\Support\People\CoreFields;
use App\Support\People\Guardianships;
use App\Support\People\MemberDates;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class PersonInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $sections = [
            Section::make(__('admin.person.section_person'))->columns(3)->schema([
                TextEntry::make('first_name')->label(CoreFields::label('first_name')), // Names and visibility from the page of the fields
                TextEntry::make('last_name')->label(CoreFields::label('last_name')),
                // What is not filled in takes no room; the line at the end names it.
                TextEntry::make('birth_date')->label(CoreFields::label('birth_date'))->date()
                    ->visible(fn (Person $record): bool => CoreFields::shownInAdmin('birth_date') && $record->birth_date !== null)
                    ->helperText(fn (Person $record) => AgeToday::text($record->birth_date)),
                // Exactly one legal guardian, who also pays for the child. Only for children.
                TextEntry::make('legal_guardian')->label(__('people.guardianship.title'))->visible(fn (Person $record): bool => Children::used() && Guardianships::guardianOf($record) !== null)
                    ->state(fn (Person $record) => Guardianships::guardianOf($record)?->fullName()),
                TextEntry::make('address')->label(CoreFields::label('address'))->visible(fn (Person $record): bool => CoreFields::shownInAdmin('address') && $record->addressLines() !== '')
                    ->state(fn (Person $record) => $record->addressLines())
                    ->formatStateUsing(fn (string $state) => nl2br(e($state)))->html(),
                ...self::membership(),
                TextEntry::make('no_guardian')->hiddenLabel()->columnSpanFull()->visible(fn (Person $record): bool => self::lacksGuardian($record))
                    ->state(fn (): HtmlString => new HtmlString('<span style="display:block;background:#fffbeb;color:#1c1917;border-left:4px solid #b45309;padding:.4rem .6rem;border-radius:.4rem" data-no-guardian>'
                        .e(__('admin.person.no_guardian')).'</span>'))->html(),
                TextEntry::make('not_filled')->hiddenLabel()->columnSpanFull()->color('gray')
                    ->visible(fn (Person $record): bool => $record->getAttribute('anonymised_at') === null && self::notFilled($record) !== [])
                    ->state(fn (Person $record): HtmlString => self::notFilledLine($record))->html(),
            ]),
            // One e-mail address and one mobile number, over the full width, one below the other on a phone.
            Section::make(__('admin.person.section_contacts'))->columns(['default' => 1, 'md' => 3])
                ->visible(fn (Person $record): bool => filled($record->email) || (CoreFields::shownInAdmin('mobile') && filled($record->mobile)) || filled($record->notes) || self::postal($record) !== null)
                ->schema([
                    TextEntry::make('email')->label(CoreFields::label('email'))->copyable()->visible(fn (Person $record): bool => filled($record->email)),
                    TextEntry::make('mobile')->label(CoreFields::label('mobile'))->copyable()->visible(fn (Person $record): bool => CoreFields::shownInAdmin('mobile') && filled($record->mobile)),
                    // Letters instead of mails; a hint where neither an e-mail address nor "by post" reaches the person.
                    TextEntry::make('postal')->label(fn (): string => (string) __(Letters::used() ? 'letters.postal_mail' : 'letters.reachable'))->badge()
                        ->visible(fn (Person $record): bool => self::postal($record) !== null)
                        ->state(fn (Person $record) => self::postal($record))
                        ->color(fn (Person $record) => Letters::used() && $record->postal_mail ? 'info' : 'warning'),
                    TextEntry::make('notes')->label(__('admin.person.notes'))->columnSpanFull()->visible(fn (Person $record) => filled($record->notes))
                        ->formatStateUsing(fn (?string $state) => nl2br(e((string) $state)))->html(),
                ]),
            Section::make(__('admin.overview.title'))->collapsible()->schema([ViewEntry::make('overview')->hiddenLabel()->view('filament.person-overview')]),
        ];

        // Own fields by section, only those the user may see and that are for the person.
        array_push($sections, ...PersonFieldsSchema::infolist());

        // Safety sheet and other forms: only for the health officer and administrators; every view is logged.
        $user = auth()->user();
        $allowed = $user instanceof Person && Permissions::allows($user, 'health');
        // A form that does not apply to the person (e.g. the safety sheet of an adult above its maximum age) is not shown;
        // one with answers is under "Earlier forms", collapsed.
        if ($allowed) {
            $forms = Form::query()->where('kind', 'person')->where('active', true)->orderBy('sort')->with('fields')->get();
            foreach ($forms as $form) {
                $sections[] = Section::make($form->label())->collapsible()->collapsed()->columns(2)
                    ->visible(fn (Person $record) => self::applies($form, $record))
                    ->schema(fn (Person $record) => self::formEntries($form, $record));
            }
            $sections[] = Section::make(__('forms.earlier_forms'))->collapsible()->collapsed()
                ->visible(fn (Person $record) => self::earlier($forms->values()->all(), $record) !== [])
                ->schema(fn (Person $record) => array_map(fn (Form $form) => Section::make($form->label())->columns(2)->schema(self::formEntries($form, $record)), self::earlier($forms->values()->all(), $record)));
        }

        // One column: every section over the full width.
        return $schema->columns(1)->components($sections);
    }

    private static function postal(Person $person): ?string
    {
        if (Letters::used() && $person->postal_mail) {
            return (string) __('letters.by_post');
        }

        return $person->suggestsPostalMail() ? (string) __(Letters::used() ? 'letters.unreachable' : 'letters.not_reachable') : null;
    }

    /** A child (by age) for whom nobody is entered as legal guardian. */
    private static function lacksGuardian(Person $person): bool
    {
        $age = $person->ageAt();

        return Children::used() && $person->getAttribute('anonymised_at') === null && $age !== null && $age < Children::ADULT_AGE && Guardianships::guardianOf($person) === null;
    }

    /**
     * The names of the empty fields this page would show.
     *
     * @return list<string>
     */
    private static function notFilled(Person $person): array
    {
        $empty = ['birth_date' => $person->birth_date === null, 'address' => $person->addressLines() === '', 'email' => blank($person->email), 'mobile' => blank($person->mobile)];
        $names = [];
        foreach ($empty as $key => $isEmpty) {
            if ($isEmpty && CoreFields::shownInAdmin($key)) {
                $names[] = CoreFields::label($key);
            }
        }

        return [...$names, ...PersonFieldsSchema::notFilled($person)];
    }

    /** "Not filled in yet: …", with a link to the form for who may edit the person. */
    private static function notFilledLine(Person $person): HtmlString
    {
        $line = e(__('admin.person.not_filled', ['fields' => implode(', ', self::notFilled($person))]));
        if (PersonResource::canEdit($person)) {
            $line .= ' <a class="underline" href="'.e(PersonResource::getUrl('edit', ['record' => $person])).'">'.e(__('admin.person.fill_in')).'</a>';
        }

        return new HtmlString($line);
    }

    /**
     * Whether somebody is a member and since when: worked out from the memberships below, not kept in a field. Nothing about it
     * where no membership type exists (an organisation that only runs events).
     *
     * @return list<TextEntry>
     */
    private static function membership(): array
    {
        if (! MembershipType::query()->exists()) {
            return [];
        }

        return [
            TextEntry::make('member_status')->label(__('memberships.member'))->state(fn (Person $record): string => MemberDates::summary($record))
                ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('memberships.dates_hint')),
            TextEntry::make('member_joined')->label(__('memberships.joined'))->date()->state(fn (Person $record): ?string => MemberDates::of($record)['joined'])
                ->visible(fn (Person $record): bool => MemberDates::of($record)['joined'] !== null),
            TextEntry::make('member_left')->label(__('memberships.left'))->date()->state(fn (Person $record): ?string => MemberDates::of($record)['left'])
                ->visible(fn (Person $record): bool => MemberDates::of($record)['left'] !== null),
        ];
    }

    /** Whether the form applies to the person (its status is not "not applicable"). */
    private static function applies(Form $form, Person $person): bool
    {
        return app(Forms::class)->status($form, $person) !== 'not_applicable';
    }

    /**
     * The forms that no longer apply to the person but have its answers.
     *
     * @param  array<int, Form>  $forms
     * @return list<Form>
     */
    private static function earlier(array $forms, Person $person): array
    {
        return array_values(array_filter($forms, fn (Form $form) => ! self::applies($form, $person) && app(Forms::class)->current($form, $person) !== null));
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

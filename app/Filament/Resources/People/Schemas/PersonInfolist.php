<?php

namespace App\Filament\Resources\People\Schemas;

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

class PersonInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $sections = [
            Section::make(__('admin.person.section_person'))->columns(3)->schema([
                TextEntry::make('first_name')->label(CoreFields::label('first_name')), // N7 (204A): names and visibility from the page of the fields
                TextEntry::make('last_name')->label(CoreFields::label('last_name')),
                TextEntry::make('birth_date')->label(CoreFields::label('birth_date'))->date()->placeholder('–')->visible(CoreFields::shownInAdmin('birth_date'))
                    ->helperText(fn (Person $record) => AgeToday::text($record->birth_date)), // package 12b
                // P38: exactly one legal guardian, who also pays for the child.
                TextEntry::make('legal_guardian')->label(__('people.guardianship.title'))->visible(fn () => Children::used())
                    ->state(fn (Person $record) => Guardianships::guardianOf($record)?->fullName())->placeholder('–'),
                TextEntry::make('address')->label(CoreFields::label('address'))->visible(CoreFields::shownInAdmin('address'))->state(fn (Person $record) => $record->addressLines() ?: null)->placeholder('–')
                    ->formatStateUsing(fn (?string $state) => nl2br(e((string) $state)))->html(),
                ...self::membership(),
            ]),
            // N3: one e-mail address and one mobile number, over the full width, one below the other on a phone.
            Section::make(__('admin.person.section_contacts'))->columnSpanFull()->columns(['default' => 1, 'md' => 3])->schema([
                TextEntry::make('email')->label(CoreFields::label('email'))->placeholder('–')->copyable(),
                TextEntry::make('mobile')->label(CoreFields::label('mobile'))->placeholder('–')->copyable()->visible(CoreFields::shownInAdmin('mobile')),
                // Letters instead of mails (V10); a hint where neither an e-mail address nor "by post" reaches the person.
                TextEntry::make('postal')->label(fn (): string => (string) __(Letters::used() ? 'letters.postal_mail' : 'letters.reachable'))->badge()
                    ->visible(fn (Person $record): bool => Letters::used() || $record->suggestsPostalMail())
                    ->state(fn (Person $record) => Letters::used() && $record->postal_mail ? __('letters.by_post') : ($record->suggestsPostalMail() ? __(Letters::used() ? 'letters.unreachable' : 'letters.not_reachable') : null))
                    ->color(fn (Person $record) => Letters::used() && $record->postal_mail ? 'info' : 'warning')->placeholder('–'),
                TextEntry::make('notes')->label(__('admin.person.notes'))->columnSpanFull()->visible(fn (Person $record) => filled($record->notes))
                    ->formatStateUsing(fn (?string $state) => nl2br(e((string) $state)))->html(),
            ]),
            Section::make(__('admin.overview.title'))->collapsible()->schema([ViewEntry::make('overview')->hiddenLabel()->view('filament.person-overview')]),
        ];

        // Own fields (V8) by section (P8), only those the user may see and that are for the person.
        array_push($sections, ...PersonFieldsSchema::infolist());

        // Safety sheet and other forms: only for the health officer and administrators (SF20); every view is logged.
        $user = auth()->user();
        $allowed = $user instanceof Person && Permissions::allows($user, 'health');
        // N4: a form that does not apply to the person (e.g. the safety sheet of an adult above its maximum age) is not shown;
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

        return $schema->components($sections);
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
            TextEntry::make('member_joined')->label(__('memberships.joined'))->date()->placeholder('–')->state(fn (Person $record): ?string => MemberDates::of($record)['joined']),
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

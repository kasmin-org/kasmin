<?php

namespace App\Filament\Resources\People\Tables;

use App\Filament\Resources\People\PersonResource;
use App\Filament\Support\FieldChecks;
use App\Filament\Support\MembershipColumns;
use App\Filament\Support\NewsletterColumns;
use App\Filament\Support\PastEventColumns;
use App\Filament\Support\PeopleBulkActions;
use App\Filament\Support\PeopleBulkEdit;
use App\Filament\Support\PostalActions;
use App\Models\Event;
use App\Models\Group;
use App\Models\MembershipType;
use App\Models\Person;
use App\Models\Role;
use App\Support\People\Children;
use App\Support\People\CoreFields;
use App\Support\People\GroupTree;
use App\Support\People\MembershipOverlaps;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\QueryBuilder\Constraints\DateConstraint;
use Filament\QueryBuilder\Constraints\RelationshipConstraint;
use Filament\QueryBuilder\Constraints\RelationshipConstraint\Operators\IsRelatedToOperator;
use Filament\QueryBuilder\Constraints\SelectConstraint;
use Filament\QueryBuilder\Constraints\TextConstraint;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\QueryBuilder;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class PeopleTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // An empty list says what to do.
            ->emptyStateHeading(__('admin.person.empty_heading'))->emptyStateDescription(__('admin.person.empty_description'))
            ->emptyStateActions([CreateAction::make()->visible(fn () => PersonResource::canCreate())])
            ->defaultSort('last_name')
            ->modifyQueryUsing(fn (Builder $query, HasTable $livewire) => PastEventColumns::select(MembershipColumns::eagerLoad(NewsletterColumns::hide($query, $livewire)), $livewire))
            ->description(fn (HasTable $livewire) => NewsletterColumns::notice($livewire))
            ->columns([
                // The fixed fields by their own names; a field hidden in the administration has no column (and no
                // column in the export, which takes the columns of the list), no filter.
                // On a phone one column with the name and the age below it; the membership badge next to it. Only there – the
                // export leaves it out (ListTools), as it shows what the columns of a computer show.
                TextColumn::make('full_name')->label(__('admin.person.singular'))->hiddenFrom('md')
                    ->state(fn (Person $record) => trim($record->last_name.' '.$record->first_name))
                    ->description(fn (Person $record) => CoreFields::shownInAdmin('birth_date') && ($age = $record->ageAt()) !== null ? __('admin.person.age').' '.$age : null)
                    ->searchable(['last_name', 'first_name'])->sortable(['last_name', 'first_name']),
                TextColumn::make('last_name')->label(fn () => CoreFields::label('last_name'))->searchable()->sortable()->visibleFrom('md'),
                TextColumn::make('first_name')->label(fn () => CoreFields::label('first_name'))->searchable()->sortable()->visibleFrom('md'),
                // Fewer columns at first – the age instead of the date of birth; the date and the city can be switched on.
                TextColumn::make('birth_date')->label(fn () => CoreFields::label('birth_date'))->date()->placeholder('–')->sortable()->toggleable(isToggledHiddenByDefault: true)
                    ->visible(fn () => CoreFields::shownInAdmin('birth_date'))->visibleFrom('md'),
                TextColumn::make('age')->label(__('admin.person.age'))->state(fn (Person $record) => $record->ageAt())->placeholder('–')
                    ->visible(fn () => CoreFields::shownInAdmin('birth_date'))->visibleFrom('md'),
                TextColumn::make('city')->label(fn () => CoreFields::columnLabel('city'))->searchable()->sortable()->toggleable(isToggledHiddenByDefault: true)
                    ->visible(fn () => CoreFields::shownInAdmin('address'))->visibleFrom('md'),
                ...MembershipColumns::columns(),
                PastEventColumns::column(),
            ])
            ->filters([
                Filter::make('children')->label(__('admin.person.filter_children'))->visible(fn () => Children::used())
                    ->query(fn (Builder $query) => $query->whereHas('guardians')),
                Filter::make('guardians')->label(__('admin.person.filter_guardians'))->visible(fn () => Children::used())
                    ->query(fn (Builder $query) => $query->whereHas('wards')),
                MembershipColumns::filter(), MembershipColumns::yearsFilter(),
                // The button of the system notification about overlapping memberships opens the list with this filter;
                // offered while there are any (or while it is on).
                Filter::make(MembershipOverlaps::FILTER)->label(__('memberships.overlaps.filter'))
                    ->visible(fn ($livewire) => once(fn () => MembershipOverlaps::personIds()) !== [] || (bool) data_get($livewire, 'tableFilters.'.MembershipOverlaps::FILTER.'.isActive'))
                    ->query(fn (Builder $query) => $query->whereIn('id', MembershipOverlaps::personIds())),
                PostalActions::filter(),
                PastEventColumns::filter(),
                NewsletterColumns::filter(),
                // Age at a date, e.g. "14 to 15 at the start of the camp".
                Filter::make('age')->visible(fn () => CoreFields::shownInAdmin('birth_date'))->schema([
                    DatePicker::make('at')->label(__('lists.age_at')),
                    TextInput::make('min')->label(__('lists.age_from'))->numeric()->integer()->minValue(0)->maxValue(120),
                    TextInput::make('max')->label(__('lists.age_to'))->numeric()->integer()->minValue(0)->maxValue(120)->rule(FieldChecks::notBelow('min', __('lists.age_from'))),
                ])->query(fn (Builder $query, array $data) => Person::limitToAges($query, filled($data['min'] ?? null) ? (int) $data['min'] : null, filled($data['max'] ?? null) ? (int) $data['max'] : null,
                    self::day($data['at'] ?? null)))
                    ->indicateUsing(fn (array $data) => filled($data['min'] ?? null) || filled($data['max'] ?? null)
                        ? (($at = self::day($data['at'] ?? null)) !== null ? __('lists.age_on', ['date' => $at->isoFormat('L')]) : __('admin.person.age')).': '.($data['min'] ?? '').'–'.($data['max'] ?? '') : null),
                // Any combination with AND, OR and NOT.
                QueryBuilder::make()->constraints(array_values(array_filter([
                    TextConstraint::make('last_name')->label(CoreFields::label('last_name')),
                    TextConstraint::make('first_name')->label(CoreFields::label('first_name')),
                    CoreFields::shownInAdmin('birth_date') ? DateConstraint::make('birth_date')->label(CoreFields::label('birth_date')) : null,
                    RelationshipConstraint::make('groups')->label(__('admin.group.plural'))->multiple()
                        ->selectable(IsRelatedToOperator::make()->titleAttribute('name')->getOptionLabelFromRecordUsing(fn (Group $record): string => GroupTree::path($record))->searchable()->multiple()),
                    CoreFields::shownInAdmin('address') ? TextConstraint::make('city')->label(CoreFields::columnLabel('city')) : null,
                    SelectConstraint::make('membership')->label(__('admin.finance.membership_type'))->multiple()
                        ->options(fn () => MembershipType::query()->get()->mapWithKeys(fn (MembershipType $t) => [$t->id => $t->label()])->all())
                        ->relationship('memberships', 'membership_type_id'),
                    SelectConstraint::make('role')->label(__('roles.role'))->multiple()
                        ->options(fn () => Role::query()->get()->mapWithKeys(fn (Role $r) => [$r->id => $r->label()])->all())
                        ->relationship('roleAssignments', 'role_id'),
                    SelectConstraint::make('event')->label(__('admin.event.singular'))->multiple()
                        ->options(fn () => Event::query()->latest('starts_at')->limit(50)->pluck('title', 'id')->all())
                        ->relationship('participations', 'event_id'),
                    SelectConstraint::make('event_status')->label(__('lists.event_status'))->multiple()
                        ->options(fn () => (array) __('events.status'))
                        ->relationship('participations', 'status'),
                ]))),
            ])
            // On a phone the row itself opens the person; the two buttons would push the list sideways.
            ->recordActions([ViewAction::make()->extraAttributes(['class' => 'kasmin-phone-hidden']), EditAction::make()->extraAttributes(['class' => 'kasmin-phone-hidden'])])
            ->toolbarActions([PeopleBulkEdit::make(), BulkActionGroup::make([...PeopleBulkActions::make(), MembershipColumns::endAction(), ...PostalActions::bulk()])]);
    }

    /** A day chosen in a filter. */
    private static function day(mixed $value): ?Carbon
    {
        return is_string($value) && $value !== '' ? Carbon::parse($value) : null;
    }
}

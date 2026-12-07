<?php

namespace App\Filament\Resources\People\Tables;

use App\Filament\Support\MembershipColumns;
use App\Filament\Support\PeopleBulkActions;
use App\Filament\Support\PostalActions;
use App\Models\Event;
use App\Models\MembershipType;
use App\Models\Person;
use App\Models\Role;
use App\Support\LocalTime;
use App\Support\People\Children;
use App\Support\People\MembershipOverlaps;
use Filament\Actions\BulkActionGroup;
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
            ->defaultSort('last_name')
            ->modifyQueryUsing(fn (Builder $query) => MembershipColumns::eagerLoad($query))
            ->columns([
                TextColumn::make('last_name')->label(__('admin.person.last_name'))->searchable()->sortable(),
                TextColumn::make('first_name')->label(__('admin.person.first_name'))->searchable()->sortable(),
                TextColumn::make('birth_date')->label(__('admin.person.birth_date'))->date()->placeholder('–')->sortable()->toggleable(),
                TextColumn::make('age')->label(__('admin.person.age'))->state(fn (Person $record) => $record->ageAt())->placeholder('–'),
                TextColumn::make('city')->label(__('admin.person.city'))->searchable()->sortable()->toggleable(isToggledHiddenByDefault: true),
                ...MembershipColumns::columns(), // V2
            ])
            ->filters([
                Filter::make('children')->label(__('admin.person.filter_children'))->visible(fn () => Children::used())
                    ->query(fn (Builder $query) => $query->whereHas('guardians')),
                Filter::make('guardians')->label(__('admin.person.filter_guardians'))->visible(fn () => Children::used())
                    ->query(fn (Builder $query) => $query->whereHas('wards')),
                MembershipColumns::filter(), // V2
                // Package 16: the button of the system notification about overlapping memberships opens the list with this filter;
                // offered while there are any (or while it is on).
                Filter::make(MembershipOverlaps::FILTER)->label(__('memberships.overlaps.filter'))
                    ->visible(fn ($livewire) => once(fn () => MembershipOverlaps::personIds()) !== [] || (bool) data_get($livewire, 'tableFilters.'.MembershipOverlaps::FILTER.'.isActive'))
                    ->query(fn (Builder $query) => $query->whereIn('id', MembershipOverlaps::personIds())),
                PostalActions::filter(), // V10
                // Age at a date (AD11), e.g. "14 to 15 at the start of the camp".
                Filter::make('age')->schema([
                    TextInput::make('min')->label(__('admin.event.min_age'))->numeric()->minValue(0)->maxValue(120),
                    TextInput::make('max')->label(__('admin.event.max_age'))->numeric()->minValue(0)->maxValue(120),
                    DatePicker::make('at')->label(__('lists.age_at')),
                ])->query(function (Builder $query, array $data) {
                    $at = filled($data['at'] ?? null) ? Carbon::parse((string) $data['at']) : LocalTime::today();
                    if (filled($data['min'] ?? null)) {
                        $query->whereDate('birth_date', '<=', $at->copy()->subYears((int) $data['min'])->toDateString());
                    }
                    if (filled($data['max'] ?? null)) {
                        $query->whereDate('birth_date', '>', $at->copy()->subYears((int) $data['max'] + 1)->toDateString());
                    }
                })->indicateUsing(fn (array $data) => filled($data['min'] ?? null) || filled($data['max'] ?? null) ? __('admin.person.age').': '.($data['min'] ?? '').'–'.($data['max'] ?? '') : null),
                // Any combination with AND, OR and NOT (AD11).
                QueryBuilder::make()->constraints([
                    TextConstraint::make('last_name')->label(__('admin.person.last_name')),
                    TextConstraint::make('first_name')->label(__('admin.person.first_name')),
                    DateConstraint::make('birth_date')->label(__('admin.person.birth_date')),
                    RelationshipConstraint::make('groups')->label(__('admin.group.plural'))->multiple()
                        ->selectable(IsRelatedToOperator::make()->titleAttribute('name')->searchable()->multiple()),
                    TextConstraint::make('city')->label(__('admin.person.city')),
                    SelectConstraint::make('membership')->label(__('admin.finance.membership_type'))->multiple()
                        ->options(fn () => MembershipType::query()->get()->mapWithKeys(fn (MembershipType $t) => [$t->id => $t->label()])->all())
                        ->relationship('memberships', 'membership_type_id'),
                    SelectConstraint::make('role')->label(__('automations.role'))->multiple()
                        ->options(fn () => Role::query()->get()->mapWithKeys(fn (Role $r) => [$r->id => $r->label()])->all())
                        ->relationship('roleAssignments', 'role_id'),
                    SelectConstraint::make('event')->label(__('admin.event.singular'))->multiple()
                        ->options(fn () => Event::query()->latest('starts_at')->limit(50)->pluck('title', 'id')->all())
                        ->relationship('participations', 'event_id'),
                    SelectConstraint::make('event_status')->label(__('lists.event_status'))->multiple()
                        ->options(fn () => (array) __('events.status'))
                        ->relationship('participations', 'status'),
                ]),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()])
            ->toolbarActions([BulkActionGroup::make([...PeopleBulkActions::make(), MembershipColumns::endAction(), ...PostalActions::bulk()])]);
    }
}

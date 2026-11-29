<?php

namespace App\Filament\Resources\People\RelationManagers;

use App\Models\Person;
use App\Support\Auth\Permissions;
use App\Support\People\Children;
use App\Support\People\Guardianships;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * Legal guardians of a person and who of them pays (R2, 0.34): add, end, choose the paying one. The same rules as the
 * portal and the API (Guardianships). Hidden without children and legal guardians (V6).
 */
class GuardiansRelationManager extends RelationManager
{
    protected static string $relationship = 'guardians';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('admin.person.guardians');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return Children::used() && Permissions::current('people');
    }

    public function isReadOnly(): bool
    {
        return ! Permissions::current('people', 'edit');
    }

    private function child(): Person
    {
        /** @var Person $child */
        $child = $this->getOwnerRecord();

        return $child;
    }

    public function table(Table $table): Table
    {
        return $table->recordTitleAttribute('last_name')->columns([
            TextColumn::make('last_name')->label(__('lists.name'))->formatStateUsing(fn (Person $record) => $record->fullName())
                ->url(fn (Person $record) => url('/admin/people/'.$record->id)),
            IconColumn::make('pays')->label(__('people.payer.label'))->boolean()->state(fn (Person $record) => Guardianships::payerOf($this->child())?->is($record) === true),
            TextColumn::make('phones')->label(__('lists.phone'))->state(fn (Person $record) => $record->contactPoints()->where('type', 'phone')->pluck('value')->implode(', '))->placeholder('–'),
        ])->headerActions([
            Action::make('add_guardian')->label(__('people.guardianship.add'))->icon('heroicon-o-user-plus')
                ->visible(fn () => Permissions::current('people', 'edit'))
                ->schema([
                    Select::make('guardian')->label(__('admin.person.guardians'))->required()->searchable()
                        ->getSearchResultsUsing(fn (string $search) => Person::query()->whereNull('anonymised_at')->whereKeyNot($this->child()->id)
                            ->where(fn ($q) => $q->where('last_name', 'like', "%{$search}%")->orWhere('first_name', 'like', "%{$search}%"))->limit(30)->get()
                            ->mapWithKeys(fn (Person $p) => [$p->id => $p->fullName().($p->birth_date ? ' ('.$p->birth_date->isoFormat('L').')' : '')])->all())
                        ->getOptionLabelUsing(fn ($value) => Person::query()->find((int) $value)?->fullName()),
                ])
                ->action(function (array $data) {
                    $guardian = Person::query()->findOrFail((int) $data['guardian']);
                    $this->attempt(fn () => app(Guardianships::class)->add($this->child(), $guardian, 'admin'));
                }),
        ])->recordActions([
            Action::make('make_payer')->label(__('people.payer.make'))->icon('heroicon-o-banknotes')->color('gray')
                ->visible(fn (Person $record) => Permissions::current('people', 'edit') && Guardianships::payerOf($this->child())?->is($record) !== true)
                ->action(fn (Person $record) => $this->attempt(fn () => app(Guardianships::class)->setPayer($this->child(), $record, 'admin'))),
            Action::make('end')->label(__('people.guardianship.end'))->icon('heroicon-o-x-mark')->color('danger')->requiresConfirmation()
                ->modalDescription(__('people.guardianship.end_hint'))
                ->visible(fn () => Permissions::current('people', 'edit'))
                ->action(fn (Person $record) => $this->attempt(fn () => app(Guardianships::class)->end($this->child(), $record, 'admin'))),
        ])->emptyStateHeading(__('people.guardianship.none'));
    }

    private function attempt(\Closure $change): void
    {
        try {
            $change();
            Notification::make()->title(__('portal.saved'))->success()->send();
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }
}

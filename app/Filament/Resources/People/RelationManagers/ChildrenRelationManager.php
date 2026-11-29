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
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * Children of a legal guardian (R2): link an existing person as child, end a guardianship. Who pays for a child is chosen
 * on the page of the child. Hidden without children and legal guardians (V6).
 */
class ChildrenRelationManager extends RelationManager
{
    protected static string $relationship = 'wards';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('admin.person.children');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return Children::used() && Permissions::current('people') && $ownerRecord instanceof Person && ($ownerRecord->wards()->exists() || $ownerRecord->guardians()->doesntExist());
    }

    public function isReadOnly(): bool
    {
        return ! Permissions::current('people', 'edit');
    }

    private function guardian(): Person
    {
        /** @var Person $guardian */
        $guardian = $this->getOwnerRecord();

        return $guardian;
    }

    public function table(Table $table): Table
    {
        return $table->recordTitleAttribute('last_name')->columns([
            TextColumn::make('last_name')->label(__('lists.name'))->formatStateUsing(fn (Person $record) => $record->fullName())
                ->url(fn (Person $record) => url('/admin/people/'.$record->id)),
            TextColumn::make('birth_date')->label(__('admin.person.birth_date'))->date()->placeholder('–'),
            TextColumn::make('payer')->label(__('people.payer.label'))->state(fn (Person $record) => Guardianships::payerOf($record)?->fullName())->placeholder('–'),
        ])->headerActions([
            Action::make('add_child')->label(__('people.guardianship.add_child'))->icon('heroicon-o-user-plus')
                ->visible(fn () => Permissions::current('people', 'edit'))
                ->schema([
                    Select::make('child')->label(__('admin.person.children'))->required()->searchable()
                        ->getSearchResultsUsing(fn (string $search) => Person::query()->whereNull('anonymised_at')->whereKeyNot($this->guardian()->id)
                            ->where(fn ($q) => $q->where('last_name', 'like', "%{$search}%")->orWhere('first_name', 'like', "%{$search}%"))->limit(30)->get()
                            ->mapWithKeys(fn (Person $p) => [$p->id => $p->fullName().($p->birth_date ? ' ('.$p->birth_date->isoFormat('L').')' : '')])->all())
                        ->getOptionLabelUsing(fn ($value) => Person::query()->find((int) $value)?->fullName()),
                ])
                ->action(function (array $data) {
                    $child = Person::query()->findOrFail((int) $data['child']);
                    $this->attempt(fn () => app(Guardianships::class)->add($child, $this->guardian(), 'admin'));
                }),
        ])->recordActions([
            Action::make('end')->label(__('people.guardianship.end'))->icon('heroicon-o-x-mark')->color('danger')->requiresConfirmation()
                ->modalDescription(__('people.guardianship.end_hint'))
                ->visible(fn () => Permissions::current('people', 'edit'))
                ->action(fn (Person $record) => $this->attempt(fn () => app(Guardianships::class)->end($record, $this->guardian(), 'admin'))),
        ])->emptyStateHeading(__('people.guardianship.no_children'));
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

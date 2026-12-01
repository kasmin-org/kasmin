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
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The legal guardian of a person (P38, 0.44: exactly one; it registers, pays and sees the child in the portal): add, change,
 * end. Only the administration changes it – the child and its future invoices go to the new person, issued invoices stay.
 * The same rules as the API (Guardianships). Hidden without children and legal guardians (V6).
 */
class GuardiansRelationManager extends RelationManager
{
    protected static string $relationship = 'guardians';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('people.guardianship.title');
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
        $search = fn () => Select::make('guardian')->label(__('people.guardianship.title'))->required()->searchable()
            ->getSearchResultsUsing(fn (string $search) => Person::query()->whereNull('anonymised_at')->whereKeyNot($this->child()->id)
                ->where(fn ($q) => $q->where('last_name', 'like', "%{$search}%")->orWhere('first_name', 'like', "%{$search}%"))->limit(30)->get()
                ->mapWithKeys(fn (Person $p) => [$p->id => $p->fullName().($p->birth_date ? ' ('.$p->birth_date->isoFormat('L').')' : '')])->all())
            ->getOptionLabelUsing(fn ($value) => Person::query()->find((int) $value)?->fullName());
        $has = fn () => Guardianships::guardianId($this->child()->id) !== null;

        return $table->recordTitleAttribute('last_name')->columns([
            TextColumn::make('last_name')->label(__('lists.name'))->formatStateUsing(fn (Person $record) => $record->fullName())
                ->url(fn (Person $record) => url('/admin/people/'.$record->id)),
            TextColumn::make('phones')->label(__('lists.phone'))->state(fn (Person $record) => $record->contactPoints()->where('type', 'phone')->pluck('value')->implode(', '))->placeholder('–'),
            TextColumn::make('since')->label(__('people.guardianship.since'))->date()->placeholder('–')
                ->state(fn (Person $record) => DB::table('guardianships')->where(['guardian_id' => $record->id, 'child_id' => $this->child()->id])->value('starts_on')),
        ])->headerActions([
            Action::make('add_guardian')->label(__('people.guardianship.add'))->icon('heroicon-o-user-plus')
                ->visible(fn () => Permissions::current('people', 'edit') && ! $has())
                ->schema([$search()])
                ->action(function (array $data) {
                    $guardian = Person::query()->findOrFail((int) $data['guardian']);
                    $this->attempt(fn () => app(Guardianships::class)->add($this->child(), $guardian, 'admin'));
                }),
            // P38: only the administration changes the legal guardian; the next invoices go to the new one.
            Action::make('change_guardian')->label(__('people.guardianship.change'))->icon('heroicon-o-arrows-right-left')->color('gray')
                ->visible(fn () => Permissions::current('people', 'edit') && $has())
                ->modalDescription(__('people.guardianship.change_hint'))
                ->schema([$search()])
                ->action(function (array $data) {
                    $guardian = Person::query()->findOrFail((int) $data['guardian']);
                    $this->attempt(fn () => app(Guardianships::class)->change($this->child(), $guardian, 'admin'));
                }),
        ])->recordActions([
            Action::make('end')->label(__('people.guardianship.end'))->icon('heroicon-o-x-mark')->color('danger')->requiresConfirmation()
                ->modalDescription(__('people.guardianship.end_hint'))
                ->visible(fn () => Permissions::current('people', 'edit'))
                ->action(fn (Person $record) => $this->attempt(fn () => app(Guardianships::class)->end($this->child(), $record, 'admin'))),
        ])->emptyStateHeading(__('people.guardianship.none'))->paginated(false);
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

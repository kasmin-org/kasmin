<?php

namespace App\Filament\Resources\EventSeries\Pages;

use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Filament\Resources\EventSeries\EventSeriesResource;
use App\Filament\Resources\EventSeries\Schemas\EventSeriesForm;
use App\Filament\Support\ReturnsToView;
use App\Models\CostCenter;
use App\Models\EventSeries;
use App\Models\Person;
use App\Support\Accounting\SeriesDeletion;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditEventSeries extends EditRecord
{
    use ReturnsToView;

    protected static string $resource = EventSeriesResource::class;

    protected function getHeaderActions(): array
    {
        return [$this->deleteSeriesAction()];
    }

    /**
     * Deleting a series, with confirmation: its events go to no series (standard cost centre, preselected) or into another
     * series and book on that cost centre from then on. What is booked stays where it is.
     */
    private function deleteSeriesAction(): Action
    {
        $series = fn (): EventSeries => $this->getRecord() instanceof EventSeries ? $this->getRecord() : throw new \LogicException('no series');

        return Action::make('delete')->label(__('filament-actions::delete.single.label'))->icon('heroicon-o-trash')->color('danger')
            ->visible(fn () => EventSeriesResource::canDelete($series()))
            ->modalHeading(fn () => __('filament-actions::delete.single.modal.heading', ['label' => $series()->name]))
            ->modalDescription(__('accounting.series_delete.hint'))->modalSubmitActionLabel(__('filament-actions::delete.single.modal.actions.delete.label'))
            ->schema([
                Select::make('into')->searchable()->label(__('accounting.series_delete.into'))
                    ->placeholder(fn () => __('accounting.series_delete.none', ['center' => CostCenter::default()->name]))
                    ->options(fn () => EventSeries::query()->whereKeyNot($series()->id)->with('costCenter')->orderBy('name')->get()
                        ->mapWithKeys(fn (EventSeries $s) => [$s->id => __('accounting.series_delete.other', ['series' => $s->name, 'center' => $s->costCenter->name ?? CostCenter::default()->name])])->all()),
            ])
            ->action(function (array $data) use ($series) {
                abort_unless(EventSeriesResource::canDelete($series()), 403);
                $into = filled($data['into'] ?? null) ? EventSeries::query()->find((int) $data['into']) : null;
                $person = auth()->user();
                $done = CostCenterResource::attempt(fn () => app(SeriesDeletion::class)->delete($series(), $into, $person instanceof Person ? $person : null));
                if ($done !== null) {
                    Notification::make()->title(__('accounting.series_delete.deleted'))->success()->send();
                    $this->redirect(EventSeriesResource::getUrl('index'));
                }
            });
    }

    /**
     * The new cost centre "with the name of the series" is created with the series. A cost centre chosen here counts from
     * now on: what the events of the series have booked so far stays on the cost centre it was booked on.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return parent::handleRecordUpdate($record, EventSeriesForm::resolve($data));
    }
}

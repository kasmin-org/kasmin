<?php

namespace App\Filament\Resources\EventSeries\Pages;

use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Filament\Resources\EventSeries\EventSeriesResource;
use App\Filament\Resources\EventSeries\Schemas\EventSeriesForm;
use App\Filament\Support\ReturnsToView;
use App\Models\CostCenter;
use App\Models\EventSeries;
use App\Models\Person;
use App\Support\Accounting\Money;
use App\Support\Accounting\SeriesCostCenter;
use App\Support\Accounting\SeriesDeletion;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Text;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EditEventSeries extends EditRecord
{
    use ReturnsToView;

    protected static string $resource = EventSeriesResource::class;

    protected function getHeaderActions(): array
    {
        return [$this->deleteSeriesAction()];
    }

    /**
     * Deleting a series (0.42, Q45), with confirmation: its events go to no series (standard cost centre, preselected) or
     * into another series; the preview names the lines of open periods that move onto that cost centre.
     */
    private function deleteSeriesAction(): Action
    {
        $series = fn (): EventSeries => $this->getRecord() instanceof EventSeries ? $this->getRecord() : throw new \LogicException('no series');
        $into = fn ($get): ?EventSeries => filled($get('into')) ? EventSeries::query()->find((int) $get('into')) : null;

        return Action::make('delete')->label(__('filament-actions::delete.single.label'))->icon('heroicon-o-trash')->color('danger')
            ->visible(fn () => EventSeriesResource::canDelete($series()))
            ->modalHeading(fn () => __('filament-actions::delete.single.modal.heading', ['label' => $series()->name]))
            ->modalDescription(__('accounting.cost_center_switch.series_hint'))->modalSubmitActionLabel(__('filament-actions::delete.single.modal.actions.delete.label'))
            ->schema([
                Select::make('into')->searchable()->label(__('accounting.cost_center_switch.series_into'))->live()
                    ->placeholder(fn () => __('accounting.cost_center_switch.series_none', ['center' => CostCenter::default()->name]))
                    ->options(fn () => EventSeries::query()->whereKeyNot($series()->id)->with('costCenter')->orderBy('name')->get()
                        ->mapWithKeys(fn (EventSeries $s) => [$s->id => __('accounting.cost_center_switch.series_other', ['series' => $s->name, 'center' => $s->costCenter->name ?? CostCenter::default()->name])])->all()),
                Text::make(function ($get) use ($series, $into) {
                    $preview = app(SeriesDeletion::class)->preview($series(), $into($get));
                    if ($preview['moves'] === []) {
                        return __('accounting.cost_center_switch.series_preview_plain', ['events' => $preview['events']]);
                    }

                    return __('accounting.cost_center_switch.series_preview', ['events' => $preview['events'], 'lines' => $preview['sums']['lines'],
                        'from' => $preview['from']->name ?? '–', 'to' => $preview['to']->name, 'income' => Money::format($preview['sums']['income']),
                        'expense' => Money::format($preview['sums']['expense']), 'deferred' => Money::format($preview['sums']['deferred'])]);
                }),
            ])
            ->action(function (array $data) use ($series) {
                abort_unless(EventSeriesResource::canDelete($series()), 403);
                $into = filled($data['into'] ?? null) ? EventSeries::query()->find((int) $data['into']) : null;
                $person = auth()->user();
                $done = CostCenterResource::attempt(fn () => app(SeriesDeletion::class)->delete($series(), $into, $person instanceof Person ? $person : null));
                if ($done !== null) {
                    Notification::make()->title(__('accounting.cost_center_switch.series_deleted'))->success()->send();
                    $this->redirect(EventSeriesResource::getUrl('index'));
                }
            });
    }

    /**
     * PR2: a series without a cost centre that gets one – its booking lines in open periods move onto it (the form showed the
     * preview and asked for the box); the service locks the series and moves them once. 76B (package 12c): the new cost centre
     * "with the name of the series", the name and the cost centre with its moves are saved in one transaction – a refused move
     * keeps the old name and creates no cost centre.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $person = auth()->user();
        $saved = CostCenterResource::attempt(fn () => DB::transaction(function () use ($record, $data, $person): Model {
            // The series locked before anything is read (review of package 15): a booking of its events in progress is waited
            // for and then seen by the move – a read before would fix the snapshot of the transaction (MariaDB/MySQL) before it.
            EventSeries::query()->whereKey($record->getKey())->lockForUpdate()->first();
            $data = EventSeriesForm::resolve($data);
            if ($record instanceof EventSeries && SeriesCostCenter::applies() && filled($data['cost_center_id'] ?? null)) {
                $to = CostCenter::query()->whereKey(is_numeric($data['cost_center_id']) ? (int) $data['cost_center_id'] : 0)->firstOrFail();
                unset($data['cost_center_id']);
                $record->update($data);
                app(SeriesCostCenter::class)->assign($record, $to, true, $person instanceof Person ? $person : null);

                return $record;
            }

            return parent::handleRecordUpdate($record, $data);
        }));
        if ($saved === null) {
            $record->refresh(); // what the transaction did not keep
            $this->halt();
        }

        return $record;
    }
}

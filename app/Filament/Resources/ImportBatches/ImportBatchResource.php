<?php

namespace App\Filament\Resources\ImportBatches;

use App\Filament\Resources\ImportBatches\Pages\ListImportBatches;
use App\Filament\Support\AreaAccess;
use App\Filament\Support\InArea;
use App\Models\ImportBatch;
use App\Support\Auth\Permissions;
use App\Support\Import\PeopleImporter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Import batches with statistics and rollback.
 */
class ImportBatchResource extends Resource
{
    use AreaAccess;
    use InArea;

    public static function area(): string
    {
        return 'people';
    }

    protected static ?string $model = ImportBatch::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    public static function getModelLabel(): string
    {
        return __('import.batch');
    }

    public static function getPluralModelLabel(): string
    {
        return __('import.batches');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->columns([
            TextColumn::make('id')->label('#'),
            TextColumn::make('created_at')->label(__('import.time'))->dateTime(),
            TextColumn::make('source')->label(__('import.source'))->badge(),
            TextColumn::make('stats')->label(__('import.result'))->state(fn (ImportBatch $r) => __('import.stats', [
                'created' => $r->stats['created'] ?? 0, 'updated' => $r->stats['updated'] ?? 0, 'skipped' => $r->stats['skipped'] ?? 0, 'hints' => $r->stats['hints'] ?? 0,
            ])),
            TextColumn::make('createdBy.name')->label(__('import.by'))->placeholder(__('import.by_api')),
            TextColumn::make('status')->label(__('import.status'))->badge()->formatStateUsing(fn (string $state) => __('import.statuses.'.$state))
                ->color(fn (string $state) => match ($state) {
                    'imported' => 'success', 'running' => 'warning', 'failed' => 'danger', default => 'gray'
                })
                // A long import in blocks (0.45): how far it is; why it stopped.
                ->description(fn (ImportBatch $r) => match ($r->status) {
                    'running' => __('import.running', ['done' => $r->stats['done'] ?? 0, 'rows' => $r->stats['rows'] ?? 0]),
                    'failed' => isset($r->stats['error']) ? mb_strimwidth((string) $r->stats['error'], 0, 120, '…') : null,
                    default => null,
                }),
        ])->recordActions([
            Action::make('rollback')->label(__('import.rollback'))->icon('heroicon-o-arrow-uturn-left')->color('danger')->requiresConfirmation()
                ->modalDescription(__('import.rollback_hint'))
                ->visible(fn (ImportBatch $r) => Permissions::current('people', 'edit') && in_array($r->status, ['imported', 'running', 'failed'], true))
                ->action(function (ImportBatch $r) {
                    try {
                        app(PeopleImporter::class)->rollback($r);
                        Notification::make()->title(__('import.rolled_back'))->success()->send();
                    } catch (\RuntimeException $e) {
                        Notification::make()->title($e->getMessage())->danger()->persistent()->send();
                    }
                }),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListImportBatches::route('/')];
    }
}

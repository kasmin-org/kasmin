<?php

namespace App\Filament\Support;

use App\Models\GroupWaitlistEntry;
use App\Models\Participation;
use App\Support\Audit\Audit;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;

/**
 * Manual actions on waitlists of events and groups: priority with a reason, skip with a reason (AD31, WL02).
 */
class WaitlistActions
{
    /**
     * @param  \Closure(): bool  $mayEdit
     * @return list<Action>
     */
    public static function make(\Closure $mayEdit): array
    {
        $waiting = fn (Participation|GroupWaitlistEntry $record) => $mayEdit() && in_array($record->status, ['waitlist', 'waiting'], true);

        return [
            Action::make('priority')->label(__('events.waitlist_priority'))->icon('heroicon-o-flag')->visible($waiting)
                ->modalDescription(__('events.waitlist_rule'))->modalSubmitActionLabel(__('filament-actions::edit.single.modal.actions.save.label'))
                ->fillForm(fn (Participation|GroupWaitlistEntry $record) => ['priority' => $record->priority, 'note' => $record->waitlist_note])
                ->schema([
                    Checkbox::make('priority')->label(__('events.waitlist_priority'))->live(),
                    TextInput::make('note')->label(__('events.waitlist_note'))->maxLength(250)->required(fn (Get $get) => (bool) $get('priority'))->helperText(__('events.waitlist_note_hint')),
                ])
                ->action(fn (Participation|GroupWaitlistEntry $record, array $data) => $record->fill(['priority' => (bool) $data['priority'], 'waitlist_note' => $data['note']])->save()),
            Action::make('skip')->label(__('events.waitlist_skip'))->icon('heroicon-o-forward')
                ->visible(fn (Participation|GroupWaitlistEntry $record) => $waiting($record) && $record->skipped_at === null)
                ->modalDescription(__('events.waitlist_skip_hint'))->modalSubmitActionLabel(__('events.waitlist_skip'))
                ->schema([Textarea::make('reason')->label(__('admin.finance.reason'))->required()->maxLength(250)->helperText(__('events.reason_hint'))])
                ->action(function (Participation|GroupWaitlistEntry $record, array $data) {
                    $record->fill(['skipped_at' => now(), 'skip_reason' => $data['reason']])->save();
                    Audit::record('waitlist.skipped', $record, null, ['reason_given' => true]); // the text only at the entry: the log cannot be anonymised
                }),
            Action::make('unskip')->label(__('events.waitlist_unskip'))->icon('heroicon-o-arrow-uturn-left')
                ->visible(fn (Participation|GroupWaitlistEntry $record) => $waiting($record) && $record->skipped_at !== null)
                ->action(fn (Participation|GroupWaitlistEntry $record) => $record->fill(['skipped_at' => null, 'skip_reason' => null])->save()),
        ];
    }
}

<?php

namespace App\Filament\Support;

use App\Models\GroupWaitlistEntry;
use App\Models\Participation;
use App\Support\Audit\Audit;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;

/**
 * Manual actions on waitlists of events and groups: priority with a reason.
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
        ];
    }
}

<?php

namespace App\Filament\Resources\OutgoingMails\Tables;

use App\Models\OutgoingMail;
use App\Support\Auth\Permissions;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Mail log: every mail with status; resend with one click.
 */
class OutgoingMailsTable
{
    public static function configure(Table $table): Table
    {
        return $table->emptyStateHeading(__('lists.none_yet'))->defaultSort('id', 'desc')->columns([
            TextColumn::make('created_at')->label(__('admin.mail.created_at'))->dateTime()->sortable(),
            // A letter has no address of a mailbox: "by post".
            TextColumn::make('to_name')->label(__('admin.mail.to'))->description(fn (OutgoingMail $r) => $r->isLetter() ? __('letters.by_post') : $r->to_address)->searchable(['to_name', 'to_address']),
            TextColumn::make('subject')->label(__('admin.mail.subject'))->limit(60)->searchable(),
            TextColumn::make('kind')->label(__('admin.mail.kind'))->formatStateUsing(fn ($state) => __('admin.mail.kinds.'.$state))->badge(),
            TextColumn::make('status')->label(__('admin.event.status'))->formatStateUsing(fn ($state) => __('admin.mail.statuses.'.$state))->badge()
                ->color(fn ($state) => match ($state) {
                    'sent', 'printed' => 'success', 'failed', 'bounced' => 'danger', 'queued', 'held', 'sending', 'print' => 'warning', default => 'gray'
                }),
        ])->filters([
            SelectFilter::make('status')->label(__('admin.event.status'))->options(__('admin.mail.statuses')),
            SelectFilter::make('kind')->label(__('admin.mail.kind'))->options(__('admin.mail.kinds')),
            SelectFilter::make('channel')->label(__('letters.channel'))->options(['mail' => __('letters.channels.mail'), 'post' => __('letters.channels.post')]),
            // The row "Mail log: undeliverable (30 days)" of the dashboard opens the log with this filter.
            Filter::make('undeliverable')->label(__('admin.mail.undeliverable_filter'))->query(fn (Builder $query) => OutgoingMail::undeliverableRecently($query)),
        ])->recordActions([
            ViewAction::make(),
            Action::make('resend')->label(__('admin.mail.resend'))->icon('heroicon-o-arrow-path')->requiresConfirmation()
                ->visible(fn (OutgoingMail $r) => Permissions::current('mailings', 'edit') && ! $r->isLetter() && in_array($r->status, ['sent', 'failed', 'bounced'], true))
                ->action(fn (OutgoingMail $r) => $r->replicate(['uuid', 'message_id', 'sent_at', 'imap_copied_at', 'attempts', 'last_error'])->fill(['status' => 'queued', 'created_by_id' => auth()->id()])->save()),
        ]);
    }
}

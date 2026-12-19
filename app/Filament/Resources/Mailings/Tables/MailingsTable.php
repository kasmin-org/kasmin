<?php

namespace App\Filament\Resources\Mailings\Tables;

use App\Filament\Resources\Mailings\MailingResource;
use App\Models\Mailing;
use App\Models\Person;
use App\Support\Auth\Permissions;
use App\Support\Mail\Letters;
use App\Support\Mail\MailException;
use App\Support\Mail\Mailings;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Table;

class MailingsTable
{
    private static function mayEdit(): bool
    {
        return Permissions::current('mailings', 'edit');
    }

    public static function configure(Table $table): Table
    {
        // G14: an empty list says what a mailing is for and offers to create one.
        return $table->defaultSort('id', 'desc')
            ->emptyStateIcon('heroicon-o-envelope')->emptyStateHeading(__('admin.mail.empty_heading'))->emptyStateDescription(__('admin.mail.empty_description'))
            ->emptyStateActions([CreateAction::make()->visible(fn () => MailingResource::canCreate())])
            ->columns([
                TextColumn::make('name')->label(__('admin.mail.name'))->searchable(),
                TextColumn::make('status')->label(__('admin.event.status'))->formatStateUsing(fn ($state) => __('admin.mail.mailing_status.'.$state))->badge(),
                TextColumn::make('mails_count')->counts('mails')->label(__('admin.mail.mails')),
                TextColumn::make('sent_at')->label(__('admin.mail.sent_at'))->dateTime(),
            ])->recordActions([ActionGroup::make([
                Action::make('review')->label(__('admin.mail.review'))->icon('heroicon-o-eye')->color('gray')->url(fn (Mailing $r) => MailingResource::getUrl('review', ['record' => $r])),
                Action::make('prepare')->label(__('admin.mail.prepare'))->icon('heroicon-o-document-magnifying-glass')
                    ->visible(fn (Mailing $r) => self::mayEdit() && in_array($r->status, ['draft', 'prepared'], true))
                    ->requiresConfirmation()->modalDescription(fn (Mailing $r) => Letters::text('admin.mail.prepare_hint', app(Mailings::class)->summary($r)))
                    ->action(function (Mailing $r): void {
                        try {
                            Notification::make()->title(__('admin.mail.prepared', ['count' => app(Mailings::class)->prepare($r)]))->success()->send();
                        } catch (MailException $e) { // e.g. a newsletter while the newsletter is off
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Action::make('send')->label(__('admin.mail.send'))->icon('heroicon-o-paper-airplane')->color('success')
                    ->visible(fn (Mailing $r) => self::mayEdit() && $r->status === 'prepared')->requiresConfirmation()
                    ->modalDescription(fn (Mailing $r) => app(Mailings::class)->needsApproval($r) ? __('admin.mail.needs_approval') : null)
                    ->action(function (Mailing $r) {
                        $person = auth()->user();
                        try {
                            $count = app(Mailings::class)->release($r, $person instanceof Person ? $person : null);
                            Notification::make()->title($count === null ? __('admin.mail.waiting') : __('admin.mail.released', ['count' => $count]))->success()->send();
                        } catch (MailException $e) { // prepared again, sent or cancelled by somebody else at this moment
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Action::make('cancel')->label(__('admin.mail.cancel'))->modalSubmitActionLabel(__('admin.do.cancel_mailing'))->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (Mailing $r) => self::mayEdit() && in_array($r->status, ['prepared', 'waiting', 'sending', 'paused'], true))->requiresConfirmation()
                    ->action(fn (Mailing $r) => app(Mailings::class)->cancel($r)),
                EditAction::make()->visible(fn (Mailing $r) => in_array($r->status, ['draft', 'prepared'], true)),
            ])], RecordActionsPosition::BeforeColumns);
    }
}

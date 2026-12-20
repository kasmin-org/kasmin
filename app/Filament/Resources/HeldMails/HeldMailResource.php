<?php

namespace App\Filament\Resources\HeldMails;

use App\Filament\Resources\HeldMails\Pages\ListHeldMails;
use App\Filament\Support\AreaAccess;
use App\Filament\Support\BadgeTooltip;
use App\Filament\Support\InArea;
use App\Models\OutgoingMail;
use App\Support\Auth\Permissions;
use App\Support\Mail\HeldMails;
use App\Support\Mail\MailLinks;
use App\Support\Mail\PreviewFrame;
use App\Support\RequestMemo;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/** Communication → Mails to approve (N11, F43, HeldMails): what a token – mostly one of an AI assistant – would send, with its full text. */
class HeldMailResource extends Resource
{
    use AreaAccess;
    use InArea {
        shouldRegisterNavigation as private inItsArea;
    }

    protected static ?string $model = OutgoingMail::class;

    protected static ?string $slug = 'held-mails';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHandRaised;

    public static function area(): string
    {
        return 'mailings';
    }

    public static function getModelLabel(): string
    {
        return __('mail.held.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('mail.held.plural');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** In the menu of its area, and only while a token holds mails or one waits. */
    public static function shouldRegisterNavigation(): bool
    {
        return self::inItsArea() && HeldMails::used();
    }

    public static function getNavigationBadge(): ?string
    {
        $count = RequestMemo::count('badge|'.self::class, fn (): int => HeldMails::waiting()->count());

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return BadgeTooltip::for('held_mails', static::getNavigationBadge());
    }

    public static function table(Table $table): Table
    {
        $may = fn (): bool => Permissions::current('mailings', 'edit');

        return $table->modifyQueryUsing(fn (Builder $query): Builder => HeldMails::onlyWaiting($query)->with(['person', 'heldBy']))->columns([
            TextColumn::make('subject')->label(__('admin.mail.subject'))->searchable(['subject', 'to_name', 'to_address'])->wrap()->extraAttributes(['style' => 'overflow-wrap:anywhere'])->description(self::about(...)),
            TextColumn::make('created_at')->label(__('admin.mail.created_at'))->since()->visibleFrom('md'),
            TextColumn::make('token')->label(__('mail.held.token'))->state(fn (OutgoingMail $record): ?string => $record->heldBy?->name)->visibleFrom('md'),
        ])->recordAction('read')->recordActions([
            Action::make('read')->label(__('mail.held.read'))->iconButton()->tooltip(__('mail.held.read'))->icon('heroicon-o-eye')->modalWidth('4xl')->modalHeading(fn (OutgoingMail $record): string => $record->subject)
                ->modalDescription(self::about(...))
                ->modalContent(fn (OutgoingMail $record): HtmlString => PreviewFrame::make(MailLinks::preview($record->html, '#'), $record->subject, 520))
                ->modalSubmitAction(false)->modalCancelActionLabel(__('filament-actions::view.single.modal.actions.close.label'))
                ->extraModalFooterActions([
                    Action::make('approve')->label(__('mail.held.approve'))->icon('heroicon-o-paper-airplane')->visible($may)->cancelParentActions()
                        ->action(fn (OutgoingMail $record) => self::done([$record], HeldMails::approve(...), 'mail.held.approved')),
                    Action::make('discard')->label(__('mail.held.discard'))->color('gray')->visible($may)->requiresConfirmation()->modalDescription(__('mail.held.discard_hint'))->cancelParentActions()
                        ->action(fn (OutgoingMail $record) => self::done([$record], HeldMails::discard(...), 'mail.held.discarded')),
                ]),
        ])->toolbarActions([BulkActionGroup::make([
            BulkAction::make('approve_all')->label(__('mail.held.approve'))->icon('heroicon-o-paper-airplane')->visible($may)->requiresConfirmation()->modalDescription(__('mail.held.approve_hint'))
                ->modalSubmitActionLabel(fn (Collection $records): string => trans_choice('mail.held.approve_count', $records->count(), ['count' => $records->count()]))
                ->action(fn (Collection $records) => self::done($records, HeldMails::approve(...), 'mail.held.approved'))->deselectRecordsAfterCompletion(),
            BulkAction::make('discard_all')->label(__('mail.held.discard'))->icon('heroicon-o-x-mark')->color('gray')->visible($may)->requiresConfirmation()->modalDescription(__('mail.held.discard_hint'))
                ->modalSubmitActionLabel(fn (Collection $records): string => trans_choice('mail.held.discard_count', $records->count(), ['count' => $records->count()]))
                ->action(fn (Collection $records) => self::done($records, HeldMails::discard(...), 'mail.held.discarded'))->deselectRecordsAfterCompletion(),
        ])])->emptyStateHeading(__('mail.held.empty'))->emptyStateDescription(__('mail.held.empty_hint'));
    }

    /** To whom the mail goes, and what has changed since it was written. */
    private static function about(OutgoingMail $record): string
    {
        $to = $record->isLetter() ? ', '.__('letters.by_post') : ' <'.$record->to_address.'>';

        return implode(' ', [__('admin.mail.to').': '.$record->to_name.$to.'.', ...HeldMails::changed($record)]);
    }

    /**
     * @param  iterable<mixed>  $mails
     * @param  \Closure(OutgoingMail): bool  $decide
     */
    private static function done(iterable $mails, \Closure $decide, string $text): void
    {
        $count = 0;
        foreach ($mails as $mail) {
            $count += $mail instanceof OutgoingMail && $decide($mail) ? 1 : 0;
        }
        Notification::make()->title(trans_choice($text, $count, ['count' => $count]))->success()->send();
    }

    public static function getPages(): array
    {
        return ['index' => ListHeldMails::route('/')];
    }
}

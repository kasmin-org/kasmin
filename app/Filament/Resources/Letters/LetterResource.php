<?php

namespace App\Filament\Resources\Letters;

use App\Filament\Resources\Letters\Pages\ListLetters;
use App\Filament\Support\AreaAccess;
use App\Filament\Support\BadgeTooltip;
use App\Filament\Support\InArea;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Models\PrintJob;
use App\Support\Audit\Audit;
use App\Support\Auth\Permissions;
use App\Support\LocalTime;
use App\Support\Mail\Labels;
use App\Support\Mail\Letters;
use App\Support\Mail\PrintJobs;
use App\Support\People\Children;
use App\Support\RequestMemo;
use App\Support\System\Docs;
use App\Support\System\TimeBudget;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "To print" (V10): the letters of the people and organisations that get their mails by post – invoices, reminders,
 * invitations, mailings, mails of automations. Printed together as one PDF for window envelopes, with address labels if
 * wanted, then marked as printed. Seen by who may see the mail log or the finance (the treasurer prints the invoices),
 * marked as printed by who may change one of them.
 */
class LetterResource extends Resource
{
    use AreaAccess;
    use InArea;

    protected static ?string $model = OutgoingMail::class;

    protected static ?string $slug = 'letters';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPrinter;

    public static function area(): string
    {
        return 'mailings';
    }

    public static function getModelLabel(): string
    {
        return __('letters.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('letters.plural');
    }

    public static function canViewAny(): bool
    {
        return Letters::used() && (Permissions::current('mailings') || Permissions::current('finance'));
    }

    /** Marking letters as printed: who may change mailings or the finance. */
    public static function mayMark(): bool
    {
        return Permissions::current('mailings', 'edit') || Permissions::current('finance', 'edit');
    }

    /** Whether the person sees every letter (mailings), or only those of the finance (F2). */
    public static function seesAll(): bool
    {
        return Permissions::current('mailings');
    }

    /**
     * The letters waiting that the person may see.
     *
     * @return Builder<OutgoingMail>
     */
    public static function waiting(): Builder
    {
        return Letters::visible(Letters::waiting(), self::seesAll());
    }

    /** G23: what the number counts, as its tooltip. */
    public static function getNavigationBadgeTooltip(): ?string
    {
        return BadgeTooltip::for('letters', static::getNavigationBadge());
    }

    public static function getNavigationBadge(): ?string
    {
        $count = RequestMemo::count('badge|'.self::class, fn (): int => self::waiting()->count());

        return $count > 0 ? (string) $count : null;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return Letters::visible(parent::getEloquentQuery()->where('channel', 'post'), self::seesAll())->with('person', 'organisation');
    }

    /**
     * The download of the letters: one PDF; marked as printed if asked (and allowed). More than 40 letters are made in the
     * background and never marked by themselves (0.46.1): the button "Mark as printed" next to their download does it.
     *
     * @param  Collection<int, OutgoingMail>  $letters
     */
    public static function download(Collection $letters, bool $mark, ?Component $livewire = null): ?StreamedResponse
    {
        if (PrintJobs::inBackground($letters->count())) {
            return self::inBackground('letters', $letters, [], $livewire); // 0.46
        }
        try {
            $pdf = app(Letters::class)->pdf($letters);
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->warning()->send();

            return null;
        }
        $printable = $letters->filter(fn (OutgoingMail $m) => Letters::address($m) !== null);
        if ($mark && self::mayMark()) {
            $person = auth()->user();
            app(Letters::class)->markPrinted($printable->pluck('id')->map(fn ($id) => (int) $id)->values()->all(), $person instanceof Person ? $person : null);
        }
        // 91B: in the admin interface as over REST and MCP (15B) – the number of letters, no address.
        Audit::record('letters.pdf_downloaded', null, null, ['letters' => $letters->count(), 'part' => 1, 'channel' => 'admin']);
        $skipped = $letters->count() - $printable->count();
        if ($skipped > 0) {
            Notification::make()->title(trans_choice('letters.without_address', $skipped, ['count' => $skipped]))->warning()->send();
        }

        return response()->streamDownload(fn () => print ($pdf), __('letters.file').'-'.LocalTime::now()->format('Y-m-d').'.pdf', ['Content-Type' => 'application/pdf']);
    }

    /**
     * Address labels of letters.
     *
     * @param  Collection<int, OutgoingMail>  $letters
     * @param  array<string, mixed>  $data
     */
    public static function labels(Collection $letters, array $data, ?Component $livewire = null): ?StreamedResponse
    {
        if (PrintJobs::inBackground($letters->count())) {
            return self::inBackground('labels', $letters, ['layout' => (string) ($data['layout'] ?? '3x8'), 'start' => (int) ($data['start'] ?? 1)], $livewire); // 0.46
        }
        $found = Labels::ofLetters($letters);
        try {
            $pdf = app(Labels::class)->pdf($found['addresses'], (string) ($data['layout'] ?? '3x8'), (int) ($data['start'] ?? 1), 'letters');
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->warning()->send();

            return null;
        }

        return response()->streamDownload(fn () => print ($pdf), __('letters.labels.file').'.pdf', ['Content-Type' => 'application/pdf']);
    }

    /**
     * More letters than fit in one PDF (0.46): a print job makes the PDF (or the labels) in blocks in the background; the
     * page shows how far it is and offers the download, the bell tells when it is ready. Done within this request (a few
     * labels, a fast server): downloaded at once.
     *
     * @param  Collection<int, OutgoingMail>  $letters
     * @param  array{layout?: string, start?: int}  $options
     */
    public static function inBackground(string $kind, Collection $letters, array $options, ?Component $livewire = null): ?StreamedResponse
    {
        try {
            // One block in the click (a few seconds), the next ones while the page asks (PrintJobsWidget) or with the cron job.
            $job = app(PrintJobs::class)->start($kind, $letters, $options, new TimeBudget(0.0));
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->warning()->send();

            return null;
        }
        $livewire?->dispatch('print-jobs-changed');
        if ($job->status === 'failed') {
            Notification::make()->title(__('letters.jobs.failed_'.$kind))->body((string) $job->error)->danger()->send();

            return null;
        }
        $file = $job->file;
        if ($job->status === 'done' && $file !== null) {
            self::skippedNotice($job); // marked as printed with the button next to the job (0.46.1), not by the download
            // 91B (review before 0.65): done within the click and downloaded at once – logged like the download of the job later.
            Audit::record($job->kind === 'labels' ? 'labels.pdf_downloaded' : 'letters.pdf_downloaded', null, null, ['job' => $job->id,
                'pages' => $job->stats['pages'] ?? null, 'channel' => 'admin']);

            return Storage::disk('local')->download($file, PrintJobs::fileName($job), ['Content-Type' => 'application/pdf']);
        }
        // Not persistent (review after 0.46.0): it stayed until closed and covered the bell it points to (phone and desktop);
        // the section "PDFs in the background" shows the same.
        Notification::make()->title(__('letters.jobs.started_'.$kind, ['count' => count($job->mail_ids), 'blocks' => $job->blocks]))
            ->body(__('letters.jobs.started_hint'))->info()->duration(10000)->send();

        return null;
    }

    /**
     * "Then mark them as printed" for a PDF made at once (up to 40 letters, a Livewire action: POST with its token). More
     * letters are made in the background and marked with the button next to their download (0.46.1) – the hint says so.
     */
    public static function markToggle(?int $count = null): Checkbox
    {
        return Checkbox::make('mark')->label(__('letters.mark_after'))->default(true)
            ->visible(fn () => self::mayMark() && ($count === null || ! PrintJobs::inBackground($count)))
            ->helperText(fn () => $count === null ? __('letters.jobs.mark_background', ['max' => Letters::perPdf()]) : null);
    }

    /** How many letters of a finished job had no address (they stay in the queue). */
    public static function skippedNotice(PrintJob $job): void
    {
        $skipped = (int) ($job->stats['without_address'] ?? 0);
        if ($skipped > 0) {
            Notification::make()->title(trans_choice('letters.without_address', $skipped, ['count' => $skipped]))->warning()->send();
        }
    }

    /**
     * The choice of the part when there are more than fit in one PDF (F10): "1–200", "201–400" …
     *
     * @return list<Field>
     */
    public static function partField(int $count, ?int $per = null): array
    {
        $parts = Letters::parts($count, $per);

        return count($parts) > 1 ? [Select::make('part')->label(__('letters.part'))->helperText(__('letters.part_hint', ['max' => $per ?? Letters::perPdf()]))
            ->options($parts)->default(1)->required()] : [];
    }

    /** @return list<Field> the choice of the sheet of labels (and of the part, for more than fit in one PDF) */
    public static function labelFields(int $count = 0, ?int $per = null, bool $people = false): array
    {
        return [...self::partField($count, $per),
            Select::make('layout')->label(__('letters.labels.sheet'))->options(Labels::options())->default('3x8')->required(),
            TextInput::make('start')->label(__('letters.labels.start'))->helperText(__('letters.labels.start_hint'))->integer()->minValue(1)->maxValue(24)->default(1),
            // Review 0.36, B3: one label per address (labels of people only; a letter needs its own envelope).
            ...($people ? [Checkbox::make('merge')->label(__('letters.labels.merge'))->helperText(Children::text('letters.labels.merge_hint'))->default(false)
                ->hintAction(Action::make('merge_help')->label(__('letters.labels.merge_help'))->icon('heroicon-m-question-mark-circle')
                    ->url(Docs::url('admin/letters').(app()->getLocale() === 'de' ? '#4-adressetiketten' : '#4-address-labels'), shouldOpenInNewTab: true))] : []),
        ];
    }

    /**
     * The chosen letters in the order of the queue (the oldest first), with what the PDF needs.
     *
     * @param  Collection<int, OutgoingMail>  $records
     * @return Collection<int, OutgoingMail>
     */
    public static function ordered(Collection $records): Collection
    {
        return EloquentCollection::make($records->sortBy('id')->values()->all())->load('person', 'organisation');
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id')->columns([
            TextColumn::make('created_at')->label(__('admin.mail.created_at'))->dateTime()->sortable(),
            TextColumn::make('to_name')->label(__('letters.recipient'))->searchable()
                ->description(fn (OutgoingMail $record) => ($address = Letters::address($record)) !== null ? implode(', ', $address['lines']) : __('letters.address_missing'))
                ->color(fn (OutgoingMail $record) => Letters::address($record) === null ? 'danger' : null),
            TextColumn::make('subject')->label(__('admin.mail.subject'))->limit(60)->searchable(),
            TextColumn::make('kind')->label(__('admin.mail.kind'))->formatStateUsing(fn ($state) => __('admin.mail.kinds.'.$state))->badge(),
            TextColumn::make('enclosures')->label(__('letters.enclosures'))
                ->state(fn (OutgoingMail $record) => count($record->attachments ?? []) ?: null)->placeholder('–'),
            TextColumn::make('status')->label(__('admin.event.status'))->formatStateUsing(fn ($state) => __('admin.mail.statuses.'.$state))->badge()
                ->color(fn ($state) => match ($state) {
                    'printed' => 'success', 'print' => 'warning', default => 'gray'
                })->description(fn (OutgoingMail $record) => $record->printed_at?->isoFormat('L LT')),
        ])->filters([
            SelectFilter::make('status')->label(__('admin.event.status'))->default('print')
                ->options(['print' => __('admin.mail.statuses.print'), 'printed' => __('admin.mail.statuses.printed'), 'held' => __('admin.mail.statuses.held'), 'cancelled' => __('admin.mail.statuses.cancelled')]),
        ])->recordActions([
            Action::make('pdf')->label(__('letters.pdf_one'))->icon('heroicon-o-document-arrow-down')
                ->action(fn (OutgoingMail $record) => self::download(collect([$record]), false)),
        ])->toolbarActions([
            BulkAction::make('print')->label(__('letters.pdf'))->modalSubmitActionLabel(__('admin.do.pdf'))->icon('heroicon-o-printer')
                ->schema([self::markToggle()])
                ->action(fn (Collection $records, array $data, Component $livewire) => self::download(self::ordered($records), (bool) ($data['mark'] ?? false), $livewire)),
            BulkAction::make('labels')->label(__('letters.labels.action'))->modalSubmitActionLabel(__('admin.do.pdf'))->icon('heroicon-o-tag')->schema(self::labelFields())
                ->action(fn (Collection $records, array $data, Component $livewire) => self::labels(self::ordered($records), $data, $livewire)),
            BulkAction::make('printed')->label(__('letters.mark'))->icon('heroicon-o-check')->visible(fn () => self::mayMark())->requiresConfirmation()
                ->action(function (Collection $records) {
                    $person = auth()->user();
                    $count = app(Letters::class)->markPrinted($records->pluck('id')->map(fn ($id) => (int) $id)->values()->all(), $person instanceof Person ? $person : null);
                    Notification::make()->title(trans_choice('letters.marked', $count, ['count' => $count]))->success()->send();
                }),
            BulkAction::make('back')->label(__('letters.unmark'))->icon('heroicon-o-arrow-uturn-left')->color('gray')->visible(fn () => self::mayMark())
                ->requiresConfirmation()->action(function (Collection $records) {
                    $count = app(Letters::class)->unmark($records->pluck('id')->map(fn ($id) => (int) $id)->values()->all());
                    Notification::make()->title(trans_choice('letters.unmarked', $count, ['count' => $count]))->success()->send();
                }),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListLetters::route('/')];
    }
}

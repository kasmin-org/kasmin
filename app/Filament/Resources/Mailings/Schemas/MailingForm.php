<?php

namespace App\Filament\Resources\Mailings\Schemas;

use App\Filament\Resources\Events\EventResource;
use App\Filament\Support\PersonPicker;
use App\Models\Event;
use App\Models\EventDocument;
use App\Models\Group;
use App\Models\Mailing;
use App\Models\MailTemplate;
use App\Models\Participation;
use App\Support\Mail\Letters;
use App\Support\Mail\Mailings;
use App\Support\Mail\Newsletter;
use App\Support\Mail\SendTimes;
use App\Support\People\Children;
use App\Support\People\GroupTree;
use App\Support\System\Docs;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class MailingForm
{
    /** @var array<string, array{mails: int, letters: int, excluded: int, families: int}> the previews of one request, by form state */
    private static array $summaries = [];

    public static function configure(Schema $schema): Schema
    {
        self::$summaries = []; // built anew for every request: the people may have changed in between

        return $schema->components([
            Section::make(__('admin.mail.mailing'))->columns(2)->schema([
                TextInput::make('name')->label(__('admin.mail.name'))->required(),
                Select::make('mail_template_id')->searchable()->label(__('admin.mail.template'))->placeholder(__('admin.mail.placeholders.template'))->required()
                    // A mailing is about nothing in particular or about an event: templates of other groups (invoice,
                    // registration, membership) and mails of the system have placeholders a mailing cannot fill.
                    ->options(fn (Get $get) => MailTemplate::forMailings(filled($get('recipients.event_id')))->get()->mapWithKeys(fn (MailTemplate $t) => [$t->id => $t->label().' · '.__('admin.mail.groups.'.$t->groupKey())])->sort(SORT_NATURAL | SORT_FLAG_CASE)->all())
                    ->helperText(__('admin.mail.mailing_templates_hint'))
                    // A template of the group newsletter suggests a newsletter (R26).
                    ->live()->afterStateUpdated(fn ($state, Set $set) => Newsletter::enabled() && MailTemplate::query()->whereKey((int) $state)->value('group') === 'newsletter' ? $set('is_newsletter', true) : null),
                // "Send from" with a quick choice to its right (package 21): a real point in time in the time zone of the settings.
                // G7: over the whole width, so that "Send from" shows the whole date and time.
                Grid::make(['default' => 1, 'sm' => 2])->columnSpanFull()->schema([
                    DateTimePicker::make('scheduled_at')->label(__('admin.mail.scheduled_at'))->seconds(false)->helperText(__('admin.mail.scheduled_at_hint')),
                    Select::make('send_time')->label(__('admin.mail.send_time'))->placeholder(__('admin.mail.send_time_placeholder'))->dehydrated(false)->live()
                        ->options(fn () => SendTimes::options())
                        ->afterStateUpdated(function ($state, Set $set): void {
                            $at = is_string($state) ? SendTimes::at($state) : null;
                            if ($at !== null) {
                                // $set goes through the state cast of the field, which takes UTC like the database and shows it locally.
                                $set('scheduled_at', $at->utc()->format('Y-m-d H:i:s'));
                            }
                            $set('send_time', null);
                        }),
                ]),
                FileUpload::make('attachments')->label(__('admin.mail.attachments'))->multiple()->disk('local')->directory(Mailings::ATTACHMENTS)->visibility('private')->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file) => Str::lower(Str::random(6)).'-'.Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)).'.'.$file->guessExtension())->maxSize(5120)->maxFiles(5)
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])->helperText(__('admin.mail.attachments_hint'))->columnSpanFull(),
                // Documents of an event (package 21): uploaded with the event; those of the chosen event come first.
                Select::make('document_ids')->label(__('admin.mail.event_documents'))->multiple()->searchable()->columnSpanFull()
                    ->options(fn (Get $get) => self::documentOptions(self::eventId($get)))
                    ->helperText(fn (Get $get) => self::documentsHint(self::eventId($get))),
            ]),
            // G36: one sentence and "More" (the technical page), and below the choice in words who gets the mailing.
            Section::make(__('admin.mail.recipients'))->columns(2)->description(new HtmlString(e(__('admin.mail.recipients_hint')).' <a href="'.e(Docs::url('operations/mailings')).'" target="_blank" rel="noopener" class="underline">'.e(__('admin.mail.more')).'</a>'))->schema([
                Checkbox::make('is_newsletter')->label(__('newsletter.mailing'))->helperText(__('newsletter.mailing_hint'))->live()->columnSpanFull()
                    // A newsletter goes only by e-mail: the locked check boxes show that state (on, off), not a stale one.
                    ->afterStateUpdated(function ($state, Set $set): void {
                        if ((bool) $state) {
                            $set('by_email', true);
                            $set('by_post', false);
                        }
                    })
                    ->visible(fn (?Mailing $record) => Newsletter::enabled() || (bool) $record?->is_newsletter),
                Select::make('recipients.group_ids')->searchable()->label(__('admin.group.plural'))->placeholder(__('admin.mail.placeholders.groups'))->multiple()->live()->options(fn () => GroupTree::options()),
                Select::make('recipients.event_id')->searchable()->label(__('admin.event.singular'))->placeholder(__('admin.mail.placeholders.event'))->live()->options(fn () => Event::query()->latest('starts_at')->pluck('title', 'id'))
                    // Statuses that do not occur at the new event drop out of the choice by themselves.
                    ->afterStateUpdated(fn ($state, Get $get, Set $set) => $set('recipients.statuses', array_values(array_intersect(self::strings($get('recipients.statuses')), array_keys(self::statusCounts(self::int($state))))))),
                // AND/OR between groups and event (124): only with both chosen.
                Radio::make('recipients.combine')->label(__('admin.mail.combine'))->options(__('admin.mail.combines'))->default('or')->inline()->live()->columnSpanFull()
                    ->helperText(__('admin.mail.combine_hint'))->dehydratedWhenHidden()
                    ->visible(fn (Get $get) => filled($get('recipients.group_ids')) && filled($get('recipients.event_id'))),
                Select::make('recipients.statuses')->label(__('admin.event.status'))->placeholder(__('admin.mail.placeholders.statuses'))->multiple()->live()->helperText(__('admin.mail.statuses_hint'))
                    ->options(fn (Get $get) => collect(self::statusCounts(self::eventId($get)))
                        ->mapWithKeys(fn (int $count, string $status) => [$status => __('events.status.'.$status).' ('.$count.')'])->all())
                    ->visible(fn (Get $get) => filled($get('recipients.event_id'))),
                // Package 22: single people in addition – a group or event clicked here is a fixed list of today.
                PersonPicker::make('recipients.person_ids')->label(__('person_picker.mailing_label'))->multiple()->fullAccessIn(['mailings'])->live()
                    ->helperText(__('person_picker.mailing_hint'))->columnSpanFull(),
                Select::make('routing')->visible(fn () => Children::used())->dehydratedWhenHidden()->label(__('admin.mail.routing'))->options(__('admin.mail.audiences'))->default('guardians')->required()->live()
                    ->helperText(fn (): string => Letters::text('admin.mail.routing_hint'))->hidden(fn (Get $get) => (bool) $get('is_newsletter')),
                // "Siblings in one mail" (127): only when a family has two or more children among the recipients.
                Checkbox::make('one_per_family')->label(__('admin.mail.one_per_family'))->default(true)->live()
                    ->helperText(fn (Get $get, ?Mailing $record) => __('admin.mail.one_per_family_hint', ['count' => self::summary($get)['families']]))
                    ->visible(fn (Get $get, ?Mailing $record) => ! (bool) $get('is_newsletter') && Children::used() && $get('routing') !== 'person' && self::summary($get)['families'] > 0),
                // The ways (126): e-mail and post, at least one; a newsletter only by e-mail.
                Checkbox::make('by_email')->label(__('admin.mail.by_email'))->default(true)->live()->visible(fn (): bool => Letters::used())->disabled(fn (Get $get) => (bool) $get('is_newsletter'))->dehydrated()
                    ->rule(fn (Get $get) => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                        if (! (bool) $value && ! (bool) $get('by_post') && ! (bool) $get('is_newsletter')) {
                            $fail(__('admin.mail.no_way'));
                        }
                    }),
                Checkbox::make('by_post')->label(__('admin.mail.by_post'))->default(true)->live()->visible(fn (): bool => Letters::used())->helperText(__('admin.mail.by_post_hint'))
                    ->disabled(fn (Get $get) => (bool) $get('is_newsletter'))->dehydrated(),
                Checkbox::make('edit_before_sending')->label(__('admin.mail.edit_before_sending')),
                TextEntry::make('preview_counts')->label(__('admin.mail.preview_counts'))->columnSpanFull()
                    ->state(fn (Get $get, ?Mailing $record) => self::audience($get).' '.Letters::text('admin.mail.preview_counts_text', self::summary($get)))
                    ->extraAttributes(['aria-live' => 'polite']),
            ]),
        ]);
    }

    /**
     * G36: the choice of recipients in words – "Goes to: members of "Team" and people registered for "Camp 2027"
     * (Confirmed); for children to their legal guardians." – for the preview below the choice.
     */
    public static function audience(Get $get): string
    {
        $quote = fn (string $name): string => app()->getLocale() === 'de' ? '„'.$name.'“' : '"'.$name.'"';
        $groupIds = self::ints($get('recipients.group_ids'));
        $groups = $groupIds === [] ? null : __('admin.mail.audience_sentence.groups', ['names' => Group::query()->whereKey($groupIds)->orderBy('name')->pluck('name')->map(fn ($n) => $quote(is_scalar($n) ? (string) $n : ''))->implode(', ')]);
        $eventId = self::eventId($get);
        $title = $eventId === null ? null : Event::query()->whereKey($eventId)->value('title');
        $statuses = array_map(fn (string $s) => (string) __('events.status.'.$s), self::strings($get('recipients.statuses')));
        $event = ! is_string($title) ? null : ($statuses === []
            ? __('admin.mail.audience_sentence.event', ['event' => $quote($title)])
            : __('admin.mail.audience_sentence.event_statuses', ['event' => $quote($title), 'statuses' => implode(', ', $statuses)]));
        $people = count(self::ints($get('recipients.person_ids')));

        $parts = $groups !== null && $event !== null && $get('recipients.combine') === 'and'
            ? [__('admin.mail.audience_sentence.and', ['event' => $event, 'groups' => $groups])]
            : array_values(array_filter([$groups, $event], fn ($part) => $part !== null));
        if ($people > 0) {
            $parts[] = trans_choice('admin.mail.audience_sentence.people', $people, ['count' => $people]);
        }
        if ((bool) $get('is_newsletter')) {
            array_unshift($parts, __('admin.mail.audience_sentence.newsletter'));
        }
        if ($parts === []) {
            return (string) __('admin.mail.audience_sentence.none');
        }
        $who = implode((string) __('admin.mail.audience_sentence.join'), array_map(fn ($p) => is_string($p) ? $p : '', $parts));
        $routing = in_array($get('routing'), ['person', 'both'], true) ? $get('routing') : 'guardians';
        if (Children::used() && ! (bool) $get('is_newsletter')) {
            $who .= '; '.__('admin.mail.audience_sentence.routing.'.$routing);
        }

        return __('admin.mail.audience_sentence.goes_to', ['who' => $who]).'.';
    }

    /**
     * The statuses that occur at an event, with their number of participations; none without an event.
     *
     * @return array<string, int>
     */
    public static function statusCounts(?int $eventId): array
    {
        if ($eventId === null) {
            return [];
        }

        $counts = [];
        foreach (Participation::query()->where('event_id', $eventId)->pluck('status') as $status) {
            if (is_string($status)) {
                $counts[$status] = ($counts[$status] ?? 0) + 1;
            }
        }
        ksort($counts);

        return $counts;
    }

    /**
     * The documents of all events by event; those of the chosen event first.
     *
     * @return array<string, array<int, string>>
     */
    public static function documentOptions(?int $eventId): array
    {
        $documents = EventDocument::query()->with('event')->orderBy('event_id')->orderBy('sort')->get()->filter(fn (EventDocument $d) => $d->event !== null);
        $groups = [];
        foreach ($documents->sortBy(fn (EventDocument $d) => $d->event_id === $eventId ? 0 : 1) as $d) {
            $groups[(string) $d->event?->title][$d->id] = $d->title;
        }

        return $groups;
    }

    private static function eventId(Get $get): ?int
    {
        return self::int($get('recipients.event_id'));
    }

    private static function int(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    /** @return list<int> */
    private static function ints(mixed $value): array
    {
        return is_array($value) ? array_values(array_map(intval(...), array_filter($value, is_numeric(...)))) : [];
    }

    /** @return list<string> */
    private static function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }

    private static function documentsHint(?int $eventId): HtmlString
    {
        $url = $eventId !== null && Event::query()->whereKey($eventId)->exists() ? EventResource::getUrl('edit', ['record' => $eventId]) : EventResource::getUrl('index');

        return new HtmlString(e(__('admin.mail.event_documents_hint')).' <a href="'.e($url).'" class="underline">'.e(__('admin.mail.event_documents_link')).'</a>');
    }

    /**
     * The preview of the form: the mailing as it stands, not saved.
     *
     * @return array{mails: int, letters: int, excluded: int, families: int}
     */
    private static function summary(Get $get): array
    {
        $newsletter = (bool) $get('is_newsletter');
        $recipients = [
            'group_ids' => self::ints($get('recipients.group_ids')),
            'event_id' => self::eventId($get),
            'statuses' => self::strings($get('recipients.statuses')),
            'person_ids' => self::ints($get('recipients.person_ids')),
            'combine' => $get('recipients.combine') === 'and' ? 'and' : 'or',
        ];
        $attributes = [
            'mail_template_id' => self::int($get('mail_template_id')), 'recipients' => $recipients, 'is_newsletter' => $newsletter,
            'routing' => in_array($get('routing'), ['person', 'both'], true) ? $get('routing') : 'guardians', 'one_per_family' => true,
            'by_email' => $newsletter || ! Letters::used() || (bool) $get('by_email'), 'by_post' => ! $newsletter && Letters::used() && (bool) $get('by_post'),
        ];
        $key = md5((string) json_encode($attributes));
        if (! isset(self::$summaries[$key])) {
            $empty = $recipients['group_ids'] === [] && $recipients['event_id'] === null && $recipients['person_ids'] === [] && ! $newsletter;
            self::$summaries[$key] = $empty ? ['mails' => 0, 'letters' => 0, 'excluded' => 0, 'families' => 0]
                : app(Mailings::class)->summary((new Mailing)->forceFill($attributes));
        }

        return self::$summaries[$key];
    }
}

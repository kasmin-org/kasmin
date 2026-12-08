<?php

namespace App\Filament\Resources\Mailings\Schemas;

use App\Models\Event;
use App\Models\EventDocument;
use App\Models\Group;
use App\Models\Mailing;
use App\Models\MailTemplate;
use App\Support\Mail\Mailings;
use App\Support\Mail\Newsletter;
use App\Support\People\Children;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class MailingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('admin.mail.mailing'))->columns(2)->schema([
                TextInput::make('name')->label(__('admin.mail.name'))->required(),
                Select::make('mail_template_id')->searchable()->label(__('admin.mail.template'))->required()
                    // A mailing is about nothing in particular or about an event: templates of other groups (invoice,
                    // registration, membership) and mails of the system have placeholders a mailing cannot fill.
                    ->options(fn ($get) => MailTemplate::forMailings(filled($get('recipients.event_id')))->get()->mapWithKeys(fn (MailTemplate $t) => [$t->id => $t->label().' · '.__('admin.mail.groups.'.$t->groupKey())])->sort(SORT_NATURAL | SORT_FLAG_CASE)->all())
                    ->helperText(__('admin.mail.mailing_templates_hint'))
                    // A template of the category newsletter suggests a newsletter (R26).
                    ->live()->afterStateUpdated(fn ($state, $set) => Newsletter::enabled() && MailTemplate::query()->whereKey((int) $state)->value('category') === 'newsletter' ? $set('is_newsletter', true) : null),
                DateTimePicker::make('scheduled_at')->label(__('admin.mail.scheduled_at'))->seconds(false),
                FileUpload::make('attachments')->label(__('admin.mail.attachments'))->multiple()->disk('local')->directory(Mailings::ATTACHMENTS)->visibility('private')->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file) => Str::lower(Str::random(6)).'-'.Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)).'.'.$file->guessExtension())->maxSize(5120)->maxFiles(5)
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])->helperText(__('admin.mail.attachments_hint'))->columnSpanFull(),
                Select::make('document_ids')->label(__('admin.event.documents'))->multiple()->options(fn () => EventDocument::query()->with('event')->get()->filter(fn (EventDocument $d) => $d->event !== null)->mapWithKeys(fn (EventDocument $d) => [$d->id => $d->event?->title.': '.$d->title])->all())->columnSpanFull(),
            ]),
            Section::make(__('admin.mail.recipients'))->columns(2)->schema([
                Checkbox::make('is_newsletter')->label(__('newsletter.mailing'))->helperText(__('newsletter.mailing_hint'))->live()->columnSpanFull()
                    ->visible(fn (?Mailing $record) => Newsletter::enabled() || (bool) $record?->is_newsletter),
                Select::make('recipients.group_ids')->searchable()->label(__('admin.group.plural'))->multiple()->options(fn () => Group::query()->pluck('name', 'id')),
                Select::make('recipients.event_id')->searchable()->label(__('admin.event.singular'))->live()->options(fn () => Event::query()->latest('starts_at')->pluck('title', 'id')),
                Select::make('recipients.statuses')->label(__('admin.event.status'))->multiple()->options(__('events.status')),
                Select::make('routing')->visible(fn () => Children::used())->dehydratedWhenHidden()->label(__('admin.mail.routing'))->options(__('admin.mail.audiences'))->default('guardians')->required()->hidden(fn ($get) => (bool) $get('is_newsletter')),
                Checkbox::make('one_per_family')->label(__('admin.mail.one_per_family'))->default(true)->hidden(fn ($get) => (bool) $get('is_newsletter') || ! Children::used()),
                Checkbox::make('edit_before_sending')->label(__('admin.mail.edit_before_sending')),
            ]),
        ]);
    }
}

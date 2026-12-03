<?php

namespace App\Filament\Resources\MailAccounts\Schemas;

use App\Models\MailAccount;
use App\Support\Auth\Permissions;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class MailAccountForm
{
    public static function configure(Schema $schema): Schema
    {
        $hint = fn (string $k) => ['heroicon-m-question-mark-circle', __('admin.mail.hints.'.$k)];

        return $schema->components([
            // The sender is stored next to the account (SenderProfile); the pages read and write it.
            Section::make(__('admin.mail.sender'))->description(__('admin.mail.sender_hint'))->columns(2)->schema([
                TextInput::make('from_name')->label(__('admin.mail.from_name'))->required()->maxLength(120),
                TextInput::make('from_address')->label(__('admin.mail.from_address'))->email()->required()->maxLength(254),
                TextInput::make('reply_to')->label(__('admin.mail.reply_to'))->email()->maxLength(254)->hintIcon(...$hint('reply_to')),
            ]),
            // Feedback round 02e (before: global settings): test mode as a toggle; the address only while it is on, then needed.
            // Stored next to the account (settings mail_test_address; empty = off), by the pages (SavesSender).
            Section::make(__('admin.mail.test_mode'))->description(__('admin.mail.test_mode_hint'))->columns(2)->visible(fn () => Permissions::administrator())->schema([
                Toggle::make('mail_test_mode')->label(__('admin.mail.test_mode_switch'))->live()->columnSpanFull(),
                TextInput::make('mail_test_address')->label(__('admin.mail.test_mode_address'))->email()->maxLength(254)
                    ->visible(fn ($get) => (bool) $get('mail_test_mode'))->required(fn ($get) => (bool) $get('mail_test_mode')),
            ]),
            // 02e: how mails leave Kasmin decides who signs with DKIM. Only for a relay without signature and for direct
            // delivery Kasmin signs, so only then the DKIM fields are shown (hidden fields are not saved: data kept from
            // before stays as it is, unused).
            Section::make(__('admin.mail.account'))->columns(2)->schema([
                Radio::make('delivery')->label(__('admin.mail.delivery_via'))->options([
                    'smtp' => __('admin.mail.delivery_provider'), 'relay' => __('admin.mail.delivery_relay'), 'direct' => __('admin.mail.delivery_direct'),
                ])->descriptions([
                    'smtp' => __('admin.mail.delivery_provider_hint'), 'relay' => __('admin.mail.delivery_relay_hint'), 'direct' => __('admin.mail.delivery_direct_hint'),
                ])->default('smtp')->required()->in(MailAccount::DELIVERIES)->live()->columnSpanFull(),
            ]),
            Section::make('DKIM')->description(__('admin.mail.dkim_signing_hint'))->columns(2)
                ->visible(fn ($get) => in_array($get('delivery'), ['relay', 'direct'], true))->schema([
                    TextInput::make('dkim_domain')->label(__('admin.mail.dkim_domain'))->maxLength(253)->helperText(__('admin.mail.dkim_domain_hint')),
                    TextInput::make('dkim_selector')->label(__('admin.mail.dkim_selector'))->alphaDash()->maxLength(63)->helperText(__('admin.mail.dkim_selector_hint')),
                ]),
            Section::make('SMTP')->columns(2)->visible(fn ($get) => $get('delivery') !== 'direct')->schema([
                TextInput::make('smtp_host')->label(__('admin.mail.host'))->required(),
                TextInput::make('smtp_port')->label(__('admin.mail.port'))->numeric()->default(465)->required(),
                Select::make('smtp_encryption')->label(__('admin.mail.encryption'))->options(['ssl' => 'SSL/TLS (465)', 'tls' => 'STARTTLS (587)'])->default('ssl')->required(),
                TextInput::make('smtp_username')->label(__('admin.mail.username')),
                TextInput::make('smtp_password')->label(__('admin.mail.password'))->password()->revealable()->dehydrated(fn ($state) => filled($state)),
            ]),
            Section::make('IMAP')->description(__('admin.mail.imap_hint'))->columns(2)->schema([
                TextInput::make('imap_host')->label(__('admin.mail.host')),
                TextInput::make('imap_port')->label(__('admin.mail.port'))->numeric()->default(993),
                TextInput::make('imap_username')->label(__('admin.mail.username')),
                TextInput::make('imap_password')->label(__('admin.mail.password'))->password()->revealable()->dehydrated(fn ($state) => filled($state)),
                TextInput::make('imap_sent_folder')->label(__('admin.mail.sent_folder'))->hintIcon(...$hint('sent_folder')),
            ]),
            Section::make(__('admin.mail.rate_limits'))->description(__('admin.mail.hints.rate_limits'))->columns(3)->schema([
                TextInput::make('rate_per_minute')->label(__('admin.mail.per_minute'))->numeric()->minValue(1),
                TextInput::make('rate_per_hour')->label(__('admin.mail.per_hour'))->numeric()->minValue(1),
                TextInput::make('rate_per_day')->label(__('admin.mail.per_day'))->numeric()->minValue(1),
            ]),
        ]);
    }
}

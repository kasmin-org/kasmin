<?php

namespace App\Filament\Resources\MailAccounts\Schemas;

use App\Filament\Resources\MailAccounts\Pages\EditMailAccount;
use App\Models\MailAccount;
use App\Support\Auth\Permissions;
use App\Support\Install\MailSuggestions;
use App\Support\Mail\MailEncryption;
use App\Support\Settings;
use App\Support\System\PublicUrl;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class MailAccountForm
{
    public static function configure(Schema $schema): Schema
    {
        $hint = fn (string $k) => ['heroicon-m-question-mark-circle', __('admin.mail.hints.'.$k)];
        $livewire = $schema->getLivewire();

        return $schema->components([
            // The sender is stored next to the account (SenderProfile); the pages read and write it.
            Section::make(__('admin.mail.sender'))->description(__('admin.mail.sender_hint'))->columns(2)->schema([
                TextInput::make('from_name')->label(__('admin.mail.from_name'))->required()->maxLength(120)
                    ->default(fn () => MailSuggestions::senderName(self::text(Settings::get('organisation_name')))),
                TextInput::make('from_address')->label(__('admin.mail.from_address'))->email()->required()->maxLength(254)
                    ->default(fn () => MailSuggestions::senderAddress(self::publicUrl())),
                TextInput::make('reply_to')->label(__('admin.mail.reply_to'))->email()->maxLength(254)->hintIcon(...$hint('reply_to')),
            ]),
            // Feedback round 02e (before: global settings): the address only while it is on, then needed. Stored next to the
            // account (settings mail_test_address; empty = off). N5: on the mail page a switch that takes effect at once, with
            // the address as its value (EditMailAccount); while the account is created, a check box of the form (SavesSender).
            $livewire instanceof EditMailAccount
                ? $livewire->testModeSection()
                : Section::make(__('admin.mail.test_mode'))->description(__('admin.mail.test_mode_hint'))->columns(2)->visible(fn () => Permissions::administrator())->schema([
                    Checkbox::make('mail_test_mode')->label(__('admin.mail.test_mode_switch'))->live()->columnSpanFull(),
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
            // N2 (C): the same proposals, defaults and warning as step 5 of the web installer (MailSuggestions, MailEncryption).
            Section::make('SMTP')->columns(2)->visible(fn ($get) => $get('delivery') !== 'direct')->schema([
                TextInput::make('smtp_host')->label(__('admin.mail.host'))->required()->live(onBlur: true)
                    ->datalist(fn () => MailSuggestions::hosts(self::publicUrl(), request()->server->all()))
                    ->helperText(fn () => ($proposals = MailSuggestions::proposals(self::publicUrl(), request()->server->all())) === [] ? null
                        : __('install.mail.suggestions').' '.implode(', ', array_map(fn (array $p): string => $p['host'].' ('.$p['origin'].')', $proposals))),
                // N10 (11): a port of the other kind of TLS gets a hint (no refusal).
                TextInput::make('smtp_port')->label(__('admin.mail.port'))->numeric()->default(MailEncryption::DEFAULT_PORT)->required()->live(onBlur: true)
                    ->helperText(fn (Get $get) => MailEncryption::mismatch(self::text($get('smtp_encryption')), self::text($get('smtp_port')))
                        ? new HtmlString('<span style="display:block;background:#fffbeb;color:#1c1917;border-left:4px solid #b45309;padding:.4rem .6rem;border-radius:.4rem" data-port-mismatch>'.e(__('install.mail.port_mismatch')).'</span>') : null),
                // N10 (11): changing the encryption sets the usual port, as long as the port is the usual one of the encryption before (or empty).
                Select::make('smtp_encryption')->label(__('admin.mail.encryption'))->options(fn () => MailEncryption::options())->default(MailEncryption::DEFAULT)->required()->live()
                    ->in(MailEncryption::VALUES)
                    ->afterStateUpdated(fn (mixed $state, mixed $old, Get $get, Set $set) => $set('smtp_port', MailEncryption::portAfterChange(self::text($old), self::text($state), self::text($get('smtp_port')))))
                    ->helperText(fn (Get $get) => MailSuggestions::warn(self::text($get('smtp_encryption')), self::text($get('smtp_host')), request()->server->all())
                        ? new HtmlString('<span style="display:block;background:#fffbeb;color:#1c1917;border-left:4px solid #b45309;padding:.4rem .6rem;border-radius:.4rem" data-mail-warning>'.e(__('install.mail.unencrypted_warning')).'</span>') : null),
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

    /** The public address of this installation (N2: the proposals start from it). */
    private static function publicUrl(): string
    {
        return PublicUrl::get() ?? url('/');
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}

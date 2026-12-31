<?php

namespace App\Filament\Resources\MailAccounts\Schemas;

use App\Filament\Resources\MailAccounts\Pages\CreateMailAccount;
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
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;

class MailAccountForm
{
    public static function configure(Schema $schema): Schema
    {
        $hint = fn (string $k) => ['heroicon-m-question-mark-circle', __('admin.mail.hints.'.$k)];
        $livewire = $schema->getLivewire();

        // One column: every section over the full width, the explanations need the room.
        return $schema->columns(1)->components([
            // The sender is part of the account (name, address, reply-to); only administrators reach this page.
            Section::make(__('admin.mail.sender'))->description(__('admin.mail.sender_hint'))->columns(['default' => 1, 'md' => 3])->schema([
                TextInput::make('from_name')->label(__('admin.mail.from_name'))->required()->maxLength(120)
                    ->default(fn () => MailSuggestions::senderName(self::text(Settings::get('organisation_name')))),
                TextInput::make('from_address')->label(__('admin.mail.from_address'))->email()->required()->maxLength(254)->live(onBlur: true)
                    ->default(fn () => MailSuggestions::senderAddress(self::publicUrl())),
                TextInput::make('reply_to')->label(__('admin.mail.reply_to'))->email()->maxLength(254)->hintIcon(...$hint('reply_to')),
            ]),
            // The address only while it is on, then needed. Stored next to the
            // account (settings mail_test_address; empty = off). On the mail page a switch that takes effect at once, with
            // the address as its value (EditMailAccount); while the account is created, a check box of the form (SavesSender).
            $livewire instanceof EditMailAccount
                ? $livewire->testModeSection()
                : Section::make(__('admin.mail.test_mode'))->description(__('admin.mail.test_mode_hint'))->columns(2)->visible(fn () => Permissions::administrator())->schema([
                    Checkbox::make('mail_test_mode')->label(__('admin.mail.test_mode_switch'))->live()->columnSpanFull(),
                    TextInput::make('mail_test_address')->label(__('admin.mail.test_mode_address'))->email()->maxLength(254)
                        ->visible(fn ($get) => (bool) $get('mail_test_mode'))->required(fn ($get) => (bool) $get('mail_test_mode')),
                ]),
            Section::make(__('admin.mail.account'))->columns(2)->schema([
                Radio::make('delivery')->label(__('admin.mail.delivery_via'))->options([
                    'smtp' => __('admin.mail.delivery_provider'), 'direct' => __('admin.mail.delivery_direct'),
                ])->descriptions([
                    'smtp' => __('admin.mail.delivery_provider_hint'), 'direct' => __('admin.mail.delivery_direct_hint'),
                ])->default('smtp')->required()->in(MailAccount::DELIVERIES)->live()->columnSpanFull(),
                // Direct delivery is checked as soon as it is chosen: the page shows what works, and what to enter where.
                View::make('filament.mail.direct-checks')->visible(fn (Get $get): bool => $get('delivery') === 'direct')->columnSpanFull(),
            ]),
            // Kasmin signs with DKIM only in direct delivery, so only then the fields are shown (hidden fields are not saved).
            Section::make('DKIM')->columns(['default' => 1, 'md' => 2])->visible(fn (Get $get): bool => $get('delivery') === 'direct')->schema([
                Checkbox::make('dkim_enabled')->label(__('admin.mail.dkim_switch'))->helperText(__('admin.mail.dkim_switch_hint'))->live()->columnSpanFull()
                    ->afterStateUpdated(fn (mixed $state) => self::page($livewire)?->dkimSwitched($state === true)),
                TextInput::make('dkim_selector')->label(__('admin.mail.dkim_selector'))->helperText(__('admin.mail.dkim_selector_hint'))->required()->maxLength(63)
                    ->regex('/^[A-Za-z0-9]([A-Za-z0-9_-]*[A-Za-z0-9])?$/')->validationMessages(['regex' => __('install.mail.selector_invalid')])->visible(fn (Get $get): bool => $get('dkim_enabled') === true)
                    ->live(onBlur: true)->afterStateUpdated(fn () => self::page($livewire)?->dkimChanged()),
                TextInput::make('dkim_domain')->label(__('admin.mail.dkim_domain'))->maxLength(253)->helperText(__('admin.mail.dkim_domain_hint'))->visible(fn (Get $get): bool => $get('dkim_enabled') === true)
                    ->live(onBlur: true)->afterStateUpdated(fn () => self::page($livewire)?->dkimChanged()),
                View::make('filament.mail.direct-dkim')->visible(fn (Get $get): bool => $get('dkim_enabled') === true)->columnSpanFull(),
            ]),
            // The same proposals, defaults and warning as step 5 of the web installer (MailSuggestions, MailEncryption).
            Section::make('SMTP')->columns(['default' => 1, 'md' => 8])->visible(fn ($get) => $get('delivery') !== 'direct')->schema([
                // Server, port and encryption in one row, user name and password in the next; the proposals are buttons.
                TextInput::make('smtp_host')->label(__('admin.mail.host'))->required()->live(onBlur: true)->columnSpan(['md' => 4])
                    ->helperText(fn (): ?HtmlString => self::proposalButtons()),
                // A port of the other kind of TLS gets a hint (no refusal).
                TextInput::make('smtp_port')->label(__('admin.mail.port'))->numeric()->integer()->minValue(1)->maxValue(65535)->default(MailEncryption::DEFAULT_PORT)->required()->live(onBlur: true)
                    ->helperText(fn (Get $get) => MailEncryption::mismatch(self::text($get('smtp_encryption')), self::text($get('smtp_port')))
                        ? new HtmlString('<span style="display:block;background:#fffbeb;color:#1c1917;border-left:4px solid #b45309;padding:.4rem .6rem;border-radius:.4rem" data-port-mismatch>'.e(__('install.mail.port_mismatch')).'</span>') : null),
                // Changing the encryption sets the usual port, as long as the port is the usual one of the encryption before (or empty).
                Select::make('smtp_encryption')->label(__('admin.mail.encryption'))->options(fn () => MailEncryption::options())->default(MailEncryption::DEFAULT)->required()->live()
                    ->in(MailEncryption::VALUES)->columnSpan(['md' => 3])
                    ->afterStateUpdated(fn (mixed $state, mixed $old, Get $get, Set $set) => $set('smtp_port', MailEncryption::portAfterChange(self::text($old), self::text($state), self::text($get('smtp_port')))))
                    ->helperText(fn (Get $get) => MailSuggestions::warn(self::text($get('smtp_encryption')), self::text($get('smtp_host')), request()->server->all())
                        ? new HtmlString('<span style="display:block;background:#fffbeb;color:#1c1917;border-left:4px solid #b45309;padding:.4rem .6rem;border-radius:.4rem" data-mail-warning>'.e(__('install.mail.unencrypted_warning')).'</span>') : null),
                TextInput::make('smtp_username')->label(__('admin.mail.username'))->helperText(__('admin.mail.login_optional_hint'))->columnSpan(['md' => 4]),
                TextInput::make('smtp_password')->label(__('admin.mail.password'))->password()->revealable()->dehydrated(fn ($state) => filled($state))->columnSpan(['md' => 4]),
            ]),
            Section::make('IMAP')->description(__('admin.mail.imap_hint'))->columns(['default' => 1, 'md' => 4])->schema([
                TextInput::make('imap_host')->label(__('admin.mail.host'))->columnSpan(['md' => 3]),
                TextInput::make('imap_port')->label(__('admin.mail.port'))->numeric()->integer()->minValue(1)->maxValue(65535)->default(993),
                TextInput::make('imap_username')->label(__('admin.mail.username'))->columnSpan(['md' => 2]),
                TextInput::make('imap_password')->label(__('admin.mail.password'))->password()->revealable()->dehydrated(fn ($state) => filled($state))->columnSpan(['md' => 2]),
                TextInput::make('imap_sent_folder')->label(__('admin.mail.sent_folder'))->hintIcon(...$hint('sent_folder'))->columnSpan(['md' => 2]),
            ]),
            Section::make(__('admin.mail.rate_limits'))->description(__('admin.mail.hints.rate_limits'))->columns(3)->schema([
                TextInput::make('rate_per_minute')->label(__('admin.mail.per_minute'))->numeric()->integer()->minValue(1),
                TextInput::make('rate_per_hour')->label(__('admin.mail.per_hour'))->numeric()->integer()->minValue(1),
                TextInput::make('rate_per_day')->label(__('admin.mail.per_day'))->numeric()->integer()->minValue(1),
            ]),
        ]);
    }

    private static function page(mixed $livewire): EditMailAccount|CreateMailAccount|null
    {
        return $livewire instanceof EditMailAccount || $livewire instanceof CreateMailAccount ? $livewire : null;
    }

    /** The proposals for the mail server as names to click; where each comes from is its tooltip. */
    private static function proposalButtons(): ?HtmlString
    {
        $proposals = MailSuggestions::proposals(self::publicUrl(), request()->server->all());
        if ($proposals === []) {
            return null;
        }
        $buttons = array_map(fn (array $p): string => '<button type="button" class="min-h-11 underline md:min-h-0" title="'.e($p['origin']).'" x-on:click="$wire.set(\'data.smtp_host\', '
            .e(Js::from($p['host'])->toHtml()).')">'.e($p['host']).'</button>', $proposals);

        return new HtmlString('<span class="flex flex-wrap items-center gap-x-3" data-mail-proposals>'.e(__('admin.mail.suggestions')).' '.implode(' ', $buttons).'</span>');
    }

    /** The public address of this installation (the proposals start from it). */
    private static function publicUrl(): string
    {
        return PublicUrl::get() ?? url('/');
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}

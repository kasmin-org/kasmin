<?php

namespace App\Filament\Pages;

use App\Filament\Support\CheckOnBlur;
use App\Filament\Support\Functions;
use App\Filament\Support\InArea;
use App\Filament\Support\OptionalEnd;
use App\Filament\Support\SettingsPage;
use App\Filament\Support\Switches\InstantSwitch;
use App\Models\Person;
use App\Support\Auth\Permissions;
use App\Support\Automations\Approvals;
use App\Support\Backup\RemoteBackup;
use App\Support\Install\CampDefaults;
use App\Support\Install\ChildrenDefaults;
use App\Support\Language;
use App\Support\Mail\Letters;
use App\Support\People\Children;
use App\Support\People\CoreFields;
use App\Support\Places\Places;
use App\Support\Proxy\CloudflareIps;
use App\Support\Proxy\Proxy;
use App\Support\Proxy\ProxyMonitor;
use App\Support\Settings;
use App\Support\System\AutoUpdate;
use App\Support\System\PublicAddress;
use App\Support\System\PublicUrl;
use App\Support\System\SystemNotifications;
use App\Support\System\Updater;
use App\Support\Webhooks\Webhooks;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\View;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use RuntimeException;

/**
 * Global settings, for administrators only, from what everybody needs to what few need: the switches without settings of their own (letters,
 * postal codes), children and legal guardians, what is switched on other pages, language, address and time zone, messages and approvals,
 * automatic updates, backups, AI assistants, and "Technical" with the reverse proxy (a switch with values) and the webhooks.
 */
class GlobalSettingsPage extends SettingsPage
{
    use InArea;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static ?string $slug = 'settings/global';

    /** The secrets of the backups: stored encrypted, never shown. */
    private const array SECRETS = ['backup_remote_password', 'backup_passphrase'];

    public static function getNavigationLabel(): string
    {
        return __('admin.settings.global_page');
    }

    public function getTitle(): string
    {
        return __('admin.settings.global_page');
    }

    public static function canAccess(): bool
    {
        $person = auth()->user();

        return $person instanceof Person && (Permissions::administrator());
    }

    protected static function keys(): array
    {
        return ['default_locale', 'public_url', 'backup_keep', 'timezone', 'digest_time', 'approval_days', 'min_login_age',
            'approval_summary_time', 'ai_processing', 'backup_remote_url', 'backup_remote_user', 'auto_update_days', 'auto_update_time'];
    }

    protected static function section(): string
    {
        return 'global';
    }

    protected function instantSwitches(): array
    {
        $admin = fn () => Permissions::administrator();

        return [
            // "Use children and legal guardians"; off only while nobody has a running legal guardian (checked by Children::set).
            Children::SETTING => InstantSwitch::make(Children::SETTING, fn () => Children::used(), fn (bool $on) => Children::set($on, 'global'))
                ->confirm(fn (bool $on) => __($on ? 'switches.children.on' : 'switches.children.off').($on && CoreFields::required('email') ? ' '.__('switches.children.email') : ''))->allowed($admin)->reloads(),
            // Letters by post; off only while no letter waits (checked by Letters::set).
            Letters::SETTING => InstantSwitch::make(Letters::SETTING, fn () => Letters::used(), fn (bool $on) => Letters::set($on, 'global'))
                ->confirm(fn (bool $on) => $on ? null : Letters::consequences())->allowed($admin)->reloads(),
            // Postal code and town offer each other in every address; the lists are renewed by the cron job.
            Places::SETTING => InstantSwitch::make(Places::SETTING, fn () => Places::used(), fn (bool $on) => Settings::setSwitch(Places::SETTING, $on, 'global'))->allowed($admin),
            // A switch with values – the kind of proxy and its addresses in a dialog.
            Proxy::ENABLED => InstantSwitch::make(Proxy::ENABLED, fn () => Settings::bool(Proxy::ENABLED), fn (bool $on, array $values) => $this->storeProxy($on, $values))
                ->values(fn () => $this->proxyFields(), fn () => [Proxy::TYPE => Settings::get(Proxy::TYPE), Proxy::ADDRESSES => Settings::get(Proxy::ADDRESSES)],
                    fn () => self::proxySummary(), __('switches.proxy.off'))->allowed($admin),
            // Only they who need them see the webhooks; off only while no active automation calls one (checked by Webhooks::set).
            Webhooks::SETTING => InstantSwitch::make(Webhooks::SETTING, fn () => Webhooks::used(), fn (bool $on) => Webhooks::set($on, 'global'))
                ->confirm(fn (bool $on) => $on ? null : Webhooks::consequences())->allowed($admin)->reloads(),
            // The copy of the backups outside the server: on, it needs its address and a passphrase (RemoteBackup::configured()).
            RemoteBackup::ENABLED => InstantSwitch::make(RemoteBackup::ENABLED, fn () => RemoteBackup::enabled(), fn (bool $on) => RemoteBackup::enable($on, 'global'))
                ->confirm(fn (bool $on) => ! $on && RemoteBackup::configured() ? __('system.backup.remote_switch_off') : null)->allowed($admin),
            // Only where Kasmin can update itself (not in the Docker image); there it shows "off", whatever is stored.
            'auto_update' => InstantSwitch::make('auto_update', fn () => Settings::bool('auto_update') && app(Updater::class)->available(), fn (bool $on) => Settings::setSwitch('auto_update', $on, 'global'))->allowed(fn () => Permissions::administrator() && app(Updater::class)->available()),
        ];
    }

    /**
     * "Create children content" and "Create camp content" – what the installer adds with "Club with children"
     * (ChildrenDefaults) and "Camp" (CampDefaults): only what is missing, nothing is changed or created twice.
     */
    private static function contentAction(string $name): Action
    {
        return Action::make($name)->label(__('people.'.$name.'.action'))->icon('heroicon-o-plus-circle')->color('gray')
            ->requiresConfirmation()->modalDescription(__('people.'.$name.'.confirm'))->modalSubmitActionLabel(__('people.content.submit'))
            ->visible(fn () => Permissions::administrator() && Children::used())
            ->action(function () use ($name): void {
                $locale = Settings::get('default_locale') === 'en' ? 'en' : 'de';
                $text = self::createdText($name === 'camp_content' ? app(CampDefaults::class)->install($locale) : app(ChildrenDefaults::class)->install($locale));
                Notification::make()->success()->title(__('people.content.'.($text === null ? 'nothing' : 'done')))->body($text)->send();
            });
    }

    /**
     * What was created, in words: "one form, 4 mail templates."; null for nothing.
     *
     * @param  array<string, int>  $created
     */
    public static function createdText(array $created): ?string
    {
        $created = array_filter($created, fn (int $count): bool => $count > 0);
        $parts = array_map(fn (int $count, string $what): string => trans_choice('people.content.created.'.$what, $count, ['count' => $count]), $created, array_keys($created));

        return $parts === [] ? null : implode(', ', $parts).'.';
    }

    protected function sections(): array
    {
        $hint = fn (string $key) => self::hint($key);
        $admin = fn () => Permissions::administrator();
        $time = '/^([01]\d|2[0-3]):[0-5]\d$/';

        return [
            // Only switches without settings of their own; every other one stands directly above its settings.
            $this->switchesSection([
                Toggle::make(Letters::SETTING)->label(__('letters.switch.use'))->helperText(__('letters.switch.use_hint')),
                Toggle::make(Places::SETTING)->label(__('places.use'))->helperText(__('places.use_hint')),
            ])->visible($admin),
            Section::make(__('admin.settings.families'))->visible($admin)->schema([
                ...$this->instant([Toggle::make(Children::SETTING)->label(__('people.children_switch.use'))->helperText(__('people.children_switch.use_hint'))]),
                $this->settingsOf(Children::SETTING, [
                    TextInput::make('min_login_age')->label(__('admin.settings.min_login_age'))->numeric()->integer()->minValue(6)->maxValue(18)->required()->helperText(__('admin.settings.min_login_age_hint')),
                    // Switched on after an installation without children – the children content can be added at any time.
                    Actions::make([self::contentAction('children_content'), self::contentAction('camp_content')])->key('children-content')->columnSpanFull(),
                ]),
            ]),
            // What is switched on and off on other pages, with its state.
            $this->withoutSave(Section::make(__('switches.elsewhere.title'))->description(__('switches.elsewhere.hint'))->visible(fn (): bool => Functions::elsewhere() !== [])
                ->schema([View::make('filament.functions')])),
            Section::make(__('admin.settings.system'))->visible($admin)->columns(3)->schema([
                Select::make('default_locale')->label(__('admin.settings.language'))->options(['de' => 'Deutsch', 'en' => 'English'])->required()->selectablePlaceholder(false)->hintIcon(...$hint('language')),
                // Required – every link of a mail depends on it; without one so far, the proposal is filled in for confirmation.
                TextInput::make('public_url')->label(__('admin.settings.public_url'))->required()->maxLength(200)->placeholder('https://club.example.org')->hintIcon(...$hint('public_url'))
                    ->helperText(fn () => PublicUrl::missing() ? __('system.public_url.proposed') : null)
                    ->rule(new PublicAddress),
                Select::make('timezone')->label(__('admin.settings.timezone'))->searchable()->placeholder('UTC')->options(fn () => array_combine(timezone_identifiers_list(), timezone_identifiers_list()))->hintIcon(...$hint('timezone_shown')),
            ]),
            Section::make(__('admin.settings.messages'))->visible($admin)->columns(3)->schema([
                TextInput::make('digest_time')->label(__('admin.settings.digest_time'))->regex($time)->validationMessages(['regex' => __('check.time')])->placeholder('07:00'),
                TextInput::make('approval_days')->label(__('admin.settings.approval_days'))->numeric()->integer()->minValue(1)->maxValue(60)->placeholder('7'),
                OptionalEnd::make(TextInput::make('approval_summary_time')->regex('/^\s*([01]\d|2[0-3]):[0-5]\d(\s*,\s*([01]\d|2[0-3]):[0-5]\d)*\s*$/')->placeholder('07:00')->validationMessages(['regex' => __('check.times')]),
                    __('admin.settings.approval_summary_time'), __('admin.settings.approval_summary_off'), none: '', proposal: '07:00', hint: $hint('approval_summary_time')),
            ]),
            Section::make(__('system.auto_update.title'))->visible($admin)->schema([
                ...$this->instant([Toggle::make('auto_update')->label(__('system.auto_update.enabled'))->helperText(fn (): string => self::updateHint())]),
                $this->settingsOf('auto_update', [
                    TextInput::make('auto_update_days')->label(__('system.auto_update.days'))->numeric()->integer()->minValue(0)->maxValue(90)->required(),
                    // 0.47.2: also the time of the daily check of GitHub, which goes on at the stored time while the switch is off.
                    TextInput::make('auto_update_time')->label(__('system.auto_update.time'))->regex($time)->validationMessages(['regex' => __('check.time')])->required()->helperText(__('system.auto_update.time_hint')),
                ]),
            ]),
            Section::make(__('system.backup.section'))->visible($admin)->columns(['md' => 2])->schema([
                TextInput::make('backup_keep')->label(__('admin.settings.backup_keep'))->numeric()->integer()->minValue(1)->maxValue(90)->required()->helperText(__('admin.settings.backup_keep_hint')),
                // Above the switch: encrypted backups are also downloaded, without any copy outside the server.
                TextInput::make('backup_passphrase')->label(__('system.backup.passphrase'))->validationAttribute(__('system.backup.passphrase'))->password()->minLength(12)->maxLength(200)->placeholder(fn () => RemoteBackup::hasPassphrase() ? __('system.backup.kept') : null)
                    ->required(fn (): bool => RemoteBackup::enabled() && ! RemoteBackup::hasPassphrase())->helperText(__('system.backup.passphrase_hint')),
                ...$this->instant([Toggle::make(RemoteBackup::ENABLED)->label(__('system.backup.remote'))->helperText(__('system.backup.remote_hint'))->columnSpanFull()]),
                Text::make(fn () => __('system.backup.'.self::remoteHint()))->color(fn (): string => self::remoteHint() === 'remote_ready' ? 'warning' : 'danger')->columnSpanFull()
                    ->visible(fn (): bool => self::remoteHint() !== null),
                $this->settingsOf(RemoteBackup::ENABLED, [
                    TextInput::make('backup_remote_url')->label(__('system.backup.url'))->validationAttribute(__('system.backup.url'))->url()->startsWith('https://')->maxLength(500)->required()->placeholder('https://cloud.example.org/remote.php/dav/files/name/backups')->columnSpanFull(),
                    TextInput::make('backup_remote_user')->label(__('system.backup.user'))->maxLength(200),
                    TextInput::make('backup_remote_password')->label(__('system.backup.password'))->password()->maxLength(200)->placeholder(fn () => RemoteBackup::secret('backup_remote_password') !== '' ? __('system.backup.kept') : null),
                ]),
            ]),
            Section::make(__('admin.settings.ai'))->visible($admin)->schema([
                Radio::make('ai_processing')->label(__('admin.settings.ai_processing'))->options(__('admin.settings.ai_options'))->required()
                    ->helperText(__('admin.settings.ai_hint')),
            ]),
            // Rarely needed, and only for whoever runs the server or connects other programs: last.
            $this->switchesSection([
                Toggle::make(Proxy::ENABLED)->label(__('proxy.enabled'))->helperText(__('proxy.section_hint')),
                Toggle::make(Webhooks::SETTING)->label(__('webhooks.switch.use'))->helperText(__('webhooks.switch.use_hint')),
            ], __('proxy.technical'), __('proxy.technical_hint'), 'technical')->id('proxy')->visible($admin),
        ];
    }

    /** What the automatic updates do, with the stored days and time; in Docker, why they cannot be switched on. */
    private static function updateHint(): string
    {
        if (! app(Updater::class)->available()) {
            return (string) __('system.auto_update.docker');
        }
        $days = Settings::int('auto_update_days');
        $time = vsprintf('%02d:%02d', AutoUpdate::timeOfDay());

        return Settings::bool('auto_update') ? trans_choice('system.auto_update.when', $days, ['count' => $days, 'time' => $time]).' '.__('system.auto_update.hint') : (string) __('system.auto_update.when_off', ['time' => $time]);
    }

    /**
     * The dialog of the proxy: its kind, the explanation and, except for Cloudflare, its addresses.
     *
     * @return list<mixed>
     */
    private function proxyFields(): array
    {
        return [
            Radio::make(Proxy::TYPE)->label(__('proxy.type'))->live()->options(fn () => (array) __('proxy.types'))->required()->in(Proxy::TYPES),
            Text::make(fn ($get) => self::proxyExplanation($get(Proxy::TYPE)))->visible(fn ($get) => in_array($get(Proxy::TYPE), Proxy::TYPES, true)),
            CheckOnBlur::apply(TextInput::make(Proxy::ADDRESSES))->label(__('proxy.addresses'))->helperText(__('proxy.addresses_hint'))->maxLength(1000)->placeholder('127.0.0.1')
                ->visible(fn ($get) => in_array($get(Proxy::TYPE), Proxy::TYPES, true) && $get(Proxy::TYPE) !== 'cloudflare')
                ->required(fn ($get) => $get(Proxy::TYPE) !== 'cloudflare')
                ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                    $parsed = Proxy::parse((string) $value);
                    if ($parsed['invalid'] !== []) {
                        $fail(__('proxy.addresses_invalid', ['entries' => implode(', ', $parsed['invalid'])]));
                    } elseif (count($parsed['valid']) > Proxy::MAX_ADDRESSES) {
                        $fail(__('proxy.addresses_too_many', ['max' => Proxy::MAX_ADDRESSES]));
                    }
                }),
        ];
    }

    /** "Own proxy · 127.0.0.1" next to the switch while it is on. */
    private static function proxySummary(): ?string
    {
        $current = ProxyMonitor::current();
        if (! $current['enabled'] || ! is_string($current['type'])) {
            return null;
        }
        $type = (string) (((array) __('proxy.types'))[$current['type']] ?? $current['type']);

        return $current['type'] === 'cloudflare' || $current['addresses'] === '' ? $type : $type.' · '.$current['addresses'];
    }

    /**
     * Saves the proxy settings (switch and values together), with the old and the new ones in the audit log (ProxyMonitor);
     * for Cloudflare the list of its addresses is fetched at once.
     *
     * @param  array<string, mixed>  $values
     */
    private function storeProxy(bool $on, array $values): void
    {
        $before = ProxyMonitor::current();
        if ($on) {
            $type = (string) ($values[Proxy::TYPE] ?? '');
            if (! in_array($type, Proxy::TYPES, true)) {
                throw new RuntimeException((string) __('proxy.type'));
            }
            $addresses = Proxy::parse((string) ($values[Proxy::ADDRESSES] ?? ''));
            if ($type !== 'cloudflare' && ($addresses['valid'] === [] || $addresses['invalid'] !== [] || count($addresses['valid']) > Proxy::MAX_ADDRESSES)) {
                throw new RuntimeException((string) __('proxy.addresses_invalid', ['entries' => implode(', ', $addresses['invalid'])]));
            }
            Settings::set(Proxy::TYPE, $type);
            if ($type !== 'cloudflare') {
                Settings::set(Proxy::ADDRESSES, implode(', ', $addresses['valid']));
            }
        }
        Settings::set(Proxy::ENABLED, $on ? '1' : '0');
        $fetched = app(ProxyMonitor::class)->saved($before);
        if ($fetched === false) {
            Notification::make()->title(__('proxy.fetch_failed', ['error' => CloudflareIps::error() ?? '–']))->warning()->persistent()->send();
        } elseif ($fetched === true) {
            Notification::make()->title(__('proxy.fetched', ['count' => count(CloudflareIps::ranges())]))->success()->send();
        }
    }

    /** The explanation of a kind of proxy below its choice: what Kasmin trusts, what the proxy must send, the documentation. */
    public static function proxyExplanation(mixed $type): HtmlString
    {
        if (! is_string($type) || ! in_array($type, Proxy::TYPES, true)) {
            return new HtmlString('');
        }

        return new HtmlString(e(__('proxy.explain.'.$type)).' '.e(__('proxy.trusts', ['headers' => implode(', ', Proxy::HEADER_NAMES[$type])]))
            .' <a href="'.e(ProxyMonitor::docsUrl()).'" target="_blank" rel="noopener" class="underline">'.e(__('proxy.docs')).'</a>'
            .' · <a href="'.e(ProxyMonitor::configurationsUrl()).'" target="_blank" rel="noopener" class="underline">'.e(__('proxy.configurations')).'</a>');
    }

    protected function filling(array &$data): void
    {
        $data['default_locale'] = Language::current();
        if (PublicUrl::get() === null) {
            $data['public_url'] = PublicUrl::proposal(); // Confirmed by saving the page
        }
        foreach (self::SECRETS as $secret) {
            $data[$secret] = null; // never shown again
        }
    }

    protected function storing(string $key, mixed $value): mixed
    {
        if ($key === 'approval_summary_time') {
            app(Approvals::class)->setSummaryTimes(is_string($value) ? $value : ''); // announces what waits when it is switched off

            return Settings::get($key);
        }

        return $key === PublicUrl::SETTING ? PublicUrl::normalize(is_string($value) ? $value : '') : $value;
    }

    protected function saved(array $data): void
    {
        if (PublicUrl::get() !== null) { // Confirmed – the proposal and the notification are done
            Settings::set(PublicUrl::SEEN, null);
            app(SystemNotifications::class)->resolve('public_url_missing');
        }
        // Address and passphrase are there, but the copy is off: whoever has just entered the passphrase expects one. Asked, never switched on by itself.
        $offer = filled($data['backup_passphrase'] ?? null) && ! RemoteBackup::enabled() && RemoteBackup::url() !== '';
        foreach (self::SECRETS as $secret) { // empty = unchanged
            $value = $data[$secret] ?? null;
            if (is_string($value) && $value !== '') {
                RemoteBackup::storeSecret($secret, $value);
                $this->data[$secret] = null; // the field says "stored" from now on
            }
        }
        if ($offer) {
            $this->replaceMountedAction('offerRemoteBackup'); // in place of the "Save" of the section, which is an action, too
        }
    }

    /** After the passphrase was saved with an address stored and the copy switched off: whether copies shall go there from now on. */
    public function offerRemoteBackupAction(): Action
    {
        return Action::make('offerRemoteBackup')->requiresConfirmation()->modalHeading(__('system.backup.remote_offer'))
            ->modalDescription(fn (): string => (string) __('system.backup.remote_offer_text', ['url' => RemoteBackup::url()]))
            ->modalSubmitActionLabel(__('switches.switch_on'))->modalCancelActionLabel(__('system.backup.remote_offer_no'))
            ->action(fn () => $this->applySwitch(RemoteBackup::ENABLED, true));
    }

    /** What the section says about a copy that is not sent although something is set up for it, or null. */
    private static function remoteHint(): ?string
    {
        return match (true) {
            RemoteBackup::configured() => null,
            RemoteBackup::enabled() => 'remote_incomplete',
            RemoteBackup::url() === '' => null,
            default => RemoteBackup::hasPassphrase() ? 'remote_ready' : 'remote_no_passphrase',
        };
    }
}

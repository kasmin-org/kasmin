<?php

namespace App\Filament\Pages;

use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Filament\Support\InArea;
use App\Filament\Support\SettingsPage;
use App\Models\CostCenter;
use App\Models\EventSeries;
use App\Models\Person;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\CostCenterSwitch;
use App\Support\Accounting\Money;
use App\Support\Auth\Permissions;
use App\Support\Backup\RemoteBackup;
use App\Support\Language;
use App\Support\People\Children;
use App\Support\Proxy\CloudflareIps;
use App\Support\Proxy\Proxy;
use App\Support\Proxy\ProxyMonitor;
use App\Support\Settings;
use App\Support\System\PublicUrl;
use App\Support\System\SystemNotifications;
use App\Support\System\Updater;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;

/**
 * Global settings (S01, B11), for administrators only: language of the installation, public address, test mode, times, approvals, backups, automatic updates, AI and
 * the reverse proxy (02g).
 */
class GlobalSettingsPage extends SettingsPage
{
    use InArea;

    /** @var array{enabled: bool, type: string|null, addresses: string}|null the proxy settings before saving (02g) */
    protected ?array $proxyBefore = null;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static ?string $slug = 'settings/global';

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
        return ['default_locale', 'public_url', 'mailing_approval_above', 'backup_keep', 'embed_origins', 'timezone', 'digest_time', 'approval_days',
            'approval_summary_time', 'ai_processing', 'backup_remote_url', 'backup_remote_user', 'auto_update_days', 'auto_update_time', Proxy::TYPE, Proxy::ADDRESSES];
    }

    protected static function switches(): array
    {
        return ['auto_update', 'use_cost_centers', 'use_funds', Accounting::BUDGETS, Children::SETTING, Proxy::ENABLED];
    }

    protected static function section(): string
    {
        return 'global';
    }

    protected function sections(): array
    {
        $hint = fn (string $key) => self::hint($key);

        return [
            // Only while the accounting is used (0.33); switched off, the fields are not saved and keep their values.
            Section::make(__('accounting.switch.title'))->description(__('accounting.switch.intro'))->columns(['md' => 2])->visible(fn () => Accounting::used())->schema([
                // Feedback round 02e: a toggle like the others. Switching it on opens the set-up dialog of 0.42 (Q38: cost centres
                // for the series, lines moved); only that dialog switches them on – closed without finishing, the toggle springs
                // back (unmountAction()). Switching off is saved with the page, under the rules of 0.42.
                Toggle::make('use_cost_centers')->label(__('accounting.switch.cost_centers'))
                    ->helperText(fn () => Accounting::costCenters() ? __('accounting.switch.cost_centers_hint') : __('accounting.switch.cost_centers_on_hint'))->live()
                    ->disabled(fn () => ! Accounting::costCenters() && ! Permissions::administrator())
                    ->afterStateUpdated(function (mixed $state, self $livewire): void {
                        if ($state && ! Accounting::costCenters()) {
                            $livewire->mountAction('switchOnCostCenters');
                        }
                    })
                    ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                        if ($value && ! Accounting::costCenters()) {
                            $fail(__('accounting.switch.cost_centers_dialog'));
                        } elseif (! $value && Accounting::costCenters() && ($why = Accounting::whyCostCentersStay()) !== null) {
                            $fail($why);
                        }
                    }),
                Toggle::make('use_funds')->label(__('accounting.switch.funds'))->helperText(__('accounting.switch.funds_hint'))
                    ->disabled(fn ($get) => ! Accounting::costCenters() || ! $get('use_cost_centers'))->dehydrated()
                    ->rule(fn ($get) => function (string $attribute, mixed $value, \Closure $fail) use ($get) {
                        // While cost centres are off, their toggle is hidden: its state counts as off (0.42).
                        if ($value && (! Accounting::costCenters() || ! $get('use_cost_centers'))) {
                            $fail(__('accounting.switch.cost_centers_first'));
                        } elseif (! $value && Accounting::funds() && ($why = Accounting::whyFundsStay()) !== null) {
                            $fail($why);
                        }
                    }),
                // 0.39 (Q3b): off, nothing of the budgets is shown; stored budgets stay and are there again when switched on.
                Toggle::make(Accounting::BUDGETS)->label(__('accounting.switch.budgets'))->helperText(__('accounting.switch.budgets_hint')),
            ]),
            // V6: "Use children and legal guardians"; off only while nobody has a running legal guardian.
            Section::make(__('people.children_switch.title'))->description(__('people.children_switch.intro'))->visible(fn () => Permissions::administrator())->schema([
                Toggle::make(Children::SETTING)->label(__('people.children_switch.use'))->helperText(__('people.children_switch.use_hint'))
                    ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                        if (! $value && Children::used() && ($why = Children::whyStays()) !== null) {
                            $fail($why);
                        }
                    }),
            ]),
            Section::make(__('admin.settings.system'))->visible(fn () => Permissions::administrator())->columns(3)->schema([
                Select::make('default_locale')->label(__('admin.settings.language'))->options(['de' => 'Deutsch', 'en' => 'English'])->required()->selectablePlaceholder(false)->hintIcon(...$hint('language')),
                // 02e: required – every link of a mail depends on it; without one so far, the proposal is filled in for confirmation.
                TextInput::make('public_url')->label(__('admin.settings.public_url'))->required()->maxLength(200)->placeholder('https://camp.example.org')->hintIcon(...$hint('public_url'))
                    ->helperText(fn () => PublicUrl::missing() ? __('system.public_url.proposed') : null)
                    ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                        if (($problem = PublicUrl::problem((string) $value)) !== null) {
                            $fail($problem);
                        }
                    }),
                TextInput::make('mailing_approval_above')->label(__('admin.settings.mailing_approval_above'))->numeric()->minValue(0)->required()->hintIcon(...$hint('mailing_approval_above')),
                TextInput::make('backup_keep')->label(__('admin.settings.backup_keep'))->numeric()->minValue(1)->maxValue(90)->required(),
                TextInput::make('embed_origins')->label(__('admin.settings.embed_origins'))->placeholder('https://www.example.org')->regex('#^\s*https://[a-zA-Z0-9.-]+(:\d+)?([\s,]+https://[a-zA-Z0-9.-]+(:\d+)?)*\s*$#')->hintIcon(...$hint('embed_origins')),
                Select::make('timezone')->label(__('admin.settings.timezone'))->searchable()->placeholder('UTC')->options(fn () => array_combine(timezone_identifiers_list(), timezone_identifiers_list()))->hintIcon(...$hint('timezone')),
                TextInput::make('digest_time')->label(__('admin.settings.digest_time'))->regex('/^([01]\d|2[0-3]):[0-5]\d$/')->placeholder('07:00'),
                TextInput::make('approval_days')->label(__('admin.settings.approval_days'))->numeric()->minValue(1)->maxValue(60)->placeholder('7'),
                TextInput::make('approval_summary_time')->label(__('admin.settings.approval_summary_time'))->regex('/^\s*(([01]\d|2[0-3]):[0-5]\d(\s*,\s*([01]\d|2[0-3]):[0-5]\d)*)?\s*$/')->placeholder('07:00')->hintIcon(...$hint('approval_summary_time')),
            ]),
            // 02g: behind a reverse proxy or Cloudflare; the warnings of ProxyMonitor link here (#proxy).
            Section::make(__('proxy.section'))->id('proxy')->description(__('proxy.section_hint'))->visible(fn () => Permissions::administrator())->schema([
                Checkbox::make(Proxy::ENABLED)->label(__('proxy.enabled'))->live(),
                Select::make(Proxy::TYPE)->label(__('proxy.type'))->searchable()->live()->options(fn () => (array) __('proxy.types'))
                    ->visible(fn ($get) => (bool) $get(Proxy::ENABLED))->required(fn ($get) => (bool) $get(Proxy::ENABLED))->in(Proxy::TYPES),
                Text::make(fn ($get) => self::proxyExplanation($get(Proxy::TYPE)))->visible(fn ($get) => (bool) $get(Proxy::ENABLED) && in_array($get(Proxy::TYPE), Proxy::TYPES, true)),
                TextInput::make(Proxy::ADDRESSES)->label(__('proxy.addresses'))->helperText(__('proxy.addresses_hint'))->maxLength(1000)->placeholder('127.0.0.1')
                    ->visible(fn ($get) => (bool) $get(Proxy::ENABLED) && in_array($get(Proxy::TYPE), Proxy::TYPES, true) && $get(Proxy::TYPE) !== 'cloudflare')
                    ->required(fn ($get) => (bool) $get(Proxy::ENABLED) && $get(Proxy::TYPE) !== 'cloudflare')
                    ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                        $parsed = Proxy::parse((string) $value);
                        if ($parsed['invalid'] !== []) {
                            $fail(__('proxy.addresses_invalid', ['entries' => implode(', ', $parsed['invalid'])]));
                        } elseif (count($parsed['valid']) > Proxy::MAX_ADDRESSES) {
                            $fail(__('proxy.addresses_too_many', ['max' => Proxy::MAX_ADDRESSES]));
                        }
                    }),
            ]),
            Section::make(__('system.auto_update.title'))->visible(fn () => Permissions::administrator())->description(fn () => app(Updater::class)->available() ? __('system.auto_update.hint') : __('system.update.docker'))->columns(['md' => 3])->schema([
                Toggle::make('auto_update')->label(__('system.auto_update.enabled'))->inline(false)->disabled(fn () => ! app(Updater::class)->available()),
                TextInput::make('auto_update_days')->label(__('system.auto_update.days'))->numeric()->minValue(0)->maxValue(90)->required(),
                TextInput::make('auto_update_time')->label(__('system.auto_update.time'))->regex('/^([01]\d|2[0-3]):[0-5]\d$/')->required()->helperText(__('system.auto_update.time_hint')), // 0.47.2: also the time of the daily check of GitHub
            ]),
            Section::make(__('system.backup.remote'))->visible(fn () => Permissions::administrator())->description(__('system.backup.remote_hint'))->columns(2)->schema([
                TextInput::make('backup_remote_url')->label(__('system.backup.url'))->url()->startsWith('https://')->maxLength(500)->placeholder('https://cloud.example.org/remote.php/dav/files/name/backups'),
                TextInput::make('backup_remote_user')->label(__('system.backup.user'))->maxLength(200),
                TextInput::make('backup_remote_password')->label(__('system.backup.password'))->password()->maxLength(200)->placeholder(fn () => RemoteBackup::secret('backup_remote_password') !== '' ? __('system.backup.kept') : null),
                TextInput::make('backup_passphrase')->label(__('system.backup.passphrase'))->password()->minLength(12)->maxLength(200)->placeholder(fn () => RemoteBackup::secret('backup_passphrase') !== '' ? __('system.backup.kept') : null)
                    ->helperText(__('system.backup.passphrase_hint')),
            ]),
            Section::make(__('admin.settings.ai'))->visible(fn () => Permissions::administrator())->schema([
                Radio::make('ai_processing')->label(__('admin.settings.ai_processing'))->options(__('admin.settings.ai_options'))->required()
                    ->helperText(__('admin.settings.ai_hint')),
            ]),
        ];
    }

    /** The explanation of a kind of proxy below its choice: what Kasmin trusts, what the proxy must send, the documentation. */
    public static function proxyExplanation(mixed $type): HtmlString
    {
        if (! is_string($type) || ! in_array($type, Proxy::TYPES, true)) {
            return new HtmlString('');
        }

        return new HtmlString(e(__('proxy.explain.'.$type)).' '.e(__('proxy.trusts', ['headers' => implode(', ', Proxy::HEADER_NAMES[$type])]))
            .' <a href="'.e(ProxyMonitor::docsUrl()).'" target="_blank" rel="noopener" class="underline">'.e(__('proxy.docs')).'</a>');
    }

    /**
     * The set-up dialog was closed (feedback round 02e): if cost centres are still off – cancelled, or refused – the toggle
     * springs back; nothing was saved.
     */
    public function unmountAction(bool|string|null $cancelParentActions = null): void
    {
        parent::unmountAction($cancelParentActions);
        if (! Accounting::costCenters() && ($this->data['use_cost_centers'] ?? false)) {
            $this->data['use_cost_centers'] = false;
        }
    }

    /**
     * Switching cost centres on later (0.42, Q38): the series without a cost centre with a tick "create a cost centre" (all
     * ticked), the preview of the lines that move (number and sums per cost centre), then switching on. Opened by the toggle
     * "Use cost centres" in the section Accounting (feedback round 02e; before, a button at the top of the page).
     */
    public function switchOnCostCentersAction(): Action
    {
        $preview = fn ($get) => app(CostCenterSwitch::class)->preview(array_values(array_map('intval', (array) ($get('create') ?? []))));

        return Action::make('switchOnCostCenters')->label(__('accounting.cost_center_switch.action'))->icon('heroicon-o-squares-plus')->color('gray')
            ->visible(fn () => Permissions::administrator() && Accounting::used() && ! Accounting::costCenters())
            ->modalHeading(__('accounting.cost_center_switch.heading'))->modalDescription(__('accounting.cost_center_switch.hint'))->modalWidth('2xl')
            ->modalSubmitActionLabel(__('accounting.cost_center_switch.submit'))
            ->fillForm(fn () => ['create' => EventSeries::query()->whereNull('cost_center_id')->pluck('id')->map(fn ($id) => (int) $id)->all()])
            ->schema([
                CheckboxList::make('create')->label(__('accounting.cost_center_switch.create'))->live()
                    ->options(fn () => EventSeries::query()->whereNull('cost_center_id')->withCount('events')->orderBy('name')->get()
                        ->mapWithKeys(fn (EventSeries $s) => [$s->id => __('accounting.cost_center_switch.series', ['series' => $s->name, 'count' => (int) $s->getAttribute('events_count'), 'center' => mb_substr(trim($s->name), 0, 120)])])->all()),
                Text::make(fn ($get) => self::previewText($preview($get)))->extraAttributes(['style' => 'white-space: pre-line']),
            ])
            ->action(function (array $data) {
                $person = auth()->user();
                // Refused (e.g. switched on meanwhile by somebody else): the reason is shown, nothing changes.
                $done = CostCenterResource::attempt(fn () => app(CostCenterSwitch::class)->switchOn(array_values(array_map('intval', (array) ($data['create'] ?? []))), $person instanceof Person ? $person : null));
                if ($done === null) {
                    $this->redirect(static::getUrl());

                    return;
                }
                Notification::make()->title(trans_choice('accounting.cost_center_switch.done', count($done['bookings']), ['count' => count($done['bookings']), 'lines' => $done['lines']]))->success()->send();
                $this->redirect(static::getUrl());
            });
    }

    /** @param  array{series: list<array{series: EventSeries, events: int, create: bool, cost_center: string|null, target: int|null, sums: array{lines: int, income: int, expense: int, deferred: int}}>, moves: list<mixed>, total: array{lines: int, income: int, expense: int, deferred: int}}  $preview */
    public static function previewText(array $preview): string
    {
        if ($preview['moves'] === []) {
            return __('accounting.cost_center_switch.nothing');
        }
        $rows = [];
        $seen = [];
        foreach ($preview['series'] as $row) {
            if ($row['target'] === null || $row['sums']['lines'] === 0 || isset($seen[$row['target']])) {
                continue;
            }
            $seen[$row['target']] = true;
            $rows[] = __('accounting.cost_center_switch.row', ['center' => (string) $row['cost_center'], 'lines' => $row['sums']['lines'], 'income' => Money::format($row['sums']['income']),
                'expense' => Money::format($row['sums']['expense']), 'deferred' => Money::format($row['sums']['deferred'])]);
        }
        $rows[] = __('accounting.cost_center_switch.total', ['lines' => $preview['total']['lines'], 'standard' => CostCenter::default()->name]);

        return implode("\n", $rows);
    }

    protected function filling(array &$data): void
    {
        $data['default_locale'] = Language::current();
        if (PublicUrl::get() === null) {
            $data['public_url'] = PublicUrl::proposal(); // 02e: confirmed by saving the page
        }
    }

    protected function storing(string $key, mixed $value): mixed
    {
        $this->proxyBefore ??= ProxyMonitor::current(); // 02g: the first field saved; the audit log gets the old and the new values
        if ($key === PublicUrl::SETTING) {
            return PublicUrl::normalize((string) $value);
        }
        if ($key === Proxy::ADDRESSES && $value !== null) {
            return implode(', ', Proxy::parse((string) $value)['valid']);
        }
        if ($key === Children::SETTING) {
            Children::set($value === '1', 'global'); // checked again, with the old and the new value in the audit log
        }
        if ($key === Accounting::BUDGETS) {
            Accounting::setBudgets($value === '1', 'global'); // with the old and the new value in the audit log
        }

        return $value;
    }

    protected function saved(array $data): void
    {
        if (PublicUrl::get() !== null) { // 02e: confirmed – the proposal and the notification are done
            Settings::set(PublicUrl::SEEN, null);
            app(SystemNotifications::class)->resolve('public_url_missing');
        }
        if ($this->proxyBefore !== null) {
            $fetched = app(ProxyMonitor::class)->saved($this->proxyBefore);
            if ($fetched === false) {
                Notification::make()->title(__('proxy.fetch_failed', ['error' => CloudflareIps::error() ?? '–']))->warning()->persistent()->send();
            } elseif ($fetched === true) {
                Notification::make()->title(__('proxy.fetched', ['count' => count(CloudflareIps::ranges())]))->success()->send();
            }
        }
        foreach (['backup_remote_password', 'backup_passphrase'] as $secret) { // empty = unchanged; never shown again
            if (filled($data[$secret] ?? null)) {
                RemoteBackup::storeSecret($secret, (string) $data[$secret]);
            }
        }
    }
}

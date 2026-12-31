<?php

namespace App\Support\System;

use App\Filament\Pages\OrganisationSettingsPage;
use App\Filament\Support\SettingsSearch;
use App\Livewire\SystemUpdate;
use App\Support\Backup\Backups;
use App\Support\Backup\RemoteBackup;
use App\Support\Install\Requirements;
use App\Support\LocalTime;
use App\Support\Mail\Sender;
use App\Support\People\MembershipOverlaps;
use App\Support\Places\PlaceUpdate;
use App\Support\Proxy\ProxyMonitor;
use App\Support\Schema\SchemaGuard;
use App\Support\Schema\SchemaStatus;
use App\Support\Schema\Tables;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Checks for the status page and the system notifications.
 */
class SystemStatus
{
    public const HEARTBEAT_KEY = 'scheduler_last_run';

    public const CRON_STALE_MINUTES = 15;

    public function __construct(
        private readonly PhpSupport $php,
        private readonly Releases $releases,
        private readonly Requirements $requirements,
        private readonly SchemaGuard $schema,
    ) {}

    /** Called on every run of the scheduler. */
    public static function heartbeat(): void
    {
        DB::table('system_meta')->updateOrInsert(['key' => self::HEARTBEAT_KEY], ['value' => now()->toIso8601String(), 'updated_at' => now(), 'created_at' => now()]);
    }

    public function lastSchedulerRun(): ?Carbon
    {
        try {
            $value = DB::table('system_meta')->where('key', self::HEARTBEAT_KEY)->value('value');

            return is_string($value) ? LocalTime::fromDatabase($value) : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function cronMissing(): bool
    {
        $last = $this->lastSchedulerRun();

        return $last === null || $last->lt(now()->subMinutes(self::CRON_STALE_MINUTES));
    }

    /** Whoever has just installed Kasmin is still setting up the cron job: no notice, and no mail about it, before it could have run. */
    private static function justInstalled(): bool
    {
        $installed = Settings::get('installed_at');

        return is_string($installed) && rescue(fn () => Carbon::parse($installed)->gt(now()->subMinutes(self::CRON_STALE_MINUTES)), false, report: false);
    }

    public static function runsInDocker(): bool
    {
        return config('kasmin.runtime') === 'docker' || is_file('/.dockerenv');
    }

    /**
     * @return list<array<string, mixed>> each with key, status (ok, warning, error, info), label, detail and an optional url
     */
    public function checks(): array
    {
        $checks = [];
        $eol = $this->php->endOfSupport();
        $checks[] = [
            'key' => 'php', 'label' => 'PHP '.PHP_VERSION,
            'status' => $this->php->isUnsupported() ? 'error' : ($this->php->isLowestSupported() ? 'warning' : 'ok'),
            'detail' => $eol ? __('system.status.php_eol', ['date' => $eol->isoFormat('LL')]) : __('system.status.php_unknown'),
        ];
        // Since 0.46.2: error pages with details show data of people (and the SQL of database errors) to anybody. An error
        // since 0.47.1, with a system notification (notify()).
        if (self::debugExposed()) {
            $checks[] = ['key' => 'debug', 'label' => __('system.debug.label'), 'status' => 'error', 'detail' => __('system.debug.on'), 'url' => self::docsUrl('installation/troubleshooting')];
        }
        // The public address (links of every mail) – red while it is missing or invalid, with the proposal.
        $checks[] = PublicUrl::check();
        // The privacy policy, linked at the consent of the public forms – a warning while it is missing.
        $checks[] = self::privacyPolicyCheck();
        // Since 0.46.2: in production one log file per day and only warnings and errors.
        if (app()->isProduction() && ($problem = self::logProblem()) !== null) {
            $checks[] = ['key' => 'log', 'label' => __('system.log.label'), 'status' => 'warning', 'detail' => __('system.log.'.$problem), 'url' => self::docsUrl('installation/troubleshooting')];
        }
        foreach ($this->requirements->check(databaseVersion: false) as $req) {
            if (! $req['ok']) {
                $checks[] = ['key' => 'requirement', 'label' => $req['label'], 'status' => 'error', 'detail' => __('system.status.missing')];
            }
        }
        $items = $this->requirements->details();
        $missing = collect($items)->where('ok', false);
        $checks[] = [
            'key' => 'requirements', 'label' => __('system.status.requirements'), 'items' => $items, 'url' => self::docsUrl('installation/technical/requirements'),
            'status' => $this->requirements->passes(databaseVersion: false) ? ($missing->isNotEmpty() ? 'warning' : 'ok') : 'error',
            'detail' => $missing->isEmpty() ? __('system.requirements.all', ['count' => count($items)]) : __('system.requirements.some', ['names' => $missing->pluck('name')->implode(', ')]),
        ];
        $memory = Requirements::memoryLimitMb();
        [$memoryStatus, $memoryText] = Requirements::memoryStatus($memory); // 0.45: below 128 MB a warning, 256 MB recommended
        $checks[] = [
            'key' => 'memory', 'label' => __('system.requirements.memory'), 'url' => self::docsUrl('installation/technical/requirements'), 'status' => $memoryStatus,
            'detail' => __($memoryText, ['mb' => $memory, 'needed' => Requirements::memoryMb(), 'recommended' => Requirements::recommendedMemoryMb()])
                // 0.49: no function needs more than 128 MB any more (the event folder is made in blocks); more is room only.
                .' '.__(Requirements::moreMemory() ? 'system.requirements.memory_more' : 'system.requirements.memory_kept'),
        ];
        // Since 0.46.2: files outside public/ must never be delivered (the domain points to the wrong folder).
        $exposed = app(WebProtection::class)->exposed();
        if ($exposed !== null) {
            $checks[] = [
                // The error says what to do when the web server ignores .htaccess (nginx), with the page that shows how.
                'key' => 'web_protection', 'label' => __('system.web_protection.label'), 'status' => $exposed === [] ? 'ok' : 'error',
                'url' => self::docsUrl($exposed === [] ? 'installation/overview' : 'installation/troubleshooting'),
                'detail' => $exposed === [] ? __('system.web_protection.ok') : __('system.web_protection.ignored', ['files' => implode(', ', $exposed)]),
            ];
        }
        // Since 0.46.2: OPcache, and whether the server notices changed files by itself (Kasmin empties it after an update).
        $opcache = Opcache::status();
        $checks[] = [
            'key' => 'opcache', 'label' => 'OPcache', 'status' => $opcache['enabled'] ? 'ok' : 'info', 'url' => self::docsUrl('installation/upgrading'),
            'detail' => ! $opcache['enabled'] ? __('system.opcache.off') : ($opcache['validate_timestamps']
                ? __('system.opcache.on', ['seconds' => $opcache['revalidate_freq']]) : __('system.opcache.no_check'))
                .' '.__(Opcache::available() ? 'system.opcache.reset' : 'system.opcache.no_reset'),
        ];
        // Whether the self-update checks the signature of a package (once this version has a public key). Not in
        // Docker: the image is updated there, not the files (its signature: cosign, docs/installation/docker.md).
        if (app(Updater::class)->available()) {
            $signature = ReleaseSignature::status();
            $checks[] = ['key' => 'release_signature', 'label' => __('system.signature.label'), 'status' => $signature['status'], 'detail' => $signature['text'], 'url' => self::docsUrl('installation/upgrading')];
        }
        $last = $this->lastSchedulerRun();
        $checks[] = [
            'key' => 'cron', 'label' => __('system.status.cron'), 'status' => $this->cronMissing() ? 'error' : 'ok',
            'detail' => $last ? __('system.status.cron_last', ['time' => $last->diffForHumans()]) : __('system.status.cron_never'),
            'url' => self::docsUrl('installation/cron'),
        ];
        // 0.48: the shared budget of a call, where it comes from, and how the tasks run.
        $budget = CronBudget::report();
        $checks[] = [
            'key' => 'cron_budget', 'label' => __('system.cron_budget.label'), 'url' => self::docsUrl('installation/cron'),
            'status' => $budget['source'] === 'start' ? 'info' : 'ok',
            'detail' => self::budgetText($budget).' '.__('system.cron_budget.caller_'.$budget['caller']->value).($budget['mode'] !== null ? ' '.__('system.cron_budget.mode_'.$budget['mode']) : '')
                // A single measurement below 20 s is measured again before it counts.
                .(($once = CronBudget::unconfirmedShort(caller: $budget['caller'])) !== null ? ' '.__('system.cron_budget.short_once', ['seconds' => $once['seconds'], 'minimum' => CronBudget::MIN_SECONDS,
                    'time' => $once['again_at']->isoFormat('LT')]) : ''),
        ];
        // A hoster that stops a call before 20 s does not meet the minimum requirements – red, with a text to
        // forward to the hoster.
        $short = CronBudget::tooShort(caller: $budget['caller']);
        if ($short !== null) {
            $checks[] = [
                'key' => 'cron_too_short', 'label' => __('system.cron_budget.too_short_label'), 'status' => 'error', 'url' => self::docsUrl('installation/cron'),
                'detail' => __('system.cron_budget.too_short', ['seconds' => $short, 'minimum' => CronBudget::MINIMUM_SECONDS]),
                'forward' => self::hosterText($short, caller: $budget['caller']),
            ];
        }
        // The PHP for the command line is another version or php-cgi – the tasks run in the call itself.
        $php = Cron::phpProblem();
        if ($php !== null) {
            $checks[] = ['key' => 'cron_php', 'label' => __('system.cron_php.label'), 'status' => 'warning', 'url' => self::docsUrl('installation/cron'), 'detail' => self::phpText($php)];
        }
        $queued = DB::table('outgoing_mails')->where('status', 'queued')->where('created_at', '<', now()->subMinutes(30))->count();
        $checks[] = ['key' => 'queue', 'label' => __('system.status.queue'), 'status' => $queued > 0 ? 'warning' : 'ok', 'detail' => __('system.status.queue_old', ['count' => $queued])];
        $checks[] = ['key' => 'database', 'label' => __('system.status.database'), 'status' => $this->schema->status(fresh: true) === SchemaStatus::Ok ? 'ok' : 'error', 'detail' => self::databaseVersion().' · '.__('system.schema.versions', ['code' => $this->schema->codeVersion(), 'database' => $this->schema->databaseVersion() ?? '–'])];
        // 0.46.2: MariaDB 10.11 / MySQL 8.4 or newer; an older server keeps working, but is no longer supported. 0.47.2: a red error – it gets no security updates, and the self-update installs nothing newer (also no
        // security patch of Kasmin) –, with a system notification (notify()).
        $server = app(DatabaseServer::class)->detect();
        if ($server !== null && ! DatabaseServer::isSupported($server)) {
            $checks[] = [
                'key' => 'database_version', 'label' => __('system.database_version.label'), 'status' => 'error', 'url' => self::docsUrl('installation/technical/requirements'),
                'detail' => DatabaseServer::tooOldMessage($server), // 0.47.1: the text of the update page, to forward to the hoster
            ];
        }
        // Every table InnoDB (MariaDB/MySQL only; SQLite has no engines).
        $other = app(DatabaseEngine::class)->tablesNotInnoDb();
        if ($other !== null) {
            $checks[] = [
                'key' => 'engine', 'label' => __('system.engine.label'), 'status' => $other === [] ? 'ok' : 'error', 'url' => self::docsUrl('installation/technical/database'),
                'detail' => $other === [] ? __('system.engine.ok', ['count' => $this->tableCount()]) : __('system.engine.error', ['count' => count($other), 'tables' => self::tableList($other)]).' '.__('system.engine.hint'),
                'convert' => $other !== [],
            ];
        }
        $backup = app(Backups::class)->all()[0] ?? null;
        $checks[] = [
            'key' => 'backup', 'label' => __('system.status.backup'), 'status' => $backup === null || $backup['at']->lt(now()->subDays(2)) ? 'warning' : 'ok',
            'detail' => $backup === null ? __('system.status.backup_none') : __('system.status.backup_last', ['time' => $backup['at']->diffForHumans(), 'size' => number_format($backup['size'] / 1048576, 1)]),
            'url' => self::docsUrl('installation/backup'),
        ];
        // The key of the installation is not in any backup.
        $saved = app(KeyBackup::class)->lastSaved();
        $checks[] = [
            'key' => 'app_key', 'label' => __('system.key_backup.title'), 'status' => $saved === null ? 'warning' : 'ok', 'url' => KeyBackup::docsUrl(),
            'page' => ['url' => KeyBackup::pageUrl(), 'label' => __('system.key_backup.on_backups_page')],
            'detail' => $saved === null ? __('system.key_backup.never_short') : __('system.key_backup.saved_short', ['date' => $saved['at']->isoFormat('LL')]),
        ];
        $remote = RemoteBackup::configured() ? RemoteBackup::state() : null;
        $checks[] = [
            'key' => 'backup_remote', 'label' => __('system.backup.remote'), 'url' => self::docsUrl('installation/backup'),
            'page' => ['url' => RemoteBackup::settingsUrl(), 'label' => __('system.backup.remote_settings')],
            'status' => $remote === null ? 'warning' : ($remote['ok'] === false || ($remote['at'] !== null && Carbon::parse($remote['at'])->lt(now()->subDays(2))) ? 'error' : ($remote['ok'] === null ? 'info' : 'ok')),
            'detail' => $remote === null ? RemoteBackup::whyNone() : ($remote['ok'] === null ? __('system.backup.remote_never') : __($remote['ok'] ? 'system.backup.remote_ok' : 'system.backup.remote_failed', ['time' => Carbon::parse((string) $remote['at'])->diffForHumans(), 'error' => (string) $remote['error']])),
        ];
        if (Sender::testAddress() !== null) {
            $checks[] = ['key' => 'test_mode', 'label' => __('admin.settings.mail_test_address'), 'status' => 'warning', 'detail' => Sender::testAddress()];
        }
        $latest = $this->releases->latest();
        $checks[] = [
            'key' => 'version', 'label' => 'Kasmin '.config('kasmin.version'),
            'status' => $this->releases->updateAvailable() ? 'warning' : ($latest ? 'ok' : 'info'),
            'detail' => $latest ? __('system.status.latest', ['version' => $latest['version']]) : __('system.status.latest_unknown'),
            'url' => $latest['url'] ?? null,
        ];
        // 0.47.1: how often GitHub was asked; its limit is shared by every customer of the hoster behind the same address.
        // 0.47.2: the cron job asks once a day, a few minutes before the time of the automatic update.
        $github = $this->releases->checks();
        $checks[] = [
            'key' => 'github', 'label' => __('system.github.label'), 'url' => self::docsUrl('installation/upgrading'),
            'status' => $github['limited_until'] !== null ? 'warning' : ($github['at'] !== null && ! $github['ok'] ? 'info' : 'ok'),
            'detail' => implode(' ', array_filter([
                // The next check of the cron job (0.47.2: the nightly one, a retry or at once) – never before the reset.
                $github['limited_until'] !== null ? __('system.github.limited', ['time' => SystemUpdate::time($github['next'])]) : null,
                $github['at'] === null ? __('system.github.never') : __($github['ok'] ? 'system.github.last_ok' : 'system.github.last_failed', ['time' => $github['at']->diffForHumans(), 'error' => $github['error'] === 'rate_limit' ? __('system.github.limit_short') : (string) $github['error']]),
                trans_choice('system.github.requests', $github['requests'], ['count' => $github['requests']]),
                $github['remaining'] !== null ? __('system.github.remaining', ['count' => $github['remaining']]) : null,
                $github['limited_until'] === null ? __('system.github.next_daily', ['time' => SystemUpdate::time($github['next']), 'update' => sprintf('%02d:%02d', ...AutoUpdate::timeOfDay())]) : null,
            ])),
        ];

        $checks = [...$checks, ...MembershipOverlaps::checks()]; // Memberships at the same time
        $checks = [...$checks, ...ProxyMonitor::checks()]; // Reverse proxy and Cloudflare, with the open warnings
        $checks = [...$checks, ...PlaceUpdate::checks()]; // Postal codes and places: how old, and the last error

        return array_values(array_filter($checks, fn ($c) => $c['key'] !== 'requirements' || $c['status'] === 'ok'));
    }

    /**
     * Raises or resolves the system notifications.
     */
    public function notify(SystemNotifications $notifications): void
    {
        if ($this->cronMissing() && ! self::justInstalled()) {
            $notifications->raise('cron_missing', 'danger',
                ['de' => 'Cronjob nicht eingerichtet', 'en' => 'Cron job not configured'],
                // With the ready command and the address of this installation.
                ['de' => 'Kasmin braucht einen Cronjob, der alle 5 Minuten läuft (Mailversand, Erinnerungen, Automatisierungen). Seit über '.self::CRON_STALE_MINUTES.' Minuten wurde keiner ausgeführt.'."\n".__('system.cron_commands.notice_command', ['command' => CronCommands::commandLine(), 'url' => CronCommands::webUrl()], 'de'),
                    'en' => 'Kasmin needs a cron job running every 5 minutes (sending mails, reminders, automations). None has run for more than '.self::CRON_STALE_MINUTES.' minutes.'."\n".__('system.cron_commands.notice_command', ['command' => CronCommands::commandLine(), 'url' => CronCommands::webUrl()], 'en')]);
        } else {
            $notifications->resolve('cron_missing');
        }

        $caller = CronCaller::current();
        $short = CronBudget::tooShort(caller: $caller);
        if ($short !== null) {
            $notifications->raise('cron_too_short', 'danger',
                ['de' => (string) __('system.cron_budget.notification_title', ['seconds' => $short], 'de'), 'en' => (string) __('system.cron_budget.notification_title', ['seconds' => $short], 'en')],
                ['de' => __('system.cron_budget.too_short', ['seconds' => $short, 'minimum' => CronBudget::MINIMUM_SECONDS], 'de')."\n\n".self::hosterText($short, 'de', $caller),
                    'en' => __('system.cron_budget.too_short', ['seconds' => $short, 'minimum' => CronBudget::MINIMUM_SECONDS], 'en')."\n\n".self::hosterText($short, 'en', $caller)]);
        } else {
            $notifications->resolve('cron_too_short');
        }

        $branch = $this->php->currentBranch();
        $eol = $this->php->endOfSupport();
        if ($this->php->isLowestSupported() || $this->php->isUnsupported()) {
            $date = $eol?->format('d.m.Y') ?? '?';
            $notifications->raise('php_lowest:'.$branch, $this->php->isUnsupported() ? 'danger' : 'warning',
                ['de' => "PHP {$branch} bitte aktualisieren", 'en' => "Please update PHP {$branch}"],
                ['de' => "PHP {$branch} ist die älteste noch unterstützte PHP-Version und erhält nur bis {$date} Sicherheitsupdates. Bitte stellen Sie bei Ihrem Hosting auf eine neuere PHP-Version um – neuere Kasmin-Versionen werden PHP {$branch} bald nicht mehr unterstützen.",
                    'en' => "PHP {$branch} is the oldest PHP version still supported and receives security updates only until {$date}. Please switch to a newer PHP version at your hosting – newer Kasmin versions will soon no longer support PHP {$branch}."]);
        } else {
            $notifications->resolve('php_lowest:');
        }

        // 0.47.1: error details for everybody. Raised every hour while it lasts, mailed once.
        if (self::debugExposed()) {
            $notifications->raise('app_debug', 'danger',
                ['de' => (string) __('system.debug.notification_title', [], 'de'), 'en' => (string) __('system.debug.notification_title', [], 'en')],
                ['de' => (string) __('system.debug.on', [], 'de'), 'en' => (string) __('system.debug.on', [], 'en')]);
        } else {
            $notifications->resolve('app_debug');
        }

        // 0.47.2: an old database server. One notification (mailed once) with the text to forward to
        // the hoster; resolved once the server is new enough. SQLite, or a server that cannot be asked, changes nothing.
        $server = app(DatabaseServer::class)->detect();
        if ($server !== null && ! DatabaseServer::isSupported($server)) {
            $notifications->raise('database_version', 'danger',
                ['de' => (string) __('system.database_version.notification_title', [], 'de'), 'en' => (string) __('system.database_version.notification_title', [], 'en')],
                ['de' => DatabaseServer::tooOldMessage($server, [], 'de'), 'en' => DatabaseServer::tooOldMessage($server, [], 'en')]);
        } elseif ($server !== null) {
            $notifications->resolve('database_version');
        }

        // No (valid) public address – one notification, mailed once, resolved once it is confirmed.
        $public = PublicUrl::check();
        if ($public['status'] === 'error') {
            $text = fn (string $locale) => PublicUrl::get() === null
                ? __('system.public_url.notification', ['proposal' => PublicUrl::proposal() ?? '–'], $locale)
                : __('system.public_url.notification_invalid', ['url' => (string) PublicUrl::get(), 'problem' => (string) PublicUrl::problem((string) PublicUrl::get(), $locale)], $locale);
            $notifications->raise('public_url_missing', 'danger',
                ['de' => (string) __('system.public_url.notification_title', [], 'de'), 'en' => (string) __('system.public_url.notification_title', [], 'en')],
                ['de' => (string) $text('de'), 'en' => (string) $text('en')]);
        } else {
            $notifications->resolve('public_url_missing');
        }

        // Reminded until the key is saved; a new key has to be saved again.
        if (app(KeyBackup::class)->isSaved()) {
            $notifications->resolve('app_key_not_saved');
        } else {
            $notifications->raise('app_key_not_saved', 'warning',
                ['de' => (string) __('system.key_backup.notification_title', [], 'de'), 'en' => (string) __('system.key_backup.notification_title', [], 'en')],
                ['de' => (string) __('system.key_backup.notification', [], 'de'), 'en' => (string) __('system.key_backup.notification', [], 'en')]);
        }

        // Since 0.46.2: files that the web server delivers although it must not.
        $exposed = app(WebProtection::class)->exposed();
        if ($exposed !== null && $exposed !== []) {
            $files = implode(', ', $exposed);
            $notifications->raise('files_exposed', 'danger',
                ['de' => (string) __('system.web_protection.notification_title', [], 'de'), 'en' => (string) __('system.web_protection.notification_title', [], 'en')],
                ['de' => (string) __('system.web_protection.ignored', ['files' => $files], 'de'), 'en' => (string) __('system.web_protection.ignored', ['files' => $files], 'en')]);
        } elseif ($exposed === []) {
            $notifications->resolve('files_exposed');
        }

        $other = app(DatabaseEngine::class)->tablesNotInnoDb();
        if ($other !== null && $other !== []) {
            $notifications->raise('database_engine', 'danger',
                ['de' => (string) __('system.engine.notification_title', [], 'de'), 'en' => (string) __('system.engine.notification_title', [], 'en')],
                ['de' => (string) __('system.engine.notification', ['count' => count($other), 'tables' => self::tableList($other)], 'de'), 'en' => (string) __('system.engine.notification', ['count' => count($other), 'tables' => self::tableList($other)], 'en')]);
        } elseif ($other !== null) {
            $notifications->resolve('database_engine');
        }

        $latest = $this->releases->latest();
        if ($latest !== null && $this->releases->updateAvailable()) {
            $notifications->raise('kasmin_update:'.$latest['version'], 'info',
                ['de' => "Kasmin {$latest['version']} ist verfügbar", 'en' => "Kasmin {$latest['version']} is available"],
                ['de' => "Eine neue Kasmin-Version ist verfügbar ({$latest['version']}, installiert: ".config('kasmin.version').'). Die Aktualisierung starten Sie in Kasmin auf der Seite „Aktualisierung“ (Verwaltung → System).',
                    'en' => "A new Kasmin version is available ({$latest['version']}, installed: ".config('kasmin.version').'). Start the update in Kasmin on the page "Update" (Administration → System).']);
        }
        MembershipOverlaps::notify($notifications);
    }

    /**
     * Whether error pages show their details to people who must not see them: APP_DEBUG on in production, or wherever
     * the installation is not only reachable on this computer (a copied .env.example says local).
     */
    public static function debugExposed(): bool
    {
        return (bool) config('app.debug') && (app()->isProduction() || ! in_array(parse_url((string) config('app.url'), PHP_URL_HOST), ['localhost', '127.0.0.1', '::1', '[::1]'], true));
    }

    /** Why the log of a production installation is set up badly: "single" (one file that grows), "level" (more than warnings), or null. */
    public static function logProblem(): ?string
    {
        $channel = (string) config('logging.default');
        $channels = $channel === 'stack' ? (array) config('logging.channels.stack.channels') : [$channel];
        if (in_array('single', $channels, true)) {
            return 'single';
        }
        foreach ($channels as $name) {
            if (in_array(strtolower((string) config('logging.channels.'.$name.'.level', 'debug')), ['debug', 'info', 'notice'], true)) {
                return 'level';
            }
        }

        return null;
    }

    /** @param  array<string, string>  $tables  table => engine */
    private static function tableList(array $tables): string
    {
        $names = array_map(fn (string $table, string $engine) => $table.' ('.$engine.')', array_keys($tables), $tables);

        return implode(', ', array_slice($names, 0, 10)).(count($names) > 10 ? ', …' : '');
    }

    private function tableCount(): int
    {
        try {
            return count(Tables::own()); // The tables of Kasmin, not those of other applications in the same database
        } catch (Throwable) {
            return 0;
        }
    }

    /** Kind and version of the database server, e.g. "MariaDB 11.4.2". */
    public static function databaseVersion(): string
    {
        $driver = DB::connection()->getDriverName();
        try {
            $version = (string) (DB::selectOne($driver === 'sqlite' ? 'select sqlite_version() as v' : 'select version() as v')->v ?? '');
        } catch (Throwable) {
            $version = '';
        }
        $name = match (true) {
            stripos($version, 'mariadb') !== false => 'MariaDB', $driver === 'sqlite' => 'SQLite', default => 'MySQL',
        };

        return trim($name.' '.preg_replace('/-MariaDB.*$/i', '', $version));
    }

    /**
     * Where the budget of the cron job comes from, in one sentence ("the hoster stops a call after 33 s → budget 29 s").
     *
     * @param  array{seconds: int, source: string, measured: ?int, interval: ?int, max_execution_time: ?int}  $budget  CronBudget::report()
     */
    public static function budgetText(array $budget): string
    {
        return (string) __('system.cron_budget.'.$budget['source'], [
            'seconds' => $budget['seconds'], 'measured' => $budget['measured'] ?? '–', 'limit' => $budget['max_execution_time'] ?? '–',
            'minutes' => intdiv($budget['interval'] ?? CronBudget::DEFAULT_INTERVAL, 60),
        ]);
    }

    /** The text for the hoster when it stops the calls of the cron job too early. */
    public static function hosterText(int $seconds, ?string $locale = null, ?CronCaller $caller = null): string
    {
        $caller ??= CronCaller::current();

        return (string) __($caller === CronCaller::Web ? 'system.cron_budget.forward' : 'system.cron_budget.forward_cli', ['url' => url('/system/cron'),
            'minutes' => intdiv(CronBudget::interval($caller) ?? CronBudget::DEFAULT_INTERVAL, 60),
            'seconds' => $seconds, 'minimum' => CronBudget::MINIMUM_SECONDS], $locale);
    }

    /** @param  array{path: string, expected: string, sapi: ?string, version: ?string}  $php  Cron::phpProblem() */
    public static function phpText(array $php): string
    {
        $found = $php['version'] !== null ? 'PHP '.$php['version'].' ('.$php['sapi'].')' : null;

        return (string) __($found === null ? 'system.cron_php.none' : 'system.cron_php.wrong', ['path' => $php['path'], 'found' => $found, 'expected' => $php['expected']]);
    }

    /**
     * The public forms and the sign-up ask to confirm that the privacy policy was read – and link it
     * from the setting "Address of the privacy policy" (Administration → Organisation). While it is missing, a warning.
     *
     * @return array<string, mixed>
     */
    public static function privacyPolicyCheck(): array
    {
        $url = trim((string) Settings::get('privacy_policy_url'));
        $settings = OrganisationSettingsPage::getUrl().SettingsSearch::fragment((string) __('admin.settings.organisation'), (string) __('admin.settings.privacy_policy_url'));

        return ['key' => 'privacy_policy', 'label' => __('system.privacy_policy.label'), 'status' => $url === '' ? 'warning' : 'ok', 'url' => $settings,
            'detail' => $url === '' ? __('system.privacy_policy.missing') : $url];
    }

    public static function docsUrl(string $page): string
    {
        return Docs::url($page);
    }
}

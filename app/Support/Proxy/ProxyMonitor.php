<?php

namespace App\Support\Proxy;

use App\Models\Person;
use App\Models\SystemNotification;
use App\Support\Audit\Audit;
use App\Support\LocalTime;
use App\Support\Settings;
use App\Support\System\Docs;
use App\Support\System\SystemNotifications;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Whether the proxy setting fits the requests (02g). Not on every request: once a night the cron job compares the addresses
 * Kasmin recorded during the last day (sessions, audit log) with the list of Cloudflare, and the login of an administrator
 * checks the address of its own request.
 *
 *   requests from Cloudflare, setting not "Cloudflare"  → warning UNSET  (limits count per Cloudflare server)
 *   setting "Cloudflare", during the last day
 *     a request through Cloudflare                       → nothing (a request also directly: a quiet hint in the status)
 *     no request at all                                  → nothing (Kasmin is used seldom; package 16)
 *     no request through it, but requests directly       → warning DIRECT (the site no longer behind Cloudflare?)
 *   setting "Cloudflare", list missing or 3 days old     → warning STALE
 *
 * Each warning is a system notification (mailed once to the administrators) and a yellow notice on every page of the admin
 * interface and in the system status, until it is fixed; it resolves itself then.
 */
final readonly class ProxyMonitor
{
    public const string UNSET = 'proxy_cloudflare_unset';

    /** Until package 16: "no request through Cloudflare for a day" – no request at all is no fault; replaced by DIRECT. */
    public const string UNUSED = 'proxy_cloudflare_unused';

    /** Package 16: Cloudflare chosen, requests came directly during the last day, none through Cloudflare. */
    public const string DIRECT = 'proxy_cloudflare_direct';

    public const string STALE = 'proxy_cloudflare_list';

    /** Cloudflare ends a request that has no answer after 100 seconds; a call of the cron job through it keeps 10 % below. */
    public const int CLOUDFLARE_BUDGET = 90;

    /** At most this many recorded addresses per source are compared each night. */
    private const int CHECKED = 5000;

    public function __construct(private SystemNotifications $notifications) {}

    public static function cloudflareChosen(): bool
    {
        return Settings::bool(Proxy::ENABLED) && Settings::get(Proxy::TYPE) === 'cloudflare';
    }

    /** The section of the global settings. */
    public static function settingsUrl(): string
    {
        return url('/admin/settings/global').'#proxy';
    }

    /** The section of the documentation (an anchor in both languages). */
    public static function docsUrl(?string $locale = null): string
    {
        return Docs::url('operations/hosting', $locale).'#reverse-proxy';
    }

    /** The page with a configuration of every kind of proxy (package 12c, 35A), linked below the choice in the settings. */
    public static function configurationsUrl(?string $locale = null): string
    {
        return Docs::url('admin/proxies', $locale);
    }

    /** Once a night (cron job): the three checks. */
    public function nightly(): void
    {
        $this->checkRecorded();
        $this->checkDirect();
        $this->checkList();
    }

    /** Addresses recorded during the last day that belong to Cloudflare. */
    public function checkRecorded(): void
    {
        if (self::cloudflareChosen()) {
            $this->notifications->resolve(self::UNSET);

            return;
        }
        $found = self::recordedCloudflareAddresses();
        $found === [] ? $this->notifications->resolve(self::UNSET) : $this->raiseUnset(count($found));
    }

    /**
     * Package 16: Cloudflare chosen, and during the last day (since the setting was changed, if that is later) requests came
     * directly from outside but none through Cloudflare – the site may no longer be behind Cloudflare. No request at all is no
     * fault (Kasmin is used seldom), a request through Cloudflare settles it.
     */
    public function checkDirect(): void
    {
        $this->notifications->resolve(self::UNUSED); // the old check (before package 16) is gone
        if (! self::cloudflareChosen() || CloudflareIps::ranges() === []) {
            $this->notifications->resolve(self::DIRECT);

            return;
        }
        $since = self::windowStart();
        $through = Proxy::cloudflareSeenAt();
        $direct = Proxy::directSeenAt();
        if (($through !== null && $through->gte($since)) || $direct === null || $direct->lt($since)) {
            $this->notifications->resolve(self::DIRECT);
        } else {
            $this->raise(self::DIRECT, 'direct', []);
        }
    }

    /** The start of the day the checks look at: a day ago, or the last change of the setting when that is later. */
    private static function windowStart(): Carbon
    {
        $since = now()->subDay();
        $changed = Settings::get(Proxy::CHANGED_AT);
        if (is_string($changed) && $changed !== '') {
            $at = LocalTime::fromDatabase($changed);
            if ($at !== null && $at->gt($since)) {
                return $at;
            }
        }

        return $since;
    }

    /**
     * Package 16: with Cloudflare chosen, during the last day requests came both through Cloudflare and directly – the server is
     * reachable past Cloudflare. Only a quiet hint in the system status, no notification.
     */
    public static function reachablePastCloudflare(): bool
    {
        if (! self::cloudflareChosen()) {
            return false;
        }
        $since = self::windowStart();
        $through = Proxy::cloudflareSeenAt();
        $direct = Proxy::directSeenAt();

        return $through !== null && $through->gte($since) && $direct !== null && $direct->gte($since);
    }

    /** Cloudflare chosen, but its list is missing or older than CloudflareIps::STALE_DAYS days. */
    public function checkList(): void
    {
        if (self::cloudflareChosen() && CloudflareIps::stale()) {
            $at = CloudflareIps::fetchedAt();
            $this->raise(self::STALE, $at === null ? 'none' : 'stale', ['date' => $at?->isoFormat('L') ?? '–', 'days' => CloudflareIps::STALE_DAYS, 'error' => CloudflareIps::error() ?? '–']);
        } else {
            $this->notifications->resolve(self::STALE);
        }
    }

    /**
     * The login of an administrator: its own request is checked at once (LoginController). Through Cloudflare without the
     * setting → warning; with the setting → noted as seen.
     */
    public function atAdminLogin(Person $person, Request $request): void
    {
        if (! $person->isAdministrator()) {
            return;
        }
        if (! self::throughCloudflare($request)) {
            return;
        }
        if (self::cloudflareChosen()) {
            Settings::set(Proxy::SEEN_AT, now()->toIso8601String());
            $this->notifications->resolve(self::DIRECT);
        } else {
            $this->raiseUnset(1);
        }
    }

    /**
     * Whether a request came through Cloudflare: from one of its addresses (also without the setting), or – with the setting – from
     * a proxy of KASMIN_TRUSTED_PROXIES behind it whose CF-Connecting-IP was used (Proxy::apply() decided that, review before
     * 0.52: a CF-Connecting-IP sent to that proxy past Cloudflare does not count).
     */
    public static function throughCloudflare(Request $request): bool
    {
        if (self::cloudflareChosen() && app(Proxy::class)->viaCloudflare()) {
            return true;
        }

        return CloudflareIps::contains(Proxy::connection($request));
    }

    /**
     * The proxy settings were saved (admin interface): audit log with the old and the new values, the time of the change, the
     * list of Cloudflare at once when Cloudflare is chosen and the list is missing or older than a day, the compiled settings,
     * and the warnings that the change fixed.
     *
     * @param  array{enabled: bool, type: string|null, addresses: string}  $before
     * @return bool|null whether the list of Cloudflare was fetched; null: not needed
     */
    public function saved(array $before): ?bool
    {
        $after = self::current();
        if ($after === $before) {
            return null;
        }
        Settings::set(Proxy::CHANGED_AT, now()->toIso8601String());
        Audit::record('settings.proxy_changed', null, ['before' => $before, 'after' => $after], ['section' => 'global']);
        $fetched = null;
        if (self::cloudflareChosen()) {
            $at = CloudflareIps::fetchedAt();
            if ($at === null || $at->lt(now()->subDay())) {
                $fetched = CloudflareIps::refresh();
            }
            $this->notifications->resolve(self::UNSET);
        } else {
            $this->notifications->resolve(self::DIRECT);
        }
        app(Proxy::class)->refresh();
        $this->checkList();

        return $fetched;
    }

    /** @return array{enabled: bool, type: string|null, addresses: string} */
    public static function current(): array
    {
        $enabled = Settings::bool(Proxy::ENABLED);

        return ['enabled' => $enabled, 'type' => $enabled ? Settings::get(Proxy::TYPE) : null, 'addresses' => $enabled ? (string) Settings::get(Proxy::ADDRESSES) : ''];
    }

    /**
     * The distinct addresses of the last day (sessions in the database, audit log) that are Cloudflare's.
     *
     * @return list<string>
     */
    public static function recordedCloudflareAddresses(): array
    {
        $ranges = CloudflareIps::ranges();
        if ($ranges === []) {
            return [];
        }
        $since = now()->subDay();
        $addresses = DB::table('audit_events')->where('occurred_at', '>=', $since)->whereNotNull('ip')->distinct()->orderBy('ip')->limit(self::CHECKED)->pluck('ip');
        if (Schema::hasTable('sessions') && Schema::hasColumn('sessions', 'ip_address')) {
            $addresses = $addresses->merge(DB::table('sessions')->where('last_activity', '>=', $since->getTimestamp())->whereNotNull('ip_address')
                ->distinct()->orderBy('ip_address')->limit(self::CHECKED)->pluck('ip_address'));
        }

        $found = $addresses->filter(fn ($ip) => is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false && IpUtils::checkIp($ip, $ranges))
            ->map(fn ($ip) => (string) $ip)->unique()->sort()->all();

        return array_values($found);
    }

    /** @return Collection<int, SystemNotification> the warnings that are open now */
    public static function open(): Collection
    {
        return SystemNotification::query()->whereIn('key', [self::UNSET, self::DIRECT, self::STALE])->whereNull('resolved_at')->orderBy('id')->get();
    }

    /**
     * The warnings of the yellow band on the pages of the admin interface. Package 16: on the dashboard without those the person
     * sees there as a card (not dismissed) – the same message twice; on the other pages the band stays.
     *
     * @return Collection<int, SystemNotification>
     */
    public static function band(bool $dashboard): Collection
    {
        $open = self::open();
        $person = auth()->user();
        if (! $dashboard || ! $person instanceof Person || $open->isEmpty()) {
            return $open;
        }
        $cards = app(SystemNotifications::class)->openFor($person)->pluck('id');

        return $open->reject(fn (SystemNotification $warning) => $cards->contains($warning->id))->values();
    }

    private function raiseUnset(int $count): void
    {
        $this->raise(self::UNSET, 'unset', ['count' => $count]);
    }

    /** @param  array<string, string|int>  $replace */
    private function raise(string $key, string $text, array $replace): void
    {
        $this->notifications->raise($key, 'warning',
            ['de' => (string) __('proxy.warning.'.$text.'_title', $replace, 'de'), 'en' => (string) __('proxy.warning.'.$text.'_title', $replace, 'en')],
            ['de' => (string) __('proxy.warning.'.$text, $replace, 'de'), 'en' => (string) __('proxy.warning.'.$text, $replace, 'en')]);
    }

    /**
     * The checks of the system status: how Kasmin trusts a proxy now, and the open warnings.
     *
     * @return list<array<string, mixed>>
     */
    public static function checks(): array
    {
        $env = Proxy::envAddresses();
        $config = app(Proxy::class)->config();
        $type = $config['enabled'] ? $config['type'] : null;
        $status = 'ok';
        $parts = [];
        if ($type === null) {
            $parts[] = $env['valid'] === [] ? __('proxy.status.off') : __('proxy.status.env', ['addresses' => implode(', ', $env['valid'])]);
            $status = $env['valid'] === [] ? 'info' : 'ok';
        } elseif ($type === 'cloudflare') {
            $at = CloudflareIps::fetchedAt();
            $count = count(CloudflareIps::ranges());
            $headers = implode(', ', Proxy::HEADER_NAMES['cloudflare']);
            if ($count === 0) {
                $status = 'warning';
                $parts[] = __('proxy.status.cloudflare_none', ['error' => CloudflareIps::error() ?? '–']);
            } else {
                $parts[] = __('proxy.status.cloudflare', ['count' => $count, 'date' => $at?->isoFormat('L') ?? '–', 'headers' => $headers]);
                if (CloudflareIps::stale()) {
                    $status = 'warning';
                    $parts[] = __('proxy.status.cloudflare_stale', ['days' => CloudflareIps::STALE_DAYS, 'error' => CloudflareIps::error() ?? '–']);
                }
            }
        } else {
            $parts[] = __('proxy.status.local', ['type' => __('proxy.types.'.$type), 'addresses' => implode(', ', $config['addresses']) ?: '–', 'headers' => implode(', ', Proxy::HEADER_NAMES[$type])]);
        }
        if ($type !== null && $env['valid'] !== []) {
            $parts[] = __('proxy.status.env_also', ['addresses' => implode(', ', $env['valid'])]);
        }
        if ($env['invalid'] !== []) {
            $status = 'warning';
            $parts[] = __('proxy.status.env_invalid', ['entries' => implode(', ', $env['invalid'])]);
        }
        $checks = [['key' => 'proxy', 'label' => __('proxy.status.label'), 'status' => $status, 'detail' => implode(' ', $parts), 'url' => self::docsUrl()]];
        // Package 16: through Cloudflare and directly during the last day – a quiet hint, no notification.
        if ($type === 'cloudflare' && self::reachablePastCloudflare()) {
            $checks[] = ['key' => 'proxy_past_cloudflare', 'label' => __('proxy.status.past_cloudflare_label'), 'status' => 'info',
                'detail' => __('proxy.status.past_cloudflare', ['time' => Proxy::directSeenAt()?->diffForHumans() ?? '–']), 'url' => self::docsUrl()];
        }
        foreach (self::open() as $warning) {
            $checks[] = ['key' => 'proxy_warning', 'label' => $warning->text('title'), 'status' => 'warning', 'detail' => $warning->text('message'), 'url' => self::docsUrl(),
                'page' => ['url' => self::settingsUrl(), 'label' => __('proxy.warning_link')]];
        }

        return $checks;
    }
}

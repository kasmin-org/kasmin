<?php

namespace App\Support\Proxy;

use App\Support\LocalTime;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

/**
 * Kasmin behind a reverse proxy (02g). The global settings name the kind of proxy (Cloudflare or a proxy of the server:
 * nginx, Apache, Caddy, Traefik, HAProxy, another one) and, for a proxy of the server, its addresses. Kasmin then takes the
 * address of the browser and the scheme (https) from exactly the headers this kind of proxy sends – and only when the
 * request comes from one of its addresses (for Cloudflare: the list of its address ranges, CloudflareIps). Headers from
 * anybody else are ignored, so nobody can claim another address to get round the limits of logins, codes and forms.
 *
 * KASMIN_TRUSTED_PROXIES (environment, e.g. the container) still works: without the setting as before (every X-Forwarded-*
 * header of these addresses); with the setting its addresses are trusted in addition, with the headers of the chosen kind.
 *
 * Read cheaply on every request: the settings are compiled into a small PHP file (storage/framework/kasmin-proxy.php, kept in
 * OPcache), written again whenever they or the Cloudflare list change and every hour by the cron job; only a missing file
 * costs one database query (docs/admin/hosting.md, "Reverse proxies and Cloudflare").
 */
final class Proxy
{
    public const array TYPES = ['cloudflare', 'nginx', 'apache', 'caddy', 'traefik', 'haproxy', 'other'];

    public const string ENABLED = 'proxy_enabled';

    public const string TYPE = 'proxy_type';

    public const string ADDRESSES = 'proxy_addresses';

    /** When the proxy settings were changed last (the check "no Cloudflare address for a day" waits a day after it). */
    public const string CHANGED_AT = 'proxy_changed_at';

    /** The last time an administrator logged in through Cloudflare (ProxyMonitor); requests are noted in a file. */
    public const string SEEN_AT = 'proxy_cloudflare_seen_at';

    /**
     * Package 16: requests to these paths never count for the checks of the setting (seen through Cloudflare, seen directly) –
     * the cron job by its web address and the hooks are often called past Cloudflare on purpose, or through it by a service.
     */
    public const array NOT_COUNTED = ['system/cron', 'system/hooks/*', 'system/update/finish'];

    /**
     * Package 16: addresses that are never "directly from outside": loopback, the private networks, link-local, the shared
     * address space of providers (CGNAT) and the unspecified ones – a request from them comes from the server itself or its own
     * network (a proxy of its own, a container, a health check).
     */
    public const array LOCAL = ['127.0.0.0/8', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '169.254.0.0/16', '100.64.0.0/10', '0.0.0.0/8',
        '::1/128', '::/128', 'fc00::/7', 'fe80::/10'];

    /**
     * Review of package 16: the user agent of Kasmin's own requests to its public address (WebProtection). On a webhoster they
     * may leave through another address than the one of the server and come back directly (its DNS knows its own domains) –
     * never "directly from outside". Through Cloudflare they count: they show that the address still leads there.
     */
    public const string SELF_CHECK = 'kasmin-self-check';

    /** At most this many addresses or ranges in the setting. */
    public const int MAX_ADDRESSES = 50;

    /** The headers each kind of proxy sends (shown in the settings, the status and the documentation). */
    public const array HEADER_NAMES = [
        'cloudflare' => ['CF-Connecting-IP', 'X-Forwarded-Proto'],
        'nginx' => ['X-Forwarded-For', 'X-Real-IP', 'X-Forwarded-Proto'],
        'apache' => ['X-Forwarded-For', 'X-Forwarded-Host', 'X-Forwarded-Proto'],
        'caddy' => ['X-Forwarded-For', 'X-Forwarded-Proto', 'X-Forwarded-Host'],
        'traefik' => ['X-Forwarded-For', 'X-Forwarded-Proto', 'X-Forwarded-Host'],
        'haproxy' => ['X-Forwarded-For', 'X-Forwarded-Proto'],
        'other' => ['X-Forwarded-For', 'X-Forwarded-Proto', 'X-Forwarded-Host', 'X-Forwarded-Port'],
    ];

    /** The same as bits of Symfony (CF-Connecting-IP and X-Real-IP are copied into X-Forwarded-For first, see normalise()). */
    private const array HEADERS = [
        'cloudflare' => Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO,
        'nginx' => Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO,
        'apache' => Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PROTO,
        'caddy' => Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_HOST,
        'traefik' => Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_HOST,
        'haproxy' => Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO,
        'other' => Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT,
    ];

    /** Only KASMIN_TRUSTED_PROXIES, no setting: the headers Laravel trusts by default, as before 02g. */
    private const ENV_HEADERS = Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT
        | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PREFIX | Request::HEADER_X_FORWARDED_AWS_ELB;

    /** The version of the compiled file; another one is compiled again. */
    private const int FORMAT = 1;

    private const array OFF = ['format' => self::FORMAT, 'enabled' => false, 'type' => null, 'addresses' => [], 'cloudflare' => []];

    /** @var array{format: int, enabled: bool, type: string|null, addresses: list<string>, cloudflare: list<string>}|null */
    private ?array $config = null;

    /** Whether the request of apply() came through Cloudflare and its CF-Connecting-IP was taken. */
    private bool $viaCloudflare = false;

    /**
     * The compiled settings: from the file, or (file missing or of another version) from the database, then written to the file.
     *
     * @return array{format: int, enabled: bool, type: string|null, addresses: list<string>, cloudflare: list<string>}
     */
    public function config(): array
    {
        if ($this->config !== null) {
            return $this->config;
        }
        $file = self::cacheFile();
        if ($file !== null && is_file($file)) {
            $cached = @include $file;
            if (is_array($cached) && ($cached['format'] ?? null) === self::FORMAT) {
                /** @var array{format: int, enabled: bool, type: string|null, addresses: list<string>, cloudflare: list<string>} $cached */
                return $this->config = $cached;
            }
        }

        return $this->refresh();
    }

    /**
     * Reads the settings from the database again and writes the file. Not installed yet (or the database not reachable):
     * only KASMIN_TRUSTED_PROXIES counts, and no file is written.
     *
     * @return array{format: int, enabled: bool, type: string|null, addresses: list<string>, cloudflare: list<string>}
     */
    public function refresh(): array
    {
        $config = self::fromDatabase();
        if ($config === null) {
            return $this->config = self::OFF;
        }
        self::write($config);

        return $this->config = $config;
    }

    /**
     * Trusts the proxy for this request (middleware TrustProxies): sets the trusted addresses and headers of Symfony, and copies
     * the address header of the kind (CF-Connecting-IP, X-Real-IP) into X-Forwarded-For – only for a request from a trusted
     * address; from anybody else every forwarded header is ignored.
     */
    public function apply(Request $request): void
    {
        $this->viaCloudflare = false;
        $config = $this->config();
        $env = self::expand(self::envAddresses()['valid']);
        if (! $config['enabled'] || $config['type'] === null) {
            Request::setTrustedProxies($env, self::ENV_HEADERS);

            return;
        }
        $type = $config['type'];
        $trusted = [...($type === 'cloudflare' ? $config['cloudflare'] : $config['addresses']), ...$env];
        $remote = (string) $request->server->get('REMOTE_ADDR', '');
        // Package 16: decided before the headers are normalised (that removes the X-Forwarded-For of a request past Cloudflare).
        $counted = $type === 'cloudflare' && $config['cloudflare'] !== [] && ! $request->is(...self::NOT_COUNTED);
        $direct = $counted && $request->headers->get('User-Agent') !== self::SELF_CHECK && self::direct($request, $config['cloudflare'], $env);
        if ($trusted !== [] && $remote !== '' && IpUtils::checkIp($remote, $trusted)) {
            $this->normalise($request, $type, $config['cloudflare']);
        }
        if ($counted && $this->viaCloudflare) {
            $this->touchMarker(self::seenFile());
        } elseif ($direct) {
            $this->touchMarker(self::directFile());
        }
        Request::setTrustedProxies($trusted, self::HEADERS[$type]);
    }

    /**
     * Package 16: whether a request reached Kasmin directly from outside, past Cloudflare – the address it came from is no
     * address of Cloudflare and not local (LOCAL, the address of the server itself), and it names the host of the installation
     * (forThisSite()). Behind a proxy of KASMIN_TRUSTED_PROXIES the address that proxy saw counts (the last one it added to
     * X-Forwarded-For); without one nothing can be said.
     *
     * @param  list<string>  $cloudflare  the ranges of Cloudflare
     * @param  list<string>  $env  the addresses of KASMIN_TRUSTED_PROXIES
     */
    public static function direct(Request $request, array $cloudflare, array $env): bool
    {
        $address = self::connection($request);
        $behindOwnProxy = $env !== [] && filter_var($address, FILTER_VALIDATE_IP) !== false && IpUtils::checkIp($address, $env);
        if ($behindOwnProxy) {
            $address = self::lastForwarded($request);
        }
        if ($address === null || filter_var($address, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        if (($cloudflare !== [] && IpUtils::checkIp($address, $cloudflare)) || IpUtils::checkIp($address, self::LOCAL)) {
            return false;
        }
        // The server itself, also in another notation (an IPv4 address mapped to IPv6, ::ffff:192.0.2.80, review of package 16).
        $server = $request->server->get('SERVER_ADDR');
        if (is_string($server) && filter_var($server, FILTER_VALIDATE_IP) !== false && (IpUtils::checkIp($address, $server) || IpUtils::checkIp($server, $address))) {
            return false;
        }

        return self::forThisSite($request, $behindOwnProxy);
    }

    /**
     * Review of package 16: whether a request names the host of the installation (the public address or APP_URL). Robots that
     * scan the internet call every address of a server and name that address (or nothing) as the host – they say nothing about
     * Cloudflare and would warn an installation that is seldom used every night. A browser past Cloudflare (the DNS record no
     * longer proxied) names the host of the website. Behind a proxy of KASMIN_TRUSTED_PROXIES that sets its own host, the last
     * X-Forwarded-Host counts too.
     */
    private static function forThisSite(Request $request, bool $behindOwnProxy): bool
    {
        $own = [];
        foreach ([config('app.url'), config('kasmin.app_url')] as $url) {
            $host = is_string($url) ? self::hostOf($url) : null;
            if ($host !== null) {
                $own[] = $host;
            }
        }
        $names = [$request->headers->get('Host')];
        if ($behindOwnProxy) {
            $forwarded = explode(',', (string) $request->headers->get('X-Forwarded-Host'));
            $names[] = end($forwarded);
        }
        foreach ($names as $name) {
            $host = is_string($name) && trim($name) !== '' ? self::hostOf('http://'.trim($name)) : null;
            if ($host !== null && in_array($host, $own, true)) {
                return true;
            }
        }

        return false;
    }

    /** The host of an address, in lower case and without a dot at the end; null without one. */
    private static function hostOf(string $url): ?string
    {
        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? rtrim(strtolower($host), '.') : null;
    }

    /**
     * The headers of a request from a trusted proxy. Cloudflare: X-Forwarded-For becomes CF-Connecting-IP (Cloudflare sets it,
     * whatever the browser sent; without it the address of the connection counts). A proxy of KASMIN_TRUSTED_PROXIES in front
     * of Kasmin passes CF-Connecting-IP on from anybody who reaches it: the header counts only when the address that proxy saw
     * (the last one it added to X-Forwarded-For) is one of Cloudflare's – otherwise the address of the connection counts (review
     * before 0.52). nginx: X-Real-IP when there is no X-Forwarded-For; both, and they disagree on the visitor (one of them came
     * from the browser through a proxy that sets only the other) – the address of the connection. A forwarded scheme, host or
     * port with several values (a proxy that appends to what the browser sent, like Apache) counts with its last value – the
     * one the nearest proxy added.
     *
     * @param  list<string>  $cloudflare  the ranges of Cloudflare
     */
    private function normalise(Request $request, string $type, array $cloudflare): void
    {
        $headers = $request->headers;
        if ($type === 'cloudflare') {
            $client = trim((string) $headers->get('CF-Connecting-IP'));
            $remote = self::connection($request);
            $from = $cloudflare !== [] && IpUtils::checkIp($remote, $cloudflare) ? $remote : self::lastForwarded($request);
            if (filter_var($client, FILTER_VALIDATE_IP) !== false && $from !== null && $cloudflare !== [] && IpUtils::checkIp($from, $cloudflare)) {
                $headers->set('X-Forwarded-For', $client);
                $this->viaCloudflare = true;
            } else {
                $headers->remove('X-Forwarded-For');
            }
        } elseif ($type === 'nginx') {
            $real = trim((string) $headers->get('X-Real-IP'));
            $real = filter_var($real, FILTER_VALIDATE_IP) !== false ? $real : null;
            if (! $headers->has('X-Forwarded-For')) {
                if ($real !== null) {
                    $headers->set('X-Forwarded-For', $real);
                }
            } elseif ($real !== null && self::lastForwarded($request) !== $real) {
                $headers->remove('X-Forwarded-For');
            }
        }
        foreach (['X-Forwarded-Proto', 'X-Forwarded-Host', 'X-Forwarded-Port'] as $name) {
            $value = $headers->get($name);
            if (is_string($value) && str_contains($value, ',')) {
                $parts = explode(',', $value);
                $headers->set($name, trim((string) end($parts)));
            }
        }
    }

    /** The last address in X-Forwarded-For (the one the nearest proxy added), if it is one. */
    private static function lastForwarded(Request $request): ?string
    {
        $parts = explode(',', (string) $request->headers->get('X-Forwarded-For'));
        $last = trim((string) end($parts));

        return filter_var($last, FILTER_VALIDATE_IP) !== false ? $last : null;
    }

    /** Whether the request apply() was given came through Cloudflare (its CF-Connecting-IP was taken). */
    public function viaCloudflare(): bool
    {
        return $this->viaCloudflare;
    }

    /**
     * Notes that a request came through Cloudflare, or directly past it (package 16), for the nightly check of the setting: the
     * time of a small file next to the compiled one, touched at most once an hour – no database on a request.
     */
    private function touchMarker(?string $marker): void
    {
        if ($marker === null) {
            return;
        }
        $now = now()->getTimestamp(); // the clock of Laravel (tests travel in time)
        clearstatcache(true, $marker);
        $at = @filemtime($marker);
        if ($at === false || $at < $now - 3600) {
            @touch($marker, $now);
        }
    }

    /** Package 16: the last time a request came directly from outside, past Cloudflare (Cloudflare chosen), if known. */
    public static function directSeenAt(): ?Carbon
    {
        $marker = self::directFile();
        if ($marker !== null) {
            clearstatcache(true, $marker);
        }
        $at = $marker !== null ? @filemtime($marker) : false;

        return $at !== false ? Carbon::createFromTimestamp($at, LocalTime::timezone()) : null;
    }

    /** The last time a request or an administrator's login came through Cloudflare, if known. */
    public static function cloudflareSeenAt(): ?Carbon
    {
        $marker = self::seenFile();
        if ($marker !== null) {
            clearstatcache(true, $marker);
        }
        $file = $marker !== null ? @filemtime($marker) : false;
        $stored = null;
        try {
            $value = DB::table('system_meta')->where('key', self::SEEN_AT)->value('value');
            $stored = LocalTime::fromDatabase($value);
        } catch (Throwable) {
            // not installed
        }
        $fromFile = $file !== false ? Carbon::createFromTimestamp($file, LocalTime::timezone()) : null;
        if ($stored === null || ($fromFile !== null && $fromFile->gt($stored))) {
            return $fromFile;
        }

        return $stored;
    }

    /**
     * The compiled file; null in tests (they read the database, unless kasmin.proxy_cache names a file).
     */
    public static function cacheFile(): ?string
    {
        $configured = config('kasmin.proxy_cache');
        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        return app()->runningUnitTests() ? null : storage_path('framework/kasmin-proxy.php');
    }

    private static function seenFile(): ?string
    {
        $file = self::cacheFile();

        return $file !== null ? $file.'.cloudflare' : null;
    }

    private static function directFile(): ?string
    {
        $file = self::cacheFile();

        return $file !== null ? $file.'.direct' : null;
    }

    /** @return array{format: int, enabled: bool, type: string|null, addresses: list<string>, cloudflare: list<string>}|null */
    private static function fromDatabase(): ?array
    {
        try {
            $values = DB::table('system_meta')->whereIn('key', [self::ENABLED, self::TYPE, self::ADDRESSES, CloudflareIps::LIST])->pluck('value', 'key');
        } catch (Throwable) {
            return null;
        }
        $type = (string) ($values[self::TYPE] ?? '');
        $enabled = in_array($values[self::ENABLED] ?? '0', ['1', 'true', 'yes'], true) && in_array($type, self::TYPES, true);
        if (! $enabled) {
            return self::OFF;
        }

        return [
            'format' => self::FORMAT, 'enabled' => true, 'type' => $type,
            'addresses' => $type === 'cloudflare' ? [] : self::parse((string) ($values[self::ADDRESSES] ?? ''))['valid'],
            'cloudflare' => $type === 'cloudflare' ? CloudflareIps::decode(is_string($values[CloudflareIps::LIST] ?? null) ? $values[CloudflareIps::LIST] : null) : [],
        ];
    }

    /** @param  array<string, mixed>  $config */
    private static function write(array $config): void
    {
        $file = self::cacheFile();
        if ($file === null) {
            return;
        }
        $temporary = $file.'.'.bin2hex(random_bytes(4)).'.tmp';
        $content = "<?php\n\n// Written by Kasmin from the proxy settings (02g); changed in the global settings, never by hand.\n\nreturn ".var_export($config, true).";\n";
        if (@file_put_contents($temporary, $content) === false || ! @rename($temporary, $file)) {
            @unlink($temporary);

            return; // not writable: every request reads the database instead
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
    }

    /**
     * The addresses of KASMIN_TRUSTED_PROXIES: IP addresses and ranges of any size, and PRIVATE_SUBNETS (Symfony); anything
     * else is ignored and named in the system status.
     *
     * @return array{valid: list<string>, invalid: list<string>}
     */
    public static function envAddresses(): array
    {
        $value = config('kasmin.trusted_proxies');

        return self::parse(is_string($value) ? $value : '', strict: false);
    }

    /**
     * A list of IP addresses and ranges (CIDR), separated by commas, spaces or new lines. strict (the setting): no range wider
     * than /8 (IPv4) or /16 (IPv6) – a wider one would trust the headers of nearly anybody.
     *
     * @return array{valid: list<string>, invalid: list<string>}
     */
    public static function parse(string $value, bool $strict = true): array
    {
        $valid = $invalid = [];
        foreach (preg_split('/[\s,;]+/', trim($value)) ?: [] as $entry) {
            if ($entry === '') {
                continue;
            }
            if (! $strict && strtoupper($entry) === 'PRIVATE_SUBNETS') {
                $valid[] = 'PRIVATE_SUBNETS';
            } elseif (self::validRange($entry, $strict ? 8 : 0, $strict ? 16 : 0)) {
                $valid[] = strtolower($entry);
            } else {
                $invalid[] = $entry;
            }
        }

        return ['valid' => array_values(array_unique($valid)), 'invalid' => array_values(array_unique($invalid))];
    }

    /** An IP address, or a range with at least $min4 (IPv4) or $min6 (IPv6) bits of prefix. */
    public static function validRange(string $entry, int $min4 = 0, int $min6 = 0): bool
    {
        $bits = null;
        $address = $entry;
        if (str_contains($entry, '/')) {
            [$address, $prefix] = explode('/', $entry, 2);
            if (! ctype_digit($prefix) || strlen($prefix) > 3) {
                return false;
            }
            $bits = (int) $prefix;
        }
        $v4 = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
        if (! $v4 && filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            return false;
        }

        return $bits === null || ($v4 ? $bits >= $min4 && $bits <= 32 : $bits >= $min6 && $bits <= 128);
    }

    /**
     * @param  list<string>  $addresses
     * @return list<string>
     */
    private static function expand(array $addresses): array
    {
        $expanded = [];
        foreach ($addresses as $address) {
            array_push($expanded, ...($address === 'PRIVATE_SUBNETS' ? IpUtils::PRIVATE_SUBNETS : [$address]));
        }

        return $expanded;
    }

    /**
     * The address of the connection of a request (REMOTE_ADDR), not the address of the browser behind a proxy.
     */
    public static function connection(Request $request): string
    {
        return (string) $request->server->get('REMOTE_ADDR', '');
    }
}

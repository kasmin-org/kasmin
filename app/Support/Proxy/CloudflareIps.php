<?php

namespace App\Support\Proxy;

use App\Support\LocalTime;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

/**
 * The address ranges of Cloudflare (02g): not in the code, but asked from Cloudflare by the cron job once a day (and at once
 * when Cloudflare is chosen in the settings), checked (only IPv4 and IPv6 ranges, none wider than /8 or /16, at most 200) and
 * stored in the database with the time. A failed request keeps the last list; after STALE_DAYS days without a new one the
 * system status warns (and, with Cloudflare chosen, a system notification). Without any list Kasmin trusts no header of
 * Cloudflare.
 */
final class CloudflareIps
{
    /** One request with both lists (the same as https://www.cloudflare.com/ips-v4 and /ips-v6). */
    public const string URL = 'https://api.cloudflare.com/client/v4/ips';

    public const string LIST = 'cloudflare_ips';

    /** Time of the last list that was fetched and valid. */
    public const string AT = 'cloudflare_ips_at';

    /** Time of the last request, valid or not. */
    public const string TRIED = 'cloudflare_ips_tried_at';

    /** Why the last request failed (empty: it did not). */
    public const string ERROR = 'cloudflare_ips_error';

    public const int STALE_DAYS = 3;

    public const int MAX_RANGES = 200;

    /** An answer larger than this is no list of Cloudflare (review after 0.52; the real one has about 1.5 KB). */
    public const int MAX_BYTES = 65536;

    /** @return list<string> the stored ranges (empty: none yet) */
    public static function ranges(): array
    {
        return self::decode(Settings::get(self::LIST));
    }

    /** @return list<string> */
    public static function decode(?string $json): array
    {
        $list = is_string($json) && $json !== '' ? json_decode($json, true) : null;
        if (! is_array($list)) {
            return [];
        }

        return array_values(array_filter($list, fn ($range) => is_string($range) && Proxy::validRange($range, 8, 16)));
    }

    public static function fetchedAt(): ?Carbon
    {
        $at = Settings::get(self::AT);

        return LocalTime::fromDatabase($at);
    }

    public static function error(): ?string
    {
        $error = Settings::get(self::ERROR);

        return $error !== null && $error !== '' ? $error : null;
    }

    /** No list, or none fetched for STALE_DAYS days. */
    public static function stale(): bool
    {
        $at = self::fetchedAt();

        return $at === null || $at->lt(now()->subDays(self::STALE_DAYS));
    }

    /** Whether an address is one of Cloudflare's (false without a list). */
    public static function contains(string $address): bool
    {
        $ranges = self::ranges();

        return $ranges !== [] && filter_var($address, FILTER_VALIDATE_IP) !== false && IpUtils::checkIp($address, $ranges);
    }

    /**
     * Asks Cloudflare once a day; after a failure again an hour later while Cloudflare is chosen, else after six hours.
     *
     * @return bool|null whether a list was stored; null: not due
     */
    public static function refreshIfDue(): ?bool
    {
        $at = self::fetchedAt();
        $tried = Settings::get(self::TRIED);
        $retry = Settings::get(Proxy::TYPE) === 'cloudflare' && Settings::bool(Proxy::ENABLED) ? 1 : 6;
        if ($at !== null && $at->gt(now()->subHours(20))) {
            return null;
        }
        if ($tried !== null && $tried !== '' && Carbon::parse($tried)->gt(now()->subHours($retry)->addMinute())) {
            return null;
        }

        return self::refresh();
    }

    /** Asks Cloudflare now; a valid list replaces the stored one, else the stored one stays and the error is kept. */
    public static function refresh(): bool
    {
        Settings::set(self::TRIED, now()->toIso8601String());
        try {
            // No redirect (it could leave HTTPS), and the download stops at MAX_BYTES (review after 0.52).
            $response = Http::connectTimeout(5)->timeout(10)->acceptJson()->withUserAgent('Kasmin')
                ->withOptions(['allow_redirects' => false, 'progress' => function (mixed $total, mixed $done): void {
                    if ((int) $total > self::MAX_BYTES || (int) $done > self::MAX_BYTES) {
                        throw new RuntimeException('Answer too large');
                    }
                }])->get(self::URL);
            if (! $response->successful()) {
                throw new RuntimeException('HTTP '.$response->status());
            }
            if (strlen($response->body()) > self::MAX_BYTES) {
                throw new RuntimeException('Answer too large');
            }
            $ranges = self::validate($response->json());
        } catch (Throwable $e) {
            Settings::set(self::ERROR, mb_substr($e->getMessage(), 0, 200));

            return false;
        }
        Settings::set(self::LIST, (string) json_encode($ranges));
        Settings::set(self::AT, now()->toIso8601String());
        Settings::set(self::ERROR, '');
        app(Proxy::class)->refresh();

        return true;
    }

    /**
     * A range that overlaps an internal one (private, loopback, link-local …; review after 0.52): never Cloudflare's – such a range
     * in the list would trust the headers of every computer in the own network.
     */
    private static function internal(string $range): bool
    {
        $network = explode('/', $range)[0];
        foreach (IpUtils::PRIVATE_SUBNETS as $internal) {
            if (IpUtils::checkIp($network, $internal) || IpUtils::checkIp(explode('/', $internal)[0], $range)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The ranges of an answer of Cloudflare; anything else than ranges (an address without a prefix, a range wider than /8 or
     * /16, more than MAX_RANGES, no IPv4 range at all) refuses the whole answer.
     *
     * @return list<string>
     */
    public static function validate(mixed $answer): array
    {
        $result = is_array($answer) && ($answer['success'] ?? false) === true && is_array($answer['result'] ?? null) ? $answer['result'] : null;
        $v4 = $result['ipv4_cidrs'] ?? null;
        $v6 = $result['ipv6_cidrs'] ?? [];
        if (! is_array($v4) || ! is_array($v6) || $v4 === []) {
            throw new RuntimeException('Unexpected answer');
        }
        $ranges = [];
        foreach ([[$v4, FILTER_FLAG_IPV4], [$v6, FILTER_FLAG_IPV6]] as [$list, $family]) {
            foreach ($list as $range) {
                if (! is_string($range) || ! str_contains($range, '/') || ! Proxy::validRange($range, 8, 16)
                    || filter_var(explode('/', $range)[0], FILTER_VALIDATE_IP, $family) === false || self::internal($range)) {
                    throw new RuntimeException('Not a range: '.mb_substr(is_scalar($range) ? (string) $range : gettype($range), 0, 60));
                }
                $ranges[] = strtolower($range);
            }
        }
        if (count($ranges) > self::MAX_RANGES) {
            throw new RuntimeException('Too many ranges');
        }

        return array_values(array_unique($ranges));
    }
}

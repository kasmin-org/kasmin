<?php

namespace App\Support\Install;

use Illuminate\Support\Facades\Cache;

/**
 * Proposals for the mail server (N2), shown next to the fields of the installer and of Settings → Mail, to be taken over with a
 * click: the server mail.<domain> and the name the address of this installation has in the DNS backwards (PTR) – on shared
 * hosting often the name of the hoster's server that also sends mail (e.g. w0123.kasserver.com). The sender kasmin@<domain> and
 * "<organisation> via Kasmin".
 *
 * Only the own public address is ever looked up (its A/AAAA record, then the PTR of that address), once a day per address –
 * never a name somebody typed in.
 */
final class MailSuggestions
{
    /**
     * Second-level suffixes under which a domain has three labels (a small part of the Public Suffix List, the common ones in
     * German- and English-speaking countries and a few others): for verein.or.at the domain is verein.or.at, not or.at. A suffix
     * that is not listed gives the last two labels.
     */
    public const array SUFFIXES = [
        'co.at', 'or.at', 'ac.at', 'gv.at', 'priv.at',
        'co.uk', 'org.uk', 'me.uk', 'ltd.uk', 'plc.uk', 'net.uk', 'ac.uk', 'gov.uk', 'sch.uk', 'nhs.uk', 'police.uk',
        'com.au', 'net.au', 'org.au', 'edu.au', 'gov.au', 'asn.au', 'id.au',
        'co.nz', 'net.nz', 'org.nz', 'ac.nz', 'school.nz', 'govt.nz',
        'co.za', 'org.za', 'net.za', 'co.in', 'org.in', 'net.in', 'co.jp', 'or.jp', 'ne.jp', 'ac.jp', 'co.kr', 'or.kr',
        'com.br', 'org.br', 'net.br', 'com.ar', 'org.ar', 'com.mx', 'org.mx', 'com.tr', 'org.tr', 'co.il', 'org.il',
        'com.pl', 'org.pl', 'net.pl', 'com.cn', 'org.cn', 'net.cn', 'com.sg', 'org.sg', 'com.hk', 'org.hk', 'com.tw', 'org.tw',
        'com.ua', 'org.ua', 'co.hu', 'com.es', 'org.es', 'com.pt', 'org.pt', 'com.gr', 'org.gr', 'com.cy', 'com.mt', 'org.mt',
        'co.ke', 'or.ke', 'com.ng', 'org.ng', 'com.eg', 'com.my', 'org.my', 'com.ph', 'org.ph', 'co.id', 'or.id', 'co.th', 'or.th',
    ];

    /**
     * The domain a person registers for a host name: demo-dev.kasmin.org → kasmin.org, lager.verein.or.at → verein.or.at; null
     * for an IP address, localhost or a name without a dot.
     */
    public static function registrableDomain(?string $host): ?string
    {
        $host = strtolower(rtrim(trim((string) $host, " []\t"), '.'));
        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP) !== false || ! str_contains($host, '.') || $host === 'localhost' || str_ends_with($host, '.localhost')
            || preg_match('/^[a-z0-9.-]+$/', $host) !== 1) {
            return null;
        }
        $labels = explode('.', $host);
        $two = implode('.', array_slice($labels, -2));
        if (in_array($two, self::SUFFIXES, true)) {
            return count($labels) >= 3 ? implode('.', array_slice($labels, -3)) : null;
        }

        return $two;
    }

    /** kasmin@<domain of the public address>, or null. */
    public static function senderAddress(string $publicUrl): ?string
    {
        $host = parse_url($publicUrl, PHP_URL_HOST);
        $domain = self::registrableDomain(is_string($host) ? $host : null);

        return $domain === null ? null : 'kasmin@'.$domain;
    }

    /** "<organisation> via Kasmin" – recipients see who sends, and that it is the software of the organisation. */
    public static function senderName(string $organisation): string
    {
        $organisation = trim($organisation);

        return $organisation === '' ? 'Kasmin' : mb_substr($organisation, 0, 100).' via Kasmin';
    }

    /**
     * The proposals for the server: mail.<domain> and the PTR name of the own address.
     *
     * @param  (callable(string): list<string>)|null  $resolve  host => addresses (tests)
     * @param  (callable(string): ?string)|null  $reverse  address => PTR name (tests)
     * @return list<string>
     */
    public static function hosts(string $publicUrl, ?callable $resolve = null, ?callable $reverse = null): array
    {
        $host = (string) parse_url($publicUrl, PHP_URL_HOST);
        $list = [];
        if (($domain = self::registrableDomain($host)) !== null) {
            $list[] = 'mail.'.$domain;
        }
        if (($ptr = self::ptrName($host, $resolve, $reverse)) !== null) {
            $list[] = $ptr;
        }

        return array_values(array_unique($list));
    }

    /**
     * The name in the DNS of the address of $host (forward, then PTR) – the host of the own public address only. Kept for a day.
     *
     * @param  (callable(string): list<string>)|null  $resolve
     * @param  (callable(string): ?string)|null  $reverse
     */
    public static function ptrName(string $host, ?callable $resolve = null, ?callable $reverse = null): ?string
    {
        $host = strtolower(trim($host, " []\t."));
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost')) {
            return null;
        }
        $lookup = function () use ($host, $resolve, $reverse): string {
            $address = filter_var($host, FILTER_VALIDATE_IP) !== false ? $host : (($resolve ?? self::resolve(...))($host)[0] ?? null);
            if ($address === null || filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return '';
            }
            $name = strtolower(rtrim((string) ($reverse ?? self::reverse(...))($address), '.'));

            return $name !== $address && preg_match('/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $name) === 1 ? $name : '';
        };
        $name = $resolve !== null || $reverse !== null ? $lookup() : Cache::remember('kasmin.mail_ptr.'.sha1($host), 86400, $lookup);

        return $name === '' ? null : $name;
    }

    /**
     * Whether to warn (yellow): no encryption and a server that is not this one – not localhost, not the public name of this
     * installation, not its PTR name, not one of its addresses.
     *
     * @param  list<string>  $own  further names and addresses of this server
     */
    public static function warn(string $encryption, string $host, string $publicUrl, array $own = []): bool
    {
        if ($encryption !== 'none' || trim($host) === '') {
            return false;
        }

        return ! in_array(strtolower(trim($host, " []\t.")), self::ownHosts($publicUrl, $own), true) && ! str_starts_with(trim($host), '127.');
    }

    /**
     * The names and addresses that are this server (for warn() and for the page, which warns without a request).
     *
     * @param  list<string>  $own
     * @return list<string>
     */
    public static function ownHosts(string $publicUrl, array $own = [], ?callable $resolve = null, ?callable $reverse = null): array
    {
        $host = strtolower((string) parse_url($publicUrl, PHP_URL_HOST));
        $list = ['localhost', '127.0.0.1', '::1', trim($host, '[]'), ...array_map(fn (string $h) => strtolower(trim($h, " []\t.")), $own)];
        if (($ptr = self::ptrName($host, $resolve, $reverse)) !== null) {
            $list[] = $ptr;
        }

        return array_values(array_unique(array_filter($list, fn (string $h) => $h !== '')));
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        $addresses = @gethostbynamel($host);

        return $addresses === false ? [] : $addresses;
    }

    private static function reverse(string $address): ?string
    {
        $name = @gethostbyaddr($address);

        return is_string($name) ? $name : null;
    }
}

<?php

namespace App\Support\Install;

use App\Support\Mail\MailEncryption;

/**
 * Proposals for the mail server (N2), shown next to the fields of the installer and of Settings → Mail, to be taken over with a
 * click, and whether a mail server is this computer. The sender kasmin@<domain> and "<organisation> via Kasmin".
 *
 * N10 (9, 10): only names that resolve, each with where it comes from (the MX of the domain, this server, …), and "this server"
 * by the addresses: a name is this server when it resolves to SERVER_ADDR, an address of the network interfaces or a loopback
 * address – not by its name, and never by the addresses of the domain, which behind Cloudflare are those of the proxy. The DNS
 * and the interfaces are asked through NetworkLookup (the tests answer without a network). A name typed into the field is only
 * resolved to decide on the warning – the check of the mail server connects to it anyway.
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
     * N10 (12): the proposals for the sender address – kasmin@ and no-reply@ the domain of this installation, never another
     * domain; empty for an address without a domain (an IP address, localhost). The field starts empty: a server sends only with
     * an address it accepts.
     *
     * @return list<string>
     */
    public static function senderAddresses(string $publicUrl): array
    {
        $host = parse_url($publicUrl, PHP_URL_HOST);
        $domain = self::registrableDomain(is_string($host) ? $host : null);

        return $domain === null ? [] : ['kasmin@'.$domain, 'no-reply@'.$domain];
    }

    /** Mail servers (MX) of known providers that receive only: the server to send through instead (N10, 9). */
    private const array PROVIDERS = [
        'microsoft' => ['/\.mail\.protection\.outlook\.com$/', 'smtp.office365.com'],
        'google' => ['/(^|\.)(aspmx\.l\.google\.com|googlemail\.com|google\.com)$/', 'smtp.gmail.com'],
    ];

    /** At most this many addresses of this computer are looked up backwards (PTR). */
    private const int MAX_REVERSE = 4;

    /**
     * N10 (9): the proposals for the mail server, each with where it comes from – only names that resolve in the DNS:
     *
     * 1. the mail servers (MX) of the domain of the public address – where it has none, of the domain above it (demo.example.org,
     *    then example.org). The MX receives mail; at shared hosters (e.g. all-inkl) the same server takes the mail to send as
     *    well. For Microsoft 365 (*.mail.protection.outlook.com) and Google (aspmx.l.google.com …) the server to send through is
     *    proposed instead: smtp.office365.com and smtp.gmail.com, STARTTLS on port 587;
     * 2. the names in the DNS of the addresses of this web server (PTR of SERVER_ADDR and of the public addresses of its network
     *    interfaces – never of the address of the domain, which behind Cloudflare or another proxy is the proxy).
     *
     * The first proposal is the value the field starts with. "local": the name is this server (isThisServer()) – then "no
     * encryption" earns no warning.
     *
     * @param  array<string, mixed>  $server  $_SERVER (SERVER_ADDR, LOCAL_ADDR)
     * @return list<array{host: string, origin: string, local: bool, port: int, encryption: string, kind: string}>
     */
    public static function proposals(string $publicUrl, array $server = [], ?NetworkLookup $net = null): array
    {
        $net ??= app(NetworkLookup::class);
        $own = self::ownAddresses($server, $net);
        $candidates = [];
        foreach (self::mailDomains($publicUrl) as $zone) {
            $mx = $net->mx($zone);
            foreach ($mx as $name) {
                $provider = null;
                foreach (self::PROVIDERS as $key => [$pattern, $send]) {
                    if (preg_match($pattern, strtolower(rtrim($name, '.'))) === 1) {
                        $provider = [$key, $send];
                        break;
                    }
                }
                $candidates[] = $provider === null
                    ? [$name, (string) __('install.mail.origin.mx', ['domain' => $zone]), 'mx']
                    : [$provider[1], (string) __('install.mail.origin.'.$provider[0], ['domain' => $zone]), 'provider'];
            }
            if ($mx !== []) {
                break; // the domain above only where this one has no MX
            }
        }
        $addresses = [];
        foreach (['SERVER_ADDR', 'LOCAL_ADDR'] as $key) {
            $addresses[] = is_string($server[$key] ?? null) ? trim($server[$key], "[] \t") : '';
        }
        $addresses = array_slice(array_values(array_unique(array_filter([...$addresses, ...$net->interfaceAddresses()],
            fn (string $a) => filter_var($a, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false))), 0, self::MAX_REVERSE);
        foreach ($addresses as $address) {
            if (($ptr = $net->reverse($address)) !== null) {
                $candidates[] = [$ptr, (string) __('install.mail.origin.server'), 'server'];
            }
        }
        $list = [];
        $thisServer = (string) __('install.mail.origin.server');
        foreach ($candidates as [$name, $origin, $kind]) {
            $name = strtolower(rtrim(trim($name), '.'));
            if (isset($list[$name]) || preg_match('/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $name) !== 1 || $net->addresses($name) === []) {
                continue; // a full name that resolves, once
            }
            $local = $kind !== 'provider' && self::isThisServer($name, $own, $net);
            $list[$name] = ['host' => $name, 'origin' => $local && $origin !== $thisServer ? $origin.', '.$thisServer : $origin, 'local' => $local,
                'port' => MailEncryption::DEFAULT_PORT, 'encryption' => MailEncryption::DEFAULT, 'kind' => $kind];
        }

        return array_values($list);
    }

    /**
     * The domains whose MX are asked, in this order: the host of the public address and each domain above it down to the
     * registrable domain (demo.camp.example.org, camp.example.org, example.org). Empty for an IP address or localhost.
     *
     * @return list<string>
     */
    public static function mailDomains(string $publicUrl): array
    {
        $host = strtolower(rtrim(trim((string) parse_url($publicUrl, PHP_URL_HOST), '[] '), '.'));
        $domain = self::registrableDomain($host);
        if ($domain === null) {
            return [];
        }
        $list = [];
        $labels = explode('.', $host);
        while ($labels !== [] && str_ends_with(implode('.', $labels), $domain)) {
            $list[] = implode('.', $labels);
            if (implode('.', $labels) === $domain) {
                break;
            }
            array_shift($labels);
        }

        return $list;
    }

    /**
     * The names of proposals() – for the list of a field (Settings → Mail).
     *
     * @param  array<string, mixed>  $server
     * @return list<string>
     */
    public static function hosts(string $publicUrl, array $server = [], ?NetworkLookup $net = null): array
    {
        return array_column(self::proposals($publicUrl, $server, $net), 'host');
    }

    /**
     * N10 (10): the addresses of this web server – SERVER_ADDR (LOCAL_ADDR on IIS) and the addresses of its network interfaces
     * (net_get_interfaces(), where it is switched on). Never the addresses of the domain of the site: behind a proxy they are the
     * proxy's.
     *
     * @param  array<string, mixed>  $server
     * @return list<string>
     */
    public static function ownAddresses(array $server, ?NetworkLookup $net = null): array
    {
        $net ??= app(NetworkLookup::class);
        $own = [];
        foreach (['SERVER_ADDR', 'LOCAL_ADDR'] as $key) {
            if (is_string($server[$key] ?? null) && filter_var(trim($server[$key], '[] '), FILTER_VALIDATE_IP) !== false) {
                $own[] = trim($server[$key], '[] ');
            }
        }

        return array_values(array_unique(array_map(self::normalAddress(...), [...$own, ...$net->interfaceAddresses()])));
    }

    /**
     * N10 (10): whether a mail server is this computer – localhost, a loopback address (127.0.0.0/8, ::1), an address of $own, or a
     * name whose every address is one of them (e.g. the MX w0123.webhost.example that resolves to SERVER_ADDR). A name that does
     * not resolve is not.
     *
     * @param  list<string>  $own  ownAddresses()
     */
    public static function isThisServer(string $host, array $own, ?NetworkLookup $net = null): bool
    {
        $host = strtolower(rtrim(trim($host, " []\t"), '.'));
        if ($host === '') {
            return false;
        }
        if ($host === 'localhost' || str_ends_with($host, '.localhost')) {
            return true;
        }
        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : ($net ?? app(NetworkLookup::class))->addresses($host);
        $own = array_map(self::normalAddress(...), $own);
        foreach ($addresses as $address) {
            $address = self::normalAddress($address);
            if (! self::loopback($address) && ! in_array($address, $own, true)) {
                return false;
            }
        }

        return $addresses !== [];
    }

    /**
     * Whether to warn (yellow): no encryption and a server that is not this computer (isThisServer()).
     *
     * @param  array<string, mixed>  $server  $_SERVER
     */
    public static function warn(string $encryption, string $host, array $server = [], ?NetworkLookup $net = null): bool
    {
        if ($encryption !== 'none' || trim($host) === '') {
            return false;
        }

        return ! self::isThisServer($host, self::ownAddresses($server, $net), $net);
    }

    /**
     * The names and addresses the page knows to be this server, so that it warns without a request while a name is typed:
     * localhost, the loopback addresses, the own addresses and the proposals that are this server.
     *
     * @param  list<array{host: string, origin: string, local: bool, port: int, encryption: string, kind: string}>  $proposals
     * @param  array<string, mixed>  $server
     * @return list<string>
     */
    public static function ownHosts(array $proposals, array $server = [], ?NetworkLookup $net = null): array
    {
        $local = array_column(array_filter($proposals, fn (array $p): bool => $p['local']), 'host');

        return array_values(array_unique(['localhost', '127.0.0.1', '::1', ...self::ownAddresses($server, $net), ...$local]));
    }

    private static function loopback(string $address): bool
    {
        return $address === '::1' || (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false && str_starts_with($address, '127.'));
    }

    /** One spelling of an address (IPv6 shortened, lower case; an IPv4 address written as IPv6 as IPv4). */
    private static function normalAddress(string $address): string
    {
        $binary = @inet_pton(trim($address, '[] '));
        if ($binary === false) {
            return strtolower($address);
        }
        if (strlen($binary) === 16 && str_starts_with($binary, str_repeat("\0", 10)."\xff\xff")) {
            $binary = substr($binary, 12);
        }

        return (string) inet_ntop($binary);
    }
}

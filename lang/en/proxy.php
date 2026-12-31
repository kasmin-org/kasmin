<?php

// Reverse proxies and Cloudflare: global settings, system status, warnings.
return [
    'section_hint' => 'Needed only when Kasmin runs on a server of its own behind a reverse proxy or Cloudflare; on ordinary web hosting it stays off. Whether requests reach Kasmin through a reverse proxy or Cloudflare. Kasmin then takes the address of the visitor from the headers of the proxy – only for requests from the proxy itself – for the limits of logins, codes and forms and for the audit log.',
    'technical' => 'Technical', 'technical_hint' => 'Only few need these two. If in doubt, leave them off. Switches take effect at once.',
    'enabled' => 'Running behind a proxy?',
    'type' => 'Kind of proxy',
    'types' => [
        'cloudflare' => 'Cloudflare',
        'own' => 'Own proxy (e.g. nginx, Apache, Caddy, Traefik, HAProxy)',
    ],
    'addresses' => 'Addresses of the proxy',
    'addresses_hint' => 'IP addresses or ranges (CIDR) the proxy connects from, separated by commas – e.g. 127.0.0.1 when it runs on the same server, or 172.16.0.0/12 for a Docker network. Kasmin trusts its headers only from these addresses.',
    'addresses_invalid' => 'Not an IP address or range (a range at most /8 for IPv4 and /16 for IPv6): :entries',
    'addresses_too_many' => 'At most :max addresses or ranges.',
    'trusts' => 'Kasmin trusts: :headers.',
    'explain' => [
        'cloudflare' => 'Kasmin takes the address of the visitor from CF-Connecting-IP and the scheme from X-Forwarded-Proto – only for requests from the address ranges of Cloudflare, which the cron job fetches every night (and once now when you save). Set the SSL/TLS mode of Cloudflare to "Full (strict)". Cloudflare cuts a request after 100 seconds.',
        'own' => 'Kasmin takes the address of the visitor from X-Forwarded-For (or X-Real-IP when there is no X-Forwarded-For) and the scheme from X-Forwarded-Proto – only from the addresses below. The proxy must set these headers itself and pass the host on unchanged (Apache: ProxyPreserveHost On). The documentation has an example for every proxy.',
    ],
    'docs' => 'Documentation: reverse proxies and Cloudflare',
    'configurations' => 'Configurations of the proxy (examples)',
    'fetched' => 'The address list of Cloudflare was fetched (:count ranges).',
    'fetch_failed' => 'The address list of Cloudflare could not be fetched (:error). Until Kasmin has one, it trusts no header of Cloudflare; the cron job tries again every hour.',
    'warning_link' => 'Open the proxy settings',
    'status' => [
        'label' => 'Reverse proxy',
        'off' => 'No proxy set: Kasmin uses the address of the connection.',
        'env' => 'Trusted through KASMIN_TRUSTED_PROXIES: :addresses (all X-Forwarded headers); no proxy in the settings.',
        'local' => ':type at :addresses; trusted headers: :headers.',
        'cloudflare' => 'Cloudflare: :count address ranges from :date; trusted headers: :headers.',
        'cloudflare_none' => 'Cloudflare is chosen, but Kasmin has no list of its addresses yet (:error): no header of Cloudflare is trusted.',
        'cloudflare_stale' => 'No newer list for :days days (:error); the last one stays in use.',
        'env_also' => 'In addition KASMIN_TRUSTED_PROXIES: :addresses.',
        'past_cloudflare_label' => 'Reachable past Cloudflare',
        'past_cloudflare' => 'During the last day requests came through Cloudflare and also directly from outside to the server (last :time). The server can be reached past Cloudflare; that is no fault, but the protection and the cache of Cloudflare do not apply to these requests. If you do not want that, let only the addresses of Cloudflare through the firewall.',
        'env_invalid' => 'KASMIN_TRUSTED_PROXIES has entries that are no addresses and are ignored: :entries.',
    ],
    'warning' => [
        'unset_title' => 'Requests come through Cloudflare',
        'unset' => 'Requests reach Kasmin through Cloudflare (addresses of Cloudflare seen: :count), but the proxy setting is not "Cloudflare". So every visitor seems to come from a server of Cloudflare: the limits of logins, codes and forms count for many visitors together, and the audit log shows Cloudflare instead of the visitor. Choose "Cloudflare" in the global settings, section Technical – or, with a proxy of your own behind Cloudflare, let it pass on the address of the visitor.',
        // No request at all is no fault any more; the warning comes only when requests come directly instead of through Cloudflare.
        'direct_title' => 'Requests come directly instead of through Cloudflare',
        'direct' => 'Requests come directly instead of through Cloudflare – is the website no longer behind Cloudflare? The proxy setting is "Cloudflare", but during the last day no request came through Cloudflare, while requests from outside came directly to the server. If the website is no longer behind Cloudflare, switch the setting off or choose the right kind of proxy: otherwise the headers of Cloudflare are trusted needlessly. If it is still behind it, the server can also be reached past Cloudflare – let only Cloudflare in (firewall).',
        'none_title' => 'No address list of Cloudflare',
        'none' => 'The proxy setting is "Cloudflare", but Kasmin could not fetch the list of Cloudflare\'s addresses yet (:error). Until then it trusts no header of Cloudflare. The server must be able to reach api.cloudflare.com.',
        'stale_title' => 'Address list of Cloudflare outdated',
        'stale' => 'The list of Cloudflare\'s addresses is from :date: no newer one for :days days (:error). Kasmin keeps using it; new addresses of Cloudflare are not trusted. The server must be able to reach api.cloudflare.com.',
    ],
];

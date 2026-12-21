# Proxy configurations

A reverse proxy takes the requests of the browsers and passes them on to Kasmin: Cloudflare, a web server of your own (nginx, Apache, Caddy, Traefik, HAProxy) or both in a row. Why the setting matters and how
Kasmin reads the headers: [Reverse proxies and Cloudflare](requirements.md#reverse-proxy). On ordinary web space you need none of this. In all examples Kasmin listens on `127.0.0.1:8080` and the proxy provides
HTTPS for `verein.example.org`.

## What to set in Kasmin

Two places work together: *Administration → Global settings → Technical* (*Running behind a proxy?*, **Kind of proxy** *Cloudflare* or *Own proxy*, for an own proxy its **addresses**) and the variable
`KASMIN_TRUSTED_PROXIES` in `.env` or in the container ([how they combine](requirements.md#kasmin_trusted_proxies-and-the-setting)).

| Situation | Kind | Addresses | `KASMIN_TRUSTED_PROXIES` |
|---|---|---|---|
| no proxy, ordinary web hosting | off | – | empty |
| Cloudflare directly in front of Kasmin | Cloudflare | – | empty |
| nginx, Apache or Caddy on the same server | Own proxy | `127.0.0.1` | empty |
| Caddy or Traefik in Docker | Own proxy | the Docker network, e.g. `172.30.0.0/24` | empty |
| proxy on another server | Own proxy | its address, e.g. `10.0.0.5` | empty |
| **Cloudflare → nginx → Kasmin** | **Cloudflare** | – | **address of nginx**, e.g. `127.0.0.1` |

## Cloudflare directly in front of Kasmin

1. Cloudflare: *SSL/TLS → Overview* → **Full (strict)**; Kasmin needs a valid certificate (of the hosting, Let's Encrypt or a Cloudflare *Origin certificate*).
2. Kasmin: *Running behind a proxy?* on, kind **Cloudflare**, save. Kasmin fetches the address list at once and then daily.

Cloudflare sets `CF-Connecting-IP` and `X-Forwarded-Proto` itself; nothing more is needed.

## nginx

nginx sends no forwarded header by itself:

```nginx
server {
    listen 443 ssl;
    http2 on;
    server_name verein.example.org;
    ssl_certificate     /etc/letsencrypt/live/verein.example.org/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/verein.example.org/privkey.pem;

    client_max_body_size 20m;     # uploads: at least the limit of PHP
    proxy_read_timeout   300s;    # the web cron may run up to 240 seconds

    location / {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host              $host;
        proxy_set_header X-Real-IP         $remote_addr;
        proxy_set_header X-Forwarded-For   $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
}
```

Kasmin: kind **Own proxy**, addresses `127.0.0.1`. Set `X-Forwarded-For` as above (`X-Real-IP` counts only without it) and keep `Host`.

## Apache (mod_proxy)

mod_proxy sends `X-Forwarded-For` itself but not the scheme. With `mod_proxy`, `mod_proxy_http` and `mod_headers` in the `<VirtualHost *:443>`:

```apache
ProxyPreserveHost On
ProxyPass        / http://127.0.0.1:8080/
ProxyPassReverse / http://127.0.0.1:8080/
ProxyTimeout     300
RequestHeader set X-Forwarded-Proto "https"
```

Kasmin: kind **Own proxy**, addresses `127.0.0.1`. `ProxyPreserveHost On` is needed: Kasmin takes the host from `Host`.

## Caddy

```text
verein.example.org {
    reverse_proxy 127.0.0.1:8080
}
```

Caddy sends everything needed and gets its certificate itself. Kasmin: kind **Own proxy**, addresses `127.0.0.1` (in Docker its network).

## Traefik

Give the Docker network a fixed range so that it can be named:

```yaml
services:
  kasmin:
    image: ghcr.io/kasmin-org/kasmin:latest
    environment:
      KASMIN_TLS: "off"                          # Traefik provides HTTPS
      KASMIN_TRUSTED_PROXIES: "172.30.0.0/24"    # works before the first login
    labels:
      traefik.enable: "true"
      traefik.http.routers.kasmin.rule: Host(`verein.example.org`)
      traefik.http.routers.kasmin.tls.certresolver: letsencrypt
      traefik.http.services.kasmin.loadbalancer.server.port: "80"
    networks: [proxy]
  traefik:
    image: traefik:v3
    networks: [proxy]
    # … entry points, certificate resolver
networks:
  proxy:
    ipam:
      config:
        - subnet: 172.30.0.0/24
```

Kasmin: kind **Own proxy**, addresses `172.30.0.0/24`. Never publish port 80 of the container to the internet.

## HAProxy

`option forwardfor` sends `X-Forwarded-For`; the scheme needs a line. The PROXY protocol (`send-proxy`) is not read.

```text
frontend web
    bind :443 ssl crt /etc/haproxy/verein.example.org.pem
    timeout client 300s
    default_backend kasmin
backend kasmin
    option forwardfor
    http-request set-header X-Forwarded-Proto https if { ssl_fc }
    timeout server 300s
    server kasmin 10.0.0.20:8080
```

Kasmin: kind **Own proxy**, addresses: the address HAProxy connects from, e.g. `10.0.0.5`.

**Another proxy:** kind *Own proxy* with its addresses; it must set `X-Forwarded-For` and `X-Forwarded-Proto` itself (not just pass on what the browser sends) and pass `Host` on unchanged.

## Cloudflare → own nginx → Kasmin

The domain is at Cloudflare (orange cloud), Cloudflare connects to your nginx, and that passes the request on to Kasmin. Kasmin may learn the visitors only from what Cloudflare said, never from
somebody who reaches nginx past Cloudflare.

**In Kasmin:** *Running behind a proxy?* on, kind **Cloudflare**, save; plus `KASMIN_TRUSTED_PROXIES=127.0.0.1` in `.env` (in the container: the address or network of nginx). Kasmin then takes
`CF-Connecting-IP` only if the address nginx got the request from – the last one in `X-Forwarded-For` – is one of Cloudflare's. It also knows the request came via Cloudflare: the web cron answers
within 90 seconds ([Cloudflare ends requests after 100](requirements.md#behind-cloudflare-100-seconds)), and the [checks](requirements.md#does-the-setting-fit-the-checks) work.

**In nginx** the ranges of Cloudflare go into a file of their own (list: [cloudflare.com/ips](https://www.cloudflare.com/ips/)):

```nginx
# /etc/nginx/snippets/cloudflare-real-ip.conf
set_real_ip_from 173.245.48.0/20;
set_real_ip_from 103.21.244.0/22;
# … every range from cloudflare.com/ips, IPv4 and IPv6
real_ip_header    CF-Connecting-IP;
real_ip_recursive off;
```

The site, in the `http` context:

```nginx
# X-Forwarded-For for Kasmin: what Cloudflare sent, then the address nginx got the request from (Cloudflare).
map $http_x_forwarded_for $kasmin_forwarded_for {
    ""      $realip_remote_addr;
    default "$http_x_forwarded_for, $realip_remote_addr";
}

server {
    listen 443 ssl;
    http2 on;
    server_name verein.example.org;
    ssl_certificate     /etc/nginx/tls/verein.example.org.pem;   # Cloudflare "Full (strict)": origin certificate or Let's Encrypt
    ssl_certificate_key /etc/nginx/tls/verein.example.org.key;

    include /etc/nginx/snippets/cloudflare-real-ip.conf;

    client_max_body_size 20m;
    proxy_read_timeout   120s;    # Kasmin gives the web cron at most 90 s via Cloudflare

    location / {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host              $host;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_set_header X-Forwarded-For   $kasmin_forwarded_for;
        # CF-Connecting-IP goes on unchanged.
    }
}
```

`real_ip_header` with `set_real_ip_from` lets nginx itself (access log, `limit_req`) see the visitors, but only for connections from the ranges of Cloudflare. `X-Forwarded-For` ends with
`$realip_remote_addr`, the address of Cloudflare: that is what Kasmin compares with its list; `$proxy_add_x_forwarded_for` would append the visitor instead, and Kasmin would ignore
`CF-Connecting-IP`.

**Let only Cloudflare reach nginx** (recommended): the firewall opens port 443 only for the ranges of Cloudflare. A cron service then calls the address via Cloudflare, or you use the command line
([Cron job](../cron.md)).

**Keep the list current:** Kasmin fetches the ranges itself, nginx does not. A weekly job that rewrites the file:

```sh
#!/bin/sh
# /etc/cron.weekly/cloudflare-real-ip
set -e
out=/etc/nginx/snippets/cloudflare-real-ip.conf
tmp=$(mktemp)
for list in ips-v4 ips-v6; do
  curl -fsS "https://www.cloudflare.com/$list" | sed -n 's|^\([0-9a-fA-F:.]*/[0-9]*\)$|set_real_ip_from \1;|p' >> "$tmp"
done
grep -q set_real_ip_from "$tmp" || exit 1        # never write an empty list
printf 'real_ip_header    CF-Connecting-IP;\nreal_ip_recursive off;\n' >> "$tmp"
mv "$tmp" "$out" && chmod 644 "$out" && nginx -t && systemctl reload nginx
```

**Another way:** kind *Own proxy* with address `127.0.0.1`, without the `map`, with `X-Forwarded-For $proxy_add_x_forwarded_for` and the real_ip lines. The address of the visitors is right then too, but Kasmin no
longer knows the request came via Cloudflare: the web cron keeps its full budget, and Cloudflare may end it after 100 seconds with error 524. Prefer the kind Cloudflare.

## Checking it in the system status

*Administration → System status*, line **Reverse proxy**, says for example *Cloudflare: 22 address ranges from 05.12.2026; trusted headers: CF-Connecting-IP, X-Forwarded-Proto.* Warnings:
*Cloudflare is chosen, but Kasmin has no list of its addresses yet* (the server cannot reach `api.cloudflare.com`) and *KASMIN_TRUSTED_PROXIES contains entries that are no addresses* (a typing error).
The [checks](requirements.md#does-the-setting-fit-the-checks) come on top.

Then check a request: log in and open *Administration → Audit log*; show the column *IP*. It must show **your** address, not `127.0.0.1` (the setting or the variable lacks the address of nginx) and none of
Cloudflare such as `172.70.…` (the kind does not fit, or `X-Forwarded-For` ends with the visitor instead of `$realip_remote_addr`).

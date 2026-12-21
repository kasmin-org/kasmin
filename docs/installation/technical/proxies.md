# Proxy configurations

A **reverse proxy** takes the requests of the browsers and passes them on to Kasmin – Cloudflare, a web server of your own
(nginx, Apache, Caddy, Traefik, HAProxy) or both one after the other. Kasmin knows two kinds: **Cloudflare** and **Own proxy**
(every web server of your own). This page shows, for each proxy, **what to set in Kasmin** and **a configuration of the proxy** to
start from; the longest section is the frequent case
**Cloudflare → own nginx → Kasmin**. Why the settings matter, how Kasmin reads the headers and which checks
run is in [Hosting → Reverse proxies and Cloudflare](requirements.md#reverse-proxy); the container is in
[Docker → Behind a reverse proxy](../docker.md#behind-a-reverse-proxy).

## What to set in Kasmin

Two places, which work together ([details](requirements.md#kasmin_trusted_proxies-and-the-setting)):

- **The setting** *Administration → Global settings → Technical* (administrators): *Running behind a proxy?*, the **kind** –
  *Cloudflare* or *Own proxy* – and, for an own proxy, the **addresses** it connects from. The kind decides which headers Kasmin
  believes. Not in the REST API or MCP.
- **`KASMIN_TRUSTED_PROXIES`** – a line in `.env` of Kasmin (on web hosting by FTP) or a variable of the container: further
  addresses whose headers count, with the headers of the chosen kind. Needed when a proxy of your own stands **behind**
  Cloudflare, because the setting *Cloudflare* has no field for addresses.

| Situation | Kind | Addresses (setting) | `KASMIN_TRUSTED_PROXIES` |
|---|---|---|---|
| no proxy, Kasmin answers the browsers itself | off | – | empty |
| ordinary web hosting, the hoster has a front server | off (ask the hoster whether it passes the visitor on) | – | empty |
| Cloudflare directly in front of Kasmin | Cloudflare | – (the list of Cloudflare) | empty |
| nginx, Apache or Caddy on the same server | Own proxy | `127.0.0.1` | empty |
| Caddy or Traefik in Docker | Own proxy | the Docker network, e.g. `172.30.0.0/24` | empty (or the same network) |
| HAProxy or another proxy on another server | Own proxy | its address, e.g. `10.0.0.5` | empty |
| **Cloudflare → nginx → Kasmin** | **Cloudflare** | – | **the address of nginx**, e.g. `127.0.0.1` |

A line in `.env` counts with the next request. In all examples Kasmin listens on `127.0.0.1:8080` (its own web server or the
container) and the proxy provides HTTPS for `club.example.org`.

## Cloudflare directly in front of Kasmin

Kasmin on web hosting or in a container, the domain at Cloudflare with the orange cloud (*Proxied*):

1. Cloudflare: *SSL/TLS → Overview* → **Full (strict)**. Kasmin needs a valid certificate (the one of the hoster, Let's Encrypt,
   or an *Origin certificate* of Cloudflare).
2. Kasmin: *Global settings → Technical* → *Running behind a proxy?* on, kind **Cloudflare**, save. Kasmin fetches the address list of
   Cloudflare at once (the page says whether it worked) and from then on once a day.
3. `KASMIN_TRUSTED_PROXIES` stays empty.

Cloudflare sets `CF-Connecting-IP` and `X-Forwarded-Proto` itself and overwrites what the browser sent; nothing else is needed.
Kasmin believes them only from the address ranges of Cloudflare.

## nginx

nginx sends **no** forwarded header by itself. In the `server` block of the site:

```nginx
server {
    listen 443 ssl;
    listen [::]:443 ssl;
    http2 on;
    server_name club.example.org;
    ssl_certificate     /etc/letsencrypt/live/club.example.org/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/club.example.org/privkey.pem;

    client_max_body_size 20m;     # uploads (receipts, imports): at least the limit of PHP
    proxy_read_timeout   300s;    # the cron job by its web address may run up to 240 seconds

    location / {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host              $host;
        proxy_set_header X-Real-IP         $remote_addr;
        proxy_set_header X-Forwarded-For   $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
}
```

Kasmin: kind **Own proxy**, addresses `127.0.0.1`. Kasmin reads `X-Forwarded-For` from the right and skips the address of nginx;
`X-Real-IP` counts only when `X-Forwarded-For` is missing, so set `X-Forwarded-For` as above. The host comes from the
`Host` header – keep `proxy_set_header Host $host`.

## Apache (mod_proxy)

mod_proxy sends `X-Forwarded-For`, `X-Forwarded-Host` and `X-Forwarded-Server` by itself, but **not** the scheme. With the
modules `mod_proxy`, `mod_proxy_http` and `mod_headers`, in the `<VirtualHost *:443>`:

```apache
ProxyPreserveHost On
ProxyPass        / http://127.0.0.1:8080/
ProxyPassReverse / http://127.0.0.1:8080/
ProxyTimeout     300
RequestHeader set X-Forwarded-Proto "https"
```

Kasmin: kind **Own proxy**, addresses `127.0.0.1`. Apache *appends* to the headers the browser sent; Kasmin takes the last value
of each – the one Apache added. `ProxyPreserveHost On` is needed: Kasmin takes the host from the `Host` header, not from
`X-Forwarded-Host`.

## Caddy

`reverse_proxy` sends `X-Forwarded-For`, `X-Forwarded-Proto` and `X-Forwarded-Host` by itself and gets the certificate itself:

```text
club.example.org {
    reverse_proxy 127.0.0.1:8080
}
```

Kasmin: kind **Own proxy**, addresses `127.0.0.1` (Caddy in Docker: its network, as for Traefik).

## Traefik

Traefik sends `X-Forwarded-For`, `X-Forwarded-Proto` and `X-Forwarded-Host` by itself. With Docker, give the network a fixed
range so that it can be named:

```yaml
services:
  kasmin:
    image: ghcr.io/kasmin-org/kasmin:latest
    environment:
      KASMIN_TLS: "off"                          # Traefik provides HTTPS
      KASMIN_TRUSTED_PROXIES: "172.30.0.0/24"    # works before the first login
    labels:
      traefik.enable: "true"
      traefik.http.routers.kasmin.rule: Host(`club.example.org`)
      traefik.http.routers.kasmin.tls.certresolver: letsencrypt
      traefik.http.services.kasmin.loadbalancer.server.port: "80"
    networks: [proxy]
  traefik:
    image: traefik:v3
    networks: [proxy]
    # … entry points, the certificate resolver
networks:
  proxy:
    ipam:
      config:
        - subnet: 172.30.0.0/24
```

Kasmin: kind **Own proxy**, addresses `172.30.0.0/24`. Never publish port 80 of the container to the internet
([why](../docker.md#behind-a-reverse-proxy)).

## HAProxy

`option forwardfor` sends `X-Forwarded-For`; the scheme needs a line of its own. The **PROXY protocol** (`send-proxy`) is not
supported.

```text
frontend web
    bind :443 ssl crt /etc/haproxy/club.example.org.pem
    timeout client 300s
    default_backend kasmin
backend kasmin
    option forwardfor
    http-request set-header X-Forwarded-Proto https if { ssl_fc }
    timeout server 300s
    server kasmin 10.0.0.20:8080
```

Kasmin: kind **Own proxy**, addresses: the address HAProxy connects from, e.g. `10.0.0.5`.

## Another reverse proxy

Kind **Own proxy**, with its addresses. The proxy must **set** `X-Forwarded-For` (recommended; Kasmin reads its entry of the proxy, and `X-Real-IP` only
when `X-Forwarded-For` is missing) and `X-Forwarded-Proto` itself
and pass the `Host` header on unchanged – a proxy that only passes on what the browser sent lets every visitor claim any
address. The standard header `Forwarded` (RFC 7239) and the PROXY protocol are not read.

## Cloudflare → own nginx → Kasmin

The domain is at Cloudflare (orange cloud); Cloudflare connects to **your nginx**, which passes the request to Kasmin on the
same server (or in a container). Kasmin sees every connection coming from nginx; it must learn the visitor **only** from what
Cloudflare said, and never from somebody who reaches nginx past Cloudflare.

```text
 browser 203.0.113.7 ──► Cloudflare 173.245.48.10 ──────► nginx (443) ──────────────────────► Kasmin 127.0.0.1:8080
                         sets CF-Connecting-IP: 203.0.113.7  real_ip: visitor 203.0.113.7      REMOTE_ADDR 127.0.0.1 = KASMIN_TRUSTED_PROXIES
                              X-Forwarded-For: 203.0.113.7   (only from Cloudflare ranges)     kind Cloudflare:
                              X-Forwarded-Proto: https       passes on CF-Connecting-IP          last X-Forwarded-For 173.245.48.10
                                                             X-Forwarded-For: 203.0.113.7,       is Cloudflare → visitor 203.0.113.7,
                                                                              173.245.48.10      https, "through Cloudflare"
                                                             X-Forwarded-Proto: https
                                                             X-Forwarded-Host / Host: club.example.org

 attacker 198.51.100.9 ─────────────────────────────────► nginx (443)  sends CF-Connecting-IP: 10.0.0.1
                                                             real_ip: not from Cloudflare → stays 198.51.100.9
                                                             X-Forwarded-For: …, 198.51.100.9 ──► Kasmin: 198.51.100.9 is no
                                                                                                  Cloudflare address → header
                                                                                                  ignored, counts as 127.0.0.1
```

### In Kasmin

1. *Global settings → Technical*: *Running behind a proxy?* on, kind **Cloudflare**, save (the list of Cloudflare is fetched at once).
2. `KASMIN_TRUSTED_PROXIES=127.0.0.1` in `.env` of Kasmin – the address nginx connects from. Kasmin in a container: the variable of
   the container with the address or network of nginx (e.g. `172.30.0.0/24`).

With this, Kasmin takes `CF-Connecting-IP` from a request of nginx **only** when the address nginx got the request from – the last
one in `X-Forwarded-For` – is one of Cloudflare's. It also knows that the request came through Cloudflare: the cron job by its web
address then answers within 90 seconds ([Cloudflare cuts at 100](requirements.md#behind-cloudflare-100-seconds)), and the checks
*Requests come through Cloudflare* / *Requests come directly instead of through Cloudflare* work.

### In nginx

The ranges of Cloudflare, in a file of their own (from [cloudflare.com/ips](https://www.cloudflare.com/ips/), as of December
2026 – they change now and then, see below):

```nginx
# /etc/nginx/snippets/cloudflare-real-ip.conf
set_real_ip_from 173.245.48.0/20;
set_real_ip_from 103.21.244.0/22;
set_real_ip_from 103.22.200.0/22;
set_real_ip_from 103.31.4.0/22;
set_real_ip_from 141.101.64.0/18;
set_real_ip_from 108.162.192.0/18;
set_real_ip_from 190.93.240.0/20;
set_real_ip_from 188.114.96.0/20;
set_real_ip_from 197.234.240.0/22;
set_real_ip_from 198.41.128.0/17;
set_real_ip_from 162.158.0.0/15;
set_real_ip_from 104.16.0.0/13;
set_real_ip_from 104.24.0.0/14;
set_real_ip_from 172.64.0.0/13;
set_real_ip_from 131.0.72.0/22;
set_real_ip_from 2400:cb00::/32;
set_real_ip_from 2606:4700::/32;
set_real_ip_from 2803:f800::/32;
set_real_ip_from 2405:b500::/32;
set_real_ip_from 2405:8100::/32;
set_real_ip_from 2a06:98c0::/29;
set_real_ip_from 2c0f:f248::/32;
real_ip_header    CF-Connecting-IP;
real_ip_recursive off;
```

The site (`http` context of nginx, e.g. `/etc/nginx/conf.d/club.example.org.conf`):

```nginx
# X-Forwarded-For for Kasmin: what Cloudflare sent, then the address nginx got the request from – the Cloudflare server.
# $realip_remote_addr is that address even after real_ip has replaced $remote_addr with the visitor.
map $http_x_forwarded_for $kasmin_forwarded_for {
    ""      $realip_remote_addr;
    default "$http_x_forwarded_for, $realip_remote_addr";
}

server {
    listen 443 ssl;
    listen [::]:443 ssl;
    http2 on;
    server_name club.example.org;
    # Cloudflare "Full (strict)": an Origin certificate of Cloudflare or Let's Encrypt.
    ssl_certificate     /etc/nginx/tls/club.example.org.pem;
    ssl_certificate_key /etc/nginx/tls/club.example.org.key;

    include /etc/nginx/snippets/cloudflare-real-ip.conf;   # $remote_addr = the visitor, only for Cloudflare's ranges

    client_max_body_size 20m;     # uploads (receipts, imports): at least the limit of PHP
    proxy_read_timeout   120s;    # through Cloudflare a request ends after 100 s; Kasmin answers in time

    location / {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host              $host;
        proxy_set_header X-Forwarded-Host  $host;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_set_header X-Forwarded-For   $kasmin_forwarded_for;
        # CF-Connecting-IP goes on unchanged: nginx passes every header of the request that is not set here.
    }
}

server {   # plain HTTP only redirects (Cloudflare "Always use HTTPS" does the same)
    listen 80;
    listen [::]:80;
    server_name club.example.org;
    return 301 https://$host$request_uri;
}
```

What the lines do:

- `real_ip_header CF-Connecting-IP` with `set_real_ip_from`: nginx itself (its access log, `limit_req`, `allow`/`deny`) sees the
  visitor – but **only** for connections from the ranges of Cloudflare; from anybody else the header changes nothing.
- `X-Forwarded-For` ends with `$realip_remote_addr`, the server of Cloudflare. That is the address Kasmin checks against the list of
  Cloudflare; `$proxy_add_x_forwarded_for` would add the visitor instead, and Kasmin would then ignore `CF-Connecting-IP`.
- `X-Forwarded-Proto $scheme` gives `https` (nginx provides it); `Host` and `X-Forwarded-Host` keep `club.example.org`. For the
  kind Cloudflare Kasmin reads the host from `Host`.
- `proxy_read_timeout 120s`: the default of nginx (60 s) would end a call of the cron job by its web address that Kasmin allows 90
  seconds through Cloudflare.

**Let only Cloudflare reach nginx** (recommended): a firewall that opens port 443 for the ranges of Cloudflare only. Kasmin ignores
a `CF-Connecting-IP` sent past Cloudflare anyway, but such a request still reaches Kasmin – it counts with the address of nginx. A
cron service then must call the address through Cloudflare (or the command line, [cron job](../overview.md#the-cron-job-required)).

**Keep the list up to date.** Kasmin fetches the ranges of Cloudflare itself every day; nginx does not. A small job on the server,
e.g. weekly:

```sh
#!/bin/sh
# /etc/cron.weekly/cloudflare-real-ip – writes the ranges of Cloudflare for nginx and reloads it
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

**Another way: the kind Own proxy.** Without the `map`, with `X-Real-IP $remote_addr` and `X-Forwarded-For
$proxy_add_x_forwarded_for` (as in [nginx](#nginx)) and the real_ip lines above, nginx passes the visitor on itself; then choose
the kind **Own proxy** with the address `127.0.0.1` and leave `KASMIN_TRUSTED_PROXIES` empty. The address of the visitor is the same,
but Kasmin no longer knows that a request came through Cloudflare: the cron job by its web address keeps its full budget (up to 240
seconds) and Cloudflare may end it after 100 seconds with error 524. Prefer the kind Cloudflare.

## Checking it in the system status

*Administration → System → System status*, line **Reverse proxy** ([System status](../../administration/system.md#read-the-system-status)):

```text
Reverse proxy   ok   Cloudflare: 22 address ranges from 05/12/2026; trusted headers: CF-Connecting-IP, X-Forwarded-Proto.
                     In addition KASMIN_TRUSTED_PROXIES: 127.0.0.1.
```

- *No proxy set: Kasmin uses the address of the connection* – the setting is off and the variable empty.
- *Cloudflare is chosen, but Kasmin has no list of its addresses yet* (warning) – the server cannot reach `api.cloudflare.com`.
- *KASMIN_TRUSTED_PROXIES has entries that are no addresses* (warning) – a typing error in the variable.
- The warnings *Requests come through Cloudflare* and *Requests come directly instead of through Cloudflare* appear below it when
  the setting does not fit the requests of the last day; *Reachable past Cloudflare* (info) only says that requests came both ways ([the checks](requirements.md#does-the-setting-fit-the-checks)).

Then check one request: log in (or log out and in again) and open *Administration → Audit log*, action `login.succeeded`, and its
details (or switch on the column *IP*). Its IP address must be **your** address as a page such as *What is my IP* shows it – not `127.0.0.1` (nginx: the setting or
`KASMIN_TRUSTED_PROXIES` misses the address of nginx) and not an address of Cloudflare such as `172.70.…` or `162.158.…` (the
kind does not fit, or nginx ends `X-Forwarded-For` with the visitor instead of `$realip_remote_addr`).

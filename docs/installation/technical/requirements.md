# Requirements and hosting

This page says what a server must offer for Kasmin, why the limits are enough, and how to work behind a reverse proxy or Cloudflare. The
steps of the installation are under [Web space step by step](../web-hosting.md). *Administration → System status* checks every point on your server.

At least: PHP 8.3 (also 8.4 and 8.5), 128 MB `memory_limit` (256 MB recommended), 30 seconds per request, MariaDB 10.11 or MySQL 8.4 with InnoDB, a cron job every 5
minutes ([Cron job](../cron.md)), JavaScript in the browser of the administration.

## Why 128 MB and 30 seconds are enough

The smallest packages of common web hosters give PHP 128 MB and 30 seconds per request. Kasmin is built for that case: the CI job *Webhoster limits* runs every
heavy operation with these limits and fails if one needs more. Measured on the test machine (peak of the whole test process; a real request needs less), for example: one block of letter PDFs (40 letters with invoices) 9 s and 62 MB, an import of 2,000 people 6 requests of about 23 s and 46 MB.

### How many participants fit into 128 MB

The PDF lists of an event are made in one request; memory grows by about 0.13 MB per person. 400 participants need 82 MB (participant list) or 52 MB (attendance list), 700 need 120 or 65 MB, with 800 the participant list fails in 128 MB. So
128 MB is enough up to about 650 participants, 256 MB up to about twice as many; above that choose fewer columns or export as XLSX or CSV.

### 256 MB as room: public/.user.ini

`public/.user.ini` contains `memory_limit = 256M`. Hosters with FastCGI or PHP-FPM read it (PHP keeps the value for up to 5 minutes). Where it has no effect (`mod_php`, a value fixed by
the hoster), nothing is missing: every function works with 128 MB. Every update replaces the file.

## Long tasks work in blocks

A long task works for 20 seconds at most and goes on with the next request or the next run of the cron job (which shares the [measured budget](../cron.md#how-kasmin-measures-the-budget) among its
tasks). Blocks: import of people 25 rows per transaction, letters PDF and labels 40 letters, event folder 30 children, numbers of an automatic field 100 people. A bank import stops after a row
when the time is up: upload the same file again.

## JavaScript

The administration needs JavaScript. The portal and public forms mostly work without; only self-registration and forms with an e-mail field calculate a small task against spam
(proof of work; `KASMIN_PROOF_OF_WORK=false` switches it off).

## What the server must offer

- PHP 8.3 or newer; with 8.3 leave the JIT of OPcache off (`opcache.jit=off`, off nearly everywhere), otherwise PHP can crash ([PHP bug](https://github.com/php/php-src/issues/26124), fixed in 8.4).
- MariaDB 10.11 / MySQL 8.4 with InnoDB ([Database versions](#database-versions), [InnoDB](database.md#innodb-the-storage-engine-of-the-tables)). A database of its own is better, a shared one works with a prefix ([Database](database.md)).
- The time zone of server and database does not matter: Kasmin calculates in UTC.
- Writable: `storage/` and `bootstrap/cache/`.
- Extensions: `pdo_mysql`, `intl`, `mbstring`, `openssl`, `zip`, `gd`, `bcmath`, `fileinfo`, `xml`, `dom`, `xmlreader`, `iconv`, `zlib`, `tokenizer`, `ctype`, `json`.

Recommended, Kasmin runs without them:

- `curl`: without it the search for versions, the backup off the server and webhooks may fail.
- `sodium`: without it Kasmin verifies no signatures and installs no updates ([Signature](signature.md)); the key of the installation cannot be downloaded as a file.
- `proc_open()`: the cron job runs the tasks one after the other. `set_time_limit()`, `dns_get_record()`: without them long operations hit the time limit and Kasmin cannot propose a mail server.

*Administration → System status → PHP configuration (phpinfo)* shows your hoster what is installed; only administrators see it.

## Hosting without a command line

Many packages have no SSH and run cron jobs only as a web call. For them there are HTTP addresses. HTTPS only.

- `GET` or `POST /system/cron` runs what is due ([Cron job](../cron.md)). It needs no token. Through this address a run starts at most once a minute (50 seconds from start to start, so that a job set to every
  minute does not lose calls) and none while one is still working; every other call ends at once with `{"ok":true}`. With `KASMIN_HOOK_TOKEN` the answer also names the tasks and the time budget. The command line knows
  no such limit; while a cron job there was seen within the last 10 minutes, the address does nothing. Time budget and measurement are kept apart for both.

The hooks for deployments are switched off without `KASMIN_HOOK_TOKEN` in `.env` (at least 32 random characters); send it as `Authorization: Bearer <token>` (or `?token=<token>`). A wrong token gives "404 Not Found".

- `POST /system/hooks/upgrade` runs `kasmin:upgrade` with a backup, after uploading a new version.
- `POST /system/hooks/update` downloads, verifies and installs a version (`version=1.2.3`, otherwise the newest; not in Docker). The JSON answer contains `finish`, the address that
  updates the database afterwards; `updated: false` means: nothing newer.

### Database versions

Supported are MariaDB from 10.11 and MySQL from 8.4: the oldest versions with security updates and the oldest the CI runs against. Older MariaDB (before 10.10) without the option
`explicit_defaults_for_timestamp` changes time columns by itself on every change of a row – waiting lists get mixed up, login links expire. Kasmin sets the option on every
connection itself, and `innodb_snapshot_isolation = OFF` (MariaDB from 11.6.2); the database user needs no privilege for that.

A new installation on an older server is refused by the set-up script, `/install` and `kasmin:install`. An existing one keeps running with a red error, a notification and updates on hold;
the update page shows a text to pass on to the hosting.

## The folder of the domain (public/)

The web server may serve only `public/`; next to it are `.env`, `storage/`, `vendor/` and the code. On Apache and LiteSpeed the domain points to the folder of Kasmin, and its `.htaccess` passes every
request internally to `public/` (no address contains `/public`):

The folder of Kasmin holds `.htaccess`, `.env`, `storage/`, `vendor/`, `app/` … and `public/index.php`; only `public/` is served.

- Pointing the domain at `public/` instead works just as well (same addresses, `APP_URL` without `/public`; install this way and change the folder afterwards); on nginx it is the only way.
- `kasmin/.htaccess` denies hidden files and everything without `mod_rewrite`, and passes `.well-known/` through unchanged. An existing `.htaccess` of the hoster (e.g. the PHP version)
  is kept by the set-up script below the rules of Kasmin; its `Rewrite…` lines become comments.
- LiteSpeed reads `.htaccess` like Apache; OpenLiteSpeed only rewrite rules and only with *Auto Load from .htaccess* (otherwise `.env` and `storage/` are served: point the domain at `public/`).
  nginx and Apache with `AllowOverride None` ignore `.htaccess`: [configuration for nginx](../troubleshooting.md#servers-that-ignore-htaccess-nginx).

**The system status checks it** (*Files outside public/*): about hourly Kasmin asks its own address for `/.env`, `/composer.json`, `/vendor/composer/installed.json` and a test file in `storage/`.
If one comes back, it shows an error and notifies the administrators: point the domain at `public/` and, because `.env` may have been read, change the database password. In the Docker image and
for `localhost` the check does not apply.

<a id="reverse-proxy"></a>

## Reverse proxies and Cloudflare

A reverse proxy (nginx, Apache, Caddy, Traefik, HAProxy, a front server of the hoster, Cloudflare) passes requests on to Kasmin; Kasmin then sees every connection coming from the proxy.
Without the setting, the limits per address (login codes, public forms, REST API without token) apply to everybody together, and the audit log shows the address of the proxy. The proxy reports the
real values in headers; Kasmin believes them only if the connection comes from an address of the proxy – an attacker contacting Kasmin directly with `CF-Connecting-IP: 10.0.0.1` counts with their
own address. Configurations: [Proxy configurations](proxies.md).

### The setting

*Administration → Global settings*, section **Technical** (administrators only):

1. **Running behind a proxy?** – off: Kasmin trusts no header (except through `KASMIN_TRUSTED_PROXIES`).
2. **Kind of proxy**: *Cloudflare* or *Own proxy (e.g. nginx, Apache, Caddy, Traefik, HAProxy)*.
3. **Addresses of the proxy** (own proxy only): IP addresses or ranges (CIDR), separated by commas, e.g. `127.0.0.1`, `10.0.0.5, 10.0.0.6` or `172.16.0.0/12`. At most 50 entries; a range wider
   than `/8` (IPv4) or `/16` (IPv6) is refused.

The switch for [webhooks](../../api/webhooks.md) in the same section has nothing to do with it. Changes are in the audit log. The setting does not exist through the REST API and MCP.

### Which headers each kind sends

- **Cloudflare:** Kasmin trusts `CF-Connecting-IP` and `X-Forwarded-Proto`. The proxy has to do nothing; SSL/TLS mode "Full (strict)".
- **Own proxy:** Kasmin trusts `X-Forwarded-For` (without it `X-Real-IP`) and `X-Forwarded-Proto`. The proxy sets both itself and passes `Host` on unchanged. nginx sends none by itself; Apache
  sends `X-Forwarded-For` but not the scheme; Caddy and Traefik send everything; HAProxy needs `option forwardfor` and a line for the scheme (configurations: [Proxy configurations](proxies.md)).

Kasmin reads `X-Forwarded-For` from the right and skips addresses of the proxy; what the browser put in front never counts. `X-Forwarded-Host`, `X-Forwarded-Port`, `Forwarded` and the PROXY protocol are not read.

### KASMIN_TRUSTED_PROXIES and the setting

The variable `KASMIN_TRUSTED_PROXIES` (commas; for a container or own server, works before the first login) is combined with the setting: the setting decides on the **headers**, the variable adds
**addresses**. With the setting off, Kasmin trusts the addresses of the variable with every `X-Forwarded-*` header. The variable also takes wider ranges (`0.0.0.0/0` trusts everybody – never on
a server on the internet) and `PRIVATE_SUBNETS`; entries that are no addresses are ignored and named in the system status.

**Cloudflare in front of an own proxy:** choose the kind *Cloudflare* and enter the address of the proxy in the variable; the proxy passes `CF-Connecting-IP` on and appends the address it got the request
from to `X-Forwarded-For` ([configuration](proxies.md#cloudflare--own-nginx--kasmin)).

### The address list of Cloudflare

The ranges of Cloudflare are not part of Kasmin. The task `kasmin:proxy:check` fetches them from `api.cloudflare.com` (HTTPS needed): daily, at once when *Cloudflare* is chosen, after a failure after one hour (otherwise six).
The answer is checked (only ranges with a prefix, none wider than `/8` or `/16` or private, at least one IPv4 range, at most 200 ranges and 64 KB, no redirect); otherwise the last list stays. After 3 days
without a new list the system status warns; without any list Kasmin trusts no header of Cloudflare.

### Does the setting fit? The checks

At night from 04:20 the cron job compares the addresses of the last day (audit log, sessions) with the list of Cloudflare; the login of an administrator checks their own address at once. A warning is a
system notification (mailed once), a yellow notice in the administration and a line in the system status with the button *Open the proxy settings*; it resolves itself.

- **Requests come via Cloudflare**, but the setting is not "Cloudflare": the limits apply to many together. Fixed by choosing Cloudflare.
- **Requests come directly instead of via Cloudflare** (is the site still behind it?): "Cloudflare" is chosen, but the last day brought only direct requests from outside. Fixed when a request
  comes via Cloudflare or the kind is changed.
- **No address list** or **outdated** (older than 3 days): fixed by a new list.
- *Reachable past Cloudflare* (notice only): requests came via Cloudflare and directly; protection and cache of Cloudflare do not apply to the direct ones. The firewall can limit port 443 to
  [the ranges of Cloudflare](https://www.cloudflare.com/ips/).

### Behind Cloudflare: 100 seconds

Cloudflare ends a request after 100 seconds (error 524). A call of the web cron that comes via Cloudflare (kind *Cloudflare*) therefore gets a budget of at most 90 seconds (`"source":"proxy"`); a direct call keeps the
full budget. The measurement is not affected.

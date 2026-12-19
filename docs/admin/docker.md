# Docker: configuration, certificates, Let's Encrypt

The image (`ghcr.io/kasmin-org/kasmin`) is based on Alpine Linux with Apache and PHP 8.5. `latest` is the newest release,
`<version>` a certain one. `bash` and `vim` are included for maintenance.

## Quick start with MariaDB and Let's Encrypt

The repository contains a ready file [`compose.yaml`](https://github.com/kasmin-org/kasmin/blob/main/compose.yaml):
Kasmin and MariaDB 11, a certificate from Let's Encrypt, the passwords of the database and of the mailbox as Docker
secrets. [Getting started → Installation with Docker](../getting-started/docker.md) explains every line. In short:

```sh
curl -fsSLO https://raw.githubusercontent.com/kasmin-org/kasmin/main/compose.yaml   # change the values marked "← change"
mkdir secrets && printf '%s' '…' > secrets/db_password && printf '%s' '…' > secrets/mail_password
docker compose up -d
docker logs kasmin    # "Not installed yet: open https://…/install?token=…"
```

Mails, reminders and automations run in the container; no cron job is needed. A new image upgrades the database at its
first start (with a backup in the storage volume; `KASMIN_AUTO_UPGRADE=false` switches this off). Commands:
`docker exec kasmin kasmin kasmin:status` (`kasmin <artisan command>`).

## How the variables work

- **At the set-up** (empty database) the variables marked *database* are written to the database – with
  `KASMIN_ORGANISATION` and `KASMIN_ADMIN_EMAIL` automatically, otherwise when you finish `/install` in the browser – with
  its one-time token: the log shows the address, `docker logs kasmin` →
  `[kasmin] Not installed yet: open https://…/install?token=… in the browser`, or set `KASMIN_INSTALL_TOKEN` yourself
  (see [Installation → The one-time token](../operations/installation.md#the-one-time-token-of-install)). There the
  variables of the set-up (organisation, language, template, standard content, administrator, accounting) fill the form; what
  you change in the form counts.
- **Afterwards only the database counts.** A new container with an existing database never overwrites anything.
- If a variable **differs from the database**, every start writes a warning to the log (`docker logs kasmin`), e.g.
  `WARNING: KASMIN_INVOICE_DUE_DAYS is "30", but the database contains "21". The variable is ignored …`.
  Passwords are only named, never printed. Change the value in the admin interface, or correct the variable.
- Every variable marked *database* and `APP_KEY`, `DB_PASSWORD` can be given as file: `NAME_FILE=/run/secrets/…`.

### Set-up and organisation (database)

| Variable | Meaning |
|---|---|
| `KASMIN_PUBLIC_URL` | address of the installation, e.g. `https://camp.example.org`: links in mails, redirect, certificate |
| `KASMIN_ORGANISATION`, `KASMIN_ADMIN_EMAIL`, `KASMIN_ADMIN_NAME` | name of the organisation, first administrator |
| `KASMIN_LOCALE` (`de`/`en`), `KASMIN_DEFAULTS` | the language of the installation; `KASMIN_DEFAULTS=none` installs no standard content, any other value installs it in this language |
| `KASMIN_TEMPLATE` (`camp`/`club`) | the [template](../operations/installation.md#templates) of the standard content: children's and youth camp (default) or club without children |
| `KASMIN_ACCOUNTING`, `KASMIN_BUDGETS`, `KASMIN_COST_CENTERS`, `KASMIN_FUNDS` (`true`/`false`) | the [accounting](../operations/installation.md#accounting): used (default `true`), with budgets, cost centres and funds (default `false`; funds need cost centres). With `KASMIN_ACCOUNTING=false`, or once the accounting is switched off, the three others are ignored – no warning |
| `KASMIN_ORGANISATION_ADDRESS`, `_EMAIL`, `_WEBSITE`, `_IBAN`, `_BIC`, `_BANK`, `_LEGAL_FOOTER` | data on invoices |
| `KASMIN_ORGANISATION_COUNTRY` | the country of the organisation, e.g. `AT`: proposed for new people |
| `KASMIN_CURRENCY` (`EUR`/`CHF`) | the [currency](invoices.md#the-currency) of every amount (default: the one of the country, else euro) |
| `KASMIN_INVOICE_NUMBER_FORMAT`, `KASMIN_INVOICE_DUE_DAYS`, `KASMIN_INVOICE_ATTACH_PAID`, `KASMIN_INVOICE_REMINDER_DAYS_BEFORE`, `KASMIN_INVOICE_OVERDUE_DAYS` | [invoices](invoices.md) |
| `KASMIN_RETENTION_SAFETY_YEARS`, `KASMIN_RETENTION_INVOICE_YEARS` | [retention](privacy.md) |
| `KASMIN_AI_PROCESSING` (`none`/`non_confidential`/`all`) | [AI assistants](api.md) |
| `KASMIN_TIMEZONE` (e.g. `Europe/Vienna`) | time zone in which times are shown and entered and daily jobs run (stored in UTC) |
| `KASMIN_DIGEST_TIME` (`07:00`), `KASMIN_APPROVAL_DAYS` (`7`) | digest, approval requests |

### Mail (database)

| Variable | Meaning |
|---|---|
| `KASMIN_MAIL_HOST`, `KASMIN_MAIL_PORT`, `KASMIN_MAIL_ENCRYPTION` (`ssl`, `tls`) | mail server; port 465 for `ssl`, 587 for `tls` by default. Unencrypted delivery is not possible |
| `KASMIN_MAIL_USERNAME`, `KASMIN_MAIL_PASSWORD` | login |
| `KASMIN_MAIL_FROM_ADDRESS`, `KASMIN_MAIL_FROM_NAME`, `KASMIN_MAIL_REPLY_TO` | sender |
| `KASMIN_MAIL_RATE_PER_MINUTE`, `_PER_HOUR`, `_PER_DAY` | limits of the provider |
| `KASMIN_IMAP_HOST`, `_PORT`, `_USERNAME`, `_PASSWORD`, `_SENT_FOLDER` | copies of sent mails and notices of undeliverable ones |

The default mail account in the database is also used for login mails. When the installation is done in the browser
(`/install`), its mail server fields show these variables (the password only as *given*), and the mail server is
[tested](../operations/installation.md#mail-server) – a login and a test mail to the first administrator – before anything is installed; what
the form does not ask for (IMAP, limits, reply-to) comes from the variables. An installation without the browser (the container
installs itself) takes the variables as they are, untested.

### Container (always read from the environment)

| Variable | Meaning |
|---|---|
| `DB_CONNECTION` (`mariadb`, `mysql`, `sqlite`), `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | database; without them SQLite in the storage volume |
| `DB_PREFIX` | prefix of the tables (MariaDB/MySQL), e.g. `kasmin_` as in the example `compose.yaml`; set it before the installation and never change it afterwards. Without it: no prefix. If it does not fit the installation in the database, the container does not install a second one next to it but names the first in its log. See [Database](database.md) |
| `APP_KEY` | key for encrypted data; created in the storage volume if missing. **Without it, safety sheets and passwords cannot be read** |
| `KASMIN_TLS` | `auto` (default), `custom`, `letsencrypt`, `selfsigned`, `off` |
| `KASMIN_TLS_CERT`, `KASMIN_TLS_KEY`, `KASMIN_TLS_WATCH_SECONDS` | own certificate, see below |
| `KASMIN_LETSENCRYPT_EMAIL`, `KASMIN_ACME_SERVER` | Let's Encrypt, see below |
| `KASMIN_TRUSTED_PROXIES` | addresses of your reverse proxy (comma-separated); combined with the proxy of the global settings, see [below](#behind-a-reverse-proxy) |
| `KASMIN_SCHEDULER`, `KASMIN_AUTO_UPGRADE` | `true` by default |

These cannot come from the database, because they are needed to reach or protect it.

## HTTPS

Port 80 only answers Let's Encrypt and **redirects everything else to HTTPS** (port 443, TLS 1.2 and 1.3).

### Your own certificate

Mount the certificate (with the intermediate certificates) and the private key:

```yaml
    volumes:
      - ./certs/fullchain.pem:/certs/tls.crt:ro
      - ./certs/privkey.pem:/certs/tls.key:ro
```

or set other paths with `KASMIN_TLS_CERT` and `KASMIN_TLS_KEY`. Mount the **directory** instead of single files if another
program renews the certificate by replacing the files; Kasmin takes a new certificate over within 5 minutes without a
restart. A key that does not belong to the certificate stops the container with an error message.

### Let's Encrypt

`KASMIN_TLS=letsencrypt` with `KASMIN_PUBLIC_URL`: the container gets the certificate and renews it automatically (check twice
a day, renewal 30 days before the end). With this setting you accept the
[terms of Let's Encrypt](https://letsencrypt.org/repository/). The name must point to this server and **port 80 must be
reachable from the internet**. Until the first certificate is there, a self-signed one is used. Keep the volume
`/var/lib/kasmin`, because Let's Encrypt limits the number of certificates per week. For tests:
`KASMIN_ACME_SERVER=https://acme-staging-v02.api.letsencrypt.org/directory`.

The name comes from the public URL **in the database**; if you move to another address, change it in *Administration → Global settings →
System* and restart the container.

### Behind a reverse proxy

The image has **no web server of its own in front of PHP**: Apache with `mod_php` answers directly on ports 80 and 443, without
`mod_remoteip`. PHP sees the address of the connection, and only Kasmin decides which forwarded headers it believes – the same
rules as on any server ([Hosting → Reverse proxies and Cloudflare](../operations/hosting.md#reverse-proxy)). The access log of Apache (the
output of the container) therefore shows the address of the connection, the audit log of Kasmin the visitor.

```
 browser 203.0.113.7 ──► proxy (Traefik, Caddy, nginx: HTTPS) ──► container :80   Apache + PHP (Kasmin)
                         172.30.0.2                                REMOTE_ADDR 172.30.0.2
                         X-Forwarded-For: 203.0.113.7              trusted address? yes → visitor 203.0.113.7
 anybody ───────────────────────────────────────────────────────► container :80   (port open by mistake)
                         X-Forwarded-For: 10.0.0.1                 trusted address? no  → header ignored
```

`KASMIN_TLS=off` (the proxy provides HTTPS and forwards to port 80), and tell Kasmin the proxy – in one of two ways, or both:

- **The setting** *Administration → Global settings → Proxy*: the kind (Traefik, Caddy, nginx …) and the address or network of
  the proxy. Kasmin trusts exactly the headers of that kind. Recommended.
- **`KASMIN_TRUSTED_PROXIES`** with the address or network of the proxy: works before the first login and is kept with the
  container. Without the setting every `X-Forwarded-*` header of these addresses is trusted; with the setting
  its addresses are added to those of the setting, with the headers of the chosen kind.

```yaml
services:
  kasmin:
    image: ghcr.io/kasmin-org/kasmin:latest
    environment:
      KASMIN_TLS: "off"
      KASMIN_TRUSTED_PROXIES: "172.30.0.0/24"   # the network of the proxy, below
    networks: [proxy]
  traefik:
    image: traefik:v3
    networks: [proxy]
    # …
networks:
  proxy:
    ipam:
      config:
        - subnet: 172.30.0.0/24
```

Never publish port 80 of such a container to the internet: requests past the proxy count with their own address (their headers
are ignored), but they bypass what the proxy does.

**Directly behind Cloudflare** (Cloudflare reaches port 443 of the container): choose **Cloudflare** in the setting; no variable.
Kasmin fetches the address ranges of Cloudflare itself. Set the SSL/TLS mode of Cloudflare to "Full (strict)", with Let's
Encrypt or a certificate of Cloudflare for the origin (`KASMIN_TLS=custom`).

**Cloudflare in front of your own proxy:** choose **Cloudflare** and set `KASMIN_TRUSTED_PROXIES` to the network of your proxy;
it passes `CF-Connecting-IP` on and adds the address of Cloudflare to `X-Forwarded-For` (Traefik does). Kasmin takes
`CF-Connecting-IP` only from requests your proxy got from Cloudflare; still, let your proxy accept connections only from
Cloudflare.

**The address of the connection in Docker:** publishing a port (`ports: "443:443"`) normally keeps the address of the visitor.
With Docker's userland proxy (rootless Docker, some IPv6 setups) every connection seems to come from the gateway of the Docker
network (e.g. `172.17.0.1`). Then Kasmin cannot know the visitor without a proxy that sends headers – do **not** enter the
gateway as a proxy: it would trust headers that anybody can send.

### Further certificate authorities

Certificates of an internal authority (e.g. for your mail server): mount `*.crt` files to
`/usr/local/share/ca-certificates`.

## Verify the image

Every image published from a release tag, `main` or `develop` is signed with [cosign](https://docs.sigstore.dev/cosign/)
(keyless): the signature is bound to the workflow of the Kasmin repository that built the image and recorded in the public
transparency log of Sigstore. There is no key to download – the check asks for the identity of the workflow instead. With
cosign installed:

```sh
cosign verify ghcr.io/kasmin-org/kasmin:latest \
  --certificate-identity-regexp '^https://github.com/kasmin-org/kasmin/\.github/workflows/ci\.yml@refs/(heads/(main|develop)|tags/v[0-9]+\.[0-9]+\.[0-9]+.*)$' \
  --certificate-oidc-issuer https://token.actions.githubusercontent.com
```

For one release, check the exact tag: `--certificate-identity
https://github.com/kasmin-org/kasmin/.github/workflows/ci.yml@refs/tags/v1.2.0`. cosign prints the verified signatures as
JSON and ends with code 0; an image that somebody else built or changed fails with `no matching signatures`. Pin the digest
that cosign verified (`ghcr.io/kasmin-org/kasmin@sha256:…`) in `compose.yaml` if you want the container to run exactly that
image. Images built for pull requests are not signed. Policy engines of Kubernetes (e.g. the Sigstore policy controller,
Kyverno) take the same identity and issuer.

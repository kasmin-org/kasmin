# Installation with Docker

With Docker, Kasmin and its database run in two containers on a server of your own. The container gets its HTTPS
certificate from Let's Encrypt and runs the scheduler itself – **no cron job is needed**. You need a server with Docker
and Docker Compose, a domain name that points to the server, and the ports **80 and 443** open to the internet. All
variables and further ways (own certificate, reverse proxy) are in [Docker](docker.md).

## 1. The files

The repository contains a ready file [`compose.yaml`](https://github.com/kasmin-org/kasmin/blob/main/compose.yaml). Make a folder on the server and put it there,
with a folder `secrets` for the two passwords:

```sh
mkdir kasmin && cd kasmin
curl -fsSLO https://raw.githubusercontent.com/kasmin-org/kasmin/main/compose.yaml
mkdir secrets
printf '%s' 'a long random database password' > secrets/db_password
printf '%s' 'the password of your mailbox' > secrets/mail_password
chmod 600 secrets/*
```

```text
kasmin/
├── compose.yaml
└── secrets/
    ├── db_password       ← a new random password; nobody types it, Kasmin and MariaDB read it
    └── mail_password     ← the password of the mailbox Kasmin sends from
```

The passwords stay in files and are handed to the containers as **Docker secrets**: they do not appear in
`compose.yaml`, in `docker inspect` or in the log.

## 2. compose.yaml, line by line

```yaml
services:
  kasmin:
    image: ghcr.io/kasmin-org/kasmin:latest
    container_name: kasmin
    restart: unless-stopped
    ports: ["80:80", "443:443"]
```

- `image` – the official image (Alpine Linux, Apache, PHP 8.5). `latest` is the newest release; write a version such as
`0.66.0` instead to decide yourself when you update.
- `container_name: kasmin` – the name for `docker logs kasmin` and `docker exec kasmin …`.
- `restart: unless-stopped` – starts again after a reboot or a crash.
- `ports` – 80 for Let's Encrypt and the redirect to HTTPS, 443 for Kasmin itself.

```yaml
    environment:
      KASMIN_PUBLIC_URL: https://club.example.org            # ← change: the address of your Kasmin
      KASMIN_TLS: letsencrypt
      KASMIN_LETSENCRYPT_EMAIL: office@example.org           # ← change: Let's Encrypt writes here about the certificate
```

- `KASMIN_PUBLIC_URL` – the address of the installation: links in mails and the name of the certificate. The name must
  point to this server.
- `KASMIN_TLS: letsencrypt` – the container gets the certificate and renews it by itself. With it you accept the
  [terms of Let's Encrypt](https://letsencrypt.org/repository/). Until the first certificate is there, a self-signed
  one is used.
- `KASMIN_LETSENCRYPT_EMAIL` – the address for notices of Let's Encrypt.

```yaml
      KASMIN_MAIL_HOST: mail.example.org                     # ← change: SMTP server of the mailbox Kasmin sends from
      KASMIN_MAIL_ENCRYPTION: ssl
      KASMIN_MAIL_USERNAME: office@example.org               # ← change: user name of the mailbox
      KASMIN_MAIL_PASSWORD_FILE: /run/secrets/mail_password
      KASMIN_MAIL_FROM_ADDRESS: office@example.org           # ← change: the sender of every mail
```

- The **mail account**. Everybody logs in with a link or code sent by mail, so it must work from the start: these
  values become the mail account of the installation when you install.
- `KASMIN_MAIL_ENCRYPTION: ssl` – SSL on port 465. For STARTTLS on port 587 write `tls`. Unencrypted delivery is not
  possible.
- `KASMIN_MAIL_PASSWORD_FILE` – the password is read from the secret `mail_password` (below).
- `KASMIN_MAIL_FROM_ADDRESS` – the sender; the name of the sender is the name of your organisation.
- Afterwards the mail account is changed in the administration (*Administration → E-mail sending*); from then on the
  variables do not count any more, and the log warns if they differ.

```yaml
      DB_CONNECTION: mariadb
      DB_HOST: db
      DB_DATABASE: kasmin
      DB_USERNAME: kasmin
      DB_PASSWORD_FILE: /run/secrets/db_password
      DB_PREFIX: kasmin_
    secrets: [mail_password, db_password]
```

- The **database**: MariaDB in the service `db` (below), database and user `kasmin`, the password from the secret
  `db_password` – the same file MariaDB uses, so both always agree.
- `DB_PREFIX: kasmin_` – the prefix of the tables: every table of Kasmin starts with `kasmin_`. With the
  database of its own in the service `db` it is not needed, but it does no harm and keeps the same names as on web hosting;
  for a database shared with other applications it is what keeps them apart ([Database](technical/database.md)). Set it
  before the first start and **never change it afterwards** – Kasmin would no longer find its tables.
- `secrets` – which secrets the container gets; they appear as files under `/run/secrets/`.

```yaml
    volumes:
      - storage:/var/www/html/storage
      - certificates:/var/lib/kasmin
    depends_on: [db]
```

- `storage` – uploads, backups, logs and the **application key**. **Back this volume up**: without the key, encrypted
  data (safety sheets, IBANs) cannot be read.
- `certificates` – the certificates of Let's Encrypt; keeping them avoids its weekly limits.
- `depends_on` – starts the database first; Kasmin waits until it answers.

```yaml
  db:
    image: mariadb:11
    restart: unless-stopped
    environment:
      MARIADB_DATABASE: kasmin
      MARIADB_USER: kasmin
      MARIADB_PASSWORD_FILE: /run/secrets/db_password
      MARIADB_RANDOM_ROOT_PASSWORD: "yes"
    secrets: [db_password]
    volumes:
      - database:/var/lib/mysql
```

- `mariadb:11` – the database server (Kasmin needs MariaDB 10.11 or newer). It has no port to the outside: only Kasmin
  reaches it.
- `MARIADB_DATABASE`, `MARIADB_USER`, `MARIADB_PASSWORD_FILE` – create the empty database and its user at the first
  start, with the password from the secret.
- `MARIADB_RANDOM_ROOT_PASSWORD` – the administrator of the database gets a random password nobody needs.
- `database` – the volume with the data of the database.

```yaml
secrets:
  mail_password:
    file: ./secrets/mail_password
  db_password:
    file: ./secrets/db_password
volumes:
  storage: {}
  certificates: {}
  database: {}
```

- `secrets` – the two files of step 1.
- `volumes` – the three named volumes; Docker keeps them when the containers are replaced.

## 3. Start

```sh
docker compose up -d
docker logs -f kasmin
```

The first start creates the database, the application key and the certificate (a minute or two). The log ends with a
line like

```
[kasmin] Not installed yet: open https://club.example.org/install?token=3f9c0a… in the browser, or set KASMIN_ORGANISATION and KASMIN_ADMIN_EMAIL.
```

Press `Ctrl+C` to leave the log (the container keeps running).

## 4. Install in the browser

Open the address **with the token** from the log. The page *Install Kasmin* asks for the name of the organisation, the
language, the template, the default content, the accounting and **you as the first administrator** (name and e-mail
address) – the same form as on web hosting, see
[Installation on web hosting → Install in the browser](web-hosting.md#7-standard-content-and-accounting). Tick the disclaimer and
press **Install**.

The token is printed at every start while Kasmin is not installed. You can also choose it yourself with the variable
`KASMIN_INSTALL_TOKEN`. To install without the browser, set `KASMIN_ORGANISATION` and `KASMIN_ADMIN_EMAIL` (and
`KASMIN_ADMIN_NAME`, `KASMIN_LOCALE`) – then the container installs at its start, and an administrator confirms the
disclaimer later on the system page.

## 5. Updates and commands

- **Update:** `docker compose pull && docker compose up -d`. A new image upgrades the database at its first start, with
  a backup in the storage volume before.
- **Commands:** `docker exec kasmin kasmin kasmin:status` (`kasmin <artisan command>`).
- **Backups** outside the server: [Upgrading → A copy outside the server](backup.md#a-copy-outside-the-server).

## Next step

[First login](../getting-started/first-setup.md): log in, check the mails and the system status, and save the key of the installation.

## Docker: configuration, certificates, Let's Encrypt

The image (`ghcr.io/kasmin-org/kasmin`) is based on Alpine Linux with Apache and PHP 8.5. `latest` is the newest release,
`<version>` a certain one. `bash` and `vim` are included for maintenance.

### Quick start with MariaDB and Let's Encrypt

The repository contains a ready file [`compose.yaml`](https://github.com/kasmin-org/kasmin/blob/main/compose.yaml):
Kasmin and MariaDB 11, a certificate from Let's Encrypt, the passwords of the database and of the mailbox as Docker
secrets. [Getting started → Installation with Docker](docker.md) explains every line. In short:

```sh
curl -fsSLO https://raw.githubusercontent.com/kasmin-org/kasmin/main/compose.yaml   # change the values marked "← change"
mkdir secrets && printf '%s' '…' > secrets/db_password && printf '%s' '…' > secrets/mail_password
docker compose up -d
docker logs kasmin    # "Not installed yet: open https://…/install?token=…"
```

Mails, reminders and automations run in the container; no cron job is needed. A new image upgrades the database at its
first start (with a backup in the storage volume; `KASMIN_AUTO_UPGRADE=false` switches this off). Commands:
`docker exec kasmin kasmin kasmin:status` (`kasmin <artisan command>`).

### How the variables work

The container takes only what must be fixed **before the first login**: the address, the answers of the set-up and the mail
server that sends the first login link. Everything else – invoices, reminders, retention, time zone, accounting, the data of
the organisation, IMAP, limits of the mail provider, the mail test mode – is set in the interface after the first login.

- **At the set-up** (empty database) the variables of the first two tables are written to the database – with
  `KASMIN_ORGANISATION` and `KASMIN_ADMIN_EMAIL` automatically, otherwise when you finish `/install` in the browser – with
  its one-time token: the log shows the address, `docker logs kasmin` →
  `[kasmin] Not installed yet: open https://…/install?token=… in the browser`, or set `KASMIN_INSTALL_TOKEN` yourself
  (see [Installation → The one-time token](technical/installer.md#the-one-time-token-of-install)). There the
  variables fill the form; what you change in the form counts. The container installs with the answers the form begins
  with: no accounting (invoices only), the currency of the country.
- **Afterwards only the database counts.** A new container with an existing database never overwrites anything.
- If a variable **differs from the database**, every start writes a warning to the log (`docker logs kasmin`), e.g.
  `WARNING: KASMIN_PUBLIC_URL is "https://new.example.org", but the database contains "https://club.example.org". The variable is ignored …`.
  Passwords are only named, never printed. Change the value in the admin interface, or correct the variable.
- A variable of an earlier image that is **no longer read** is named at every start:
  `KASMIN_INVOICE_DUE_DAYS is no longer read: set it in the interface after the first login …`. Only `KASMIN_MAIL_TEST_ADDRESS`
  stops the set-up, because mails would otherwise reach the real recipients: remove it and switch on the
  [mail test mode](../communication/mail.md) after the first login.
- Every variable of the first two tables and `APP_KEY`, `DB_PASSWORD` can be given as file: `NAME_FILE=/run/secrets/…`.

#### Set-up (database, once)

| Variable | What for | Example |
|---|---|---|
| `KASMIN_PUBLIC_URL` | address of the installation: links in mails, redirect, certificate | `https://club.example.org` |
| `KASMIN_ORGANISATION`, `KASMIN_ADMIN_EMAIL`, `KASMIN_ADMIN_NAME` | name of the organisation and the first administrator; with the first two the container installs itself | `Example Club`, `office@example.org`, `Alex Example` |
| `KASMIN_LOCALE` (`de`/`en`) | language of the installation and of the standard content | `de` |
| `KASMIN_TEMPLATE` (`club`/`children`/`camp`/`none`) | the [template](technical/installer.md#templates) the installation begins with (default `camp`) | `club` |
| `KASMIN_ORGANISATION_COUNTRY` | country of the organisation: the standard content depends on it (e.g. the format of insurance numbers), and so does the currency | `AT` |

#### Mail of the first start (database, once)

| Variable | What for | Example |
|---|---|---|
| `KASMIN_MAIL_HOST`, `KASMIN_MAIL_PORT`, `KASMIN_MAIL_ENCRYPTION` (`ssl`, `tls`) | mail server; port 465 for `ssl`, 587 for `tls` by default. Unencrypted delivery is not possible | `mail.example.org`, `ssl` |
| `KASMIN_MAIL_USERNAME`, `KASMIN_MAIL_PASSWORD` | login | `office@example.org` |
| `KASMIN_MAIL_FROM_ADDRESS`, `KASMIN_MAIL_FROM_NAME` | sender | `office@example.org` |

They become the default mail account, which also sends the login mails. When the installation is done in the browser
(`/install`), its mail server fields show these variables (the password only as *given*), and the mail server is
[tested](technical/installer.md#mail-server) – a login and a test mail to the first administrator – before anything is
installed. An installation without the browser (the container installs itself) takes the variables as they are, untested.

#### Container (always read from the environment)

| Variable | Meaning |
|---|---|
| `DB_CONNECTION` (`mariadb`, `mysql`, `sqlite`), `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | database; without them SQLite in the storage volume |
| `DB_PREFIX` | prefix of the tables (MariaDB/MySQL), e.g. `kasmin_` as in the example `compose.yaml`; set it before the installation and never change it afterwards. Without it: no prefix. If it does not fit the installation in the database, the container does not install a second one next to it but names the first in its log. See [Database](technical/database.md) |
| `APP_KEY` | key for encrypted data; created in the storage volume if missing. **Without it, safety sheets and passwords cannot be read** |
| `KASMIN_TLS` | `auto` (default), `custom`, `letsencrypt`, `selfsigned`, `off` |
| `KASMIN_TLS_CERT`, `KASMIN_TLS_KEY`, `KASMIN_TLS_WATCH_SECONDS` | own certificate, see below |
| `KASMIN_LETSENCRYPT_EMAIL`, `KASMIN_ACME_SERVER` | Let's Encrypt, see below |
| `KASMIN_TRUSTED_PROXIES` | addresses of your reverse proxy (comma-separated); combined with the proxy of the global settings, see [below](#behind-a-reverse-proxy) |
| `KASMIN_SCHEDULER`, `KASMIN_AUTO_UPGRADE` | `true` by default |

These cannot come from the database, because they are needed to reach or protect it.

### HTTPS

Port 80 only answers Let's Encrypt and **redirects everything else to HTTPS** (port 443, TLS 1.2 and 1.3).

#### Your own certificate

Mount the certificate (with the intermediate certificates) and the private key:

```yaml
    volumes:
      - ./certs/fullchain.pem:/certs/tls.crt:ro
      - ./certs/privkey.pem:/certs/tls.key:ro
```

or set other paths with `KASMIN_TLS_CERT` and `KASMIN_TLS_KEY`. Mount the **directory** instead of single files if another
program renews the certificate by replacing the files; Kasmin takes a new certificate over within 5 minutes without a
restart. A key that does not belong to the certificate stops the container with an error message.

#### Let's Encrypt

`KASMIN_TLS=letsencrypt` with `KASMIN_PUBLIC_URL`: the container gets the certificate and renews it automatically (check twice
a day, renewal 30 days before the end). With this setting you accept the
[terms of Let's Encrypt](https://letsencrypt.org/repository/). The name must point to this server and **port 80 must be
reachable from the internet**. Until the first certificate is there, a self-signed one is used. Keep the volume
`/var/lib/kasmin`, because Let's Encrypt limits the number of certificates per week. For tests:
`KASMIN_ACME_SERVER=https://acme-staging-v02.api.letsencrypt.org/directory`.

The name comes from the public URL **in the database**; if you move to another address, change it in *Administration → Global settings →
System* and restart the container.

#### Behind a reverse proxy

The image has **no web server of its own in front of PHP**: Apache with `mod_php` answers directly on ports 80 and 443, without
`mod_remoteip`. PHP sees the address of the connection, and only Kasmin decides which forwarded headers it believes – the same
rules as on any server ([Hosting → Reverse proxies and Cloudflare](technical/requirements.md#reverse-proxy)). The access log of Apache (the
output of the container) therefore shows the address of the connection, the audit log of Kasmin the visitor.

```
 browser 203.0.113.7 ──► proxy (Traefik, Caddy, nginx: HTTPS) ──► container :80   Apache + PHP (Kasmin)
                         172.30.0.2                                REMOTE_ADDR 172.30.0.2
                         X-Forwarded-For: 203.0.113.7              trusted address? yes → visitor 203.0.113.7
 anybody ───────────────────────────────────────────────────────► container :80   (port open by mistake)
                         X-Forwarded-For: 10.0.0.1                 trusted address? no  → header ignored
```

`KASMIN_TLS=off` (the proxy provides HTTPS and forwards to port 80), and tell Kasmin the proxy – in one of two ways, or both:

- **The setting** *Administration → Global settings → Technical*: the kind *Own proxy* and the address or network of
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

#### Further certificate authorities

Certificates of an internal authority (e.g. for your mail server): mount `*.crt` files to
`/usr/local/share/ca-certificates`.

### Verify the image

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

# Installation with Docker

With Docker, Kasmin and its database run in two containers on a server of your own. The container gets its HTTPS
certificate from Let's Encrypt and runs the scheduler itself – **no cron job is needed**. You need a server with Docker
and Docker Compose, a domain name that points to the server, and the ports **80 and 443** open to the internet. All
variables and further ways (own certificate, reverse proxy) are in [Docker](../admin/docker.md).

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
  `0.50.0` instead to decide yourself when you update.
- `container_name: kasmin` – the name for `docker logs kasmin` and `docker exec kasmin …`.
- `restart: unless-stopped` – starts again after a reboot or a crash.
- `ports` – 80 for Let's Encrypt and the redirect to HTTPS, 443 for Kasmin itself.

```yaml
    environment:
      KASMIN_PUBLIC_URL: https://camp.example.org            # ← change: the address of your Kasmin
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
- `DB_PREFIX: kasmin_` – the prefix of the tables (since 0.66): every table of Kasmin starts with `kasmin_`. With the
  database of its own in the service `db` it is not needed, but it does no harm and keeps the same names as on web hosting;
  for a database shared with other applications it is what keeps them apart ([Database](../admin/database.md)). Set it
  before the first start and **never change it afterwards** – Kasmin would no longer find its tables. An installation
  from before 0.66 has no prefix: leave the line out there.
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
[kasmin] Not installed yet: open https://camp.example.org/install?token=3f9c0a… in the browser, or set KASMIN_ORGANISATION and KASMIN_ADMIN_EMAIL.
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
- **Backups** outside the server: [Upgrading → A copy outside the server](../admin/upgrading.md#a-copy-outside-the-server).

## Next step

[First login](first-login.md): log in, check the mails and the system status, and save the key of the installation.

# Installation with Docker

## What is it for?

With Docker, Kasmin and its database run in two containers on a server of your own. The container gets its HTTPS certificate from Let’s Encrypt and starts the timer itself: **a cron job is not needed.**

## When do I use it, when something else?

Take Docker if you have a server with Docker and Docker Compose, a domain name that points to it, and the ports **80 and 443** are open. If you only have web space at a hosting company, take [Web space step by step](web-hosting.md).

## Example

Musikverein Musterdorf runs a small server. Kasmin shall run at `https://club.example.org`, and mails go out through the mailbox `office@example.org`.

## How to do it

### 1. Create the files

The repository contains a ready file [`compose.yaml`](https://github.com/kasmin-org/kasmin/blob/main/compose.yaml). Create a folder on the server, save it there and create two password files:

```sh
mkdir kasmin && cd kasmin
curl -fsSLO https://raw.githubusercontent.com/kasmin-org/kasmin/main/compose.yaml
mkdir secrets
printf '%s' 'a long random database password' > secrets/db_password
printf '%s' 'the password of your mailbox' > secrets/mail_password
chmod 600 secrets/*
```

The passwords stay in files (**Docker secrets**). They are not in `compose.yaml` and not in the log.

### 2. Change the marked values

Open `compose.yaml` and change the lines marked “← change”:

| Variable | Meaning | Example |
| --- | --- | --- |
| `KASMIN_PUBLIC_URL` | the address of Kasmin; it must point to this server | `https://club.example.org` |
| `KASMIN_LETSENCRYPT_EMAIL` | Let’s Encrypt writes here about the certificate | `office@example.org` |
| `KASMIN_MAIL_HOST` | outgoing mail server of the mailbox | `mail.example.org` |
| `KASMIN_MAIL_USERNAME` | user name of the mailbox | `office@example.org` |
| `KASMIN_MAIL_FROM_ADDRESS` | sender of every mail | `office@example.org` |

The mail values fill in the installation, and without them no login link arrives. Later, administrators change the mail account in Kasmin ([Sending e-mail](mail-server.md)). With `KASMIN_MAIL_ENCRYPTION` you choose `ssl` (port 465) or `tls` (STARTTLS, port 587).

### 3. Start

```sh
docker compose up -d
docker logs -f kasmin
```

The first start takes a minute or two. The log ends with a line like `[kasmin] Not installed yet: open https://club.example.org/install?token=3f9c0a… in the browser`. Press `Ctrl+C` to leave the log. The container keeps running.

### 4. Install in the browser

1. Open the address **with the token** from the log.
2. The page *Install Kasmin* asks, as on web space, for the organisation, the first person with administration rights, sending e-mails and the content ([steps 4 to 7](web-hosting.md#4-enter-the-organisation)). The fields are already filled with your values. For sending e-mails only the code is missing: click **Send code** and enter the six digits from the mail.
3. Tick the disclaimer and click **Install**.

Without a browser the container installs itself if you set `KASMIN_ORGANISATION` and `KASMIN_ADMIN_EMAIL` (plus `KASMIN_ADMIN_FIRST_NAME`, `KASMIN_ADMIN_LAST_NAME`, `KASMIN_LOCALE`, `KASMIN_TEMPLATE`, `KASMIN_ORGANISATION_COUNTRY`). A person with administration rights confirms the disclaimer and the mail address later.

### 5. Upgrade and run commands

- **Upgrade:** `docker compose pull && docker compose up -d`. The new image upgrades the database at its first start, after a backup in the volume `storage`. There is no update inside Kasmin in Docker. More: [Upgrading](upgrading.md).
- **Commands:** `docker exec kasmin kasmin kasmin:status`
- **Backup:** back up the volume `storage`: it holds uploads, backups and the key of the installation ([Backups](backup.md)).

## Good to know

- **Settings:** the container reads only what must be fixed before the first login (address, answers of the installation, mail server). You set everything else in Kasmin afterwards. If a variable later differs from Kasmin, every start writes a warning to the log and changes nothing. A variable that no longer exists is reported too (*… is no longer read*).
- **Your own certificate:** set `KASMIN_TLS: custom` and mount `fullchain.pem` to `/certs/tls.crt` and the key to `/certs/tls.key`. A renewed certificate takes effect within 5 minutes.
- **Behind a reverse proxy** (Traefik, Caddy, nginx) that handles HTTPS: set `KASMIN_TLS: "off"` and `KASMIN_TRUSTED_PROXIES` to the network of the proxy. Never make port 80 reachable from the internet then. Ready examples: [Proxies](technical/proxies.md).
- **Database:** set `DB_PREFIX` (`kasmin_` in the example file) before the installation and never change it.
- **Check the image:** [Signature](technical/signature.md#verify-the-image).

## Typical mistakes

- **No certificate from Let’s Encrypt.** Port 80 must be reachable from the internet under the name in `KASMIN_PUBLIC_URL`. The container tries again every hour and uses a self-signed certificate meanwhile.
- **The browser warns about the certificate.** The self-signed certificate is still in use: see above.
- **Encrypted data unreadable after a move.** The volume `storage` with the key was missing.

## Related topics

- [Upgrading](upgrading.md)
- [Backing up and restoring](backup.md)
- [Proxies](technical/proxies.md)
- [Verify a signature](technical/signature.md)

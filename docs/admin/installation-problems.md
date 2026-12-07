# Common installation problems

The usual installation on web hosting is short: upload `kasmin-setup.php` into the empty folder of the domain, open it
within 60 minutes, done ([Installing Kasmin](../operations/installation.md#on-ordinary-web-hosting-recommended-way)). This page explains
what happens when it does not go that way – with the messages you then see and what to do about them.

## Overview

| What you see | Cause | Section |
|---|---|---|
| *This script was uploaded more than 60 minutes ago, so it needs the access code* | the 60 minutes after the upload are over | [The 60 minutes after the upload](#the-60-minutes-after-the-upload) |
| *The access code is needed for this database* | the database is not on the web server or in the internal network of the hoster | [The rule of the local database](#the-rule-of-the-local-database) |
| *This web server (nginx …) ignores .htaccess files*, or in the system status *The web server delivers files that must never be public* | nginx, or Apache with `AllowOverride None` | [Servers that ignore .htaccess (nginx)](#servers-that-ignore-htaccess-nginx) |
| *The folder is not empty* or *This script is called in the folder /… of the domain* | another website in the folder, or no domain of its own | [The folder of the domain](#the-folder-of-the-domain) |
| a red ✗ at *PHP >= 8.3.0* | an old PHP version | [PHP version](#php-version) |
| a red ✗ at *PHP extension …* | an extension is switched off | [PHP extensions](#php-extensions) |
| *Allowed memory size … exhausted*, a white page | too little memory | [Memory](#memory) |
| *The database server is MariaDB 10.6 …* | an old database server | [Database version and `explicit_defaults_for_timestamp`](#database-version-and-explicit_defaults_for_timestamp) |
| *The mail server did not accept the connection or the login* | server, port, encryption or login of the mail server | [The test of the mail server fails](#the-test-of-the-mail-server-fails) |
| `/install` asks for the *one-time token* | the hand-over from the script did not work | [/install asks for the token](#install-asks-for-the-token) |
| *Database currently not reachable* (every page, status 503) | the database server does not answer or refuses the login | [Database currently not reachable](#database-currently-not-reachable) |

## The access code: when the script asks for it

In the usual case the set-up script needs **no access code**. It asks for one only when one of two conditions is not met:

```text
open kasmin-setup.php
        │
        ▼
 uploaded less than 60 minutes ago? ── no ──▶ access code needed ("uploaded more than 60 minutes ago")
        │ yes
        ▼
 form: version, database, mail server ── "Download, verify and unpack"
        │
        ▼
 database local? ── no ──▶ access code needed ("The access code is needed for this database" + why)
        │ yes                     │
        ▼                         ▼
 download, verify, unpack   code from kasmin-setup-code.php (FTP) ──▶ download, verify, unpack
```

Why at all: the script is a page on the internet. Whoever calls it first could install Kasmin – with **their own** database
somewhere on the internet: an installation under the address of your organisation that they control and that stores the data
of everybody who registers there. Both conditions together keep strangers out without the code:

- in the **first hour** after the upload hardly anybody else knows the address of the script, and
- a **local database** can only be used with the user name and password from the control panel of your web hosting – which
  only you have. A stranger cannot create one on your web space.

### The 60 minutes after the upload

The script counts from the **modification time of the file** `kasmin-setup.php`, which the upload sets. Examples:

| Uploaded | Opened | Result |
|---|---|---|
| 14:00 | 14:20 | no code needed; the page says *No access code is needed for another 40 minutes* |
| 14:00 | 14:59 | no code needed (1 minute left) |
| 14:00 | 15:00 | the code is needed |
| 14:00, the FTP program kept the time of the file on your computer (yesterday) | 14:05 | the code is needed – the time is not the time of the upload |

The window counts when you **click "Download, verify and unpack"**, not when the page was loaded: if you leave the page open for
longer, the page asks for the code at that moment.

What to do when the time is over:

- **upload `kasmin-setup.php` again** – the 60 minutes start again (in FileZilla make sure that *Preserve timestamps of
  transferred files* is switched off; it is off by default), or
- enter the **access code** – see [Reading the access code via FTP(S)](#reading-the-access-code-via-ftps).

### The rule of the local database

The database is **local** when its host is one of these:

| Host | Example | Local because |
|---|---|---|
| `localhost` | `localhost` | the database server of this computer (a Unix socket) |
| a Unix socket (a path) | `/var/run/mysqld/mysqld.sock` | a file on this computer; written to `.env` as `DB_SOCKET` |
| a loopback address | `127.0.0.1`, `::1` | this computer |
| a private address | `10.0.3.17`, `172.16.5.2` … `172.31.x.x`, `192.168.1.20`, `fd00::17` (fc00::/7) | the internal network of the hoster, not reachable from the internet |
| a link-local address | `fe80::1` (fe80::/10) | the local network segment |
| an address of this web server | the public address of the web server itself | some hosters (e.g. all-inkl.com) give the database a host name that leads to the web server |
| a host name | `mysql.internal.example` | when **every** address it leads to (IPv4 and IPv6) is one of the above |

Everything else is **not local**: a public address of another server, a host name that leads to one – also if only **one** of
its addresses does –, and a host name that **cannot be resolved** at all (then the script cannot see where the database is).

Which addresses count as "this web server": the address the web server answers on (`SERVER_ADDR`) and the addresses of the
name of the computer. The host name of the site (the `Host` header) never counts: whoever calls the page chooses it – on a
server that answers for any name, a name of a stranger that leads both to this server and to their database would otherwise
make that database "own". Without the code, the script tests the database at exactly the address it found local – a name
whose answer changes between the check and the connection cannot lead it to a database on the internet.

What the page says (example with a database on another server):

```text
The access code is needed for this database. The database server "db.example.net" leads to 203.0.113.10
(a public address on the internet, not this web server).

Why: in the first 60 minutes after the upload this script installs without the access code only with a local
database – one on this web server or in the internal network of your hoster. […] If the script accepted it without
the code, a stranger who found this page before you could install Kasmin into your folder with a database of their
own […]

What counts as local: localhost, 127.0.0.1, ::1, a Unix socket […], or an address of this web server
(here: 198.51.100.20).

What to do now: enter the access code below. It is in the file kasmin-setup-code.php in this folder […]
```

More examples:

| Host entered | Addresses | Result |
|---|---|---|
| `localhost` | – | local |
| `127.0.0.1` | 127.0.0.1 | local |
| `mysql5.webhost.example` | 198.51.100.20 (this web server) | local |
| `db.internal.example` | 10.0.0.5 | local |
| `db.internal.example` | 10.0.0.5 and 203.0.113.10 | **code needed** – the connection could go to 203.0.113.10 |
| `db.example.net` | 203.0.113.10 | **code needed** |
| `db.exmaple.net` (mistyped) | none | **code needed** – *cannot be resolved* |

If your database really is on the web server: check the host name in the database administration of your hosting control
panel – usually it is simply `localhost` – and try again. The page keeps what you entered, except the passwords.

### Reading the access code via FTP(S)

The code is in the file **`kasmin-setup-code.php`**, which the script writes next to itself when it is first called. Read it
with an FTP program (FileZilla, WinSCP, Cyberduck – preferably with **FTPS** or **SFTP**, so that the code does not travel
unencrypted) or with the file manager in the control panel of your hoster. Opened in the browser, the file shows nothing.
It looks like this:

```text
<?php exit; /* Kasmin set-up – this file shows nothing in the browser. Read it via FTP.
Access code: K7QD-M3XA-9PWR
…
*/
```

Enter the code in the field the page shows (upper and lower case and dashes do not matter). A wrong code is answered only
after a few seconds; details in [Installing Kasmin → The access code](../operations/installation.md#the-access-code-of-the-set-up-script).
With the right code the page stays open for 30 minutes, also after the 60 minutes are over.

## Servers that ignore .htaccess (nginx)

The folder of Kasmin is safe because its `.htaccess` passes every request to `public/` and refuses everything else
([Hosting → The folder of the domain](hosting.md#the-folder-of-the-domain-public)). **nginx** reads no `.htaccess` files, and
neither does Apache with `AllowOverride None`, Caddy, lighttpd or IIS. If such a server delivers the folder of Kasmin,
anybody can download `.env` – the key of the installation and the password of the database.

**Before the installation** the set-up script recognises nginx, Caddy, lighttpd and IIS by the name the web server gives
(`SERVER_SOFTWARE`) and shows a red box: *This web server ignores .htaccess files …*. It installs only once you have ticked
*The web server is set up as described above*.

**After the installation** the system status checks it about once an hour: it asks its own address for `/.env`,
`/composer.json`, `/vendor/composer/installed.json` and a test file in `storage/`. If one comes back, it shows a red
**error** (*Files outside public/*) and the administrators get a notification:

```text
The web server delivers files that must never be public: /.env, /storage/…. It ignores the .htaccess files of Kasmin
(for example nginx, or Apache with "AllowOverride None") […] Do one of these now: point the domain to the folder
public/ of Kasmin in the control panel of your hoster, or – on a server of your own with nginx – add the rules from
the documentation […]. Then create a new password for the database at your hoster and put it into the file .env.
```

What to do:

1. **On web hosting:** in the control panel point the domain to the subfolder `public/` of Kasmin (e.g. `kasmin/public`).
   The addresses stay the same.
2. **On a server of your own with nginx:** let the root be the folder `public/` – the configuration Laravel recommends,
   with the paths of your server:

   ```nginx
   server {
       listen 443 ssl;
       server_name kasmin.example.org;
       root /var/www/kasmin/public;          # the subfolder public/, never the folder of Kasmin itself

       index index.php;
       charset utf-8;
       add_header X-Content-Type-Options "nosniff";

       location / {
           try_files $uri $uri/ /index.php?$query_string;
       }

       location = /favicon.ico { access_log off; log_not_found off; }
       location = /robots.txt  { access_log off; log_not_found off; }

       error_page 404 /index.php;

       location ~ ^/index\.php(/|$) {
           fastcgi_pass unix:/run/php/php8.3-fpm.sock;   # the socket of your PHP-FPM
           fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
           include fastcgi_params;
           fastcgi_hide_header X-Powered-By;
       }

       location ~ /\.(?!well-known).* {
           deny all;
       }
   }
   ```

3. Because `.env` may have been read: create a **new password for the database** at your hoster and put it into `.env`.
4. Open *Administration → System → System status*: the item *Files outside public/* turns green at the next check (at the
   latest after an hour).

The official [Docker image](docker.md) serves `public/` only; there the check is skipped.

## The folder of the domain

The set-up script unpacks Kasmin only into an **empty folder** – it never lands over another website. Besides the script
itself, the folder may only hold what hosters put into a new folder: `.well-known/`, `cgi-bin/`, `.user.ini`, `php.ini`,
`.ftpquota`, `error_log`, a placeholder `index.html` or `index.htm` and a `.htaccess` (its lines are kept above the rules of
Kasmin). Anything else:

```text
The folder is not empty: /home/www/kasmin contains wp-config.php, wp-content. Kasmin is unpacked only into an empty
folder (besides the set-up script) – create a new, empty folder for the domain and upload the script there, or
delete these files via FTP.
```

**A domain of its own.** Kasmin needs a domain or subdomain whose folder is the one of the script, e.g. `kasmin.example.org`
→ `kasmin/`. In a folder below another website (`https://example.org/kasmin/kasmin-setup.php`) its pages would not be found;
the script says so (*This script is called in the folder /kasmin of the domain*) and does not install. Create a subdomain in
the control panel of your hoster that points to the folder.

**After an error while unpacking** (e.g. the time limit of PHP stopped the request): the working folder of the script
(`.kasmin-setup-…`) is removed at the next call. If some files of Kasmin are already in the folder, delete everything except
`kasmin-setup.php` via FTP and start again.

## PHP version

Kasmin needs **PHP 8.3** or newer (8.3 to 8.6). The script shows it in its list of requirements, e.g. *✗ PHP >= 8.3.0
(8.2.27)*. Choose a newer PHP version in the control panel of your hoster (often *PHP settings* or *PHP version*, per domain
or per folder) and reload the page. At some hosters the version is set by a line in `.htaccess` (e.g. `AddHandler
php83-cgi .php`); the script keeps that line.

## PHP extensions

The script and `/install` list every extension Kasmin needs (`pdo_mysql`, `intl`, `mbstring`, `openssl`, `zip`, `gd`,
`bcmath`, `fileinfo`, `tokenizer`, `xml`, `dom`, `xmlreader`, `ctype`, `json`, `iconv`, `zlib`). Most hosters switch them on
in the PHP settings of the control panel; otherwise ask the hoster. What each one is needed for:
[Hosting → What the server must offer](hosting.md#what-the-server-must-offer). Downloading needs `curl` or
`allow_url_fopen`.

## Memory

Kasmin needs a `memory_limit` of **128 MB**; 256 MB are recommended as room. The shipped `public/.user.ini` asks for 256 MB –
hosters that ignore it keep their own value. Too little memory shows as *Allowed memory size of … bytes exhausted* in the log
or as a white page. Raise the limit in the PHP settings of your hoster; details:
[Hosting → 256 MB as room](../operations/hosting.md#256-mb-as-room-publicuserini).

## Database version and `explicit_defaults_for_timestamp`

Kasmin needs **MariaDB 10.11** or **MySQL 8.4** or newer with **InnoDB**. The script checks it before it downloads anything:

```text
The database server is MariaDB 10.6.28. Kasmin needs MariaDB 10.11 or MySQL 8.4 or newer (older versions no longer
receive security updates). Ask your hoster for a newer database server.
```

Older servers do not only miss security updates: before MariaDB 10.10 the option `explicit_defaults_for_timestamp` is off by
default, and then time columns change by themselves on every change of a row (waiting lists get mixed up, login links expire
again and again). Kasmin sets the option for every connection itself, so a hoster that switched it off is no problem – but
it does not install on a server that is too old. Ask your hoster for a database on a newer server (most offer MariaDB 10.11
or 11.x); details: [Hosting → Database versions](../operations/hosting.md#database-versions-since-0462).

## The test of the mail server fails

The script and `/install` log in to the mail server and send a test mail to the first administrator before anything is
installed. Typical answers:

| Message | Cause | What to do |
|---|---|---|
| *535 5.7.8 Authentication failed* | user or password wrong | the user is often the full mail address |
| *Connection could not be established*, *no answer within 10 seconds* | server, port or encryption wrong, or the hoster blocks the port | TLS on 465 or STARTTLS on 587; ask the hoster whether the web server may connect |
| *the server offers no STARTTLS – try TLS on port 465* | STARTTLS chosen, the server speaks TLS from the start | choose *TLS (SSL)* and port 465 |
| *refused the test mail … Sender address rejected* | the sender is not the address of the mailbox | use the address of the mailbox as sender |
| *is the certificate valid for …?* | the certificate is made for another name | use the host name of the certificate (often the one of the hoster, e.g. `smtp.webhost.example`) |

If you are sure the data are right, tick *Continue without the test*; `/install` tests again. Everything about the mail
server: [Installing Kasmin → Mail server](../operations/installation.md#mail-server).

## /install asks for the token

The script hands the one-time token over to `/install` by itself. If `/install` still asks for it – the browser blocks
cookies, or JavaScript is switched off and the button *Continue to the installation* was not pressed –, the token is in the
file `.env` of the folder of Kasmin as `KASMIN_INSTALL_TOKEN=…` (read it via FTP); type it into the field of the page. More:
[Installing Kasmin → The one-time token](../operations/installation.md#the-one-time-token-of-install).

## Database currently not reachable

Since decision 26B Kasmin tells a database that **does not answer** from an **empty** one:

```text
database                                           what every page shows
───────────────────────────────────────────────    ──────────────────────────────────────────────────────
answers, has the tables of Kasmin                  Kasmin (or the upgrade, or "database is newer")
answers, but is empty                              the installer /install
does not answer: connection refused, server       "Database currently not reachable" (503, German and
down, wrong password, unknown host                 English, reloads every minute); the API answers 503
```

Before, every error of the connection led to `/install` – which then asked for the one-time token of a new installation, as if
the data were gone. Now the page says *Database currently not reachable – Kasmin cannot reach its database right now …*, with
the status 503 and `Retry-After: 60`, so that search engines and monitoring take it for a short outage. Kasmin sends no mail
about it (it could not read the administrators from the database anyway) and installs nothing into such a database:
`kasmin:install`, `kasmin:upgrade` and the start of the Docker container stop with a message.

What to do: mostly it is a short outage of the hoster – wait a few minutes. If it stays: check in the control panel of the hoster
that the database server runs and the database still exists, and compare the data with the file `.env` of the folder of Kasmin
(`DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`; read and change it via FTP). A password changed in the control
panel must be changed in `.env` as well.

**The reason in the error log (85B, since 0.65).** The page names no reason on purpose – a visitor does not need to know
whether the password or the server is wrong. Kasmin writes the reason into the **error log** (`storage/logs/laravel-<date>.log`,
readable via FTP in the folder of Kasmin), **at most one line every 10 minutes**, however many visitors come meanwhile:

```text
[2027-03-01 08:14:02] production.ERROR: Database not reachable {"class":"Illuminate\\Database\\QueryException",
  "sqlstate":"HY000","driver_code":2002,"previous":"PDOException"}
```

The line holds only the **class** of the error, the **SQLSTATE** and the **error number** of the database driver – never the
host, the port, the user, the name of the database or the password (the message of the driver names some of them, so it is left
out; a log shared with somebody for help shows nothing about the access). What the numbers mean (MariaDB/MySQL):

| `driver_code` | Meaning | What to check |
|---|---|---|
| 2002 | connection refused / no such socket | the database server runs; `DB_HOST` and `DB_PORT` in `.env` |
| 2005 | unknown host | `DB_HOST` (spelling, the name the hoster gives) |
| 2006, 2013 | the server went away / lost the connection | mostly a short outage of the hoster – wait |
| 1045 | access denied | `DB_USERNAME` and `DB_PASSWORD` (changed in the control panel?) |
| 1049 | unknown database | `DB_DATABASE`, and that the database still exists |
| 1040 | too many connections | the limit of the hoster; wait, or ask the hoster |

Why only one line every 10 minutes: while the database is down, every request would write a line – thousands an hour on a busy
site, and the log would fill the web space. The time of the last line is kept in the file
`storage/framework/kasmin-db-unreachable` (not in the database, which does not answer); deleting it lets the next request write a
line at once. Requests at the same moment do not each write a line either: only the one that holds the lock of this file checks
and writes (since 0.65), the others skip.

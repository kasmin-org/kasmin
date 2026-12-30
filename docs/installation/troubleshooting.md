# Problems and solutions

## What is it for?

Installing on web space is short. This page helps when it goes differently: with the messages you then see and what to do.

## What do I see, what do I do?

| What you see | Go on at |
| --- | --- |
| *This script was uploaded more than 60 minutes ago …* or *The access code is needed for this database* | [Access code](web-hosting.md#access-code) |
| *This web server ignores .htaccess files* or, in the system status, *Files outside public/* | [nginx and .htaccess](#servers-that-ignore-htaccess-nginx) |
| *The folder is not empty* or *This script is called in the folder … of the domain* | [The folder of the domain](#the-folder-of-the-domain) |
| a red ✗ at PHP, a PHP extension, *Allowed memory size … exhausted* or *The database server is MariaDB 10.6 …* | [The server does not meet the requirements](#the-server-does-not-meet-the-requirements) |
| *The mail server did not accept the connection or the login* | [The test of the mail server fails](#the-test-of-the-mail-server-fails) |
| The login link does not arrive, nobody can get in | [The login link does not arrive](#the-login-link-does-not-arrive) |
| Mails do not arrive | [Mails do not arrive](#mails-do-not-arrive) |
| `/install` | [The token](#install-asks-for-the-token) |
| *Database not reachable right now* (every page) | [Database not reachable right now](#database-not-reachable-right-now) |
| a white page or an error | [Error details and the log](#error-details-and-the-log) |

## Servers that ignore .htaccess (nginx)

Kasmin protects its folder with an `.htaccess` file: it passes every request to the subfolder `public/` and refuses everything else. **nginx** does not read `.htaccess`, nor does Apache with `AllowOverride None`, Caddy, lighttpd or IIS. Then anybody can download the file `.env`, that is the key of the installation and the password of the database.

The set-up script recognises such servers and shows a red box. It installs only after you tick *I have set up the web server like this.*. After the installation the system status checks about hourly whether `/.env` and other private files can be fetched. If so, it shows a red error (*Files outside public/*), and the administrators get a notification.

How to solve it:

1. **Web space:** in the control panel point the domain to the subfolder `public/` of Kasmin (e.g. `kasmin/public`). The addresses stay the same.
2. **Own server with nginx:** make `public/` the root directory (see below).
3. Because `.env` may have been read: create a **new password for the database** at your hosting company and enter it in `.env` (`DB_PASSWORD`).
4. Open *Administration → System status*. The item turns green at the next check, after an hour at most.

<details>
<summary>nginx configuration</summary>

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

</details>

The official [Docker image](docker.md) serves only `public/`. The check does not apply there.

## The folder of the domain

The set-up script unpacks Kasmin only into an **empty folder**. Only files that hosting companies put into a new folder themselves are allowed (`.well-known/`, `cgi-bin/`, `.user.ini`, `php.ini`, a placeholder page `index.html`, an `.htaccess`). With other content, e.g. `wp-config.php`, it stops. Create a new, empty folder and upload the script there.

Kasmin needs a **domain or subdomain of its own** whose folder is the one of the script (e.g. `kasmin.example.org` → `kasmin/`). In a folder below another website (`https://example.org/kasmin/kasmin-setup.php`) the pages would not be found. In the control panel, create a subdomain that points to the folder.

If unpacking stopped and files of Kasmin are already in the folder, delete everything except `kasmin-setup.php` by FTP and start again.

## The server does not meet the requirements

The set-up script shows red items before it downloads anything:

- **PHP version** (*✗ PHP >= 8.3.0*): choose a newer PHP version in the control panel, often under *PHP settings*, per domain or folder. Then reload the page.
- **PHP extension** (*✗ PHP extension …*): switch it on in the PHP settings or ask the support.
- **Memory** (*Allowed memory size … exhausted* or a white page): Kasmin needs `memory_limit` 128 MB, 256 MB is recommended. Raise it in the PHP settings.
- **Database version** (*The database server is MariaDB 10.6 …*): Kasmin needs MariaDB 10.11 or MySQL 8.4 or newer with InnoDB. Ask your hosting company for a newer database server.

What exactly is needed: [Requirements](technical/requirements.md).

## The test of the mail server fails

Messages and remedies are under [Sending e-mail → Typical mistakes](mail-server.md#typical-mistakes). During the installation you can go on only once the code has arrived. If nothing helps, use a mailbox at another provider for now; you change it later under *Administration → E-mail sending*.

## The login link does not arrive

Kasmin has no passwords: whoever logs in gets a link by mail. Without working mail sending nobody gets in, not even you.

1. Check the spam folder and the address you log in with.
2. Check the mail sending: [Setting up e-mail sending → Typical mistakes](mail-server.md#typical-mistakes). Usually the server, port, user or password is wrong, or the [cron job](cron.md) is not running.
3. If you have a command line (SSH), `php artisan kasmin:login-link admin@example.org` prints a link that is valid for 30 minutes. Log in with it and correct the mail sending.
4. Without a command line the database helps: [Sending e-mails during the installation](technical/installer.md#sending-e-mails).

## Mails do not arrive

1. Open *Communication → Mail log*. It shows a status for every mail. With *Queued* the [cron job](cron.md) is not running.
2. If it shows an error, [Setting up e-mail sending → Typical mistakes](mail-server.md#typical-mistakes) helps.
3. If the mail was sent, it probably landed in spam or the address is wrong: see *Undeliverable addresses*.

## /install asks for the token

The set-up script hands the token to `/install` itself. If the page asks anyway, your browser may be blocking cookies. The token can be read by FTP in the file `.env` in the folder of Kasmin as `KASMIN_INSTALL_TOKEN=…`. Type it into the field. More: [The one-time token](technical/installer.md#the-one-time-token-of-install).

## Database not reachable right now

If the database does not answer, every page shows *Database not reachable right now* (status 503) and reloads every minute. Kasmin installs nothing then. An **empty** database, on the other hand, leads to the installer.

Usually it is a short disturbance at the hosting company: wait a few minutes. If it stays, check in the control panel whether the database server runs and the database exists, and compare the data with the file `.env` (`DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`). A password changed in the control panel must be changed in `.env` too.

Kasmin writes the reason into the log (see below), one line every 10 minutes at most, without host, user or password. The `driver_code` means:

| `driver_code` | Meaning | Check |
| --- | --- | --- |
| 2002 | connection refused | does the database server run? `DB_HOST`, `DB_PORT` |
| 2005 | unknown host | `DB_HOST` |
| 2006, 2013 | connection lost | usually a short disturbance: wait |
| 1045 | access denied | `DB_USERNAME`, `DB_PASSWORD` |
| 1049 | unknown database | `DB_DATABASE` |
| 1040 | too many connections | wait or ask the hosting company |

## Error details and the log

**The log** is in the folder `storage/logs/` (readable by FTP): one file per day (`laravel-2027-03-01.log`), kept for 14 days, warnings and errors only. It never contains names, e-mail addresses or other values from queries: for database errors it shows only the error code, the query with placeholders and the place in the program. The set-up script writes `LOG_STACK=daily`, `LOG_DAILY_DAYS=14` and `LOG_LEVEL=warning` into `.env` for this. If the system status shows the warning *Log*, correct these lines by FTP.

**Error details (`APP_DEBUG`).** With `APP_DEBUG=true` every error page shows its details to **everybody**, including data of people. The set-up script writes `APP_DEBUG=false`. Whoever copies `.env.example` by hand gets `true`. The system status then shows a red error, and the administrators get a notification. In `.env` set `APP_DEBUG=false` and `APP_ENV=production`. Kasmin never changes this line itself.

**A failed booking** is shown by Kasmin as the system notice *A booking failed*, with the reason if a rule of the accounting prevented it (e.g. *the period is closed*). The notice never names people, only the kind and number or date of the document. Who it is, you see under *Periods* at **Book missing documents**.

## Related topics

- [Web space step by step](web-hosting.md)
- [Cron job](cron.md)
- [Sending e-mail](mail-server.md)
- [Requirements](technical/requirements.md)

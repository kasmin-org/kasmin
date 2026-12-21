# Installing Kasmin

Kasmin installs in a wizard of seven steps, entirely in the browser – no command line needed. Choose your way:

## On web hosting (recommended)

Upload `kasmin-setup.php` and open it in the browser; it leads through the steps 1–3 (requirements, database, version) and
then opens the installation wizard with the steps 4–7 (organisation, mail server, first administrator, content). Every click:
[Installation on web hosting](web-hosting.md). The newest version of the script:
[kasmin-setup.php](https://github.com/kasmin-org/kasmin/releases/latest/download/kasmin-setup.php).

Already unpacked the ZIP package yourself? Open `https://<your domain>/setup.php` – it checks the files and goes on with the
database.

## With Docker

Start the container with the variables of [Docker](docker.md); it installs by itself or shows the address of the installer in
its log.

## On the command line

`php kasmin-setup.php --target=… --db-host=…` unpacks, `php artisan kasmin:install` installs – both described in the
[technical details](technical/installer.md#on-the-command-line).

## After the installation

Set up the **cron job** – the last page of the installer shows the ready commands ([Hosting](#the-cron-job-required)) –
and log in with the link from the mail ([First login](../getting-started/first-setup.md)).

[Technical details →](technical/installer.md)

## Hosting

What your web hosting needs for Kasmin, and the two things you set up there yourself: the folder of the domain and the cron
job. The reasons, the measurements and every limit are in [Operations & technology → Hosting](technical/requirements.md).

### What the server must offer

- **PHP 8.3** or newer with the usual extensions – the set-up script checks them in step 1, the system status afterwards
- **`memory_limit` 128 MB** (256 MB recommended) and **`max_execution_time` 30 seconds**
- **MariaDB 10.11 or MySQL 8.4** or newer with **InnoDB**
- a **cron job** every 5 minutes (see below) and **HTTPS** for the domain

The full list with what each extension is for: [Technical details](technical/requirements.md#what-the-server-must-offer).

### The folder of the domain (public/)

The set-up script unpacks Kasmin into the folder your domain points to; its `.htaccess` passes every request to the subfolder
`public/`. Nothing to do on Apache and LiteSpeed. On **nginx** (or another server that ignores `.htaccess`) point the domain to
`…/public` – [how](technical/requirements.md#the-folder-of-the-domain-public).

### The cron job (required)

<a id="cron"></a>

Without a cron job **no mail leaves Kasmin**. Kasmin shows the ready commands of your installation with a copy button: on the
last page of the installer and under *Administration → System status → Cron job → Set up the cron job*.

1. Open the cron job settings of your hosting (often *Cron jobs*, *Scheduled tasks* or *Zeitgesteuerte Aufgaben*).
2. **With a command:** paste the copied line, or – if there is only a field for the command – the part after `*/5 * * * *` and
   choose *every 5 minutes*. **With an address (URL):** paste the copied web cron address and choose *every 5 minutes*.
3. After 5 minutes the system status shows *Cron job: last run … ago*.

No cron job settings in your package? A free web cron service (e.g. cron-job.org) calls the address for you.

[Technical details →](cron.md)

# Hosting

What your web hosting needs for Kasmin, and the two things you set up there yourself: the folder of the domain and the cron
job. The reasons, the measurements and every limit are in [Operations & technology → Hosting](../operations/hosting.md).

## What the server must offer

- **PHP 8.3** or newer with the usual extensions – the set-up script checks them in step 1, the system status afterwards
- **`memory_limit` 128 MB** (256 MB recommended) and **`max_execution_time` 30 seconds**
- **MariaDB 10.11 or MySQL 8.4** or newer with **InnoDB**
- a **cron job** every 5 minutes (see below) and **HTTPS** for the domain

The full list with what each extension is for: [Technical details](../operations/hosting.md#what-the-server-must-offer).

## The folder of the domain (public/)

The set-up script unpacks Kasmin into the folder your domain points to; its `.htaccess` passes every request to the subfolder
`public/`. Nothing to do on Apache and LiteSpeed. On **nginx** (or another server that ignores `.htaccess`) point the domain to
`…/public` – [how](../operations/hosting.md#the-folder-of-the-domain-public).

## The cron job (required)

<a id="cron"></a>

Without a cron job **no mail leaves Kasmin**. Kasmin shows the ready commands of your installation with a copy button: on the
last page of the installer and under *Administration → System status → Cron job → Set up the cron job*.

1. Open the cron job settings of your hosting (often *Cron jobs*, *Scheduled tasks* or *Zeitgesteuerte Aufgaben*).
2. **With a command:** paste the copied line, or – if there is only a field for the command – the part after `*/5 * * * *` and
   choose *every 5 minutes*. **With an address (URL):** paste the copied web cron address and choose *every 5 minutes*.
3. After 5 minutes the system status shows *Cron job: last run … ago*.

No cron job settings in your package? A free web cron service (e.g. cron-job.org) calls the address for you.

[Technical details →](../operations/cron.md)

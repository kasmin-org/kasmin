# Installing Kasmin

Kasmin installs in a wizard of seven steps, entirely in the browser – no command line needed. Choose your way:

## On web hosting (recommended)

Upload `kasmin-setup.php` and open it in the browser; it leads through the steps 1–3 (requirements, database, version) and
then opens the installation wizard with the steps 4–7 (organisation, mail server, first administrator, content). Every click:
[Installation on web hosting](../getting-started/web-hosting.md). The newest version of the script:
[kasmin-setup.php](https://github.com/kasmin-org/kasmin/releases/latest/download/kasmin-setup.php).

Already unpacked the ZIP package yourself? Open `https://<your domain>/setup.php` – it checks the files and goes on with the
database.

## With Docker

Start the container with the variables of [Docker](docker.md); it installs by itself or shows the address of the installer in
its log.

## On the command line

`php kasmin-setup.php --target=… --db-host=…` unpacks, `php artisan kasmin:install` installs – both described in the
[technical details](../operations/installation.md#on-the-command-line).

## After the installation

Set up the **cron job** – the last page of the installer shows the ready commands ([Hosting](hosting.md#the-cron-job-required)) –
and log in with the link from the mail ([First login](../getting-started/first-login.md)).

[Technical details →](../operations/installation.md)

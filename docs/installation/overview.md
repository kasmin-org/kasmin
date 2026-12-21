# Installing Kasmin: which way?

## What is it for?

Kasmin is a program that runs on a server on the internet. You open it in the browser, like a website. This page helps you choose the right way.

## When do I take which way?

| You have … | Take … |
| --- | --- |
| **web space** at a hosting company (PHP and a MySQL or MariaDB database, often already part of a website package) | [Web space step by step](web-hosting.md) – the recommended way, no command line |
| a **server of your own** with Docker | [Docker](docker.md) |
| a server of your own and experience with the command line | [For technicians](technical/overview.md) (e.g. [the command line](technical/installer.md#on-the-command-line)) |

If in doubt, take web space: it is the simplest and enough for every club.

## What web space must offer

- **PHP 8.3** or newer
- a **MariaDB 10.11** or **MySQL 8.4** database or newer
- a **domain or subdomain of its own with HTTPS** (e.g. `kasmin.example.org`)
- a **cron job** (a task that the server starts by itself every 5 minutes)
- a **mailbox** that Kasmin sends mails from

The set-up script checks the rest for you and says what is missing. The full list for specialists: [Requirements](technical/requirements.md).

## Example

Sportverein Beispieltal has web space at a hosting company and the subdomain `kasmin.example.org`. The treasurer Peter Hofer creates an empty database in the control panel, uploads the set-up script and follows the seven steps. After about 20 minutes Kasmin is installed. Then he sets up the cron job.

## What comes next

1. Install Kasmin: [Web space step by step](web-hosting.md) or [Docker](docker.md).
2. Set up the [cron job](cron.md). Without it no mail leaves Kasmin.
3. Log in and set up your club: [Your club in an hour](../getting-started/first-setup.md).
4. Save the key of the installation: [Backing up and restoring](backup.md#saving-the-key).

## Typical mistakes

- **Installing Kasmin into a folder below another website.** Kasmin needs a domain or subdomain of its own. See [Problems and solutions](troubleshooting.md#the-folder-of-the-domain).
- **Not setting up a cron job.** Then no login links and no invoices arrive.

## Related topics

- [Web space step by step](web-hosting.md)
- [Docker](docker.md)
- [Upgrading](upgrading.md)
- [Problems and solutions](troubleshooting.md)

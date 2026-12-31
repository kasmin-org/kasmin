# System status, notices and settings

## What is it for?

The **system status** shows administrators at a glance whether Kasmin is healthy: Does the cron job run? Is the backup fresh? Is the address
in the mails right? Is there a new version? What is not in order, Kasmin also reports as a **notice** on the [dashboard](dashboard.md) and by mail. This
page also covers the basic settings: language, time zone and public URL.

What you do about server, database, cron job, backup and update is described under [Installation](../installation/overview.md).

## Example

The **Kleingartenverein Sonnenwiese** gets a mail on Monday: "The cron job is not running." The dashboard shows the same notice with the
button **Open the guide**. Marie Beispiel, the administrator, opens *Administration → System status*: The line *Cron job (scheduler)* is
red, the "last run" is three days ago. She calls the host; the cron job got lost in a move. An hour later the line is green and the notice
disappears for everybody.

## How to do it

### Read the system status

*Administration → System status* (administrators only). At the top are the open notices, below them the **checks**, each marked **OK**,
**Warning**, **Error** or **Info** with a link **Guide**. Among other things Kasmin checks:

- installed and newest version of Kasmin, the PHP version with the end of its security updates, the database;
- whether the **cron job** runs (error after 15 minutes without a run) and how long a call may work;
- the **mail queue** (mails waiting longer than 30 minutes), the **mail test mode** and the **DNS records** (SPF, DKIM, DMARC) of the
  sender, with a suggestion for missing records; when [sending directly](../installation/mail-server.md#sending-directly) also port 25 and
  the name of the server;
- the **backup** and whether the **key of the installation** has been saved;
- the **public URL**, the **address of the privacy policy**, the reverse proxy, how old the [lists of postcodes](../people/people.md#postcode-and-town) are, whether files such as `.env` can be fetched from outside,
  error details (`APP_DEBUG`) and the log.

What to do about a red or yellow line is behind *Guide*, in the [installation](../installation/troubleshooting.md). At the end, *PHP
configuration (phpinfo)* shows what the server offers – your host asks for it. *About Kasmin* names the version, the licence (AGPL-3.0),
the source code, the documentation and the disclaimer: Kasmin is provided without warranty; backups and keeping the key safe are the
club's responsibility.

The pages *Backups* and *Update* are next to it in the group *System*: [Backup and restore](../installation/backup.md),
[Updating Kasmin](../installation/upgrading.md).

### Deal with notices

Notices go to all administrators who may log in. They appear on the dashboard as a card, on every other page as one line at the top (*2
system notices open – Show*), and are sent **once** by mail. Each notice has a **button that names the place** where you fix the problem
(for example *Save the key* or *Open the update*), and a second link *Guide* if you like.

1. **Remind me later** hides a notice **for you only** for seven days. For the others it stays open.
2. The dashboard says how many hidden ones are still open; there and in the system status, **Show again** brings them back.
3. Once the cause is fixed, the notice disappears for everybody. If it comes back, so does the notice, with a new mail.

### Change the basic settings

*Administration → Global settings → System* (administrators only):

- **Language:** An installation works in **one** language (German or English) for the admin interface, portal, mails and documents.
  What you entered yourself – forms, mail templates, names of roles and membership types – is not translated and stays as it is.
- **Public URL:** the address of your installation, for example `https://verein.example.org`. **Every link in a mail** leads there. It must
  start with `https://` (`http://` only on your own computer) and must not be a subpage such as `/admin`. If none is entered, Kasmin
  proposes the address with which you opened the admin interface, and the system status stays red until you save the page and so
  confirm the proposal.
- **Time zone:** It decides what Kasmin shows and accepts, and when the daily runs take place. Without a choice, UTC counts. A change
  alters only the display, never a stored time. Dates without a time (birthdays, due dates) have no time zone.

Below follow the sections *Notifications and approvals* (time of the daily digest, [approvals](automations.md)),
[Automatic updates](../installation/upgrading.md#automatic-updates), [Backups](../installation/backup.md), *AI assistants* and *Technical*
([reverse proxy](../installation/technical/proxies.md) and [webhooks](../api/webhooks.md), both off at first).

Switches on the settings pages act at once; at the top right *Saved* appears for a few seconds with **Undo**. A switch with consequences
asks first. If a switch has settings of its own, they stand directly below it and are shown only while it is on; switch it off and their
values stay stored. Text fields you save with **Save**; unsaved changes are shown by a button at the bottom right.

### Find a setting

Every settings page has a **search field** at the top. Type a word (for example *IBAN* or *Retention*). If nothing on the open page fits, Kasmin
shows hits on the other settings pages ("Found in: Global settings → System"); a click jumps to the field and frames it. Only pages you
may open appear.

Under the title of each page, two or three sentences say what the page is for, and **Help for this page** opens the matching page of this
documentation, in the version that is installed.

## Typical mistakes

- **Mails contain links that lead nowhere.** The public URL is wrong or missing; check it under *Global settings*.
- **The cron job does not run.** Automatic mails, reminders and automations then stay off ([Cron job](../installation/cron.md)).
- **Times are wrong.** Check the time zone; times are always stored in UTC.
- **A notice returns after a week.** *Remind me later* holds for seven days; fix the cause.

## Related topics

- [Installation: overview](../installation/overview.md)
- [Backup and restore](../installation/backup.md)
- [Updating Kasmin](../installation/upgrading.md)
- [Problems and solutions](../installation/troubleshooting.md)
- [Roles and permissions](roles.md)

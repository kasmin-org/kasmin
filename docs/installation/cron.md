# Setting up the cron job

## What is it for?

Between two clicks Kasmin does nothing by itself. A **cron job** is a task that your server starts every 5 minutes. It wakes Kasmin, and Kasmin does what is due: sending mails, sending reminders, making the nightly backup.

**Without a cron job** no mail leaves Kasmin, not even a login link. Registrations do not open and close by themselves, automations do not run, there is no daily backup and no automatic update. In Docker there is nothing to set up: the container starts the timer itself.

## When do I take which way?

Kasmin shows you two ready commands with a copy button. Take the one your hosting company offers:

| Way | When |
| --- | --- |
| **Web cron** (an address that the server calls every 5 minutes) | web space, most packages. Or a free service such as cron-job.org if your package has no cron job. |
| **Command** (a line for the command line) | a server of your own, or a hosting company with a “command” field |

Every 5 minutes is enough. Every minute works too: login codes then arrive faster. More often brings nothing: through the web address Kasmin runs at most once a minute.

One of the two ways is enough. While a cron job on the command line runs (in Docker always), the web address does nothing; if that cron job stops for good, the address works again after 10 minutes.

## Example

Kleingartenverein Sonnenwiese has web space at a hosting company. It offers calls of web addresses under *Cron jobs*. The treasurer copies the web cron address and has it called every 5 minutes. A quarter of an hour later the system status says: *Cron job: last run 3 minutes ago*.

## How to do it

### Show the commands

The ready commands of your installation are on the last page of the installer and under *Administration → System status* at *Cron job* (**Set up the cron job**).

### Enter the cron job at your hosting company

1. Open the cron job settings of your hosting company (often *Cron jobs*, *Scheduled tasks* or *Timed tasks*).
2. Create a new cron job. With **address (URL)**: paste the web cron address. With **command**: paste the copied line. If there is only a field for the command, leave out `*/5 * * * *` and choose *every 5 minutes*.
3. Save. After 5 minutes the system status shows *Cron job: last run … ago*.

The web cron address looks like this: `https://kasmin.example.org/system/cron`. It needs no password, like `wp-cron.php` of WordPress: a call only starts what is due, at most once a minute, and the answer says nothing about your installation.

To test, open the address once in the browser: the answer is a short text with `"ok":true`. If it says *Nothing to do now*, Kasmin ran a moment ago or is still working – that is fine too.

A cron job with an older address (`…/system/cron?token=…`) keeps working: the addition is ignored.

## What the cron job does

Every call starts what is due. The tasks, with their names:

| Task | What for | When |
| --- | --- | --- |
| `kasmin:mail:send` | sends the mail queue | every call |
| `kasmin:mail:fetch` | looks for undeliverable-mail notices in the mailbox | every 5 minutes |
| `kasmin:mail:check` | checks [direct delivery](mail-server.md#sending-directly): port 25 and DNS records; signs with DKIM as soon as the record is there | daily from 4:20, every hour while the DKIM record is missing |
| `kasmin:notifications:digest` | the daily summary of notifications | daily 7:00 |
| `kasmin:system:check` | system check for the system status | hourly |
| `kasmin:backup` | the daily backup and the copy outside the server | daily from 2:30 |
| `kasmin:groups:update` | recalculates groups with rules | hourly |
| `kasmin:events:status` | opens and closes registrations, ends events, lets offers of a place expire | every call |
| `kasmin:book-documents` | books documents that are due (accounting) | daily from 3:15 |
| `kasmin:automations:run` | automations and reminders | hourly |
| `kasmin:webhooks:deliver` | delivers waiting webhooks | every call |
| `kasmin:continue` | long work in blocks: imports, letters PDFs, folders, field numbers | every call |
| `kasmin:privacy:retention` | deletes data whose retention period is over | daily from 3:30 |
| `kasmin:accounting:retention` | retention of the accounting | daily from 3:40 |
| `kasmin:proxy:check` | address list of Cloudflare and check of the proxy setting | hourly |
| `kasmin:places:update` | renews the official lists of postal codes and towns of Austria, Switzerland and Liechtenstein ([Postcode and town](../people/people.md#postcode-and-town)) | hourly, each list every 30 days |
| `kasmin-release-check` | asks GitHub once a day for new versions ([Upgrading](upgrading.md#asking-for-new-versions)) | daily, shortly before the automatic update |
| `kasmin-auto-update` | the automatic update, if switched on | every call, when due |

A daily or hourly task runs at the first call after its time. A late call therefore does no harm.

## Typical mistakes

| Sign | Cause and remedy |
| --- | --- |
| Notification *Cron job not set up* (after 15 minutes without a call) | The cron job is missing or paused. Some hosting companies pause it after errors or a change of package: switch it on again. |
| The cron service reports **404** | The address is wrong. It is exactly `https://<domain>/system/cron`; take it from Kasmin. |
| **301/302**, and “ok” never appears | The address starts with `http://`. Use `https://`. |
| **200**, but a web page instead of `"ok":true` | The address is wrong. It is exactly `https://<domain>/system/cron`. |
| **Timeout** or 500/504 | The hosting company stops long calls. Kasmin measures that and works in smaller steps ([below](#how-kasmin-measures-the-budget)). If mails take too long, choose every minute. |
| *Not installed.* (503) | The address names another domain than the installation, e.g. the old one after a move. |
| `"ok":false` (503) | Kasmin cannot reach its database. If it stays like this, open Kasmin in the browser and ask your hosting company. |

## For technicians

### How Kasmin measures the budget

All tasks of a call share one **time budget**, so that a call never takes longer than the hosting company allows. How long that is is written nowhere, so Kasmin measures it – for the command line and the web address separately, because a web server usually stops a call much earlier:

1. Once a day, in the first quiet call, Kasmin waits after the tasks and notes the time every second.
2. If the hosting company stops the call, the next call reads the last time. The budget is that time minus 10 %, at least 20 seconds. The waiting ends by itself after 80 % of the gap between two calls, after 5 minutes at most.
3. Until the first measurement the budget is 25 seconds. It is measured again daily, at once after an unexpected stop, and with *Measure now* in the system status (**Cron job: time budget per call**).

If the hosting company stops calls before 20 seconds (two measurements in a row), the system status shows red **Cron job: the hoster stops calls too early** with a text to forward to the hosting company. Ask for at least 30 seconds per request.

### When a call is stopped

A running call holds a lock on a file in `storage/framework/cron`, which the operating system releases when the process ends, also when the server stops it. The next call sees that and frees what the stopped one had locked, such as the lock of the nightly backup. A task that was stopped runs again at its next time. Where the file system knows no such locks, the locks end by themselves, at the latest after a day.

### Without `proc_open()` or with the wrong PHP

Where PHP may start processes, every task runs as its own PHP command. Otherwise the tasks run one after the other inside the call itself, in the same budget; `KASMIN_CRON_MODE=in_process` in `.env` chooses that on purpose. If the server finds another PHP for the command line than that of the domain, the system status shows yellow **Cron job: PHP for the command line**. Ask the hosting company for the path of the right PHP and enter it as `PHP_BINARY=/usr/bin/php8.3` in `.env`.

## Related topics

- [Web space step by step](web-hosting.md)
- [Sending e-mail](mail-server.md)
- [Upgrading](upgrading.md)
- [Problems and solutions](troubleshooting.md)

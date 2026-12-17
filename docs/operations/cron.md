# The cron job – technical details

Kasmin needs **one cron job that runs every 5 minutes** (every minute also works and is faster). It is **mandatory** – see
[below](#without-a-cron-job-kasmin-does-not-work) what fails without it.

## The ready commands of this installation

Kasmin shows the commands of **this** installation with a copy button – on the last page of the installer, on the page
*Administration → System status* (check *Cron job*, *Set up the cron job*) and named in the notice *Cron job not configured*:

- **command line:** `*/5 * * * * cd /path/of/kasmin && /usr/bin/php8.4 artisan schedule:run >/dev/null 2>&1` – with the real
  folder of the installation and the PHP program of the server. A web request runs in PHP-FPM, CGI or LiteSpeed, whose program
  cannot run `artisan`; Kasmin then names the `php` of the same version next to it (`php8.4` before `php`, `PHP_BINDIR` –
  on a server with several PHP versions plain `php` is often an older one), else plain `php` (`App\Support\System\CronCommands`).
- **web cron:** `https://camp.example.org/system/cron?token=…` – the address with the token of the web cron `KASMIN_CRON_TOKEN`.
  The installer writes a random token of 48 characters to `.env` on web hosting when none is set. It opens **only** the web
  cron: the address goes to a cron service, so it must not be able to start updates (`KASMIN_HOOK_TOKEN`, which the web cron
  accepts as well, opens the hooks for updates; the installer never writes it – review of N2). The address is a secret: the
  notice mail names only the command line, the address is on the system status page.

In a container the scheduler runs by itself; there is nothing to set up.

## Without a cron job Kasmin does not work

Kasmin does nothing by itself between two clicks: everything that has to happen later, regularly or in the background is done
by the cron job. Without it:

- **no mail leaves Kasmin** – not the login codes of the portal (nobody can log in who is not logged in already), not the
  confirmations of registrations, invoices, reminders, newsletters or the mails of automations; they all wait in the queue;
- **long work stops half way:** an import of people whose page was closed, letters PDFs of more than 40 letters, event folders
  of more than 30 children, numbers of an automatic field for many people;
- **nothing happens on time:** registrations do not open or close by themselves (status of events), groups with rules stay as
  they are, automations and reminders do not run, replies and bounces are not fetched, webhooks are not delivered;
- **no daily backup**, no deletion of data whose time is up (retention), no booking of documents;
- **no automatic update** and no notice of a new version (GitHub is not asked).

The system status shows an error and administrators get the notification **"Cron job not configured"** after 15 minutes
without a call (see *Heartbeat* below).

## What it does: every task

Every call runs Kasmin's own runner once. It looks at the clock and starts what is due:

| Task | What for | When |
|---|---|---|
| `kasmin-release-check` | asks GitHub for new versions (one request; never while GitHub's limit is reached, [why](../admin/upgrading.md#checking-for-new-versions-since-0471)) | daily, a few minutes before the time of the automatic update (05:00: between 4:40 and 4:54, fixed per installation); a failure once more an hour later |
| `kasmin-auto-update` | the automatic update (when switched on), and finishing one that replaced the files | every call, when one is due (from its time of day – right after the check of GitHub) |
| `kasmin:mail:send` | sends the mail queue: login codes, confirmations, invoices with their PDFs, newsletters (up to 100 mails per call, within the budget) | every call |
| `kasmin:mail:fetch` | fetches replies and bounces from the mailbox (undeliverable addresses are marked) | every 5 minutes |
| `kasmin:notifications:digest` | the daily summary of notifications by mail | daily at its time (7:00) |
| `kasmin:system:check` | system check: PHP version, the stored list of versions, cron job, debug mode, database version (system notifications) | hourly |
| `kasmin:backup` | the daily backup of the database (and the copy outside the server, if set up) | daily from 2:30 |
| `kasmin:groups:update` | groups with rules: who belongs to them now (changes count at once since 0.50; this run is for dates and the safety net) | hourly; at the next call when a request handed people over ([Groups](../admin/groups.md#when-groups-with-rules-are-recalculated)) |
| `kasmin:events:status` | status of events: registration opens, closes, the event ends | every call |
| `kasmin:book-documents` | books documents that are due (accounting) | daily from 3:15 |
| `kasmin:automations:run` | automations whose time has come (reminders before an event, …) | hourly |
| `kasmin:webhooks:deliver` | delivers the webhooks that wait | every call |
| `kasmin:continue` | long work in blocks: imports of people, numbers of automatic fields, letters PDFs and event folders (0.49); deletes their files after 24 hours | every call, within the budget (at least one block) |
| `kasmin:privacy:retention` | deletes or anonymises data whose time of retention is up | daily from 3:30 |
| `kasmin:accounting:retention` | retention of accounting data and receipts | daily from 3:40 |
| `kasmin:person-fields:remind` | reminders of dates of custom fields (e.g. a certificate that expires) | daily from 6:45 |
| `kasmin:proxy:check` | the address list of Cloudflare (once a day; after a failure again an hour later) and the compiled proxy settings; at night whether the [proxy setting](hosting.md#reverse-proxy) fits the requests of the last day | hourly; the check from 04:20 |

Every call also notes its time (the **heartbeat**). A daily or hourly task runs once at the first call after its time, so a
call that comes a few minutes late does no harm, and a task that waits for the next call (see below) loses nothing. Each task
runs at most once at a time (a call that comes while the one before still works on it skips it). If the hoster stops a call in
the middle, the lock of the task that was running is not removed; it ends by itself – after **10 minutes** for the mail queue
and the long work in blocks, after an hour for the other tasks of every call or hour, after a day for the backup, the
booking of documents and the retention of accounting data.

**Heartbeat:** the system status shows *Cron job: last run 3 minutes ago*; after **15 minutes** without a call, administrators
get the notification **"Cron job not configured"** and the system status shows an error, until the next call.

## One call: one time budget for all tasks (since 0.48)

All tasks of a call share **one time budget**. Before 0.48 each task had 20 seconds of its own, so a call took the sum – 40 to
50 seconds –, longer than many hosters allow. Now:

```text
call of the cron job (every 5 minutes)
 │
 ├─ heartbeat, time between the calls, result of the last measurement
 ├─ budget of this call: measured at the hoster (25 s until the first measurement)
 │
 ├─ 1. kasmin-release-check, kasmin-auto-update        always first
 ├─ 2. the other tasks, in turns                       a task starts only while 5 s of the budget are left;
 │      kasmin:continue (12 s)  ← started first,        a task that works in blocks stops after the block in
 │      kasmin:mail:send (6 s)    it had to wait        which the budget ran out
 │      kasmin:events:status …
 │      kasmin:webhooks:deliver ✗ not started: less than 5 s left → the next call starts with it
 │
 └─ 3. once a day, in a quiet call: the measurement (below)
```

- **In turns:** the next call starts with the task the call before could not start any more, then the others follow; no task
  waits for ever. The check of GitHub and the automatic update always come first (an update that still has to be finished must
  not meet tasks that need the new database); when the automatic update has just replaced the files, the other tasks run in the
  next call, with the new code. While an upgrade of the database waits (files of a new version uploaded, upgrade not run yet),
  only these two run; the others wait until the upgrade is done ([system.md](../admin/system.md#the-change-to-utc-update-to-package-11)).
- **Within the budget:** the mail queue, the imports, the numbers and the PDFs in the background (letters, event folders) work as long as the budget lasts and stop
  after the mail or the block in which it ran out; a block that has started is finished (an import block takes 1–2 s, a block
  of 40 letters about 8 s). That is what the 10 % of the measurement are for.

**Example (budget 29 s, every 5 minutes):** an import of 2,000 people with the page closed and 100 mails waiting. A call sends
mails for about 6 s, imports blocks of 25 people until the budget is used up (about 500 rows), and leaves the webhooks to the
next call. With the old 20 s per task the call took 40 s and the hoster stopped it at 30 s.

## How Kasmin measures the budget

How long a hoster lets a request run is nowhere to read: `max_execution_time` counts on Linux only the time PHP computes, and
the web server or PHP-FPM stop a request by the clock. So Kasmin measures it:

1. Once a day, in the first **quiet** call (no mails, imports, numbers or PDFs in the background waiting – otherwise the next day), the call
   goes on after its tasks and **only waits**, without any load on the server, noting the time **every second**.
2. If the hoster stops it, the next call reads the last time noted: **that is how long a call may run**. The budget is that time
   **minus 10 %, rounded down** to whole seconds – but never less than **20 seconds** (since 0.51; before: 10): a probe that
   something else ended just after it began (a restart of PHP-FPM or of the server) would otherwise leave a budget of a few
   seconds until the next measurement. A hoster that really stops calls before 20 seconds does not meet the minimum
   requirements (30 seconds per request): the system status shows it in red ([below](#a-hoster-that-stops-calls-before-20-seconds)).
3. The waiting stops by itself at the **cap: 80 % of the time between two calls** (Kasmin sees it from the calls), never more than
   5 minutes – so a call always ends before the next one starts. If the hoster lets it wait until then, the cap is the budget.
4. Until the first measurement the budget is **25 seconds**. Where PHP's own `max_execution_time` cannot be lifted
   (`set_time_limit()` switched off), the budget also stays 10 % below it.
5. Measured again: every day; **at once** when a call ended without finishing (the hoster stopped it unexpectedly – its mark was
   still there and it gave no sign of life for 90 seconds, [see below](#only-real-stops-count); not if the last measurement is
   younger than an hour); and when an administrator clicks **Measure now** on the
   system page (with the next call, also when it is not quiet). Every measurement waits until Kasmin has seen four calls and
   knows the time between them – otherwise the cap would not be known. Only **one** measurement runs at a time: calls that
   overlap it (a second cron service, a service that asks again after its own timeout) do not start another one.

With the web address, the measurement waits **after** the answer: the cron service gets its `"ok":true` at once (PHP-FPM sends
the answer and goes on; Apache with `mod_php` gets the length of the answer and `Connection: close`, so the cron service also
has the whole answer at once – checked with `php:8.3-apache`: 0.2 s instead of the whole wait).

| Hoster | Cron job | Measured | Budget | The system status says |
|---|---|---|---|---|
| stops requests after 30 s | every 5 minutes | stopped after 33 s | 29 s | "the hoster stops a call after 33 s → budget 29 s" |
| stops requests after 120 s | every minute | not stopped up to 48 s (80 % of 60 s) | 48 s | "no stop measured up to the cap – the cron job runs every 1 min., so a call ends after 48 s" |
| no limit (command line, own server) | every 5 minutes | not stopped up to 240 s | 240 s | "… every 5 min., so a call ends after 240 s" |
| `max_execution_time` 30 s, `set_time_limit()` switched off | every 5 minutes | not stopped up to 240 s | 27 s | "max_execution_time is 30 s and cannot be lifted … → budget 27 s" |
| not measured yet (new installation, first calls) | – | – | 25 s | "not measured yet – start value 25 s" |

*Administration → System → System status* shows in the section **Cron job: time budget** where the budget comes from (the
sentences of the table), the time between the calls and the cap, `max_execution_time` as the cron call sees it, how the tasks
run (below), the last ten measurements and the button **Measure now** (administrators). Every change of the budget is written
to the audit log (category System), with the measurement it comes from.

#### Only real stops count

Every call leaves a mark while it runs and removes it at its end. A mark that is still there long after its budget means: the
hoster (or PHP, or the memory) stopped the call in the middle. Up to 0.50 a call that was simply busy – one task that took
longer than the budget plus 90 seconds, for example a large import block on a slow server – looked the same and started a new
measurement. Since 0.51 a working call gives **signs of life**: every 10 seconds while a task runs as its own PHP command, and
whenever a task in the call itself asks how much of its budget is left (between its blocks). A call counts as stopped only when
its budget has ended **and** its last sign of life is older than 90 seconds.

```
  call A starts 10:00:00, budget 29 s ── task "import" runs as its own command ──────────────► ends 10:04:10
           marks: alive 10:00:10, 10:00:20, … 10:04:00                                          mark removed
  call B   10:05:00 ── A's mark is gone: nothing to do
  call B'  10:02:00 (while A still works) ── A's budget is over, but A was alive at 10:01:50 → A is busy, not stopped

  call C starts 11:00:00 ── the hoster kills it at 11:00:31 (no more signs of life after 11:00:30)
  call D   11:05:00 ── C's budget ended 11:00:29, last sign of life 11:00:30 + 90 s < 11:05:00 → stopped: measure again
```

#### A hoster that stops calls before 20 seconds

The minimum requirement is 30 seconds per request. If **two measurements in a row** find that the hoster stops a call of the cron
job **before 20 seconds** (or PHP's `max_execution_time` is below 20 seconds and cannot be lifted), Kasmin still works with a budget
of 20 seconds – a smaller one would hardly let a task start –, but such calls are often stopped in the middle of their work, and
mails, imports and PDFs only go on in very small steps. The system status then shows a red line **Cron job: the hoster stops
calls too early**, and every administrator gets a system notification (bell and mail). Both contain a text to forward to the
hoster, for example:

> Hello, our web application Kasmin calls the address https://camp.example.org/system/cron every 5 minutes as a cron job (HTTP
> GET). The server stops these requests after about 14 seconds. The application requires at least 30 seconds per request
> (max_execution_time of PHP and the time limit of the web server or of PHP-FPM, e.g. request_terminate_timeout). Could you
> please raise the limit for this address to at least 30 seconds, or tell us which package offers it? Thank you.

The address in the text never contains the token. When a later measurement finds 20 seconds or more, the line disappears and the
notification is resolved.

**One short measurement is measured again (since decision 9B).** A single measurement below 20 seconds is not trusted at once:
something else may have ended the probe (a restart of PHP-FPM or of the server). Kasmin then measures again **one hour later**
(not earlier, also not by the daily measurement); until then the line *Cron job: time budget* says so, without red and
without a mail, e.g. *One measurement ended after 12 s, below the 20 s Kasmin needs at least. Kasmin measures again at 11:00 …*.
The audit log records *system.cron_budget_short_once*. Only when the second measurement is below 20 seconds too does the red line
come, with the notification and its mail:

```text
10:00  measurement: stopped after 12 s  → budget 20 s, "Kasmin measures again at 11:00", no red, no mail
11:00  measurement: stopped after 13 s  → red line "the hoster stops calls too early", notification + mail
       (or: not stopped up to 240 s     → budget 240 s, nothing red – the first one was an accident)
```

A single short measurement from **before the update to 0.61** (it was red then) is measured again the same way, an hour after
it; until then the line names that time.

## With or without `proc_open()`

Where PHP may start processes – the function `proc_open()` and a PHP for the command line –, every command runs as **its own
PHP command** with fresh memory. Some hosters switch `proc_open()` off. Since 0.48 the tasks then run **one after the other in the
call itself**, within the same budget (before, only the heartbeat ran: the cron job looked fine, but no mail went out). Every
task stays within 128 MB on its own, and the CI job *Webhoster limits* runs such a call with 128 MB: an import of 2,000 people
and 100 mails waiting, budget 20 s – the call took 20.3 s and 36 MB. The system status says which way the last call took
("Every task runs as its own PHP command." or "Without proc_open() … all tasks run one after the other in the call itself.").
`KASMIN_CRON_MODE=in_process` in `.env` chooses the second way on purpose. In the call itself, a task that fails does not stop
the others (a transaction it left open is rolled back), and once **half of `memory_limit`** is used, the tasks after the first
wait for the next call, which starts with them in fresh memory.

**The wrong PHP for the command line (since 0.51).** To start a command, Kasmin needs the PHP for the command line. In a web
request PHP does not know its own command-line program and takes the first `php` it finds on the server – at some hosters an
old version (PHP 7.4 next to the PHP 8.3 of the domain) or `php-cgi`. Up to 0.50 every task then failed, and the cron job
looked fine. Since 0.51 Kasmin asks that `php` once a day (and whenever its path or the PHP of the domain changes) for its kind
and version: it must be the PHP **for the command line** (`cli`) with the **same major and minor version** as the call itself.
If not, or if it does not answer within 15 seconds, the tasks run in the call itself (as without `proc_open()`), and the system
status shows a yellow line **Cron job: PHP for the command line**, for example: "The PHP for the command line that the server
finds (/usr/bin/php) is PHP 7.4 (cgi-fcgi), not PHP 8.3 for the command line like the call itself …". The fix: ask the hoster
for the path of the right PHP (often `/usr/bin/php8.3` or `/usr/local/bin/php83`) and enter it in `.env` as
`PHP_BINARY=/usr/bin/php8.3`; the next check (at the latest a day later, at once when the path changed) finds it, and the
commands run as their own processes again. A `PHP_BINARY` that is no program (a typo in the path) is named in the yellow line
as a PHP that does not answer. A PHP that did not answer at all (under heavy load, for example) is asked again after an hour.
When the tasks run in the call itself for another reason (no `proc_open()`, `KASMIN_CRON_MODE=in_process`), the line
disappears.

## Web address or command line

| | Command line (crontab) | Web address (`/system/cron`) |
|---|---|---|
| needs | SSH or a cron job that runs commands | `KASMIN_CRON_TOKEN` (or `KASMIN_HOOK_TOKEN`) in `.env`; a cron job that calls web addresses |
| typical for | own or virtual server | shared web hosting without SSH (most hosters) |
| limits | those of PHP on the command line (often no time limit) | the request runs with the limits of the web server; each due task is started from it as its own PHP command – or, without the PHP function `proc_open()`, run in the request itself (since 0.48) |

Kasmin's tasks share the measured budget of a call in both ways, so either works. The difference is mostly what your hoster
offers.

**Command line** (`crontab -e` as the user that owns the Kasmin files):

```
*/5 * * * * cd /path/to/kasmin && php artisan schedule:run >> /dev/null 2>&1
```

**Docker:** not needed, the container runs the scheduler itself every minute.

**Web address:** the installer sets `KASMIN_CRON_TOKEN` in `.env`; otherwise set it yourself (at least 32 random characters,
for example from a password manager). Better not `KASMIN_HOOK_TOKEN`: it works as well, but whoever knows it can also start
updates. Then create a cron job that calls this address every 5 minutes:

```
https://your-kasmin-domain.example/system/cron?token=YOUR_TOKEN
```

At all-inkl.com, for example: KAS → *Tools* → *Cronjobs* → *Neuen Cronjob anlegen*: protocol `https`, the URL above
(without `https://`), a description such as "Kasmin scheduler", every 5 minutes (`*/5` for the minute, `*` for hour, day,
month and weekday; some packages refuse "every minute"). The answer of the address is a short JSON text with `"ok":true`
and what the call did: `mode` (`processes` or `in_process`), `budget` and `source` (seconds and where they come from), `ran`,
`failed` and `deferred` (the tasks; deferred ones start the next call) and `probe` (whether it measures after the answer). Kasmin finishes a call even when the cron service stops waiting for the answer.

## Every 5 minutes or every minute

Every 5 minutes is enough for everything Kasmin does on its own. Every minute is faster where you wait for something:
mails (a login code arrives within a minute instead of up to five), long imports with the page closed (one block per
minute instead of per five minutes), and letters PDFs of more than 40 letters or event folders of more than 30 children with the page closed. If your package allows it, choose
every minute; nothing runs twice.

## Typical errors

| Symptom | Cause | Fix |
|---|---|---|
| notification "Cron job not configured", the cron service shows **404 Not Found** | wrong or missing token, or `KASMIN_CRON_TOKEN` (and `KASMIN_HOOK_TOKEN`) is empty or shorter than 32 characters (then the address is switched off) | copy the token from `.env` into the address exactly (`?token=…`, no spaces); set one with at least 32 characters |
| the cron service shows **301/302** and "ok" never appears | the address starts with `http://` and the server redirects to `https://` (many cron services do not follow redirects, or lose the token on the way) | call `https://…` directly |
| the cron service shows **200**, but the answer is an HTML page (the login page) | the address is wrong (e.g. `/admin/system/cron` or a missing `/system/`), or a redirect leads to the login | use exactly `https://<domain>/system/cron?token=…`; the right answer is JSON with `"ok":true` |
| timeouts or **500/504** in the log of the cron service, mails go out late | the hoster or the cron service stops calls after a few seconds, or the server is slow | a call keeps to its budget and finishes even when the caller gives up; if the hoster cuts the PHP process itself, Kasmin notices it with the next call and measures again (the budget becomes shorter); a task stopped this way goes on after at most 10 minutes (mails, imports) or an hour. *System status → Cron job: time budget* shows what was measured |
| system status: last run hours or days ago | the cron job is switched off or paused (some hosters pause it after errors or when the package changes) | switch it on again in the panel of the hoster; check the address with the browser once |
| "Not installed." (503) or the answer of another site | the address names another domain or subdomain than this installation (e.g. the old domain after a move) | use the domain under which Kasmin runs |
| the heartbeat is fine, but mails stay in the queue (before 0.48) | the PHP function `proc_open()` is switched off: the scheduler could not start its tasks | update to 0.48 or later: the tasks then run in the call itself; the system status says "Without proc_open() … in the call itself" |

To test it once, open the address in the browser: the answer must be JSON with `"ok":true`. The token is a password: do
not put it into tickets, screenshots or chats.

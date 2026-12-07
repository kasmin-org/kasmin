# Requirements, cron job and hosting without a command line

> **Minimum requirements (since 0.45)**
>
> | | Minimum | Recommended |
> |---|---|---|
> | **PHP** | 8.3 – also 8.4, 8.5 and 8.6 (8.6 is tested, still marked experimental) | the newest of these the hoster offers |
> | **Memory** (`memory_limit`) | **128 MB** – for every function (since 0.49 also the camp folder) | **256 MB** as room, asked for by the shipped `public/.user.ini` ([details](#256-mb-as-room-publicuserini)) |
> | **Time per request** (`max_execution_time`) | **30 seconds** | 60 seconds or more |
> | **Database** | **MariaDB 10.11** or **MySQL 8.4** or newer (since 0.46.2), with the storage engine **InnoDB** (tested automatically: MariaDB 11 and MySQL 8.4, every week also MariaDB 10.11) | the newest version the hoster offers |
> | **Cron job** | **mandatory**: every 5 minutes, as a command or as a web address | every minute |
> | **Browser** | **JavaScript** for the administration; in the portal and public forms for self-registration, e-mail fields and some field types ([details](#javascript)) | everything else in the portal and the public forms works without |
>
> The details, the PHP extensions and what each item is for: below. *Administration → System → System status* checks
> them on your server.

## Why 128 MB and 30 seconds are enough

The smallest packages of typical shared hosting give PHP **128 MB** of memory and **30 seconds** per request; larger
packages 256 MB or more. Some hosters fix the limit of the package, others let a script ask for more up to the limit of the
package; on a virtual or an own server you set it yourself. Kasmin is built for the smallest case: since 0.45 the CI job
*Webhoster limits* runs every heavy operation with 128 MB and 30 s and fails if one of them needs more (see
[CI](../development/ci.md#webhoster-limits-since-045)). Measured on the test runner (peak memory of the whole test process,
which also holds the framework and the test data – a real request needs less):

| Operation | Time | Peak memory |
|---|---:|---:|
| letters PDF: 40 letters with their invoices (the most at once) | 9 s | 61 MB |
| letters PDF in the background: one block of 40 letters with invoices (120 letters: 3 blocks, then joined) | 8 s per block | 62 MB |
| letters PDF in the background: one request with the time budget (two blocks of 40) | 17 s | 63 MB |
| package 20: letters PDF when the letter template and the invoice templates have different page settings – every letter and invoice a document of its own, so 15 per PDF (40 took 31 s) | about 12 s | +26 MB |
| package 20: the same with a Swiss payment part or Austrian slip on the invoices (made twice) – 10 per PDF (40 took 50 s) | about 13 s | +22 MB |
| package 20: one invoice PDF, or one refresh of the live preview of the editor | 0.7–1 s | +10 MB |
| package 20: letters PDF of 40 letters and their invoices with a logo of 1 MB in the letterhead (the logo is handed to DomPDF once, not 80 times) | about 7 s | +38 MB |
| camp folder: the page of one child | 0.6 s | 32 MB |
| camp folder in the background: one block of 30 children with safety sheets (300 children: 10 blocks, then joined) | 3 s per block | 49 MB |
| camp folder in the background: one request with the time budget (six blocks of 30) | 17 s | 49 MB |
| labels: 200 people | 1 s | 43 MB |
| attendance list of 400 participants as PDF | 4 s | 51 MB |
| participant list of 400 participants as PDF | 7 s | 79 MB |
| invoice run: 400 participants, 250 paying people (drafts) | 12 s | 31 MB |
| *Issue and send* of 250 invoices at once | 9 s | 56 MB |
| one run of the mail queue with invoice PDFs | 20 s (stops then, see below) | 50 MB |
| 10,000 bookings: journal as PDF (one part, see below) | 16 s | 74 MB |
| 10,000 bookings: report pack as PDF | 3 s | 48 MB |
| 10,000 bookings: journal as XLSX / JSON | 14 s / 9 s | 33 MB |
| import of 2,000 people (with three groups with rules, since 0.50) | 6 requests of about 23 s (20 s import, 3 s groups) | 46 MB |
| groups with rules of the people changed in one request (since 0.50) | at most 5 s, the rest by the cron job | 21 MB |
| numbers for 4,000 people | 10 s | 21 MB |
| groups with rules, 4,000 people (hourly run) | 4 s | 24 MB |
| daily backup (10,000 bookings) | 1 s | 24 MB |

**Why 256 MB are recommended anyway:** room for what grows with your organisation – large exports and reports of the
accounting ask PHP for 256 MB for their request where the hoster allows it – and for the next versions. **No function needs
them** (since 0.49; 0.48 needed them for the camp folder, which is now made in blocks of 30 children – see
[Lists → Camp folder](lists.md#up-to-30-children-at-once-more-in-the-background-since-049)). Below 128 MB the system status
warns; from 128 MB it is fine and recommends 256 MB until they are reached.

### How many participants fit into 128 MB

One limit grows with the size of an event: the **attendance list and the participant list as PDF** are made in one request,
and their memory grows with the number of participants (about 0.13 MB each, the participant list with all its columns being
the larger one). Measured in December 2026 with 128 MB, PHP 8.3 and MariaDB (test `CampOf400PeopleTest`, children in families,
the peak of the whole test process):

| Participants of the event | Participant list as PDF | Attendance list as PDF | within 128 MB? |
|---:|---:|---:|---|
| 400 | 82 MB | 52 MB | yes – tested in every full run of the CI |
| 700 | 120 MB | 65 MB | yes, only just |
| 800 | 132 MB | 70 MB | **no** – the participant list fails |

So with 128 MB these lists work **up to about 650 participants per event** (the measured limit of about 760, less about
10 % room); the invoice run, *Issue and send* and the mail queue of such an event stay within the limits as well (at 700
participants: 38, 75 and 54 MB). With **256 MB** (recommended, `public/.user.ini`) there is room for about twice as many.
For a larger event, choose fewer columns for the PDF or export the list as XLSX or CSV.

### 256 MB as room: public/.user.ini

**`public/.user.ini`** (part of every package since 0.48, in the folder of the entry script `index.php`) holds
`memory_limit = 256M`. Hosters that run PHP as **FastCGI / PHP-FPM** – almost all shared hosters, e.g. all-inkl.com – read
this file and use the value for every request of Kasmin. PHP keeps it for up to **5 minutes** (`user_ini.cache_ttl`): after
an installation or an update the limit may change only then. Where the file has no effect – with **`mod_php`** (PHP as a
module of Apache), when the hoster **fixes the value** (`php_admin_value`, a limit of the package, `ini_set()` switched off) or
when the package itself has less – **nothing is missing**: every function works with 128 MB, the system status only notes
*the server does not let Kasmin take more for large PDFs; that is fine*.

**Why the file stays (decided in 0.49):** since the camp folder is made in blocks, no function needs it any more. It stays
because it is harmless and still useful: it is only an upper limit (PHP takes memory as it needs it, not the 256 MB at once),
it gives room to the large exports and reports that ask for more where they may, and an update would not remove it anyway
(an update replaces the files of the package; a file that is no longer in it would stay as it is on the server). Every
**update replaces** the file: a change of your own is lost (it holds only this one value). If your server gives PHP more than
256 MB, the file lowers it to 256 MB – which is plenty for Kasmin; to keep more, set it in the panel of the hoster and remove
the line.

**Until 0.48** the camp folder was made in one piece and needed these 256 MB (from about 200 children also more than 30
seconds); without them its button was greyed out and REST answered `503`. Since 0.49 a camp folder of more than 30 children is
made in the background in blocks of 30, each block about 3 seconds and 50 MB of 128 on the test server: 300 children are
10 blocks, all within 128 MB and 30 seconds per request.

## Long tasks work in blocks

No request of Kasmin should run into the time limit of the hoster. A task that can take longer works in **blocks** for
about two thirds of `max_execution_time` – **20 seconds** at the usual 30, never more than 20 – and goes on with the next
request or the next run of the cron job. In a call of the cron job, all tasks share the **budget of the call** instead (since
0.48, measured at the hoster; [below](#one-call-one-time-budget-for-all-tasks-since-048)):

| Task | Block | Goes on with |
|---|---|---|
| import of people | 25 rows per transaction; about 400 rows per request | the import page (it asks for the next block itself and shows "1,250 of 2,000 rows imported"), `POST /imports/{number}/continue`, the cron job |
| numbers of an automatic field | 100 people per transaction | the next click or API call, the cron job |
| mail queue | up to 100 mails per run, stops when the budget of the call is used up | the next run of the cron job |
| bank import | stops after a line when the time is used up | the same file uploaded again (see [Bank reconciliation](bank-reconciliation.md)) |
| journal as PDF | a part has at most about 12,000 printed lines (about 3,000 bookings) | the next part, chosen on the reports page (*Part*) or with `?part=` |
| letters PDF and labels of letters (since 0.46) | 40 letters (labels: whole sheets of at most 200); another block only if it fits into the time and the memory left; joined into one file at the end | the page *To print* (it asks by itself every 5 seconds), `POST /letters/jobs/{number}/continue`, the cron job |
| camp folder of more than 30 children (since 0.49) | 30 children (pages); another block only if it fits into the time and the memory left; joined into one file at the end | the page *Lists* (it asks by itself every 5 seconds), `POST /camp-folder/jobs/{number}/continue`, the cron job |

**Example – import of 2,000 people:** about 47 ms per row → 5 requests of 20 s. With the import page open: done after about
two minutes. Page closed: the cron job imports for as long as the budget of a call lasts (25 s until it is measured) – with a
cron job every **5 minutes** the rest takes about 20 minutes, every **minute** about 4 minutes; a hoster that lets a call run
longer (the measured budget) needs fewer calls. The rows still to import wait in the import, encrypted,
and are deleted with the last block; a running import can be rolled back at any time (*Import → Imports*).

**Example – letters PDF:** a print of more than 40 letters is made in the background in blocks of 40 and joined into one file
(see [Letters](letters.md#2a-more-than-40-letters-in-the-background-since-046)). 120 letters with their invoices = **3 blocks of
40**, about 8 seconds each on the test server:

```text
click "Print all"      block 1 (8 s)                         "PDF is being made … (block 2 of 3)"
page open              every 5 s: blocks 2 and 3, joining    ready after about 30 seconds
page closed            the next run of the cron job:         blocks 2 and 3 (16 s of its budget), joining
                         every 5 minutes                     ready after about 5–10 minutes
                         every minute                        ready after about 1–2 minutes
```

A run makes as many blocks as fit into its budget (what the other tasks left of it) – two of 25 s on the test server; on a slower server (say 12 s per block) one
per run, then 120 letters take two runs: about **10 minutes** with a cron job every 5 minutes. The bell at the top of the
administration tells who started the PDF when it is ready. Each block stays far below the limits (8 s, 62 MB of 128). Until
0.45 you printed them yourself in parts of 40.

**Example – camp folder:** 300 children with safety sheets = **10 blocks of 30**, about 3 seconds each on the test server. The
click on *Make camp folder* makes six of them within its 20 seconds, the open lists page the other four with its next
question – ready after about 30 seconds; with the page closed the next run of the cron job finishes it. Each block stays far
below the limits (3 s, 49 MB of 128); see [Lists → Camp folder](lists.md#up-to-30-children-at-once-more-in-the-background-since-049).

## The cron job (required)

Kasmin needs **one cron job that runs every 5 minutes** (every minute also works and is faster). It is **mandatory** – see
[below](#without-a-cron-job-kasmin-does-not-work) what fails without it.

### Without a cron job Kasmin does not work

Kasmin does nothing by itself between two clicks: everything that has to happen later, regularly or in the background is done
by the cron job. Without it:

- **no mail leaves Kasmin** – not the login codes of the portal (nobody can log in who is not logged in already), not the
  confirmations of registrations, invoices, reminders, newsletters or the mails of automations; they all wait in the queue;
- **long work stops half way:** an import of people whose page was closed, letters PDFs of more than 40 letters, camp folders
  of more than 30 children, numbers of an automatic field for many people;
- **nothing happens on time:** registrations do not open or close by themselves (status of events), groups with rules stay as
  they are, automations and reminders do not run, replies and bounces are not fetched, webhooks are not delivered;
- **no daily backup**, no deletion of data whose time is up (retention), no booking of documents;
- **no automatic update** and no notice of a new version (GitHub is not asked).

The system status shows an error and administrators get the notification **"Cron job not configured"** after 15 minutes
without a call (see *Heartbeat* below).

### What it does: every task

Every call runs Kasmin's own runner once. It looks at the clock and starts what is due:

| Task | What for | When |
|---|---|---|
| `kasmin-release-check` | asks GitHub for new versions (one request; never while GitHub's limit is reached, [why](upgrading.md#checking-for-new-versions-since-0471)) | daily, a few minutes before the time of the automatic update (05:00: between 4:40 and 4:54, fixed per installation); a failure once more an hour later |
| `kasmin-auto-update` | the automatic update (when switched on), and finishing one that replaced the files | every call, when one is due (from its time of day – right after the check of GitHub) |
| `kasmin:mail:send` | sends the mail queue: login codes, confirmations, invoices with their PDFs, newsletters (up to 100 mails per call, within the budget) | every call |
| `kasmin:mail:fetch` | fetches replies and bounces from the mailbox (bad addresses are marked) | every 5 minutes |
| `kasmin:notifications:digest` | the daily summary of notifications by mail | daily at its time (7:00) |
| `kasmin:system:check` | system check: PHP version, the stored list of versions, cron job, debug mode, database version (system notifications) | hourly |
| `kasmin:backup` | the daily backup of the database (and the copy outside the server, if set up) | daily from 2:30 |
| `kasmin:groups:update` | groups with rules: who belongs to them now (changes count at once since 0.50; this run is for dates and the safety net) | hourly; at the next call when a request handed people over ([Groups](groups.md#when-groups-with-rules-are-recalculated)) |
| `kasmin:events:status` | status of events: registration opens, closes, the event ends | every call |
| `kasmin:book-documents` | books documents that are due (accounting) | daily from 3:15 |
| `kasmin:automations:run` | automations whose time has come (reminders before an event, …) | hourly |
| `kasmin:webhooks:deliver` | delivers the webhooks that wait | every call |
| `kasmin:continue` | long work in blocks: imports of people, numbers of automatic fields, letters PDFs and camp folders (0.49); deletes their files after 24 hours | every call, within the budget (at least one block) |
| `kasmin:privacy:retention` | deletes or anonymises data whose time of retention is up | daily from 3:30 |
| `kasmin:accounting:retention` | retention of accounting data and receipts | daily from 3:40 |
| `kasmin:person-fields:remind` | reminders of dates of custom fields (e.g. a certificate that expires) | daily from 6:45 |
| `kasmin:proxy:check` | the address list of Cloudflare (once a day; after a failure again an hour later) and the compiled proxy settings; at night whether the [proxy setting](#reverse-proxy) fits the requests of the last day | hourly; the check from 04:20 |

Every call also notes its time (the **heartbeat**). A daily or hourly task runs once at the first call after its time, so a
call that comes a few minutes late does no harm, and a task that waits for the next call (see below) loses nothing. Each task
runs at most once at a time (a call that comes while the one before still works on it skips it). If the hoster stops a call in
the middle, the lock of the task that was running is not removed; it ends by itself – after **10 minutes** for the mail queue
and the long work in blocks, after an hour for the other tasks of every call or hour, after a day for the backup, the
booking of documents and the retention of accounting data.

**Heartbeat:** the system status shows *Cron job: last run 3 minutes ago*; after **15 minutes** without a call, administrators
get the notification **"Cron job not configured"** and the system status shows an error, until the next call.

### One call: one time budget for all tasks (since 0.48)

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
  only these two run; the others wait until the upgrade is done ([system.md](system.md#the-change-to-utc-update-to-package-11)).
- **Within the budget:** the mail queue, the imports, the numbers and the PDFs in the background (letters, camp folders) work as long as the budget lasts and stop
  after the mail or the block in which it ran out; a block that has started is finished (an import block takes 1–2 s, a block
  of 40 letters about 8 s). That is what the 10 % of the measurement are for.

**Example (budget 29 s, every 5 minutes):** an import of 2,000 people with the page closed and 100 mails waiting. A call sends
mails for about 6 s, imports blocks of 25 people until the budget is used up (about 500 rows), and leaves the webhooks to the
next call. With the old 20 s per task the call took 40 s and the hoster stopped it at 30 s.

### How Kasmin measures the budget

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

### With or without `proc_open()`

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

### Web address or command line

| | Command line (crontab) | Web address (`/system/cron`) |
|---|---|---|
| needs | SSH or a cron job that runs commands | `KASMIN_HOOK_TOKEN` in `.env`; a cron job that calls web addresses |
| typical for | own or virtual server | shared web hosting without SSH (most hosters) |
| limits | those of PHP on the command line (often no time limit) | the request runs with the limits of the web server; each due task is started from it as its own PHP command – or, without the PHP function `proc_open()`, run in the request itself (since 0.48) |

Kasmin's tasks share the measured budget of a call in both ways, so either works. The difference is mostly what your hoster
offers.

**Command line** (`crontab -e` as the user that owns the Kasmin files):

```
*/5 * * * * cd /path/to/kasmin && php artisan schedule:run >> /dev/null 2>&1
```

**Docker:** not needed, the container runs the scheduler itself every minute.

**Web address:** set `KASMIN_HOOK_TOKEN` in `.env` (at least 32 random characters, for example from a password
manager) and create a cron job that calls this address every 5 minutes:

```
https://your-kasmin-domain.example/system/cron?token=YOUR_TOKEN
```

At all-inkl.com, for example: KAS → *Tools* → *Cronjobs* → *Neuen Cronjob anlegen*: protocol `https`, the URL above
(without `https://`), a description such as "Kasmin scheduler", every 5 minutes (`*/5` for the minute, `*` for hour, day,
month and weekday; some packages refuse "every minute"). The answer of the address is a short JSON text with `"ok":true`
and what the call did: `mode` (`processes` or `in_process`), `budget` and `source` (seconds and where they come from), `ran`,
`failed` and `deferred` (the tasks; deferred ones start the next call) and `probe` (whether it measures after the answer). Kasmin finishes a call even when the cron service stops waiting for the answer.

### Every 5 minutes or every minute

Every 5 minutes is enough for everything Kasmin does on its own. Every minute is faster where you wait for something:
mails (a login code arrives within a minute instead of up to five), long imports with the page closed (one block per
minute instead of per five minutes), and letters PDFs of more than 40 letters or camp folders of more than 30 children with the page closed. If your package allows it, choose
every minute; nothing runs twice.

### Typical errors

| Symptom | Cause | Fix |
|---|---|---|
| notification "Cron job not configured", the cron service shows **404 Not Found** | wrong or missing token, or `KASMIN_HOOK_TOKEN` is empty or shorter than 32 characters (then the address is switched off) | copy the token from `.env` into the address exactly (`?token=…`, no spaces); set one with at least 32 characters |
| the cron service shows **301/302** and "ok" never appears | the address starts with `http://` and the server redirects to `https://` (many cron services do not follow redirects, or lose the token on the way) | call `https://…` directly |
| the cron service shows **200**, but the answer is an HTML page (the login page) | the address is wrong (e.g. `/admin/system/cron` or a missing `/system/`), or a redirect leads to the login | use exactly `https://<domain>/system/cron?token=…`; the right answer is JSON with `"ok":true` |
| timeouts or **500/504** in the log of the cron service, mails go out late | the hoster or the cron service stops calls after a few seconds, or the server is slow | a call keeps to its budget and finishes even when the caller gives up; if the hoster cuts the PHP process itself, Kasmin notices it with the next call and measures again (the budget becomes shorter); a task stopped this way goes on after at most 10 minutes (mails, imports) or an hour. *System status → Cron job: time budget* shows what was measured |
| system status: last run hours or days ago | the cron job is switched off or paused (some hosters pause it after errors or when the package changes) | switch it on again in the panel of the hoster; check the address with the browser once |
| "Not installed." (503) or the answer of another site | the address names another domain or subdomain than this installation (e.g. the old domain after a move) | use the domain under which Kasmin runs |
| the heartbeat is fine, but mails stay in the queue (before 0.48) | the PHP function `proc_open()` is switched off: the scheduler could not start its tasks | update to 0.48 or later: the tasks then run in the call itself; the system status says "Without proc_open() … in the call itself" |

To test it once, open the address in the browser: the answer must be JSON with `"ok":true`. The token is a password: do
not put it into tickets, screenshots or chats.

## JavaScript

The administration (`/admin`) needs **JavaScript** in the browser: it is built with Filament and Livewire, its buttons,
forms and lists work through it. Without JavaScript every page of the administration – and the login when it comes from
there – is covered by a notice "Please switch on JavaScript" instead of buttons that do nothing. The **portal** for legal
guardians and participants and the **public forms** work mostly without JavaScript; on the login page they only get a hint.

**Exceptions – these parts of the portal and the public forms need JavaScript** (decided in 0.48, review 0.45 / 2B: documented
instead of built a second time without it):

| What | Why | Without JavaScript |
|---|---|---|
| **self-registration** and every public form or portal form with an **e-mail field** | a small calculation in the browser against spam (proof of work, [Registration](registration.md)) | the form cannot be sent while the protection is switched on (`KASMIN_PROOF_OF_WORK=false` switches it off) |
| fields of the kind **None / text** (e.g. allergies: "None" or a description) | the text box appears only when the text is chosen | the text that was typed is lost |
| fields of the kind **Person** with the choice **Another person** | the field for the name of the other person appears only with this choice | the name field stays hidden; the name cannot be given |

Everything else – logging in with a code, the overview, invoices, the other forms – works without JavaScript.

## What the server must offer

*Administration → System → System status* lists every item below with a tick or a cross (*Show every item*), so you can compare your hosting with it.

| What | Needed for |
|---|---|
| PHP 8.3 or newer (8.3–8.6) | see the README for the versions that are supported |
| **MariaDB 10.11** or **MySQL 8.4** or newer ([why](#database-versions-since-0462)) | the data. The installers refuse an older server; an existing installation gets a red error and a notification in the system status |
| one database – **best a database of its own**; a database shared with other applications works too (since 0.66) | the prefix of the tables (`kasmin_`, proposed by the installers) keeps Kasmin's tables apart; backups and restores touch only them – [Database](database.md) |
| MariaDB or MySQL with the storage engine **InnoDB** | the data. InnoDB is the standard of both; Kasmin needs its transactions, row locks and foreign keys. The installers refuse a server without InnoDB, and the system status reports tables that are not InnoDB (see [System → InnoDB](system.md#innodb-the-storage-engine-of-the-tables)) |
| **128 MB** memory for PHP (`memory_limit`), **256 MB recommended** | enough for every page and every heavy operation (see [above](#why-128-mb-and-30-seconds-are-enough)); since 0.49 without exception – the camp folder is made in blocks. The shipped `public/.user.ini` asks for 256 MB as room ([details](#256-mb-as-room-publicuserini)). |
| **30 seconds** per request (`max_execution_time`) | long tasks work in blocks of 20 seconds; the cron job measures how long a call may run ([above](#how-kasmin-measures-the-budget)) |
| a cron job, every minute or every 5 minutes (**mandatory**) | mail queue, reminders, automations, backups, automatic updates, long tasks in blocks ([above](#the-cron-job-required)) |
| JavaScript in the browser of administrators | the administration ([above](#javascript)) |
| any time zone of the server, PHP or database | nothing: Kasmin works in UTC on every connection and stores times in UTC (package 11); times are shown in the time zone of the settings ([System → Time zone](system.md#time-zone)) |

Required PHP extensions:

| Extension | Needed for |
|---|---|
| `pdo_mysql` | database (MySQL, MariaDB) |
| `intl` | dates, numbers and amounts in German and English |
| `mbstring` | texts with umlauts and other characters |
| `openssl` | encryption of confidential data, mail over TLS, backups |
| `zip` | updates, export as XLSX, upload of several files |
| `gd` | QR code on invoices, pictures |
| `bcmath` | exact amounts of money |
| `fileinfo` | checks what an uploaded file really is |
| `xml`, `dom` | PDFs (invoices, lists, camp folder), files of banks |
| `xmlreader` | import from Excel files |
| `iconv` | mails and files in other character sets |
| `zlib` | compressed backups |
| `tokenizer`, `ctype`, `json` | needed by the framework |

Recommended (Kasmin works without them, with the limits named):

| Item | Without it |
|---|---|
| extension `curl` | the search for new versions, the backup copy outside the server and webhooks may not work |
| extension `sodium` | the key of the installation can only be shown, not downloaded as an encrypted file ([Saving the key](system.md#saving-the-key)); part of PHP since 7.2, almost every hoster has it |
| function `proc_open()` | the cron job starts every task as its own PHP command, with fresh memory for each – with the command line as with the web address; without it (since 0.48) all tasks run one after the other in the call itself, within the shared budget ([details](#with-or-without-proc_open)) |
| function `set_time_limit()` | a long upgrade or a big import can run into the time limit of the server |
| function `dns_get_record()` | the DNS records for mail (SPF, DKIM, DMARC) cannot be checked |

Folders Kasmin must be able to write to: `storage/` (uploads, backups, logs, sessions) and `bootstrap/cache/`.

If your hoster asks what is installed: *Administration → System → System status → PHP configuration (phpinfo)* shows the versions, extensions and limits of
the server. Only administrators see it, every view is recorded in the log, and the keys and passwords of the installation are left out.

# Hosting without a command line

Many web hosting packages offer no SSH access and run cron jobs only as HTTP calls. Kasmin therefore offers
protected HTTP hooks. They are **disabled** unless `KASMIN_HOOK_TOKEN` is set in `.env` (at least 32 random
characters). The token is sent as `Authorization: Bearer <token>`; services that cannot send headers may use
`?token=<token>` (cron only).

| Hook | Purpose |
|---|---|
| `POST /system/hooks/upgrade` | Runs the upgrade (`kasmin:upgrade`, with backup) – call it after uploading a new release |
| `POST /system/hooks/update` | The installation updates itself, like *Update* on the system page: downloads and verifies the release, backs up, replaces the files. `version=1.2.3` names the version, without it the latest one; it always asks GitHub for the list (counted; since 0.47.2 every call, before at most once a minute – a release published a minute ago is found), not while GitHub's limit is reached: then the list of the last check is used and the answer says so in `github` – since 0.48 also every other failed check (HTTP error, no answer, an answer that is no list; [details](upgrading.md#checking-for-new-versions-since-0471)). The answer (JSON) holds `finish`: call this address next, it updates the database with the new files. `updated: false` means there was nothing newer. Not in Docker. |
| `GET or POST /system/cron` | Runs the scheduler once (mail queue, automations, reminders, long tasks in blocks) – call it every 5 minutes or every minute from the hosting's cron job function ([The cron job](#the-cron-job-required)) |
| `POST /system/hooks/demo` | Demo instances only (`APP_ENV=demo`): installs Kasmin with fictitious demo data if the database is empty |

Use HTTPS only. A wrong or missing token answers "404 Not Found", so the hooks cannot be discovered.


### Database versions (since 0.46.2)

Kasmin supports **MariaDB from 10.11** and **MySQL from 8.4**. These are the oldest versions that still receive security
updates from their makers (MariaDB 10.6 and MySQL 8.0 no longer do), and the oldest the CI tests: every change runs
against MariaDB 11 and MySQL 8.4, the weekly run also against MariaDB 10.11.

Older servers do not only miss security updates, they also store data differently. The case that made us set the
minimum: before **MariaDB 10.10** the server option `explicit_defaults_for_timestamp` is off by default. Then the first
time column of a new table (type `TIMESTAMP`) silently gets *"set to now on every change of the row"*. In Kasmin eight
columns were affected – for example the time of registration of a participation, which decides the order of the waiting
list: whenever anything of a participation changed (a status, a note), the child moved to the end of the list. A login
link got a new expiry with every wrong code.

What Kasmin does about it:

- **Every connection** to MariaDB or MySQL sets `explicit_defaults_for_timestamp = 1` for itself, so tables are created
  the same way on every server – also where a hoster has switched the option off.
- **The update to 0.46.2 repairs** the eight columns where they were created with the old behaviour (it reads the
  definition of each column first and changes only those that need it; on a healthy server it changes nothing).
- **A new installation** on an older server is refused with a clear message: by the set-up script `kasmin-setup.php`,
  by `/install`, by `php artisan kasmin:install`, and `php artisan kasmin:requirements` fails.
- **An existing installation** on an older server keeps working. The system status shows a red **error** *Version of the
  database server* with the message below (since 0.47.2; a yellow warning before – but such a server gets no security
  updates, and neither does Kasmin there, see below), and the administrators get a **system notification** with the same
  text: at the bell, and by mail once. It is resolved by itself at the next hourly check after the database has moved to a
  newer server. Ask your hoster to move the database to a
  newer server (most offer MariaDB 10.11 or 11.x); a backup made by Kasmin can be restored there
  ([Upgrading → Restoring a backup](upgrading.md)).
  **Updates stop there:** the self-update checks the database server a newer version needs (its `requirements.json`;
  without one, what the installed version needs – a newer one never needs less) and refuses to start – the list of checks
  shows e.g. *MariaDB 10.6.28 >= 10.11* as not met – until the database is on a newer server. The update to 0.46.2 itself
  still runs (the version before does not know the check).

**The message for the hoster (since 0.47.1).** Only the hoster can solve this, so Kasmin says it in a way you can forward
as it is – the update page shows it in a red box instead of the button *Update to … now* (good for a screenshot), the system
status and the system notification (since 0.47.2) show the same text, and an automatic update that is refused mails it to the administrators:

```text
The update is not possible: the database server is too old

The database server is too old for new versions of Kasmin. Database server: MariaDB 10.6.28. Needed: at least
MariaDB 10.11 or MySQL 8.4. Why: MariaDB 10.6 no longer receives security updates from its makers – security holes
found in it stay open, and newer versions of Kasmin are not tested with it. In addition, MariaDB before 10.10 has a
known error with time stamps: it sets some time columns to the current time by itself on every change of a row, which
mixes up waiting lists and makes login links invalid. What to do: this cannot be solved in Kasmin, nor by its
administrators. The hoster (the operator of the web space) has to upgrade the database server or offer a newer
database – MariaDB 10.11 or newer, or MySQL 8.4 or newer; the data are then moved with a backup of Kasmin. Please
forward this message or a screenshot of it to your hoster. Until then the self-update installs no newer version of
Kasmin, also no security patch; this installation keeps working as it is.
```

The sentence about time stamps appears only for MariaDB before 10.10 (MySQL 8.0 does not have this error); the minimum is
the one of the version to install. In German installations the text is German.

Example: a hoster with MariaDB 10.6.28 → the set-up script stops with *The database server is MariaDB 10.6.28. Kasmin
needs MariaDB 10.11 or MySQL 8.4 or newer …*; with MariaDB 10.11.9 or MySQL 8.4.3 the installation goes ahead.

| Server | Supported | Note |
|---|---|---|
| MariaDB 10.6, 10.10 and older | no | no security updates (10.6: since 2026); time columns as described above |
| MariaDB 10.11, 11.4, 11.8 and newer | yes | 10.11 is the oldest long-term version still maintained |
| MySQL 8.0 and older | no | no security updates since April 2026 |
| MySQL 8.4 and newer | yes | 8.4 is the current long-term version |

## The folder of the domain (public/)

Kasmin consists of the folder `public/` – the only one the web server may deliver from – and everything next to it:
the configuration `.env` (the key of the installation and the password of the database), `storage/` (logs, backups,
uploaded receipts, imports), `vendor/` and the code. Since package 02f the **domain points to the folder of Kasmin**, and
its `.htaccess` passes every request **internally** to `public/` – never with a redirect, so no address contains `/public`:

```
kasmin/                     ← the domain points HERE (the set-up script was uploaded here)
├── .htaccess               passes /install, /admin … internally to public/, refuses everything else
├── .env                    never public: key of the installation, database password
├── storage/                never public: logs, backups, uploads
├── vendor/, app/, config/ …
└── public/                 what the web server delivers
    └── index.php

https://kasmin.example.org/install   →   kasmin/public/index.php   (the address stays /install)
https://kasmin.example.org/.env      →   403 Forbidden
https://kasmin.example.org/storage/… →   passed to public/storage/… – not the folder kasmin/storage/
```

**Experts: the domain on `public/`.** Pointing the domain to `kasmin/public/` instead works just as well and is the way for
web servers that ignore `.htaccess` files (nginx): then the web server cannot reach anything else at all. The addresses are
the same, `APP_URL` stays without `/public`. Install as usual (the script into the empty folder `kasmin/`), then change the
folder of the domain to `kasmin/public/`.

Since 0.46.2 Kasmin protects the folder for Apache (the web server of most shared hosting):

- `kasmin/.htaccess` passes every request to `public/` and refuses hidden files such as `.env` – nothing outside
  `public/` is delivered. Files that exist in `kasmin/.well-known/`
  (hosters put the challenge for renewing the HTTPS certificate there) are delivered as they are. Without the Apache module
  `mod_rewrite` (which Kasmin needs anyway) the file refuses everything (Apache 2.4, and since 0.46.3 also the old Apache
  2.2) – also when the domain points to `public/` and the hoster reads the `.htaccess` files of the folders above it.
  If the folder held a `.htaccess` of the hoster before (e.g. `AddHandler php83-cgi .php` for the PHP version), the set-up
  script keeps its lines **below** Kasmin's rules and leaves out the line `kasmin-managed` (since 02f), so that no update
  replaces the file. Since 0.52.1 its `Rewrite…` lines become comments (`# switched off by kasmin-setup.php: …`): a rule left
  over from a CMS that delivers existing files as they are would otherwise deliver `.env`, and `RewriteEngine Off` or
  `RewriteBase` would switch Kasmin's rules off. Other lines (PHP version, headers) work as before. A redirect to `https://`
  of the old file no longer applies – set it in the panel of your hoster (most offer *force HTTPS*).

  ```text
  before (0.52.0)                     since 0.52.1
  ---------------------------------   ------------------------------------------------
  old lines (RewriteRule ^ - [L])     Kasmin's rules: .env → 403, everything → public/
  Kasmin's rules                      old lines, Rewrite… as comments
  GET /.env → 200 (delivered)         GET /.env → 403
  ```

- `.htaccess` files with *deny everything* in `app/`, `bootstrap/`, `config/`, `database/`, `docker/`, `docs/`,
  `installer/`, `lang/`, `resources/`, `routes/`, `storage/` and `vendor/` – with `Require all denied` (Apache 2.4),
  `Deny from all` (Apache 2.2) and, since 0.46.3, a rewrite rule that refuses everything (for OpenLiteSpeed, see below).
  Whenever a new version arrives, Kasmin writes missing ones itself (also into `vendor/`, which Composer creates) and
  replaces its own older ones – those with the line `kasmin-managed`, and those of 0.46.2. A file without that line is
  never changed: if your hoster needs lines of its own in `kasmin/.htaccess` (e.g. the PHP version), remove the line and
  neither the update nor Kasmin touches the file. If a folder cannot be written, Kasmin skips it without an error; the
  check of the system status below still shows what is delivered.
- **LiteSpeed and OpenLiteSpeed** (many shared hosters, CyberPanel): LiteSpeed reads `.htaccess` files like Apache.
  **OpenLiteSpeed** reads only the rewrite rules of `.htaccess` files, and only when *Auto Load from .htaccess* is switched
  on for the site (CyberPanel switches it on). Then `kasmin/.htaccess` works as described, and the files in the other
  folders refuse everything with their rewrite rule. Tested with OpenLiteSpeed 1.9: with the option switched off, `.env`
  and `storage/` were delivered – then the domain must point to `public/`.
- **nginx ignores `.htaccess` files** (and Apache with `AllowOverride None`). There the domain must point to `public/`; the
  configuration for nginx and what the set-up script says on such a server are in
  [Common installation problems](installation-problems.md#servers-that-ignore-htaccess-nginx).

**The system status checks it** (*Files outside public/*): about once an hour Kasmin asks its own address for
`/.env`, `/composer.json`, `/vendor/composer/installed.json` and a test file it puts into `storage/` for the moment. If one
of them comes back – also after a redirect of the server itself, e.g. from `http://` to `https://` or to `www.` (since
0.46.3; a redirect to another host is not followed) – the status shows an **error** and the administrators get a notification: *The web server delivers
files that must never be public: /.env, /storage/… It ignores the .htaccess files of Kasmin (for example nginx …)* – since
02f with what to do and a link to [Common installation problems](installation-problems.md#servers-that-ignore-htaccess-nginx).
Then point the domain to `public/` at once (or add the rules for nginx) and, because the key and
the database password may have been read, create a new database password at your hoster (and put it into `.env`). The
check is skipped in the official Docker image (it serves `public/` only) and for an address on the server itself
(`localhost`); if the address cannot be reached from the server, nothing is shown.

## Reverse proxies and Cloudflare

<a id="reverse-proxy"></a>

A **reverse proxy** takes the requests of the browsers and passes them on to Kasmin: a web server of your own in front of it
(nginx, Apache, Caddy, Traefik, HAProxy), the front server of a hoster, or **Cloudflare** (since 02g also in front of kasmin.org
and the demos). Kasmin then sees every connection coming from the proxy, not from the visitor. Without a setting this has
consequences (complete configurations of every kind, step by step: [Proxy configurations](proxies.md)):

- **Limits per address** count for all visitors together: sending login codes (5 per minute), entering codes and opening login
  links (10 per minute each), public forms and registrations (5 per minute), the installer, the second factor, the REST API
  without a token. Behind Cloudflare a whole region shares one or a few servers of Cloudflare – one visitor who types a wrong
  code ten times blocks the others.
- The **audit log**, the mail about every login of an administrator and the sessions show the address of the proxy.
- Behind a proxy that provides HTTPS, Kasmin sees `http`: addresses in pages may start with `http://`.

The proxy tells Kasmin the real values in **headers**. Kasmin may only believe them when the request really comes from the
proxy – anybody else could send the same headers and claim any address:

```
 browser 203.0.113.7 ──► Cloudflare 173.245.48.10 ──► Kasmin
                          sends CF-Connecting-IP: 203.0.113.7
                                X-Forwarded-Proto: https

 Kasmin sees a connection from 173.245.48.10
   ├─ setting "Cloudflare" and 173.245.48.10 in the list of Cloudflare → visitor 203.0.113.7, https
   └─ otherwise                                                       → visitor 173.245.48.10, http

 attacker 198.51.100.9 ──────────────────────────────► Kasmin   (directly, with CF-Connecting-IP: 10.0.0.1)
   198.51.100.9 is no address of Cloudflare                       → the header is ignored: visitor 198.51.100.9
```

### The setting

*Administration → Global settings → Proxy* (administrators; a warning links straight to it):

1. **Running behind a proxy?** – off: Kasmin trusts no header (only `KASMIN_TRUSTED_PROXIES`, [below](#kasmin_trusted_proxies-and-the-setting)).
2. **Kind of proxy** (searchable): Cloudflare, nginx, Apache (mod_proxy), Caddy, Traefik, HAProxy, Other reverse proxy. Below
   the choice a short text says which headers Kasmin then trusts, what the proxy must send, and links here.
3. **Addresses of the proxy** – for every kind except Cloudflare: the IP addresses or ranges (CIDR) the proxy connects from,
   separated by commas, e.g. `127.0.0.1` (the proxy runs on the same server), `10.0.0.5, 10.0.0.6` or `172.16.0.0/12` (a Docker
   network). At most 50 entries; a range wider than `/8` (IPv4) or `/16` (IPv6) is refused – it would trust the headers of
   nearly anybody. For Cloudflare Kasmin uses the list of Cloudflare ([below](#the-address-list-of-cloudflare)).

Every change is written to the **audit log** (category System, action `settings.proxy_changed`) with the old and the new values.
The setting is **not available in the REST API and MCP** (answer 422 "changed only in the admin interface", like the public
address): a wrong value would let anybody claim any address.

### Which headers each kind sends

Kasmin trusts exactly the headers the proxy sends **by itself** (or with the line given), and only from its addresses:

| Kind | Kasmin trusts | What the proxy must do |
|---|---|---|
| Cloudflare | `CF-Connecting-IP` (address), `X-Forwarded-Proto` | nothing – Cloudflare sets both and overwrites what the browser sent. SSL/TLS mode "Full (strict)" |
| nginx | `X-Forwarded-For` (or `X-Real-IP` without it), `X-Forwarded-Proto` | nginx sends **none** by itself: the `proxy_set_header` lines below |
| Apache (mod_proxy) | `X-Forwarded-For`, `X-Forwarded-Host`, `X-Forwarded-Proto` | mod_proxy sends `X-Forwarded-For`, `-Host` and `-Server` (Kasmin needs no `-Server`), but **not** the scheme: `RequestHeader set X-Forwarded-Proto "https"` |
| Caddy | `X-Forwarded-For`, `X-Forwarded-Proto`, `X-Forwarded-Host` | nothing – `reverse_proxy` sends them |
| Traefik | `X-Forwarded-For`, `X-Forwarded-Proto`, `X-Forwarded-Host` | nothing – Traefik sends them |
| HAProxy | `X-Forwarded-For`, `X-Forwarded-Proto` | `option forwardfor`; for the scheme `http-request set-header X-Forwarded-Proto https if { ssl_fc }`. The **PROXY protocol** (`send-proxy`) is **not supported** |
| Other reverse proxy | `X-Forwarded-For`, `X-Forwarded-Proto`, `X-Forwarded-Host`, `X-Forwarded-Port` | set these headers itself and replace what the browser sent |

The standard header `Forwarded` (RFC 7239) is not read. Examples (Kasmin listens on `127.0.0.1:8080`, the proxy provides HTTPS):

```
# nginx – in the server block of the site
location / {
    proxy_pass http://127.0.0.1:8080;
    proxy_set_header Host              $host;
    proxy_set_header X-Real-IP         $remote_addr;
    proxy_set_header X-Forwarded-For   $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto $scheme;
}
```

```
# Apache (mod_proxy, mod_proxy_http, mod_headers) – in the <VirtualHost *:443>
ProxyPreserveHost On
ProxyPass        / http://127.0.0.1:8080/
ProxyPassReverse / http://127.0.0.1:8080/
RequestHeader set X-Forwarded-Proto "https"
```

```
# Caddy (Caddyfile)
camp.example.org {
    reverse_proxy 127.0.0.1:8080
}
```

```
# HAProxy
frontend web
    bind :443 ssl crt /etc/haproxy/camp.pem
    default_backend kasmin
backend kasmin
    option forwardfor
    http-request set-header X-Forwarded-Proto https if { ssl_fc }
    server kasmin 127.0.0.1:8080
```

Traefik needs nothing for Kasmin; the setting gets the address of the Traefik container or its Docker network.

### How Kasmin reads the headers

- **Only from the addresses of the proxy.** From any other address every forwarded header is ignored – also a correct-looking
  one. A request directly to the server (past the proxy) is counted with its own address.
- **`X-Forwarded-For`** is read from the right: addresses of the proxy are skipped, the first other one is the visitor. What the
  browser put in front itself is never used:

  ```
  browser sends     X-Forwarded-For: 198.51.100.1          (made up)
  nginx (127.0.0.1) X-Forwarded-For: 198.51.100.1, 203.0.113.7
  Kasmin            from the right: 203.0.113.7 is not the proxy → visitor 203.0.113.7
  ```

- **nginx:** without `X-Forwarded-For`, `X-Real-IP` counts. With both, they must name the same visitor (`X-Real-IP` = the
  last address in `X-Forwarded-For`, as with the lines below); otherwise one of them came from the browser past a proxy that
  sets only the other, and the address of the connection counts.
- **Cloudflare:** `CF-Connecting-IP` is the visitor (it replaces `X-Forwarded-For`, which Cloudflare passes on with what the
  browser sent). Without it, the address of the connection counts.
- **Scheme, host and port with several values** (Apache *appends* to what the browser sent): the **last** value counts – the
  one the nearest proxy added. `X-Forwarded-Proto: http, https` from Apache means `https`.

### KASMIN_TRUSTED_PROXIES and the setting

The environment variable `KASMIN_TRUSTED_PROXIES` (comma-separated, for the [container](docker.md#behind-a-reverse-proxy) or a
server of your own) works as before and is **combined** with the setting:

| Setting | `KASMIN_TRUSTED_PROXIES` | Trusted addresses | Trusted headers |
|---|---|---|---|
| off | empty | none | none |
| off | `10.0.0.5` | 10.0.0.5 | every `X-Forwarded-*` (For, Host, Port, Proto, Prefix, AWS ELB) – as before 02g |
| nginx, `127.0.0.1` | empty | 127.0.0.1 | those of nginx |
| nginx, `127.0.0.1` | `10.0.0.5` | 127.0.0.1 **and** 10.0.0.5 | those of nginx (also from 10.0.0.5) |
| Cloudflare | empty | the list of Cloudflare | those of Cloudflare |
| Cloudflare | `172.18.0.2` | the list of Cloudflare **and** 172.18.0.2 | those of Cloudflare (also from 172.18.0.2) |

So the setting decides the **headers**, the variable only adds **addresses**. The variable also takes wider ranges (up to
`0.0.0.0/0`, which trusts everybody – never on a server reachable from the internet) and `PRIVATE_SUBNETS` (every private
range); entries that are no addresses are ignored and named in the system status (warning).

**Cloudflare in front of a proxy of your own** (Cloudflare → nginx or Traefik → Kasmin) – two ways (a complete nginx configuration
for both: [Proxy configurations → Cloudflare → own nginx → Kasmin](proxies.md#cloudflare--own-nginx--kasmin)):

- Choose **Cloudflare** and put the address of your own proxy into `KASMIN_TRUSTED_PROXIES`: it passes `CF-Connecting-IP`
  on unchanged and adds the address it got the request from to `X-Forwarded-For` (Traefik and Caddy do; nginx with
  `$proxy_add_x_forwarded_for` – or, with `real_ip` in nginx, with `$realip_remote_addr`). Kasmin takes `CF-Connecting-IP` only when that address is one of Cloudflare's; a request that
  reaches your proxy past Cloudflare counts with the address of your proxy. Better still, let only Cloudflare reach your proxy
  (firewall: only the [ranges of Cloudflare](https://www.cloudflare.com/ips/)).
- Let your proxy find the visitor (nginx: `set_real_ip_from` with the ranges of Cloudflare and `real_ip_header
  CF-Connecting-IP`; it then sends the visitor in `X-Real-IP` and `X-Forwarded-For`) and choose that proxy in the setting.

### The address list of Cloudflare

The ranges of Cloudflare are **not part of Kasmin**; they change now and then. The cron job (task `kasmin:proxy:check`, every
hour) asks `https://api.cloudflare.com/client/v4/ips` for them:

- **once a day** (when the stored list is older than 20 hours), and **at once** when an administrator chooses Cloudflare and the
  list is missing or older than a day (the page says whether it worked);
- the answer is **checked**: only IPv4 and IPv6 ranges with a prefix, none wider than `/8` or `/16`, none that overlaps an
  internal range (`10.0.0.0/8`, `192.168.0.0/16`, `fc00::/7` and the other private, loopback and reserved ones), at least one
  IPv4 range, at most 200, at most 64 KB and without a redirect (since 0.52.1) – anything else refuses the whole answer;
- it is stored in the database with its time (system status: *Cloudflare: 22 address ranges from 03.12.2026*);
- a **failed** request keeps the last list; the next try comes an hour later (Cloudflare chosen) or six hours later (not
  chosen). After **3 days** without a new list the system status warns, and with Cloudflare chosen the administrators get a
  notification. New ranges of Cloudflare are not trusted until then;
- **without any list** Kasmin trusts no header of Cloudflare: every visitor counts with the address of the Cloudflare server.
  The system status says so (warning).

The list is fetched also when Cloudflare is not chosen – it is needed for the check below. That is one request a day to
Cloudflare, which sees the address of the server (as GitHub does for the [check for new versions](upgrading.md#checking-for-new-versions-since-0471)).
The server must reach `api.cloudflare.com` over HTTPS.

### Does the setting fit? The checks

Not on every request. Once a night (from 04:20) the cron job compares the addresses Kasmin recorded during the last day – the
audit log and, with sessions in the database, the sessions – with the list of Cloudflare; and the **login of an administrator**
checks the address of its own request at once.

| Situation | Warning | Fixed when |
|---|---|---|
| requests come from Cloudflare, the setting is not "Cloudflare" (also nginx without the real address) | **Requests come through Cloudflare** – limits count for many visitors together, the audit log shows Cloudflare | Cloudflare is chosen (at once on saving), or no address of Cloudflare was recorded for a day |
| setting "Cloudflare"; during the last day requests came **directly** from outside, but **none through Cloudflare** (since package 16) | **Requests come directly instead of through Cloudflare – is the website no longer behind Cloudflare?** – headers of Cloudflare are trusted needlessly, or the server is reachable past Cloudflare | a request or the login of an administrator through Cloudflare, a day without direct requests, or another kind chosen |
| setting "Cloudflare", list missing or older than 3 days | **No address list of Cloudflare** / **Address list of Cloudflare outdated** | a new list is fetched, or another kind chosen |

A warning is a **system notification** (mailed **once** to the administrators, [system notifications](system.md#system-notifications)),
a **yellow notice on every page** of the admin interface for administrators (on the dashboard only while the notification is not
shown there as a card already) and a line in the [system status](system.md#system-status) – from the moment it is found until
it is fixed, with the button *Open the proxy settings*. It resolves itself.

**Through Cloudflare or directly (since package 16).** Until package 16 a day without any request through Cloudflare was a
warning (*No request through Cloudflare*). But Kasmin is often used seldom – a club's installation may see no visitor for days –,
so no request at all is no fault any more. Instead Kasmin notes two things, each without the database: the time of a small file
next to the compiled settings, touched at most once an hour:

- **through Cloudflare** (`kasmin-proxy.php.cloudflare`): a request from an address of Cloudflare whose `CF-Connecting-IP` was
  taken;
- **directly** (`kasmin-proxy.php.direct`): a request **not** through Cloudflare from an address that is **not local** – not
  loopback (`127.0.0.1`, `::1`), not a private network (`10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`, `fc00::/7`), not
  link-local, not the shared space of providers (`100.64.0.0/10`), not the address of the server itself. Behind a proxy of
  `KASMIN_TRUSTED_PROXIES` the address that proxy saw counts (the last one it added to `X-Forwarded-For`). And the request must
  name the **host of the installation** (of the public address or of `APP_URL`, e.g. `camp.example.org`; behind a proxy of
  `KASMIN_TRUSTED_PROXIES` also its last `X-Forwarded-Host`): robots that scan the internet call every address of a server and
  name that address (`198.51.100.7`) or another name as the host – they would warn an installation that nobody uses every
  night, although nothing is wrong. Kasmin's own check of its address (*Files outside public/*, user agent
  `kasmin-self-check`) never counts as direct either: at a webhoster it may leave through another address than the one of the
  server and come back past Cloudflare. Through Cloudflare it does count – it shows that the address still leads there.

**The cron job never counts** – neither through Cloudflare nor directly: calls of `/system/cron`, of the hooks
(`/system/hooks/…`) and of the second step of the self-update are left out, because a cron service often calls the address of
the server past Cloudflare on purpose (for the [longer budget](#behind-cloudflare-100-seconds)). The night decides:

```
 Cloudflare chosen, during the last day (or since the setting was changed, if that is later):

 through Cloudflare   directly   result
 yes                  no         ok – an open warning resolves
 yes                  yes        ok, and a quiet hint in the system status: "Reachable past Cloudflare" (no notification)
 no                   no         no warning – nobody used Kasmin
 no                   yes        warning "Requests come directly instead of through Cloudflare –
                                 is the website no longer behind Cloudflare?"
```

Example: the DNS record of `camp.example.org` was switched from *proxied* (orange cloud) to *DNS only* (grey cloud). From then
on browsers connect to the server directly, from their own addresses (e.g. `198.51.100.23`); no request comes through
Cloudflare. The next night Kasmin warns. Either switch the record back to *proxied*, or – if the site is meant to run without
Cloudflare now – switch the proxy setting off: otherwise Kasmin would believe `CF-Connecting-IP` from anybody who sends it from
an address of Cloudflare. The hint *Reachable past Cloudflare* (both kinds) is no fault: a visitor who knows the address of the
server reaches it without the protection and the cache of Cloudflare. If you do not want that, let only the
[ranges of Cloudflare](https://www.cloudflare.com/ips/) through the firewall of the server.

### Cost per request

The settings are needed on every request, before anything else. Kasmin compiles them into a small PHP file,
`storage/framework/kasmin-proxy.php` (kind, addresses, the list of Cloudflare), which PHP keeps in OPcache. It is written again
when the settings are saved, when a new list of Cloudflare comes, and every hour by the cron job (e.g. after a restored
backup). Measured on the PHP of the Docker image (20,000 runs, 22 ranges of Cloudflare): reading the file **0.03 ms**, the same
query of the settings in SQLite **0.06 ms** – with MariaDB on another server usually 0.1–0.5 ms. Without the file (not
writable, or before the installation) every request asks the database once instead.

### Behind Cloudflare: 100 seconds

Cloudflare ends a request that has had no answer after **100 seconds** (error 524). Pages of Kasmin answer within 30 seconds.
The **cron job by its web address** runs its tasks before it answers, within its [budget](#one-call-one-time-budget-for-all-tasks-since-048)
– up to 240 seconds where the hoster does not stop it. Kasmin adapts by itself: a call that comes **through Cloudflare** (from an
address of its list, or with Cloudflare chosen through your own proxy) gets **at most 90 seconds** (100 minus 10 %, like a
measured stop of a hoster); its answer says `"source":"proxy"`. The [measurement of the budget](#how-kasmin-measures-the-budget)
waits after the answer and is not affected, so a call that comes directly (the cron service calls the address of the server,
past Cloudflare, or the command line) keeps the full budget.

```
 cron service ──► Cloudflare ──► /system/cron   budget min(240 s measured, 90 s) = 90 s → answers in time
 cron service ─────────────────► /system/cron   budget 240 s (directly to the server)
```

### The set-up script

[kasmin-setup.php](installation.md) answers a wrong access code after a delay that grows per address. It cannot read the
settings (they are in the database it installs), so:

- a request with `CF-Connecting-IP` from a range of Cloudflare counts with the address of the visitor. The script asks
  Cloudflare for the ranges only for such a request (5 seconds at most), keeps them a day in `kasmin-setup-cloudflare.php` next
  to itself (a PHP file that shows nothing over HTTP) and deletes it at the end with the access code;
- the header from anybody else is ignored; without a list (Cloudflare not reachable) the address of the connection counts;
- behind a proxy of your own the address of the proxy counts: all visitors share the delay. That makes the script slower for
  them, never easier to guess – the code has 60 bits, and at most three wrong codes wait at a time.

## Demo instances

Demo instances use `APP_ENV=demo` and these settings:

| Setting | Meaning |
|---|---|
| `KASMIN_DEMO_LOCALE` | `de` or `en`: language of the demo data and the default content |
| `KASMIN_DEMO_ADMIN_EMAIL` | address of the first administrator |
| `KASMIN_DEMO_EMAIL_DOMAIN` | domain of the fictitious people's e-mail addresses – with a catch-all mailbox for this domain, all login links of the demo can be read there |

Demo instances update themselves: the release pipeline calls `POST /system/hooks/update` and checks the result, and
their automatic update is set to **one day** after a release, so they also follow without the pipeline.

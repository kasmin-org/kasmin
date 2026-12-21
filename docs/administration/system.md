# System status, notifications and updates

## Language

An installation works in **one language** – German or English – for everybody: admin interface, portal, public
pages, mails and documents. It is chosen at the installation; administrators change it under *Administration → Global settings →
System → Language*. There is no switch per person or per visit.

The language decides the texts of the software. Everything that was **entered** – forms and their fields, mail
templates, names of roles and membership types, automations, texts of events – exists once and is not translated:
it stays exactly as it is when the language is changed.

## Public address

*Administration → Global settings → System → Public URL* is the address of the installation, e.g.
`https://club.example.org`. **Every link in a mail** leads there – login links and codes, the portal, approvals,
unsubscribing, the preferences –, and so do the links of the cron job and of commands. It is
**required**:

- It must start with `https://`; `http://` only for `localhost`, `127.x.x.x`, `[::1]` and `*.localhost` (development on
  your own computer). A port is allowed (`https://club.example.org:8443`), a folder too (`https://example.org/club`, for
  Docker behind a proxy); a slash at the end is removed.
- Not allowed: a user or password, `?…`, `#…`, spaces, and the address of a page or of the folder `public/` instead of the
  installation (`…/admin`, `…/install`, `…/login`, `…/portal`, `…/public`, `…/index.php`) – the field says why.

**Which wins – public address or `APP_URL`?** The public address (it is stored in the database, and the database wins over
the environment, DK02). `APP_URL` in `.env` only counts as long as no public address is set: as the proposal, and for the
links of commands. A new installation sets both to the same address: the set-up script writes the confirmed address as
`APP_URL`, and `/install` stores it as the public address. If they differ later, the system status names `APP_URL` as not
used (green); correct it in `.env` when convenient. In Docker, `KASMIN_PUBLIC_URL` fills the public address once at the
set-up ([Docker](../installation/docker.md)).

**Installations without a public address** get a proposal and are reminded until it is confirmed:

```text
public address set? ──yes──► links use it                         system status: green
        │ no
        ▼
proposal = address an administrator opened the admin interface with last (remembered only meanwhile),
           else APP_URL
        │
        ├─► system status: red line "Public URL" with the proposal and a link to the field
        ├─► one notification to the administrators (mailed once)
        └─► Global settings: the field is filled in with the proposal and marked "Proposed …"
                 │
                 └─ save the page ──► confirmed: red line and notification are gone
```

Until it is confirmed, the links of mails use the proposal (commands and the web cron job) – so mails never silently go
out with an address nobody checked: the system status is red and the administrators were told. Example: the installation
was opened by its administrators at `https://club.example.org`, `.env` still has `APP_URL=http://localhost`: the proposal
is `https://club.example.org`; saving the global settings confirms it.

An address the rules refuse (e.g. `http://club.example.org`, set by hand in `.env`) is used as it is, but the system status
is red until it is corrected. Pages of the admin interface always use the address they were opened with; the web cron job
(`/system/cron`) makes its links with the public address, not with the address the cron service called.

<a id="the-change-to-utc-update-to-package-11"></a>

## Time zone

*Administration → Global settings → Time zone*: the time zone in which Kasmin **shows** and **takes** times, and by which
daily jobs run (the automatic update at 05:00, the digest at 07:00, daily automations, "today" for due dates, ages and
booking dates). Without a choice it is UTC.

Every point in time is **stored in UTC** (columns of the type `DATETIME`, without the limit of 19 January
2038 that `TIMESTAMP` has). The time zone can be changed at any time: a change only changes how times are shown, never the
stored moment – a login link that expires in 30 minutes still expires in 30 minutes.

```
 stored (UTC)            shown in Europe/Vienna          after a change to Europe/London
 2027-01-05 18:00        5 Jan 2027 19:00 (UTC+1)        5 Jan 2027 18:00
 2027-07-06 17:00        6 Jul 2027 19:00 (UTC+2)        6 Jul 2027 18:00
```

- **Dates** (birthdays, booking dates, due dates) have no time zone: 1 August stays 1 August whatever the setting is.
- **Summer time:** a time entered in the hour that is skipped in spring (02:30 on the last Sunday of March in Vienna) counts
  as 03:30 summer time; one in the hour that happens twice in autumn as the second one (winter time).
- **REST/MCP** answer with the offset of the time zone (`2027-07-06T19:00:00+02:00`) and read times without an offset as
  local times – see [the API](../api/rest.md#amounts-dates-and-times).
- **Database:** Kasmin works in UTC on every connection (MariaDB/MySQL: `time_zone = '+00:00'`); the time zone of the
  server or the hoster does not matter.

## System status

*Administration → System → System status* (administrators only) shows:

- PHP version and the date until which it receives security updates
- **error details** (`APP_DEBUG`): a **warning** when they are switched on in production or on an address other than this
  computer – see [Error details and the log](../installation/troubleshooting.md#error-details-and-the-log)
- **log**: a **warning** in production when it is one file that grows without limit or records more than warnings – see
  [Error details and the log](../installation/troubleshooting.md#error-details-and-the-log)
- **files outside public/**: an **error** when the web server delivers `.env`, `composer.json`, `vendor/` or `storage/`
  from the address of the installation – see [Hosting → The folder of the domain](../installation/overview.md#the-folder-of-the-domain-public)
- **OPcache**: on or off, whether the server notices changed files by itself, and whether Kasmin can empty it after an
  update – see [Upgrading → OPcache](../installation/upgrading.md#opcache-after-an-update)
- PHP extensions, functions and write permissions: *Show every item* lists each one with what it is needed for and
  whether it is there (the full list: [Hosting](../installation/overview.md#what-the-server-must-offer))
- the memory PHP may use: a **warning below 128 MB**; from 128 MB fine, with **256 MB recommended** until they are reached,
  and whether the server lets Kasmin take 256 MB for large PDFs – only room, every function works with 128 MB (see
  [Hosting](../installation/technical/requirements.md#why-128-mb-and-30-seconds-are-enough)).
- whether the cron job runs (last run of the scheduler; an **error after 15 minutes** without a run, see
  [Hosting → The cron job](../installation/overview.md#the-cron-job-required))
- **the time budget of the cron job**, as a line of the checks and as the section **Cron job: time budget per
  call**: where the budget comes from ("the hoster stops a call after 33 s → budget 29 s", "no stop measured up to the cap –
  the cron job runs every 5 min., so a call ends after 240 s", or the start value of 25 s), when it was measured, the time
  between the calls and the cap, `max_execution_time` as the cron call sees it, whether the tasks run as their own PHP commands
  or in the call itself (without `proc_open()`), the last ten measurements and the button **Measure now**: the next call of the
  cron job measures, also when mails or imports wait. The button is written to the audit log, as every change of the budget.
  How the measurement works: [Hosting → How Kasmin measures the budget](../installation/cron.md#how-kasmin-measures-the-budget)
- old mails waiting in the queue
- **privacy policy**: a **warning** while *Administration → Organisation → Address of the privacy policy* is
  empty – public forms then cannot link it (see [Data protection](privacy.md#privacy-policy-on-public-forms))
- **Mail test mode**: a warning with the address while every mail goes to one test address – switched on and off under
  [E-mail sending → Test mode](../communication/mail.md#use-the-test-mode) (before, in the global settings)
- database: product and version of the server (for example "MariaDB 11.4") and the schema version; an **error**
  on a server older than MariaDB 10.11 or MySQL 8.4, with a system notification for the
  administrators – Kasmin keeps working there, but gets no updates any more, see
  [Hosting → Database versions](../installation/technical/requirements.md#database-versions)
- **storage engine of the tables** (MariaDB/MySQL only): an **error** if a table does not use InnoDB – see
  [InnoDB](../installation/technical/database.md#innodb-the-storage-engine-of-the-tables) below
- **the key of the installation**: a warning while it has never been saved, with the link *Save it on the Backups page* – see
  [Saving the key](../installation/backup.md#saving-the-key)
- installed and latest Kasmin version
- **reverse proxy**: whether Kasmin trusts a proxy and which headers – "No proxy set", "Own proxy (…) at 127.0.0.1;
  trusted headers: …", "Cloudflare: 22 address ranges from 03.12.2026 …" –, `KASMIN_TRUSTED_PROXIES` and entries of it that are no
  addresses (warning), a **warning** when Cloudflare is chosen without a list of its addresses or with one older than 3 days,
  and every open warning of the proxy setting (requests through Cloudflare without the setting, Cloudflare chosen but not
  used) – see [Hosting → Reverse proxies and Cloudflare](../installation/technical/requirements.md#reverse-proxy)
- **mail DNS records** of every sender domain: SPF and DMARC always, DKIM only for direct delivery – each with a
  concrete suggestion for the DNS record. DMARC should use `p=reject`; anything weaker is shown as a warning. The heading
  names the account and how it sends (*Mail server* or *Directly to the mail servers of the recipients*). The **DKIM
  line** appears only for direct delivery: Kasmin reads the TXT record at `<selector>._domainkey.<DKIM domain>` and
  compares it with the public key of the mail account – green when they match, red when the record is missing or differs
  (e.g. after a new key), and a warning as long as no key has been generated (the mails go out unsigned then). With a
  *mail server* there is no DKIM line at all: whether and with what it signs, Kasmin neither knows nor needs – see
  [Mail → Two ways of sending](../installation/mail-server.md#two-ways-of-sending).

At the end of the page, *PHP configuration (phpinfo)* shows what the server offers – versions, extensions, limits. Hosters ask for it.
The keys and passwords of the installation are left out; every view is recorded in the log.

## System notifications

System notifications go **only to people with the administrator role who may log in** (not locked, see
[Login](login.md#who-may-log-in)). They appear as cards on the dashboard and, on every other page, as **one line** at the top
(*2 system notices open – Show – System status →*), so that the content of the page stays on the first screen; they are
sent **once** by e-mail:

- the cron job does not run
- the installed PHP version is the lowest one still supported (with its end-of-support date) – update PHP before
  newer Kasmin versions require a newer PHP (see [versioning](../development/versioning.md))
- a newer Kasmin version is available
- the key of the installation has never been saved (until it is; the notification links to the page *Backups*, see
  [Saving the key](../installation/backup.md#saving-the-key))
- tables of the database do not use InnoDB (see [InnoDB](../installation/technical/database.md#innodb-the-storage-engine-of-the-tables))
- the proxy setting does not fit the requests: *Requests come through Cloudflare*, *Requests come directly instead of through Cloudflare* (before: *No request through Cloudflare*),
  *No address list of Cloudflare* / *Address list of Cloudflare outdated*. These also stay as a **yellow notice on every page**
  of the admin interface for administrators until they are fixed, and resolve themselves – see
  [Hosting → Does the setting fit?](../installation/technical/requirements.md#does-the-setting-fit-the-checks)

<a id="buttons-of-the-notifications"></a>

### Buttons: where a notification leads

Every notification has a **button that names its goal** – the setting or the page in Kasmin where the cause is fixed – instead
of *Learn more*. The documentation is at most a small second link *Guide*. Where nothing can be fixed in Kasmin itself (the
hosting has to act), the button is *Open the guide* and the second link *Open the system status*. The mail to the
administrators has the same links with the same labels.

| Notification | Button | Second link |
|---|---|---|
| proxy setting (all three: through Cloudflare, directly instead of through Cloudflare, address list) | *Open the proxy settings* | *Guide* |
| no (valid) public address | *Check the public address* | *Guide* |
| the key of the installation was never saved | *Save the key* (page *Backups*) | *Guide* |
| tables without InnoDB | *Open the system status* (button *Convert the tables to InnoDB* there) | *Guide* |
| fewer than two approvers with the four-eyes principle; retention of receipts not chosen | *Open the accounting settings* | *Guide* |
| a receipt could not be booked | *Open the periods* | *Guide* |
| a form with a label twice | *Open the forms* | *Guide* |
| memberships at the same time | *Show the people concerned* – the list of people with the filter *Memberships at the same time* | *Open the system status* (the list with the memberships) |
| a new version of Kasmin | *Open the update* – the page *Update* in Kasmin (before: the release on GitHub) | – |
| cron job missing or stopped too early, PHP too old, APP_DEBUG on, database server too old, files that can be downloaded | *Open the guide* | *Open the system status* |

<a id="dismissed-notifications"></a>

### Remind me later and showing again

**Remind me later** on a card is only for **you** and for **seven days**: the notification stays open for
the other administrators and in the system status until its cause is fixed, and is a card for you again after a week if it is
still open. So that it is not forgotten meanwhile:

- the **dashboard** says *2 dismissed notifications are still open – show*. *show* lists them below, dimmed, each with its
  buttons and **Show again**: that undoes the dismissal for you – it is a normal card again, on every page;
- the menu item **System status** has a **counter** with the number of open notifications you dismissed (tooltip: *2 dismissed
  system notifications are still open*);
- the page **System status** lists **every** open notification at the top, with its buttons and **Remind me later** or **Show again**
  (a dismissed one is dimmed and marked *dismissed*). The cards at the top of the pages are not shown there, so nothing is
  listed twice.

What does not change: a notification that is **resolved** (its cause fixed) disappears for everybody; one that **comes again**
later (raised anew after it was resolved) is a card for everybody again, also for those who dismissed it before. A notification
is mailed once; showing it again sends no second mail.

```
 cron job missing ─► card for Ada and Ben, mail to both
 Ada: Dismiss      ─► Ada: no card; dashboard "1 dismissed notification is still open – show"; counter 1 at System status
                      Ben: card as before
 Ada: Show again   ─► Ada: card again (no mail)
 cron job runs     ─► resolved: gone for both, counter 0
 cron job missing  ─► a card for both again (and a mail)
```

**Dashboard and the yellow band.** The warnings about the proxy setting are also a yellow band on every page. On the
**dashboard** the band is left out while the same notification stands there as a card (not dismissed) – it would say the same
twice. On every other page, and on the dashboard after you dismissed the card, the band stays until the setting is fixed.

## About Kasmin and the disclaimer

At the end of the system status page, *About Kasmin* shows the version, the licence (GNU AGPL-3.0), the source code,
this documentation and the **disclaimer**:

> Kasmin is free software under the GNU Affero General Public License v3.0 (AGPL-3.0): everybody may use, change and
> pass it on under the terms of this licence. Kasmin comes as it is, without any warranty (sections 15 and 16 of the
> AGPL). There is no claim to support, replacement, damages, warranty or guarantee – neither against the developers
> nor against anybody who contributes to Kasmin. You use Kasmin at your own risk, also in case of data loss. Regular
> backups kept outside the server, and keeping the key of the installation safe, are the responsibility of whoever
> runs the installation. What cannot be excluded by law (for example liability for intent or gross negligence)
> remains unaffected.

The web installer asks to confirm it before it installs; who confirmed it, when and where (web installer, command
line, system page) is stored with the installation and shown here. An installation made by a script or a container
without the confirmation shows *Not confirmed yet for this installation* and a button for administrators. The text is
the same as in the [README](https://github.com/kasmin-org/kasmin#disclaimer) and on the
[installation page](../installation/technical/installer.md#disclaimer). If it ever changes in substance, it is asked for again.

## Finding a setting

Every settings page has a search field at the top: *Administration → Global settings*, *Administration → Organisation*,
*Administration → E-mail sending*, *Communication → Newsletter*, *Finance → Settings → Invoices* and
*Finance → Settings → Accounting*. Type a word (e.g. *IBAN* or *retention*):

1. **First the open page.** Only the matching settings and sections stay visible; nothing is sent to the server.
2. **Then all settings pages**. If nothing on the open page matches, the field lists the matches on the
   other settings pages – at most 8 –, each as *Found in: page → section* with the name of the field. A click opens that
   page, scrolls to the field and frames it in orange for a few seconds (and puts the cursor into it). A match of a whole
   section (its heading or its description) opens the section. *Administration → Deletion and retention* is searched as
   well (by its section headings).

Example: on *Administration → Organisation* the word *address* finds the address of the organisation on the page itself. The
words *links certificate* find nothing there; the field then shows *Found in: Global settings → System – Public URL*. Every
word must appear (in the label, the hint behind the question mark, the text below the field or the heading and
description of the section); upper and lower case do not matter.

```text
search field ──► matches on the open page? ──yes──► only they stay visible
                         │ no
                         ▼
          index of the other settings pages (only those the person may open)
                         │
                         ▼
   "Found in: Global settings → System – Public URL"  ──click──► page#in=System&find=Public%20URL
                                                                 (scrolls there, highlights the field)
```

Only pages the person may open appear: a treasurer finds the invoice and accounting settings, never the global settings or
the mail sending. A section that is hidden on its page (e.g. *Accounting* in the global settings while the accounting is
off) opens the page without jumping.

The index of the other pages is read from the forms of the pages (headings, labels, hints, helper texts) – no page is
rendered for a search. It is built once per language and version (and again when *Use children and legal guardians* or
*Use accounting* change, which rename sections) and kept in the cache; an update to a new version builds it anew. The
browser gets the index of the pages the person may open with the page and searches in it without asking the server.

## Help

*Help for this page* under the title of every page of the admin interface opens the matching page of this documentation, in the
version that is installed and in the language of the interface. The pages of the area Finance have the button **Guide** at
the top right instead, which opens the matching section ([Accounting](../accounting/do-i-need-it.md)).

Every page of the navigation also explains itself: between its title and *Help for this page* stand one to three sentences on
what the page is for, with two examples from different areas – on *Events → Event series*, for instance: “A series brings
together events that repeat – e.g. the holiday camp every year or the weekly choir rehearsal.” The dashboard does the same;
pages to create, edit or view a single record do not, their title says what they are. The texts are translated like every
other text of the interface (`lang/<language>/admin.php`, key `explanations`).

## Settings and switches

> German version: [docs/de/administration/system.md](../de/administration/system.md).

Every settings page of the administration follows one rule. This page explains it, why it is so, and its
limits. The short version for users is on the pages of the settings themselves ([accounting](../accounting/chart-of-accounts.md#accounting-settings)).

### The rule

| Element | Behaviour |
|---|---|
| **Switch** (toggle) | takes effect at once: flipped, it is saved; *Saved* with *Undo* at the top right for about 5 seconds |
| Switch **with consequences** | a dialog names the consequences first; the switch keeps its position until the dialog is confirmed; *Cancel* leaves it as it was |
| **Dependent** switch | locked while the switch it depends on is off, with the hint what to switch on first (e.g. *Ask on other public forms* needs *Use the newsletter*) |
| **Locked** switch | pale and grey; where a switch cannot work it shows *off* and says what to do instead (automatic updates in Docker: *Not available in Docker – update the container image*) |
| Switch **with a value** | switching on opens a dialog with the value, filled in with a proposal; switch and value are saved together; while on, the value and *change* stand next to it; switching off asks briefly |
| **Form** (text, choice, check box) | *Save* per section (Enter in a field saves all sections); *Saved* at the top right, without *Undo*; leaving with unsaved changes asks *Discard changes?* |
| **Floating Save** | as soon as a form or a settings page holds something unsaved, *Unsaved changes* with *Save* appears at the bottom right and moves along while scrolling; it sends the form as its own *Save* (settings pages: every section) and disappears once everything is saved |
| Column **Active** in a list | a switch: one click, saved at once, *Saved* with *Undo*; only with the right to edit the record |
| Error | stays at the top right until it is closed; the reason is the one the REST API gives as well |

Notifications are in a region with `role="status"`: screen readers announce *Saved* and errors. All dialogs are opened and
closed with the keyboard; the focus goes into the dialog and back to the switch.

The floating *Save* is on every page that creates or edits a record and on every settings page – not on lists,
whose dialogs have their own buttons, and not for switches, which are saved at once: the fields of the switches are left out
of its check (`instantSwitchKeys` of the page), so it never appears for a switch, also not while a dialog asks first. It uses the same check as the warning
before leaving the page (the data of the form against the hash of what was saved) and looks again about twice a second. It is
a normal button in the tab order after the form, with a visible focus; a screen reader hears *Unsaved changes* once when it
appears (a separate region with `role="status"`). While saving it is disabled, like the button of the form. When it disappears after saving while it had the focus, the focus goes to the heading of the page.

```text
 flip switch ──► consequences? ──yes──► dialog ──Cancel──► springs back
        │                │                └──Switch on/off──┐
        │                no                                  ▼
        └─ with value? ──yes──► dialog with proposal ──► service (checks, audit log)
                                                          │            │
                                                      refused        saved
                                                          │            │
                                               error stays,     "Saved" + "Undo" (5 s)
                                               switch back      menu rebuilt if parts appear/disappear
```

### Which settings are switches

| Page | Switches that take effect at once | Switches with a value |
|---|---|---|
| Finance → Settings → Accounting | Use accounting (asks), Use cost centres (set-up dialog on, asks off), Use funds, Use budgets, Use expense claims, Fixed assets and deferrals (asks on), four-eyes principle (asks off) | delete receipt files after (years, proposal 7), delete IBAN copies after (days, proposal 60) |
| Administration → Global settings | Use children and legal guardians (asks), letters by post (off: asks), automatic updates | behind a proxy (kind and addresses) |
| Finance → Settings → Invoices | attach the paid invoice | – |
| Communication → Newsletter | ask on public forms | newsletter (sign-up form) |
| Communication → Mail | – | mail test mode (address) |

Lists with the column *Active* as a switch: forms, public forms (asks before switching off a form with open submissions:
links not yet confirmed or waiting for approval), automations, webhooks, organisations, own fields of people (also
*Required*; never for automatic numbers). Not switches on purpose: API tokens (security data), roles (administrator),
consents, membership types (fee), mail templates (standard), cost centres (calculated), participations (reserved place),
mails (edited) – there a click has consequences that need the form.

Inside forms (create and edit) there are no switches any more, only check boxes – they are saved with the form.

### Undo

*Undo* sends only a random token; what it undoes is kept on the server in the session for five minutes, once, for the page
that made the change. It goes through the same checks as a switch by hand: an undo never allows more (example: switching
the accounting back off after something was booked is refused with the reason). A retention period that would let the
nightly run delete more needs the typed sentence again – undoing such a change is refused; use the dialog. The message
says so: *Undo is not possible here: with the earlier period, the nightly run would delete 2 receipt files and no IBAN copies.
That needs your confirmation – flip the switch by hand and type the sentence the dialog shows.*

### Rights

Every switch is checked again on the server for each click (the page, the record, the rule of the service). The
switches *Use cost centres*, *Use funds*, *Use budgets*, *Use expense claims* and *Fixed assets and deferrals* belong to the accounting settings: whoever may edit them
(*Finance – edit*) switches them – in the admin interface, over REST (`finance:write` or `settings:write`) and over MCP. Before, they were in the global settings (administrators).

The column *Active* of webhooks is switched only by administrators, like the page.

### Switched-off parts are gone

| Switch off | Admin interface (menu and address) | REST / MCP |
|---|---|---|
| Use accounting | pages of the accounting 403 | 409 |
| Use cost centres | *Cost centres* 403 | `/accounting/cost-centers…` 409 |
| Use funds | *Funds* 403 | `/accounting/funds…` 409 |
| Use budgets | budget report and dialogs gone | budget endpoints 409 |
| Use expense claims | *Expense claims* 403, not in the portal | `/expense-claims…` 409 |
| Fixed assets and deferrals | *Fixed assets*, *Deposits* 403, no report of the assets | `/accounting/assets…`, `/accounting/deferrals…` 409 |
| Use letters by post | *To print*, labels, *by post* not there | print queue and labels 409, `postal_mail` and `by_post` 422 |
| Use children and legal guardians | guardians and children not offered | linking a legal guardian 422 |
| Newsletter | no mailing as newsletter | 422 |

A switch that makes pages appear or disappear loads the page again, so that the menu is right at once.

**All of them at a glance:** *Administration → Global settings* has the switches for everybody and, below *Further functions*, every
function that is switched on another page, with its state and a link to its switch.

### Limits

- The warning about unsaved changes is the browser's question; it cannot be worded by Kasmin.
- *Undo* is offered only while the notification is shown (about 5 seconds; hover pauses it).

# System status, notifications and updates

## Language

An installation works in **one language** – German or English – for everybody: admin interface, portal, public
pages, mails and documents. It is chosen at the installation; administrators change it under *Administration → Global settings →
System → Language*. There is no switch per person or per visit.

The language decides the texts of the software. Everything that was **entered** – forms and their fields, mail
templates, names of roles and membership types, automations, texts of events – exists once and is not translated:
it stays exactly as it is when the language is changed.

An installation of a version up to 0.27 stored such texts once per language. The upgrade keeps the text in the
language of the installation (the other one if that was empty). For mail templates the text of the other language
is kept in the version history of the template.

## Public address

*Administration → Global settings → System → Public URL* is the address of the installation, e.g.
`https://camp.example.org`. **Every link in a mail** leads there – login links and codes, the portal, approvals,
unsubscribing, the preferences –, and so do the links of the cron job and of commands. Since package 02e it is
**required**:

- It must start with `https://`; `http://` only for `localhost`, `127.x.x.x`, `[::1]` and `*.localhost` (development on
  your own computer). A port is allowed (`https://camp.example.org:8443`), a folder too (`https://example.org/camp`, for
  Docker behind a proxy); a slash at the end is removed.
- Not allowed: a user or password, `?…`, `#…`, spaces, and the address of a page or of the folder `public/` instead of the
  installation (`…/admin`, `…/install`, `…/login`, `…/portal`, `…/public`, `…/index.php`) – the field says why.

**Which wins – public address or `APP_URL`?** The public address (it is stored in the database, and the database wins over
the environment, DK02). `APP_URL` in `.env` only counts as long as no public address is set: as the proposal, and for the
links of commands. A new installation sets both to the same address: the set-up script writes the confirmed address as
`APP_URL`, and `/install` stores it as the public address. If they differ later, the system status names `APP_URL` as not
used (green); correct it in `.env` when convenient. In Docker, `KASMIN_PUBLIC_URL` fills the public address once at the
set-up ([Docker](docker.md)).

**Installations from before without a public address** get a proposal and are reminded until it is confirmed:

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
was opened by its administrators at `https://camp.example.org`, `.env` still has `APP_URL=http://localhost`: the proposal
is `https://camp.example.org`; saving the global settings confirms it.

An address stored before 02e that the rules refuse (e.g. `http://camp.example.org`) keeps being used, but the system status
is red until it is corrected. Pages of the admin interface always use the address they were opened with; the web cron job
(`/system/cron`) makes its links with the public address, not with the address the cron service called.

## Time zone

*Administration → Global settings → Time zone*: the time zone in which Kasmin **shows** and **takes** times, and by which
daily jobs run (the automatic update at 05:00, the digest at 07:00, daily automations, "today" for due dates, ages and
booking dates). Without a choice it is UTC.

Since package 11 every point in time is **stored in UTC** (columns of the type `DATETIME`, without the limit of 19 January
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
  local times – see [the API](api.md#dates-and-times).
- **Database:** Kasmin works in UTC on every connection (MariaDB/MySQL: `time_zone = '+00:00'`); the time zone of the
  server or the hoster does not matter.

### The change to UTC (update to package 11)

The update converts what is stored once, from the time zone of the settings to UTC; the report of the update says how many
values it converted (*Times are stored in UTC from now on: 12 345 stored times … converted from the time zone
Europe/Vienna to UTC*).

- MariaDB/MySQL: every `TIMESTAMP` column becomes `DATETIME` (NULL / NOT NULL and defaults stay). The database copies each
  table for that; on big tables (the audit log, the mail log) this takes about a minute per million rows. The values are
  read with the time zone the server gave the connections so far, so none of them moves.
- Then every date-time value moves by the offset of its own day (summer or winter time), in blocks of 5000 rows. A run that
  breaks off (time limit of the hoster) goes on where it stopped with the next `kasmin:upgrade`; a value is never moved twice.
- While the upgrade waits (files of the new version, database not upgraded yet), the cron job only checks for releases and
  runs the automatic update; mails, reminders, automations, backups and the other tasks wait until the upgrade is done.
  Otherwise the new code would write times in UTC into rows the conversion moves afterwards. Only a login in that time
  (administrators, to start the upgrade) is written: its time of the last login may be off by the offset.
- Not converted: dates, and times in texts or JSON (they carry their offset or stay local times). Times written by earlier
  migrations of the same update may be off by the offset (a few rows of settings).
- Without a time zone in the settings (UTC) nothing moves.
- **Backups from before the change** (since 0.64.2): a backup of an older version can be restored as usual (*Restore a
  backup*); the upgrade that follows converts it. Its `TIMESTAMP` columns are written back in the time zone of the server, in
  which the old version read them and in which the update reads them again – 0.64.0 and 0.64.1 wrote them in UTC, so that on
  a server not in UTC every time ended up off by the offset of the server (2 hours in Central European summer time). Kasmin
  tells such a backup by its first line, which shows the local time of the settings (`… 2027-08-01T12:00:00+02:00`); a
  backup of 0.64 or later shows UTC (`+00:00`). Taken with a time zone of the settings that is UTC at the time of the backup
  (e.g. `Europe/London` in winter), an old backup counts as one of 0.64 – on a database server in UTC (e.g. Docker) that
  makes no difference.

  ```
  backup of 0.63 (server +02:00)    restored by 0.64.0          restored since 0.64.2
  expires_at 12:00 (local)          12:00 read as UTC          12:00 in the zone of the server
  after the update                  12:00 UTC = 14:00 local    10:00 UTC = 12:00 local
  ```

- A backup that still has `TIMESTAMP` columns (made by `kasmin:upgrade` just before the change) starts with
  `SET time_zone='+00:00';` since 0.64.2, so that restoring it with `mysql` or phpMyAdmin keeps its times, too.

## System status

*Administration → System → System status* (administrators only) shows:

- PHP version and the date until which it receives security updates
- **error details** (`APP_DEBUG`): a **warning** when they are switched on in production or on an address other than this
  computer – see [Error details and the log](#error-details-and-the-log)
- **log**: a **warning** in production when it is one file that grows without limit or records more than warnings – see
  [Error details and the log](#error-details-and-the-log)
- **files outside public/**: an **error** when the web server delivers `.env`, `composer.json`, `vendor/` or `storage/`
  from the address of the installation – see [Hosting → The folder of the domain](hosting.md#the-folder-of-the-domain-public)
- **OPcache**: on or off, whether the server notices changed files by itself, and whether Kasmin can empty it after an
  update – see [Upgrading → OPcache](upgrading.md#opcache-after-an-update)
- PHP extensions, functions and write permissions: *Show every item* lists each one with what it is needed for and
  whether it is there (the full list: [Hosting](hosting.md#what-the-server-must-offer))
- the memory PHP may use: a **warning below 128 MB**; from 128 MB fine, with **256 MB recommended** until they are reached,
  and whether the server lets Kasmin take 256 MB for large PDFs – only room, every function works with 128 MB (see
  [Hosting](../operations/hosting.md#why-128-mb-and-30-seconds-are-enough)). The line *Event folder* of 0.48 is gone with 0.49: the camp
  folder is made in blocks and needs no more memory ([Lists](lists.md#up-to-30-children-at-once-more-in-the-background-since-049))
- whether the cron job runs (last run of the scheduler; an **error after 15 minutes** without a run, see
  [Hosting → The cron job](hosting.md#the-cron-job-required))
- **the time budget of the cron job** (since 0.48), as a line of the checks and as the section **Cron job: time budget per
  call**: where the budget comes from ("the hoster stops a call after 33 s → budget 29 s", "no stop measured up to the cap –
  the cron job runs every 5 min., so a call ends after 240 s", or the start value of 25 s), when it was measured, the time
  between the calls and the cap, `max_execution_time` as the cron call sees it, whether the tasks run as their own PHP commands
  or in the call itself (without `proc_open()`), the last ten measurements and the button **Measure now**: the next call of the
  cron job measures, also when mails or imports wait. The button is written to the audit log, as every change of the budget.
  How the measurement works: [Hosting → How Kasmin measures the budget](../operations/cron.md#how-kasmin-measures-the-budget)
- old mails waiting in the queue
- **privacy policy** (since N9a): a **warning** while *Administration → Organisation → Address of the privacy policy* is
  empty – public forms then cannot link it (see [Data protection](privacy.md#privacy-policy-on-public-forms))
- **Mail test mode**: a warning with the address while every mail goes to one test address – switched on and off under
  [E-mail sending → Test mode](mail.md#test-mode) (since the feedback round 02e; before, in the global settings)
- database: product and version of the server (for example "MariaDB 11.4") and the schema version; an **error** (red,
  since 0.47.2; a warning before) on a server older than MariaDB 10.11 or MySQL 8.4, with a system notification for the
  administrators – Kasmin keeps working there, but gets no updates any more, see
  [Hosting → Database versions](../operations/hosting.md#database-versions-since-0462)
- **storage engine of the tables** (MariaDB/MySQL only): an **error** if a table does not use InnoDB – see
  [InnoDB](#innodb-the-storage-engine-of-the-tables) below
- **the key of the installation**: a warning while it has never been saved, with the link *Save it on the Backups page*
  (since the feedback round 02e the key is saved on the page *Backups*, before on this page) – see
  [Saving the key](#saving-the-key)
- installed and latest Kasmin version
- **reverse proxy** (since 02g): whether Kasmin trusts a proxy and which headers – "No proxy set", "nginx at 127.0.0.1; trusted
  headers: …", "Cloudflare: 22 address ranges from 03.12.2026 …" –, `KASMIN_TRUSTED_PROXIES` and entries of it that are no
  addresses (warning), a **warning** when Cloudflare is chosen without a list of its addresses or with one older than 3 days,
  and every open warning of the proxy setting (requests through Cloudflare without the setting, Cloudflare chosen but not
  used) – see [Hosting → Reverse proxies and Cloudflare](../operations/hosting.md#reverse-proxy)
- **mail DNS records** of every sender domain: SPF and DMARC always, DKIM only where Kasmin signs itself – each with a
  concrete suggestion for the DNS record. DMARC should use `p=reject`; anything weaker is shown as a warning. The heading
  names the account and how it sends (*Mail server of the provider*, *SMTP relay without signature*, *Directly to the mail
  servers of the recipients*). Since the feedback round 02e the **DKIM line** appears only for an *SMTP relay without
  signature* and *direct delivery*: Kasmin reads the TXT record at `<selector>._domainkey.<DKIM domain>` and compares it with
  the public key of the mail account – green when they match, red when the record is missing, differs (e.g. after a new
  key) or no key has been generated yet. With the *mail server of the provider* there is no DKIM line at all: the provider
  signs with a key and selector of its own that Kasmin neither knows nor needs – see
  [Mail → Who signs with DKIM](mail.md#who-signs-with-dkim).

At the end of the page, *PHP configuration (phpinfo)* shows what the server offers – versions, extensions, limits. Hosters ask for it.
The keys and passwords of the installation are left out; every view is recorded in the log.

## System notifications

System notifications go **only to people with the administrator role who may log in** (not locked, see
[Login](login.md#who-may-log-in)). They appear as cards on the dashboard and, on every other page, as **one line** at the top
(*2 system notices open – Show – System status →*, N9b), so that the content of the page stays on the first screen; they are
sent **once** by e-mail:

- the cron job does not run
- the installed PHP version is the lowest one still supported (with its end-of-support date) – update PHP before
  newer Kasmin versions require a newer PHP (see [versioning](../development/versioning.md))
- a newer Kasmin version is available
- the key of the installation has never been saved (until it is; the notification links to the page *Backups*, see
  [Saving the key](#saving-the-key))
- tables of the database do not use InnoDB (see [InnoDB](#innodb-the-storage-engine-of-the-tables))
- the proxy setting does not fit the requests (since 02g): *Requests come through Cloudflare*, *Requests come directly instead of through Cloudflare* (since package 16; before: *No request through Cloudflare*),
  *No address list of Cloudflare* / *Address list of Cloudflare outdated*. These also stay as a **yellow notice on every page**
  of the admin interface for administrators until they are fixed, and resolve themselves – see
  [Hosting → Does the setting fit?](../operations/hosting.md#does-the-setting-fit-the-checks)

<a id="buttons-of-the-notifications"></a>

### Buttons: where a notification leads (since package 16)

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

Notifications that were open when the update to package 16 ran get their button at once (the update converts the address
stored with them); the old warning *No request through Cloudflare* is resolved then.

<a id="dismissed-notifications"></a>

### Remind me later and showing again (since package 16)

**Remind me later** (until N9b *Dismiss*) on a card is only for **you** and for **seven days**: the notification stays open for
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

## Saving the key

Every installation has **one key**: the line `APP_KEY=base64:…` in the file `.env` (in Docker the variable `APP_KEY`
or the file in the storage volume). It is made at the installation from 32 random bytes and encrypts what must not
be readable for whoever gets hold of the database:

| Encrypted with the key | Examples |
|---|---|
| answers of forms with confidential fields | safety sheet: allergies, medication, insurance, emergency contacts |
| IBANs | refunds of people, suppliers, expense claims, outgoing payments |
| secrets of the settings | passwords of the mail account, the DKIM key, the password and the passphrase of the backup outside the server, signing secrets of webhooks |
| data waiting for a confirmation | public forms and sign-ups before the e-mail address is confirmed |
| the second factor | the secret of the authenticator app of every administrative role |

The key itself is **not in the database** – and therefore **not in any backup**. That is on purpose: a backup that
gets lost, or a copy of the database that leaks, does not give away the safety sheets and IBANs. The other side:

```
  Backup of the database ─┐
                          ├──►  everything, including safety sheets and IBANs
  Key (APP_KEY)  ─────────┘

  Backup of the database alone ──►  people, events, invoices … – but every encrypted value is unreadable,
                                    for good (nobody can recover it, also not the developers of Kasmin)
```

**Example.** The server of an organisation with 240 people breaks down; the nightly backups were copied to a
Nextcloud. On a new server the backup restores 240 people, 3 years of events and 1,150 invoices. Without the old key
the 180 safety sheets, the 35 IBANs for refunds and the password of the mail account cannot be read: the safety sheets
have to be filled in again by all families, the IBANs asked for again, the mail account set up again. With the saved
key, the new installation reads everything as before.

### Saving it

*Administration → System → Backups → Save the key* (administrators only; other roles do not see the page). Until the
feedback round 02e this section was on the page *System status*; it moved to the backups because the key belongs to
them: a backup only opens safety sheets, IBANs and the passwords of the settings together with the key. The system
status still checks whether the key was saved and links to the page *Backups*:

```
  System status: "Save the key – never saved"  ── Save it on the Backups page ──┐
  Notification "Save the key of the installation" ── click ──────────────────────┤
                                                                                 ▼
  Administration → System → Backups:  backups … · Save the key (file or shown once)
```

The steps:

1. Choose **how**:
   - **Download as a file, encrypted with a password of your choice** (recommended). The password has at least 12
     characters; Kasmin does not store it anywhere and cannot tell it to you later.
   - **Show it once on the screen**, to copy the lines into a password safe. They are shown on a page of their own
     that is not cached and not stored; once you leave it, they are gone.
2. **Confirm once more**: administrators with a second factor type the current code of their authenticator app;
   without a second factor (e.g. `KASMIN_SECOND_FACTOR` off) *Send the code by mail* sends a one-time code to the
   login address of the administrator – valid for 10 minutes and once, sent directly and not kept in the mail log.
3. Keep the file or the lines **apart from the backups**: in a password safe, on a USB stick in the safe of the
   organisation, with a second person of the board. A key next to the backups protects nothing.

Five wrong codes within 15 minutes close the confirmation for that administrator for 15 minutes. Every saving
(*system.key_shown*, *system.key_downloaded*), every code sent and every failed confirmation is in the audit log – with
the fingerprint of the key, never the key itself.

**Kasmin remembers when** the key was saved last and by whom; the page *Backups* and the system status show it. While it
has **never** been saved, the administrators get the system notification *Save the key of the installation* (once by
mail, at the top of the admin interface until dismissed). The date belongs to the key that is in use: the
**fingerprint** (the first 16 characters of the SHA-256 of the key, e.g. `bc052dc5801396d8`) is stored with it. If the
key changes – a new installation that takes over a backup, a key replaced by hand – the saving counts as missing again
and the reminder comes back.

The lines contain the key and, if there are any, the earlier keys (`APP_PREVIOUS_KEYS`) that still decrypt older data
after a change of the key:

```
APP_KEY=base64:x1y2…=
APP_PREVIOUS_KEYS=base64:a9b8…=
```

### The file and how to open it without Kasmin

The file (`kasmin-key-<domain>-<date>.json`) is plain JSON:

```json
{
    "format": "kasmin-app-key",
    "version": 1,
    "organisation": "Example Camp Association",
    "url": "https://kasmin.example.org",
    "created_at": "2027-03-01T10:15:00+01:00",
    "fingerprint": "bc052dc5801396d8",
    "kdf": "argon2id13",
    "opslimit": 3,
    "memlimit": 67108864,
    "salt": "h4pGOoBXF6mqvfWDgYCDIQ==",
    "cipher": "xchacha20poly1305-ietf",
    "nonce": "TXfQIjNZMMzBQbyx93nlOOmj9HnM8y+9",
    "ciphertext": "1U/nzdWi3sfd…"
}
```

How it is made (libsodium, the same in every programming language):

```
  password ──► Argon2id (salt: 16 random bytes, 3 passes, 64 MiB) ──► 32-byte key
                                                                          │
  lines for .env ──► XChaCha20-Poly1305 IETF (nonce: 24 random bytes) ◄───┘ ──► ciphertext (+16-byte tag)
```

`salt`, `nonce` and `ciphertext` are Base64. Argon2id makes guessing slow: every try of a password costs about a
second and 64 MiB of memory, so a password of 12 random characters cannot be found by trying. The tag at the end of the
ciphertext notices a wrong password and every change of the file: decrypting then fails instead of giving wrong lines.

**Opening it with PHP** (on the new server, or any computer with PHP 7.2 or newer), in the folder of the file:

```sh
php -r '$d = json_decode(file_get_contents("kasmin-key.json"), true);
  $k = sodium_crypto_pwhash(32, readline("Password: "), base64_decode($d["salt"]), $d["opslimit"], $d["memlimit"], SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
  echo sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(base64_decode($d["ciphertext"]), "", base64_decode($d["nonce"]), $k) ?: "Wrong password or damaged file\n";'
```

**Opening it with Python** (`pip install pynacl`):

```python
import base64, getpass, json
from nacl import bindings, pwhash

data = json.load(open('kasmin-key.json'))
key = pwhash.argon2id.kdf(32, getpass.getpass('Password: ').encode(), base64.b64decode(data['salt']),
                          opslimit=data['opslimit'], memlimit=data['memlimit'])
print(bindings.crypto_aead_xchacha20poly1305_ietf_decrypt(
    base64.b64decode(data['ciphertext']), None, base64.b64decode(data['nonce']), key).decode(), end='')
```

Both print the lines for `.env`.

### Restoring with backup and key

```
  1. new server: install the same (or a newer) Kasmin version, empty database
  2. put the saved lines into .env (replace APP_KEY, add APP_PREVIOUS_KEYS if there was one)
  3. restore the backup: Administration → System → Backups → Restore a backup
     (or phpMyAdmin / mysql, see Upgrading → Restore a backup)
  4. log in again; if the backup is older, start the upgrade on the system page
  5. check: the fingerprint on the system page is the one of the file, a safety sheet opens
```

In Docker give the key as the variable `APP_KEY` (or `APP_KEY_FILE`) before the container starts. The order of steps 2
and 3 matters only in one way: the key must be in place before anybody opens encrypted data – decrypting with a wrong
key fails, it does not damage the data.

### What the encryption protects – and what not

| Protects against | Does not protect against |
|---|---|
| a backup or a copy of the database that gets lost or is stolen | somebody who can read the files of the server (they find `.env` next to the database access) |
| a leak of the database (e.g. a database server shared with other customers of the hoster) | an administrator, or somebody logged in as an administrator – Kasmin shows them the data |
| looking into the tables with phpMyAdmin | a key kept next to the backups |
| | losing the key: then the encrypted data are gone, also for you |

A **new key** (e.g. by generating one in `.env`) makes every encrypted value unreadable that was written with the old
one – unless the old key goes to `APP_PREVIOUS_KEYS`. It also ends all sessions, makes the links in mails invalid, and the
second factor of the administrators can no longer be read (they set it up again). Do not change the key without a reason.

### Why not in the REST API or MCP

The key opens every encrypted value of the installation, also for whoever only has a copy of the database. An API
token is meant to be stored in programs and given to assistants; it never confirms anew, and an AI assistant would pass
the key on to its provider. Saving the key is something a human does once, after confirming with the second factor or
a code by mail – so there is deliberately **no endpoint and no tool** for it, and `GET /settings` never contains it.
When the key was saved last can be read in the audit log (`audit:read`).

## Error details and the log

**Database errors without data (since 0.46.2).** When a query fails, the error of the framework contains the query with
every value put in – names, e-mail addresses, dates of birth – and the database often repeats one (*Duplicate entry
'alex@example.org'*). Kasmin never writes these to the log. A failed query is logged as

```
Database error (SQLSTATE 23000, error 1062): Duplicate entry '?' for key '?' in: insert into `people` (`first_name`, …) values (?, …)
{"connection":"mariadb","at":["app/Support/People/PersonFields.php:412", …]}
```

– the code of the error, the message of the server with every quoted value replaced by `?`, the query with its
placeholders, and where in Kasmin it happened. The same holds when another error wraps the database error – e.g. one
in a page template, whose message would repeat the query with its values (since 0.46.3): the log names the outer error
and its message with the database error described as above. Confidential fields were never logged in plain text anyway
(they are encrypted in the database).

**A booking that fails** (accounting) is shown to the administrators as the system notification *A booking failed*, which
is also part of the mail digest. It gives the reason when a rule of the accounting stopped the booking (e.g. *the period
is closed*); for any other error it says only *A technical error occurred* (since 0.46.3) – the details are in the log,
which names the document by its kind and number (e.g. `payment id 7`) and not by the payer. Since 0.47.1 the notification
and its mail name **no person** either: only the kind of the document with its number or date – *the invoice R17*, *the
payment of 01.03.2027*, *the refund of 02.03.2027* or *the expense claim no. 42 of 01.03.2027* (the purpose of an expense
claim is free text and may contain names, so it is left out as well). Which document it is, Kasmin shows itself: on the
page *Periods*, *Book missing documents* lists every document that fails again with its name (*the payment of 01.03.2027
(Kim Krause): …*). Why: the digest passes through other mail servers and lies in mailboxes that Kasmin does not protect.

**The log (`storage/logs/`).** In production Kasmin writes **one file per day** (`laravel-2027-03-01.log`), keeps them
for **14 days** and writes only **warnings and errors**. The set-up script writes these values into `.env` since 0.46.2:

```
LOG_STACK=daily
LOG_DAILY_DAYS=14
LOG_LEVEL=warning
```

An installation set up before 0.46.2 has `LOG_STACK=single` and `LOG_LEVEL=debug` in its `.env` – one file that grows
without limit and records everything. **Since 0.47.1 the update changes them by itself** (in its finish step: the
self-update, the automatic update, and *Upgrade now* after files were uploaded by hand) – but only these exact old
defaults, and only in production (`APP_ENV=production`):

```text
.env before the update            .env after the update
LOG_STACK=single          ──►     LOG_STACK=daily
LOG_LEVEL=debug           ──►     LOG_LEVEL=warning
LOG_LEVEL=info                    LOG_LEVEL=info          (chosen by somebody: stays)
LOG_STACK=single,slack            LOG_STACK=single,slack  (stays)
# LOG_LEVEL=debug                 # LOG_LEVEL=debug       (a comment: stays)
```

Every other line of the file stays exactly as it was – comments, order, empty lines, quotes, line endings, the other
values; the file is replaced in one step with its permissions. How the file is written, since the review before 0.47.1:

- the new file gets the permissions of `.env` **before** the content goes in – the secrets in it (`APP_KEY`, passwords)
  are never readable for more people, also not for a moment;
- a `.env` that is a **link** (a deployment keeps it in a shared folder) stays a link; the file it points to is changed;
- a `.env` made **read-only** on purpose is left alone, even if the folder is writable (the report says so, see below);
- a `.env` that belongs to **another user or group** (the FTP user, a group through which the web server reads it) is
  written in place, so that owner and group stay;
- every change runs under a lock (`storage/framework/kasmin-env.lock`), so that two changes at the same moment (the cron
  job and an update in the browser) do not undo each other; if a line is too long for the pattern, nothing is written.

The report of the update names the change (*File .env:
LOG_STACK changed from single to daily …*) – on the page at the end of the update, in the mail of the automatic update, in
the audit log and in the log of the server. A second update changes nothing more. If the file cannot be written (no
permission), the report says so and the system status keeps its **warning** *Log*: change the two lines in `.env` via FTP
or the file manager of your hoster (no shell needed). Without the lines, production uses the values above. Docker has no
`.env` (the variables of the container count): nothing is changed there.

**Error details (`APP_DEBUG`).** With `APP_DEBUG=true` an error page shows its details to **everybody**: the code, the
query, data of people. The set-up script writes `APP_DEBUG=false`; someone who copies `.env.example` by hand gets
`APP_DEBUG=true` and `APP_ENV=local`. The system status shows a red **error** when error details are on in production, or
on any address other than this computer (`localhost`) – the second case finds the copied `.env.example` (since 0.47.1; a
yellow warning before). The administrators also get the system notification *Error details are switched on (APP_DEBUG)*:
the hourly check raises it while it lasts, it is mailed **once** (not with every run of the cron job) and resolved by itself
once the setting is off. Set `APP_DEBUG=false` and `APP_ENV=production` in `.env` (via FTP or the file manager of your
hoster); Kasmin does not change this line itself – somebody may have switched it on on purpose for a moment.

## InnoDB: the storage engine of the tables

MariaDB and MySQL can store a table in different **storage engines**. Kasmin needs **InnoDB** – the standard of both
for many years: it has transactions (an invoice and its booking are saved together or not at all), row locks (two
people who issue an invoice at the same moment do not get the same number) and foreign keys. The older engine
**MyISAM** has none of them, and the database does not complain – it silently ignores them.

- Kasmin creates every table with InnoDB, whatever the default of the server is.
- The installers (`kasmin-setup.php`, `/install`, `php artisan kasmin:install`) check that the server offers InnoDB
  and stop with a clear message if it does not – nothing is installed then.
- The **system status** checks every table: *Storage engine of the tables – all 128 tables use InnoDB*, or an **error**
  with the tables that do not, e.g. *2 tables do not use InnoDB: payments (MyISAM), people (MyISAM)*, and a system
  notification. That happens after a move to another server when the tables were imported into a database whose
  default is MyISAM.
- **Convert the tables to InnoDB** (button under the error, administrators): Kasmin makes a backup first and converts
  the tables one by one (`ALTER TABLE … ENGINE = InnoDB`); the data stay as they are. Foreign keys that MyISAM ignored
  are not added afterwards. With phpMyAdmin the same is *Operations → Table options → Storage Engine → InnoDB* for
  every table listed.
- **The update to 0.34** converts such tables by itself, after the backup of the update and before its new tables: they
  have foreign keys to *people*, *groups*, *roles* and *events*, which InnoDB refuses towards a MyISAM table (the update
  would stop half way, and the button above cannot be reached while an update is pending).

SQLite (tests, small trial installations) has no storage engines; the checks are skipped there.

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
[installation page](../operations/installation.md#disclaimer). If it ever changes in substance, it is asked for again.

## Updating

On ordinary web hosting any administrator can update Kasmin on the system page. *Check for updates* lists **every
newer version** – if there are several, choose the one to update to (the newest is chosen to begin with; versions in
between need not be installed first, and an older version cannot be installed again). Below the choice the page shows
**everything that changes** between the installed and the chosen version, taken from the changelog, and the
requirements of that version (PHP version, extensions, functions, write permissions, disk space and, since 0.46.2, the
version of the database server the new version needs). *Update to … now* downloads the package – only from the
releases of Kasmin on GitHub (`https://github.com/kasmin-org/kasmin/releases/download/…`) and only over HTTPS, also when
GitHub redirects the download (since 0.46.3, as the set-up script) – and verifies its checksum, backs up the database and the program files, replaces the files (restoring the old ones if anything fails),
empties OPcache ([why](upgrading.md#opcache-after-an-update)) and then updates the database in a second step.

**Asking GitHub for new versions (since 0.47.1).** GitHub answers at most **60 requests per hour from one IP address**
(without a login), and on shared hosting the installations of many customers leave through the same address. So Kasmin
asks carefully: since 0.47.2 the cron job asks **once a day, a few minutes before the time of the automatic update**
(05:00 for new installations) – details in [Upgrading → Checking for new versions](upgrading.md#checking-for-new-versions-since-0471).
The system status shows it as *Update check (GitHub)*: *Last asked 9 hours ago. 1 request in the last 24 hours. GitHub
allows 59 more this hour from this address. Next check at 03/04/2027 04:47 (once a day, shortly before the time of the
automatic update, 05:00).* – after a failure the next check is an hour later (once more that day) –, or, as a warning, *GitHub limit reached (IP
address shared with other customers of the hoster), next check at 15:10.*

**Docker:** the in-place update is disabled. Pull the new image (e.g. `ghcr.io/kasmin-org/kasmin:latest`) and
recreate the container; the database upgrade runs with `php artisan kasmin:upgrade` (or the upgrade hook).

## Finding a setting

Every settings page has a search field at the top: *Administration → Global settings*, *Administration → Organisation*,
*Administration → E-mail sending*, *Communication → Newsletter*, *Finance → Settings → Invoices* and
*Finance → Settings → Accounting*. Type a word (e.g. *IBAN* or *retention*):

1. **First the open page.** Only the matching settings and sections stay visible; nothing is sent to the server.
2. **Then all settings pages** (since package 02e). If nothing on the open page matches, the field lists the matches on the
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
version that is installed and in the language of the interface. The pages of the area Accounting have the button **Guide** at
the top right instead, which opens the matching section ([Accounting](accounting.md)).

Every page of the navigation also explains itself: between its title and *Help for this page* stand one to three sentences on
what the page is for, with two examples from different areas – on *Events → Event series*, for instance: “A series brings
together events that repeat – e.g. the holiday camp every year or the weekly choir rehearsal.” The dashboard does the same;
pages to create, edit or view a single record do not, their title says what they are. The texts are translated like every
other text of the interface (`lang/<language>/admin.php`, key `explanations`).

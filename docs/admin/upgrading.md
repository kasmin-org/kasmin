# Upgrading Kasmin

Kasmin only upgrades; there are no downgrades.

1. Install the new version (*Administration → System → Update*, the release ZIP via the installer, or a new Docker image tag).
2. Until the database is upgraded, the login page shows a notice, and **only administrators can log in**. Everything else waits.
3. Log in as administrator with a new login link and press **Upgrade now**. Kasmin writes a compressed backup of the database to
   `storage/app/private/backups` first, then upgrades the database and records the new version. This can take a few minutes; only one
   upgrade runs at a time. If it does not finish, the page shows the details and can be tried again.

While the files of a new version are put in place, visitors see a short page "Kasmin is being updated" (HTTP 503) instead of errors from
half-replaced files; it disappears by itself.

No command line is needed. Where there is one, `php artisan kasmin:upgrade` does the same, `php artisan kasmin:status` shows the
versions, and deployment scripts can call `POST /system/hooks/upgrade` (see [Hosting](hosting.md)). Docker upgrades by itself at the start.

**Upgrade to 0.34 (BREAKING): the person is the login.** The table of accounts goes away; its fields and every reference move to
the people ([Login](login.md#upgrade-from-033-breaking)). Administrators log in during the pending upgrade as usual and stay
logged in afterwards. All other sessions and remembered devices of the versions before end: everybody else logs in again with a
new link or code. No command line is needed.

**Upgrade to 0.47.1.** Nothing to do. The update changes the file `.env` itself where it still has what older versions
wrote, and names it in its report (the page at the end of the update, the mail of the automatic update, the audit log):
`LOG_STACK=single` → `daily` and `LOG_LEVEL=debug` → `warning` in production, only these exact old values
([System → Error details and the log](system.md#error-details-and-the-log)), and the line `KASMIN_INSTALL_TOKEN`, which has
had no use since the installation ([Installation → The one-time token](../operations/installation.md#the-one-time-token-of-install)).
Every other line stays as it is. From then on GitHub is asked for new versions at most once per hour
([below](#checking-for-new-versions-since-0471)); right after the update the list of versions is empty until the cron job
has asked once (within a minute).

**Upgrade to 0.47.2.** Nothing to do. The cron job asks GitHub for new versions **once a day** instead of once per hour, a
few minutes before the time of the automatic update ([below](#checking-for-new-versions-since-0471)). That time is now
**05:00 for new installations**; an existing installation keeps the time it had (04:00, unless you chose another one) – you
can change it in *Global settings → Automatic updates*. An old database server is now a red error with a notification
([Hosting → Database versions](../operations/hosting.md#database-versions-since-0462)).

**Upgrade to 0.49.** Nothing to do. The event folder with more than 30 participants is now made in the background in blocks
([Lists → Event folder](lists.md#up-to-30-children-at-once-more-in-the-background-since-049)) and no longer needs 256 MB: its
button is never greyed out any more, and the line *Event folder* of the system status is gone. `public/.user.ini` stays as room
for large exports ([why](../operations/hosting.md#256-mb-as-room-publicuserini)). **BREAKING** for scripts: `GET /events/{id}/camp-folder`
of a camp of more than 30 participants answers `422` (`"error": "too_large"`) – start it with
`POST /events/{id}/camp-folder/jobs` ([API](api.md#lists-of-an-event)).

**Upgrade after 0.49: spaces at the beginning and end of stored values.** Nothing to do. Input is trimmed on every way in from
now on, and a migration cleans what was stored before; its report (the output on the upgrade page, the page at the end of a
self-update, the mail of the automatic update) names how many values changed, and the people whose value was left because it
would then equal another e-mail address or unique field value
([Data protection](privacy.md#spaces-at-the-beginning-and-end-of-input)).

**Upgrade to 0.48.** Nothing to do – the cron job stays as it is (`php artisan schedule:run` or the web address). Its tasks
now share one time budget per call, which Kasmin measures at your hoster once a day; until the first measurement (after a few
calls) the budget is 25 seconds ([Hosting → The cron job](../operations/cron.md#one-call-one-time-budget-for-all-tasks-since-048)).
Without `proc_open()` the tasks now run in the call itself instead of not at all. The package brings `public/.user.ini`
(`memory_limit = 256M`, for the event folder until 0.49, since then as room; [why](../operations/hosting.md#256-mb-as-room-publicuserini)) – PHP may notice it only after up
to 5 minutes. An installation that never chose the time of the automatic update moves from 04:00 to **05:00** (a time you
chose stays).

**Upgrade to 0.46.2: security patch.** Nothing to do in the browser besides *Upgrade now*. What changes for an
installation that exists:

- The database: a migration repairs eight time columns on servers that gave them *"set to now on every change"* (MariaDB
  before 10.10, see [Hosting → Database versions](../operations/hosting.md#database-versions-since-0462)). **BREAKING:** MariaDB before
  10.11 and MySQL before 8.4 are no longer supported – such an installation keeps working with a warning in the system
  status, a new installation there is refused.
- The `.htaccess` files that protect the folders outside `public/` are written by themselves at the first request of the new
  version ([Hosting → The folder of the domain](hosting.md#the-folder-of-the-domain-public)). Look at the new status item
  *Files outside public/*.
- The log: if the system status shows the warning *Log*, change `LOG_STACK=daily` and `LOG_LEVEL=warning` in `.env`
  ([System → Error details and the log](system.md#error-details-and-the-log)) – since 0.47.1 the update does it itself.
- Encrypted backups are written in a new format with an integrity check; older `.enc` files are still opened (below).

### OPcache after an update

PHP keeps the compiled program files in memory (**OPcache**). Many hosters switch off the check for changed files
(`opcache.validate_timestamps=0`) or check only every few minutes. After an update the old compiled code of changed
files would then keep running next to the new one – errors that come and go – until PHP is restarted, which nobody can
do on shared hosting. Since 0.46.2 the update **empties OPcache** (`opcache_reset()`) right after the files are replaced
and once more before the database is upgraded. The system status shows OPcache: *on, changed files are noticed after 2 s.
An update empties it.* If the hoster has switched `opcache_reset()` off, the status says so; then ask the hoster to
restart PHP after an update if errors appear.

### Signature of the packages

Every release package of Kasmin is **signed** by the release workflow of the project (minisign, Ed25519). The update checks two
things before it backs up anything or replaces a file:

```text
download kasmin-v1.2.0.zip
  1. SHA-256 checksum (kasmin-v1.2.0.zip.sha256)  -> finds a damaged download
  2. signature        (kasmin-v1.2.0.zip.minisig) -> must verify with the public key built into
                                                     your installed version: only the project
                                                     can sign, a replaced package is refused
backup, replace the files ...
```

**One update at a time** (since 0.64.1): the automatic update, the update hook and the update page never run at the same time.
An update started while another one runs stops at once with *Another update is running right now – try again in a few
minutes.* and changes nothing. Each run keeps its package in a folder of its own (`storage/app/updates/run-…`, removed at the
end), so the package that was checked is exactly the one that is unpacked – before, a second run downloaded into the same
file and could replace the checked package before the first run unpacked it.

The public key comes with the code of Kasmin, not from GitHub: whoever replaced a package on GitHub cannot replace the key in
your installation. The signature also names the file it is for, so the package of another version is refused as well.

**The system status** shows the line *Signature of updates*:

- *not checked yet* (info): your version has no public key yet – the versions before the first signed release. The update
  checks the checksum only, as before. Nothing to do; the line turns green with the first version that has the key.
- *on* (green), with the id of the key: every update is checked.
- red, *the PHP extension sodium is missing*: Kasmin cannot check signatures, so **no update can be installed**. sodium is
  part of every PHP since 7.2, but some hosters switch it off – ask yours to switch it on (often a checkbox in the PHP
  settings of the control panel).
- red, *the public key … is not valid*: the files of Kasmin were changed. Install the files of your version again.

**When the update refuses a package**, it stops with *Signature invalid – the package was not installed:* and the reason. Your
installation stays as it was, and the audit log has the entry `system.update_signature_failed` (version, reason, key id); the
automatic update mails the message to the administrators.

| Reason | What it means | What to do |
| --- | --- | --- |
| the signature does not match the package | the package was changed after it was signed (or the download broke in a way the checksum missed) | try again later; if it stays, do not install it and tell the project (security advisory on GitHub) |
| signed with a key Kasmin does not know | the package was signed with another key – after a change of the key, or by somebody else | update to the version in between first (the update page offers every newer version); otherwise tell the project |
| the signature belongs to another package | a signature of another version was put next to this package | as above: do not install it, tell the project |
| the trusted comment was changed | the signature file was edited | as above |
| the signature could not be downloaded | GitHub did not answer, or the release has no `.minisig` | try again later; a new release without a signature is not offered at all |

You can check a package by hand as well: `php artisan kasmin:release:verify kasmin-v1.2.0.zip` (the file
`kasmin-v1.2.0.zip.minisig` next to it), or with minisign itself – see
[Signing releases](../development/signing.md#verify-a-package-by-hand). The command ends with code 0 only for a valid
signature; a version without a public key yet says *the package was not verified* and ends with code 1 (before 0.64.1: code 0
with a warning). The Docker image is signed differently (cosign):
[Docker → Verify the image](docker.md#verify-the-image).

## Automatic updates

*Administration → Global settings → Automatic updates* (administrators, not in Docker – there the switch is locked, shows *off* and says *Not available in Docker – update the container image*; **on by default**, can be switched off): a new version is installed by
the cron job once it has been out for the configured number of days (default 10), at the configured time of day (default **05:00** for
all installations since 0.48 that never chose another one; in the time zone of the settings). A few minutes before that time the cron job asks
GitHub for new versions (once a day, also when automatic updates are switched off – the notification about a new version
needs it as well). A backup of the database and the program files is made first.

- Two days before, all administrators get a notice with the date.
- If a newer version is released in between, the planned update is cancelled, the administrators are told, and the waiting time starts
  again for the newer version. So a version that is corrected shortly after is never installed.
- Afterwards the administrators get a mail with the changes. If the update did not work, the previous version keeps running, the
  administrators are told, and it is tried again the next night.

### Checking for new versions (since 0.47.1)

Kasmin learns about new versions from the list of releases on GitHub. GitHub answers at most **60 requests per hour from
one IP address** without a login – and on shared hosting the sites of many customers leave through the same address, so
the others use up the same 60. Until 0.47.0 a failed request was not remembered: once the limit was reached, every run of
the cron job asked again, every minute, and the limit never recovered. Now:

- **The cron job asks once a day** (since 0.47.2; at most once per hour in 0.47.1) – one request for the whole list, **a few
  minutes before the time of the automatic update** (see below), so that the automatic update right after it works with a
  fresh list. A failure (no answer, an error of GitHub, a reached limit, an answer that is no list of
  releases – e.g. the login page of a proxy; the last list then stays) is tried **once more that day**, an hour later
  (or when GitHub's limit ends, if that is later); then not again before the next night. An installation that has never
  asked (just installed, or just updated from before 0.47.1) asks at the next run of the cron job. The system status, the update page, the automatic update and the notifications only read the list of
  the last successful check, which is stored in the database; opening a page never asks GitHub.
- **GitHub's limit headers are read** (`X-RateLimit-Remaining`, `X-RateLimit-Reset`). When no request is left, nobody asks
  again before the time GitHub names – not the cron job, not *Check for updates*, not the update hook of a pipeline.
  GitHub counts per hour, so this is never more than an hour away; a time further away (the clock of the server is wrong)
  counts as one hour, and a last check stored in the future (the clock was set back) is not waited for.
- **Every request is counted** for 24 hours. The system status shows the count, how many requests GitHub still allows,
  and when the next check is; when the limit is reached, a **warning** *GitHub limit reached (IP address shared with other
  customers of the hoster), next check at 15:10*.
- ***Check for updates*** on the update page asks once more – one request, counted, at most once a minute (a double click
  asks once), never while the limit is reached; the page then says so and shows the versions of the last check. An
  answered check by hand **after** the time of the nightly check counts as that night's check (a failed nightly check is
  then not tried again); one **before** it does not: the cron job still asks at its time, e.g. at 04:47 after a check by
  hand at 23:00 – the automatic update gets the freshest list.
- **The update hook** (`POST /system/hooks/update`, used by deployment pipelines) **always asks** (since 0.47.2; before at
  most once a minute) – one request, counted –, so a release published a minute ago is found even if the cron job asked
  just before. Only a reached limit of GitHub stops it; then it uses the list of the last check and its answer says so
  (`"github": "GitHub rate limit reached until …"`). Since 0.48 the field `github` names **every** check that brought no
  fresh list, so that a pipeline sees why nothing newer was found:

  | `github` in the answer | Meaning |
  |---|---|
  | `GitHub rate limit reached until 2027-03-01T13:20:00+00:00; …` | not asked: GitHub's limit for the address of the server is used up |
  | `Check of GitHub failed: GitHub answered with HTTP 500; …` | GitHub answered with an error (any HTTP status, e.g. 502, 503) |
  | `Check of GitHub failed: no answer from GitHub (timeout or no connection: ConnectionException); …` | no answer within 10 seconds, or the server cannot reach GitHub (firewall of the hoster, DNS) |
  | `Check of GitHub failed: GitHub answered with something that is no list of releases …; …` | an answer that is no list – a proxy or a login portal of the network in between |
  | `GitHub was not asked (another check was running at the same time); …` | the cron job asked at the same moment and did not finish within 15 seconds |

  Every text ends with "the list of the last check was used"; the field is missing when the check worked.

**When exactly (since 0.47.2).** The nightly check starts **20 minutes before the time of the automatic update, plus an
offset of 0 to 14 minutes** that is fixed for each installation (it is derived from the key of the installation, so it never
changes, and it differs between installations). With the default 05:00 an installation asks between 04:40 and 04:54 – always
at the same minute, e.g. 04:47 –, and the cron job (every 5 minutes) does it at its first run from that minute on. So the
installations of many customers behind the same address of a hoster do not all ask GitHub in the same minute. If you change
the time of the automatic update, the check moves with it (22:30 → between 22:10 and 22:24). It also runs when automatic
updates are switched off: the system status and the notification about a new version need the list as well.

```text
               04:47              05:00                       next day 04:47
cron job       ask GitHub ──────► automatic update (if due) ── … ──► ask GitHub …
               │ failed?
               └──► 05:47 once more ──► (failed again: next night)
page           reads the stored list – never asks
"Check"        ask (counted, ≥ 1 min apart; not while the limit lasts)
update hook    ask (counted, every call; not while the limit lasts)
```

Example: a hoster whose address is shared by 200 sites, 30 of them running Kasmin – each asks once a day, 30 requests in
24 hours (at most 60 with a retry each), spread over 15 minutes: far below the 60 per hour. With 0.47.1 it was 720 requests
a day, before 0.47.1 one installation alone asked up to 60 times an hour after the first failure. The automatic update does
not wait for a check: it installs the newest version of the last successful check once its days are over. A new release is
therefore known at the latest the night after it was published (or at once with *Check for updates*).

## Update history

*Administration → Updates* lists below the update every update of this installation, newest first: the **date**, **from →
to**, **how** (*Automatic update*, *Update in Kasmin*, *Files replaced by hand*), **done** or **failed**, and with *Show
report* the full report – the backup, what the update changed in the data and in `.env`, and the changes of the versions in
between. The entries are kept for good. The report can name people, so only administrators see the history.

[Technical details →](../operations/update-history.md)

## Why Kasmin refuses to start after a downgrade

If the database was upgraded by a newer Kasmin version, older code must not work with it: it could misread or
damage data. In this case Kasmin stops all web requests and most commands and shows "Database is newer than this
version". Install the newer version again. Commands that would take the schema backwards (`migrate:rollback`,
`migrate:fresh`, …) are disabled outside development and test environments.

## Backups

Kasmin writes a database backup every night (02:30, needs the cron job) to `storage/app/private/backups` and keeps the last 7 daily ones
(*Administration → Global settings → Keep daily backups*); backups before upgrades are kept. *Administration → System → System status* shows the last one. `php artisan kasmin:backup`
makes one at once. **Copy the backups to another place too**: they are on the same server, and they contain personal data. Uploaded files
and the `.env` file with the `APP_KEY` are not included; without this key, encrypted data such as safety sheets cannot be read.
**Save the key once, apart from the backups**: *Administration → System → Backups → Save the key* (on this page since the feedback round 02e) shows it or downloads it
as a file encrypted with a password of your choice – see [System → Saving the key](system.md#saving-the-key).

### Backups in the browser

*Administration → System → Backups* (administrators): **Back up now**, **Download** a backup, and – once a passphrase is set –
**Download encrypted**. Every download is recorded in the audit log.

### A copy outside the server

A backup on the same server does not help if the server is lost. *Administration → Global settings → Backup outside the server*:

| Setting | Meaning |
|---|---|
| Address of the folder | a folder of a storage service that speaks **WebDAV**, `https://` only – e.g. Nextcloud (`https://cloud.example.org/remote.php/dav/files/NAME/backups`) or a storage box |
| User name, password | of the storage; use an app password if the service offers one |
| Passphrase | at least 12 characters; **write it down outside of Kasmin** – without it the copies cannot be opened |

Every night (and with *Back up now*) the backup is encrypted with the passphrase and sent there; as many copies are kept as daily backups.
The system status shows when the last copy was sent, and an error if it failed. Password and passphrase are stored encrypted and are never
shown again.

**Open a copy again**: *System status → Backups → Open an encrypted backup*: upload the `.enc` file, get the `.sql.gz` back.

**The format (since 0.46.2):** AES-256 with a key made from the passphrase by PBKDF2-SHA256 with **600,000 rounds** (the
recommendation of OWASP), and an **HMAC-SHA256 over the whole file** (encrypt, then MAC): a file that was changed – one bit is
enough – is refused before anything is decrypted, with the message *wrong passphrase, a changed or damaged file …* (with a
wrong passphrase the check fails in the same way). The file starts with the line `KASMIN-BACKUP-2` and the check (81 bytes),
followed by an ordinary OpenSSL file. Without Kasmin (this skips the check):

```
tail -c +82 FILE.sql.gz.enc | openssl enc -d -aes-256-cbc -pbkdf2 -iter 600000 -md sha256 -out FILE.sql.gz
```

Copies made before 0.46.2 (100,000 rounds, no check) are still opened by Kasmin; without Kasmin:
`openssl enc -d -aes-256-cbc -pbkdf2 -iter 100000 -md sha256 -in FILE.sql.gz.enc -out FILE.sql.gz`.

### Restore a backup

**In the browser** (administrators, MySQL and MariaDB): *Administration → System → Backups → Restore a backup*. Choose a backup of the
server or upload a file (`.sql.gz`, or an encrypted `.enc` with its passphrase), type the word shown and confirm. Kasmin checks that the
file is a complete backup of the same kind of database, saves the current state as a backup named `before-restore`, replaces everything in
the database and asks everybody to log in again. If the backup is older than the installed version, the upgrade notice appears and an
administrator starts the upgrade as usual. A backup from before 0.64 keeps its times also on a database server that does not
run in UTC (since 0.64.2, see [the change to UTC](system.md#the-change-to-utc-update-to-package-11)). Uploaded files and the `.env` file with the `APP_KEY` are not part of a backup: restoring on
another server needs the same key, otherwise encrypted data such as safety sheets cannot be read.

**Only the tables of Kasmin (since 0.66).** A backup holds only the tables of the installation, and a restore drops and
creates only those: in a database shared with other applications their tables stay as they are. A backup of an installation
with another [prefix of the tables](database.md) is refused, and so is a backup made before 0.66 that also contains tables
of other applications (107B: never restored in part; clean it by hand or import it into a database of its own). See [Database → Backups and restores in a shared database](database.md#backups-and-restores-in-a-shared-database).

**Only what a backup of Kasmin contains (since 0.46.2).** Before anything is changed, Kasmin reads the whole file and checks
every statement against the list of what its backups consist of: `SET NAMES`, `SET FOREIGN_KEY_CHECKS`, `SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO'`, `SET time_zone='+00:00'` (since 0.64.2),
`DROP TABLE IF EXISTS`, `CREATE TABLE` (InnoDB, MyISAM or Aria, named once – without `SELECT`, folders or connections to other servers) and
`INSERT INTO` with plain values. Anything else – `GRANT`, `CREATE TRIGGER`, `SELECT … INTO OUTFILE`, a table that reads files
of the server – stops the restore with *This is not a backup of Kasmin: statement 7 ("GRANT ALL …") is not one Kasmin writes.
Nothing was changed.* A file that was prepared or slipped to an administrator can therefore not do more than a backup can.
The check reads every statement the way the database server does: a comment, a text in double quotes or another SQL mode
(they could hide SQL from the check) is refused, too – Kasmin never writes them. So is a second storage engine in a
`CREATE TABLE`, however it is written (`ENGINE=InnoDB ENGINE 'CONNECT'`: the server takes the last one; since 0.46.3). A backup edited by hand (e.g. with
phpMyAdmin) may be refused for the same reason; restore it with the database tools then. Since 0.66 a foreign key of a
table of Kasmin may only refer to another table of Kasmin of the same installation
([Database](database.md#backups-and-restores-in-a-shared-database)).

**Without Kasmin** (e.g. when the installation does not start):

Restoring replaces **all** data of the target database. Stop Kasmin first (maintenance mode or stop the container), and keep a copy of the
current state. A complete backup ends with the line `-- End of backup`.

```
zcat kasmin-daily-….sql.gz | mysql -u USER -p DATABASE          # or mariadb; phpMyAdmin: Import
```

Backups made before 0.16 need the foreign key checks switched off by hand:

```
(echo "SET FOREIGN_KEY_CHECKS=0;"; zcat kasmin-….sql.gz) | mysql -u USER -p DATABASE
```

Afterwards run `php artisan kasmin:upgrade`. The `APP_KEY` in `.env` must be the one the backup was made with – the saved key
(see [Restoring with backup and key](system.md#restoring-with-backup-and-key)).

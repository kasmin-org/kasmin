# Upgrading Kasmin

Kasmin only goes forward: a newer version replaces an older one, never the other way round.

| You have | What to do |
| --- | --- |
| version 0.66 or newer | install the new version, then *Upgrade now* ([How an update works](#how-an-update-works)) |
| a version before 0.66 | a [new installation](#from-a-version-before-066-a-new-installation); the old one cannot be updated |

## From a version before 0.66: a new installation

Version 0.66 builds its database anew. The database and the backups of a version before it cannot be taken over – not by an
update, not by restoring a backup. What you see when you try:

- The update page of the old version does not offer the button. In its list of requirements stands *✗ PHP extension Kasmin
  0.66 needs a new installation, see docs/installation/upgrading.md*. The automatic update mails every night that it did not work.
- If the files were replaced by hand, or a container starts with a newer image, every page shows *The database is from a version
  before 0.66*. **Nothing is changed or deleted**: with the files (or the image) of the old version everything works again.
- *Restore a backup* refuses a backup of an older version, also before anything is changed.

What to do:

1. In the old installation switch off *Administration → Global settings → Automatic updates*.
2. Take out what you want to keep: lists of people as a file (*People → Export*), forms as a file (*Forms → Export*). Make a
   last backup and save it together with the key and the ZIP of the old version, if you may have to look something up later.
3. Install the new version next to the old one, as described in [Installation](technical/installer.md): a folder of
   its own, and an empty database – or the same database, when the two use different
   [prefixes of the tables](technical/database.md) (the proposal `kasmin_` is new since 0.66). In Docker: new volumes.
4. Bring the people in again with the [import](../people/import.md), and the forms with *Forms → Import*. Invoices, bookings,
   registrations and the audit log stay in the old installation.
5. Delete the old installation when you no longer need it. It holds personal data.

## How an update works

1. Install the new version (*Administration → Updates*, the release ZIP via the installer, or a new Docker image tag).
2. Until the database is upgraded, the login page shows a notice, and **only administrators can log in**. Everything else waits.
3. Log in as administrator with a new login link and press **Upgrade now**. Kasmin writes a compressed backup of the database to
   `storage/app/private/backups` first, then upgrades the database and records the new version. This can take a few minutes; only one
   upgrade runs at a time. If it does not finish, the page shows the details and can be tried again.

While the files of a new version are put in place, visitors see a short page "Kasmin is being updated" (HTTP 503) instead of errors from
half-replaced files; it disappears by itself.

No command line is needed. Where there is one, `php artisan kasmin:upgrade` does the same, `php artisan kasmin:status` shows the
versions, and deployment scripts can call `POST /system/hooks/upgrade` (see [Hosting](overview.md)). Docker upgrades by itself at the start.

You can go straight to the newest version. Should a version need another one in between first, the update page says so before
it changes anything, with the oldest version it can be installed over (`minimum_from` in the file `requirements.json` of the
release).

### OPcache after an update

PHP keeps the compiled program files in memory (**OPcache**). Many hosters switch off the check for changed files
(`opcache.validate_timestamps=0`) or check only every few minutes. After an update the old compiled code of changed
files would then keep running next to the new one – errors that come and go – until PHP is restarted, which nobody can
do on shared hosting. So the update **empties OPcache** (`opcache_reset()`) right after the files are replaced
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

**One update at a time**: the automatic update, the update hook and the update page never run at the same time.
An update started while another one runs stops at once with *Another update is running right now – try again in a few
minutes.* and changes nothing. Each run keeps its package in a folder of its own (`storage/app/updates/run-…`, removed at the
end), so the package that was checked is exactly the one that is unpacked.

The public key comes with the code of Kasmin, not from GitHub: whoever replaced a package on GitHub cannot replace the key in
your installation. The signature also names the file it is for, so the package of another version is refused as well.

**The system status** shows the line *Signature of updates*:

- *not checked yet* (info): your version has no public key yet. The update checks the checksum only. Nothing to do; the line
  turns green with the first version that has the key.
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
signature; a version without a public key yet says *the package was not verified* and ends with code 1. The Docker image is
signed differently (cosign): [Docker → Verify the image](docker.md#verify-the-image).

## Automatic updates

*Administration → Global settings → Automatic updates* (administrators, not in Docker – there the switch is locked, shows *off* and says *Not available in Docker – update the container image*; **on by default**, can be switched off): a new version is installed by
the cron job once it has been out for the configured number of days (default 10), at the configured time of day (default **05:00**,
in the time zone of the settings). A few minutes before that time the cron job asks
GitHub for new versions (once a day, also when automatic updates are switched off – the notification about a new version
needs it as well). A backup of the database and the program files is made first.

- Two days before, all administrators get a notice with the date.
- If a newer version is released in between, the planned update is cancelled, the administrators are told, and the waiting time starts
  again for the newer version. So a version that is corrected shortly after is never installed.
- Afterwards the administrators get a mail with the changes. If the update did not work, the previous version keeps running, the
  administrators are told, and it is tried again the next night.

### Checking for new versions

Kasmin learns about new versions from the list of releases on GitHub. GitHub answers at most **60 requests per hour from
one IP address** without a login – and on shared hosting the sites of many customers leave through the same address, so
the others use up the same 60. Therefore Kasmin asks rarely:

- **The cron job asks once a day** – one request for the whole list, **a few minutes before the time of the automatic
  update**, so that the automatic update right after it works with a fresh list. A failure (no answer, an error of GitHub, a
  reached limit, an answer that is no list of releases – e.g. the login page of a proxy; the last list then stays) is tried
  **once more that day**, an hour later (or when GitHub's limit ends, if that is later); then not again before the next night.
  A new installation asks at the first run of the cron job. The system status, the update page, the automatic update and the
  notifications only read the list of the last successful check, which is stored in the database; opening a page never asks GitHub.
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
- **The update hook** (`POST /system/hooks/update`, used by deployment pipelines) **always asks** – one request, counted –, so
  a release published a minute ago is found even if the cron job asked just before. Only a reached limit of GitHub stops it;
  then it uses the list of the last check. The field `github` of its answer names every check that brought no fresh list, so
  that a pipeline sees why nothing newer was found:

  | `github` in the answer | Meaning |
  |---|---|
  | `GitHub rate limit reached until 2027-03-01T13:20:00+00:00; …` | not asked: GitHub's limit for the address of the server is used up |
  | `Check of GitHub failed: GitHub answered with HTTP 500; …` | GitHub answered with an error (any HTTP status, e.g. 502, 503) |
  | `Check of GitHub failed: no answer from GitHub (timeout or no connection: ConnectionException); …` | no answer within 10 seconds, or the server cannot reach GitHub (firewall of the hoster, DNS) |
  | `Check of GitHub failed: GitHub answered with something that is no list of releases …; …` | an answer that is no list – a proxy or a login portal of the network in between |
  | `GitHub was not asked (another check was running at the same time); …` | the cron job asked at the same moment and did not finish within 15 seconds |

  Every text ends with "the list of the last check was used"; the field is missing when the check worked.

**When exactly.** The nightly check starts **20 minutes before the time of the automatic update, plus an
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
24 hours (at most 60 with a retry each), spread over 15 minutes: far below the 60 per hour. The automatic update does
not wait for a check: it installs the newest version of the last successful check once its days are over. A new release is
therefore known at the latest the night after it was published (or at once with *Check for updates*).

## Update history

*Administration → Updates* lists below the update every update of this installation, newest first: the **date**, **from →
to**, **how** (*Automatic update*, *Update in Kasmin*, *Files replaced by hand*), **done** or **failed**, and with *Show
report* the full report – the backup, what the update changed in the data, and the changes of the versions in between. The entries are kept for good. The report can name people, so only administrators see the history.

[Technical details →](../administration/privacy.md)

## Why Kasmin refuses to start after a downgrade

If the database was upgraded by a newer Kasmin version, older code must not work with it: it could misread or
damage data. In this case Kasmin stops all web requests and most commands and shows "Database is newer than this
version". Install the newer version again. Commands that would take the schema backwards (`migrate:rollback`,
`migrate:fresh`, …) are disabled outside development and test environments.

## Updating

On ordinary web hosting any administrator can update Kasmin on the system page. *Check for updates* lists **every
newer version** – if there are several, choose the one to update to (the newest is chosen to begin with; versions in
between need not be installed first, and an older version cannot be installed again). Below the choice the page shows
**everything that changes** between the installed and the chosen version, taken from the changelog, and the
requirements of that version (PHP version, extensions, functions, write permissions, disk space and the
version of the database server the new version needs). *Update to … now* downloads the package – only from the
releases of Kasmin on GitHub (`https://github.com/kasmin-org/kasmin/releases/download/…`) and only over HTTPS, also when
GitHub redirects the download (as the set-up script) – and verifies its checksum, backs up the database and the program files, replaces the files (restoring the old ones if anything fails),
empties OPcache ([why](#opcache-after-an-update)) and then updates the database in a second step.

**Asking GitHub for new versions.** GitHub answers at most **60 requests per hour from one IP address**
(without a login), and on shared hosting the installations of many customers leave through the same address. So Kasmin
asks carefully: the cron job asks **once a day, a few minutes before the time of the automatic update**
(05:00 for new installations) – details in [Upgrading → Checking for new versions](#checking-for-new-versions).
The system status shows it as *Update check (GitHub)*: *Last asked 9 hours ago. 1 request in the last 24 hours. GitHub
allows 59 more this hour from this address. Next check at 03/04/2027 04:47 (once a day, shortly before the time of the
automatic update, 05:00).* – after a failure the next check is an hour later (once more that day) –, or, as a warning, *GitHub limit reached (IP
address shared with other customers of the hoster), next check at 15:10.*

**Docker:** the in-place update is disabled. Pull the new image (e.g. `ghcr.io/kasmin-org/kasmin:latest`) and
recreate the container; the database upgrade runs with `php artisan kasmin:upgrade` (or the upgrade hook).

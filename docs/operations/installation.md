# Installation – technical details

> **⚠️ Kasmin is under development and should not be used yet.** A first version that is suitable for tests and for
> real use is planned for January 2027 at the latest; the [README](https://github.com/kasmin-org/kasmin#readme) will
> then name the version from which on that is the case. Until then a version may change or drop data structures without
> a way to upgrade.

Kasmin is an open-source **association management for organisations with events, especially children's and youth
camps**: people, legal guardians and children, memberships, events with registrations, waitlists and safety sheets, invoices,
accounting and mailings. Clubs without children's camps use it as well – the camp is its strength, not a condition.

> **Minimum requirements**
>
> - **PHP 8.3** or newer (8.3–8.6; 8.6 is still experimental) with the usual extensions
> - **`memory_limit` 128 MB** – **256 MB recommended** as room (the shipped `public/.user.ini` asks for them); every
>   function works with 128 MB – tested automatically; the attendance and participant
>   lists of one event as PDF up to about **650 participants** ([measured](hosting.md#how-many-participants-fit-into-128-mb))
> - **`max_execution_time` 30 seconds** – long tasks (imports, numbers, the mail queue) work in blocks of 20 seconds
> - **MariaDB 10.11 or MySQL 8.4** or newer with **InnoDB** (the standard of both; the installers refuse an older server and
>   a server without InnoDB – [why](hosting.md#database-versions))
> - a **cron job – mandatory**: every 5 minutes (every minute is faster), as a command or as a web address; without it no mail
>   leaves Kasmin ([what fails](cron.md#without-a-cron-job-kasmin-does-not-work))
> - **JavaScript** in the browser for the administration, and in the portal and the public forms for self-registration, e-mail
>   fields and some field types ([which](hosting.md#javascript)); the rest of the portal works without
>
> Why, with measured numbers, and the full list of extensions: [Hosting](hosting.md#what-the-server-must-offer); the
> set-up script checks it before it starts, the system status afterwards.

## On ordinary web hosting (recommended way)

The short guide with every click is [Installation on web hosting](../getting-started/web-hosting.md). This section explains
how the installation works underneath – the wizard, its seven steps, why each one is built this way and where its limits are.

### One wizard, two parts

The installation is **one wizard with one bar of seven steps**. Steps 1–3 run in the set-up script `kasmin-setup.php`,
because there is no Kasmin yet that could show them; steps 4–7 run in the web installer `/install` of the Kasmin that was just
unpacked. Every answer is asked **once**.

```text
 kasmin-setup.php                               /install (Kasmin)
 ┌────────────────┬──────────────┬─────────┐    ┌──────────────┬─────────────┬───────────────┬─────────────────────┐
 │ 1 Requirements │ 2 Database   │ 3 Version│ ─▶ │ 4 Organisation│ 5 Mail server│ 6 Administrator│ 7 Content, accounting│
 │  + disclaimer  │  + access    │  download│    │  name, public │  proposals,  │  name, e-mail  │  with/without        │
 │                │    code      │  in parts│    │  address      │  login check │                │  children; "No"      │
 └────────────────┴──────────────┴─────────┘    └──────────────┴─────────────┴───────────────┴─────────────────────┘
                     writes .env + one-time token ──▶ POST /install/handover
```

- **Forward only after a valid step, back at any time.** A step whose steps before are not done is no link in the bar and
  cannot be opened by its address either (the script checks it in the session, the web installer in its session).
- **Each step explains itself** (a short text in German or English) and links to this documentation.
- The set-up script deletes itself at the end and hands the **one-time token** over to `/install` in a POST request; from then
  on the bar shows steps 1–3 as done, without links (the script is gone).

### Step 1: requirements and disclaimer

The list is compact: **PHP with its version**, the **PHP extensions** (one line "17 of 17 available", the details open with a
click, open by themselves when one is missing) and the **permission to write** to the folder. Below it the **disclaimer** is
confirmed – already in the very first installer; `/install` stores the confirmation with the first person with administration
rights (the line `KASMIN_DISCLAIMER_ACCEPTED` in `.env` carries it over and is removed afterwards).

**One source for the requirements:** `requirements.json` in the root of the code (PHP version, extensions, memory, the oldest
MariaDB and MySQL). Kasmin reads it (`App\Support\Install\Requirements`), `php artisan kasmin:requirements` prints it, and
the release workflow **builds it into the set-up script** of the release (`installer/build-setup.php`, together with the texts
of the pages from `lang/*/setup.php`). That solves the chicken-and-egg problem: the script checks step 1 with the requirements
of its own version before it has downloaded anything. When a **different version** is chosen in step 3, the script loads the
`requirements.json` of that release (signed like the package) and checks again. This file counts only with a valid
signature once a release key is configured (fail closed, the same in the set-up script and the update in Kasmin): without a
signature, with one that does not verify or with the version of another release, the requirements of the own version count.
Development builds and pre-releases are never signed.

### Step 2: database, encryption and access code

Server and **port next to each other**, name, user, password, the prefix of the tables – and the **encryption of the
connection**: a dropdown *none* / *encrypted connection (TLS)*. Only with TLS the optional field for a **CA certificate**
appears (the full path of a file on the server). With TLS the certificate of the database server is always checked – with the
CA file, or else with the CA file of the system (`openssl.cafile` of `php.ini`, `SSL_CERT_FILE`, or the file OpenSSL was built
with, e.g. `/etc/ssl/certs/ca-certificates.crt`) – and the script asks the server whether the session is really encrypted
(`Ssl_cipher`); a server without TLS is refused instead of being used unencrypted. `.env` gets `DB_SSL=tls` (and
`MYSQL_ATTR_SSL_CA`), which `config/database.php` reads.

PHP (PDO) only asks for TLS when it is given a CA file – "check the certificate" alone connects unencrypted. So there is always
one: should the server have no CA file of its own (rare), the script asks for the path of the CA certificate of your database
server, and Kasmin with `DB_SSL=tls` and no CA file found uses `storage/app/private/database-ca.pem` – a connection that fails
until that file is there, never an unencrypted one.

**Check and continue** logs in to the database and checks the **storage engine InnoDB** and the **version** – the same function
Kasmin uses (`ks_check_database_server()` and `ks_database_version()` in `installer/kasmin-setup.php`, loaded by
`App\Support\System\SetupFunctions`). Only then does the page ask GitHub for the list of versions: nobody without valid
database data uses up the 60 requests per hour that GitHub allows the address of a shared server.

The **access code** is asked here when it is needed: after the first 60 minutes after the upload, or for a database that is not
local. The banner says that the file `kasmin-setup-code.php` is downloaded **via FTP** (or the file manager of the hoster) and
opened with a text editor. Opened in the browser, the file only says *"This file can only be read via FTP"* with a link to this
documentation – never the code (status 403). Details: [the access code](#the-access-code-of-the-set-up-script).

### Step 3: version – downloaded, checked and unpacked in stages

The list of versions comes only after step 2. The newest one is chosen; a version whose `requirements.json` does not fit the
server (PHP, extensions, or the database server known from step 2) is shown **red with the reason**, and an older one can be
chosen. Then the package is installed **in stages, each a short request of its own** – web hosting stops a request after
30 seconds, a package of about 40 MB and 20,000 files does not fit into one:

| Stage | Per request | Why |
|---|---|---|
| download | 5 MB (HTTP Range request), appended to the file | resumes at the size of the file after a stop |
| check | SHA-256 checksum and minisign signature | a damaged or changed package is deleted and downloaded again |
| unpack | 500 entries of the ZIP file (several blocks while 8 s are left) | 128 MB and 30 s are enough |
| move | the top folders into the folder of the domain (renames) | `.htaccess` first, so nothing outside `public/` is ever delivered |

The page drives the stages with JavaScript (`fetch`, a progress bar, the token of the form and a lock on the state file, so that
two tabs never work at the same time). **Without JavaScript** the page reloads itself for every stage (a one-time value in the
address). The state is kept in `kasmin-setup-state.php` next to the script – a PHP file that ends at its start, so the web
server shows nothing of it; it holds the database data of step 2 and the job, and it belongs to the browser that checked the
database. **Closing the browser or a stopped request loses nothing:** opening step 3 again goes on where it stopped. *Cancel*
deletes the started download.

The **self-update** of Kasmin uses the same stages (one implementation: `ks_job_step()`): the update page shows a progress bar
and offers to go on with an update that was started and not finished.

### The ZIP way: the package unpacked by hand

Whoever uploads the unpacked package (or unpacks it in the file manager of the hoster) opens
`https://<domain>/setup.php`: the package contains the script as `public/setup.php`. It **finds Kasmin in the folder**, shows
its version and – instead of downloading – **checks every file against the list of checksums of the package**
(`installer/files.sha256`, 500 files per request): an incomplete upload is noticed and named; without that list (a package
that is not complete, or not one of a release) nothing is taken. The list is only a check against an incomplete or damaged
upload – whoever can change the files via FTP can change the list as well. Then the same step 2 (database) and the hand-over to
`/install`. Once Kasmin is set up – the set-up wrote `.env` and the mark `storage/app/private/kasmin-configured.txt`, in an
installed Kasmin, in a container – `setup.php` opens nothing any more (status 403), also after updates bring the file back and
also when `.env` goes missing later (e.g. a move of the web space by FTP without hidden files: without the mark, the 60 minutes
without access code would start again with the new modification time). The installation itself writes the mark as well
(`Installer::complete()`: the web installer, `kasmin:install`, a container) and every update (`kasmin:upgrade`, which also the
update in Kasmin and the automatic update run) – an installation without the set-up script gets it with its next update.
To set up the folder again from the start, delete `.env` and the mark via FTP.

### Steps 4–7 in /install

- **4 Organisation:** the name, the country and the [currency](../admin/invoices.md#the-currency) (the country comes from the language of
  the browser, the currency from the country), the public address (filled in with the address of the page, to be confirmed) and the language.
  A compact line shows the check of the server once more (PHP, extensions, folders, database with version and InnoDB; the
  details open with a click).
- **5 Mail server:** see [Mail server](#mail-server) – port next to the server (587 to begin with), proposals with their
  origin, a note without encryption, senders to click. *Check* logs in at the server (with an address in *Send a test mail
  to* also with a test mail) and shows the result next to the buttons without loading the page again; *Continue* takes checked
  data, unchecked data only after a question (*Check now* / *Continue without a check*). A mail server that the set-up script or a container already gave is only shown
  (*Take it like this* / *Change*), never asked again.
- **6 Administrator:** name and e-mail address of the first person with administration rights – asked once.
- **7 Standard content and accounting:** what you begin with – *Club*, *Club with children*, *Camp* or *No standard content* (see
  [Templates](#templates)) – and the accounting: **"No, invoices only" is chosen to begin with**; budgets, cost centres and funds only open under *Yes*.
  The step shows the table prefix only when the set-up script has not set it already; the disclaimer confirmed before is only
  shown small with its date. Then *Install*.

**In stages.** *Install* sets up the database in short requests – web hosting often stops a request after 30 seconds, proxies
such as Cloudflare after 100. Like step 3 of the set-up script the page sends them to `/install/run`: each runs migrations for a few seconds (*Setting up the database 4/9*), the last one creates the content
in one transaction (settings, roles, standard content, the first administrator, the mail account). Until then the answers of
the wizard are kept in `storage/app/private/install-running.json` (the password of the mail server encrypted); while the file
exists the database counts as not installed and `/install` stays open. A reload, another browser (with the token) or a
request that was stopped go on where it was; a lock file lets only one stage run at a time. Without JavaScript the page sends
itself on with a button.

**Logged in at once.** *Open Kasmin* on the last page leads into the administration as the first administrator – only in the browser that
installed, once and for an hour; until then the page comes back when it is loaded again. A second step of the login is not skipped,
the device is not remembered. The address does not count as confirmed by that: Kasmin sends a mail there – after the login, so that a
mail server that does not answer holds up nobody – and reminds of it on every page until its link was opened. `kasmin:install` and a
container log nobody in.

**One installation service:** the web installer, `php artisan kasmin:install` and the start of a container only collect the
answers; `App\Support\Install\Installer::complete()` checks the requirements and the database server, the tables in the way,
installs, stores the public address and the disclaimer, removes the one-time token and the lines of the set-up script from
`.env` and – on web hosting – creates the token of the web cron. The last page shows the **ready commands of the cron job** of
this installation with a copy button ([Cron job](cron.md#the-ready-commands-of-this-installation)). The web installer calls
the same parts in stages: `prepare()` (the checks) on *Install*, then the migrations and `setUp()` through
`App\Support\Install\StagedInstallation`, last `conclude()`.

### The newest version of the set-up script

The script of the newest stable release always has the same address:
`https://github.com/kasmin-org/kasmin/releases/latest/download/kasmin-setup.php` (its signature:
`…/latest/download/kasmin-setup.php.minisig`). Pre-releases are never "latest".

### The access code of the set-up script

The script asks for the code only in two cases: **more than 60 minutes after the upload**, or with a **database that
is not local** – the rules and what the page then says are in
[Common installation problems](../admin/installation-problems.md#the-access-code-when-the-script-asks-for-it). Without the code a
stranger who finds the page could unpack Kasmin into your folder with a database of their own.

The code is in a **PHP file** (`kasmin-setup-code.php`) that ends right at its start: when someone calls it
in the browser, the web server runs it and shows **nothing**. Read via FTP, it looks like this:

```
<?php exit; /* Kasmin set-up – this file shows nothing in the browser. Read it via FTP.
Access code: K7QD-M3XA-9PWR
A wrong code is answered after a delay (2 seconds, longer for more wrong codes from the same address); delete this file for a new code.
Wrong: 368ad6c3d201d3b3 2 1796210400
*/
```

- Upper and lower case and the dashes do not matter when you type it.
- **A wrong code is answered only after a delay**: 2 seconds for the first wrong code of an address,
  one second more for every further one within an hour, at most 10 seconds. The right code is answered at once and
  clears the count of its address. The lines `Wrong:` count the wrong codes of each address – as a short hash, not the
  address itself – and are forgotten after an hour.
- **Nobody can lock the script for others:** wrong codes of one address never stop the right code of another. The code has
  12 characters from 32 (60 bits); at one guess every few seconds, guessing it would take tens of millions of years even
  from a thousand addresses at once, so the delay is enough. Several requests at the same time are all counted.
- **Waiting holds a PHP worker** – and a web host gives a site only a few (often 5 to 20). So that many wrong codes at once
  cannot stop the site and the other sites of the web space, an address waits only once at a time, and at most 3 wrong
  codes wait at the same time; the others are answered at once (they are still counted, and the code still cannot be
  guessed: even 1,000 guesses per second would need more than 30 million years). Who mistypes and tries again after the
  answer waits as in the table.

  ```text
  wrong code from 203.0.113.9   1st   2nd   3rd   4th  …  9th and more      right code
  answered after                2 s   3 s   4 s   5 s     10 s              at once, count cleared
  another address               not slowed down by the wrong codes of 203.0.113.9
  ```

- A new code: delete `kasmin-setup-code.php` via FTP; the next call of the script creates a new one. Pages opened with
  the old code ask for the code again as well (before, they stayed open for up to 30 minutes) – this is how
  you lock out a code that somebody else has seen.
- Older versions wrote the code into `kasmin-setup-code.txt`, a file the web server delivered to anybody who asked for
  it. The script deletes such a file when it starts.
- Once Kasmin is unpacked, the script **always deletes itself and the code file** (before, a box that was ticked by
  default). In the folder of Kasmin its `.htaccess` passes every request to `public/` anyway, so neither could be called any
  more; if the web space does not allow deleting them, the page names them and asks to delete them via FTP.

#### The release list and the limit of GitHub

**Since 0.47.1.** The script reads the list of releases from GitHub. GitHub
answers at most **60 requests per hour from one IP address** without a login – and on shared hosting many customers
leave through the same address, so the limit can be used up by others. The script therefore asks GitHub **only after
the right access code** or in the first 60 minutes after the upload (when the page works without the code) **only after the
database has answered**, **once per call** of the page at most and keeps the list for **10 minutes** in the PHP session of your browser (not in a file:
nobody else can change it there); reloading, switching the language or installing in that time asks nobody. If the
limit is reached, the page says so with the time it ends, e.g. *GitHub allows requests again at 14:37 (13:37 UTC), in
about 23 minutes; then reload this page* – and it does not ask again before that time. The command line asks once per
run.

```text
call of the page                    access code            GitHub
────────────────────────────────    ───────────────────    ─────────────────────────────────────
anybody opens the page          →   form for the code  →   not asked
wrong code                      →   answered after 2 s →   not asked (the delay grows, see above)
right code                      →   page opened 30 min →   asked once, list kept 10 min
reload / language / install     →   still opened       →   the list of the session (or asked
                                                           again after 10 min)
after 30 min                    →   code again         →   –
new code (file deleted)         →   code again         →   –
```

**Within the 60 minutes, without the code: the database first (decision 5B).** Before, the page asked GitHub as soon as
anybody opened it in these 60 minutes – also a stranger who only guessed the address, without any database. Now the page
checks the database first (local, it answers, InnoDB, version) and loads the list only after that; a wrong password or a
database that does not answer never leads to a request to GitHub. The form offers *Newest version* until then; *Download,
verify and unpack* checks the database, then loads the list and installs the newest version. Once the database has answered,
the session keeps that for the rest of the 60 minutes and the page shows the full list (e.g. after a failed test of the mail
server).

```text
within 60 minutes, no code          database                       GitHub
────────────────────────────────    ───────────────────────────    ─────────────────────────────────
anybody opens the page          →   form, "Newest version"     →   not asked
submitted, wrong password       →   "Access denied for user …" →   not asked
submitted, database answers     →   checked, kept in session   →   asked once, newest version installed
error later (e.g. mail server)  →   still checked              →   the list of the session (full list)
```

**At most 10 tests of the database in 5 minutes.** Without the code the page tests the database somebody
types in – only a local one, but a stranger who found the page in these 60 minutes could otherwise try passwords of the local
database server through it, as fast as the server answers. So each address (IP address of the visitor; behind Cloudflare the
address Cloudflare names) gets **10 tests within 5 minutes**; the 11th is refused **before** the database is asked, with a
message that says when it works again:

> Too many tests of the database: at most 10 within 5 minutes without the access code (30 from all addresses together). Please
> check the data and try again from 14:37 (in 3 min.) – or enter the access code (file kasmin-setup-code.php next to this
> script, via FTP); with it there is no limit.

The window slides: the next test is possible 5 minutes after the oldest of the last 10, not only after a pause of 5 minutes.
An example: tests at 14:30:00, :10, :20 … 14:31:30 (10 tests) – the 11th at 14:32 is refused until 14:35:00, then one more is
possible, the next at 14:35:10. Somebody who types a wrong password ten times in a row thus waits a few minutes at most; a
script that tries passwords manages 120 an hour instead of thousands a minute.

**One address, and all of them together.** An IPv6 address counts by its network (`/64`, the part a
provider gives one connection) – whoever has one can use 2^64 addresses and would otherwise get 10 tests with each of them.
And all addresses together get at most **30 tests within 5 minutes**, so that many addresses (a botnet, a larger IPv6 network)
do not add up either:

```text
from                                     counted as               limit within 5 minutes
192.0.2.10                               192.0.2.10               10
2001:db8:1:2::1, 2001:db8:1:2:ffff::9    2001:db8:1:2::/64        10 together
all addresses                            –                        30 together
```

Somebody who triggers the limit of all addresses blocks the tests without the code for a few minutes – not the installation:
with the access code there is no limit.

How it is counted: in the file `kasmin-setup-dbtests.php` next to the script, like the wrong access codes – a PHP file that
shows nothing in the browser, with a short hash of the address (salted with the access code; no IP address in plain text) and
the times of the last 5 minutes. The script deletes it with itself after the installation. Limits: with the **access code**
there is no limit (whoever has it may install anyway); visitors behind one address or one IPv6 network (an office, a school)
share the 10 tests;
deleting the file via FTP resets the count.

Why: the code is the only protection of the script. With it, a stranger could unpack Kasmin into a folder of your web
space with **their own** database – an installation they control under the address of your organisation.

### The one-time token of /install

Between unpacking and installing, the configuration with the database access already exists. Without protection,
anybody who finds the address `/install` in that time (scanners look for it) could create the organisation and make
themselves the first administrator. `/install` therefore needs a **one-time token**:

| How Kasmin was unpacked | Where the token is |
|---|---|
| set-up script in the browser | handed over to `/install` by the script itself (in a POST request to `/install/handover`, never in an address – so not in the access log of the web server, the history of the browser or a Referer); also `KASMIN_INSTALL_TOKEN` in the file `.env` of the folder of Kasmin (FTP) |
| set-up script on the command line | the last line of its output; also in `.env` |
| ZIP uploaded by hand, without the script | Kasmin writes one into `storage/app/private/install-token.txt` the first time `/install` is opened – read it via FTP or the file manager of your hoster |
| Docker | the log of the container: `docker logs kasmin` shows `Not installed yet: open https://…/install?token=…`; or set the variable `KASMIN_INSTALL_TOKEN` yourself |

Without the token, `/install` shows a page that explains where to find it, with a field to type it (answer `403`; the field
is sent with POST as well). With
the right token the form opens; the token stays valid until the installation is done, then `/install` is closed for good
(it only redirects to the start page), the file `install-token.txt` is deleted and the line
`KASMIN_INSTALL_TOKEN` is removed from `.env` (every other line of the file stays as it is). No shell is needed for any of this.

### Mail server

Step 5 of the wizard, and the same in *Settings → Mail*:

- **Port next to the server**, 587 with STARTTLS to begin with; changing the encryption sets the usual port (465, 587, 25) as
  long as the field holds one. When a typed port does not fit the encryption, a note says which one is usual.
- **Encryption:** *STARTTLS* (usually port 587, also 25, never falls back to unencrypted), *SSL/TLS* (usually port 465) or **no
  encryption** – only for a mail server on the same machine or in its internal network (e.g. port 25 on `localhost`), where
  there is no certificate to check.
- **Proposals with their origin** below the field: the **mail server of the domain** (MX record of the domain of the
  public address, else of the parent domain – `lager.verein.or.at`, then `verein.or.at`) and the **name of this server** (the
  addresses of the server in the DNS backwards, PTR). An MX of Microsoft 365 (`*.mail.protection.outlook.com`) becomes
  `smtp.office365.com`, one of Google (`aspmx.l.google.com`, `*.google.com`) `smtp.gmail.com`, both port 587 with STARTTLS.
  Only names that resolve are proposed; the first fills in the field. Only the own domain and the own addresses are looked
  up, never a name somebody typed.
- A **note** "Encryption strongly recommended" when *no encryption* is chosen for a server that is not this one (not
  `localhost`, `127.0.0.1`, `::1`, and no address of this server – a typed name is resolved for this; the MX of the domain
  often points to the same server).
- **Senders to click:** `kasmin@<domain>`, `no-reply@<domain>` and the user name when it is a mail address; the name
  *"Organisation via Kasmin"*.


You log in to Kasmin with a link or a code by mail – the first administrator too, right after the installation. On web
hosting this mail needs the **outgoing mail server (SMTP)** of a mailbox; your hoster or mail provider names its data (often
in the help for mail programs). So `/install` asks for it (the set-up script optionally as well),
**tests it before anything is installed** and stores it as the mail account of the installation – the same as
*Administration → E-mail sending* ([Mail](../admin/mail.md#sending-mail-account-and-sender)), the password encrypted with the key of
the installation.

| Field | Example | Note |
|---|---|---|
| Server (host) | `smtp.example.org` | a host name, without `https://` and without a port |
| Encryption | *STARTTLS, usually port 587 (also 25)*, *TLS (SSL), usually port 465* or *no encryption* | with encryption the certificate is checked and there is no fallback to unencrypted; *no encryption* only for a mail server of the hoster on this machine or in its internal network (a yellow warning otherwise) |
| Port | `587` | 587 to begin with; empty: 465 for TLS, 587 for STARTTLS, 25 without encryption |
| User name | `camp@example.org` | often the mail address; empty if the server needs no login |
| Password | | stored encrypted and never sent back |
| Sender address | `camp@example.org` | many servers send only from the address of the mailbox |
| Sender name | `Example Camp` | empty: the name of the organisation |

**The test.** *Check* in step 5 connects to the server, logs in and – with an address in *Send a test mail to* – sends a **test mail**.
It takes at most 25 seconds (5 for the connection, 10 for each answer), also when a server answers slowly on purpose. The result
stands next to the buttons; the page is not loaded again, and the password stays in its field.

If something is wrong, one sentence says what to do; what the server answered is under *Technical details*:

| Message | Mostly helps |
|---|---|
| There is no such server | the spelling |
| No connection, no answer on the port | 587 with STARTTLS or 465 with SSL/TLS; else the hosting blocks the port |
| Port and encryption do not fit, no STARTTLS | take the other pair |
| The certificate is not for the name | the name that the hosting gives for the mail server |
| User name or password is wrong (535) | the whole address as user name |
| The provider does not allow the login | Microsoft 365: switch on *SMTP AUTH* for the mailbox; Google: an app password |
| Sender or recipient refused | the address of the mailbox as sender; the address of the test mail |
| Accepts nothing right now (4xx) | wait a few minutes |

The *test mail* under *Administration → E-mail sending* makes the same check.

- Checked data stay checked, also after *Back*; the password field may then stay empty. Changing a field needs a new check.
- **Continue without a check:** *Continue* with unchecked data asks once; only if you are sure the data are right, e.g. when
  the server does not let the web server in but works for others. The page after the installation then warns that the login
  mail may not arrive.
- **No mail server now:** the second choice installs without one. On web hosting the login mail then goes nowhere – the page
  after the installation says so; see *Afterwards* below.
- **Direct delivery** (without SMTP, to the mail server of each recipient) is a setting of *E-mail sending*, not of the
  installer: it cannot be checked reliably – whether such mails arrive or end up as spam depends on the receiving servers, and
  many hosters block the port – and the mails with login links always need SMTP.

**From the set-up script.** If you entered the mail server in `kasmin-setup.php`, it has tested it already (login and test
mail, before downloading) and written it to `.env` as `KASMIN_MAIL_HOST`, `KASMIN_MAIL_PORT`, `KASMIN_MAIL_ENCRYPTION`,
`KASMIN_MAIL_USERNAME`, `KASMIN_MAIL_PASSWORD`, `KASMIN_MAIL_FROM_ADDRESS`, `KASMIN_MAIL_FROM_NAME` and
`KASMIN_ADMIN_EMAIL`. `/install` fills its fields with them (the password only as *given*: leave the field empty to use it),
tests once more and removes the lines from `.env` after the installation – from then on only the database counts. A password
that `.env` cannot keep (line breaks, `true`, `false`, `empty`, `null`, a value in quotes) is refused by the script with the
hint to enter the mail server in `/install` instead, where every character works.

**Afterwards.** After the first login, *Administration → E-mail sending* changes everything (also IMAP, limits, DKIM). If
nobody can log in yet:

- *No mail server* was chosen: enter it via FTP in the file `.env` of the folder of Kasmin – it is used as long as no mail
  account is stored in the database:

  ```ini
  MAIL_MAILER=smtp
  MAIL_SCHEME=smtps
  MAIL_HOST=smtp.example.org
  MAIL_PORT=465
  MAIL_USERNAME=camp@example.org
  MAIL_PASSWORD="the password"
  MAIL_FROM_ADDRESS=camp@example.org
  MAIL_FROM_NAME="Example Camp"
  ```

  For STARTTLS on port 587: `MAIL_SCHEME=smtp` and `MAIL_PORT=587`. Then request the login link again and, once logged in,
  enter the mail server under *E-mail sending* (the lines of `.env` are not needed any more).
- The mail server was stored *without the test* and is wrong: see the next section.

<a id="a-mail-server-stored-without-the-test-is-wrong"></a>
**A mail server stored without the test is wrong – the way out.** The login link does not arrive, and nobody can log in to
correct it under *E-mail sending*. (Whoever is still logged in after the installation simply corrects it there.) The stored mail account counts **before** `.env`, so lines in `.env` alone change nothing. Three
ways, from the smallest:

1. **Correct it in the database** – the database administration of your hoster (usually **phpMyAdmin**; the access is in the
   customer area of the hoster, with the database user of `.env`). Table **`mail_accounts`** (one row after the installation):

   | Column | Value |
   |---|---|
   | `smtp_host` | the mail server, e.g. `smtp.example.org` |
   | `smtp_port` | `465` (SSL/TLS) or `587` (STARTTLS) |
   | `smtp_encryption` | `ssl` for 465, `tls` for 587 – nothing else |
   | `smtp_username` | the user name of the mailbox, usually its address |

   The sender address is in the table **`sender_profiles`**, column `from_address` (with *Sender address rejected*: the address of
   the mailbox). Then request the login link again on the login page: a mail that failed is tried at most 5 times (after 2, 4, 8 and
   16 minutes), and its link may have expired by then.
2. **The password is wrong** (*535 Authentication failed*): it is stored **encrypted** (column `smtp_password`, with the key of
   `.env`) and cannot be typed in phpMyAdmin. Delete the row of `sender_profiles` first and then the row of `mail_accounts` (in this
   order: a sender belongs to an account), put the lines of `.env` above in with the right password and request the login link
   again. Kasmin then sends with `.env`; after the login enter the mail server under *E-mail sending* (with its test) and remove the
   lines from `.env`.
3. **Install again with the set-up script** – only right after the installation, while nothing is stored yet: the script only
   unpacks into an **empty** folder, and `/install` only installs into an **empty** database. Delete all files of the folder of
   Kasmin by FTP and all tables of Kasmin in its database (phpMyAdmin: select the tables → *Drop*; in a database shared with other
   applications **only those with Kasmin's prefix**, e.g. `kasmin_…` – never the tables of the others, see
   [Database](../admin/database.md)), upload `kasmin-setup.php` again and enter
   the mail server there – the script checks it (login and a test mail) before it downloads anything.

```text
login link does not arrive ──► mail server stored "without the test"
   ├─ host, port, encryption, user or sender wrong ──► phpMyAdmin: mail_accounts / sender_profiles ──► request the link again
   ├─ password wrong ──► delete sender_profiles, then mail_accounts ──► .env lines ──► request the link again
   └─ nothing stored yet ──► empty folder + empty database ──► kasmin-setup.php again (it tests the mail server)
```

With a command line (e.g. the [container](../admin/docker.md)) `php artisan kasmin:login-link admin@example.org` prints a login link
without any mail, and the mail server is corrected under *E-mail sending* after the login.

## With Docker

The image is based on Alpine Linux (currently 3.24) with Apache and PHP 8.5, as small as possible; every build
installs all available security updates. `bash` and `vim` are included for maintenance (`docker exec -it <container> bash`).

Images: `ghcr.io/kasmin-org/kasmin:<version>` (and `latest` for the newest release; `<branch>` (for
feature branches from their pull request; `branch-<branch>` when the name of the branch is also a tag of a release image, e.g.
`latest`) and `sha-<commit>` (commits of `develop` and `main`) for test builds). Everything can be set with environment variables, including the certificate: see [Docker](../admin/docker.md).

## On the command line

```sh
php kasmin-setup.php --target=/srv/kasmin --db-host=localhost --db-name=kasmin --db-user=kasmin --db-password=…
cd /srv/kasmin && php artisan kasmin:install
```

The target folder must be empty or not exist yet. Point the domain to it (its `.htaccess` passes every request to `public/`)
or, on nginx, to its subfolder `public/` ([why](../admin/installation-problems.md#servers-that-ignore-htaccess-nginx)). On the command
line no access code is needed: whoever can run it has the web space anyway. `--db-host` also takes a Unix socket as a path
(`--db-host=/run/mysqld/mysqld.sock`; written to `.env` as `DB_SOCKET`). `--db-prefix` sets the
[prefix of the tables](../admin/database.md) (`kasmin_` when left out, `--db-prefix=` for none); a database with tables in it is
used all the same, with a note that lists them. `kasmin:install` lists them too and stops if a table it is about to create
exists already.

`kasmin:install` asks for the [template](#templates) (`--template=club`, `children`, `camp` or `none` without the question; a
script without a terminal gets the camp), for the [accounting](#accounting) (`--accounting`, `--budgets`, `--cost-centers`,
`--funds` with `yes` or `no` without the questions), for the [mail server](#mail-server) (`--smtp-host`, `--smtp-port`,
`--smtp-encryption=ssl|tls`, `--smtp-username`, `--smtp-password`, `--mail-from`, `--mail-from-name`; tested like in
`/install` – a failed test stops a script, and in a terminal offers to correct the data, to store them without the test or to
go on without; `--skip-mail-test` stores them untested, `--no-mail` installs without a mail server; a script without a
terminal and without `--smtp-host` installs without one, with a warning), shows the disclaimer and asks to confirm it; `--accept-disclaimer` confirms it
without the question (for scripts). A script without a terminal that does not pass it installs anyway, and an administrator confirms the
disclaimer on the system page (*About Kasmin*).

The set-up script takes the mail server with the same options plus `--admin-email` (the address of the test mail) and
writes it to `.env` for `/install` and `kasmin:install` (both take it from there).

`php kasmin-setup.php --list` shows the releases, `--list-branches` the development builds (none at the moment),
`--release=v0.1.0` or `--branch=<branch>` chooses one, `--source=file.zip` installs a local package (used by the CI tests). A local package needs
its checksum: the file `file.zip.sha256` next to it, or `--sha256=` with a file, an `https://` address or the checksum
itself (64 hexadecimal characters) – without one the script refuses it. The output ends with the address of `/install`
with its [one-time token](#the-one-time-token-of-install); `kasmin:install` on the command line needs no token.

### The signature of the package

The releases of Kasmin are signed (minisign, Ed25519), and the set-up script has the public key of the project built in. Once
it has one, it checks the signature (`kasmin-v1.2.0.zip.minisig`) after the checksum: a package that was changed after it was
signed, the signature of another version, or a signature with an unknown key are refused with *Signature invalid – …* and
nothing is installed. The checksum finds a damaged download; the signature makes sure that the package comes unchanged from
the Kasmin project, even if somebody replaced files of a release on GitHub. More: [Upgrading → Signature of the
packages](../admin/upgrading.md#signature-of-the-packages).

- The check needs the PHP extension **sodium** (part of every PHP since 7.2; some hosters switch it off). The list of
  requirements of the script names it; without it nothing is installed – ask your hoster to switch it on.
- **Older versions** were published before the releases were signed. The form marks them *not signed* and installs one only
  when you tick *Install a version without a signature anyway*; on the command line `--allow-unsigned`. A newer stable
  release without a signature is never installed – its signature may have been removed.
- **Development builds and pre-releases are not signed**: only stable releases (`v1.2.0`, from `main`) are.
  A development build (*development mode*, `--branch=<branch>`) and pre-releases
(`v1.3.0-rc.1`) are for tests; the script installs a development build only
  with the same box or `--allow-unsigned`, after a warning – checked by the checksum only. Pre-releases are not in its list at all (only tags `vX.Y.Z` are, also when a release on GitHub lacks the
  pre-release flag); to test one, download its ZIP and `.sha256` and install it as a local package with
  `--source=… --allow-unsigned`. Why: they contain code that no pull request to `main` tested yet, and a signature would vouch
  for it as for a release. Never use them for the data of your organisation.

  ```text
  version chosen            signed   without the box / --allow-unsigned   with it
  v1.2.0 (stable)           yes      installed after checking the signature   the same (the signature is still checked)
  dev-<branch>              no       refused: "The package has no signature"   installed, warning, checksum only
  v1.3.0-rc.1               no       not in the list ("Release not found")     only as a local package (--source)
  ```

- **A local package** (`--source=file.zip`) needs its signature as well: the file `file.zip.minisig` next to it, or
  `--signature=` with a file or an `https://` address. The signature must name the package by the name it has: keep the name
  of the download (`kasmin-v1.2.0.zip`) – a renamed package is refused with *the signature belongs to another
  package*, so the signed package of an older version cannot pass as a newer one. A package you built yourself has none:
  `--allow-unsigned` installs it with a warning (the CI does that).
- A set-up script from before the first signed release has no key and checks the checksum only. Download the current script
  (step 3) to have the check.

### Check the set-up script (optional)

The set-up script holds the public key it checks the package with – it is the anchor of trust of the installation. Every stable release on GitHub has the script of that version attached, **signed** like the package: `kasmin-setup.php` and
`kasmin-setup.php.minisig`. Whoever has a command line can check it **before uploading it**, with
[minisign](https://jedisct1.github.io/minisign/) and the public key of the project from
[Signing releases](../development/signing.md#the-set-up-script-is-signed-too-101b):

```sh
# both files from the same release, e.g. v1.2.0, in one folder
minisign -Vm kasmin-setup.php -P <public key of the project>
# Signature and comment signature verified
# Trusted comment: timestamp:1767711627 file:kasmin-setup.php tag:v1.2.0
```

Upload it only when minisign says *verified* and the trusted comment names `file:kasmin-setup.php` and the release you
downloaded. What it protects against: a script changed on its way to you or on a website that hands it out – such a script
could carry a key of somebody else and then accept their package.

**The check is optional.** Without a command line (most web hosting customers) skip it: download the script over HTTPS from
the release on GitHub (or from the repository) – it then checks the **package** with its built-in key in any case. The page
of the script shows nothing about its own signature; a script cannot check itself.

Upgrades: see [upgrading.md](../admin/upgrading.md).

## Templates

Kasmin is an association management for organisations with events; children's and youth camps are its strength. Step 7 asks **what you
would like to begin with**. Each template has everything of the one before it:

| | Club (`club`) | and: Club with children (`children`) | and: Camp (`camp`) |
|---|---|---|---|
| Children and legal guardians | **off** ([switch](../admin/families.md#switch-use-children-and-legal-guardians)) | on | on |
| Person forms | – | *Safety sheet*, short: health insurance, diet, intolerances, allergies, medication, medical needs, photos, other information – for children, with its four mail templates | in it also vaccinations, co-insurance and swimming; for everybody up to 15 |
| Custom fields | *Member number* (`M-0001`, with the first open-ended membership, shown in the portal) and *Member since* ([fills itself in with this membership](../admin/person-fields.md#a-date-from-the-first-membership-member-since); for the person who installs Kasmin the day of the installation) | – | – |
| Membership types | Regular member, Supporting member, Honorary member, Former member | Child (associate member) | Junior counsellor |
| Event templates | Event with registration (roles *Participant* and *Team*, price); Meeting (free); General meeting (role *Member*) | Event for children (roles *Child* and *Team*, no limits of age, one price) | Camp (roles *Child* 8–13, *Junior counsellor* 14–15 and *Team* from 16, deposit and balance, staggered sibling discount) |
| Automations (all switched off) | the standard automations | – | – |

**Always** created, also with *No standard content* (`none`): the roles of the administration (*Administrator*, *Board*, *Treasurer*, *Leader*,
*Team* …), the chart of accounts, the templates of invoices and letters and the sign-up form. The demo data are always a camp.

The **health insurances** to choose from and the format of the insurance number follow the country of the organisation (Austria, Germany,
Switzerland); for every other country they are text fields.

**Everything can be changed later** – the template is not a mode, everything it makes is an ordinary setting or record:

- *Create it later:* switch *Administration → Global settings → Use children and legal guardians* on, then below it **Create children
  content** or **Create camp content**. Both only create what is missing, never twice. What exists stays as it is: a safety sheet that has
  been filled in gets the missing questions and keeps all answers; they are asked at the next confirmation.
- *Go on without children:* *Use children and legal guardians* off (only while nobody has a running legal guardian); event templates,
  forms and membership types can be renamed or deleted.

The template is stored with the installation (`installed_template`, `KASMIN_TEMPLATE` in a [container](../admin/docker.md)).

## Accounting

The installers ask whether Kasmin keeps the books, and what of the accounting is used:

| Question | Default | Off means | Later |
|---|---|---|---|
| **Use accounting?** | yes | Kasmin only invoices: invoices, payments, refunds; no periods, bookings, expense claims, reports ([details](../admin/accounting.md#use-accounting-or-only-invoicing)) | *Finance → Settings → Accounting* |
| **Budgets** (only with the accounting) | off | no budget dialog, no report *Budget (plan and actual)*, no budget columns ([details](../admin/accounting.md#use-budgets)) | *Finance → Settings → Accounting* |
| **Cost centres** (only with the accounting) | off | everything is booked on the standard cost centre, the field is not shown ([details](../admin/accounting.md#cost-centres)) | *Finance → Settings → Accounting* |
| **Funds** (only with cost centres) | off | all results go to the general fund ([details](../admin/accounting.md#funds)) | *Finance → Settings → Accounting* |

```text
 Use accounting? ── no ──► only invoices (budgets, cost centres and funds stay off)
        │ yes
        ▼
 [ ] Budgets   [ ] Cost centres   [ ] Funds  (funds need cost centres)
```

Without the accounting the three boxes do not count, whatever is ticked. Funds without cost centres are refused with a clear
message, nothing is installed. Nothing of it is final – every answer is an ordinary setting:

- The accounting can be switched on at any time; switched **off** only while nothing is booked.
- Budgets can be switched on and off at any time; budgets entered are kept while they are off.
- Cost centres can be switched off only with one cost centre that carries its result and without funds; funds only with the
  general fund alone.

On the command line the same questions are asked (`yes`/`no`); the options answer them for scripts:

```sh
php artisan kasmin:install --organisation="Example Camp" --locale=en --template=camp \
    --accounting=yes --budgets=yes --cost-centers=yes --funds=no --admin-name="Alex Example" --admin-email=admin@example.org
```

A script **without a terminal** that leaves them out gets the defaults – accounting on, budgets, cost centres and funds off – as
Kasmin was installed before. In a [container](../admin/docker.md) the variables `KASMIN_ACCOUNTING`, `KASMIN_BUDGETS`,
`KASMIN_COST_CENTERS` and `KASMIN_FUNDS` (`true`/`false`) answer them.

## Disclaimer

> Kasmin is free software under the GNU Affero General Public License v3.0 (AGPL-3.0): everybody may use, change and
> pass it on under the terms of this licence. Kasmin comes as it is, without any warranty (sections 15 and 16 of the
> AGPL). There is no claim to support, replacement, damages, warranty or guarantee – neither against the developers
> nor against anybody who contributes to Kasmin. You use Kasmin at your own risk, also in case of data loss. Regular
> backups kept outside the server, and keeping the key of the installation safe, are the responsibility of whoever
> runs the installation. What cannot be excluded by law (for example liability for intent or gross negligence)
> remains unaffected.

Where it appears: here, in the [README](https://github.com/kasmin-org/kasmin#disclaimer), in the set-up script, in the
web installer (confirmed before installing, and the confirmation is stored with the installation) and in the admin
interface under *Administration → System → System status → About Kasmin*, which also shows who confirmed it and when
(see [System](../admin/system.md#about-kasmin-and-the-disclaimer)). The licence itself already excludes warranty and liability
as far as the law allows; this text says it plainly once more. It is not legal advice – if you need certainty, have it
checked by a lawyer.

What running Kasmin means in practice: set up the [backup outside the server](../admin/upgrading.md#a-copy-outside-the-server),
[save the key](../admin/system.md#saving-the-key), keep PHP and Kasmin up to date, and try a restore once.

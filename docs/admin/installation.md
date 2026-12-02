# Installing Kasmin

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
> - **`memory_limit` 128 MB** – **256 MB recommended**; the **camp folder needs 256 MB** (the one exception: the shipped
>   `public/.user.ini` asks for them; without them only the camp folder is greyed out); every other heavy operation fits into
>   128 MB, tested automatically
> - **`max_execution_time` 30 seconds** – long tasks (imports, numbers, the mail queue) work in blocks of 20 seconds
> - **MariaDB 10.11 or MySQL 8.4** or newer with **InnoDB** (the standard of both; the installers refuse an older server and
>   a server without InnoDB – [why](hosting.md#database-versions-since-0462))
> - a **cron job – mandatory**: every 5 minutes (every minute is faster), as a command or as a web address; without it no mail
>   leaves Kasmin ([what fails](hosting.md#without-a-cron-job-kasmin-does-not-work))
> - **JavaScript** in the browser for the administration, and in the portal and the public forms for self-registration, e-mail
>   fields and some field types ([which](hosting.md#javascript)); the rest of the portal works without
>
> Why, with measured numbers, and the full list of extensions: [Hosting](hosting.md#what-the-server-must-offer); the
> set-up script checks it before it starts, the system status afterwards.

## On ordinary web hosting (recommended way)

> Step by step, with the first login and the first setup: [Getting started](../getting-started/overview.md).

1. Create an empty MariaDB/MySQL database in your hosting control panel.
2. Download `installer/kasmin-setup.php` from the repository and upload it to your web space.
3. Open it in the browser. It asks for an **access code**, which it has written into the file `kasmin-setup-code.php`
   next to the script: read it via FTP or the file manager of your hoster. This makes sure only someone with access to
   the web space can install. See [The access code](#the-access-code-of-the-set-up-script) below. Only after the right
   code does the page load the versions from GitHub (since 0.47.2); the code opens the page in your browser for 30 minutes.
4. Choose a version (the latest 10 releases are listed with date and changelog) – or, for testing only, tick
   *development mode* and choose the development release of a branch (since 0.47 only `develop` has one).
5. Enter the target directory and the database data. The script checks the database (InnoDB, **MariaDB 10.11 or MySQL
   8.4** or newer), downloads the package **over HTTPS only and only from the releases of Kasmin on GitHub**, **verifies
   its SHA-256 checksum** (a package without a checksum is never installed), unpacks it and writes the configuration
   file `.env`. At the end it shows an address like `https://camp.example.org/install?token=3f9c…` – **write it down**:
   it contains the [one-time token](#the-one-time-token-of-install) of the next step.
   Every character is allowed in the database data (a password like `a\b$c"d#e` is written so that Kasmin reads it back
   exactly) – except what Kasmin would read differently from `.env`: line breaks and other control characters, the words
   `true`, `false`, `empty` and `null` (also in brackets, in any case) and a value in matching quotes (`'secret'`). The
   script refuses them before it connects to the database (since 0.47.2; before, the database check passed and Kasmin then
   could not connect – error 500), and since 0.48 its message says what to do:
   - **password:** change the password of the database at your hoster – in the **database administration of the panel of
     your web hosting** (at all-inkl.com: KAS → *Datenbanken* → the pencil at the database; elsewhere usually
     *Databases* or *MySQL*) – to one without line breaks, other than `true`, `false`, `empty` and `null` and not in
     quotes; then run the setup again and enter the new password. A password manager that makes 20 or more random letters
     and digits is a good choice.
   - **user name or name of the database:** create a database (or a user) with another name there, and run the setup again
     with it.
6. Point the document root of your domain to the `public` folder of the target directory (see
   [Hosting → The folder of the domain](hosting.md#the-folder-of-the-domain-public) if your hoster cannot do that) and
   open the address with the token:
   organisation name, **language** (German or English – the one language of the installation, see
   [System](system.md#language)), the [**template**](#templates) (*Children's and youth camp* or *Club without
   children*), **standard content** in this language (or none – not recommended), whether the [**accounting**](#accounting)
   is used – with it the boxes *Budgets*, *Cost centres* and *Funds* – and the first administrator. Confirm the [disclaimer](#disclaimer) below the form; without the confirmation nothing is installed.
   The installer also checks that the database offers InnoDB and stops with a clear message if it does not.
7. **Set up the cron job** (mandatory): without it no mail goes out, not even login codes. Without SSH: put
   `KASMIN_HOOK_TOKEN` (at least 32 random characters) into `.env` and let the cron job of your hosting call
   `https://<your domain>/system/cron?token=<token>` every 5 minutes (or every minute) – see
   [Hosting → The cron job](hosting.md#the-cron-job-required), with the typical errors.
8. After the first login: **save the key of the installation** (*Administration → System → System status → Save the
   key*). It is not part of any backup; without it, safety sheets and IBANs cannot be read after a loss of the server –
   see [System → Saving the key](system.md#saving-the-key). Kasmin reminds the administrators until it is done.

### The access code of the set-up script

Since 0.46.2 the code is in a **PHP file** (`kasmin-setup-code.php`) that ends right at its start: when someone calls it
in the browser, the web server runs it and shows **nothing**. Read via FTP, it looks like this:

```
<?php exit; /* Kasmin set-up – this file shows nothing in the browser. Read it via FTP.
Access code: K7QD-M3XA-9PWR
A wrong code is answered after a delay (2 seconds, longer for more wrong codes from the same address); delete this file for a new code.
Wrong: 368ad6c3d201d3b3 2 1796210400
*/
```

- Upper and lower case and the dashes do not matter when you type it.
- **A wrong code is answered only after a delay** (since 0.47.1): 2 seconds for the first wrong code of an address,
  one second more for every further one within an hour, at most 10 seconds. The right code is answered at once and
  clears the count of its address. The lines `Wrong:` count the wrong codes of each address – as a short hash, not the
  address itself – and are forgotten after an hour.
- **Nobody can lock the script for others.** Until 0.47.0, 5 wrong codes of anybody locked it for everybody, also with
  the right code, until the file was deleted: whoever knew the address of the script could stop the set-up. The code has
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
  the old code ask for the code again as well (since 0.47.2; before, they stayed open for up to 30 minutes) – this is how
  you lock out a code that somebody else has seen.
- Older versions wrote the code into `kasmin-setup-code.txt`, a file the web server delivered to anybody who asked for
  it. The script deletes such a file when it starts.
- *Delete this setup script afterwards* (ticked by default) deletes the script and the code file once Kasmin is unpacked.

**The release list and the limit of GitHub (since 0.47.1).** The script reads the list of releases from GitHub. GitHub
answers at most **60 requests per hour from one IP address** without a login – and on shared hosting many customers
leave through the same address, so the limit can be used up by others. The script therefore asks GitHub **only after
the right access code** (since 0.47.2 – before, every call of the page asked, also one by a stranger who only knew its
address), **once per call** of the page at most and keeps the list for **10 minutes** in the PHP session of your browser (not in a file:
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

Why: the code is the only protection of the script. With it, a stranger could unpack Kasmin into a folder of your web
space with **their own** database – an installation they control under the address of your organisation.

### The one-time token of /install

Between unpacking and installing, the configuration with the database access already exists. Without protection,
anybody who finds the address `/install` in that time (scanners look for it) could create the organisation and make
themselves the first administrator. Since 0.46.2 `/install` therefore needs a **one-time token**:

| How Kasmin was unpacked | Where the token is |
|---|---|
| set-up script in the browser | the address shown at the end (`…/install?token=…`); also `KASMIN_INSTALL_TOKEN` in the file `.env` of the target directory (FTP) |
| set-up script on the command line | the last line of its output; also in `.env` |
| ZIP uploaded by hand, without the script | Kasmin writes one into `storage/app/private/install-token.txt` the first time `/install` is opened – read it via FTP or the file manager of your hoster |
| Docker | the log of the container: `docker logs kasmin` shows `Not installed yet: open https://…/install?token=…`; or set the variable `KASMIN_INSTALL_TOKEN` yourself |

Without the token, `/install` shows a page that explains where to find it, with a field to type it (answer `403`). With
the right token the form opens; the token stays valid until the installation is done, then `/install` is closed for good
(it only redirects to the start page), the file `install-token.txt` is deleted and, since 0.47.1, the line
`KASMIN_INSTALL_TOKEN` is removed from `.env` (every other line of the file stays as it is; an installation of 0.46.2 to
0.47.0 loses it with its next update). No shell is needed for any of this.

## With Docker

The image is based on Alpine Linux (currently 3.24) with Apache and PHP 8.5, as small as possible; every build
installs all available security updates. `bash` and `vim` are included for maintenance (`docker exec -it <container> bash`).

Images: `ghcr.io/kasmin-org/kasmin:<version>` (and `latest` for the newest release; `<branch>` (for
feature branches from their pull request) and `sha-<commit>` (commits of `develop` and `main`) for test builds). Everything can be set with environment variables, including the certificate: see [Docker](docker.md).

## On the command line

```sh
php kasmin-setup.php --target=/srv/kasmin --db-host=localhost --db-name=kasmin --db-user=kasmin --db-password=…
cd /srv/kasmin && php artisan kasmin:install
```

`kasmin:install` asks for the [template](#templates) (`--template=camp` or `--template=club` without the question; a
script without a terminal gets the camp), for the [accounting](#accounting) (`--accounting`, `--budgets`, `--cost-centers`,
`--funds` with `yes` or `no` without the questions), shows the disclaimer and asks to confirm it; `--accept-disclaimer` confirms it
without the question (for scripts). A script without a terminal that does not pass it installs anyway, and an administrator confirms the
disclaimer on the system page (*About Kasmin*).

`php kasmin-setup.php --list` shows the releases, `--list-branches` the development builds, `--release=v0.1.0` or
`--branch=develop` chooses one, `--source=file.zip` installs a local package (used by the CI tests). A local package needs
its checksum: the file `file.zip.sha256` next to it, or `--sha256=` with a file, an `https://` address or the checksum
itself (64 hexadecimal characters) – without one the script refuses it. The output ends with the address of `/install`
with its [one-time token](#the-one-time-token-of-install); `kasmin:install` on the command line needs no token.

Upgrades: see [upgrading.md](upgrading.md).

## Templates

Kasmin is an association management for organisations with events; children's and youth camps are its strength. The
installer asks what the standard content is made for:

| | Children's and youth camp | Club without children |
|---|---|---|
| Children and legal guardians | on | **off** ([switch](families.md#switch-use-children-and-legal-guardians)) |
| Person forms | *Safety sheet* (for everybody until 16, filled in by the legal guardians) and *General information* | *Emergency contact and health* (for adults, filled in by the person itself, confirmed every year) |
| Custom fields | – | *Member number* (`M-0001`, with the first yearly membership, shown in the portal) and *Member since* |
| Membership types | Child (associate member), Junior counsellor, Regular member (team, board), Former member | Regular member, Supporting member, Honorary member, Former member |
| Event types | camp with the roles child, junior counsellor and staff and the staggered sibling discount; alumni/team event; free meeting | event with registration (roles *Participant* and *Team*, price); free meeting; general meeting (role *Member*) |
| Automations (all switched off) | all standard automations | without *Start season* and *Notice: child turns 14*; the reminders are for *Emergency contact and health*, event information goes to the person |
| Roles of the admin interface | … *Camp leader*, *Counsellor* … | the same rights, named *Event leader* and *Team* |
| Mail templates, chart of accounts, sign-up form | the same | the same |

With *No defaults* the template only sets the switch for children. The demo data stay a camp.

**Both can be changed later** – the template is not a mode, everything it makes is an ordinary setting or record:

- *From camp to club:* *Administration → Global settings → Use children and legal guardians* off (only while nobody has a
  running legal guardian); under *Forms* set the safety sheet to *For: adults* (or everybody) and empty *Applies until
  age*, or create a new form; create the custom fields you need (*People → Custom fields*); switch off the automations for
  children; event types and membership types can be renamed or deleted.
- *From club to camp:* switch children and legal guardians on (always possible); create a form *For: children* (e.g. a
  safety sheet imported as a file from another installation, see [Forms](forms.md#export-and-import)); add the roles
  *Child* and *Junior counsellor* and the sibling discount to the event types.

The template is stored with the installation (`installed_template`, `KASMIN_TEMPLATE` in a [container](docker.md)).

## Accounting

The installers ask whether Kasmin keeps the books, and what of the accounting is used:

| Question | Default | Off means | Later |
|---|---|---|---|
| **Use accounting?** | yes | Kasmin only invoices: invoices, payments, refunds; no periods, bookings, expense claims, reports ([details](accounting.md#use-accounting-or-only-invoicing)) | *Accounting → Settings → Accounting settings* |
| **Budgets** (only with the accounting) | off | no budget dialog, no report *Budget (plan and actual)*, no budget columns ([details](accounting.md#use-budgets)) | *Administration → Global settings* |
| **Cost centres** (only with the accounting) | off | everything is booked on the standard cost centre, the field is not shown ([details](accounting.md#cost-centres)) | *Administration → Global settings* |
| **Funds** (only with cost centres) | off | all results go to the general fund ([details](accounting.md#funds)) | *Administration → Global settings* |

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
Kasmin was installed before. In a [container](docker.md) the variables `KASMIN_ACCOUNTING`, `KASMIN_BUDGETS`,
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
(see [System](system.md#about-kasmin-and-the-disclaimer)). The licence itself already excludes warranty and liability
as far as the law allows; this text says it plainly once more. It is not legal advice – if you need certainty, have it
checked by a lawyer.

What running Kasmin means in practice: set up the [backup outside the server](upgrading.md#a-copy-outside-the-server),
[save the key](system.md#saving-the-key), keep PHP and Kasmin up to date, and try a restore once.

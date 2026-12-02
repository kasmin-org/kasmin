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
> - **`memory_limit` 128 MB** – **256 MB recommended** (room for large PDFs such as the camp folder; every other heavy
>   operation fits into 128 MB, tested automatically)
> - **`max_execution_time` 30 seconds** – long tasks (imports, numbers, the mail queue) work in blocks of 20 seconds
> - **MariaDB 10.11 or MySQL 8.4** or newer with **InnoDB** (the standard of both; the installers refuse an older server and
>   a server without InnoDB – [why](hosting.md#database-versions-since-0462))
> - a **cron job – mandatory**: every 5 minutes (every minute is faster), as a command or as a web address
> - **JavaScript** in the browser for the administration (the portal and the public forms work without)
>
> Why, with measured numbers, and the full list of extensions: [Hosting](hosting.md#what-the-server-must-offer); the
> set-up script checks it before it starts, the system status afterwards.

## On ordinary web hosting (recommended way)

1. Create an empty MariaDB/MySQL database in your hosting control panel.
2. Download `installer/kasmin-setup.php` from the repository and upload it to your web space.
3. Open it in the browser. It shows the access code location: the file `kasmin-setup-code.txt` next to the script
   (read it via FTP). This makes sure only someone with access to the web space can install.
4. Choose a version (the latest 10 releases are listed with date and changelog) – or, for testing only, tick
   *development mode* and choose a branch.
5. Enter the target directory and the database data. The script downloads the package, **verifies its SHA-256
   checksum**, unpacks it and writes the configuration file `.env`.
6. Point the document root of your domain to the `public` folder of the target directory and open `/install`:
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
`--branch=develop` chooses one, `--source=file.zip` installs a local package (used by the CI tests).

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

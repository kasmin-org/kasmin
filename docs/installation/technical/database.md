# Database: a database of its own or a shared one

> **In short:** Kasmin runs best in a **database of its own**. Thanks to the **prefix of the tables** it also
> runs in a database that it shares with other applications – the only database of a cheap web hosting package, next to
> a WordPress or a forum. Kasmin then only ever touches its own tables: installation, updates, backups and restores leave
> the other tables alone.

## A database of its own or a shared one

```text
a database of its own (recommended)          a shared database (supported)
──────────────────────────────────────        ──────────────────────────────────────────────
database "kasmin"                             database "web123_db1"
├─ kasmin_people                              ├─ kasmin_people          ┐
├─ kasmin_invoices                            ├─ kasmin_invoices        │ Kasmin (prefix kasmin_)
├─ kasmin_migrations                          ├─ kasmin_migrations      ┘
└─ …                                          ├─ wp_posts               ┐
                                              ├─ wp_users               │ another application
                                              └─ …                      ┘ (here WordPress, prefix wp_)
```

**Why a database of its own is better:**

- **Rights.** The database user of Kasmin can only read what belongs to Kasmin. In a shared database every application
  can read and change the tables of the others – a security hole in one of them reaches the data of the children and legal
  guardians in Kasmin, and the other way round.
- **Backups and restores of the hoster** cover the whole database: restoring the database of last Tuesday at the hoster
  also turns back the other application.
- **Size and load.** Hosters limit a database in size and connections; two applications share the limit.
- **Clarity.** Who looks into the database (phpMyAdmin) sees only Kasmin.

**Why a shared database is still supported:** many small web hosting packages offer **only one database**, or a few, and
an association may not be able to pay for more. Kasmin should run there too, without a shell and without a second
package.

Most hosters create additional databases in the control panel in a minute (at all-inkl.com: *KAS → Datenbanken → Neue
Datenbank*; elsewhere *Databases* or *MySQL*). Look there first – if there is room for one more, take it.

## The prefix of the tables

The **prefix** is a short text in front of the name of every table of Kasmin: with the prefix `kasmin_` the table of the
people is called `kasmin_people`, the table of the invoices `kasmin_invoices`. Without a prefix they are called `people`
and `invoices`.

A new installation proposes `kasmin_`; in the set-up script and in `/install` it can be changed or left empty. It is
the line `DB_PREFIX=kasmin_` in `.env`; without that line there is no prefix.

**Rules for a prefix:** lower case letters `a`–`z`, digits and `_`, at most 20 characters, not starting with a digit
(`kasmin_`, `k2_`, `camp_`). An empty prefix means no prefix. A prefix ending with `_` is easiest to read. Upper case
letters are refused: MariaDB and MySQL on Linux tell `Kasmin_` and `kasmin_` apart, on Windows they do not – a backup
could then not be restored on the other system.

**Choose it before the installation and do not change it afterwards** – Kasmin would no longer find its tables.

**Where it is set:**

- **Set-up script** (`kasmin-setup.php`): the field *Prefix of the tables* in the form, `kasmin_` filled in; on the command
  line `--db-prefix=kasmin_` (the default when the option is left out) or `--db-prefix=` for none. The script writes it to
  `.env` as `DB_PREFIX`.
- **Installation wizard `/install`:** shows the prefix of `.env` (it cannot be changed there). Only where nobody set
  `DB_PREFIX` – a `.env` written by hand – it proposes `kasmin_` in a field of its own and writes the chosen prefix to `.env`
  before it creates the first table.
- **Docker:** the variable `DB_PREFIX` of the container (the example `compose.yaml` sets `kasmin_`); see
  [Docker](../docker.md#container-always-read-from-the-environment).
- **By hand:** the line `DB_PREFIX=kasmin_` in `.env`, before the installation.

SQLite (the Docker image without a database server, and the tests) never uses a prefix: its database is a file that belongs
to Kasmin alone. `DB_PREFIX` is only read for MariaDB and MySQL. One request writes to the file at a time; another one waits
for its turn for up to ten seconds, then it fails with *database is locked* – for more than a few people working at the same
time, use MariaDB or MySQL.

**Several installations in one database.** Each installation gets a prefix of its own – e.g. `kasmin_` for the real one and
`test_` for a test installation. The prefixes must not start with each other only in part of a name that Kasmin uses:
`kasmin_` next to `kasmin_test_` works (Kasmin recognises its tables by prefix *and* name, see below), but two different
prefixes are clearer.

## How Kasmin tells its tables apart

Kasmin knows every table it creates: the names come from its migrations (also of tables that later versions renamed or
dropped). A table belongs to the installation when its name is **the prefix followed by one of these names**:

```text
prefix kasmin_                        no prefix
─────────────────────────────────     ─────────────────────────────────────────
kasmin_people        Kasmin            people           Kasmin
kasmin_migrations    Kasmin            migrations       Kasmin
kasmin_wp_notes      not Kasmin        wp_posts         not Kasmin
kasmin_two_people    not Kasmin        kasmin_people    not Kasmin (another installation)
wp_posts             not Kasmin        notes            not Kasmin
```

Everything else is a **foreign table**. Kasmin does not read it, does not change it and does not delete it:

| Where | What Kasmin does with its own tables only |
|---|---|
| Installation | creates them; foreign tables are listed before (see below) |
| Updates | migrations change only Kasmin's tables |
| Backups | only Kasmin's tables are written to the backup |
| Restore | only Kasmin's tables are dropped and created again |
| System status | counts Kasmin's tables; the check of the storage engine (InnoDB) and its *Convert* button only look at them |
| Merging duplicates | looks for references to a person only in Kasmin's tables |

## Backups and restores in a shared database

**Backups** contain only the tables of the installation – not the tables of the other applications with their user accounts
and passwords. A backup starts with the line `-- Table prefix: kasmin_` (or `(none)`).

**Restoring** replaces only the tables of the installation:

1. Kasmin checks the file (complete, same kind of database, only statements its backups consist of, made by version 0.66 or
   later – an older backup can only be restored with the version that made it, see
   [Updating](../upgrading.md#from-a-version-before-066-a-new-installation)).
2. It looks for the table of the migrations **with its own prefix** in the backup. A backup of an installation with another
   prefix is refused: *This backup belongs to an installation with another prefix of the tables (camp_) than this one
   (kasmin_) … Nothing was changed.*
   A table of Kasmin in the backup with a **foreign key to a table that is not Kasmin's** (e.g. `REFERENCES wp_users`, or a
   table of another database) is refused as well: Kasmin never writes one, and a prepared
   backup could otherwise tie the other application to Kasmin – it could no longer delete its own rows while Kasmin's rows
   point to them. *The table kasmin_people of this backup refers to the table wp_users, which is not one of Kasmin in this
   installation (a foreign key) … Nothing was changed.*
3. It saves the current state as a backup (`before-restore`), drops **its own** tables – also those the backup does not
   know – and runs the statements of the backup.
4. A backup with **foreign tables** is refused as a whole – checked with step 1, before anything changes. Kasmin never writes
   one, but somebody can put one together by hand or with the tools of the database. Restoring only Kasmin's part would leave
   the two applications at different points in time without a word, and bringing back the other application's tables would
   turn it back as well – so Kasmin does neither: *This backup also contains 2 tables that do not belong to Kasmin of this
   installation: wp_posts, wp_users. … Remove these tables from the backup by hand …, or import it into a database of its
   own with the tools of the database. Nothing was changed.*

**Example.** A camp association uses the only database of its web hosting package `web123_db1` for its website (WordPress,
prefix `wp_`) and for Kasmin (prefix `kasmin_`). On Monday night Kasmin writes its daily backup: 105 tables `kasmin_…`, no
table `wp_…`. On Tuesday a volunteer deletes an event by mistake; an administrator restores Monday's backup in the browser.
The 105 tables of Kasmin are back as they were on Monday night; the blog post the website published on Tuesday morning is
still there, because the tables `wp_…` were not touched.

**Without Kasmin** (`mysql` or phpMyAdmin): a backup contains `DROP TABLE IF EXISTS` and `CREATE TABLE`
only for Kasmin's tables, so importing it does not touch the other tables either. A table of Kasmin that a newer version
added and the backup does not know stays, though – the restore in the browser removes it.

## Before the installation: tables that are there already

Kasmin installs into a database that has **no table of its migrations with its prefix** (`kasmin_migrations`). Other tables
do not stop it: such a database counts as empty. But before anything is created, the set-up script and `/install` say what
they found:

- **Tables of other applications** – listed (the first 15 names) with what happens: with a prefix *Kasmin creates its own
  tables with the prefix kasmin_ and leaves these alone*; without a prefix the advice to use one, because Kasmin's tables
  then get plain names (`people`, `settings` …) that are hard to tell apart from those of the other application.
- **Tables Kasmin is about to create** (e.g. `kasmin_people` without `kasmin_migrations`, left over from an installation
  that stopped half way, or `sessions` of another application without a prefix): the installation would stop at the first
  of them. `/install` and `php artisan kasmin:install` refuse to start and name them; choose another prefix or delete these
  tables in the database administration of your hoster. The set-up script names them in its note.
- **Another installation of Kasmin** with another prefix: named; it is not touched. If it is the installation you want to
  use – most often because `DB_PREFIX` was changed or added later, e.g. with the example `compose.yaml` –, do not install: set `DB_PREFIX` to its prefix (remove the line for none). The Docker container does
  not install by itself in this case (nor with a table in the way), even with `KASMIN_ORGANISATION` and
  `KASMIN_ADMIN_EMAIL`: it writes the note and the address of `/install` to its log.

The set-up script shows its note once in the form: enter the password of the database again and click *Download, verify
and unpack* a second time to go on (or change the prefix first). On the command line it prints the note and goes on.

## Limits

- **The prefix cannot be changed later.** Kasmin offers no function to rename the tables of an installation, and a backup
  can only be restored into an installation with the same prefix. To move an installation to another prefix, an expert
  renames every table in the database (`RENAME TABLE people TO kasmin_people, …`) while Kasmin is stopped, then sets
  `DB_PREFIX` in `.env` – not supported, and not needed for normal use.
- **A shared database is not a separation.** The database user can read every table of the database – Kasmin's included.
  Choose applications you trust, keep all of them up to date, and prefer a database of its own where the hoster allows it.
- **The limits of the hoster count for both** (size, connections, queries per hour).
- **Names Kasmin used once count as its own** without a prefix: in a shared database without a prefix, a table of another
  application with such a name (e.g. `users`, `sessions`, `jobs`, `cache`) would be taken for one of Kasmin's. That is one
  more reason for the prefix in a shared database.
- **Index names.** MariaDB and MySQL allow names of at most 64 characters. With a prefix a few of Kasmin's generated index
  names would be longer; they are shortened to 55 characters plus a short checksum. Without a prefix all names stay as they
  were.

## Example: Kasmin next to a website in one database

The hosting package offers one database `web123_db1`; the website uses it with the prefix `wp_`.

1. Upload `kasmin-setup.php` into the empty folder of the (sub)domain for Kasmin and open it.
2. Database: host `localhost`, name `web123_db1`, user and password of that database; **Prefix of the tables:** `kasmin_`
   (filled in).
3. *Download, verify and unpack.* The script answers with its note: *The database already contains 12 tables of other
   applications: wp_commentmeta, wp_comments, … Kasmin creates its own tables with the prefix kasmin_ and leaves these
   alone – also when it makes or restores a backup.* Enter the password again and click once more.
4. `/install` opens and shows the same in the box *Database* (prefix `kasmin_`, taken from `.env`); install as usual.

Afterwards phpMyAdmin shows both applications in one list, sorted by name: `kasmin_…` and `wp_…`.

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

SQLite (tests, small trial installations) has no storage engines; the checks are skipped there.

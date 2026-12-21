# Database: a database of its own or a shared one

Kasmin runs best in a **database of its own**. With the **prefix of the tables** it also runs in a database it shares with other applications (for example the only database of a cheap
package, next to WordPress): Kasmin then touches only its own tables – in installation, updates, backups and restores.

**A database of its own is better**, because

- in a shared database the database user can read and change every table: a security hole in the other application reaches the data in Kasmin;
- backups and restores of the hoster affect the whole database and reset the other application too;
- size and connections are limited and both share them.

Most hosters create another database in a minute in the customer menu; look there first.

## The prefix of the tables

The prefix stands before the name of every table: with `kasmin_` the table of the people is called `kasmin_people`. New installations propose `kasmin_`; it is the line `DB_PREFIX=kasmin_`
in `.env` (without the line: no prefix). Allowed are lower-case letters, digits and `_`, at most 20 characters, not starting with a digit. **Set it before the installation and never change it
afterwards**: Kasmin would no longer find its tables.

It is set in the field *Prefix of the tables* of the set-up script (command line: `--db-prefix=`), in `/install` only for an `.env` written by hand, in Docker with the variable `DB_PREFIX`. SQLite (small
trial installations, tests) never uses a prefix and suits only a few people at the same time.

## How Kasmin tells its tables apart

Kasmin knows the names of all tables it ever created. A table belongs to the installation if its name is **the prefix followed by one of these names**:

```text
prefix kasmin_                        no prefix
kasmin_people        Kasmin           people           Kasmin
kasmin_wp_notes      not Kasmin       kasmin_people    not Kasmin (another installation)
wp_posts             not Kasmin       wp_posts         not Kasmin
```

Kasmin never reads, changes or deletes foreign tables. This holds for the installation, updates, backups, restores, the check of the storage engine and the merging of duplicate entries. Without a
prefix, names such as `users`, `sessions` or `cache` count as tables of Kasmin: one more reason for a prefix in a shared database.

## Backups and restores in a shared database

A backup contains only the tables of the installation and begins with `-- Table prefix: kasmin_`. When restoring in the browser, Kasmin

1. checks the file (complete, same kind of database, only statements of a Kasmin backup);
2. refuses a backup with another prefix, and one whose table has a foreign key to a table that is not Kasmin's (a prepared file could otherwise bind the other application to Kasmin);
3. refuses a backup that also contains tables of other applications: restoring part of it would leave the applications at different states, restoring all would reset the other one. Remove those
   tables from the backup by hand or load it into a database of its own;
4. saves the current state as `before-restore`, deletes its own tables (also unknown ones) and runs the statements.

The tables of the other application stay as they are. Without Kasmin (`mysql`, phpMyAdmin) the import of a backup leaves the other tables alone too; a table that only a newer version created stays
behind. Steps: [Backing up and restoring](../backup.md).

## Before the installation: tables that are there already

Kasmin installs into any database that has no table `<prefix>migrations`; tables of other applications do not stop it. The set-up script and `/install` first say what they found:

- **Tables of other applications** (the first 15): Kasmin creates its own with the prefix and leaves these unchanged. Without a prefix they advise taking one.
- **Tables Kasmin is about to create** (say `kasmin_people` without `kasmin_migrations`, left from an aborted installation): `/install` and `kasmin:install` do not start and name them. Choose another prefix
  or delete the tables in the database administration.
- **Another installation of Kasmin** with another prefix: stays untouched. If that is yours, do not install; set `DB_PREFIX` to its prefix. The Docker container then does not install by itself but
  writes a note to its log.

The set-up script shows the note once: enter the password again and click once more, or change the prefix first.

## Limits

- The prefix cannot be changed later; only an expert can rename every table with Kasmin stopped and change `DB_PREFIX`. Not supported.
- A shared database separates nothing: keep all applications up to date and take a database of its own where you can.
- The limits of the hoster (size, connections) apply to both.

## InnoDB: the storage engine of the tables

Kasmin needs **InnoDB**, the default of MariaDB and MySQL: transactions (an invoice and its booking are saved together or not at all), row locks (no duplicate invoice numbers) and foreign keys. The older engine
MyISAM has none of them and does not complain.

- Kasmin creates every table with InnoDB whatever the server's default is; the installers stop if the server cannot do InnoDB.
- The **system status** checks every table and shows an error with the tables of another engine (for example after an import into a database whose default is MyISAM), and a system notification.
- **Convert the tables to InnoDB** (button under the error, administrators): Kasmin makes a backup first and converts the tables one after the other; the data stays. Foreign keys that MyISAM
  ignored are not added afterwards. In phpMyAdmin: *Operations → Table options → Storage engine*.

# Backing up and restoring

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

*Administration → System → Backups → Save the key* (administrators only; other roles do not see the page). It stands with the
backups because the key belongs to them: a backup only opens safety sheets, IBANs and the passwords of the settings together with the key. The system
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
2. **Confirm once more**: *Send the code by mail* sends a one-time code to the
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
one – unless the old key goes to `APP_PREVIOUS_KEYS`. It also ends all sessions and makes the links in mails invalid. Do not change the key without a reason.

### Why not in the REST API or MCP

The key opens every encrypted value of the installation, also for whoever only has a copy of the database. An API
token is meant to be stored in programs and given to assistants; it never confirms anew, and an AI assistant would pass
the key on to its provider. Saving the key is something a human does once, after confirming with
a code by mail – so there is deliberately **no endpoint and no tool** for it, and `GET /settings` never contains it.
When the key was saved last can be read in the audit log (`audit:read`).

## Backups

Kasmin writes a database backup every night (02:30, needs the cron job) to `storage/app/private/backups` and keeps the last 7 daily ones
(*Administration → Global settings → Keep daily backups*); backups before upgrades are kept. *Administration → System → System status* shows the last one. `php artisan kasmin:backup`
makes one at once. **Copy the backups to another place too**: they are on the same server, and they contain personal data. Uploaded files
and the `.env` file with the `APP_KEY` are not included; without this key, encrypted data such as safety sheets cannot be read.
**Save the key once, apart from the backups**: *Administration → System → Backups → Save the key* shows it or downloads it
as a file encrypted with a password of your choice – see [System → Saving the key](#saving-the-key).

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

**The format:** AES-256 with a key made from the passphrase by PBKDF2-SHA256 with **600,000 rounds** (the
recommendation of OWASP), and an **HMAC-SHA256 over the whole file** (encrypt, then MAC): a file that was changed – one bit is
enough – is refused before anything is decrypted, with the message *wrong passphrase, a changed or damaged file …* (with a
wrong passphrase the check fails in the same way). The file starts with the line `KASMIN-BACKUP-2` and the check (81 bytes),
followed by an ordinary OpenSSL file. Without Kasmin (this skips the check):

```
tail -c +82 FILE.sql.gz.enc | openssl enc -d -aes-256-cbc -pbkdf2 -iter 600000 -md sha256 -out FILE.sql.gz
```

### Restore a backup

**In the browser** (administrators, MySQL and MariaDB): *Administration → System → Backups → Restore a backup*. Choose a backup of the
server or upload a file (`.sql.gz`, or an encrypted `.enc` with its passphrase), type the word shown and confirm. Kasmin checks that the
file is a complete backup of the same kind of database, saves the current state as a backup named `before-restore`, replaces everything in
the database and asks everybody to log in again. If the backup is older than the installed version, the upgrade notice appears and an
administrator starts the upgrade as usual. A backup of a version before 0.66 is refused
([why](upgrading.md#from-a-version-before-066-a-new-installation)). Uploaded files and the `.env` file with the `APP_KEY` are not part of a
backup: restoring on another server needs the same key, otherwise encrypted data such as safety sheets cannot be read.

**Only the tables of Kasmin.** A backup holds only the tables of the installation, and a restore drops and
creates only those: in a database shared with other applications their tables stay as they are. A backup of an installation
with another [prefix of the tables](technical/database.md) is refused, and so is a file that also contains tables of other applications
(never restored in part; clean it by hand or import it into a database of its own). See [Database → Backups and restores in a shared database](technical/database.md#backups-and-restores-in-a-shared-database).

**Only what a backup of Kasmin contains.** Before anything is changed, Kasmin reads the whole file and checks
every statement against the list of what its backups consist of: `SET NAMES`, `SET FOREIGN_KEY_CHECKS`, `SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO'`,
`DROP TABLE IF EXISTS`, `CREATE TABLE` (InnoDB, MyISAM or Aria, named once – without `SELECT`, folders or connections to other servers) and
`INSERT INTO` with plain values. Anything else – `GRANT`, `CREATE TRIGGER`, `SELECT … INTO OUTFILE`, a table that reads files
of the server – stops the restore with *This is not a backup of Kasmin: statement 7 ("GRANT ALL …") is not one Kasmin writes.
Nothing was changed.* A file that was prepared or slipped to an administrator can therefore not do more than a backup can.
The check reads every statement the way the database server does: a comment, a text in double quotes or another SQL mode
(they could hide SQL from the check) is refused, too – Kasmin never writes them. So is a second storage engine in a
`CREATE TABLE`, however it is written (`ENGINE=InnoDB ENGINE 'CONNECT'`: the server takes the last one). A backup edited by hand (e.g. with
phpMyAdmin) may be refused for the same reason; restore it with the database tools then. A foreign key of a
table of Kasmin may only refer to another table of Kasmin of the same installation
([Database](technical/database.md#backups-and-restores-in-a-shared-database)).

**Without Kasmin** (e.g. when the installation does not start):

Restoring replaces **all** data of the target database. Stop Kasmin first (maintenance mode or stop the container), and keep a copy of the
current state. A complete backup ends with the line `-- End of backup`.

```
zcat kasmin-daily-….sql.gz | mysql -u USER -p DATABASE          # or mariadb; phpMyAdmin: Import
```

Afterwards run `php artisan kasmin:upgrade`. The `APP_KEY` in `.env` must be the one the backup was made with – the saved key
(see [Restoring with backup and key](#restoring-with-backup-and-key)).

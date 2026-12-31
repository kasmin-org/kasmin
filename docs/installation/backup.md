# Backing up and restoring

## What is it for?

Kasmin backs up your database every night. So that a failed server does not cost you all your data, you need two more things: a **copy outside the server** and the **key of the installation**, kept apart.

The key (the line `APP_KEY=…` in the file `.env`, in Docker a variable or a file in the volume `storage`) encrypts what nobody may read who has only the database: health forms with health data, IBANs and the passwords of the settings. It is **deliberately in no backup**.

```text
Backup of the database + key  →  everything readable
Backup of the database alone  →  people, events, invoices – but every encrypted value stays
                                  unreadable for good (also for the developers of Kasmin)
```

**Uploaded files** are not in the backup either: receipts, PDFs of supplier invoices, documents, logo and images. They need a copy of their own ([Saving uploaded files](#saving-uploaded-files)).

## When do I take what?

| I want … | Then … |
| --- | --- |
| to be backed up at night | do nothing: Kasmin backs up at 2:30 ([cron job](cron.md) needed) and keeps the last 7 days |
| not to lose everything if the server fails | set up a [copy outside the server](#set-up-a-copy-outside-the-server) |
| to be able to read everything in an emergency | [save the key](#saving-the-key) |
| not to lose receipts and other uploads | [copy the folder](#saving-uploaded-files) `storage/app/private` regularly |
| to freeze a state before an intervention | **Back up now** |

## Example

The server of Sportverein Beispieltal with 240 people fails. The nightly backups are in a Nextcloud. On a new server the backup restores 240 people, 3 years of events and 1,150 invoices. Without the old key the 180 health forms, the 35 IBANs and the password of the mail account would be unreadable: all families would have to fill in the forms again. With the saved key the new installation reads everything as before. The scanned receipts only come back if the club also copied the folder with the uploads.

## How to do it

### Look at backups and back up now

1. Open *Administration → Backups*.
2. Click **Back up now** to write a backup at once. **Download** puts one on your computer. Every download is in the log.
3. How many daily backups stay is set under *Administration → Global settings → Backups* at *Keep daily backups (days)*. Backups before an update always stay. The system status shows the last one.

### Set up a copy outside the server

A backup on the same server does not help if the server is lost. Every night Kasmin can send an encrypted copy to a folder of a storage service that speaks **WebDAV** (e.g. Nextcloud or a storage box).

1. Open *Administration → Global settings → Backups* and switch on **Copy outside the server**. The fields for it appear below.
2. Enter the *Address of the folder (WebDAV, https)*, e.g. `https://cloud.example.org/remote.php/dav/files/verein/backups`, plus *User name* and *Password or app password*.
3. Choose a *Passphrase for the encryption* of at least 12 characters and **write it down outside Kasmin**. Without it no copy is sent, and the copies cannot be opened. The same passphrase is used for **Download encrypted** on the page *Backups*, also without a copy outside.
4. Save. The first copy goes out with the next backup. The system status shows when the last one was sent, or the error.

If an address is stored but the switch is off, no copy is sent. Kasmin says so on the page and asks, after a passphrase was saved, whether to switch the copy on.

Switching it off ends the copies; address, login and passphrase stay stored, and so do the copies at the storage service.

To open a copy again: *Administration → Backups → Open an encrypted backup*. Upload the file ending in `.enc` and you get the backup (`.sql.gz`) back.

### Saving uploaded files

Everything you upload to Kasmin lies in the folder `storage/app/private` of Kasmin: receipts of expense claims and supplier invoices, documents and images of events, attachments of mailings, the logo. The database backup holds only the references to them, not the files. In Docker the folder is in the volume `storage`.

1. Connect to your web space by FTP or SFTP and open the folder of Kasmin.
2. Download `storage/app/private` to your computer or to storage outside the server. The first time takes a while; later only the changed files are needed.
3. Repeat this regularly, ideally after every month-end closing. Many hosts can also back up a folder daily by themselves: ask for a file backup.

To restore, put the folder back in the same place before you load the database backup.

### Saving the key

Save the key **once** and keep it **apart from the backups**: in a password safe, on a USB stick in the club’s safe, or with a second person on the board. A key next to the backups protects nothing.

1. Open *Administration → Backups* and go to **Save the key** (administrators only).
2. Under *How* choose **Download as a file** (recommended) or **Show it once on the screen** to copy the lines into a password safe.
3. You can choose a password for the file (at least 12 characters, Kasmin stores it nowhere). Then it is encrypted. **Without a password** whoever has the file and a copy of the database can read the encrypted data: put it only in a place that is protected itself, such as a password safe.
4. If you have logged in with a link or code within the last 10 minutes, click **Download the key** (or **Show the key**). That is all.
5. Otherwise click **Send a code to save the key**. The code goes to the address of your login and is valid for 10 minutes and once. Type the *Code from the mail* and click **Confirm and save the key**.

Kasmin remembers when the key was last saved. As long as it has never been saved, the system status and a notification remind the administrators. If the key changes, it counts as not saved again.

<details>
<summary>Opening the file without Kasmin</summary>

**Without a password** the file is called `kasmin-key-<domain>-<date>.txt`. Open it with a text editor: the lines with `#` say what it belongs to, the line `APP_KEY=base64:…` is the key.

**With a password** it is called `kasmin-key-<domain>-<date>.json` and is plain JSON: the password is turned into a key with Argon2id (salt, `opslimit` and `memlimit` are in the file), and the lines for `.env` are encrypted with it by XChaCha20-Poly1305. With PHP 7.2 or newer:

```sh
php -r '$d = json_decode(file_get_contents("kasmin-key.json"), true);
  $k = sodium_crypto_pwhash(32, readline("Password: "), base64_decode($d["salt"]), $d["opslimit"], $d["memlimit"], SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
  echo sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(base64_decode($d["ciphertext"]), "", base64_decode($d["nonce"]), $k) ?: "Wrong password or damaged file\n";'
```

The output is the lines `APP_KEY=base64:…` (and, if present, `APP_PREVIOUS_KEYS=…`).

</details>

### Restore a backup

Restoring replaces **everything** in the database. The current state is saved first as the backup `before-restore`.

1. On a new server: install the same or a newer version of Kasmin into an empty database ([Web space](web-hosting.md)) and enter the saved key in the file `.env` (replace `APP_KEY`, add `APP_PREVIOUS_KEYS`). In Docker set `APP_KEY` or `APP_KEY_FILE` before the start.
2. Open *Administration → Backups → Restore a backup*.
3. Choose *A backup of this server* or upload a file (`.sql.gz` or an encrypted `.enc` with its passphrase).
4. To confirm, type the word *restore* and click **Replace the database with this backup**.
5. Log in again. If the backup is older than the installed version, a person with administration rights starts the upgrade as usual ([Upgrading](upgrading.md)).
6. Check that a health form can be opened.

Kasmin first checks the whole file: it must be a complete backup made by Kasmin. A file edited by hand can be refused. A backup of a version before 0.66 is refused ([Upgrading](upgrading.md#important-version-066-needs-a-new-installation)). In a database that you share with other applications Kasmin replaces only its own tables ([Database](technical/database.md#backups-and-restores-in-a-shared-database)).

**Without Kasmin** (if the installation does not start): stop Kasmin first and keep a copy of the current state. Then import the backup with phpMyAdmin (*Import*) or `zcat kasmin-daily-….sql.gz | mysql -u USER -p DATABASE`. Afterwards run `php artisan kasmin:upgrade`. The key in `.env` must be the one the backup was made with.

### Why not in the REST API or MCP

The key opens every encrypted value. An API token is stored in programs and handed to AI assistants, never asks again, and would pass the key on to their provider. So only a person saves it, who has just logged in with a mail or enters a code from one. There is deliberately no endpoint and no tool for it.

## Typical mistakes

- **Encrypted data unreadable after a move.** The old key is missing in the new `.env`. Enter it before anyone opens encrypted data. With a wrong key data is not damaged, just not read.
- **Creating a new key.** That makes everything unreadable that was encrypted with the old one and ends all sessions. Do not change the key without a reason.
- **Forgetting the password of the key file or the passphrase of the copies.** Nobody can recover either.
- **No copy outside the server.** Then the backup is lost together with the server.
- **Only the database backed up.** After a failure the receipts are missing: the bookings point to files that no longer exist.

## Related topics

- [Upgrading](upgrading.md)
- [Cron job](cron.md)
- [Database](technical/database.md)
- [System status](../administration/system.md)

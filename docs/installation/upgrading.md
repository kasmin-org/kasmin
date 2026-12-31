# Upgrading Kasmin

## What is it for?

New versions bring improvements and fixes. Any person with administration rights can upgrade Kasmin in a few clicks. If you like, Kasmin does it by itself at night. Kasmin only goes forward: an older version cannot be installed again.

## Important: version 0.66 needs a new installation

**There is no update from a version before 0.66.** Version 0.66 builds its database anew and takes over neither the database nor a backup of an older version. From 0.66 on, updates work as usual.

If you try anyway, nothing is damaged: the update page of the old version does not offer the update. If you replaced the files by hand, Kasmin says *The database comes from a version before 0.66* and changes nothing. With the old files everything works again. *Restore a backup* also refuses an older backup.

How to switch:

1. In the old installation switch off *Administration → Global settings → Automatic updates → Install new versions automatically*. Otherwise it reports every night that the update did not work.
2. Export what you want to keep: filter the list under *People* and click **Export**. Make a last backup and keep it together with the key.
3. Install the new version next to the old one: in a folder of its own and an empty database, or in the same database with another *Prefix of the tables*. In Docker use new volumes. See [Web space step by step](web-hosting.md).
4. Import the people ([Importing](../people/import.md)). Set up forms, templates and settings anew. Invoices, bookings, registrations and the log stay in the old installation.
5. Delete the old installation when you no longer need it. It contains personal data.

## When do I take which way?

| You have … | Take … |
| --- | --- |
| web space, you want to decide yourself | [Upgrade by hand](#upgrade-by-hand) |
| web space, you do not want to care | [Automatic updates](#automatic-updates) (on by default) |
| Docker | fetch the new image, see [Docker](docker.md) |

## Example

The Elternverein Volksschule Musterstadt keeps automatic updates on, with 10 days of waiting and the time 05:00. When a new version appears, the administrators get a mail with the date two days before and a mail with the changes afterwards.

## How to do it

### Upgrade by hand

1. Open *Administration → Update* and click **Check for updates**.
2. If there are several newer versions, choose one. The newest is preselected. You need not install the versions in between first. Below you see all the changes and the requirements of the version (PHP, extensions, disk space, database).
3. Click **Update to … now** and confirm. Kasmin downloads the package only from GitHub and only over HTTPS and verifies it ([Signature](technical/signature.md)). Then it backs up the database and the program files and replaces the files. If something goes wrong, it restores the old ones.
4. Until the database is upgraded, **only administrators** can log in. Log in with a new login link and click **Upgrade now**. It can take a few minutes. If it does not finish, the page shows the details, and you can click **Try again**.

While the files are swapped, visitors briefly see the page “Kasmin is being updated”.

### Automatic updates

*Administration → Global settings → Automatic updates*: the switch *Install new versions automatically* is on by default. Below it you set after how many days (*Days after the release*, default 10) and at what *Time of day* (05:00) it installs. This needs the [cron job](cron.md).

- Two days before, all administrators get a notice with the date.
- If a newer version appears meanwhile, Kasmin cancels the update, and the waiting time starts anew for the newer one.
- Every update is preceded by a backup. If it did not work, the previous version keeps running, you are told, and Kasmin tries again the next night.

In Docker the switch is locked: update the image there.

### Asking for new versions

Kasmin learns about new versions from the list of releases on GitHub. Without a login GitHub allows only 60 requests per hour and address, and on web space many customers share an address. So the cron job asks only once a day, a few minutes before the time of the automatic update, even if that is switched off (then the time saved last counts). *Check for updates* asks once more, at most once a minute. If the limit is reached, the system status shows a warning with the next check.

### OPcache after an update

PHP keeps compiled program files in memory (OPcache). After an update Kasmin empties it itself. If your hosting company has switched that off, the system status says so: ask the hosting company to restart PHP after an update if errors occur.

### Update history

Under *Administration → Update* every update of this installation is listed: **date**, **from → to**, **kind** (*Automatic update*, *Update in Kasmin*, *Files replaced by hand*) and **done** or **failed**. *Show report* shows the backup, what the update changed in the data, and the changes of the versions in between. Only administrators see the history, because the report can name people.

## Typical mistakes

- **“The database is newer than this version.”** Someone put old files back. Install the newer version again. Going back to an older version is not possible.
- **“The update is not possible in one step.”** The version needs another one in between first. The page names it. Upgrade to that one first.
- **The update cannot be started.** The server does not meet the requirements of the new version. The list shows what is missing.
- **“Another update is running right now.”** Only one runs at a time. Wait a few minutes.
- **“Signature invalid.”** Kasmin did not install the package and changed nothing. See [Verify a signature](technical/signature.md).

## Related topics

- [Backing up and restoring](backup.md)
- [Docker](docker.md)
- [Cron job](cron.md)
- [Verify a signature](technical/signature.md)
- [Problems and solutions](troubleshooting.md)

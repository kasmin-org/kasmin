# Installation on web hosting

This is the recommended way: ordinary web hosting, no command line. You need FTP access (or the file manager of your
hoster), the panel of your hosting for the database, the domain and the cron job, and about 30 minutes. The minimum
requirements are in [Getting started](overview.md#what-you-need); every detail of the installation is in
[Installation](../admin/installation.md).

```text
 1 database  2 upload script  3 access code  4 unpack  5 domain → public/  6 mail in .env  7 /install  8 cron job
     panel        FTP             FTP         browser       panel              FTP          browser     panel
```

## 1. Create a database

In the panel of your hosting create an **empty MariaDB or MySQL database** (MariaDB 10.11 / MySQL 8.4 or newer) and
note the **host** (often `localhost`), the **name of the database**, the **user** and the **password**. A password
manager that makes 20 or more random letters and digits is a good choice; avoid quotes and line breaks, and the words
`true`, `false`, `empty` and `null` as password.

**Only one database in your package?** Kasmin runs best in a database of its own – create one more if your hosting allows
it. If not, Kasmin can share the database with your website or another application: the set-up script proposes the
**prefix of the tables** `kasmin_` (keep it), Kasmin then only ever touches its own tables, also in backups and restores.
Details, reasons and limits: [Database](../admin/database.md).

## 2. Upload the set-up script

1. Download [`kasmin-setup.php`](https://raw.githubusercontent.com/kasmin-org/kasmin/main/installer/kasmin-setup.php)
   (the file `installer/kasmin-setup.php` of the repository).
2. Upload it by FTP into the folder your domain shows, e.g. `htdocs/` or `www/`.
3. Open it in the browser: `https://camp.example.org/kasmin-setup.php`. The page *Kasmin Setup* checks the
   **requirements** (PHP version, extensions, write permissions) and shows a ✓ or ✗ for each. Switch between *Deutsch*
   and *English* at the top right.

## 3. Read the access code via FTP

The page asks for an **Access code**. The script has just written it into the file `kasmin-setup-code.php` next to
itself. Download this file by FTP (or open it in the file manager of your hoster) – in the browser it shows nothing:

```
<?php exit; /* Kasmin set-up – this file shows nothing in the browser. Read it via FTP.
Access code: K7QD-M3XA-9PWR
…
```

Type the code (upper or lower case and the dashes do not matter) and press **Continue**. Only somebody with access to
your web space can read it – that is the protection of the script. A wrong code is answered only after a few seconds.
The page stays open for 30 minutes; after that it asks for the code again. More:
[The access code of the set-up script](../admin/installation.md#the-access-code-of-the-set-up-script).

## 4. Download, verify and unpack

Now the page loads the versions of Kasmin from GitHub and shows the form:

| Field | What to enter |
|---|---|
| **Version** | the newest one (at the top); the links below the field show the changes. *Development mode* is only for tests |
| **Target directory** | where Kasmin goes; suggested is a folder `kasmin` next to the folder of the script. Better **outside** the folder the domain shows; the folder must be empty |
| **Driver**, **Host**, **Port** | MariaDB or MySQL, the host of step 1 (often `localhost`), port `3306` |
| **Database name**, **User**, **Password** | from step 1 |
| **Address of the installation (URL)** | e.g. `https://camp.example.org` – with `https://`, without a `/` at the end |
| *Delete this setup script afterwards* | leave it ticked |

Press **Download, verify and unpack**. The script checks the database, downloads the package over HTTPS from the
releases of Kasmin on GitHub, **verifies its checksum**, unpacks it and writes the configuration file `.env`. At the end
it says *Kasmin was unpacked to:* and shows an address like

```
https://camp.example.org/install?token=3f9c0a…
```

**Write this address down.** It contains the **one-time token** without which `/install` does not start. Should you lose
it: it is also in the file `.env` in the target directory, in the line `KASMIN_INSTALL_TOKEN=…` (readable by FTP), until
the installation is done.

## 5. Point the domain to the folder public

In the panel of your hosting set the **document root** (the folder of the domain) to the folder `public` inside the
target directory, e.g. `kasmin/public`. Only this folder may be reachable from the internet: the configuration with the
database password is one level above. If your hoster cannot do that, see
[Hosting → The folder of the domain](../admin/hosting.md#the-folder-of-the-domain-public).

## 6. Enter the mail server in .env

Kasmin has no passwords: you log in with a link and a code that Kasmin sends by mail. Before the first login Kasmin
therefore needs a mail server. Download the file `.env` from the target directory by FTP, open it with a text editor and
**change** the lines that start with `MAIL_` (they are there already – change them, do not add them a second time):

```ini
MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=mail.example.org
MAIL_PORT=465
MAIL_USERNAME=office@example.org
MAIL_PASSWORD="your mailbox password"
MAIL_FROM_ADDRESS=office@example.org
MAIL_FROM_NAME="Example Camp"
```

- `MAIL_HOST`, `MAIL_USERNAME`, `MAIL_PASSWORD`: the SMTP access of your mailbox (your hoster or mail provider names
  them, often in the help for mail programs).
- Port **465** with `MAIL_SCHEME=smtps`; for port **587** (STARTTLS) write `MAIL_SCHEME=smtp` and `MAIL_PORT=587`.
- Put the password in double quotes; inside it write `\"` for a quote and `\\` for a backslash.

Upload the file again (it keeps its name `.env`). After the first login you enter the mail account in the
administration ([First login](first-login.md#3-check-that-mails-arrive)); from then on that one counts.

## 7. Install in the browser

Open the address with the token from step 4. The page *Install Kasmin* shows the requirements of the server and asks for:

| Field | Meaning |
|---|---|
| **Name of the organisation** | e.g. *Example Camp*; on invoices, mails and the start page |
| **Language** | German or English – the one language of the installation (interface, mails, documents) |
| **Template** | *Children's and youth camp* (children, legal guardians, safety sheet) or *Club without children* – both can be changed later ([Templates](../admin/installation.md#templates)) |
| **Default content** | *Install the standard content in the chosen language* (forms such as the safety sheet, mail templates, automations, roles); *No defaults* is not recommended |
| **Use accounting?** | *Yes* keeps the books (periods, bookings, expense claims); *No, only invoices* if you keep your books elsewhere ([Accounting](../admin/installation.md#accounting)) |
| **Name of the first administrator**, **E-mail address of the first administrator** | you: you log in with this address |

Read the **disclaimer** below the form, tick it and press **Install**. The page *Kasmin is installed* follows; the token
is used up and `/install` is closed for good.

## 8. Set up the cron job

**Without a cron job no mail leaves Kasmin** (except the login mails) and nothing happens on time. Set it up now:

1. Make a token: at least **32 random characters** (letters and digits, e.g. from a password manager).
2. Add it to `.env` (FTP, as in step 6) as a new line: `KASMIN_HOOK_TOKEN=…`.
3. In the panel of your hosting create a cron job that calls this address **every 5 minutes** (every minute is faster):

   ```
   https://camp.example.org/system/cron?token=YOUR_TOKEN
   ```

4. Open the address once in the browser: the answer must be a short JSON text with `"ok":true`.

The details, an example for all-inkl.com and the typical errors (404, 301/302, the login page instead of JSON) are in
[Hosting → The cron job](../admin/hosting.md#the-cron-job-required). The token is a password: do not put it into tickets,
screenshots or chats.

## Next step

[First login](first-login.md): log in, check the mails and the system status, and save the key of the installation.

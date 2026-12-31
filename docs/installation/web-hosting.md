# Web space step by step

## What is it for?

This is how you install Kasmin on ordinary web space, in the browser and without a command line. A wizard leads you through seven steps. A bar at the top shows where you are. You can always go back, but go forward only when a step is right.

## What do I need beforehand?

- an **FTP access** (or the file manager of your hosting company) and the hosting **control panel**
- a **domain or subdomain of its own with HTTPS** and an **empty folder** it points to (e.g. `kasmin.example.org`)
- an **empty database** (MariaDB or MySQL). Create it in the control panel, often under *Databases* or *MySQL*. Write down the server (usually `localhost`), name, user and password.
- the login data of a **mailbox** that Kasmin sends mails from: outgoing mail server, user name, password
- about 20 minutes

## Example

Sportverein Beispieltal installs on `kasmin.example.org`. The database is called `kasmin01`, the user `kasmin01`, the server `localhost`. Mails are sent through the mailbox `kasmin@example.org`.

## How to do it

### 1. Upload the set-up script

1. Download [`kasmin-setup.php`](https://github.com/kasmin-org/kasmin/releases/latest/download/kasmin-setup.php). This address always gives the newest version.
2. Upload the file by FTP into the empty folder of the domain.
3. Open `https://kasmin.example.org/kasmin-setup.php` in the browser.
4. The page checks PHP, the PHP extensions and the permission to write. If everything is green, tick *I have read the disclaimer and accept it.* and click **Continue**.
5. If something is red, switch it on in the control panel (e.g. a newer PHP version) or ask the support of your hosting company. Then reload the page.

### 2. Enter the database

1. Enter *Server (host)* and *Port* (usually `localhost` and `3306`), the *Name of the database*, the *User* and the *Password*.
2. Leave the *Prefix of the tables* at `kasmin_` (more: [Database](technical/database.md)).
3. If the database is on another server, choose **encrypted connection (TLS)** under *Encryption of the connection*.
4. Click **Check and continue**.

<a id="access-code"></a>**Does the page ask for an access code?** That happens when the script was uploaded more than 60 minutes ago or the database is not on this server. The code stops strangers from setting up Kasmin in your folder. This is how you get it:

1. Download the file `kasmin-setup-code.php` from the same folder by FTP (or open it in the file manager of your hosting company). It shows nothing in the browser.
2. Open it with a text editor and type in the code (e.g. `K7QD-M3XA-9PWR`).

Simpler: upload `kasmin-setup.php` again. Then the 60 minutes start anew.

### 3. Download Kasmin

1. The newest version is already chosen. Click **Download, verify and unpack**. *Development versions* are for testing only; the list then shows branches with a development package.
2. The script downloads Kasmin from GitHub in pieces, checks checksum and signature ([you can also do it by hand](technical/signature.md)) and unpacks it. A bar shows the progress. It takes a few minutes.
3. If it stops or you close the browser, open the script again. It goes on where it was.
4. At the end the script saves the settings (file `.env`) and deletes itself. After a short countdown step 4 opens; **Continue** opens it at once.

Did you already unpack the ZIP package of Kasmin yourself? Then open `https://kasmin.example.org/setup.php`. It checks the files instead of downloading them.

### 4. Enter the organisation

Enter the *Name of the organisation*, the *Country of the organisation*, the *Currency* and the *Language*. The *Public URL of this installation* is filled in: check it. Every link in a mail leads there. Click **Continue**.

### 5. Create the first person with administration rights

Enter your first name, your last name and your e-mail address. You log in with this address later. Click **Continue**.

### 6. Set up sending e-mails

Kasmin has no passwords: everybody logs in with a link or a code from a mail. So sending has to work before you go on. Kasmin sends you a code, which checks the sending and your address at once.

Leave **Through a mail server** chosen and enter the outgoing mail server (SMTP) of the mailbox:

1. *Server (host)*: Kasmin proposes the mail server of your domain, with its origin under the field. Your hosting company names the data, often in the help for mail programs.
2. *Encryption*: choose **STARTTLS** with port 587 or **SSL/TLS** with port 465. The port adjusts. “No encryption” only if the mail server is on the same server.
3. Enter *User name* (often the mail address), *Password*, *Sender address* and *Sender name*.
4. Click **Send code**. If something is wrong, Kasmin says what. Otherwise you get a mail with a code of six characters, for example `K7M-2QX`.
5. Enter it under *Code from the mail* and click **Continue**. The code is valid for 30 minutes.

**No mail arrives?** Look in the spam folder and wait a few minutes: some mail servers take mails of new senders only at the second try. After a minute, **Send again** works. If your address is misspelt, click **Change address**. What you have entered stays.

**Directly from this server** is only for experts with a server of their own. Kasmin then first checks port 25, the server name, SPF and DKIM and says what is missing ([Sending directly](mail-server.md#sending-directly)). A new record in the DNS sometimes takes hours. You can close the page and go on up to a day later in the same browser: open `https://kasmin.example.org/install`. If the page then asks for the one-time token, it is in the file `.env` ([the one-time token](technical/installer.md#the-one-time-token-of-install)). The DKIM key stays the same in any case.

### 7. Choose the content and install

1. Choose what you start with: **Club**, **Club with children** or **Camp**. You can change everything later. What each choice creates: [Templates](technical/installer.md#templates).
2. Under *Use accounting?* choose whether you keep the books in Kasmin. *No, only invoices* is preselected and can be changed later.
3. Click **Install**. The page sets up the database in stages (*Setting up the database 4/9*, then creating the content). Keep it open until *Kasmin is installed* appears. If something stops, reload the page: it goes on where it was.

### Afterwards: set up the cron job

The last page shows the ready commands of your installation with a copy button. Use them to set up the [cron job](cron.md). Without it no mail leaves Kasmin.

### Afterwards: open Kasmin

Click **Open Kasmin**. You are logged in at once. The button works once and for an hour. Go on with [Your club in an hour](../getting-started/first-setup.md). Also save the [key of the installation](backup.md#saving-the-key).

## Typical mistakes

- **The access code is asked for, but the file shows nothing.** That is right: download it by FTP instead of opening it in the browser.
- **“The folder is not empty”.** Kasmin unpacks only into an empty folder. Create a new one.
- **Nothing happens after “Install”.** Keep the page open or reload it.
- **The code does not arrive.** Look in the spam folder, wait a few minutes and check the address of step 5. More: [Typical mistakes with sending e-mail](mail-server.md#typical-mistakes).

More under [Problems and solutions](troubleshooting.md).

## Related topics

- [Cron job](cron.md)
- [Sending e-mail](mail-server.md)
- [Problems and solutions](troubleshooting.md)
- [For technicians: the installer](technical/installer.md)

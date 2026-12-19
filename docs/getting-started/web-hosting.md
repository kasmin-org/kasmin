# Installation on web hosting

The recommended way: ordinary web hosting, no command line. You need FTP access (or the file manager of your hoster), the panel
of your hosting for the database, the domain and the cron job, and about 20 minutes. One wizard leads through seven steps; a bar
at the top shows where you are – back is always possible, forward only once a step is right.

```text
 kasmin-setup.php:  1 Requirements · 2 Database · 3 Version   →   /install:  4 Organisation · 5 Mail server · 6 Administrator · 7 Content
```

**Before you start:** create an empty folder for a domain or subdomain of its own (e.g. `kasmin.example.org`, with HTTPS) and an
empty **MariaDB or MySQL database** in the panel of your hosting; note server (often `localhost`), name, user and password.

## 1. Requirements

1. Download [`kasmin-setup.php`](https://github.com/kasmin-org/kasmin/releases/latest/download/kasmin-setup.php) – this
   address always gives the newest version.
2. Upload it by FTP into the empty folder of the domain and open `https://kasmin.example.org/kasmin-setup.php`.
3. The page shows PHP, the PHP extensions and the permission to write – all green? Tick the **disclaimer** and click
   **Continue**. Something red: switch it on in the panel of your hosting (e.g. the PHP version) or ask its support.

## 2. Database

<a id="database"></a>Enter server and port (`localhost`, `3306`), the name of the database, user and password; keep the
prefix `kasmin_`. A database on another server: choose **encrypted connection (TLS)**. Click **Check and continue**.

<a id="access-code"></a>**The page asks for an access code** (after 60 minutes, or for a database that is not on this server):
download the file `kasmin-setup-code.php` next to the script **via FTP**, open it with a text editor and type the code. In the
browser the file shows only "This file can only be read via FTP".

## 3. Version

The newest version is chosen. Click **Download, verify and unpack** – a bar shows the progress (downloaded in pieces of 5 MB,
then checked and unpacked). If it stops or you close the browser, open the script again: it goes on where it stopped. At the
end the script deletes itself and opens step 4. A version shown in red does not fit your server; the text says why.

Unpacked the ZIP package yourself instead? Open `https://kasmin.example.org/setup.php`: it checks the files instead of
downloading them.

## 4. Organisation

The name of your organisation, its country, the currency (euro or franc, it follows the country), the address of Kasmin (filled in,
check it) and the language. **Continue.**

## 5. Mail server

Kasmin sends the login link by e-mail, so enter the outgoing mail server (SMTP) of the mailbox Kasmin sends from:

- **Server** – filled in with the mail server of your domain (MX record) or another proposal below the field (with its origin,
  e.g. *mail server of the domain* or *name of this server*); for Microsoft 365 and Google Kasmin proposes
  `smtp.office365.com` or `smtp.gmail.com` straight away. The **port** next to it (587 to begin with).
- **Encryption:** STARTTLS (usually port 587, also 25), SSL/TLS (usually 465) or none – only for the mail server on the same
  server; a note warns otherwise. Changing the encryption sets the matching port.
- User name, password, sender (proposals to click, e.g. `kasmin@` or `no-reply@` and your domain).

**Check** logs in to the server (with an address in *Send a test mail to* also with a test mail) and shows the result; then
**Continue**. If something is wrong, one sentence next to the buttons says what to do. Without a check *Continue* asks: *Check now* or
*Continue without a check*. *Set up later* works as well – see
[Mail server](../operations/installation.md#mail-server).

## 6. First administrator

Your name and e-mail address – you log in with it later. **Continue.**

## 7. Standard content and accounting

Standard content (recommended), the box **With children** (for children's and youth camps: safety sheet, roles for children,
sibling discount …) and the accounting (*No, invoices only* is chosen; *Yes* shows budgets, cost centres and funds). Click
**Install**: the page sets up the database in stages (*Setting up the database 4/9*, then *Creating the content*) – please
keep it open until *Kasmin is installed* appears. If something stops, reloading the page goes on where it was.

## Set up the cron job

The last page shows **the ready commands of your installation** with a copy button. Enter one of them in the cron job settings
of your hosting, every 5 minutes – [where and how](../admin/hosting.md#the-cron-job-required). Without it no mail leaves
Kasmin.

## Next step

Click **Open Kasmin**: you are logged in at once. Then open the mail to your address, so that you can log in later as well:
[First login](first-login.md). Something does not work:
[Common installation problems](../admin/installation-problems.md).

[Technical details →](../operations/installation.md)

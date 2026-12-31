# The installer in detail

The step-by-step guide with every click is [Web space step by step](../web-hosting.md); this page says what happens
underneath.

## On ordinary web hosting (recommended way)

The installation is **one wizard with seven steps**: 1–3 in the set-up script `kasmin-setup.php` (there is no Kasmin yet that could
show them), 4–7 in the web installer `/install` of the unpacked Kasmin. You go on only after a valid step.

- **1 Requirements:** PHP, extensions, write permissions, the [disclaimer](#disclaimer). The requirements come from the
  `requirements.json` of the release.
- **2 Database:** credentials, table prefix, optional TLS: the certificate is always checked and the session is verified with
  `Ssl_cipher`; a server without TLS is refused. Login, InnoDB and version are checked; only then does the script ask GitHub.
- **3 Version:** the package arrives in short stages (web hosting often stops a request after 30 seconds): download in pieces of 5 MB,
  check ([signature](signature.md)), unpack in blocks of 500 entries, move (`.htaccess` first). The state is kept in
  `kasmin-setup-state.php`; after an interruption it goes on where it stopped.

At the end the script deletes itself and its code file, writes `.env` and hands the one-time token to `/install`.

### The ZIP way

A package you unpacked yourself contains the script as `public/setup.php`. It checks **every file against `installer/files.sha256`**
(finds incomplete uploads, no protection against someone with FTP access) and goes on with step 2. Once
Kasmin is set up (`.env` and `storage/app/private/kasmin-configured.txt`), `setup.php` opens nothing any more (403).

### Steps 4–7 in /install

- **4 Organisation:** name, country (the currency follows; preselected by the language of the page), [suggestions for postcode and
  town](../../people/people.md#postcode-and-town) (ticked, shown where Kasmin has the postcodes of the country), public address, language.
- **5** first name, last name and e-mail address of the first person with administrator rights, **6 [sending e-mails](#sending-e-mails)**.
- **7** a [template](#templates) and the [accounting](#accounting) (preselected: *No, only invoices*), then *Install*.

*Install* sets up the database in stages (*Setting up the database 4/9*, the content last, in one transaction), because web hosting and
proxies stop requests early. One request runs at most a tenth of the migrations and starts no new one after 6 seconds. Until then the answers are in `storage/app/private/install-running.json`; while the file exists, the
database counts as not installed, and reloading goes on where it stopped. *Open Kasmin* on the last page logs in the first person with
administrator rights (once, for one hour, only in this browser).

## The access code of the set-up script

The script asks for a code in two cases only: **more than 60 minutes after the upload** (modification time of the file) or with a
database that is **not local**. Otherwise a stranger who finds the page first could install Kasmin into your folder with their own
database. The code is in `kasmin-setup-code.php`, a PHP file that shows nothing in the browser; read it via FTP. With the code the session
stays open for 30 minutes; delete the file and a new code is made.

- **Wrong codes** are answered after 2 seconds, each further one from the same address one second later (at most 10); at most 3 wait at
  once. Wrong codes of one address never hold up others.
- **Without a code:** at most 10 tests of the database per address and 30 in all within 5 minutes.
- **GitHub** is asked only after the code or after the database has answered, once per call; the list stays in the session for 10 minutes (limit: 60 requests an hour per address).

**The database is local** if the host is `localhost`, a Unix socket, a loopback address (`127.0.0.1`, `::1`), a private address
(`10.x`, `172.16–31.x`, `192.168.x`, `fc00::/7`, `fe80::/10`) or an address of this web server (`SERVER_ADDR`, the host name of the machine,
never the `Host` header). A host name counts only if **every** address it leads to is local; a name that does not resolve is not local.

### The one-time token of /install

Between unpacking and installing there is already a configuration. So `/install` demands a token (otherwise 403 with a field for it);
it holds until the installation is finished.

| Unpacked with | Where the token is |
|---|---|
| set-up script | handed over by POST to `/install/handover` (never in an address); also as `KASMIN_INSTALL_TOKEN` in `.env`, on the command line as the last line of the output |
| ZIP by hand | `storage/app/private/install-token.txt` (created at the first call; read it via FTP) |
| Docker | `docker logs kasmin` (`Not installed yet: open https://…/install?token=…`) or the variable `KASMIN_INSTALL_TOKEN` |

## Sending e-mails

Step 6. Without mails nobody can log in, so the step is **required**: the only way on is a code that Kasmin has sent in the chosen way to the
address of step 5. It proves the sending and the address at once; there is no confirmation mail after the installation any more. The way is
stored as the mail account; afterwards only an administrator changes it, under *Administration → E-mail sending*
([Setting up e-mail sending](../mail-server.md)).

- **Mail server:** server (host name), encryption (*STARTTLS*, usually 587; *SSL/TLS*, usually 465; *none* only for a mail server of this
  machine or the internal network, otherwise a warning), port, user name (empty without login), password (stored encrypted), sender.
  The certificate is always checked. Suggested are the mail server of the domain (MX; Microsoft 365 and Google become
  `smtp.office365.com` and `smtp.gmail.com`) and the name of this server (PTR).
- **Directly:** the [checks of direct delivery](../mail-server.md#sending-directly) come first. There is a code only once port 25 is open and SPF or DKIM is right.
- **Send code** connects, logs in and sends, for at most 25 seconds. A failure says in one sentence what to do (Microsoft 365: *SMTP AUTH*,
  Google: app password); the server's answer is under *Technical details*. If the server does not confirm the mail in
  time, the code counts all the same.
- **The code** has six characters like the login code (for example `K7M-2QX`) and is valid for 30 minutes, only for this address and exactly these data. After five wrong tries a new one is
  needed. Only its hash is stored. At most 5 codes go to one address within 15 minutes and 20 an hour in all, whatever the browser.
- **Going on later:** the session of the installer lasts a day, because a record in the DNS can take hours. The DKIM key is kept encrypted in
  `storage/app/private/install-dkim.json` and stays the same in a new session too. After the installation this file and the sessions of other browsers are deleted.
- A container pre-fills the fields from `KASMIN_MAIL_*` ([Docker](../docker.md)); then only the code is missing. The password from there
  goes only to the server it was given for; for another one the page asks again.

**The login link does not arrive:** on a command line, `php artisan kasmin:login-link admin@example.org` prints it. Otherwise change in
phpMyAdmin the table `mail_accounts` (with the prefix: `smtp_host`, `smtp_port`, `smtp_encryption` = `ssl` or `tls`, `smtp_username`,
`from_address`) and request the link again. A wrong password (encrypted) cannot be changed there:
install again, into an empty folder and an empty database ([Database](database.md)).

## On the command line

```sh
php kasmin-setup.php --target=/srv/kasmin --db-host=localhost --db-name=kasmin --db-user=kasmin --db-password=…
cd /srv/kasmin && php artisan kasmin:install
```

The target folder must be empty or missing; point the domain at it (with nginx at `public/`,
[Problems and solutions](../troubleshooting.md)). The command line needs no access code.

- **Set-up script:** `--db-driver`, `--db-host` (also a socket path), `--db-port`, `--db-name`, `--db-user`, `--db-password`,
  `--db-prefix` (`kasmin_`; empty for none), `--db-tls [--db-ca=…]`, `--app-url`. `--list` shows the versions, `--release=v…` picks one,
  `--source=file.zip` installs a local package (with `file.zip.sha256` or `--sha256=`; where a key is set also `.minisig` or
  `--signature=`, otherwise `--allow-unsigned`). The output ends with the address of `/install` and the
  [token](#the-one-time-token-of-install).
- **`kasmin:install`:** `--organisation`, `--locale`, `--country`, `--currency`, `--place-directory=yes|no`, `--admin-first-name`, `--admin-last-name`, `--admin-email`,
  `--template=club|children|camp|none`, `--accounting=yes|no`, `--accept-disclaimer` and the mail server (`--smtp-host`, `--smtp-port`,
  `--smtp-encryption=ssl|tls|none`, `--smtp-username`, `--smtp-password`, `--mail-from`, `--mail-from-name`; checked with a test mail to the
  administrator, `--skip-mail-test` stores it unchecked, `--no-mail` installs without). That does not confirm the address yet: Kasmin reminds of it after the login and sends a mail at a click. Without a terminal `camp` and *yes* apply; without
  `--accept-disclaimer` an administrator confirms later on the system status page.

## Templates

Step 7 asks what to begin with. Each template contains the previous one.

| | Club (`club`) | + Club with children (`children`) | + Holiday camp (`camp`) |
|---|---|---|---|
| Children and guardians | off | on | on |
| Health form | – | short (insurance, diet, allergies, medication, photos) | detailed (also vaccinations, swimming) |
| Otherwise | *Member number* (`M-0001`); membership types Regular, Associate, Honorary member; templates for an event with registration, meeting, general assembly; standard automations (off) | event for children | template Holiday camp (roles by age, deposit, sibling discount) |

Always created, also with *No standard content* (`none`): roles, chart of accounts, templates for invoices and letters, the registration
form. Everything is ordinary content; *Administration → Global settings* adds the children's and camp content later. A container chooses
with `KASMIN_TEMPLATE` ([Docker](../docker.md)).

## Accounting

The installer asks only: *Use the accounting?* With *No* Kasmin only issues invoices, payments and refunds. It can be switched on at any
time and off only while nothing is booked. Budgets, cost centres and funds start off ([Chart of accounts](../../accounting/chart-of-accounts.md)).
A container that installs itself takes *No*.

## Disclaimer

> Kasmin is free software under the GNU Affero General Public License v3.0 (AGPL-3.0): everybody may use, change and
> pass it on under the terms of this licence. Kasmin comes as it is, without any warranty (sections 15 and 16 of the
> AGPL). There is no claim to support, replacement, damages, warranty or guarantee – neither against the developers
> nor against anybody who contributes to Kasmin. You use Kasmin at your own risk, also in case of data loss. Regular
> backups kept outside the server, and keeping the key of the installation safe, are the responsibility of whoever
> runs the installation. What cannot be excluded by law (for example liability for intent or gross negligence)
> remains unaffected.

Every installer shows it before installing; the confirmation is stored. Who confirmed it and when: *Administration → System status →
About Kasmin*. No legal advice. In practice: set up a [copy outside the server](../backup.md), [save the
key](../backup.md#saving-the-key), practise a restore.

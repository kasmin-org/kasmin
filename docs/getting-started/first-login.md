# First login

Kasmin has two doors, both at the address of your installation:

| Address | For | What it is |
|---|---|---|
| `https://camp.example.org/admin` | the office: administrators, board, leaders, team with rights | the **administration**: people, events, mails, invoices, settings |
| `https://camp.example.org/portal` | legal guardians, participants, members, team | the **portal**: everybody's own data, children, registrations, invoices ([portal handbook](../portal/overview.md)) |

The start page `https://camp.example.org/` leads everybody who is logged in to the right door: people with a role in
the administration go to `/admin`, everybody else to `/portal`. There is one login for both.

## 1. Log in

**Right after the installation on web hosting**, click **Open Kasmin** on the last page: you are logged in. Then open the link in the mail
that Kasmin sends you – that confirms your address, and the yellow note goes. If no mail arrives, correct the mail server under
*Administration → E-mail sending* **before** you log out.

Later, and with Docker:

1. Open `https://camp.example.org/admin`. You land on the page **Log in**.
2. Enter the **e-mail address of the first administrator** that you gave in the installation, and press **Send login
   link**.
3. Kasmin sends a mail *Your login link for …* with a link and a code of six characters, e.g. `K7M-2QX`. Open the link
   and press **Continue**, or type the code on the page *Enter code*. Both are valid for 30 minutes and once.
4. You are in the administration. Your first login also confirms your address.

Administrators always log in with a fresh link (they are never remembered on a device), and every login of an
administrative role is reported to all administrators by mail. The details: [Login](../admin/login.md).

**No mail?** Look into the spam folder. If nothing arrives within a few minutes, the mail server is wrong: on web hosting
[this way out](../operations/installation.md#a-mail-server-stored-without-the-test-is-wrong) helps, in Docker the `KASMIN_MAIL_`
variables and `docker logs kasmin`. The login page says the same for every address on purpose, so it cannot tell you
what went wrong.

## 2. Find your way in the administration

The bar at the top has the areas **People**, **Events**, **Communication**, **Accounting** and **Administration**; the
navigation on the left shows the pages of the area that is open. Every page has a link **Help for this page** below its
title that opens the matching page of this documentation; the pages of the area **Accounting** have a button **Guide** at the
top right instead. The area **Accounting** has a menu of its own with ten entries – pages that belong together are tabs – and the
booking period you work in at its top ([The menu of the accounting](../admin/accounting.md#menu)).

## 3. Check that mails arrive

Logins, confirmations, invoices and reminders all go by mail. Enter the mail account once in the administration:

1. *Administration → E-mail sending*.
2. **Sender**: *From name* (e.g. the name of your organisation), *From address*, optionally a *Reply-to* address.
3. **Mail account**: *Delivery* *Via SMTP server*; under *SMTP* the server, port (465 with SSL, 587 with STARTTLS),
   encryption, user name and password of the mailbox. In Docker these are filled in from the variables already.
4. Save, then press **Test mail** at the top and send it to your own address.

The mail account in the administration counts from now on (on web hosting it replaces the `MAIL_` lines of `.env`). All
other mails go through a queue that the **cron job** works off every 5 minutes – so a confirmation can take up to five
minutes. More: [Mail](../admin/mail.md).

## 4. Look at the system status

*Administration → System → System status* (administrators only) checks the installation. Go through the **Checks** at
the top; red and yellow lines say what to do. Most important after an installation:

| Check | Fine when | If not |
|---|---|---|
| Cron job | it ran within the last 15 minutes | set it up: [Hosting → The cron job](../admin/hosting.md#the-cron-job-required) (not needed in Docker) |
| Files outside public/ | the web server does not deliver `.env` | point the domain to `public/`: [Hosting](../admin/hosting.md#the-folder-of-the-domain-public) |
| Memory, PHP version, database | green | ask your hoster; [what the server must offer](../admin/hosting.md#what-the-server-must-offer) |
| Key of the installation | saved | see the next step |
| Mail: DNS records | SPF, DKIM and DMARC found | publish the records shown, so your mails do not end in spam |

All checks and what they mean: [System status](../admin/system.md#system-status).

## 5. Save the key of the installation

Safety sheets and IBANs are stored encrypted with the **key of the installation**. The key is not part of any backup:
without it, these data cannot be read after a loss of the server. On the system page, section **Save the key**, choose
**Download as a file, encrypted with a password of your choice** (recommended), confirm with the code Kasmin sends you
by mail (*Send the code by mail*), and keep the file **apart from the backups**, e.g. in your password safe. Kasmin reminds all administrators until it is done. Details:
[System → Saving the key](../admin/system.md#saving-the-key).

## 6. The portal

Open `https://camp.example.org/portal`. As the first administrator you have no children, so the portal says that your
account is for the administration and offers **To the admin interface**. To see the portal as a family sees it, open a
person in the administration (*People → People*) and press **View the portal of this person**: the portal opens read-only,
exactly as this person sees it, and the preview is recorded in the audit log.

## Next step

[First setup](first-setup.md): the first membership type and group, a member, an event and a registration form.

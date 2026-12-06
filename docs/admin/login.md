# Login

Kasmin has **no passwords**. Everybody logs in with an e-mail address and a link or a code that Kasmin sends to it. Since
version 0.34 there are no separate accounts either: **the person is the login**. Whether somebody may log in follows from the
data of the person – its e-mail addresses, its age, a lock – and from nothing else.

## How a login works

- Everyone logs in with their e-mail address: Kasmin sends a **one-time login link** and a **code of six characters**
  such as `K7M-2QX` (valid for 30 minutes). The link opens a confirmation page; the login happens only after pressing *Continue*,
  so automatic link scanners of mail providers cannot log anybody in. The code is for the case that the link
  opens in another browser. Since 02b the code stands in the **subject** of the mail and works **only in the browser that asked
  for the mail**; the link works in every browser ([Login mail and code](#login-mail-and-code)).
- The code uses [Base32H](https://base32h.github.io): digits and letters without I, O, S and U, so it can be read aloud
  without mix-ups. Typing is forgiving: lower case, with or without the hyphen, and O for 0, I for 1, S for 5 and U
  for V all work. Six characters give about a billion possibilities.
- The answer is the same whether or not an address is known and whether or not the person may log in: nobody can find out
  this way who is in Kasmin.
- The login mail goes **only to the address that was typed** on the login page, even if the person has several login addresses.
- **Protection against guessing:** wrong codes are counted per person, over all codes that person has open. After
  five wrong codes within 30 minutes, entering a code is blocked for that person for 30 minutes – the link in the
  mail still works. Only the code of the newest login mail is valid (links of older mails keep working until they
  expire), and an address gets at most three login or sign-up mails within 15 minutes, from wherever the requests
  come.
- Every login starts a **new session** (the session id is renewed), so a session id somebody knew before the login is worthless.
- **Every login of a person with an administrative role is reported to all administrators by e-mail** (person, time, kind
  of login, IP address, browser). This cannot be switched off. Administrative roles are not remembered on a device, so
  they log in with a fresh link every time – also somebody who got such a role (e.g. through a group) after a device was remembered.
- **Links in other mails** (invoice, reminder, offer, newsletter) are valid for 30 days – in a mail **about an event**
  until the event has ended, if the person or one of their children is registered, on the waitlist or has an open
  offer for it; never shorter than 30 days and never longer than a year. A cancellation, a cancelled event or the end
  of the guardianship shortens such a link to the usual 30 days at once. The mail says until when its link is valid.
  *Make all links in older e-mails invalid* (portal, *My data*) and *Make links in mails invalid* (person page) end
  them all, e.g. after a mail was forwarded. These links only give a **limited session**:
  start page of the portal, invoices and offered places. The admin interface, safety sheets, emergency contacts and
  registrations need a fresh link or code ("confirm your login").
- The mailbox is the key: whoever can read an administrator's e-mails can log in as this person. Protect these mailboxes
  well (strong password, second factor at the mail provider).
- There is **no second factor** in Kasmin by default. `KASMIN_SECOND_FACTOR=true` switches on an authenticator app for
  administrative roles. Its secret is stored encrypted with the person.
- Every login, failed login, logout and confirmation is written to the **audit log**, including the login
  method and the ID of the token used (never the token itself).

**Devices.** *My data* in the portal lists where the person is logged in (kind of browser, IP address, last use) and **until when**
each device stays logged in. *Log out everywhere else* ends all other logins, also remembered ones. How long a login lasts:
[How long a login lasts](#how-long-a-login-lasts).

## How long a login lasts

Since 02b a full login in the portal (with a login link or a code) is remembered on the device for **30 days from its last use**
(BREAKING: before, Laravel's 400 days from the login). There is no checkbox "stay logged in": every full portal login is
remembered, as before.

- **Every use starts the 30 days again** (sliding). A device used every two weeks stays logged in for good; a device nobody uses for
  30 days is logged out and needs a new link or code.
- **Renewed at most once a day.** The first request at least 24 hours after the last renewal renews the device: its secret in the
  cookie is replaced (rotation) and the 30 days start again. All other requests write nothing. Because of this daily step a device
  stays logged in **between 29 and 30 days** after its last use.
- **Every device on its own.** Each remembered device has its own secret (only its SHA-256 hash is stored). *Log out* ends the
  device you are on – the other devices stay logged in (before 02b it ended all remembered devices). *Log out everywhere else*, the
  emergency lock, anonymising and merging duplicates end all of them.
- **Never remembered, as before:** people with an administrative role (every login of theirs is reported) and limited logins with a
  link from another mail (invoice, newsletter). Their session ends after **120 minutes without a request** (`SESSION_LIFETIME`).
- **Right after the update** a device remembered by an older version is taken over at its next use, with 30 days from then on.

```text
 day 0    login with a link            → remembered until day 30
 day 12   portal opened (first today)  → renewed, new secret: until day 42
 day 12   opened again                 → nothing written (renewed today already)
 day 40   portal opened                → renewed: until day 70
 day 70   not used since day 40        → logged out; log in again with a link or code
```

**Example** of *Where you are logged in* on 10 March 2027, 9:00:

| Device | Last use | Logged in until |
|---|---|---|
| Firefox, Linux (this device) | 10 March 2027, 9:00 | 9 April 2027, 9:00 (remembered) |
| Safari, iOS | 1 March 2027, 10:00 | 31 March 2027, 10:00 (remembered, browser closed since) |
| Chrome, Android | 10 March 2027, 8:00 | 10 March 2027, 10:00 (link from an invoice mail: 120 minutes without use) |

*Log out everywhere else* here reports "2 other devices were logged out."

**Why 30 days.** A lost or shared device should not stay a key to the data of the children for more than a year. People who use the
portal regularly do not notice anything; somebody who comes back after a summer break logs in once with a link or code.

## Login mail and code

The login mail carries a link and a code:

```text
 Subject: Login code RZN-FR6 and login link for demo.example.org

 Hello Robin,
 use this link to log in:
 [ Log in now ]

 ┌──────────────────────────────┐
 │       Your login code        │
 │          R Z N - F R 6       │   large, monospace, easy to copy
 └──────────────────────────────┘
 Enter the code on the page "Enter code" in the same browser in which you requested the login. It does not work in another
 browser – the link above works in every browser.
```

- The **code is in the subject**, so it shows in the notification of a phone – often without opening the mail. The host is the one
  of the link, i.e. the public address of the installation (`public_url` or `APP_URL`) – never the host name the request for
  the mail named (`Host` header): whoever asks for a mail chooses it, and the link with the token must not lead to their server.
  The same holds for the links in the mails confirming a sign-up, a form or a new address, for guest invitations, for the
  notifications of the administrators (e.g. *new sign-up*, written in the request of whoever confirmed it) and for the personal
  links in queued mails – also when the web cron (`/system/cron`) sends them: there the address and its scheme are those of the
  installation, not the host or `http://` the cron service called.
- Because a code on a locked phone can be read by others, it **only works in the browser that asked for the mail**: that browser
  keeps a random secret in its session, and the login token keeps its SHA-256 hash. The right code typed into another browser is
  refused with *This code belongs to a login that was requested in another browser* (audit `login.failed`, reason
  `other_browser`; it does not count as a wrong guess). The **link** works in every browser.
- **Mails nobody asked for in a browser carry only the link**, no code: a login link sent by the administration (*Send login link*),
  the first login of a child set up by a legal guardian, a sign-up through the API, links created on the server. Their subject is
  *Login link for demo.example.org*.
- **The confirmation mail of a sign-up** works the same way (code in the subject, only in the browser that signed up; the link
  anywhere), and confirming logs the person in ([Registration](registration.md#confirming-a-sign-up-legal-guardians)).
- **REST API and MCP** log in with API tokens, never with codes: nothing changes for them. A public sign-up through the API for an
  address that already logs in sends the login mail with the link only.
- **During the update** to 02b: codes of mails sent before it work for their last minutes as before (they have no binding).
- The texts of the login mail come from the language files (`auth_link.mail_*`), not from a mail template of the organisation:
  there is nothing to adopt under *Mail templates*.

```text
 Phone: notification "Login code RZN-FR6 and login link for demo.example.org"
          │
          ├── code typed into the laptop that asked for it ─────────────► logged in
          ├── code typed into another browser ────────────────────────► refused ("requested in another browser")
          └── link opened anywhere ──► page "Confirm login" → Continue ──► logged in
```

## A link in a browser where somebody else is logged in

Up to 02b a login link opened in a browser where another person was logged in was silently ignored. Since 02b the page says so:

> This login link belongs to Robin Example; Kim Example is logged in in this browser.

It offers these ways:

1. **Enter the code in the other browser** – the code of this very login mail, large, to type into the browser that asked for it
   (the code only works there anyway). Links in other mails (invoice, newsletter) have no code; the page suggests opening the link
   in another browser instead (e.g. a private window).
2. **Log in here in this browser instead** (button, POST with the form token) – **only when the login was requested in this very
   browser** (decision 19B): e.g. Robin signed up with a sign-up form on the shared computer where Kim is still logged in, or
   asked for the login mail there before Kim logged in (the login page itself only opens when nobody is logged in). Kim is logged out in this browser – the session and its remembered device end, the cookie is replaced – and Robin is
   logged in with the link. The status line says *Kim Example was logged out; Robin Example is now logged in.*
3. Otherwise **Log out first**: a link opened in another browser than the one that asked for it, a link nobody asked for in a
   browser (made by the administration) and the long links of other mails (invoice, newsletter, reminders – limited logins) never
   log out the person of this browser. The page says *To log in here as Robin Example, first log Kim Example out (menu → Log out),
   then open the link again* (for links of mails: *A link in a notification never logs in somebody else here …*). A POST of the
   button is refused as well (audit `login.switch_refused`) and leads back to the page.

Why: a link forwarded by mistake, or opened on a computer that somebody else uses, must not log that person out and somebody else
in with one click – only who asked for the login on this computer may switch here.

Showing the page **uses nothing**: the link stays valid until the button is pressed (a GET never changes anything). A link whose
person is already logged in in this browser simply goes on to the portal; a login link opened in a limited session of the same person
asks for *Continue* and gives the full login. The audit log notes `login.link_other_person_shown` (the link, who is logged in),
`login.switched` and `logout` (reason `switched`).

```text
 link opened
    │
    ├── nobody logged in ─────────────────► "Confirm login" → Continue → logged in
    ├── the same person logged in ────────► portal (nothing used)
    │       └── limited, link is a login link ──► "Confirm login" → full login
    └── another person logged in ─────────► page "Somebody else is logged in in this browser"
            ├── code shown → typed into the browser that asked for it → logged in there
            ├── asked for in this browser: "Log in here in this browser instead" (POST) → other person logged out → logged in
            └── asked for elsewhere, or a link of a mail: "Log out first" (no button)
```


## The person is the login

Up to version 0.33 Kasmin kept a table of accounts next to the people: an account had an e-mail address, belonged to a person,
and every login went through it. Since 0.34 this table is gone (BREAKING). Every person in Kasmin can be the login, and what the
account held is a field of the person:

| Field of the person | What it holds |
|---|---|
| Remembered device | the token of cookies of versions before 02b (renewed by a lock); since 02b every remembered device has a row of its own ([How long a login lasts](#how-long-a-login-lasts)) |
| Second factor | the secret of the authenticator app (encrypted) and when it was confirmed |
| Last login | when the person last logged in |
| Emergency lock | since when, the reason, and who locked the login |
| Early login of a child | since when and by whom a child may log in before the minimum age |

Everything that pointed to an account points to the person now: sessions, login links and codes, API tokens, approval links of
automations, the columns *created by*, *changed by* and *decided by* (invoices, bookings, expense claims, mailings, public
submissions …), notifications and their subscriptions, saved views of lists, and the audit log, whose actor type is `person`
(up to 0.33 `user`).

**Why.** Two records for one human had to be kept in step, and they drifted apart: a person could have a role but no account, an
account could point to nobody, merging duplicates and anonymising had to handle both, and every check of rights went from the
account to the person and back. Now there is one rule ([Who may log in](#who-may-log-in)), in one place, and it is checked on
every request.

There is still **no password**, also no hidden one: the old accounts had a random password nobody knew, and it is gone with them.

REST: `GET /api/v1/me` answers `person` (`id` and `name`) instead of `user` (BREAKING). In the audit log, filter the actor
`person` (up to 0.33 `user`).

## Who may log in

There is no switch "can log in". A person may log in when all of this holds:

1. it has a **login address**: an e-mail address with *Used for → Login* (person form, section of the contact data). A person can
   have several; each of them works;
2. it is **not anonymised**;
3. its login is **not locked** ([Emergency lock](#emergency-lock));
4. while *Use children and legal guardians* is on: it has reached the **minimum age** (*Administration → Organisation → Children
   and legal guardians → Own login from age*, default **14**), or the administration has allowed its login before that age
   ([Children and the minimum age](#children-and-the-minimum-age)). A person without a date of birth counts as old enough. While
   the switch is off, there is no minimum age.

Kasmin checks these in this order and names the first that fails: `anonymised`, `locked`, `no_address`, `too_young`. The same
rule counts everywhere: on the login page, for every request of an open session and of a remembered device, for API tokens (they
need an administrator who may log in), for the approvers of automations and expense claims, and for system notifications.

What a login gives is **the own data** in the portal. Everything else comes from links and roles: the children of a legal
guardian, the invoices of a member, the admin interface of a role (see [The portal](#the-portal-for-everybody-who-may-log-in)).

**Where login addresses come from:**

- A new e-mail address in the person form is used for *Login*, *Information* and *Invoices* by default. Remove *Login* if the
  person should not log in with it.
- Sign-up, public forms and the import give the address *Login* – unless another person
  already logs in with it ([One person per address](#one-person-per-address)).
- REST and MCP: only when `purposes` contains `login` (`POST /people/{id}/contact-points`).
- A person who gets a role for the admin interface – directly or through a group – and has no login address gets its primary
  e-mail address as login address, unless another person logs in with it.
- Legal guardians give their child an own login address in the portal from the minimum age.

**What happens on the login page:**

```text
 e-mail address typed on the login page
          │
          ▼
 a person (not anonymised) logs in with this address? ── no ────────────────┐
          │ yes                                                              │
          ▼                                                                  │
 not locked, old enough (or allowed earlier)? ─────────── no ───────────────┤
          │ yes                                                              │
          ▼                                                                  │
 fewer than 3 login mails to this address in 15 minutes? ── no ─────────────┤
          │ yes                                                              │
          ▼                                                                  ▼
 login mail with link and code, only to this address          the same answer for everybody:
          │                                                   "If we know this address, we have sent you
          ▼                                                    a login link and a code." (no login mail; *)
 link + Continue, or the code (5 wrong codes in 30 minutes block the code)
          │
          ▼
 checked again: may the person log in now? ── no ──► "This login link has expired or was already used." (login.failed)
          │ yes
          ▼
 logged in with a new session; the address counts as confirmed from now on
          │
          ▼
 administrative role? ── yes ──► second factor (where switched on), mail to all administrators, never remembered
          │ no
          ▼
 portal (remembered on the device for 30 days from the last use)
```

**Examples** (minimum age 14, *Use children and legal guardians* on):

| Person | E-mail addresses | Age | Person page shows |
|---|---|---|---|
| Ada | `ada@example.org` (*Login*, *Invoices*) | 41 | May log in |
| Ben | `ben@example.org` (*Information* only) | 38 | No login: no e-mail address with the purpose "Login" |
| Cleo | `cleo@example.org` (*Login*) | 16 | May log in |
| Kim | `kim@example.org` (*Login*) | 12 | No login yet: younger than the minimum age for an own login |
| Kim, after *Allow the login before the minimum age* | the same | 12 | May log in |
| Lou | `lou@example.org` (*Login*) | no date of birth | May log in (counts as old enough) |
| Max | `max@example.org` (*Login*), login locked | 35 | No login: locked by an administrator |
| Noa | none (anonymised) | – | No login: the person is anonymised |

With *Use children and legal guardians* off, Kim (12) may log in as well: there is no minimum age then.

## Confirmed addresses

An address is **confirmed** when Kasmin knows that the person reads the mails of this address. This happens in one of two ways:

- **Addresses from outside** are confirmed by a link *before* Kasmin stores them, and are stored as confirmed.
- **Addresses the administration enters** (or a legal guardian for a child) are confirmed by the **first successful login with a
  code or with the link of a login mail**.

| Where the address comes from | Confirmed |
|---|---|
| Sign-up form (*Sign-up (legal guardians)*) | by the link in the confirmation mail, before the person is created |
| Public forms (register for an event, also as a guest; application; newsletter) | by the link in the confirmation mail, before anything is stored |
| Change of the own address in the portal | by the link to the new address (valid 24 hours) |
| Person form of the admin interface | with the first login with a code or the link of a login mail |
| REST and MCP (`POST /people`, `POST /people/{id}/contact-points`) | with the first login, as above |
| Import (file, Webling, REST, MCP) | with the first login, as above |
| Installer (the first administrator) | with the first login, as above |
| A legal guardian gives its child an own login address in the portal | with the first login of the child, as above |
| Update from 0.33 | at once if the old login had been used, otherwise with the first login |

**Why the first login is enough.** A login mail goes only to the address that was typed on the login page. Whoever enters its code
or opens its link has read this mailbox – exactly what a confirmation link proves. A separate confirmation mail before the first
login would give every imported member one more mail and one more step, and the security would be the same.

**What does not confirm:** links in other mails (invoice, reminder, offer, newsletter), because such mails are forwarded – to a
partner, to a shared mailbox – and the link printed by `kasmin:login-link` on the command line. A confirmation by login is in the
audit log (`address.confirmed_by_login`, with the login method).

The person page shows every login address with *confirmed* or *not confirmed yet (with the first login)*. A confirmed address is
protected ([Protected login addresses](#protected-login-addresses)). Mails about the login itself – e.g. the code to save the key
of the installation – go to the first login address: a confirmed one before one that is not confirmed yet, then the main contact.

**Example.** The import brings in 250 members with their e-mail addresses. Nobody gets a mail. All 250 may log in the next day;
the person page says *not confirmed yet (with the first login)*. When Toni types `toni@example.org` on the login page and enters
the code from the mail, the address is confirmed. The 249 others stay unconfirmed until they log in for the first time – and the
administration can still correct a typo in their address.

**Only the first address counts by the first login.** Once a person has a confirmed login address, a further login address that
somebody else enters (person form, REST/MCP, import) does **not** open the login until the person has confirmed it – by changing
the address in the portal (link to the new address). Otherwise whoever may edit people could give a legal guardian a second address
of their own, log in as that person and read the safety sheets of its children. The person page shows such an address as *not
confirmed yet*; the login page answers it as an unknown address (no mail).

```
Robin: robin@example.org (confirmed)      + robin.new@example.org entered by the office (not confirmed)
  login with robin@example.org            → code mail, login
  login with robin.new@example.org        → no login mail (same answer as for an unknown address; *)
  Robin changes the address in the portal → link to robin.new@example.org → confirmed → login with it
Kim:   kim@example.org (not confirmed, imported, Kim never logged in)
  login with kim@example.org              → code mail; the first login confirms it
```

\* **A known address without login gets a notice (P27).** Is the address known to Kasmin (at a person who is not anonymised)
but does not open a login – it lacks the purpose *Login*, e.g. after merging duplicates, or it is a further login address not
confirmed yet –, a short mail goes to **this address**: *"Logging in is not possible with this address. Please use the address
you have logged in with so far, or contact (name of the organisation)."* It names neither the right address nor the person, goes out at most
**once a day** per address (audit log *login.no_login_address*) and never while an upgrade of the database is pending. Unknown
addresses get nothing, and the page answers the same in every case – nobody learns from it whether an address is known.

**The notice comes through the mail queue (79B, since 0.65).** Kasmin does not send this notice while the login page answers,
but puts it into the queue of outgoing mails (*Communication → Mail log*, kind *Single mail*); the **cron job** sends it with
its next run – usually within **1 to 5 minutes**, depending on how often the cron job runs. Why: sending a mail through the
mail server takes some hundred milliseconds (and ends with an error when the server cannot be reached). Before 0.65 the page
therefore answered measurably more slowly for a known address than for an unknown one – whoever measured the time could find
out which addresses Kasmin knows. Now the difference is one row in the queue and one in the audit log – a few milliseconds
instead of hundreds, within the usual scatter of the answer times on the internet.

```text
login page, address entered
   │
   ├── unknown address ──────────────────────────► "If we know this address, we have sent …"
   │
   └── known, but no login ──► queue (1 row) ────► "If we know this address, we have sent …"   (same text, about the same time)
                                  │
                                  ▼  next run of the cron job (e.g. every 5 minutes)
                               mail "Login not possible with this address"
```

Limits: the notice needs a working cron job (like reminders and newsletters); if the cron job does not run, the notice waits
in the queue. The mail with the login link itself (a real login address) is still sent at once – the person waits for the
code. Its text does not tell a login address from an unknown one, but the **time** of the answer does: sending through the mail
server takes some hundred milliseconds, so whoever measures can still find out which addresses log in (and an unreachable mail
server shows an error page only for them). The limit of the login page (5 requests a minute per visitor address) slows such a
search down; it does not prevent it.

```
login with old@example.org (only "Information", e.g. taken over from a duplicate)
  10:00  → notice to old@example.org, page: "If we know this address, …"
  10:05  → no further mail, same page
  next day → notice again
login with nobody@example.org (unknown) → no mail, same page
```

When the old mailbox is lost (or taken over), an administrator locks the login, replaces the confirmed address in the person form
and lifts the lock: the person then has no confirmed address, and the first login with the new one confirms it. A changed address
is never confirmed because the old one was.

## One person per address

An address can be the login of **one** person only (anonymised people do not count). Who logs in with an address is never a
matter of chance.

- Saving the address with *Login* at a second person is refused: "Another person already logs in with toni@example.org. An address
  can be the login of one person only: remove the purpose "Login" here or at the other person." – in the person form, and with
  `422` and the same message via REST and MCP.
- **Families can still share an address**: two legal guardians with the mailbox `home@example.org` keep it at both, but only one
  uses it for *Login*; at the other it is used for *Information* and *Invoices*. Who also wants to log in needs an own address.
- **Public forms and the import do not refuse.** If another person already logs in with the address, the new person gets it
  without *Login* – as before 0.34, when the second person got no login. A **sign-up** with an address somebody already logs
  in with creates nobody new: the link in the confirmation mail logs in the person who logs in with it.
- **Old data:** if the address of an earlier version is at several people with *Login*, the person who confirmed it logs in
  with it, otherwise the oldest entry. Remove *Login* at the others.

```text
 home@example.org
   Sam   (Login, Information, Invoices)   ◄── logs in with it
   Toni  (Information, Invoices)          ◄── gets the mails, logs in with toni@example.org
```

## Protected login addresses

- A **confirmed** login address cannot be removed and cannot lose *Login* in the person form ("The address … is needed for the
  login of this person and cannot be removed here.") nor via REST and MCP (`DELETE /people/{id}/contact-points/{number}` answers
  `422`). The person changes it itself in the portal (*My data*), with a confirmation link to the new address; links sent to the
  old address end, and all other addresses of the person are told.
- **Exception: while the login is locked**, administrators may remove or replace a confirmed login address in the person form –
  for the case that somebody else took over the mailbox. Via REST it stays `422`.
- An address that is **not confirmed yet** can still be corrected or removed by the administration (e.g. a typo of an import):
  nobody has logged in with it.
- In the portal a person cannot remove its **last** login address.
- As before, the e-mail addresses of a person with an administrative role are changed only by administrators and by the person
  itself ([Roles](roles.md#protected-login-addresses)). **A token** (REST, MCP, an import through the API) never gives such a person
  a new login address (`403`; the import adds the address without *Login*): whoever reads that mailbox would get into the admin
  interface. Only an administrator in the admin interface can.
- **Links end with their address.** When a login address is removed or changed, the links and codes sent to it stop working.
- The address that was **confirmed first** is the one for mails about the login (codes, notices of an administrator login): an
  address added later never takes them over.

## Children and the minimum age

While *Use children and legal guardians* is on, a child logs in only from the **minimum age** (*Administration → Organisation →
Children and legal guardians → Own login from age*, 6 to 18, default **14**). The minimum age is reached on the birthday.

- **From the minimum age** the legal guardian can give its child an own login address in the portal, on the page of the
  child, if it has none yet. The child gets a login mail at once; its first login confirms the address. A child with an own
  login reads its forms (also the safety sheet) but does not change them, and it does not cancel or change registrations its legal
  guardian made, nor answer a place offered for them; the legal guardian keeps seeing everything.
- **Before the minimum age** the child cannot log in, even with a login address: the person page says *No login yet: younger than
  the minimum age for an own login*.
- **An exception for one child:** people with *People – Edit* can press *Allow the login before the minimum age* on the person
  page. The confirmation warns: "The person is 12; the settings allow an own login only from 14. This differs from the global
  setting – allow it only on purpose." The child needs a login address, which the administration enters in the person form (the
  portal offers it to the legal guardian only from the minimum age). In the audit log as `login.early_allowed` with age and minimum
  age; the person page shows *May log in before the minimum age (since …)*.
- ***Withdraw the early login*** ends the exception: until the minimum age the child cannot log in and is logged out everywhere
  (sessions, links, tokens), `login.early_withdrawn`.
- From the minimum age the exception no longer matters: the child may log in anyway.
- REST `POST /people/{id}/login/early` with `{"allowed": true}` or `false` (scope `people:write`; `422` if the person has reached
  the minimum age or there is none), MCP `set_early_login`.

**Example.** Minimum age 14. Kim was born on 2015-03-10 and is 12 on 2027-06-01. The administration decides that Kim may log in
already, e.g. for a junior team. It enters `kim@example.org` with *Login* – the person page says *No login yet*. After
*Allow the login before the minimum age* Kim logs in. On 2029-03-10 Kim turns 14; from then on the exception does not count any
more, and withdrawing it would change nothing.

```text
 age:        10      11      12      13    │ 14      15
 ──────────────────────────────────────────┼──────────────────►
 login:      no (too_young)                │ yes (minimum age reached)
 with the exception: ──── yes from the day it was allowed ────── yes
```

Without children and legal guardians there is no minimum age; the setting is hidden and its value kept.

## Emergency lock

***Lock the login for now*** is an emergency action for administrators – for example when:

- somebody else got into the mailbox of the person (the mailbox is the key);
- a login is misused, e.g. on a shared computer or by somebody who left the team;
- an administrator fell for a phishing mail.

**Who.** Only administrators see and use it: person page → action *Lock the login for now*, with a **reason** (required, at most
500 characters). REST `POST /people/{id}/login/lock` with `{"reason": "…"}` needs the scope `logins:write` – tokens belong to
administrators anyway. A token for AI assistants (REST and MCP alike, since 0.40) needs `logins:write` **and** `approvals:decide`:
an AI assistant does not lock anybody out on its own. Such a token does not see the reason of a lock either.

**What it ends at once:**

- every session of the person stored in the database;
- remembered devices: they are deleted (and the token of older cookies renewed), so the cookie stops working;
- all login links and codes, and the links in mails (invoices, reminders, newsletter);
- open approval links of automations;
- a pending change of the address in the portal;
- the personal calendar feed;
- all API tokens of the person (they are revoked).

Whatever stores the sessions (database, file, Redis …), the login only finds people who may log in – so also a session outside the
database ends with the next request. A session also notes when its login began: every session from before the lock **stays ended
after the lock is lifted**; the person logs in again with a new link or code. The reason and the numbers of what ended are in the audit log (`login.locked`).

**What the person notices.** It is logged out at the next click. The login page gives the same answer as for everybody else and
sends no mail, so nobody learns from it that a login is locked. Mails to the person still go out, but carry a link to the plain
login page instead of a personal login link. If the mailbox was taken over, replace the address in the person form – administrators
may do that while the lock lasts. Also look at the children of a locked legal guardian: a login address given to a child stays the
child's.

**Limits.** Administrators cannot lock their own login. The last administrator who can log in cannot be locked (a locked
administrator does not count): with two administrators, one can lock the other, but not the last one left. A locked login cannot
be locked a second time (`422`).

**Who sees what.** The person page shows the lock to everybody who may see the person: *No login: locked by an administrator* and
*Locked since …*. The reason and who locked are shown only to administrators (also in `GET /people/{id}/login`; a token always
acts for an administrator).

**Rights under the GDPR stay.** A locked person can still ask for a copy of its data or for the deletion, by mail or by letter.
Administrators create the copy on the person page (*Download data*) and handle the deletion under *Administration → Deletion and
retention* ([Data protection](privacy.md)).

**Lifting the lock.** *Lift the lock* (administrators; REST `POST /people/{id}/login/unlock` with an optional `note`, MCP
`unlock_login`, same scopes as locking), with an optional note, in the audit log as `login.unlocked` with the lock before. Links and
tokens that ended with the lock stay invalid: the person logs in again with a new link or code, and API tokens are created anew.

```text
 Administrator: person page → "Lock the login for now" → reason
          │
          ▼
 the own login? ───────────────────────────── yes ──► refused: "You cannot lock your own login."
          │ no
          ▼
 the last administrator who can log in? ───── yes ──► refused
          │ no
          ▼
 locked (time, reason, by whom) ──┬──► sessions in the database deleted
                                  ├──► remembered devices ended
                                  ├──► login links, codes and links in mails deleted
                                  ├──► open approval links deleted
                                  ├──► pending change of the address deleted
                                  ├──► API tokens revoked
                                  └──► audit log: login.locked (reason, counts)
          │
          ▼
 next request of the person, from any device: nobody is found → logged out
          │
          ▼
 later: "Lift the lock" (note optional) → login.unlocked → log in again only with a new link or code
```

## Login status

The **overview** of the person page has a line *Login*:

- *May log in*, or why not: *No login: the person is anonymised*, *No login: locked by an administrator*, *No login: no e-mail
  address with the purpose "Login"*, *No login yet: younger than the minimum age for an own login*;
- every login address with *confirmed* or *not confirmed yet (with the first login)*;
- a lock: *Locked since …*, for administrators with who locked and the reason;
- an early login of a child: *May log in before the minimum age (since …)*;
- the last login (or *never*) and whether the person uses a second factor.

The actions of the person page: *Send login link* (*People – Edit*, only while the person may log in; the link goes to its login
address), *Make links in mails invalid*, *Allow the login before the minimum age* and *Withdraw the early login* (*People –
Edit*), *Lock the login for now* and *Lift the lock* (administrators).

REST `GET /people/{id}/login` (scope `people:read`), MCP `get_login`:

```json
{"data": {"may_log_in": false, "refusal": "too_young",
  "addresses": [{"address": "kim@example.org", "confirmed": false}],
  "last_login_at": null, "second_factor": false, "locked": null,
  "early_login_allowed_at": null, "minimum_age": 14}}
```

`refusal` is `null` or one of `anonymised`, `locked`, `no_address`, `too_young`; `locked` is `null` or has `at`, `reason` and `by`.
The copy of the data of a person has a section `login` with the same facts (addresses with the time of the confirmation, last
login, second factor, lock with its reason, early login).

## The portal for everybody who may log in

> How the portal looks for the people who use it, page by page: the [portal handbook](../portal/overview.md) (login: [Logging in](../portal/login.md)).

Whoever may log in sees in the portal:

- the **own data** (*My data*): name, address, e-mail addresses and phone numbers, devices;
- the **copy of the data** (*Copy of my data → Download data*);
- ***Delete my data***: the person asks for the deletion in the portal, with the checkbox "Yes, I ask for the deletion of my data.".
  The request becomes a task for the administrators, as with the link in every mail; afterwards the portal says "You asked for
  the deletion of your data on …". It needs a full login, not the link of a mail;
- the **newsletter** switch, while the newsletter is on – while it is off only to people who are still subscribed, to unsubscribe ([Newsletter](newsletter.md)).

More comes from links, not from the login: **members** see their memberships (type, since, until – on the start page) and their
invoices; **legal guardians** their children; members of a **group** get the offers of a registration round meant for that group
([Event planning](event-planning.md#registration-rounds)). The admin interface opens **only through roles** ([Roles](roles.md)).

## Anonymising and merging duplicates

- **Anonymising** empties every field of the login (remembered devices, second factor, last login, lock, early login) and ends all
  sessions, links and tokens; the e-mail addresses are deleted anyway ([Data protection](privacy.md)).
- **Merging duplicates**: the duplicate is logged out everywhere, its links and tokens end. The kept person keeps its second factor
  or takes over the one of the duplicate; a lock of either of the two stays; the later last login counts. The e-mail addresses of the
  duplicate move to the kept person **without the purpose *Login*** (and as not confirmed): a record somebody else made – e.g. a
  sign-up with the name of the person – must never become a way into the kept person. Where the person logs in with such an address,
  give *Login* again in the person form; until then a login with it gets only the notice above. A merge still never gives more rights ([Registration](registration.md#duplicates)).

## Advantages

- **One record per human.** No account to create, connect, keep in step or forget. Merging and anonymising take the login along.
- **People look after themselves.** Members, team members and newsletter readers change their address, get the copy of their
  data or ask for the deletion without writing to the administration.
- **No extra mail before the first login.** Imported members log in the next day; the first login confirms their address.
- **One rule, checked on every request.** A lock, a removed login address or the end of an early login counts at the next click,
  whatever stores the sessions.
- **One step in an emergency.** The lock ends sessions, devices, links, codes and tokens together, instead of hunting them one by one.
- **Rights stay with roles.** The login gives only the own data; nothing opens the admin interface but a role.

## Limits

- **The mailbox is the key.** Whoever reads the mails of a person can log in as this person. A second factor exists only for
  administrative roles and only with `KASMIN_SECOND_FACTOR=true`.
- **One address, one person.** In a family with one shared mailbox only one person logs in with it.
- **A wrong address reaches somebody else.** Mails with personal links give the reader a limited session. If a person says it gets
  no mails, check its address – *not confirmed yet* is a hint that nobody has logged in with it.
- **The minimum age follows the date of birth.** A missing date of birth counts as old enough; a wrong one gives a wrong age.
- **Legal guardians cannot allow an early login**; only the administration can, for one child at a time.
- **The lock stops the login, not the mails.** Mails still go to the addresses of the person; replace a taken-over address.
- **A locked person has no portal.** Copy and deletion go by mail or letter, as long as the lock lasts.

## Upgrade from 0.33 (BREAKING)

The update brings the migration `2027_05_10_100000_merge_logins_into_people`. It runs as usual with **Upgrade now** in the browser
([Upgrading](upgrading.md)); no command line is needed.

1. While the upgrade is pending, the login page shows its notice and **only administrators log in** – still with the old tables.
   They **stay logged in** after the upgrade.
2. The fields of every old login move to its person: second factor and last login. Every reference moves to the person of its old
   login: sessions, login links, API tokens, approval links, *created/changed/decided by*, notifications, saved views and system
   notifications. A login without a person had no rights and nothing of its own: its references become empty, its tokens and
   settings go.
3. The address of every old login stays a **login address of its person** – the purpose *Login* is added, or the address is added.
   It counts as confirmed if the old login had been used (the time of the last login), otherwise it is confirmed with the first
   login.
4. Audit entries with the actor `user` become `person`.
5. **All other sessions and remembered devices of the versions before end.** Everybody else logs in again with a new link or code.

**Check afterwards:**

- People who had an e-mail address with *Login* but no own login before (e.g. entered by hand) **may log in now**, if they are
  old enough. Remove *Login* where this is not wanted.
- An address that was at several people with *Login*: the update leaves *Login* at the person of the old login with this address,
  otherwise at the one who confirmed it, otherwise at the oldest entry; the others keep the address without *Login*. While the
  upgrade is pending, the old login decides who logs in with it, as before.
- The update records its progress: if it is cut off (e.g. a time limit of the web host), **Upgrade now** continues where it stopped.
- Integrations: `GET /me` answers `person` instead of `user`; filters of the audit log use the actor `person`; `decided_by` and
  `changed_by` are the name of the person. `kasmin:login-link` finds the person by its login address.

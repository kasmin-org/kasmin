# Getting started

> **⚠️ Kasmin is under development and should not be used yet.** A first version that is suitable for tests and for
> real use is planned for January 2027 at the latest; the [README](https://github.com/kasmin-org/kasmin#readme) will
> then name the version from which on that is the case.

This section takes you from nothing to a running Kasmin with the first members, an event and a registration form – in
three steps. Every step links to the detailed documentation where you need more.

## What Kasmin is

Kasmin is an open-source **association management for organisations with events**, especially children's and youth
camps:

- **People**: members, legal guardians and their children, team members, with custom fields and groups;
- **Memberships** with yearly fees;
- **Events** with registrations, places, waitlists, questions and safety sheets;
- **Invoices**, payments and – if you want – the whole **accounting**;
- **Mails**: templates, mailings, newsletter;
- a **portal** where legal guardians, participants and members look after their own data (see the
  [portal handbook](../portal/overview.md)).

Kasmin runs on ordinary web hosting without a command line, or in Docker. It is free software under the AGPL-3.0.

## What you need

- **Web hosting with PHP 8.3 or newer** and a **MariaDB 10.11 or MySQL 8.4** database (or newer), 128 MB of PHP memory
  (256 MB recommended) and 30 seconds per request – most hosting packages offer this. The full list with the reasons:
  [Hosting → What the server must offer](../installation/overview.md#what-the-server-must-offer).
  **Or** a server with **Docker**.
- **A domain or subdomain** for Kasmin, e.g. `club.example.org`, with HTTPS.
- **A mailbox** that Kasmin sends from (SMTP access: server, user name, password). Kasmin has no passwords: everybody
  logs in with a link or code sent by mail, so mail must work before the first login.
- On web hosting: **FTP access** (or the file manager of your hoster) and the **cron job** function of the hosting panel.
  The cron job is required – without it no mails leave Kasmin ([why](../installation/cron.md#without-a-cron-job-kasmin-does-not-work)).
- A browser with **JavaScript** for the administration.

## The three steps

```text
 1. Install                     2. Log in                3. Set up
 ┌──────────────────────┐      ┌──────────────────┐     ┌──────────────────────────────┐
 │ web hosting          │      │ /admin (office)  │     │ membership type and group    │
 │   or                 │ ───► │ /portal (families│ ──► │ first member                 │
 │ Docker               │      │  and members)    │     │ event series and event       │
 └──────────────────────┘      └──────────────────┘     │ registration form and link   │
                                                        └──────────────────────────────┘
```

1. **Install** – on web hosting with the set-up script ([Installation on web hosting](../installation/web-hosting.md)) or with
   Docker ([Installation with Docker](../installation/docker.md)).
2. **Log in** for the first time and check that mails arrive ([First login](first-setup.md)).
3. **Set up** the first membership type and group, a member, an event and a registration form ([First
   setup](first-setup.md)).

Then continue with what you need: [taking your data over](../people/import.md) (import of people, Webling, AI assistant), [invoices](../money/invoices.md),
[mail templates](../communication/mail.md), [roles for your team](../administration/roles.md).

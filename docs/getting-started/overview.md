# What is Kasmin and who is it for?

> **Kasmin is under development and should not be used for real yet.** A first version for real use is planned for
> January 2027 at the latest; the [README](https://github.com/kasmin-org/kasmin#readme) will then name the version.

## What is it for?

Kasmin is a free association management program. You keep your members in it, plan events with registration and a
waiting list, write invoices, send mails and – if you want – do the bookkeeping. Your members and families have their own
**portal**: There they look after their data, register children and see their invoices.

Kasmin runs on ordinary web hosting or in Docker. It is licensed under the AGPL-3.0 and costs nothing.

## Who is it for?

For clubs and groups that manage people and events – from a sports club to a holiday camp. The
[example clubs](example-clubs.md) show whether it fits you: Each one uses different parts of Kasmin, and nobody needs
everything.

## What you need

- **Web hosting with PHP 8.3 or newer** and a database (MariaDB 10.11 or MySQL 8.4) – most packages offer this. Or a
  server with **Docker**. The exact values are under [Installation](../installation/overview.md).
- **A domain or subdomain of its own** with HTTPS, for example `verein.example.org`.
- **A mailbox** that Kasmin sends mail through. Kasmin has no passwords: Everybody logs in with a link or code that they
  get by mail. Without working mail sending nobody gets in.
- With web hosting: a **cron job** (a task that your host runs every few minutes) – without it no mail leaves Kasmin.
- A current browser.

## What comes next

1. **Install** – [Installation](../installation/overview.md) helps you choose the right way.
2. **Set up** – [Your club in one hour](first-setup.md) shows step by step how to create membership types, groups, the
   first people and a first event.
3. **Clear up the terms** – [Group, membership type or custom field?](terms.md) says what is meant for what.
4. **Bring your members over** – [Import](../people/import.md), if you already have a list.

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

## The areas

- [Installation](../installation/overview.md): set up on web space or in Docker, back up, update.
- [People](../people/people.md): members, families, groups, memberships, import.
- [Events](../events/events.md): dates, registration, waitlist, lists, forms.
- [Money](../money/invoices.md): invoices, payments, expense claims, suppliers.
- [Accounting](../accounting/do-i-need-it.md): booking, closing, reports – only if you need it.
- [Communication](../communication/mail.md): mails, mailings, newsletter, letters.
- [Administration](../administration/roles.md): roles, logging in, privacy, automations, [dashboard](../administration/dashboard.md), system status.
- [Portal](../portal/overview.md): what members and families see.
- [Interfaces (REST, AI assistants)](../api/rest.md) for technicians.

## Common tasks

- [Install Kasmin on web space](../installation/web-hosting.md)
- [Set up your club](first-setup.md)
- [Send the fee invoices of the year](../people/memberships.md#send-the-fee-invoices-for-the-year)
- [Set up a summer camp with waitlist and deposit](../events/registration.md)
- [Cancel a registration](../events/registration.md#cancel-a-registration)
- [Pay a supplier invoice](../money/organisations.md#pay-supplier-invoices)
- [Refund an expense claim](../money/expenses.md)
- [Enter a simple booking](../accounting/bookings.md#booking-income-or-an-expense)
- [Book a loan](../accounting/bookings.md#receive-and-repay-a-loan)
- [Close the year](../accounting/closing.md#closing)
- [Send a newsletter](../communication/newsletter.md)
- [Send a letter by post](../communication/letters.md)
- [Who sees health data?](../administration/roles.md#who-sees-health-data)
- [A data request of a person](../administration/privacy.md)
- [Nobody can log in](../installation/troubleshooting.md#the-login-link-does-not-arrive)
- [Mails do not arrive](../installation/troubleshooting.md#mails-do-not-arrive)
- [Update Kasmin](../installation/upgrading.md)
- [Make a backup](../installation/backup.md)
- [Give the treasurer access](../administration/roles.md#assign-a-role)
- [Connect an AI assistant](../api/ai-assistants.md)

## What comes next

1. **Install** – [Installation](../installation/overview.md) helps you choose the right way.
2. **Set up** – [Your club in one hour](first-setup.md) shows step by step how to create membership types, groups, the
   first people and a first event.
3. **Clear up the terms** – [Group, membership type or custom field?](terms.md) says what is meant for what.
4. **Bring your members over** – [Import](../people/import.md), if you already have a list.

## Related topics

- [Example clubs](example-clubs.md)
- [Terms: group, membership type or custom field?](terms.md)
- [Your club in one hour](first-setup.md)
- [Installation](../installation/overview.md)

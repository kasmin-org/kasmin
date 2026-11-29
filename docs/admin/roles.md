# Roles and permissions

## Assign roles

*People → person → Roles* (administrators only): role, from, until. A person with an e-mail address automatically gets a login.
Please name at least **two administrators**, so that the organisation does not depend on one person. The last administrator
cannot be removed.

## Permissions

*Administration → Roles* (administrators only): access per area – none, view or edit – and own roles, each with a name of
its own (two roles cannot have the same name). Defaults:

| Area | Administrator | Board | Treasurer | Safety officer | Camp leader | Auditor |
|---|---|---|---|---|---|---|
| People, families, groups | edit | edit | view | view | view | – |
| Events and participants | edit | edit | prices only | view | edit | view |
| Forms | edit | edit | – | – | – | – |
| Finance | edit | edit | edit | – | – | view |
| Mailings and mail log | edit | edit | – | – | – | – |
| Mail accounts and senders | edit | – | – | – | – | – |
| Automations | edit | edit | – | – | – | – |
| Settings | edit | edit | invoice and accounting settings | – | – | – |
| Privacy and consents | edit | edit | – | – | – | – |
| Safety sheets and health data | edit | – | – | edit | – | – |
| Audit log | edit | – | – | – | – | – |

Only administrators, whatever permissions a role has: roles, API tokens, webhooks, system status, public address, websites for
embedding, time zone and AI settings.

*View* means view: no button that changes something is shown – also no delete button – and the server refuses a change anyway.

## Auditors

The role **Auditor** is meant for the auditors of an association (in Austria the *Rechnungsprüfer:innen*, who check the finances
every year, see [Accounting](accounting.md#which-statements-does-an-organisation-need)). It has *Finance: view* and nothing else, so an
auditor reads the whole accounting and changes nothing:

| Can read | Where |
|---|---|
| every booking with its lines, who booked it and when, and its **receipt file** (photo or PDF) | *Accounting → Bookings* (*Show*, *Receipt*) |
| the periods: dates, status, closed on and by, the reason of the last reopening, active cost centres, allocation keys and – while a period is open – what a closing would book now | *Accounting → Settings → Periods → Details* |
| every report as Excel, CSV or PDF, the **report pack** and the **export for the tax adviser** | *Accounting → Reports* |
| expense claims with their receipts, advances, bank and cash accounts, chart of accounts, cost centres, funds | *Accounting* |
| invoices (also as PDF), payments, refunds, the invoice archive | *Accounting* |
| events with their prices, instalments and participants, to compare them with the invoices | *Events* |

**Personal data** an auditor sees is what these pages show: names of payers and their address on the invoice PDF, payments as they
came from the bank (name, IBAN, reference), names and IBANs on refunds, names, purposes and receipts of expense claims and advances,
names on open items and in the journal, participants of events with their status and reduced places. An auditor does **not** see
the people pages with their contact data, families, groups, forms and safety sheets, health data, mails and mailings, the audit log,
the privacy pages (deletion requests, consents), the settings, and cannot search for people.

Every view of a receipt and every download – report, report pack, export – is recorded in the audit log. Like the other roles of the
admin interface, the role asks for the second factor at the login where the installation uses it.

Up to version 0.32 the role could also read the audit log and the privacy pages; the update to 0.33 gives existing installations the
new standard. If an administrator had changed the permissions of the role, they stay – check them under *Administration → Roles*.

## Protected logins

The e-mail address of a person with an administrative role is the key to the admin interface. Only administrators and the person
itself can change it. This also holds for imports and for merging duplicates. Only administrators can delete such a person.

## Own events only

A role can count for **everything** or for **own events only** (*Administration → Roles → Counts for*). Camp leaders and counsellors
are set to own events, also in existing installations; an administrator can change it.

Own events are events

- the role was assigned for (*Person → Roles → Event*), and
- the person takes part in as team member or junior counsellor. Somebody who only registered itself does not count until the team
  confirms it.

They count until 180 days after the end (*Administration → Organisation → Own events: days of access after the end*). People with such a role see these events, their participants and the legal guardians of these,
the lists, and the schedule. Registrations a child made itself do not show its legal guardians. Everything else is closed: other events,
families, groups, imports, statistics, mailings, the to-do list, and searching for other people. Health data needs the additional right
*Safety* in the role and then also only counts for the own events.

**Counsellors** have no admin interface. They find *My events (team)* in the portal, with participants, contacts, bus list and
birthdays. Every view is logged, and a link in a mail is not enough to open it.

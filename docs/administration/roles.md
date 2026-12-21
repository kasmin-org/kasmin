# Roles and permissions

## Assign roles

*People → person → Roles* (administrators only): role, from, until. A person who gets a role for the admin interface logs in with
its e-mail address ([Login](login.md#who-may-log-in)). Please name at least **two administrators**, so that the organisation does not depend on
one person. The last administrator cannot be removed.

A role is always given **to a person**. A group never gives rights, whoever is in it; that a role is needed only for a time is said by
*until*, and a role that counts for [own events only](#own-events-only) can be given for one event.

**The team of an event:** give each person the role *Team* (or *Leader*) once, without an event, and register them in the team of
the event. The role then counts for every event in whose team the person is, until some time after its end – next year the
registration is enough:

```
 Alex   role Team (no event)   in the team of "Holiday camp 2027"   → sees Holiday camp 2027, nothing else
 Bo     role Team (no event)   registered for no event             → sees nothing
 Cleo   no role                in the team of "Holiday camp 2027"   → sees nothing: the registration alone gives no rights
```

## Permissions

*Administration → Roles* (administrators only): access per area – none, view or edit – and own roles, each with a name of
its own (two roles cannot have the same name). Defaults:

| Area | Administrator | Board | Treasurer | Health officer | Leader | Auditor | Event organiser |
|---|---|---|---|---|---|---|---|
| People and groups | edit | edit | view | view | view | – | view (own events) |
| Events and participants | edit | edit | prices only | view | edit | view | edit (own events, may create them) |
| Forms | edit | edit | – | – | – | – | – |
| Finance | edit | edit | edit | – | – | view | – |
| Mailings and mail log | edit | edit | – | – | – | – | – |
| Automations | edit | edit | – | – | – | – | – |
| Settings | edit | edit | invoice and accounting settings | – | – | – | – |
| Privacy and consents | edit | edit | – | – | – | – | – |
| Health data | edit | – | – | edit | – | – | – |
| Audit log | edit | – | – | – | view (*Events and registrations*, own events, timeline only) | view (*Finance and accounting*) | – |

The **mail accounts** (*Administration → E-mail sending*: server, login, sender) are edited by the role **Administrator** only, even when
another role has *Settings: edit*. Whoever can change a mail account could point it to a server of their own – Kasmin would send that
server the stored password with the next mail.

The column **Event organiser** counts for **own events only** ([below](#own-events-only)) and may create events
(*May create own events*, [delegation](#create-own-events-delegation)). Example: the leader of the drama group has the role. She
enters the rehearsal weekend in March with herself as organiser, edits it and sees its 14 participants and their legal
guardians (*People: view*, only these). The holiday camp, which she does not organise, she does not see; nor safety sheets,
invoices or mailings. To see the health data of her participants she additionally needs *Health data* in the role and the role for
the event (*Person → Roles → Event*) – being the organiser is not enough for that.

Only administrators, whatever permissions a role has: roles, API tokens, webhooks, system status, public address, time
zone and AI settings, and the emergency lock of a login.

**Roles and API tokens.** A token acts for the administrator who created it, but only with the scopes ticked for it. The dialog *Create token* shows them by area like the rows above – *People*, *Events*, *Safety sheet / health
data*, *Communication*, *Accounting*, *Automations*, *Administration* – with the columns *Read*, *Write* and *Admin* and a row
*Global / everything*, which never includes health data or SEPA files. Example: a token for the website of the organisation
needs only *Events: Read*; a token for the bookkeeping software *Accounting: Read*. Details and the presets:
[API → Choosing the scopes](../api/tokens.md#choosing-the-scopes-the-grid-by-area).

*View* means view: no button that changes something is shown – also no delete button – and the server refuses a change anyway.

## Audit log: the categories of the areas

Every entry of the audit log has one of ten categories – from *Login and security* to *Settings and system* (the list with examples:
[Data protection](privacy.md#categories-of-the-audit-log)). A role with the permission *Audit log* sees the categories of the
**areas it may see**; entries of the other categories are **not shown**: not in the list, not in the details, not in the filter, not in an
export (Excel, CSV, PDF) and not through REST and MCP.

| Category | Seen with the area |
|---|---|
| *Login and security*, *Settings and system* | Settings |
| *People and memberships* | People and groups |
| *Events and registrations* | Events and participants |
| *Forms* | Forms |
| *Health data* | Health data |
| *Finance and accounting* | Finance |
| *Mail and mailings* | Mailings and mail log |
| *Automations and approvals* | Automations |
| *Data protection* | Privacy and consents |

```text
Role "Health officer"   People: view, Events: view, Health data: edit, Audit log: view
  sees:     form.viewed (safety sheet), EmergencyContact.updated, Person.updated, Participation.updated …
  does not: login.succeeded, journal.posted, privacy.data_exported …
```

Somebody with several roles sees what they open together. A role for the own events only sees the changes of the registrations of
its events, in the timeline of a person. Administrators always see everything. The list of roles names the categories, e.g. *Audit
log (View: Finance and accounting)*.

## Auditors

The role **Auditor** is meant for the auditors of an association (in Austria the *Rechnungsprüfer:innen*, who check the finances
every year, see [Accounting](../accounting/reports.md#which-statements-does-an-organisation-need)). It has *Finance: view* and *Audit log: view*, so an
auditor reads the whole accounting and its part of the audit log and changes nothing:

| Can read | Where |
|---|---|
| every booking with its lines, who booked it and when, and its **receipt file** (photo or PDF) | *Finance → Bookings* (*Show*, *Receipt*) |
| the periods: dates, status, closed on and by, the reason of the last reopening, active cost centres, allocation keys and – while a period is open – what a closing would book now | *Finance → Periods → Details* |
| every report as Excel, CSV or PDF, the **report pack** and the **export for the tax adviser** | *Finance → Reports* |
| expense claims with their receipts, bank and cash accounts, chart of accounts, cost centres, funds | *Accounting* |
| invoices (also as PDF), payments, refunds, the invoice archive | *Accounting* |
| events with their prices, instalments and participants, to compare them with the invoices | *Events* |
| who booked, reversed, paid, closed or reopened what and when, who changed the chart of accounts or a budget, every report, export and receipt opened (`journal.posted`, `Invoice.updated`, `Budget.created`, `journal.receipt_viewed` …) | *Administration → Audit log*, category *Finance and accounting* |

**Personal data** an auditor sees is what these pages show: names of payers and their address on the invoice PDF, payments as they
came from the bank (name, IBAN, reference), names and IBANs on refunds, names, purposes and receipts of expense claims,
names on open items and in the journal, participants of events with their status and reduced places. An auditor does **not** see
the people pages with their contact data, legal guardians, groups, forms and safety sheets, health data, mails and mailings, the rest of
the audit log (logins, changes of people, health data, mails), the privacy pages (deletion requests, consents), the settings, and cannot search for people.

Every view of a receipt and every download – report, report pack, export – is recorded in the audit log.

Without the audit log: set *Audit log* of the role to *No access*.

## Protected login addresses

The e-mail address of a person with an administrative role is the key to the admin interface. Only administrators and the person
itself can change it. This also holds for imports and for merging duplicates. Only administrators can delete such a person.

For everybody, also without a role: a **confirmed** login address cannot be changed or removed in the person form or
via REST, MCP and the import (`422`); the person changes it in the portal with a confirmation link. **While the login is locked**,
administrators may remove or replace it in the person form – for the case that somebody else took over the mailbox. See
[Login](login.md#protected-login-addresses).

The **emergency lock** (*Lock the login for now*) is for administrators only, whatever permissions a role has: it ends all
sessions, links and API tokens of the person at once. Administrators cannot lock themselves, and the last administrator who can
log in cannot be locked ([Login](login.md#emergency-lock)).

## Own events only

A role can count for **everything** or for **own events only** (*Administration → Roles → Counts for*). The roles *Leader* and
*Team* are set to own events; an administrator can change it.

Own events are events

- the role was assigned for (*Person → Roles → Event*),
- the person takes part in in a role of the kind *Team* ([Participant roles](../events/events.md)), e.g. as team
  member or junior counsellor. Somebody who only registered itself does not count until the team confirms it, and
- the person **organises** (field *Organiser* of the event, 0.36) – for the areas *Events* and *People* only; *Health data*,
  *Finance* and the others need the role for the event or a confirmed place in the team.

They count until 180 days after the end (*Administration → Organisation → Own events: days of access after the end*). People with such a role see these events, their participants and the legal guardians of these,
the lists, and the schedule. Registrations a child made itself do not show its legal guardian. Everything else is closed: other events,
groups, imports, statistics, mailings, the to-do list, and searching for other people. Health data needs the additional right
*Health data* in the role and then also only counts for the own events.

**People with the role *Team*** have no admin interface. They find *My events (team)* in the portal, with participants, contacts, bus list and
birthdays. Every view is logged, and a link in a mail is not enough to open it.

## Create own events (delegation)

The switch **May create own events** of a role (*Administration → Roles*) lets people enter events with themselves as
organiser and edit only these – e.g. the leaders of groups or circles. The standard role **Event organiser** has it (own events
only, *People: view*, *Events: edit*). Editing **all** events stays *Events: edit* with *Counts for: everything*; administrators
and these roles enter any person as organiser. Details, examples and the REST/MCP
rules: [Recurring dates, calendars and organisers](../events/calendar.md#delegating-the-right-may-create-own-events).

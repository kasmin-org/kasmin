# Roles and permissions

## Assign roles

*People → person → Roles* (administrators only): role, from, until. A person who gets a role for the admin interface and has no
login address gets its primary e-mail address as login address (*Used for → Login*), unless another person already logs in with
it ([Login](login.md#who-may-log-in)). Please name at least **two administrators**, so that the organisation does not depend on
one person. The last administrator cannot be removed.

## Roles through groups

A role can also be given to a **group kept by hand** (*People → Groups → group → Roles*, administrators only): everybody who is a
member of the group has the role **while they are a member**. This suits teams that change every year:

```
 group "Team summer camp 2027" (kept by hand)          roles of the group
 ┌──────────────────────────────────────┐            ┌─────────────────────────────────────────┐
 │ Alex   member since 2027-03-01       │  ───────▶  │ Counsellor – only for "Summer camp 2027"│
 │ Bo     member since 2027-04-12       │            │ Camp leader – only for "Summer camp 2027"│ (if given)
 │ Cleo   left on 2027-08-20 ✗          │            └─────────────────────────────────────────┘
 └──────────────────────────────────────┘
 Alex and Bo have the roles today; Cleo lost them at the end of 2027-08-19 (the day before leaving counts as last day).
```

- **Optionally for one event**, as for a person: a role that counts for the own events (camp leader, counsellor) can be given for
  one event; without an event it counts for the events the person takes part in as team member.
- **Leaving the group ends the role at once**: a member removed today is no longer a member today, and every check of rights reads
  the memberships of today – there is nothing to recalculate. An open session in the admin interface loses its access with the
  next click.
- **Never the role administrator.** Administrators are always assigned to the person itself (with the protection of the last
  administrator). The role is not offered for groups, and an assignment written past the interface does not count.
- **Only groups kept by hand without waitlist.** Groups by rules or of an event change their members by themselves, and with a
  waitlist whoever accepts a place would get the role without anybody deciding. A group with roles therefore stays kept by hand: its
  kind cannot be changed and it cannot get a waitlist while it has roles.
- **The members of such a group are protected like roles**: only administrators add and remove them – by hand, in bulk, by an
  import, or by the API with a token that has `roles:write` (a token for AI assistants also `approvals:decide`, REST and MCP alike). Somebody with *People: edit* sees the
  members but cannot change them. **Automations, public forms, payments (*after payment: add to group*) and waitlists never add
  anybody to a group with roles** – the step is skipped. Removing (e.g. an automation *remove from group*) stays possible. A group
  with roles is deleted only by administrators; deleting takes its roles.
- Members who get a role for the admin interface and have no login address get their primary e-mail address as login address,
  as with an assignment to a person.
- The roles through groups count everywhere a role counts: rights in the admin interface, the second factor, own events, approvers
  of automations, the four-eyes principle of expense claims, the group rule *Role*. The person page shows them below its own roles
  (*Through groups: Counsellor · Summer camp 2027 (Team summer camp 2027)*).
- **Audit log**: giving and taking a role of a group (*GroupRoleAssignment.created/deleted*) and every member who joins or leaves
  such a group (*role.group_member_joined/left*, with the group and its roles).

**Advantages:** one place for the team of an event; at the end of the event, remove the people from the group (or let the
assignment for the event run out with the event) and all their rights are gone. **Limits:** members of subgroups do not get the
roles of the parent group; a role through a group has no period of its own (it lasts as long as the membership in the group).

### Several groups and subgroups

**A person in several groups has the roles of all of them together.** Kasmin reads, for every check of rights, all groups the
person is a member of today and adds up their roles with the roles given to the person itself – the most generous right of an
area wins, as with several roles of a person. **Subgroups give nothing on:** a group below another one is a group of its own;
its members get its roles, not those of the group above it. Nor do members of the group above get the roles of the subgroup.

**Example "Team" / "Team summer camp":**

```
 Team                      (kept by hand)   roles: Counsellor
 └─ Team summer camp       (kept by hand)   roles: Camp leader – only for "Summer camp 2027"

 person   member of                    roles today                                 why
 ───────  ───────────────────────────  ──────────────────────────────────────────  ──────────────────────────────────
 Alex     Team, Team summer camp       Counsellor + Camp leader (Summer camp 2027)  both groups, added up
 Bo       Team summer camp             Camp leader (Summer camp 2027)              subgroup only: NOT Counsellor
 Cleo     Team                         Counsellor                                  NOT Camp leader of the subgroup
 Dana     Team; own role Treasurer     Counsellor + Treasurer                      group and own roles, added up
```

If Bo shall be a counsellor too: add Bo to *Team* as well, or give *Team summer camp* the role *Counsellor* too. Why no
inheritance: rights must be visible where they are given. With inheritance, moving a group under another one (or creating a
subgroup for a project) would quietly hand out rights – e.g. the right to see health data of the parent group *Safety* to
every member of a subgroup. The person page lists every role with the group it comes from (*Through groups: …*), so it is
always clear why somebody has a right. The other things groups decide work the same way – see
[Groups](groups.md#several-groups-subgroups-and-what-groups-decide): a mailing to a group is the only thing that includes its
subgroups.

## Permissions

*Administration → Roles* (administrators only): access per area – none, view or edit – and own roles, each with a name of
its own (two roles cannot have the same name). Defaults:

| Area | Administrator | Board | Treasurer | Safety officer | Camp leader | Auditor | Auditor with audit log | Event organiser |
|---|---|---|---|---|---|---|---|---|
| People, legal guardians, groups | edit | edit | view | view | view | – | – | view (own events) |
| Events and participants | edit | edit | prices only | view | edit | view | view | edit (own events, may create them) |
| Forms | edit | edit | – | – | – | – | – | – |
| Finance | edit | edit | edit | – | – | view | view | – |
| Mailings and mail log | edit | edit | – | – | – | – | – | – |
| Mail accounts and senders | edit | – | – | – | – | – | – | – |
| Automations | edit | edit | – | – | – | – | – | – |
| Settings | edit | edit | invoice and accounting settings | – | – | – | – | – |
| Privacy and consents | edit | edit | – | – | – | – | – | – |
| Safety sheets and health data | edit | – | – | edit | – | – | – | – |
| Audit log | edit | – | – | – | view (*Events and registrations*, own events, timeline only) | – | view (*Finance and accounting*) | – |

The column **Event organiser** counts for **own events only** ([below](#own-events-only)) and may create events
(*May create own events*, [delegation](#create-own-events-delegation)). Example: the leader of the drama group has the role. She
enters the rehearsal weekend in March with herself as organiser, edits it and sees its 14 participants and their legal
guardians (*People: view*, only these). The summer camp, which she does not organise, she does not see; nor safety sheets,
invoices or mailings. To see the health data of her participants she additionally needs *Safety* in the role and the role for
the event (*Person → Roles → Event*) – being the organiser is not enough for that.

Only administrators, whatever permissions a role has: roles, API tokens, webhooks, system status, public address, time
zone and AI settings, and the emergency lock of a login.

**Roles and API tokens.** A token acts for the administrator who created it, but only with the scopes ticked for it. Since
package 02e the dialog *Create token* shows them by area like the rows above – *People*, *Events*, *Safety sheet / health
data*, *Communication*, *Accounting*, *Automations*, *Administration* – with the columns *Read*, *Write* and *Admin* and a row
*Global / everything*, which never includes health data or SEPA files. Example: a token for the website of the organisation
needs only *Events: Read*; a token for the bookkeeping software *Accounting: Read*. Details and the presets:
[API → Choosing the scopes](api.md#choosing-the-scopes-the-grid-by-area-since-package-02e).

*View* means view: no button that changes something is shown – also no delete button – and the server refuses a change anyway.

## Audit log: all or selected categories

Every entry of the audit log has one of ten categories – from *Login and security* to *Settings and system* (the list with examples:
[Data protection](privacy.md#categories-of-the-audit-log)). The permission *Audit log* of a role counts for

- **All categories** – the default, and what every role that had the permission before 0.34 keeps; or
- **Selected categories** – tick them under *Audit log: categories*. Entries of the other categories are **not shown** to the role:
  not in the list, not in the details, not in the filter, not in an export (Excel, CSV, PDF) and not through REST and MCP.

```text
Role "Safety officer"   Audit log: view   ── selected: 5 Safety data
  sees:     form.viewed (safety sheet), list.exported (medical), EmergencyContact.updated …
  does not: login.succeeded, journal.posted, privacy.data_exported …
```

Somebody with several roles sees what they open together: *Finance and accounting* through one role and *Data protection* through
another is both; a role that counts for all categories opens all. Administrators always see everything. A role must choose at least
one category; without the permission *Audit log* the choice is removed. The list of roles shows the choice, e.g. *Audit log (View:
Finance and accounting)*.

Examples of use: the safety officer checks who read or changed safety sheets and health data (*Safety data*); auditors check the
accounting (*Finance and accounting*, the standard role below); a data protection officer sees exports, consents and deletions
(*Data protection*) and the logins (*Login and security*).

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
the people pages with their contact data, legal guardians, groups, forms and safety sheets, health data, mails and mailings, the audit log,
the privacy pages (deletion requests, consents), the settings, and cannot search for people.

Every view of a receipt and every download – report, report pack, export – is recorded in the audit log. Like the other roles of the
admin interface, the role asks for the second factor at the login where the installation uses it.

Up to version 0.32 the role could also read the audit log and the privacy pages; the update to 0.33 gives existing installations the
new standard. If an administrator had changed the permissions of the role, they stay – check them under *Administration → Roles*.

### Auditor with audit log

The standard role **Auditor with audit log** is the auditor plus the part of the audit log about the accounting: *Finance: view* and
*Audit log: view* for the category *Finance and accounting* only. The auditors then also see who booked, reversed, paid, closed or
reopened what and when, who changed the chart of accounts or a budget, and every report, export and receipt opened – but no logins,
changes of people, safety data or mails.

| | Auditor | Auditor with audit log |
|---|---|---|
| the whole accounting, read only | ✓ | ✓ |
| audit log: `journal.posted`, `Invoice.updated`, `Budget.created`, `accounting.report_exported`, `journal.receipt_viewed` … | – | ✓ |
| audit log: `login.succeeded`, `Person.updated`, `form.viewed`, `privacy.data_exported` … | – | – |

Give one of the two to the auditors, as the general assembly decided. New installations have both; the update to 0.34 adds the role to
existing ones (if they have no role of that key yet; an own role with the same name keeps its name, the new one gets a number). Like
all roles its permissions and categories can be changed.

## Protected login addresses

The e-mail address of a person with an administrative role is the key to the admin interface. Only administrators and the person
itself can change it. This also holds for imports and for merging duplicates. Only administrators can delete such a person.

For everybody, also without a role: a **confirmed** login address cannot be removed and cannot lose *Login* in the person form or
via REST and MCP (`422`); the person changes it in the portal with a confirmation link. **While the login is locked**,
administrators may remove or replace it in the person form – for the case that somebody else took over the mailbox. See
[Login](login.md#protected-login-addresses).

The **emergency lock** (*Lock the login for now*) is for administrators only, whatever permissions a role has: it ends all
sessions, links and API tokens of the person at once. Administrators cannot lock themselves, and the last administrator who can
log in cannot be locked ([Login](login.md#emergency-lock)).

## Own events only

A role can count for **everything** or for **own events only** (*Administration → Roles → Counts for*). Camp leaders and counsellors
are set to own events, also in existing installations; an administrator can change it.

Own events are events

- the role was assigned for (*Person → Roles → Event*),
- the person takes part in in a role of the kind *care* or *team* ([Participant roles](participant-roles.md)), e.g. as team
  member or junior counsellor. Somebody who only registered itself does not count until the team confirms it, and
- the person **organises** (field *Organiser* of the event, 0.36) – for the areas *Events* and *People* only; *Safety*,
  *Finance* and the others need the role for the event or a confirmed place in the team.

They count until 180 days after the end (*Administration → Organisation → Own events: days of access after the end*). People with such a role see these events, their participants and the legal guardians of these,
the lists, and the schedule. Registrations a child made itself do not show its legal guardian. Everything else is closed: other events,
groups, imports, statistics, mailings, the to-do list, and searching for other people. Health data needs the additional right
*Safety* in the role and then also only counts for the own events.

**Counsellors** have no admin interface. They find *My events (team)* in the portal, with participants, contacts, bus list and
birthdays. Every view is logged, and a link in a mail is not enough to open it.

## Create own events (delegation)

The switch **May create own events** of a role (*Administration → Roles*) lets people enter events with themselves as
organiser and edit only these – e.g. the leaders of groups or circles. The standard role **Event organiser** has it (own events
only, *People: view*, *Events: edit*). Editing **all** events stays *Events: edit* with *Counts for: everything*; administrators
and these roles enter any person as organiser. The right can also be given through a group. Details, examples and the REST/MCP
rules: [Recurring dates, calendars and organisers](calendar.md#delegating-the-right-may-create-own-events).

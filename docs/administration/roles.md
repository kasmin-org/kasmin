# Roles and permissions

## What is it for?

A login gives every person only their own data in the portal. **What somebody may see and change in the admin interface is decided by
their role alone.** A role sets for ten areas whether the person sees nothing, may only **view**, or may also **edit**. A group never
gives permissions, whoever is in it.

Only **administrators** manage roles and assign them.

## The roles at a glance

Kasmin comes with eight roles. You can change them and add your own.

| Role | Counts for | May |
|---|---|---|
| Administrator | everything | everything, and only they: roles, API tokens, webhooks, system status, global settings, e-mail sending (mail accounts), the emergency lock of a login |
| Board | everything | edit in all areas except *Health data* and *Audit log* |
| Treasurer | everything | edit *Finance*, view *People*, the prices of events, the invoice and accounting settings |
| Health officer | everything | edit *Health data*, view *People* and *Events and participants* |
| Leader | own events only | view *People*, edit *Events and participants*; sees the changes of the registrations in the timeline of a person |
| Event organiser | own events only | like the leader, and may create own events |
| Team | own events only | **no access to the admin interface**; in the portal *My events (team)* |
| Auditor | everything | view *Finance* and its part of the audit log, change nothing |

The ten areas are: *People and groups*, *Events and participants*, *Forms*, *Finance*, *Mailings and mail log*, *Automations*, *Settings*,
*Privacy and consents*, *Health data* and *Audit log*. *View* means view: No button that changes anything is shown, and the server
refuses a change anyway.

## Example

The **Musikverein Musterdorf** has four role holders:

| Person | Role | What they see |
|---|---|---|
| Anna Beispiel | Administrator | everything |
| Georg Lechner (chairman) | Board | everything except health data and the audit log |
| Clara Muster (treasurer) | Treasurer | accounting, invoices, payments; people for viewing only |
| Dora Beispiel (head of the youth band) | Event organiser | creates and edits the spring concert on 17 April 2027; sees its 14 performers, but no other events, invoices or mailings |

For the health data of her performers Dora would also need the permission *Health data* ([Who sees health data?](#who-sees-health-data)).

## How to do it

### Assign a role

1. *People → Person*, tab **Roles**, **Assign role** (administrators only).
2. Choose the **role**. For a role for own events you can choose an **event**; without an event it counts for every event whose team the
   person is in.
3. Enter **From** and **Until** if the role counts only for a while.

Appoint at least **two administrators**, so that the club does not depend on one person. The last administrator cannot be removed. A
person with an admin role logs in like everybody with their e-mail address ([Log in](login.md)); every login of theirs is reported to all
administrators.

### Create or change a role

1. *Administration → Roles*, **Create role** or **Edit** on a role.
2. Enter a **name** (each only once) and set with **Access to the admin interface** whether the role opens the admin interface.
3. At **Counts for** choose *Everything* or *Own events only*.
4. For every area choose *No access*, *View* or *Edit*.
5. **May create own events** allows entering events with oneself as organiser and editing only these
   ([Creating events](../events/calendar.md#let-members-create-their-own-events)).

Roles cannot be deleted. If you no longer want one, take away its access to the admin interface or assign it to nobody.

## Good to know

**Own events only.** Such a role (*Leader*, *Event organiser*, *Team*) opens only events

- for which the role was assigned to the person,
- whose team the person is in (a participant role of the kind *Team*; somebody who only registered themselves counts after the team
  confirms it), or
- that the person organises themselves (*Organised by*) – for *Events* and *People* only.

This holds until 180 days after the end (*Administration → Organisation → Own events: days of access after the end*). The person sees
their participants and legal guardians, lists and schedule, but no other events, groups, imports, statistics, mailings and no other
people. A login alone gives no rights: Somebody who is only in the team of an event without a role sees nothing.

**The audit log.** A role with the permission *Audit log* sees the entries of the areas it may see – who sees *Finance* sees the log of the
finance. There is no choice of categories. In the list, the details, the filter, every export and through REST and MCP the other entries
are missing. Whoever has several roles sees what they open together. A role for own events only never opens the page *Audit log*. The
categories are listed under [Privacy](privacy.md#the-audit-log).

**The auditor.** This role is meant for the people who check the finances every year ([Accounting](../accounting/reports.md)). It reads
bookings with their receipts, periods, reports, the report pack and the export for the tax adviser, invoices, payments, expense claims
and the finance log. It sees no pages of people, forms, safety sheets, mails and mailings, no privacy pages and no settings, and it cannot
search for people. Every opened receipt and every export is in the log.

**E-mail sending.** Mail accounts (server, access, sender) are edited by administrators only, even when another role may edit *Settings*.
Whoever can change a mail account could point it to another server and let Kasmin send it the stored password.

**The address of a person with an admin role.** It is the key to the admin interface. Only administrators and the person themselves change
it, and only administrators delete such a person.

### Who sees health data?

Health data are the answers of forms with *Contains health data* (e.g. the safety sheet), all *confidential* fields, the emergency contacts and the confidential lists of an event including the folder of the event ([Lists](../events/lists.md)).

- **Administrators** always see them.
- **Everybody else** only with the permission *Health data* in one of their roles: *View* to read, *Edit* to change. The role *Health officer* has it from the start, the *Board* does not.
- If the role counts for **own events only**, then only for these events. As leader or organiser it is not enough to create the event yourself.
- The **team** never sees them in the portal, not even with a role ([Team](../portal/team.md)). Legal guardians see the data of their children in the portal.

Every view is logged ([Privacy](privacy.md#the-audit-log)).

**What does not depend on roles.**

- Legal guardians see the registrations and details of their children in the portal until the 18th birthday; this is a fixed rule
  ([Children and legal guardians](../people/families.md)).
- The **member number** is changed by whoever may edit people ([Custom fields](../people/person-fields.md)).
- An **API token** acts for the administrator who created it, and only with the areas ticked ([Tokens](../api/tokens.md)).

## Typical mistakes

- **Somebody in the team sees nothing.** The team of an event gives no permissions. Assign the role *Team* to the person, once, without
  an event.
- **The leader does not see health data.** That is intended: [Who sees health data?](#who-sees-health-data)
- **The role cannot be removed.** It is the last administrator who can log in.
- **The treasurer does not change mail accounts.** That is intended; only administrators do.

## Related topics

- [Log in](login.md)
- [Privacy and audit log](privacy.md)
- [Creating events](../events/calendar.md#let-members-create-their-own-events)
- [Accounting: reports](../accounting/reports.md)
- [API: tokens](../api/tokens.md)

# Dashboard, search and statistics

## Navigation

The admin interface has five **areas**, shown at the top next to the logo: **People**, **Events**, **Communication**,
**Finance** and **Administration**. The navigation on the left shows only the pages of the open area:

| Area | Pages |
|---|---|
| People | People, Groups, Membership types, Custom fields; *Maintenance:* Duplicate entries, Import people, Imports; *Forms:* Forms, Public forms, Submissions |
| Events | Events, Event series, New season, Lists, Calendar and website, Statistics; *Templates:* Event templates |
| Communication | Mailings, Mail templates, Mail log, Mails to approve (only with [a token that holds mails back](mail.md#mails-that-an-ai-assistant-sets-off)), To print (only with [letters by post](letters.md)), Undeliverable addresses, Consents and opt-outs, Newsletter |
| Finance | Overview, Chart of accounts, Budget, Bookings, Invoices, Payments (tabs *Incoming*, *Outgoing*), Expense claims, Reports, Periods, Settings ([the menu of the area Finance](accounting.md#menu)). With *Use accounting* off only Invoices, Payments and Settings (see [Accounting](accounting.md#use-accounting-or-only-invoicing)) |
| Administration | Global settings, Organisation, Roles, E-mail sending, Deletion and retention, Audit log, API tokens, Webhooks; *Automations:* Automations, Runs and approvals; *System:* System status, Backups, Update |

The **logo** at the top left opens the start page (the dashboard); there is no entry for it among the areas, so that
the bar fits on every screen. An area is shown only to people who may open at least
one of its pages – *Administration* only to those with a right for one of its pages; the global settings, the system
pages, backups and the update only to administrators. *My notifications* is in the user menu at the top right. On a
phone, the areas are at the top of the menu, with **Dashboard** as the first entry; on a computer the same list is on
the left of the dashboard.

The bar at the top adapts to the width of the window, so it never scrolls sideways:

```
from 1440 px    [logo]  People  Events  Communication  Finance  Administration   [Search …    ]  bell  user
1024–1439 px    [logo]  People  Events  Communication  Finance  Administration              (Q)  bell  user
below 1024 px   (menu)  [Search …]  bell  user        – the areas are in the menu
```

Between 1024 and 1279 px the areas show their names without icons. `(Q)` is the search button: a click, `Ctrl+K`
(Mac: `⌘K`) or the Tab key opens the search field over the bar; it closes again when you click elsewhere. The
navigation on the left is compact, so that an area with a usual number of pages fits on a laptop screen
(1366 × 768) without a scroll bar; only a long area such as *Finance* scrolls on small screens.

## Dashboard

The start page of the admin interface shows:

- **One block per event series** with its next event (or the latest, if none is coming): days until the start,
  registrations, waitlist, places still open before the waitlist starts, free reserve places, places per role written out
  (*Child: 19 of 20 places, 26 on the waiting list*), the last three registrations (*No registration yet.* while there is
  none) and – for finance roles – invoices paid / open / overdue with sums. The title and the number of registrations open
  the [registrations of the event](events.md#the-pages-of-an-event).
- **To do today**: first the **warnings** of the events – *Bus overbooked: Camp 2027 – 2 too many*, *Registration closes in
  3 days: Camp 2027* (within 7 days; not when it simply closes at the start) –, then only the tasks with a number above 0: approvals waiting, *Mails to approve*, registration
  requests to confirm, *Submissions to review*, *Possible duplicate entries*, *Undeliverable addresses*, deletion requests, *Mail log:
  undeliverable (30 days)* and *Assign payments*. Everything else is summed up as *Everything else is done.*; with nothing to
  do the tile says *All done – nothing is waiting.* Every line links to the list and is named like its menu entry; *Mail log:
  undeliverable (30 days)* opens the mail log with the filter *Undeliverable (30 days)* already set.
- **Finance** (finance roles): open and overdue invoices, assign payments, last bank import.
- **Forms for events** of the next events: confirmed / missing – counts only, no content; left out while no form is asked
  for events.
- **Next automation runs** in the coming 14 days and failed runs.

## Global search

`Ctrl+K` (Mac: `⌘K`) or the search field at the top finds people (also by e-mail address), events and
invoices (by number, payment reference or payer). On screens narrower than 1440 px the field is a magnifier button
next to the bell (see [Navigation](#navigation)).

## View the portal of this person

On a person's page, administrators (only this role, because safety sheets are visible) can use **View the portal
of this person**. It opens the portal exactly as this person sees it – read only; nothing
can be changed in the preview. A banner shows the preview and ends it. Start and end are recorded in the audit log.

## Statistics

*Events → Statistics*, per event and role:

- **Age distribution** at the start of the event (or the reference date of the event).
- **Age groups for activities**: splits the participants into 2–5 groups of about the same size, youngest first,
  with age range, birth dates and the names (children born on the same day stay together). **Export** next to the
  number of groups opens a menu: tick the fields per person (group, first name, last name, age at the start, date of
  birth, gender, role) and choose Excel, CSV or PDF. It needs the right to see people and is recorded in the log;
  confidential data such as health information cannot be exported here.
- **Costs and income** (finance roles): invoiced amounts, still open, discounts given, the **costs booked for the event** per
  expense account, the result and the costs per participant. Only valid invoices count: a cancelled or corrected invoice no
  longer, and its credit note not a second time. See *Costs of an event* below.
- **Discounts** (finance roles): sibling discounts by child position and member discounts, with sums.
- **Participants per event** of every series: returning and new participants. *Returning* means: was already at an
  earlier event of the same series, in any year – not only the year before. The question mark next to the word shows
  this when the mouse is over it (on a phone: tap it).

### Costs of an event

The costs come **from the accounting**: every line of a booking on an **expense account** that names the event (see
[Accounting → The event of a booking](accounting.md#the-event-of-a-booking)). What a cost is, you book once:

| Booked as | Counts for the event |
|---|---|
| an expense claim of the event | its expense, on the day it is approved |
| a supplier invoice with the event | its expense; a cancellation of the rest takes it back |
| a typed booking with the event on an expense line | that line (a refund booked with the event takes it back) |
| a deposit for the event in an earlier period | **once Kasmin moves it** into the period of the event; until then the statistics name it below the table (*… paid in advance are deferred*) |
| the allocation of the administration at the closing | **no** – it goes to cost centres, not to events |

Example (a test of Kasmin): *Holiday camp 2029*, 20 participants. The deposit of 1,000.00 for the accommodation was paid in 2027 and moved
into 2029 on 1 January 2029; in July a receipt for food of 1,840.00 and mileage of 96.60 were booked; the invoices total
8,400.00.

```text
 Costs and income – Holiday camp 2029
   Invoiced                           8,400.00
   Costs (booked for the event)       2,936.60
     – Accommodation                  1,000.00   ◄── the deposit of 2027, moved on 01.01.2029
     – Food                           1,840.00
     – Travel                            96.60
   Result                             5,463.40
   Costs per participant (20)           146.83
```

**Why:** the figures are booked once and agree with the income statement; several events of one series in the same year are told
apart by the event of their lines, not by their cost centre. **Limits:** only while the accounting is used – without it the section
shows the income and says that costs come from the bookings; costs booked without the event (e.g. a typed booking on the cost
centre only) are not counted for any event; the share of the administration's costs is only in the cost centre report. Income is
still taken from the invoices of the event (as before), not from the bookings.

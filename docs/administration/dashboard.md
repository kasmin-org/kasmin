# Dashboard and statistics

## What is it for?

The **dashboard** is the start page of the admin interface: It shows what is due today, how the next events are booked and what needs
your attention. The **search** finds people, events and invoices. The **statistics** count participants, age groups, costs and income per
event. How much of this you see depends on your [role](roles.md).

## Example

On Monday morning Lena Beispiel of the **Ferienlager Waldwiese** opens the dashboard. The block of the series *Ferienlager* says: starts
in 41 days, 62 registrations, 3 on the waitlist, 6 places free. Under *To do today* there are *Approvals waiting: 2* and *Assign payments:
5*. Above, a red line warns: *Bus overbooked: Ferienlager 2027 – 2 too many*. Lena opens the approvals, then the payments, and the line
*All done – nothing is waiting.* replaces the list.

## How to do it

### Find your way around the admin interface

At the top are the five **areas**: **People**, **Events**, **Communication**, **Finance** and **Administration**. On the left is the navigation of
the open area. You see only areas whose pages you may open. The logo at the top left leads to the dashboard; *My notifications* is in the
user menu at the top right. On a phone the areas are in the menu, with **Dashboard** as the first entry.

| Area | Contains |
|---|---|
| People | people, groups, membership types, custom fields; duplicates and imports; forms, public forms, submissions |
| Events | events and series, calendar, statistics, templates |
| Communication | mailings, mail templates, mail log, To print (letters by post), undeliverable addresses, newsletter |
| Finance | invoices, payments, expense claims and – if switched on – the accounting ([menu](../accounting/do-i-need-it.md)) |
| Administration | settings, roles, e-mail sending, privacy, audit log, API tokens, webhooks, automations, system status, backups, update |

### Read the dashboard

- **One block per event series** with the next event: days until the start, registrations, waitlist, free places, places per role and the
  last three registrations. Whoever sees finance also sees paid, open and overdue invoices. The title opens the registrations of the event.
- **To do today:** first the warnings (for example *Bus overbooked*, *Registration closes in 3 days*), then only what has a number above 0:
  *Approvals waiting*, *Mails to approve*, *Registrations in the last 7 days*, *Submissions to review*, *Possible duplicate entries*,
  *Undeliverable addresses*, *Deletion requests*, *Mail log: undeliverable (30 days)* and *Assign payments*. Each line leads to the list.
- **Finance** (only with the permission for finance): open and overdue invoices, payments to assign, last bank import.
- **Forms for events:** how many are confirmed and how many are missing – numbers only, no content.
- **Next automation runs** of the coming 14 days and failed runs ([Automations](automations.md)).
- **System notices** for administrators ([System status](system.md)).

### Search

Press `Ctrl+K` (Mac: `⌘K`) or click the search field or magnifier at the top. Kasmin finds **people** (also by e-mail address), **events**
and **invoices** (by number, payment reference or paying person).

### View the portal of a person

On the page of a person: **View the portal of this person** (administrators only, because safety sheets are visible too). The portal opens
as the person sees it, read-only. A bar marks the preview and ends it. Start and end are in the [audit log](privacy.md#the-audit-log).

### Use the statistics

*Events → Statistics*. Choose an **event** and a **role**; you see:

1. **Age distribution** at the start of the event.
2. **Age groups for activities:** Kasmin divides the participants into 2 to 5 groups of about the same size, the youngest first. With
   **Export** you choose the fields per person (for example group, first name, last name, age at the start) and Excel, CSV or PDF. You need
   the right to see people; the export is logged, and health details are not available here.
3. **Costs and income** and **Discounts** (only with the permission for finance), see below.
4. **Participants per event** of a series: *returning* (was at an earlier event of the series, in any year) and *new*.
5. **Members on a day** or in a period.

### Understand the costs of an event

The **income** comes from the valid invoices of the event; a cancelled or corrected one does not count. The **costs** come from the
accounting: every booking line on an expense account that names the event – expense claims, supplier invoices and typed bookings where
you chose the **event**. A down payment from an earlier period counts as soon as Kasmin moves it into the period of the event; until
then it appears below the table. The overhead allocation does not count.

Example *Ferienlager Waldwiese 2029*, 20 participants:

```text
 Invoiced                                 8,400.00
 Costs (booked for the event)             2,936.60
   – Accommodation                        1,000.00   (down payment of 2027, moved)
   – Catering                             1,840.00
   – Travel                                  96.60
 Result                                   5,463.40
 Costs per participant (20)                 146.83
```

Costs without an event count for none. Without accounting the section shows only the income.

### Work with lists and forms

- **Lists remember** search, filters and sorting for the session. Active filters are shown as chips above the list.
- **Date fields** accept typed dates in many forms: `18.12.2026`, `18.12.26`, `18122026` or `2026-12-18`. The day always comes first.
- **Drafts:** When you create or edit an event or a mailing, the browser saves a draft every few seconds. After a crash the bar *Unsaved draft of …* offers **Restore** or **Discard**. The draft lives only in this browser; discard it on a shared computer.
- **On a phone** lists show only name, status and the most important number.

## Typical mistakes

- **An area or page is missing.** Your role may not open it ([Roles](roles.md)). The accounting exists only if it is switched on.
- **The costs of the event are 0.** The booking lacks the event; choose it in the expense claim, the supplier invoice or the booking line.
- **The search does not find a person.** Whoever has a role for own events only finds only the people of those events.
- **A filter "sticks".** The list remembers it; remove it with the × on the chip above the list.

## Related topics

- [Roles and permissions](roles.md)
- [Automations and approvals](automations.md)
- [System status](system.md)
- [Events](../events/events.md)
- [Booking](../accounting/bookings.md)

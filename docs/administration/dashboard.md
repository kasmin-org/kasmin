# Dashboard and statistics

## What is it for?

The **dashboard** is the start page of the admin interface: It shows what is due today, how the next events are booked and what needs
your attention. The **search** finds people, events and invoices. The **statistics** count participants, age groups, costs and income per
event. How much of this you see depends on your [role](roles.md).

## Example

On Monday morning Julia Steiner of the **Ferienlager Waldwiese** opens the dashboard. Under *Next events* the series *Ferienlager* says:
starts in 41 days, 114 registrations, 3 on the waitlist, 6 places free. Under *To do today* there are *Approvals waiting: 2* and *Assign payments:
5*. Above them a red line warns: *Bus overbooked: Ferienlager 2027 – 2 too many*. Julia opens the approvals, then the payments, and the line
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

At first you see these blocks; you can [arrange them as you like](#arrange-the-dashboard). A block shows only what your role allows.

- **To do today:** first the warnings (for example *Bus overbooked*, *Registration closes in 3 days*), then only what has a number above 0:
  *Approvals waiting*, *Mails to approve*, *Submissions to review*, *Possible duplicate entries*, *Undeliverable addresses*, *Deletion requests*,
  *Mail log: undeliverable (30 days)* and *Assign payments* – only the lists you may open. Each line leads to its list.
- **Next events:** per event series the next event with days until the start, registrations, waitlist, free places, places per role and the
  last three registrations. Whoever sees finance also sees paid, open and overdue invoices. The title opens the registrations of the event.
- **Finance:** open and overdue invoices, payments to assign, last bank import.
- **Forms for events:** how many are confirmed and how many are missing – numbers only, no content.
- **Next automation runs** of the coming 14 days and failed runs ([Automations](automations.md)).

**System notices** for administrators stand above the blocks ([System status](system.md)).

### Arrange the dashboard

Click **Arrange dashboard** at the top right, and **Done** at the end. Every change is saved at once; the message has *Undo*. There are two areas:

| Area | Who sees it | Who changes it |
|---|---|---|
| **General area** | everybody who works in the admin interface | administrators |
| **Personal area** | only you – administrators do not see it either | you |

The general area is empty at first and only appears once an administrator puts a block there, e.g. a text with an announcement.

- **Add a block:** choose what you need from the list; each entry says what it shows. An area has at most 20 blocks.
- **Move:** drag the block by the handle at its top left. **Change the size:** drag the corner at the bottom right. The other blocks make room.
- **With the keyboard or on a tablet:** the menu **⋮** of the block has *Up*, *Down*, *To the left*, *To the right*, *Wider*, *Narrower*, *Higher*
  and *Lower*. On the handle the arrow keys move the block, with `Shift` they change its size.
- **Configure** (menu **⋮**): a title of your own and, depending on the block, e.g. the group or the number of days.
- **Remove** (menu **⋮**), or **Restore the standard** for the whole area.
- **On a phone** the blocks stand below each other; the menu moves them up and down.

*Undo* takes back only its own change; what somebody has changed since then stays. If two people (or two windows) write in the same note, nothing is
overwritten: Kasmin shows the newer version below your text, and you choose which one stays.

A block is as high as its content until you give it a height; what does not fit then scrolls inside the block.

| Block | Shows | Who sees it |
|---|---|---|
| Text | your own text with headings, lists and links (no pictures) | everybody |
| Notes, To-do list | a note; to-dos to tick off. In the general area administrators write, the others read | everybody |
| Quick links | links to pages of Kasmin or on the internet | everybody |
| Next birthdays | name, day and age; everybody or one group, for up to 366 days | right *People* |
| Next dates | the next events with date and place | right *Events* |
| People counter | members, all people or those of a group, with or without subgroups | right *People* |
| New registrations | who registered in the last days | right *Events* |
| Finance, Next automation runs | see above | right *Finance* or *Automations* |
| System notices | the open notices here instead of at the top of the page | administrators |
| New in Kasmin | the latest versions with links to what changed | everybody |

What a block in the general area shows depends on who looks, not on who put it there: whoever has a role only for its own events sees only these
events and their people, and whoever may not see invoices does not see the block *Finance* at all. No block shows health data.

Your personal area is part of the copy of your data that you download in the portal (*Copy of my data*). It is deleted when you are anonymised or deleted.

### Search

Press `Ctrl+K` (Mac: `⌘K`) or click the search field or magnifier at the top. Kasmin finds **people** (also by e-mail address), **events**
and **invoices** (by number, payment reference or paying person).

### View the portal of a person

On the page of a person: **View the portal of this person** (administrators only, because health forms are visible too). The portal opens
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

Example *Ferienlager Waldwiese 2027*, 120 participants:

```text
 Invoiced                                40,800.00
 Costs (booked for the event)            27,600.00
   – Accommodation                       18,000.00   (down payment of 2026, moved)
   – Catering                             9,600.00
 Result                                  13,200.00
 Costs per participant (120)                230.00
```

Costs without an event count for none. Without accounting the section shows only the income.

### Work with lists and forms

- **Lists remember** search, filters and sorting for the session. Active filters are shown as chips above the list.
- **Fields are checked as soon as you leave them:** what cannot be right is red, with a sentence that says what belongs there. The message goes while you
  correct it. Values from before that you do not change are left alone.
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

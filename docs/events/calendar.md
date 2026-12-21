# Recurring dates and calendar

## What is it for?

Some events come back again and again: the training every week, the rehearsal every Thursday, the open evening on the first Tuesday of
the month. Instead of creating every date by hand, you **repeat** the first one. Kasmin also publishes your public events as a
**calendar to subscribe to** and as a **list of dates** for the website of the club.

## When do I use it, when something else?

- **The same event several times in a season** (weekly training, rehearsals): repeat it, as described here.
- **The same event every year** (general assembly, holiday camp): a series with a template ([Templates and copying](templates.md)). Both
  work together: create the first evening from the template, then repeat it.
- **Registration for one date only?** Every date is an event of its own: registrations, waitlist, invoices and lists apply per date.

## Example

Sportverein Beispieltal has the youth training, Mondays and Thursdays 18:00–19:30, from 11 January to 28 February 2027. The coach
creates the first training and repeats it: **Every … weeks**, interval 1, Monday and Thursday, last day 28 February. The dialog shows the dates
before anything is created. On 15 February the training is off: the coach cancels only that date.

## How to

### Repeat an event

1. Create the first date as an ordinary event, with roles, prices and everything else.
2. In the event choose **Copy as further dates**. Choose the **Repeats** rule:

   | Repeats | Choice | Example |
   |---|---|---|
   | **Every … days** | the interval | every 3 days |
   | **Every … weeks** | interval and weekdays | every week on Monday and Thursday |
   | **Every … months** | a weekday (the first, second, … **last**) or a day of the month | every first Tuesday; every month on the 15th |

3. **Ends**: **on a day** (*Last day*) or **after a number of dates** (counting the first). The dialog shows the dates.
4. Confirm. The first date is always the event itself; at most 200 dates and 5 years ahead.

Every further date is a **copy** with roles, prices, payment plan, questions and documents; all dates (registration opens, closes) move by
the same days, the time stays (19:00 is 19:00 in winter and in summer). People, registrations, invoices and bookings are never copied. A
day of the month that does not exist (the 31st in April) is left out. The status of a new date is the status of the event, but never earlier than its dates allow.

### Change or cancel one date

Every date is an event of its own: what you change in its form applies to it only.

1. **Move:** change *Start* and *End*. The page of the dates shows *moved from 2/2*.
2. **Cancel:** **More actions → Cancel this date** ([Cancel an event](events.md#cancel-an-event)). The other dates take place.
3. **Change the following dates too:** instead of *Save* choose **Save for other dates**. Kasmin asks **Also for the following dates?**; with
   *Yes* they get what you changed (e.g. the place; dates such as *Registration closes* move with the day). Cancelled and finished dates stay as
   they are; the message names which and why.

Changing roles, prices and the payment plan for many dates at once is possible only through REST and MCP ([REST API](../api/rest.md)).

### Change the rule from a day

1. *Events → Events →* a date → tab **Recurring dates**, **Change the rule**.
2. Choose **From** a day and the new rule (extend, end earlier, another pattern).
3. The dialog shows **New**, **Removed** and **Kept** before anything happens. Dates that no longer fit are removed while nobody is registered and no
   invoice or booking names them; otherwise they stay so that you cancel them by hand. Days without a date get one, copied from the last one before.

If you no longer want to keep the dates together: **Make single events**. They stay as they are.

### Enter the organiser

1. In the event, tab *Edit*, **More details → Organiser**.
2. The person appears in the list of events (column *Organiser*), on the public page, in the list of dates, in the calendar and on the
   attendance list. Publicly only the name appears; e-mail and phone belong in *Contact*.

Administrators and roles with *Events: edit* for everything enter any person. Whoever has the role with **May create own events** is
always entered themselves and can edit only their own events.

### Let members create their own events

1. *Administration → Roles*: the standard role **Event organiser** (or one of your own) has **May create own events** set.
2. *People → (person) → Roles*: give the role to the people, e.g. the leaders of the evening circles.
3. They create events with **Create event** or **Copy**, see and edit only these, and can repeat them and, as long as nobody is registered, delete them.
   Invoices, health data, templates and series stay closed to them.

More: [Roles and permissions](../administration/roles.md#create-own-events-delegation).

### Subscribe to the calendar

A **calendar feed** (iCal) is an address that phone, Outlook, Google Calendar or Thunderbird subscribe to: the dates appear and update by
themselves (Google needs up to a day).

1. *Events → Calendar and website*: there are the addresses for all public events and for every series.
2. Copy the address into the calendar program (*Add calendar by URL*).

The feed shows events **with a public page** (no drafts, no archived ones; cancelled ones are marked) with title, place, organiser,
description and link; events that ended more than 90 days ago drop out. The times are right in every time zone: 19:00 in Vienna is
18:00 in London. A moved date moves in the calendar, nothing appears twice. There is no personal calendar address with your own registrations.

### Show the list of dates on the website

1. *Events → Calendar and website*: copy the code for the list (all events or one series).
2. Paste it into your website:

   ```html
   <iframe src="https://verein.example.org/calendar?series=3&embed=1" style="width:100%;height:700px;border:0"></iframe>
   ```

3. The list shows the coming events by month, with *Registration open*; cancelled ones are struck through. The address `…/calendar` shows the same
   page without a frame. Any website may embed it; nothing has to be set up ([Embedding](templates.md#embed-pages-on-a-website)).

## Typical mistakes

- **The last date is missing.** More than 200 dates or 5 years are not possible: copy the last date and repeat the copy.
- **A date did not change.** It is cancelled, over or belongs to someone else; the message names it.
- **An event is missing from the calendar.** It has no *Public page* or is a draft.
- **A day of the month is missing.** The 31st is left out in shorter months.

## Related topics

- [Create an event](events.md)
- [Templates and copying](templates.md)
- [Roles and permissions](../administration/roles.md)
- [Lists and event folder](lists.md#print-an-attendance-list-to-sign)

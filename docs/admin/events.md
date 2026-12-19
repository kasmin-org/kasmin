# Events, registration and waitlist

Questions when registering, public forms and guests: [Registration](registration.md). Lists: [Lists](lists.md).

Templates, dates and public pages: [Event planning](event-planning.md). Recurring dates, the organiser, calendar
feeds and the list of dates for the website: [Recurring dates, calendars and organisers](calendar.md).

## Event series and events

Events of the same kind form a **series** (e.g. the camp series, the alumni-event series). While the accounting and cost
centres are used, a series books on a **cost centre** (field *Cost centre* of the series; a new series suggests a new cost
centre with its name) – every event of the series books on it, an event has none of its own; see
[Accounting → A cost centre per event series](accounting.md#a-cost-centre-per-event-series). An event that bookings, expense
claims or supplier invoices name cannot be deleted – archive it instead. An event has dates,
place, meeting point, a status (draft → announced → registration open → registration closed → running → finished
→ archived) and one or more **participant roles** with free names – e.g. child, junior counsellor, team, guest, or vision
seekers and supporters; see [Participant roles](participant-roles.md) for their kinds, templates and what depends on them. Per role:

- **Places** (empty = unlimited) and **reserve places**
- **Minimum and maximum age** – calculated at the start of the event, or at a different reference date
- **Who registers**: legal guardians, the person itself, or only the team (while *Use children and legal guardians* is off:
  the person itself or only the team)

Registrations are **binding immediately** by default; switch this off to treat registrations as requests that the
team confirms.

### The pages of an event

Every event has four tabs at the top: **Registrations** · **Edit** · **Schedule** · **Groups, rooms, duties** (and *Recurring
dates* for a date of a recurrence). The list of events opens the registrations with **Registrations** in each row; the
dashboard links them too.

- **Registrations**: the list of registrations (register somebody, offer a place, change the status, bus, answers) and the
  waiting list in its order – no longer at the bottom of the form.
- **Edit**: the form in tabs – *General*, *Roles & places*, *Prices & instalments*. Under *General*
  the section **More details** (address, map, return, contact, deadlines, reminders, safety sheet) is collapsed; a saved role
  is collapsed with its summary (*Child · 20 places · 8–13 years · 420,00 €*) and opens with a click. A field with an error
  opens its tab.
- *Cancel the event*, *Take place after all* and *Delete* are under **More actions** at the top right, not as red buttons.
- A form that is not saved yet is kept as a **draft in this browser**: after a lost session or a closed tab, the page offers
  *Restore* or *Discard* ([details](../operations/admin-forms.md#drafts-in-the-browser)). The same for mailings.

### Cancelling an event

*Cancel the event* (under *More actions*) on the page of an event sets the status *Cancelled* and sends the people registered (also on the
waitlist or with an open offer) the message *Event cancelled*. The dialog names the consequences with the real numbers –
e.g. the button *Yes, cancel the event and send 38 e-mails* – and only becomes active once the word **cancel** is typed.
Details, the deposits and the API: [Calendar → Cancelling an event](calendar.md#cancelling-an-event).

## Travel by bus

In the event, *Travel by bus*: switch on **A bus is booked for this event** and enter the **seats** (without the driver).

- **Everybody travels by bus** unless set otherwise: everybody who takes part (registered, confirmed) needs a seat. People on the
  waitlist and cancelled registrations do not count.
- The participants of the event and the dashboard show how full the bus is, e.g. *Bus: 48 of 50 seats taken, 2 free. By car: 6.* When
  more people are on the bus than it has seats, the line turns red (**overbooked**) and names how many are too many and how many adults
  are still on the bus. Administrators, the board and the leaders of the event see it.
- **Adults** – when the bus is too small, set adults to **Travels by car**: in the menu of a row, or tick several rows and choose
  *Travel by car* under *Actions for … registrations*. The number on the bus goes down at once.
- **Children** – a child normally takes the bus. If the legal guardians bring it themselves, e.g. because the camp is on the way to their
  holidays, set the child to *Travels by car* in the same way. The column *Travel* then shows *Car (brought)*, and the seat is free.
- *Travels by bus* puts somebody back on the bus.
- **Lists** (*Events → Lists*): the *Bus list* holds exactly the people on the bus, with boxes to tick for the outward and return
  journey. *Travel by car* lists everybody else: adults with their phone number, children with the legal guardian who brings them and
  that person's phone number – so the team knows at the meeting point who is not missing, and at the camp who still arrives.
- The API returns and accepts `travel` (`bus` or `car`) on a participation.

If no bus is booked, nothing of this is shown.

## Flat rates

The tab **Flat rates** of an event holds its flat rates – e.g. mileage per km, an extra night, meals per day – with the
expense account and cost centre they are booked on. Who may edit the event and the finance roles assign a rate to a person
with a quantity; that makes an expense claim, paid out like every other. The list can be copied from the latest event of the
same series, and copying an event copies it too. See [Expense claims](expenses.md#4-flat-rates-of-an-event).

## Groups, rooms and duties

In the event, **Groups, rooms, duties** (tab at the top) divides the people who take part – as often as needed: e.g. one division
*Groups* with five groups, one *Rooms* with the rooms of the house, one *Kitchen duty* with a shift per day.

1. **New division**: choose the kind, a name, how many groups or rooms, and optionally the places in each (for rooms: the beds). Choose
   who is divided (by default the roles of the kinds participant and care for groups, participants for rooms and duties) and what
   the proposal looks at:
   - *Mix the ages* and *Mix the genders* – for groups and duties: every group gets younger and older children, and about the same share
     of each gender.
   - *Separate the genders* – for rooms: nobody shares a room with another gender. Rooms put similar ages together.
   - *Siblings* apart (usual for groups), together (usual for rooms) or as it comes. Siblings are everybody of the same
     [family](families.md), i.e. children of the same legal guardian. While *Use children and legal guardians* is off, this
     option is not offered.
   - Junior counsellors and team members are spread first: one in every group before a second one.
2. **Propose for those without a place** fills the groups. Sizes are kept equal, and the places of a room are never exceeded – who does
   not fit stays under *Not placed yet*.
3. **Change by hand**: every person has a selection to move to another group or room. Rename a group, add a note (e.g. who leads it) or
   change its places directly in its box. *One more* adds a group; an empty one can be removed.
4. Late registrations appear under *Not placed yet*; the proposal places only them and **never moves people who already have a place**.
   *Start again* takes everybody out and proposes anew. People who cancel drop out by themselves.
5. Yellow notes show what to check: people without a place, a room with more people than places, a mixed room, siblings together where
   they should be apart.
6. **Print the lists** (or *Events → Lists → Groups, rooms, duties*): every division with its groups and people as PDF, XLSX or CSV.

The proposal uses the gender and the date of birth of the person; people without a gender are placed without looking at it.
Leaders of the event can divide; other roles with access to the event see the result.

## Waitlist

When the bookable places of a role are taken, further registrations go to the **waitlist**, ordered by
registration date. Legal guardians see the position and the total length in the portal ("position 3 of 9").
When someone cancels, everyone behind moves up.

**Who waits comes first.** As long as somebody waits for a role, every new registration goes behind, also while places are free: the
free places go to who waits, as an offer. Only the team gives a free place at once (*Register a person*, REST, MCP); the form says
how many people wait already. The public page, the portal, public forms, the list of dates and the API all say the same:
*New registrations go to the waitlist*.

```
 20 places, 20 registered, Kim and Lou wait
   Ada cancels ──► 1 place free ──► offer to Kim
   Max registers now ──► position 2 on the waitlist (behind Lou), not the free place
   Kim declines ──► offer to Lou, then Max
```

**New registrations go to the waitlist** (tick of the role, off): nobody gets a place directly, also while places are free. The team
gives the places – e.g. first to the people of last year, then to the waitlist. It also works for a role without a limit of places.

- **Order**: per role, criteria one after the other – priority, took part last time, number of events so far. The registration date
  always decides in the end. The portal shows the rule, but never the reasons of others.
- **Priority** flags (sibling, social reasons, other) are set by the team; a sibling that takes part counts automatically (somebody of
  the same family, not if it registered itself; not while *Use children and legal guardians* is off). Flags and notes are internal.
- *Events → Waitlist* shows the order with its reason and open offers with their deadlines. The team can offer a place (out of turn
  only with a reason), assign a reserve place, set priority, or **skip** somebody with a reason: the position stays, but there are no
  offers until this is taken back.
- Free places are also offered after the registration is closed.

**Reserve places** are not given out by the system: the waitlist starts earlier (bookable places = places −
reserve places). Only the team assigns a reserve place to someone on the waitlist, with an internal reason
(e.g. special needs). The waitlist order of the others is not affected, and the portal does not show reserve places.

Free reserve places can be **released** to the waitlist there, with a reason. With *Reserve places: remind on*, all administrators get
a mail on that day if reserve places are still free; *Release automatically* is off by default.

## Offering places

A place can be **offered** to somebody until a day: to the next on the waitlist, or out of turn with a reason. The legal guardians
(or the person itself) get a mail and accept or decline in the portal; until then the place is taken. After the day the offer ends
and the place is free again.

- **One person:** *Registrations → Offer a place*, or *Offer a place* in the menu of a row of the waitlist.
- **Several people:** select them in *People* (or in the registrations of an event), then *Actions for … people → Offer a place*: choose
  the event, the role, the last day and the reason. Before anything is sent, the dialog shows **who gets an offer, who is left out
  and why, and how many places are free**. Nobody gets two offers: left out is who is registered already, has an open offer, declined
  or cancelled before, or whose age does not fit the role.
- **Never more offers than free places** – unless you tick that there may be more. If all of them accept, more people are registered
  than there are places.
- Afterwards Kasmin says how many places were offered, who was left out and who has no e-mail address: tell them yourself.
- Places can be offered for events that are announced, open, closed or running, not for drafts.

Example: choosing junior counsellors for the camp from 1 August 2027.

```
 People ─► Filter: Age on 01.08.2027 from 14 to 15 · Participations: series Holiday camp, as a participant, at least 2
        ─► column "Participations" on, sort by it ─► the board chooses 5 of 9 people
        ─► Actions for 5 people ─► Offer a place: Holiday camp 2027, Junior counsellor, until 15.01.2027, "Board 12.12."
           4 places are free.  5 people get an offer: …      → deselect one, or tick "5 offers although only 4 places are free"
```

## Portal for legal guardians

> Step by step for legal guardians: [Portal → Registrations](../portal/registrations.md) and [Children](../portal/children.md).

Legal guardians sign up with the public form *Sign-up (family account)* – while it is switched on
([Registration](registration.md#public-forms)) – and are logged in after confirming their address. In the portal they
add children, see the open events that match the child's age, register (or join the waitlist) and cancel. A child added
in the portal gets the address of the legal guardian who adds it, and this legal guardian – its only one – pays for it; the
address can be changed on the child's page, the legal guardian only by the administration (see
[Children and their legal guardian](families.md)). While *Use children and legal guardians* is off, the portal has no
children: everybody registers itself.

## Example: the general meeting

The general meeting of an association is an **ordinary event** – Kasmin has no module of its own for it:

1. **Series with a template** (once): an [event series](#event-series-and-events) *General meeting* and a
   [template](event-planning.md#templates-and-copies) in it with a role for the members (e.g. *Member*, kind *participant*, registered by
   the person itself, price 0) and a registration form with the question **"I authorise … to vote for me"** (text, optional), marked for the
   **Attendance list** under *Used in lists*. The installation template *Club without children* already has a template
   *General meeting*. Every year *Create event → From a template …* makes the meeting of that year with role, form and settings.
2. **Invitation**: a [mailing](mail.md) to a group – e.g. a group by rules *Membership: ordinary member* – with the link to the
   public page of the meeting, where members register (and give a proxy). Members without e-mail get the invitation by letter.
3. **Proxies**: the answers are in the registration; the list *Answers* and the attendance list show them.
4. **At the meeting**: the [attendance list to sign](lists.md#attendance-list-to-sign) as PDF – optionally one part per group,
   with the members who did not register and a few empty rows. The members sign when they arrive.

```
 template "General meeting"  ──From a template──▶  General meeting 2027 (series General meeting)
   role Member, price 0                            │
   question "I authorise …" (Attendance list)      ├─ mailing to "ordinary members" → registrations with proxy
                                                   └─ Lists → Attendance list (to sign) → PDF, signed on the day
```

The same works for every event with a list to sign, also the holiday camp (e.g. with the column *Legal guardians*, who sign
when they bring their children).

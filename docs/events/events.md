# Events, registration and waitlist

Questions when registering, public forms and guests: [Registration](registration.md). Lists: [Lists](lists.md).

Templates, dates and public pages: [Event planning](templates.md). Recurring dates, the organiser, calendar
feeds and the list of dates for the website: [Recurring dates, calendars and organisers](calendar.md).

## Event series and events

Events of the same kind form a **series** (e.g. the camp series, the alumni-event series). While the accounting and cost
centres are used, a series books on a **cost centre** (field *Cost centre* of the series; a new series suggests a new cost
centre with its name) – every event of the series books on it, an event has none of its own; see
[Accounting → A cost centre per event series](../accounting/chart-of-accounts.md#a-cost-centre-per-event-series). An event that bookings, expense
claims or supplier invoices name cannot be deleted – archive it instead. An event has dates,
place, a status (draft → announced → registration open → registration closed → running → finished
→ archived) and one or more **participant roles** with free names – e.g. child, junior counsellor, team, guest, or vision
seekers and supporters; see [Participant roles](events.md) for their kinds, templates and what depends on them. Per role:

- **Places** (empty = unlimited) and **reserve places**
- **Minimum and maximum age** – calculated at the start of the event, or at a different reference date
- **Who registers**: legal guardians, the person itself, or only the team (while *Use children and legal guardians* is off:
  the person itself or only the team)

A registration is always **binding**: who gets a place is registered. Where the team decides who takes part, tick
[*New registrations go to the waitlist*](#waitlist) in the role and offer the places from there.

### The pages of an event

Every event has five tabs at the top: **Registrations** · **Edit** · **Schedule** · **Groups, rooms, duties** · **Lists** (and
*Recurring dates* for a date of a recurrence). In the list of events, **Registrations** and **Lists** in each row open the two used
most; the dashboard links them too. You see only the tabs you have the right for.

- **Registrations**: the list of registrations (register somebody, offer a place, change the status, bus, answers; by hand only *Registered*, *Confirmed*, *Attended* and *No-show* – the waitlist, offers and cancellations have actions of their own) and the
  waiting list in its order – no longer at the bottom of the form.
- **Edit**: the form in tabs – *General*, *Roles and places*, *Prices and instalments* – shows what every event needs. Under *General*
  the section **More details** (address, contact, organiser, image, documents, deadlines) is collapsed; a saved role or instalment
  is collapsed with its summary (*Child · 20 places · 8–13 years · 420,00 €*) and opens with a click. A field with an error
  opens its tab. An event without a role takes no registrations, e.g. a general assembly.
- **Add more functions** at the end of a tab shows what only some events need: the **bus**; the **sibling discount** (with children),
  the **member discount** (with roles and membership types) and the **cancellation** fee and terms. What is filled in is always shown, also
  in copies and events from templates. *Remove* empties it – after a question, if something is entered – and takes effect once you save.
  The member discount belongs to the roles: who may change only the prices (e.g. the treasurer) sees it, but cannot change it.
- *Cancel the event*, *Take place after all* and *Delete* are under **More actions** at the top right, not as red buttons.
- A form that is not saved yet is kept as a **draft in this browser**: after a lost session or a closed tab, the page offers
  *Restore* or *Discard* ([details](../administration/dashboard.md#drafts-in-the-browser)). The same for mailings.

### Cancelling an event

*Cancel the event* (under *More actions*) on the page of an event sets the status *Cancelled* and sends the people registered (also on the
waitlist or with an open offer) the message *Event cancelled*. The dialog names the consequences with the real numbers –
e.g. the button *Yes, cancel the event and send 38 e-mails* – and only becomes active once the word **cancel** is typed.
Details, the deposits and the API: [Calendar → Cancelling an event](calendar.md#cancelling-an-event).

## Bus

If a bus is booked for the event, enter the **seats on the bus** in its form (without the driver).

- **Everybody takes the bus** until somebody is unticked: whoever takes part (registered, confirmed) has a seat. People on the waitlist
  and cancelled registrations do not count.
- **Who comes another way**: take away the tick **Takes the bus** in the list of registrations; it counts for both journeys together.
  For several at once, tick the rows and choose *Does not take the bus* under *Actions for … registrations*.
- Above the list and on the dashboard you see how full the bus is: *Bus: 48 of 50 seats taken, 2 free. Not on the bus: 6.* With more
  people than seats it says *Bus overbooked* and how many are too many.
- **Lists** (tab *Lists* of the event): the *Bus list* has boxes to tick for the outward and the return journey. *Not on the bus* shows everybody
  else with a phone number, for children that of the legal guardian – so the team knows whom it need not wait for.
- REST and MCP: `bus_seats` of the event and `bus` (`true` or `false`) of the participation.

If no bus is booked, nothing of this is shown.

## Groups, rooms and duties

In the event, **Groups, rooms, duties** (tab at the top) divides the people who take part – as often as needed: e.g. one division
*Groups* with five groups, one *Rooms* with the rooms of the house, one *Kitchen duty* with a shift per day.

1. **New division**: choose the kind, a name, how many groups or rooms, and optionally the places in each (for rooms: the beds). Choose
   who is divided (by default the roles that legal guardians register for; in an event for adults the participants) and what
   the proposal looks at:
   - *Mix the ages* and *Mix the genders* – for groups and duties: every group gets younger and older children, and about the same share
     of each gender.
   - *Separate the genders* – for rooms: nobody shares a room with another gender. Rooms put similar ages together.
   - *Siblings* apart (usual for groups), together (usual for rooms) or as it comes. Siblings are everybody of the same
     [family](../people/families.md), i.e. children of the same legal guardian. While *Use children and legal guardians* is off, this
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
6. **Print the lists** (or the list *Groups, rooms, duties* in the tab *Lists*): every division with its groups and people as PDF, XLSX or CSV.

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
gives the places – e.g. first to the people of last year, then to the waitlist. It also works for a role without a limit of places. The
automation *Offer free places to the waitlist* proposes such places as long as it needs an approval; run automatically, it leaves these
roles out.

- **Order**: first who has priority, then the date of the registration – the same for every role and for the waitlists of groups. The
  portal shows the rule, but never the reasons.
- **Priority** is a tick with a reason in your own words, set by the team (*Priority* in the menu of a row), e.g. "lives in the
  village". The reason is internal; the audit log only says that it changed.
- **Siblings**: Kasmin shows when a brother or sister of somebody waiting has a place (the same legal guardian, not if it registered
  itself). That alone changes nothing: whether it means priority is for the team to decide.
- *Events → Waitlist* shows the order with its reason and open offers with their deadlines. The team can offer a place (out of turn
  only with a reason), assign a reserve place, or set priority.
- Free places are also offered after the registration is closed.

**Reserve places** are not given out by the system: the waitlist starts earlier (bookable places = places −
reserve places). Only the team assigns a reserve place to someone on the waitlist, with an internal reason
(e.g. the child of somebody in the team). The waitlist order of the others is not affected, and the portal does not show reserve places.

Free reserve places can be **released** to the waitlist there, with a reason.

## Offering places

A place can be **offered** to somebody until a day: to the next on the waitlist, or out of turn with a reason. The legal guardians
(or the person itself) get a mail and accept or decline in the portal; until then the place is taken. After the day the offer ends
and the place is free again. The reason is only for the team and the audit log, never in the mail – please no health data. The same
goes for the reason of a reserve place.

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
[Children and their legal guardian](../people/families.md)). While *Use children and legal guardians* is off, the portal has no
children: everybody registers itself.

## Example: the general meeting

The general meeting of an association is an **ordinary event** – Kasmin has no module of its own for it:

1. **Series with a template** (once): an [event series](#event-series-and-events) *General meeting* and a
   [template](templates.md#templates-and-copies) in it with a role for the members (e.g. *Member*, kind *participant*, registered by
   the person itself, price 0) and a registration form with the question **"I authorise … to vote for me"** (text, optional).
   The installation template *Club without children* already has a template
   *General meeting*. Every year *Create event → From a template …* makes the meeting of that year with role, form and settings.
2. **Invitation**: a [mailing](../communication/mail.md) to a group – e.g. a group by rules *Membership: ordinary member* – with the link to the
   public page of the meeting, where members register (and give a proxy). Members without e-mail get the invitation by letter.
3. **Proxies**: the answers are in the registration; the list *Answers* shows them, and the attendance list when you choose the question as a column.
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

## Participant roles

*Events → edit event → Roles, places and age limits.* Everybody who takes part in an event takes part **in a role**. A role
has a **free name** – *Child*, *Vision seeker*, *Supporter*, *Rider*, *On foot*, *Kitchen* –, and an event has as many roles as
it needs, each with its own price, places and age limits.

```
Event "Vision quest 2027"
 ├─ Vision seekers   participant · registers itself · 18+ · 450.00 · 12 places · member discount 20.00
 ├─ Supporters       team        · registers itself · 18+ · 200.00 ·  6 places
 └─ Team             team        · only the team    ·       0.00
```

### What a role has

| Field | Meaning |
|---|---|
| **Name** | free, at most 100 characters, unique within the event (regardless of upper and lower case). Shown in the portal, on the public page, in lists, mails (`{{ registration.role }}`), invoices and the API. |
| **Kind of role** | *Participant* or *Team* – what Kasmin does with the role, see below. |
| **Places**, **reserve places** | empty = unlimited; the waitlist starts when the bookable places (places − reserve places) are taken. |
| **New registrations go to the waitlist** | nobody gets a place directly, the team gives the places ([Waitlist](#waitlist)). |
| **Minimum and maximum age** | at the start of the event or at its reference date. |
| **Registered by** | *legal guardians* (children), *the person* (adults register themselves) or *team only*. While *Use children and legal guardians* is off, only *the person* and *team only*. The kind proposes it: participants are registered by their legal guardians (without children: by themselves), people of the team only by the team. REST and MCP use the same when `registered_by` is not given. |
| **Price**, **member discount** | the price of the role ([Invoices](../money/invoices.md)); the member discount is for members, not for who is a member only for the duration of an event ([Invoices → Member discount](../money/invoices.md#member-discount)). |
| **Questions** | the form with the questions at the registration, per role. |
| **Membership for the duration** | who is no member on the first day becomes a member of this type for the duration of the event ([Membership for the duration of an event](../people/memberships.md)). |

The order of the roles in the form is the order everywhere (drag the roles to change it). A role that has registrations
cannot be removed – the delete button is not shown, and the API refuses it.

### The kinds: what depends on them

The **kind** decides, whatever the name of the role. Junior counsellors, for example, are *Team*:

| | Participant | Team |
|---|:-:|:-:|
| Access to the event with a role for *own events only* ([Roles](../administration/roles.md)) | – | ✓ |
| Spread first in divisions (one per group before a second one) | – | ✓ |
| Statistics: the default *All roles of the kind participant* | ✓ | – |

Further properties of a role decide the rest:

- **Sibling discount** and who is divided by default into groups, rooms and duties – *Registered by*: whom legal guardians register,
  children and e.g. junior counsellors. In an event for adults the participants are divided.
- **Who pays** – *Registered by*: who is registered by legal guardians and is a minor is paid for by its legal guardian;
  everybody else pays itself ([Children and their legal guardian](../people/families.md)).
- **Waitlist**, **reserve places**, **questions** and **prices by age or date** belong to one role
  of the event, chosen by its name.

### The same role across a series

Every role has an **internal key** that is never shown. Copies of an event and event templates keep it, so Kasmin knows that *Vision seekers* of 2028 is the role *Vision seekers* of 2027 – even after it was renamed:

```
Vision quest 2027             copy / template            Vision quest 2028
  Vision seekers  ─────────── same role ───────────────▶   Vision seekers (renamed to "Seekers": still the same role)
  Supporters      ─────────── same role ───────────────▶   Supporters
```

This is what the group rule *Past events* (in a role) and own automations (*roles*) use.
A **new** role takes the key of a role with the **same name** in another event or template – or of a usual role (*Child*,
*Team*, …) – so roles of the same name are the same role, also when they were added by hand.

Where a role is chosen for all events (automations, groups by rules), the choice lists every role Kasmin knows: the usual roles (*Child*, *Junior counsellor*, *Team*, *Guest*)
and the roles of all events and event templates, each once with its newest name.

### Portal and public pages

- The portal offers **every role that fits** (age and who registers): when two roles of an event fit, both appear, each with
  its name – e.g. *Vision quest 2027 · Vision seekers* and *Vision quest 2027 · Supporters*. The registration page names the
  role.
- **One role per event**: who registers in the portal or in a public form takes one role of an event. A
  second registration of the same person in another role is refused (*This person is already registered for this event.*) as
  long as the first is not cancelled – no second place, invoice line or membership fee. The team can register somebody in a
  second role on purpose (*Register* in the list of participants, REST/MCP).
- The public page of an event lists the roles that can register (not *team only*) with name, ages and price.
- A public form of the kind *Event* registers in one role of its event (chosen in the form).

### REST API and MCP

- An event (`GET /events/{id}`, `GET /event-templates`) lists its roles with `id`, `name`, `kind` (`participant`, `team`), `capacity`, `reserve_places`, `occupied`, `bookable_left`, `waitlist`, `min_age`, `max_age`, `price`,
  `member_discount`, `member_discount_percent`, `registered_by`, `waitlist_first`, `direct_left`,
  `registration_form` and `event_membership_type`.
- `POST /events` and `PATCH /events/{id}` take `roles` as in the form: an item with `id` changes that role (also its name), an
  item with `name` changes the role of that name or adds it; roles that are not listed are removed (422 if they have
registrations). Two roles of one name, an unknown `id` or a new role without a name
  answer 422.
- Everywhere else a role is given by its **id or exact name** within the event – `role` of registrations, offers, released
  reserve places, prices (`prices.*.role`, also a role of the same request), lists, divisions (`options.roles`) and the
  statistics (there also `participants` and `all`). Participations, prices, divisions, public forms and the dashboard
  answer with `role` (the name) and `role_id`.
- Automations (`trigger_config.roles`, `config.target.roles`) and groups (`filter.roles` of a
  group of an event – there the roles of its event –, the rule `events`) take roles by their exact name and answer with
names.
- MCP: the same fields in `create_event`, `update_event`, `register_participant`, `offer_places`, `release_reserve_places`,
  `list_participants`, `get_event_list`, `create_division`, `get_statistics` and
  `get_age_group_members`.
- Webhooks (`participation.*`) name the role by its name as well.

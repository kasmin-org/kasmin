# Create an event

## What is it for?

An event is anything people register for or that you want to show in the calendar: a holiday camp, a course, a tournament, a
summer party, a general assembly. You set the date, the place, the **roles** (who can take part, at what price and with how
many places) and the deadlines. Kasmin takes the registrations and keeps the waitlist.

## When do I use it, when something else?

- **Once, or the same every year?** Create the event. If it comes back every year, save the first one as a template
  ([Templates and copying](templates.md)).
- **The same event every week or every month?** Create the first date and repeat it
  ([Recurring dates](calendar.md#repeat-an-event)).
- **Just a date in the calendar, no registration?** Create the event without a role: without a role there is no
  registration.
- **Events of the same kind** (all holiday camps, all alumni meetings) belong in one **series**. With the accounting, every
  series books on a cost centre of its own
  ([A cost centre per event series](../accounting/chart-of-accounts.md#a-cost-centre-per-event-series)).

## Example

Ferienlager Waldwiese creates the camp 2027, from 31 July to 7 August, in the series *Ferienlager*. It has three roles:

| Role | Kind | Places | Age | Price | Registered by |
|---|---|---|---|---|---|
| Child | Participant | 120 | 8–13 | €340.00 | Legal guardians |
| Junior counsellor | Team | 5 | 14–15 | €270.00 | Legal guardians |
| Team | Team | unlimited | from 16 | €0.00 | Team only |

Registration opens on 1 March and closes on 15 May. A bus with 50 seats takes the group there.

## How to

### Create an event

1. *Events → Events*: choose **Create event**, then **Start empty**. (**From a template …** and **Use an existing event as the
   template …** are described in [Templates and copying](templates.md).)
2. Tab **General**: title, **Series**, **Start**, **End**, **Location**, **Registration opens on** (without the tick you open it
   yourself with the status), **Registration closes** (with the start of the event, or at another time). With the tick **Public page** the event gets a page that
   everybody with the link can open ([Public page](templates.md#embed-pages-on-a-website)).
3. Section **More details** (collapsed): address, contact, **Organiser**, image, documents, **Answers can be changed until**,
   **Reference date for ages**. Who may enter the person is explained under [The organiser](calendar.md#enter-the-organiser).
4. Tab **Roles and places**: **Add role** (see below).
5. Tab **Prices and instalments**: payment plan, discounts, cancellation fee and cancellation terms. This is described in
   [Invoices](../money/invoices.md#set-prices-and-instalments-of-an-event).
6. **Save**.

A new event is a **draft**: nobody sees it. The status then follows the dates: *Registration opens* makes it **Registration
open**, *Registration closes* **Registration closed**, the start **Running**, the end **Finished** ([Status by date](templates.md#understand-the-status-by-date)).
You set **Announced** and **Archived** yourself. An event that bookings, expense claims or supplier invoices name cannot be deleted –
archive it.

*Add more functions* at the end of a tab shows what only some events need: **Bus**, **Sibling discount**, **Member discount**,
**Membership for the duration of the event**, **Cancellation** and **Prices by age or registration date**. What is filled in stays
visible. **Remove** empties the function when you save.

### Set up roles

Everybody who takes part does so **in a role**. The name is free (*Child*, *Guest*, *Kitchen*, *Rider*) and may be used once
within the event. Tab *Roles and places* → **Add role**:

| Field | Meaning |
|---|---|
| **Name** | shown in the portal, in lists, mails and on invoices |
| **Kind of role** | **Participant** or **Team**. Team: whoever is entered so may open the event even with a role for “own events only” ([Roles](../administration/roles.md#good-to-know)) and is spread first in divisions |
| **Places** | empty = unlimited |
| **Reserve places** | are not given out; the waitlist starts earlier ([Reserve places](registration.md#assign-reserve-places)) |
| **Minimum age**, **Maximum age** | counted at the start of the event or at the **Reference date for ages** |
| **Registered by** | **Legal guardians**, **The person** or **Team only**. Proposed: participants are registered by their legal guardians, team people only by the team. Without children there are only *The person* and *Team only* |
| **Price** | the price of the role |
| **Questions when registering** | a form with questions ([Forms](forms.md#use-questions-of-an-event)) |
| **New registrations go to the waitlist** | nobody gets a place directly; the team gives them out ([Waitlist](registration.md#keep-the-waitlist)) |

A role with registrations cannot be deleted. A registration is always **binding**: whoever gets a place is registered. If the team
should choose, tick *New registrations go to the waitlist* at the role.

Whoever registers in the portal chooses a fitting role (age and *Registered by* have to match). In one event a person has one role: a
second registration of the same person is refused as long as the first is not cancelled. The team can deliberately register somebody in a second role.

### Know the pages of an event

Tabs at the top of every event (you see only those you may use):

- **Registrations**: who is registered, the waitlist, offers of places ([Registration and waitlist](registration.md)).
- **Edit**: the form above.
- **Schedule**: the dates of the event and the automations before and after it.
- **Groups, rooms, duties**: the division (below).
- **Lists**: participant lists, bus, event folder ([Lists and event folder](lists.md)).
- **Recurring dates**: only for a date of a recurrence.

In the list of events, **Registrations** and **Lists** open straight from the row. *Cancel the event*, *Take place after all* and *Delete*
are at the top right under **More actions**.

### Plan the bus

1. Tab *General* → **Add more functions → Bus**: enter the **Seats on the bus** (without the driver).
2. At first everybody who has a place (registered, confirmed) takes the bus. Whoever comes another way: untick **Takes the bus** in
   the list of registrations. For several at once: tick the rows, **Change N**, tick *Bus*.
3. Above the list it says how full the bus is: *Bus: 48 of 50 seats taken, 2 free. Not on the bus: 6.* If it is too many, it says
   *Bus overbooked*.
4. The tab *Lists* has the **Bus list** (to tick off outward and return trip) and **Not on the bus** (with phone numbers).

Without a bus nothing of this appears anywhere.

### Divide people into groups, rooms and duties

Tab **Groups, rooms, duties**: Kasmin proposes who goes into which group, room or duty.

1. **New division**: kind (*Groups*, *Rooms*, *Duty*), name, **How many** and, if you like, **Places in each** (for rooms the beds). Under **Who is
   divided** are the roles.
2. Choose what the proposal looks at: **Mix the ages**, **Mix the genders** (groups), **Separate the genders (rooms)** and for
   siblings *apart*, *together* or *as it comes*. Team people are spread first, one per group.
3. **Propose for those without a place** fills the groups. Whoever does not fit stays under *Not placed yet*.
4. Change by hand: every person has a choice to move to another group. In the box of a group you change the name, a **Note**
   (e.g. who leads it) and the places. **One more** adds a group.
5. Late registrations are placed by the proposal; whoever has a place is **never moved**. **Start again** takes everybody out.
6. **Print the lists** gives every division as PDF, XLSX or CSV. Yellow hints show what to check (a person without a place, a full
   room, a mixed room).

The proposal uses gender and date of birth; if the gender is missing, the person is placed without looking at it.

### Cancel an event

1. In the event, at the top right: **More actions → Cancel the event** (for a date of a recurrence: **Cancel this date**).
2. The dialog names the consequences with the real numbers, e.g. *38 people are registered … 12 open invoices*. Choose:
   - **Send the message “Event cancelled” to the people registered** (set by default; untick if you have already phoned everybody),
   - **Also cancel the registrations and their open invoices** (off by default; needs the right *Finance: edit*): the invoices are
     cancelled with a credit note, what was paid becomes a credit with a proposal to pay it back,
   - for paid deposits **Book deposits into the result now?** (with the accounting only, see
     [Deposits](../accounting/advanced.md#deposits-for-later-events)).
3. Type the word **cancel** to confirm and click the button, e.g. **Yes, cancel the event and send 38 e-mails**.

The event stays in lists, calendar and on the public page, marked as cancelled; registering is no longer possible. Automatic payment
reminders and the waitlist rest while it is cancelled. **More actions → Take place after all** (with the new status) brings it back;
cancelled registrations stay cancelled, and nobody gets a mail – tell the people with a [mailing](../communication/mailings.md). The
status *Cancelled* is not in the form: only this action tells the people registered. The text comes from the mail template
*Event cancelled*.

## Typical mistakes

- **Nobody can register.** Usually a role is missing, the status is still *Draft* or *Announced*, or registration has not opened yet.
  Without another time, *Registration closes* means: with the start.
- **The child does not appear in the portal.** The age does not fit the role, or *Registered by* of the role is *The person* or *Team only*.
- **The role cannot be deleted.** There are registrations in it.
- **An event is “cancelled”, but nobody knows.** Did you untick the message? Send a mailing.

## Related topics

- [Registration and waitlist](registration.md)
- [Forms](forms.md)
- [Templates and copying](templates.md)
- [Invoices](../money/invoices.md) – prices, instalments, discounts, cancellation
- [Registrations in the portal](../portal/registrations.md)

# Recurring dates, calendars and organisers

This page is about events that take place again and again (a monthly open evening, weekly training), about the people who
organise them, and about the calendars for subscribing and for the website of the organisation. The attendance list to sign
is on [Lists](lists.md#attendance-list-to-sign); the general meeting as an event on [Events](events.md#example-the-general-meeting).

## The organiser of an event

Every event has the field **Organiser** (*Events → event*, next to the status): the person who organises it. It is shown

- in the list of events (column *Organiser*, can be hidden),
- on the public page of the event and in the [list of dates for the website](#list-of-dates-on-the-website),
- in the [calendar feeds](#calendar-feeds) (in the text of the entry),
- in the head of the [attendance list](lists.md#attendance-list-to-sign).

Only the name is shown in public, never the e-mail address or phone number – for these there are the fields *Contact*,
*E-mail* and *Phone* of the event. Events of earlier versions have no organiser; deleting the person keeps the event,
without organiser.

**Who may enter whom:**

| Who saves the event | Organiser |
|---|---|
| Administrators, and roles with *Events: edit* that count for **everything** (e.g. board) | any person, also nobody; can change it at any time |
| Roles with the right **May create own events** | always the person itself: a new event gets it, the field cannot be changed |
| Roles for the own events (e.g. camp leader of an event) | may enter themselves while the event has no organiser; an organiser once entered stays |

The rule is checked whenever an event is saved – in the form, by copying, from a template, for recurring dates and via the
REST API or MCP – not only in the form. A token of the API acts for its person, an administrator, so it may enter anybody
(`organiser` = the id of a person, `null` empties it).

## Delegating: the right "May create own events"

An organisation can let members enter their own events, e.g. the leaders of the evening circles, without giving them the
events of everybody else. *Administration → Roles → role* has the switch **May create own events** (for roles with the
admin interface). Whoever has such a role:

| Can | Cannot |
|---|---|
| create events – with *Create event* (empty, from a template or from an existing event) or *Copy* –, always with itself as organiser | enter somebody else as organiser, or take its name away |
| see and edit the events it organises, with participants, waitlist, lists and schedule | edit events of others (unless another role allows it) |
| repeat its events ([recurring dates](#recurring-dates)) and change them for several dates | delete an event once somebody is registered for it |
| delete an own event while nobody is registered and no booking names it | change templates, series, settings |

Like every right it counts **for 180 days after the end of an event** (*Administration → Organisation → Own events: days of
access after the end*), then the event is no longer one of its own.

The installation has the standard role **Event organiser**: *counts for own events only*, *People: view*, *Events: edit*,
*May create own events*. The update to 0.36 adds it to existing installations (an own role with the same name keeps its
name, the new one gets a number). Like every role it can be changed or given through a [group](roles.md#roles-through-groups):

```
 group "Evening circles" (kept by hand)        role of the group: Event organiser
 ┌──────────────────────────────┐
 │ Alex  │ Bo  │ Cleo          │ ───────▶  everybody in the group enters events with
 └──────────────────────────────┘            themselves as organiser and edits only these

 Alex creates "Drum circle, 5 March"   → organiser Alex, Alex edits it, Bo does not see it
 Bo creates "Story evening, 9 March"   → organiser Bo
 board changes the organiser to Cleo   → Cleo edits it now, Bo no longer
```

Combinations:

- *Counts for: everything* with *Events: view* and *May create own events*: the person **sees all events** (e.g. to avoid
  clashes) and **edits only the own ones**.
- *Counts for: own events only* (camp leader, event organiser): the events the person organises **count as its own events**,
  together with the events the role was given for and the events it takes part in as team member – but for the areas
  **Events** and **People** only (participants, lists, contact data). *Safety*, *Finance* and the other areas of such a role
  count for an organised event only when the role is given for that event (*Person → Roles → Event*) or the person is a
  confirmed team member: whoever may create own events must not get the health data of everybody who registers for an event
  it entered itself.

  ```
  Lee: role "Camp safety" (own events: Events edit, People view, Safety view) + "Event organiser"
                         Events   People   Safety
  Lee creates "Hike"      yes      yes      no     (organised only)
  Camp 2027, role for it  yes      yes      yes    (Person → Roles → Event: Camp 2027)
  ```

- *All events*: give *Events: edit* with *Counts for: everything* (board) – that is the right "edit all events".

**Limits:** the right gives no access to people outside the own events; templates and series stay with the full rights; an
organiser does not see the invoices of the event (that is the area *Finance*).

## Recurring dates

### Repeat an event

Create the first date as a normal event – with roles, prices, payment plan, questions and everything else – and choose
**Copy as further dates** on its page. Then choose the rule:

| Repeats | Choice | Example |
|---|---|---|
| every … days | the interval | every 3 days |
| every … weeks | the interval and the weekdays | every week on Monday and Thursday; every second week on Wednesday |
| every … months | a weekday (first, second, third, fourth or **last** Monday … Sunday) or a day of the month (1–31) | every first Tuesday; every month on the 15th; the last Friday of every second month |

and the end: **a last day** or **a number of dates** (with the first one). The dialog shows the dates before anything is
created. Examples, all starting with an event on Tuesday, 5 January 2027, 19:00–21:30:

```
 every month on the first Tuesday, 6 dates
   5 Jan · 2 Feb · 2 Mar · 6 Apr · 4 May · 1 Jun 2027

 every 2 weeks on Monday and Thursday, until 31 Jan 2027
   Tue 5 Jan (the event itself) · Thu 7 Jan · Mon 18 Jan · Thu 21 Jan

 every month on day 31 (an event on 31 Jan), 3 dates
   31 Jan · 31 Mar · 31 May      ← February and April have no 31st: left out, as in calendar programs
```

- **The first date is always the event itself**, also when it does not fit the pattern (a Tuesday, repeated on Mondays).
- At most **200 dates** in a recurrence – also when the rule is changed or extended later – and at most **5 years** ahead.
  Need more? *Copy* the last date (a copy is a single event) and repeat the copy as a new recurrence.
- Every further date is a **copy** of the event, as *Copy* makes it: roles, prices, payment plan, questions, registration
  rounds, documents and flat rates, all dates (registration opens, closes, reminders) moved by the same number of days. The
  time of day stays – 19:00 is 19:00 in winter and in summer. The [roles](participant-roles.md) keep their names, kinds,
  order (and their hidden key, so returning participants and statistics see the same role in every
  date), their member discount and their [membership for the duration](event-memberships.md); so does *Membership fee: part
  of the price / in addition*. A membership for the duration runs for the day of the date somebody registers for – every date
  makes its own, like every other event.
- **The status of a new date** is the status of the event while that is a draft, announced or open – but not earlier than
  its own dates: a date whose registration opens later is *announced* and opens on its day (status by date); a date whose
  announcement is later is a *draft*. An event that is closed, running or over gives *announced*.
- People, registrations, invoices and bookings are never copied.

### One date only: move, change, cancel

Every date is an event of its own. Change it in its form as usual – **only this date** changes:

- **Move**: change its start and end. Kasmin remembers the day by the rule; the page of the dates shows *moved from 2 Feb*.
- **Cancel**: *Cancel this date* (see [Cancelling an event](#cancelling-an-event)). The other dates take place.
- Registrations, waitlist, invoices and lists are per date: somebody who comes on 2 February is registered for 2 February.

### This and the following dates, or all dates

Change the date in its form and choose **Save for other dates** instead of *Save*:

- **For**: *this and the following dates* (from this date on) or *all dates of the recurrence*.
- **What**: *what I changed now* (e.g. only the place) or *all details of this date* – title, place, address, meeting point,
  contact, description, time of day and length, public page, settings of the registration, cancellation terms. The day of
  each date stays; dates such as *registration closes* move with the day of each date.
- **Also roles, prices, payment plan, questions, registration rounds, documents and flat rates**: copied to the dates nobody
  is registered for yet and without invoices. Dates with registrations keep theirs – the people registered with them. So do
  dates with a flat rate that somebody has (since 0.39.1; a rate somebody has is never removed, also when the person is
  not registered, e.g. a driver with *Mileage*): the message says *flat rates are assigned*.

Cancelled and finished dates are never changed, and neither are dates the person may not edit (e.g. somebody else organises
them now). The message says which dates were left as they are and why. Example: six monthly evenings, the evening of 4 May
already has two registrations, 6 April is cancelled. On the date of 2 March the place changes to *Garden*, the time to
18:30–22:00 and the price from 5.00 to 6.00, saved for *this and the following dates* with roles and prices:

```
 date      status      place        time          price   why
 5 Jan     finished    Club house   19:00–21:30   5.00    before 2 March: unchanged
 2 Feb     finished    Club house   19:00–21:30   5.00    before 2 March: unchanged
 2 Mar     open        Garden       18:30–22:00   6.00    the date that was changed
 6 Apr     cancelled   Club house   19:00–21:30   5.00    cancelled: left as it is
 4 May     open        Garden       18:30–22:00   5.00    registrations: details yes, price no
 1 Jun     announced   Garden       18:30–22:00   6.00
```

### Change the rule from a day on

On the page of the dates (*Recurring dates* on the event), **Change the rule** takes a day and a new rule – to extend, to end
earlier or to change the pattern. From that day on:

- the new rule starts on its first day that fits ("from 1 April every second Wednesday" starts on 7 April);
- dates that no longer fit are **removed while nobody is registered** and no invoice or booking names them;
- dates with registrations, invoices or bookings **stay** – the message names them, so that they can be cancelled by hand and
  the people told;
- days without a date get one, copied from the **last date before** the day (with its changes).

The dialog shows *Added*, *Removed* and *Kept* before anything happens. Example: the monthly evenings from above, from
1 April every second Wednesday until 31 May; 4 May has registrations:

```
 before:  5 Jan · 2 Feb · 2 Mar · 6 Apr · 4 May · 1 Jun
 after:   5 Jan · 2 Feb · 2 Mar · 7 Apr · 21 Apr · 4 May (kept) · 5 May · 19 May
          added: 7 Apr, 21 Apr, 5 May, 19 May (copies of 2 Mar)   removed: 6 Apr, 1 Jun   kept: 4 May
```

**Make single events** ends the recurrence: the dates stay as they are, but nothing changes for several dates any more.

### A series with a template

For events that come back every year with the same set-up (the general meeting, a holiday week), use an
[event series](events.md#event-series-and-events) and a [template](event-planning.md#templates-and-copies) of that series:
*Create event → From a template …* creates the event of this year in the series, with its roles, prices and registration form. Recurring dates
are for events that repeat within a season; both work together – create the first evening from the template, then repeat it.

### REST API and MCP

- `POST /api/v1/recurrences` with `event` (the id of the first date), `frequency` (`daily`, `weekly`, `monthly`),
  `interval`, `weekdays` (ISO 1–7), `monthly_by` (`weekday` or `day`), `month_day`, `week_of_month` (1–4, −1 = last),
  `weekday`, and `until` or `count`; `dry_run: true` answers with the days only.
- `GET /api/v1/recurrences`, `GET /api/v1/recurrences/{id}` – the rule (also in words) and the dates with `day` (by the rule),
  `moved` and `registrations`. `GET /events/{id}` names the recurrence of a date.
- `POST /api/v1/recurrences/{id}/apply` with `event`, `scope` (`following` or `all`), `fields` (as `GET /events/{id}` names
  them, `time` for the time of day and length, or `["*"]`), `configuration` and `dry_run`.
- `PATCH /api/v1/recurrences/{id}` with `from` and the fields of the rule (what is not sent stays) – answers `added`,
  `removed`, `kept`; `dry_run` first. `DELETE /api/v1/recurrences/{id}` makes single events.
- A date alone: `PATCH /api/v1/events/{id}` (moved: `starts_at`, `ends_at`); cancelled: `POST /api/v1/events/{id}/cancel`.
- MCP: `list_recurrences`, `get_recurrence` (`events:read`), `create_recurrence`, `update_recurrence`,
  `apply_to_recurrence`, `delete_recurrence` (`events:write`).

## Cancelling an event

*Cancel the event* (on a date of a recurrence: *Cancel this date*) sets the status **Cancelled**:

- the event stays in the lists, on its public page (with *This event is cancelled.*), in the list of dates (struck through)
  and in the calendar feeds (`STATUS:CANCELLED`, so calendar programs mark or remove it);
- registration is no longer possible, and the status by date no longer changes it;
- **registrations stay as they are, and the people registered are told** (feedback round 02e): everybody still in the event
  – registered, requested, confirmed, on the waitlist or with an open offer – gets the message **Event cancelled** (mail
  template of the same name, group *Registration*; as every registration mail it goes to the legal guardians of a minor and
  to the person itself for its own registration, by post to somebody who wants letters). Cancel registrations or refund as
  needed afterwards – or tick the option below;
- **option *Also cancel the registrations and their open invoices*** (review 0.35, K2; package 09; off by default): every
  registration still in the event becomes *cancelled* (reason *Event cancelled*; no mail *Confirmation of the cancellation* and no place
  offered – the message *Event cancelled* says it), memberships for its duration follow as for every cancellation, and the open
  invoices of the event (issued or partly paid) are **cancelled with a credit note**; what was paid becomes a credit of the
  payer with a proposal of a refund (*Refunds*). With open invoices it needs *Finance: edit* (otherwise the switch is greyed out
  with a hint). Example: 38 registrations, 12 open invoices of 250.00, 3 of them paid 100.00 – 38 registrations cancelled, 12
  credit notes of −250.00, 3 refund proposals of 100.00. All in one step: a credit note that cannot be booked leaves the event
  as it was;
- **invoices stay, but automatic payment reminders and reminder fees stop** for the invoices of the event while it is
  cancelled; the dialog names the number of open invoices. With *Take place after all* they go on (a reminder that became
  due meanwhile is sent then). Example: deposit due on 29 January, event cancelled on 2 February – no reminder on 5 February
  (7 days) nor on 19 February (21 days, with fee); reinstated on 20 February, the reminder of 21 days goes out the next run.
  The proposal to release the place of an unpaid invoice (automation *Release places of unpaid invoices*) waits too;
- **the waitlist stands still** (since 0.39.1): a registration cancelled now frees a place, but no automation offers it,
  and a place offered before the cancellation cannot be accepted (the portal says that registration is not possible at the
  moment) – the offer stays until its deadline. Example: 20 registered, 3 on the waitlist; the event is cancelled and two
  people cancel – nobody from the waitlist gets a mail about a place of a cancelled event. With *Take place after all* the
  daily check offers the free places again;
- *Take place after all* gives it a status again (e.g. *Registration open*) – since 0.65 **only** this action (88B, below).
- Cancelling and *Take place after all* need *Events: edit* for the event (also for the own events); finance roles, which
  open every event for its prices, cannot change its status.

### The dialog: consequences with numbers and a confirmation word

Cancelling cannot be taken back for the families (the mails are gone), so the dialog names what happens, with the real
numbers, and the button only becomes active once the word **cancel** (German installations: **absagen**) is typed. Example:
Summer camp with 36 registrations, 2 children on the waitlist; one child has two legal guardians with an address, one family
wants letters, one adult registered itself, one legal guardian has no address:

```text
 Cancel “Summer camp 2028”?
 ┌──────────────────────────────────────────────────────────────────────────────────────┐
 │ The event does not take place. […] 38 people are registered (counting the waitlist   │
 │ and open offers); the registrations stay as they are. 38 messages “Event cancelled” │
 │ go to them or their legal guardians. It has 12 open invoices: […]                    │
 │                                                                                      │
 │ [x] Send the message “Event cancelled” to the people registered                     │
 │ [ ] Also cancel the registrations and their open invoices                           │
 │ Type “cancel” to confirm: [ cancel           ]                                       │
 │                                                                                      │
 │ [ Yes, cancel the event, send 37 e-mails and print 1 letter ]   [ Cancel ]           │
 └──────────────────────────────────────────────────────────────────────────────────────┘
```

| Situation | Button |
|---|---|
| 38 mails | *Yes, cancel the event and send 38 e-mails* |
| 38 mails and 1 letter | *Yes, cancel the event, send 38 e-mails and print 1 letter* (the letter waits under *To print*) |
| nobody registered, the template *Event cancelled* switched off, nobody with an address, or the switch off | *Yes, cancel the event without sending e-mails* |

- The numbers are counted as the mails are sent: one message per registration and recipient – two legal guardians with an
  address are two mails, a cancelled or declined registration and a person without an address none.
- Switch off *Send the message “Event cancelled” …* if you have told everybody already (e.g. by phone); the button then says
  *without sending e-mails*. Without anybody to tell the switch is not shown.
- The word is checked on the server as well; upper and lower case and spaces around it do not matter.
- The text of the mail is the template *Event cancelled* under *Communication → Mail templates* (placeholders of the group
  *Registration*, e.g. `{{ registration.child }}`). Switched off there, nobody gets a message. Installations with the standard
  texts get it with the update; it says that the event does not take place and that the organisation will tell separately
  what happens with amounts paid.
- **Only with the action** (package 12b, 45B): the form of the event no longer offers the status *Cancelled* (it names the
  action instead), and `PATCH /api/v1/events/{id}` or `POST /api/v1/events` with `status` `cancelled` answer **422** with a
  hint to `POST /api/v1/events/{id}/cancel`; MCP `update_event` the same (use `cancel_event`). So the people registered are
  never left untold by mistake, and the deposits are always asked about. An event that is cancelled already keeps the
  status when it is saved.
- **Back only with *Take place after all*** (88B, since 0.65): for a cancelled event the form offers only the status
  *Cancelled* (with a hint to the action), and `PATCH /api/v1/events/{id}` with another status answers **422** with a hint to
  `POST /api/v1/events/{id}/reinstate` (MCP `update_event` the same; use `reinstate_event`). The action asks for the status the
  event gets, says what happens and records **event.reinstated** in the audit log (who, when, which status) – before 0.65 a
  changed status in the form or a `PATCH` reinstated the event as well, and the audit log showed only a change of the field.
  Why: taking place again is a decision as weighty as cancelling (deposits, reminders, the waitlist start again) and should be
  found in the audit log as such.

  ```text
  event "Summer camp" cancelled on 2 February (12 registrations cancelled with it, 3 open invoices held)
     │
     ├── form: status "Registration open" + Save        → refused: "Back only with the action Take place after all"
     ├── PATCH /events/{id} {"status":"open"}            → 422, hint to POST /events/{id}/reinstate
     │
     └── action "Take place after all", status "Registration open"
            → status open, deposits no longer held, reminders and waitlist go on
            → the 12 cancelled registrations stay cancelled, no mail (tell the people with a mailing)
            → audit log: event.reinstated {status: open}
  ```

  **The status chosen stays** (review after 0.65, since 0.65.1). The status by date ([Event planning → Status by
  date](event-planning.md#status-by-date)) leaves cancelled events alone; the dates that passed while the event was cancelled
  do not act afterwards. Until 0.65.0 they did, at the next run of the cron job: an event cancelled on 10 March and taking place
  after all on 15 April as *Announced* was *Registration open* a few minutes later, because *Registration opens* was 1 April.
  Dates after the action act as always (here: the start makes it *Running*). Since 0.66 (105A) the same holds for an event set
  back by hand from *Finished* or *Archived* ([Event planning → Status by date](event-planning.md#status-by-date)).

  ```text
  10 Mar cancelled │ 1 Apr "registration opens" │ 15 Apr take place after all: Announced │ 17 Jul start
                   │ (cancelled: no effect)      │ stays Announced (until 0.65.0: Open)    │ → Running
  ```

Via the API: `POST /api/v1/events/{id}/cancel` with `confirm: true` (required since the feedback round 02e, **BREAKING**),
`notify` (default `true`; `false` sends nothing) and the deposits (below); the answer names `mails_queued` and
`letters_queued`. `dry_run: true` answers with the consequences and changes nothing, e.g.
`{"dry_run": true, "registrations": 38, "mails": 37, "letters": 1, "open_invoices": 12}`; without `confirm` the answer is
422 with the same numbers in the message. MCP `cancel_event` passes the same arguments through (first with `dry_run`, then,
after the approval of the human, with `confirm`). `PATCH /api/v1/events/{id}` with `status` `cancelled` is refused (422).

### Deposits of a cancelled event

With the accounting, money paid or invoiced for a later event waits as a **deposit** (see
[Accounting → Deposits for later events](accounting.md#deposits-for-later-events)). Since 0.42 the dialog of cancelling lists the
deposits of the event and asks **Book deposits into the result now?** – one tick per deposit (none ticked):

```text
 Cancel the event "Summer camp 2028"
 ┌──────────────────────────────────────────────────────────────────────────────┐
 │ Book deposits into the result now?                                           │
 │ [x] Prepaid expenses → Accommodation (Summer camp): 1,000.00                 │
 │ [ ] Deferred income → Income from events (Summer camp): 400.00               │
 │ Booking date: 01.04.2027        Reason: Event cancelled: Summer camp 2028    │
 └──────────────────────────────────────────────────────────────────────────────┘
```

| Deposit | What happens |
|---|---|
| ticked | booked into the result **now**, on its real account and cost centre, on the day chosen (an open period) – e.g. the 1,000.00 for the camp house that is lost: *Accommodation* (Summer camp) 1,000.00 to *Prepaid expenses* 1,000.00, an expense of 2027 |
| not ticked | stays deferred and is **held**: Kasmin no longer moves it into the result of the period of the event – e.g. the 400.00 the families paid, which are refunded; the refund booked with the event takes the deposit back by itself |
| none at all | the dialog shows nothing about deposits |

What is held can be booked into the result later on *Finance → Bookings → Deposits* (*Book into the result now*). The tick, the day and the
reason are only there for people who may edit the finances (*Finance: edit*); without that right the dialog names the deposits, Kasmin
holds them, and the treasurer decides on *Finance → Bookings → Deposits*. Cancelling and the booking are one step: if the day has no open
period, nothing changes – also the event stays as it was.

**Take place after all:** the hold is taken back, so the deposits not booked yet are moved into the period of the event as usual (at
once if that period has begun). What was booked into the result stays there – it was a decision with its own booking. If the event
takes place after all and the deposit was not lost, correct it with the camp house (e.g. a credit note of the supplier) – Kasmin
never takes such a booking back by itself.

REST: `POST /api/v1/events/{id}/cancel` with `deposits_into_result` = `"all"` or a list of `{real_account, cost_center}` (the ids
– or the objects – of a line of `GET /api/v1/accounting/deferrals`; a line can be sent as it is), `date` and `reason` – needs `events:write`, and
`finance:write` and `approvals:decide` for deposits (a decision about money); MCP `cancel_event`. `PATCH /api/v1/events/{id}` with another status than `cancelled` (taking place after all) takes the
hold back.

## Calendar feeds

A calendar feed (iCal, `.ics`) is an address that calendar programs subscribe to: the phone, Outlook, Google Calendar, Apple
Calendar and Thunderbird then show the dates and look for changes by themselves (Kasmin suggests every six hours; Google
decides itself and can take up to a day).

| | Public feed | Personal feed |
|---|---|---|
| Address | `https://your-kasmin.example/calendar.ics` | a secret address per person, made in the portal |
| Shows | events with a public page – not drafts, not archived; also cancelled ones | own registrations, those of the own children, events the person organises or has a role for – also without a public page |
| Filter | `?series=3` (several: `?series=3,5`), `?recurrence=7` | – |
| Who | everybody | whoever has the address |

The addresses of the public feed, for all events and per series, are on *Events → Calendar and website*.

**What an entry shows:** title, place and address, the organiser, the description, the link to the public page (or to the
portal), and for the personal feed what the person has to do with it (*Your registration: Registered*, *Registration of
Kit: Confirmed*, *You organise this event.*, *Your role: Camp leader*). A registration that is only requested, offered or on
the waitlist is *tentative*. Events that ended more than 90 days ago drop out; at most 500 events per feed.

**Time zone:** Kasmin stores times in UTC and shows them in the time zone of the settings (*Administration → Global
settings*). The feed writes them in UTC and names the time zone (`X-WR-TIMEZONE`), so every calendar program shows them right in its own time zone:

```
 event 5 Jan 2027 19:00 (Europe/Vienna, winter: UTC+1)   →  DTSTART:20270105T180000Z
 event 6 Jul 2027 19:00 (Europe/Vienna, summer: UTC+2)   →  DTSTART:20270706T170000Z
 shown in Vienna: 19:00 both times; in London: 18:00 both times
```

Each event keeps its entry (its id is the `UID`): a moved date moves in the calendar, a cancelled one is marked – nothing is
added twice.

### Personal feed

> For the people who make one: [Portal → My data → Calendar subscription](../portal/my-data.md#calendar-subscription).

In the portal, *Profile → Calendar subscription → Make a calendar address*. The address is shown **only once** – copy it into
the calendar program (*Add calendar → From URL*). Kasmin stores only a fingerprint (hash) of it, like a password.

- **Make a new address** ends the old one (e.g. a lost phone); **End the calendar address** ends it without a new one.
- The page shows since when the address exists and when a calendar program last used it.
- Administrators and *People: edit* end it on the person page (*End the calendar address*), e.g. when it was passed on;
  REST `DELETE /api/v1/people/{id}/calendar-link`, MCP `revoke_calendar_link`. `GET /api/v1/people/{id}/calendar-link`
  (MCP `get_calendar_link`) says whether there is one and when it was last used.
- The [emergency lock](login.md#emergency-lock) of the login and anonymising end it at once.
- Every making and ending is in the audit log (category *Login and security*), never the address itself.

**Why the API cannot make one:** whoever has the address reads the registrations of the person and its children without
logging in. Only the person decides who gets it, so it is made only in the portal and never shown again.

## List of dates on the website

`https://your-kasmin.example/calendar` is a page with the upcoming public events by month – date and time, title (linked to the
public page), place, organiser, *Registration open*, cancelled ones struck through – and a link to subscribe to the feed.
Filters as for the feed (`?series=3`, `?recurrence=7`) and `?limit=20` (up to 200, default 50).

To show it on the website of the organisation, insert the code from *Events → Calendar and website* – any website may embed
the list with `?embed=1`, nothing has to be set up (since the feedback round 02e; before, the website had to be entered in the
global settings). Embedded, the list always shows what a guest sees, without a login; which pages may be embedded and why:
[public forms](event-planning.md#public-page-and-embedding).

```html
<iframe src="https://your-kasmin.example/calendar?series=3&embed=1" style="width:100%;height:700px;border:0"></iframe>
```

The links of the list open in the whole window (`target="_top"`), as the registration does. For an own layout, the same data
come as JSON without a token: `GET /api/v1/public/events?series=3` with `organiser`, `series`, `recurrence` and `status`.

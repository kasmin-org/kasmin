# Memberships

*People → person → Memberships* and *People → Membership types*. A membership says that a person is a member of a
**membership type** (with the standard content: *Regular member*, *Associate member*, *Honorary member*) from a first day to a
last day. Memberships decide who pays the membership fee, who is in groups by the rule *Membership*, and what the person page
and the list of people show.

A membership is either **lasting** – it runs until it is ended – or **for the duration of an event**: then a registration
made it, for the days of that event only (see [Membership for the duration of an event](memberships.md)). Both use the
same types; one type is enough for members for good and for members of one camp.

## Member, date of joining, date of leaving

Kasmin keeps no field for these. It works them out from the memberships every time they are shown, so they are right as
soon as a membership is added, corrected or deleted:

| What | How it is worked out |
|---|---|
| **Member** | *running* (a membership runs today, with its type), *begins on …*, *ended on …* or *never a member* |
| **Date of joining** | the first day of the first lasting membership |
| **Date of leaving** | the last day of the last lasting membership – only while no lasting membership is open |

Memberships for the duration of an event do not count for the two dates: who was a member only for a camp has never joined.
A membership that ended on the day before its first day never came into effect and counts nowhere.

Example: Kim was *Associate member* from 01/09/2018 to 28/02/2023 and is *Regular member* since 01/03/2023 → *Regular member –
running*, date of joining 01/09/2018, no date of leaving.

The dates are on the person page, columns of the list of people (and so in its export), columns of the lists of an event and
of own lists, and placeholders in mails (`{{ recipient.member_since }}`, `{{ recipient.member_until }}`).

## One membership at a time

A person has **at most one membership on any day**, whatever its type. An honorary member is a type of its own, not
something added to *Regular member*; functions such as the board are [roles](../administration/roles.md), not memberships. Somebody who leaves
on 30 June and comes back on 1 September has two memberships one after the other.

A membership is **running** from its first day to its last day (the last day counts in full), **begins later** before, and
is **ended** after. Ending never deletes anything: the history stays.

### A change of the type

Adding a membership of **another type** while one runs on its first day changes the type: the running membership ends
**the day before**, the new one begins on its first day.

```text
before   Regular member    2020-01-01 ────────────────────────────────────────▶ (open)
         Add membership: Honorary member, first day 2027-04-01
after    Regular member    2020-01-01 ──────────────── 2027-03-31
         Honorary member                                2027-04-01 ───────────▶ (open)
```

A change of the type owes **no joining fee** – the person is a member already (a lasting membership runs on the day before
the new first day). After a gap of one day or more, or after a membership for the duration of an event only, it is a new
entry and owes the joining fee of its type.

Everything else that would give a person two memberships on one day is refused with a message (REST and MCP: 422, field
`type`): the same type again in the period, or a membership that begins on or before the first day of one that is there.
Nothing is ended or deleted by itself. This holds on every way in – person page, import, application form, REST and MCP.
A membership for the duration of an event is only made for who is no member on its first day, and it ends the day before
a lasting membership that begins during the event.

*Administration → System status* warns about people with **memberships at the same time** (possible only in data from
before this rule) and lists them; correct them on the person page.

## On the person page

At the top the page shows **Member**, **Date of joining** and – for who has left – **Date of leaving**. Below, *Memberships*
lists every membership, the newest first:

```text
Regular member                           since 01/03/2023              running
Associate member                         01/09/2018 to 28/02/2023      ended
Holiday camp 2015 (Associate member)     01/08/2015 to 08/08/2015      ended
```

| Action | What happens |
|---|---|
| *Add membership* | type, first day (default today), optional last day; for a type with a joining fee also the joining fee of this membership |
| *End membership* | the last day, default today |
| *Edit* | corrects the type, the first or the last day |
| *Delete* | for a membership entered by mistake; to end a membership, give it a last day |

A membership for the duration of an event names the event and links to it. It follows the registration and is changed
there, not here.

**A new person**: the form *Create person* has *Membership type* and *Date of joining*. Choosing a type is enough to make
the new person a member from that day; without a type the person is no member.

A **member number** is a custom field of the type *Automatic number*; with the standard content a person gets the next
number with the first lasting membership (see [Custom fields](person-fields.md)).

## In the list of people

*People → People* has the column **Membership** (the type; *(ended)* or *(begins later)* when it is not running; a
membership for the duration of an event with the name of the event) and, hidden at first, **Date of joining** and
**Date of leaving**.

The filter **Membership** finds people by their status (*running*, *ended*, *begins later*, *no membership*), of one type or
of any, on a **reference day** (empty = today) or in a **period**:

- **Who was a member in 2015?** Status *running*, *Whole year* 2015 (it fills in 01/01/2015 to 31/12/2015). Found is
  everybody who was a member on at least one day of the year – also who was a member only for the duration of an event that
  year; the column names the event, so they can be told apart.
- *Memberships for the duration of an event* can be counted (the default), left out, or shown alone.
- **Member for at least … years** (a filter of its own, for jubilees): who is a member today and joined at least so many
  years ago.

**End membership on …**: select people, *Actions for … people → End membership on …*, a day and optionally a type. Every
membership that still runs on that day gets it as its last day; memberships that begin later are left alone and counted in
the message. Typical use: the members who did not pay by the deadline.

*Events → Statistics*, block *Members*, counts the members by type on a day or in a period (also *Whole year*). Memberships for the
duration of an event are rows of their own, and a last row says how many people were members only for the duration of an
event.

## Groups by rules

- **Membership: Regular member** – everybody whose lasting membership of the type runs today. Who is a member only for the
  duration of an event is not put into such a group.
- **Years of membership** – from/to full years since the date of joining, for who is a member today. Example: *from 25* is
  the group of everybody who has been a member for 25 years or more.

Groups by rules follow a new, changed or ended membership at once, and are recalculated every hour.

## Membership types and fees

*People → Membership types*. A type needs a **name** and whether its members pay a **membership fee**, with the amount. That
is all the form shows at first. Everything else is added with **Add more functions** and stays visible once it is used:

| Function | What it is for |
|---|---|
| *Fee interval and invoice run* | the fee interval, when the invoices are made, whether they wait for an approval, the payment term |
| *Fee in the year of joining* | full, a part from a day of the year, by months, or none |
| *End on non-payment* | proposes to end a membership whose fee stays unpaid (off unless it is added) |
| *Joining fee* | once when somebody joins, in one or several instalments |
| *Income account and cost centre* | income account and cost centre, only while the [accounting](../accounting/do-i-need-it.md) is used; without it the type books on *Membership fees* |
| *Text of the consent for events* | what people agree to when a registration makes them members of this type for the duration of an event |

The standard content brings *Regular member* and *Associate member* (with a fee) and *Honorary member* (without). They are
ordinary types: rename them, delete them, add your own.

Every invoice of membership fees goes to the paying person (for a child its legal guardian, see [Families](families.md),
otherwise the member), one invoice per membership type. Only **lasting** memberships are invoiced: who is a member for the
duration of an event pays what the event says, never the fee of the type and never a joining fee. Who does not pay is
reminded as with every invoice ([Invoices](../money/invoices.md)) and stays a member until the membership is ended – by hand, or
proposed by [Ending on non-payment](#ending-on-non-payment).

Kasmin makes the invoices in one of two ways:

| Way | For | How |
|---|---|---|
| **By hand for a chosen year** | yearly fees | the automation *Membership fees* (*Administration → Automations*; setting *Year*, empty = the current year). It can be run again at any time: it only invoices what is still missing. |
| **By Kasmin on a day** | types whose invoices are made *on the first day of the period* or *some days before* | the automation *Membership fees per period* (daily, with approval). |

### The fee interval

Every type with a membership fee has a **fee interval**: *monthly*, *quarterly*, *half-yearly* or *yearly* (the default;
every type from before stays yearly). The **fee of the type is the fee of one period** (the field is called *Monthly fee*, *Fee per
quarter*, *Fee per half year* or *Yearly fee*), and **every period has an invoice of its own**. The periods follow the calendar,
whatever day somebody joined:

```text
monthly       Jan | Feb | Mar | Apr | May | Jun | Jul | Aug | Sep | Oct | Nov | Dec
quarterly     Q1 Jan–Mar      | Q2 Apr–Jun      | Q3 Jul–Sep      | Q4 Oct–Dec
half-yearly   H1 Jan–Jun                        | H2 Jul–Dec
yearly        the calendar year Jan–Dec
```

The invoice line names the period: *Membership fee March 2027 – Kim Example*, *Membership fee quarter 2 2027 – …* (German
*2. Quartal 2027*), *Membership fee half year 2 2027 – …*, *Membership fee 2027 – …*. Due date, reminders and dunning work as for
every invoice ([Invoices](../money/invoices.md)) and count from the due date of the invoice of the period.

**Which periods a membership owes:** every period in which it runs on at least one day – Kasmin counts the period in which the
membership runs, never the day of the run. The last day changes nothing: a fee is per started period (leaving on 10 April with a
monthly fee: April is owed in full, May no longer).

### When the invoices are made

The field *Make the invoices* of the type:

| Setting | When | For |
|---|---|---|
| *by hand for a chosen year* | when you start the automation *Membership fees* for a year | yearly only (the default) |
| *by itself on the first day of the period* | on the first day of the period, e.g. 1 April for the second quarter | every interval |
| *by itself some days before* | the number of days (1–365) before the first day, e.g. 14 days before: 18 March for the second quarter | every interval |

With *by itself*, the automation *Membership fees per period* makes the invoices. It looks at the periods of the **current
calendar year** whose day has come, and at the next ones whose day lies before them ("30 days before 1 January" invoices the next
year on 2 December) – never at the years before: a type switched to *by itself* in November does not invoice the past years. A
period whose invoice exists is never invoiced again; a member who joins later in a period is in the next day's run.

```text
Type "Member monthly", fee 10.00, by itself 5 days before; automation with approval

 24 Feb  run: March for 38 members ──▶ approval request (list of 38 paying people)
 24 Feb  the board approves          ──▶ 38 invoices "Membership fee March 2027", sent, due after the payment term
 03 Mar  Lou joins (first day 3 Mar) ──▶ the next run lists Lou for March: 10.00 (a fee per started month)
 27 Mar  run: April                  ──▶ approval request …
```

Whether the invoices wait for an approval is a **switch of the type**: *Approve the invoices before they
are sent* (shown with *by itself …*, on for every type). On, nothing of this type is invoiced before an
approver decides; each paying person is an item that can be left out, and **an item left out is not proposed again** (see
[Automations](../administration/automations.md#approval-by-e-mail)). Off, the invoices of the type are made and sent at once. The automation
*Membership fees per period* therefore runs in the mode *runs by itself* (set by hand to *asks first*
it asks for everything); in one run the types without approval are invoiced and those with approval wait in one request.
More than 200 invoices in a run all wait for an approval.

```text
Type "Youth" quarterly, approval on · type "Adult" quarterly, approval off · run on 1 April

 01 Apr 06:30  Adult: 12 invoices "quarter 2", sent at once
               Youth: 30 paying people ──▶ one approval request
 02 Apr        the board approves, leaves out Kim ──▶ 29 invoices; Kim is not proposed again for quarter 2
```

An approval request keeps its periods also after the turn of the year: the list of 28 December with *Membership fee December
2027*, approved on 3 January, still invoices December (from the previous calendar year at most; a request expires after the days
of the approvals). The run in **January** also looks at the **last period of the previous year**, but only
for memberships **added in the last 31 days that began in that period** – somebody who joined on 20 December and is entered on
5 January gets December as well; memberships added earlier, and memberships that began before that period, are left to a human: a
type switched to *by itself* never invoices back, and members imported in January (who joined years ago) are not invoiced for
December – also not a brother of the new member on the same invoice (the item is marked `|late` and invoices only the memberships
it was proposed for).

```text
Monthly type, by itself · import on 5 January 2028

 Ivy   joined 01.03.2020, imported 05.01.  ──▶ January 2028 only
 Jon   joined 20.12.2027, entered 05.01.   ──▶ December 2027 (late) + January 2028
 both children of Gil: one invoice "December 2027" with Jon, one invoice "January 2028" with Ivy and Jon
```

A **yearly** type can still be run **by hand for a chosen year** in addition – for a prepayment in autumn or after an
interruption: what one way invoiced, the other does not invoice again.

### Joining in the middle of a period

For the **yearly** interval the rule of the type for the year of joining applies (next section). For a **shorter** interval the
first period is charged **by months from the month of joining** – the month of joining counts in full:

| Interval, fee | First day | First invoice |
|---|---|---|
| monthly, 10.00 | 20 March | March: 10.00 (the whole month) |
| quarterly, 30.00 | 15 May | quarter 2 (April–June): 2 of 3 months = 20.00, *Membership fee quarter 2 2027 – Bea Example (2 of 3 months)* |
| quarterly, 30.00 | 1 April | quarter 2: 30.00 |
| half-yearly, 60.00 | 1 September | half year 2 (July–December): 4 of 6 months = 40.00 |

The type chooses it: *Joining in the middle of a period* = *by months* (above, the default and the rule of
every type from before) or *full first period* – the first period is charged in full, whatever the day of joining (quarterly 30.00,
joining on 15 May: 30.00 for quarter 2). Months that another fee of the person covers are never charged twice either way.

All further periods are charged in full. Amounts are rounded to the cent (quarterly 25.00, 2 of 3 months: 16.67).

### Never twice

A day is paid once at most. A period only owes its months that are **not covered** yet:

- by a valid invoice of a membership fee of the person – of any type and interval, also the fee as an instalment
of an event (a cancelled invoice no longer covers: its period is due again);
- by a membership of the person **that began earlier** and runs in a period of its own interval – the membership that began first
  pays, as "one yearly fee per person and year" did before.

```text
Alex: Member (yearly) until 31 March 2028, Junior (monthly) from 1 April 2028
  2028   Member pays the year 2028 ──▶ Junior's months April–December 2028 are covered, nothing to pay
  2029   Junior: January 2029, February 2029, …

Cleo: Junior (monthly, 5.00) until 15 May 2029, Member (yearly, 60.00) from 16 May 2029
  2029   Junior: January–May 2029 (5 invoices) ──▶ Member owes the months left: 7 of 12 = 35.00
         "Membership fee 2029 – Cleo Example (7 of 12 months)"
```

Changing the **interval of a type** works the same way: a type that was yearly and paid for 2027 becomes monthly in March – the
months of 2027 are covered, the first monthly invoice is January 2028. Best change the interval at the turn of the year.

### The fee in the year of joining

Only for the **yearly** interval (the field is shown only then). The rule of the type decides what somebody pays for the year in
which the membership **begins** (its first day). All later years pay the full yearly fee. The last day of a membership does not
change the fee: a fee is per started year.

| Rule | In the year of joining | Example: yearly fee 60.00 |
|---|---|---|
| full fee | the whole fee | joining on 20 November: 60.00 |
| a part from a day of the year | from that day on the share in percent, before it the full fee | *50 % from 01.07*: joining on 30 June: 60.00 · on 1 July: 30.00 · on 15 December: 30.00 |
| by months (from the day of joining) | the months from the month of joining to December, the month of joining in full | joining on 20 January: 12/12 = 60.00 · on 15 March: 10/12 = 50.00 · on 1 December: 1/12 = 5.00 |
| no fee in the year of joining (from the next full year) | nothing; the first fee is the one of the next year | joining on 15 March 2027: nothing for 2027, 60.00 for 2028 |

*By months* explained once more, because the name alone says little: Kasmin counts the calendar months from the month of the first
day up to December, and the month of joining counts as a whole month. Joining on 15 March: March, April, …, December = 10 months
→ 10/12 of the yearly fee. Joining on 31 March gives the same 10 months; joining on 1 April gives 9.

The share from a day can also be 0 %: *0 % from 01.10* means that whoever joins in the last quarter pays nothing for that year.
Amounts are rounded to the cent: a yearly fee of 50.00 by months from March is 10/12 × 50.00 = 41.67. The invoice line names
the share: *Membership fee 2027 – Kim Example (50 % from 1 July)* or *(10 of 12 months)*.

**Months, a day or nothing?** Monthly is the fairest and needs no decision about a day; a day (often "half from 1 July") is easier
to explain at the general assembly and is what many statutes say; *no fee in the year of joining* suits statutes that charge
from the next full year. Each can be chosen per type.

### The joining fee

A type can have a **joining fee** – added with *Add more functions → Joining fee*, **independent of the membership fee** (a type
without membership fee can have one as well); removed, the joining fee is 0. It is charged once when somebody joins for good
(never for a membership for the duration of an event), **in one or in up to 20
instalments**; the instalments are equal, the cents that do not divide go into the first one.

**The invoice comes at once**: the standard automation *Joining fee invoice* (trigger *New membership*, mode *runs by itself*;
active) makes an invoice of its own for the joining fee as soon as the membership is added – on the person page, by
REST/MCP, or when an application form is confirmed (the link in the mail). With instalments it is the first one; every further
instalment comes with the first invoice of the membership fees of each following year:

```text
joining fee 2,500.00 in 3 instalments, monthly fee 10.00, first day of the membership: 1 April 2027

  1 Apr 2027  membership added ──▶ invoice "Joining fee – Kim Example (instalment 1 of 3)" 833.34, due after its payment term
  1 Apr 2027  run of April     ──▶ Membership fee April 2027 ........................ 10.00
  1 Jan 2028  run of January   ──▶ Membership fee January 2028 ...................... 10.00
                                   Joining fee – Kim Example (instalment 2 of 3) ...... 833.33
  1 Jan 2029  run of January   ──▶ Membership fee January 2029 ...................... 10.00
                                   Joining fee – Kim Example (instalment 3 of 3) ...... 833.33   (paid off: 2,500.00)
```

- The joining fee is booked on the income account and the cost centre of the type – the same as the fee – as a line of the kind
  *joining fee*. A type with only a joining fee (no membership fee) gets an invoice with only the joining fee, and its further
  instalments come with the run of a year by hand.
- **At most one instalment per year.** If the runs of a year were skipped, the next run charges the next instalment – nothing is
  lost, it only takes a year longer. A cancelled invoice (credit note) makes its instalment due again.
- **Switched off** (*Administration → Automations → Joining fee invoice*): the first instalment comes with the first invoice of the
membership fees. Started by its button, the automation lists every membership whose first instalment is
  not invoiced yet and invoices them after the confirmation.
- **What a membership owes is fixed when it is added**: the membership takes the joining fee and the number of instalments of its
  type as they are that day. Changing the type later changes nothing for existing memberships. On *Add membership* (and in the
  API) the amount can be changed for this membership or set to 0, e.g. for somebody who joins again or for an honorary member.
  A [change of the type](#a-change-of-the-type) owes none.
- **Imported memberships owe no joining fee** – these people joined before.
- Somebody who leaves before all instalments are invoiced does not get the remaining instalments automatically: the year of leaving
  still gets its instalment, the years after it none. Charge the rest with a single invoice if the statutes say so.

### Payment terms per type

*Payment term of the membership fee* and *Payment term of the joining fee* (days until the invoice is due, 0–365) are set per type
and preset from the setting of the invoices (*Finance → Settings → Invoices*, *Payment term (days)*); empty means that setting.
Reminders and dunning count from the due date ([Invoices](../money/invoices.md)). Example: membership fee 14 days, joining fee 30 days –
joining on 1 April: the joining fee invoice is due on 1 May, the April fee on 15 April. As every type has an invoice of its own,
each invoice is due after the term of its type.

### The fees in the accounting

With the accounting on, a fee is income of the **accounting period of its fee period**: an invoice made before its period
whose period lies in a later accounting period – the January fee invoiced on 27 December, the yearly fee of 2028 invoiced in
autumn 2027 – books the income on *Deferred income* and moves it onto the income account on the first day of that accounting
period, like a deposit for a later event (see [Accounting](../accounting/advanced.md#membership-fees-for-a-later-period)). Fees whose period lies
in the same accounting period as the invoice are booked as income at once.

### Example of a whole year

Type *Member*: yearly fee 40.00, *50 % from 01.07*, joining fee 30.00 in one instalment, the yearly run by hand. The run of 2027 in
October finds:

| Person | First day | Invoices |
|---|---|---|
| Alex (member since 2019) | 2019-03-01 | Membership fee 2027: 40.00 |
| Bo (joined in spring) | 2027-04-15 | joining fee 30.00 at once on 15 April · in October: Membership fee 2027: 40.00 |
| Cleo (joined in summer) | 2027-08-01 | joining fee 30.00 at once on 1 August · in October: Membership fee 2027 (50 % from 1 July): 20.00 |
| Dana (joins next year) | 2028-01-01 | joining fee at once when the membership is added · no fee for 2027 (the membership has not begun in 2027) |

In 2028 all four pay 40.00.

### Ending on non-payment

A member who does not pay is reminded as with every invoice ([Invoices](../money/invoices.md#5-reminders-deadlines-credit-notes)).
With the function *End on non-payment* of a type (*Add more functions*), Kasmin proposes to end
the membership when an invoice of its fee is still unpaid so many days after its last reminder. Without the function it is off;
when it is added, 14 days are suggested.

Timeline (yearly fee 60.00, reminders after the due date after 7 and 21 days, *End on non-payment after 14 days*):

```text
05.01.2027  invoice R17 "Membership fee 2027", 60.00, due 19.01.2027
19.01.2027  due date
26.01.2027  reminder after 7 days
09.02.2027  last reminder (21 days after the due date)          ─┐
                                                                   │ 14 days
23.02.2027  still unpaid → on the list of the automation          ─┘
            "End memberships on non-payment" (daily 09:45)
            approved → the membership ends on 31.12.2026,
            R17 is cancelled with a credit note, mail to the member,
            summary to the administrators, entry in the audit log
```

**From when.** The days count from the day the **last reminder** was sent – the reminder of the highest level of *Reminders after
the due date* in the invoice settings ([Invoices](../money/invoices.md#5-reminders-deadlines-credit-notes)). Without reminders after the due
date in the settings they count from the due date. A due date moved later (*Extend deadline*, e.g. for an agreed instalment plan)
resets the reminders after the due date: nothing ends until the last reminder was sent **again** after the new due
date, and the days count from that new reminder – due date moved to 31 March, reminders after 7 and 21 days, 14 days → last
reminder on 21 April, not before 5 May. The last reminder never counts earlier than its day after the due date. An invoice that cannot be sent (no e-mail address and no letters) gets no reminder and so
never ends a membership.

**The last day** is the last day of the **last period paid** – the day before the unpaid period begins:

| Interval | Unpaid period | Last day |
|---|---|---|
| yearly | 2027 | 31.12.2026 |
| half-yearly | 2nd half year 2027 | 30.06.2027 |
| quarterly | 2nd quarter 2027 | 31.03.2027 |
| monthly | March 2027 | 28.02.2027 |
| never paid (joined on 15.01.2027, monthly, January unpaid) | January 2027 | 14.01.2027 – the day before the first day |

A membership that **never paid** ends on the day before its first day: it never came into effect. It runs on no day, no run of the
fees and no joining fee counts it, and it overlaps nothing – the person can become a member again from any day. The mail says so.

**What is cancelled.** Every unpaid invoice of its membership fee for the unpaid period and the later ones is cancelled with a credit
note – the same way as *Cancel (credit note)* ([Invoices](../money/invoices.md#credit-notes)): the credit note mirrors the invoice and is
booked on the cost centres its lines are on now, so moves of cost centres in between are followed as with every cancellation.
Also cancelled: for a membership that never paid, the unpaid invoice of its joining fee.
Example, monthly fee 10.00, 5 days: January paid, February unpaid (last reminder 22 February), the list of 27 February names
February; March is invoiced on 1 March, the approval comes on 2 March → last day 31 January, February and March are cancelled.

**Never came into effect in the form**. A membership ended on the day before its first day can be edited and
saved as it is – e.g. first day 1 February, last day 31 January. The form allows exactly that day as the earliest last day of an
existing membership (*The last day can be the day before the first day at the earliest*); a new membership still needs a last day
on or after its first day. The same over REST (`PATCH /people/{id}/memberships/{number}`).

**Joining fee paid, fee never paid**. A joining fee that is paid – in full or in part – counts as a payment: it
is never cancelled, and the membership is not quietly treated as "never came into effect". It is still listed, with a hint in its
line: *⚠ joining fee R-2027-0031 paid – it counts as a payment …*. A human decides: approve it (the membership never came into
effect, its last day is the day before its first day, the joining fee paid stays – refund it by hand if wanted), or leave it out
and decide by hand, e.g. end it on another day in the form of the membership. Example: joined on 15 January, joining fee 20.00
paid, January fee 10.00 never paid → the list names the member with the hint; approved, only the January invoice is cancelled.

**Not affected** – Kasmin checks it, such memberships are never on the list:

- an invoice with a **payment** – also a partial payment, also one on a later period: the member pays something, a human decides;
- **instalment plans**: the fee as an instalment of an event and the instalments of the joining fee never start it, and an invoice
  whose due date was moved counts from the new due date (above);
- **waived fees**: a cancelled invoice is not open. Cancelling an invoice of membership fees asks: *invoice again* – the
  period is owed again and invoiced again – or *waive the fee* – the period counts as paid and is never invoiced or proposed again,
  also not as the instalment *membership fee* of an event ([Invoices](../money/invoices.md#credit-notes));
- an **unclear payment** of the bank import that is **suggested** for one of these invoices (*Finance → Payments*): it may be the
  fee. The membership waits until the payment is assigned (then it is paid) or booked elsewhere – the next list shows how it is; on
  a list already, the approval ends nothing ("skipped: changed meanwhile");
- a membership that has **ended already** (last day before today, e.g. the member resigned at the end of January and still owes the
  fee of the year): its last day is not moved back and its invoices are not cancelled – the claim stays, a human decides. A last day
  in the future (resigned for 31 December) does not hold it;
- invoices of events and single invoices.

**The approval list.** The automation *End memberships on non-payment* (*Administration → Automations*, daily 09:45, active) lists every
membership with its last day, the unpaid invoice with its open amount, the day it counts from and what is cancelled. The approvers
decide as for the payment reminders ([Automations](../administration/automations.md)): one click ends all of them, single ones can be left out – and
a membership left out is remembered and not proposed again while the item reads the same – the same last day, the same unpaid
invoice, the same invoices to cancel. A further unpaid invoice (next year, next month) is another item and comes again. It
**never runs without an approval** – the mode *runs by itself* is not offered (REST/MCP: 422 on `mode`). Who may approve and presses *Run
now* sees the list first and decides with it; started over REST/MCP without the scope `approvals:decide` the run waits for the
approvers.

**Siblings on one invoice.** Two children of one legal guardian are on one invoice and both on the list. Approved together, both
end and the invoice is cancelled once. If one is left out, it stays a member and its fee is owed again – invoiced again by the
automation *Membership fees per period*, or with the next run of the year by hand. The list names them: "also on these invoices:
Jon Example, Kai Example (their fee is invoiced again)".

**Mails and log.** The member gets the mail *Membership ended on non-payment* (standard template of the group *Membership and
groups*, editable, see [Mail](../communication/mail.md#templates)), a child its legal guardians – by post for people who get letters. The
administrators get one summary per run (notification *Memberships ended (non-payment)*, by default at once, see
[Mail](../communication/mail.md#notifications-for-administrators)). The audit log has `membership.ended_on_nonpayment` per membership with the old and
the new last day, the invoice, the day it counted from, the days of the type and the cancelled invoices.

**After the end.** No run invoices the ended membership again: the yearly run by hand and *Membership fees per period* only invoice
periods in which a membership runs. If the money comes after all: set the last day back on the person page (*Memberships*, empty =
open) and invoice the fee again (run of the year or the automation of the periods); a payment of a cancelled invoice becomes a
credit of the paying person with a refund proposal.

**Changed meanwhile.** Between the list and the approval a payment may come in. Every entry is computed again under locks when it is
executed (the people first, as the runs of the fees do, then the invoices, as a payment does); with a payment or another last day it
is skipped ("skipped: changed meanwhile") and the next list shows the current state. An invoice of a later period made since the
list (the monthly fee of the 1st) is cancelled with it.

**Days entered later:** when you enter days for a type, the next list holds
everybody whose last reminder is that long ago – also old cases. Look through it and leave out who should stay.

### Limits

- Joining in the middle of a shorter period is charged by months from the month of joining; there is no setting for it (yet).
- A change between intervals or types in the middle of a year can leave months unpaid but never charges a day twice: in the
  example above Cleo pays 7/12 for the rest of the year; if the yearly membership had begun first, the monthly one would pay nothing
  for that year. Charge the difference with a single invoice where the statutes want more.
- The fee as an instalment of an event (*kind: membership fee* in the instalments of an event) is always the full yearly fee of a
  **yearly** type (only those are offered); the rule of the first year and the joining fee belong to the runs of the fees. While
  an event that has not ended has such an instalment, its type keeps the yearly interval: a monthly fee would otherwise cover the
  whole year with the fee of one month. The form and REST/MCP refuse the change (422, field `fee_interval`, naming the event);
  after the end of the event, or with the instalment changed, it is possible.
- Besides a [change of the type](#a-change-of-the-type), Kasmin ends a membership only on non-payment, with days set for its type
  and after an approval ([Ending on non-payment](#ending-on-non-payment)); for everything else there is *End membership on …*.
- Ending on non-payment looks at the invoices of the runs of the fees (a year, a period) only; a fee charged with a single invoice
  never ends a membership.

## REST API and MCP

The development of the REST API and of MCP is paused; they offer what is listed here. The period of the filter, the dates
worked out from the memberships and a new person with a membership are in the admin interface only.

Scopes `people:read` / `people:write`:

- `GET /people/{id}/memberships` – all memberships of a person with `status` (`running`, `future`, `ended`), `joining_fee`,
  `joining_fee_installments` and, for one for the duration of an event, `participation`, `event` and `event_title`.
- `POST /people/{id}/memberships` (`type` = id or name of any type, `starts_on` default today, `ends_on`, optional
  `joining_fee` and `joining_fee_installments`). A running membership of another type ends the day before; the same type
  again or a membership that begins on or after `starts_on` answers 422 (field `type`).
- `PATCH /people/{id}/memberships/{number}` (`starts_on`, `ends_on`; an overlap answers 422),
  `DELETE /people/{id}/memberships/{number}`.
- `POST /memberships/end` (`people`, `ends_on`, optional `type`): *End membership on …*.
- Membership types (`GET|POST /membership-types`, `PATCH /membership-types/{type}`): `name`, `pays_fee`, `fee`,
  `fee_interval` (`month`, `quarter`, `half_year`, `year`), `fee_run` (`manual` – only yearly –, `start`, `before`),
  `fee_run_days`, `fee_due_days`, `fee_approval`, `first_period` (`months`, `full`), `first_year` (`full`, `cutoff`,
  `monthly`, `none`), `first_year_from`, `first_year_percent`, `joining_fee`, `joining_fee_installments`,
  `joining_fee_due_days`, `nonpayment_end_days` (`null` or `0` = off), `revenue_account`, `cost_center`, `consent_text`.
  A type has no duration (`validity`) any more.
- `GET /statistics`: `members.types[]` with `type`, `for_event` and `count`; `members.total` counts people with a lasting
  membership, `members.event_only` (with `event_members=1`) those who are members only for the duration of an event.
- The standard automations *Membership fees per period* (`membership_period_invoices`), *Joining fee invoice*
  (`joining_fee_invoices`) and *End memberships on non-payment* (`membership_nonpayment`, never without approval) are
  started like every other ([Automations](../administration/automations.md)).
- MCP: `list_memberships`, `add_membership`, `update_membership`, `delete_membership`, `end_memberships`,
  `list_membership_types`, `create_membership_type`, `update_membership_type`.

Example of a change of the type: `POST /people/01J…/memberships` with `{"type": "Honorary member", "starts_on": "2027-04-01"}`
answers 201 with the new membership and the one that ended the day before.

## Membership for the duration of an event

Many clubs let people who are not members take part in an event – a camp, an open evening, a course – but for legal reasons
the participants have to be members **for the duration of the event**, often for a small fee. Kasmin makes them members
automatically, for exactly the days of the event, and keeps their consent.

### How it works in short

1. *Events → edit event → Add more functions → Membership for the duration of the event*: per role the **membership type**
   and the **fee for the duration**, and for the whole event whether the fee is *part of the price* or *in addition to the
   price*.
2. The type is an ordinary membership type, e.g. *Associate member* – the same type others hold for good. No type of its
   own is needed.
3. Who is **no member on the first day** of the event becomes a member of the type from the first to the last day. Who is a
   member already (also an honorary member without a fee) gets nothing and pays no fee for it.
4. The registration asks for the **consent** (required); the fee is a line of its own on the invoice of the **first
   instalment**.

Such a membership hangs on the registration. It is **not** a lasting membership: no membership fee of the type, no joining
fee, no date of joining, no member discount, not in groups by the rule *Membership*, and no member number (unless the number
is given *with the first membership, also one for the duration of an event*, see [Custom fields](person-fields.md)).

### When the membership comes, moves and goes

| What happens | The membership |
|---|---|
| The registration is **accepted** (registered, confirmed) | is made at once, from the first to the last day of the event |
| On the **waitlist**, an **offer**, an open **request** | none yet – it comes when the place is taken |
| **Cancelled before** the first day | is **deleted** (it never applied) |
| **Cancelled on or after** the first day | **ends on the day of the cancellation** |
| The event is **moved** | moves with it |
| The person is or becomes a lasting member **on or before** the first day | none is made, or it is deleted: a member needs none |
| A lasting membership **begins during the event** | ends the day before; when the other one goes again, it runs on to the last day |
| The role gets another type, or none | follows for every registration of the role |
| The person comes to **another event** | every event makes its own membership (and its own fee) |

A person has at most one membership on any day ([Memberships](#one-membership-at-a-time)): somebody at two
events on the same days gets one membership and pays the fee of each event. The person page lists the membership with the
name of the event; it is changed through the registration, not by hand. An event that is over is not changed afterwards.

### The fee on the invoice

The fee of the role is a **line of its own on the invoice of the first instalment**, booked on the income account and cost
centre of the membership type:

```text
Camp 2027: price 150.00, deposit 50.00 (first instalment), balance = the rest; fee for the duration 5.00

                                 part of the price             in addition to the price
Invoice "Deposit"
  Deposit – Robin Example .......... 50.00 ..................... 50.00
  Membership fee for the duration
  of the event – Robin Example ...... 5.00 ...................... 5.00
Invoice "Balance"
  Balance – Robin Example .......... 95.00   (150 − 5 − 50) ..... 100.00  (150 − 50)
Robin pays in all                   150.00                      155.00
```

- **No line for members**, and none for a place of 0 (the person is a member for the duration all the same).
- *Part of the price* is never more than the price: a reduced place of 3.00 with a fee of 5.00 costs 3.00.
- **Cancelled before the first day**: the line goes with the membership; the correction of the invoice holds the instalment
  without the fee. Cancelled later, the line stays as long as the instalment is not paid back.

### The consent

The text comes from the membership type (*Add more functions → Text of the consent for events*; empty = the standard text).
It is a **required checkbox** wherever somebody registers who is no member on the first day: in the portal (for a child the
legal guardian consents) and in public forms of the kind *Event*. Kasmin keeps with the registration when the consent was
given, by whom, and the text as it was shown. When the team registers somebody, *The person consented to the membership for
the duration (e.g. on paper)* records it the same way.

The list **Members for the duration of the event** (tab *Lists* of the event) shows everybody in such a role: the
membership, when and by whom the consent was given, and its text. *Consent missing* there means the membership came without
one (e.g. the role got its type after the registrations); record it with *Record the consent* in the menu of the
registration.

### Telling them apart in lists and figures

- *People → People*, filter **Membership**: *Memberships for the duration of an event* count, are left out, or are shown
  alone; the column names the event. With a period the filter answers "who was a member in 2015?"
  ([Memberships](#in-the-list-of-people)).
- *Events → Statistics*, block *Members*: rows of their own, and a row for who was a member only for the duration of an event.
- Groups by the rule *Membership* never contain them.

### REST API and MCP

- Events: `membership_fee` (`included`, `extra`) and per role `event_membership_type` (id or exact name of a membership
  type) and `event_membership_fee` in `GET|POST /events`, `PATCH /events/{id}`; MCP `create_event`, `update_event`.
- Membership types: `consent_text` and the shown `consent`.
- `GET /people/{id}/memberships` shows `participation`, `event` and `event_title` for such a membership.
- `POST /events/{id}/registrations` with `"membership_consent": true` records a consent given elsewhere; `PATCH
  /participations/{id}` with `membership_consent: true` records one later.
- `GET /events/{id}/lists/event_members`; `GET /statistics` with `members_on` and `event_members`.
- Invoice lines of the fee have `kind` = `event_membership`.

### Example: holiday camp

A club holds a camp of eight days (1–8 August 2027) for 150.00; whoever is no member pays 5.00 of it as the fee of an
associate membership for the duration.

1. Event *Holiday camp 2027*: role *Children* (150.00); *Membership for the duration of the event*: type *Associate member*,
   fee 5.00, *part of the price*; payment plan deposit 50.00 and the rest.
2. Robin (no member) is registered, the legal guardian ticks the consent: Robin is an associate member from 1 to 8 August;
   the deposit invoice holds 50.00 + 5.00, the balance 95.00. Ann, a regular member, pays 50.00 and 100.00 and gets no
   membership.
3. Years later the list of people still answers who was a member in 2027: Robin is found, with *Associate member – Holiday
   camp 2027*.

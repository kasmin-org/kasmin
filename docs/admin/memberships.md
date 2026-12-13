# Memberships

*People → person → Memberships* and *People → Membership types*. A membership says that a person is a member of a
**membership type** (e.g. *Member*, *Supporting member*, *Honorary member*) from a first day to a last day – one membership at
a time. Memberships decide who
pays the yearly membership fee, who is in groups by the rule *Membership* and what the person page and the list of people
show.

## A membership from its first to its last day

```
          first day (starts_on)                      last day (ends_on)
               │                                            │
  ─────────────┼────────────── running ─────────────────────┼──────────── ended ───────▶ time
  begins later │                                            │
               2026-01-01                                   2027-06-30
```

- **Running** on a day means: begun (first day on or before that day) and not ended (no last day, or the last day on or
  after that day). The last day counts in full: a membership that ends on 30 June is running on 30 June and ended on
  1 July.
- **Begins later**: the first day is still to come, e.g. a membership added today for 1 January.
- **Ended**: the last day has passed. Ending never deletes anything – the person page keeps the whole history.

## One membership at a time

A person has **at most one membership on any day**, whatever its type – also a membership for the duration of an event (see
[Membership for the duration of an event](event-memberships.md)). This is what statutes usually say: an honorary member is a
type of its own (*Honorary member*), not something added to *Member*; functions such as the board are [roles](roles.md), not
memberships. Somebody who leaves on 30 June and comes back on 1 September has two memberships one after the other:
2020-01-01 to 2027-06-30 and from 2027-09-01.

### A change of the type

Adding a membership of **another type** while one runs on its first day **changes the type**: the running membership ends
**the day before**, the new one begins on its first day. Nothing else has to be done.

```text
Kim: Member since 2020-01-01; from 2027-04-01 Kim is an honorary member

before   Member            2020-01-01 ────────────────────────────────────────▶ (open)

         Add membership: Honorary member, first day 2027-04-01

after    Member            2020-01-01 ──────────────── 2027-03-31
         Honorary member                                2027-04-01 ───────────▶ (open)
```

- The person page says which membership ended and when: *Change of the type: the membership Member ends on 31/03/2027.*
  The audit log records *membership.type_changed* for the old membership.
- A membership that would end later (e.g. notice given for 31 December) ends the day before the new one as well.
- Fees: the yearly run counts one yearly fee per person and year, the one of the membership that began first (see
  [Limits](#limits)): Kim pays the fee of *Member* for 2027, and from 2028 the one of *Honorary member* (here none).
- **A change of the type owes no joining fee** – the person does not join, it is a member already. This holds whenever an
  open-ended membership runs on the day before the new first day: the one that ends now, or one that already ended on
  that day (e.g. *Member* ended on 2026-12-31 with *End membership on …*, *Supporting member* from 2027-01-01). The amount on
  *Add membership*, in REST (`joining_fee`) and MCP is then ignored; the person page says *Change of the type: no joining fee*.
  It is the same on every way in: person page, REST/MCP, application form, import (which never charges one) and automations.
  A **new entry** – no open-ended membership on the day before, also after a gap of one day or after a membership for the
  duration of an event – owes the joining fee of its type:

  ```text
  Member 2020-01-01 – (open)        + Supporting member from 2027-04-01  → change of the type, joining fee 0
  Member 2020-01-01 – 2026-12-31    + Supporting member from 2027-01-01  → change of the type, joining fee 0
  Member 2020-01-01 – 2026-12-30    + Supporting member from 2027-01-01  → new entry, joining fee of Supporting member
  ```

### What is refused

Everything else that would give a person two memberships on one day is refused – with a message in the admin interface and
with 422 (field `type`) in the REST API and MCP. Nothing is ended or deleted by itself. Kim is a *Member* from 2020-01-01
(open):

| Kim adds or changes … | Answer |
|---|---|
| *Member* again from 2027-06-01 | refused: *The person already has a membership of this type in this period.* (as before) |
| *Honorary member* from 2020-01-01 (the first day of the running one) | refused: the running one would end before it began – correct or delete it |
| *Honorary member* from 2019-01-01 to 2020-06-30 (before the running one began) | refused, naming *Member from 01/01/2020 to open* |
| *Edit* of an ended membership with an empty last day while the next one follows | refused: correcting the days never ends another membership |

A membership that **begins later** is never ended by itself either. Lee has *Member* from 2027-09-01:

```text
Lee      Member                                       2027-09-01 ──────▶ (open)
         Honorary member from 2027-04-01, open      → refused: "… the membership Member from 01/09/2027 to open …"
         Honorary member 2027-04-01 to 2027-08-31   → accepted (ends the day before)
```

### Everywhere the same

The rule sits in one place of the business logic, and every way in uses it:

| Way in | What happens |
|---|---|
| person page, *Add membership* | change of the type with a message, or a refusal as a message |
| REST `POST /people/{id}/memberships`, MCP `add_membership` | change of the type – the answer lists all memberships, the ended one with its new `ends_on`; otherwise 422 |
| person page *Edit*, REST `PATCH /people/{id}/memberships/{number}`, MCP `update_membership` | ends nothing; an overlap answers 422 |
| import (file, Webling, REST `POST /people`, MCP) | a type the person already has (or had) is not imported again, as before; another type is a change of the type, and a [rollback](import.md) of the import lets the old membership run again; a conflict is a message of the row (*membership_type Honorary member: The person has the membership Member from …*), the rest of the row is imported |
| application form ([Registration and public forms](registration.md)) | a person whose open-ended membership runs or begins later – of any type – gets no new one: a form never changes the type of a member, the office does |
| registration for an event with a membership for its duration | only for non-members, never on days another membership covers ([details](event-memberships.md)) |
| *End membership on …*, *Delete* | only remove days, never make an overlap |

### Memberships at the same time from older versions

Older versions allowed memberships of **different** types at the same time (e.g. *Member* and *Board member*). The update
**changes none of them** – which one is right only the organisation knows. It notes how many people it found, and from then
on:

- *Administration → System status* shows the warning **Memberships at the same time** with the number of people and lists
  them (at most 50) with their memberships at the same time and a link to the person;
- a **system notification** tells the administrators (the bell, and a mail once); it goes away by itself when the last person
  is corrected.

```text
Memberships at the same time – 2 people have memberships at the same time …        [Warning]
  The update on 12/01/2028 found 2.
  Ann Example
    • Member 01/01/2020 – open
    • Board member 01/01/2024 – open
  Ben Example
    • Member 01/01/2020 – 01/01/2024
    • Honorary member 01/01/2024 – open          (both on 1 January 2024)
```

Correct each person on the person page, tab *Memberships*: end the older membership on the day before the newer one begins
(Ann: *Member* → *Edit* → last day 2023-12-31; Ben the same), or delete one that was entered by mistake. A function such as
*Board member* belongs into a [role](roles.md): give the role, then delete the membership. The list is computed on every call
of the page – a corrected person leaves it at once. A membership for the duration of an event is not listed when another
membership begins during the event: it ends the day before by itself, and the update that brought this rule ended the older ones of
this kind (see [Membership for the duration of an event](event-memberships.md#when-the-membership-comes-moves-and-goes)).

## On the person page

The tab *Memberships* lists every membership with type, first day, last day and its status (running, begins later,
ended). Who may see people (view) sees it; who may change people (edit) can

| Action | What happens |
|---|---|
| *Add membership* | type, first day (default today), optional last day and – for types with a joining fee – the joining fee of this membership (see below). A running membership of another type ends the day before ([change of the type](#a-change-of-the-type)) |
| *End membership* | the last day, default today; shown while a membership has no last day or one in the future |
| *Edit* | corrects the first or the last day (an empty last day lets an ended membership run again – if no other membership follows) |
| *Delete* | for a membership entered by mistake; it disappears from the history. To end a membership, give it a last day |

Every change is in the audit log (*Membership.created*, *.updated*, *.deleted*).

A **member number** is a custom field of the type *Automatic number*; given out *with the first open-ended membership* (the
default), a person gets the next number when its first open-ended membership is added – on the person page, by the API, MCP
or an import alike (see [Custom fields](person-fields.md), section *Automatic numbers*).

## In the list of people

*People → People* shows three columns, which can be hidden: **Membership** (the type; *(ended)* or *(begins later)* when it
is not running), **Member since** and **Member until**. A row shows one membership: the running one (of several from older
versions, the one that began first), else the one that begins next, else the last one that ended.

The filter **Membership** finds people by the **membership status** on a **reference date** (empty = today), of one type or of any:

| Membership status | Who is found |
|---|---|
| running | a membership runs on the day |
| ended | a membership ended before the day, and none runs on it |
| begins later | a membership begins after the day |
| no membership | no membership runs on the day (also people who never had one) |

Example: *running · Member · 31.12.2026* lists everybody who was a member at the end of 2026 – also those who left since.

### End membership on …

Select people in the list, *Actions for … people → End membership on …*: a day and optionally a type. The dialog names how many
people (up to five by name) and the button what it does (*End 3 memberships*). Every membership that still
runs on that day (of the type, or of all types) gets the day as its last day. Memberships that begin after the day are
left alone and counted in the message (*2 memberships ended. 1 begins after this day and was left alone.*); memberships that
ended earlier are not changed. Typical use: the members who did not pay by the deadline, *End membership on 31.12.*.

## Groups by the rule "Membership"

A group by rules with the rule *Membership: Member* contains everybody whose membership of the type is **running today**: the
first day must have come and the last day must not have passed (up to 0.33 only the last day counted, so somebody whose
membership began next month was already in the group). Groups by rules follow a new, changed or ended membership at once (since 0.50), and are
recalculated every hour, when they are saved and before every mailing – a membership that begins on 1 January puts the
person into the group with the first hourly run on 1 January.

## Membership types and fees

*People → Membership types*: the name (unique), the **duration**, whether members of the type pay a fee (**Membership fee**) with
its **fee interval**, the **fee** of one period, **when the invoices are made** and the **payment term**, what it is booked on (the
**income account** and the cost centre, see [Accounting](accounting.md)), the **fee in the year of joining** and the **joining
fee** with its own switch and payment term.

Every invoice of membership fees goes to the paying person (for a child its legal guardian, see [Families](families.md),
otherwise the member) – two children of the same legal guardian are on one invoice when they have the same membership type.
Since package 17b (150B) there is **one invoice per membership type**: a legal guardian who is a member of *Adult* and pays for a child
of *Youth* gets two invoices, each due after the payment term of its type. Kasmin makes them in one of two ways
(package 17):

| Way | For | How |
|---|---|---|
| **By hand for a chosen year** | yearly types | the automation *Membership fees* (*Events → Automations*, by button with a confirmation; setting *Year*, empty = the current year) – e.g. in January, or in autumn as a prepayment of the next year. It can be run again at any time: it only invoices what is still missing (e.g. members who joined since the last run). |
| **By Kasmin on a day** | types whose invoices are made *on the first day of the period* or *some days before* | the automation *Membership fees per period* (daily 06:30, **with approval**, active): every day it lists the periods whose day has come, the approvers decide as for the payment reminders; in the mode *automatic* it invoices without asking. |

The **duration** of a type is *open-ended* or *for the duration of an event* (since package 16; until then the field was called
*Valid for*, with the options *a calendar year* and *the duration of an event* – the types and their memberships stay as they
were). An **open-ended** membership runs until it is ended (everything in this section); with *Membership fee* on, one fee per
period is charged. Members of a type **for the duration of an event** (since 0.38) come only from registrations, for the days of
one event, never in the runs of the fees and without a joining fee – see
[Membership for the duration of an event](event-memberships.md). The duration cannot be changed once the type has memberships.
The filter *Membership* of the list of people can leave them out (*Kind of membership*: *open-ended only*).

**Membership fee** (since package 16; until then *Pays a fee*): members of the type pay a fee – for an open-ended type one per
period, for a type for the duration of an event one per event. Who does not pay is reminded as with every invoice
([Invoices](invoices.md)). With *End on non-payment after … days* (package 18) Kasmin proposes, some days after the last reminder,
to end the membership at the end of the last period paid – always after an approval, see
[Ending on non-payment](#ending-on-non-payment). Without these days the person **stays a member** until you end the membership by
hand – on the person page under *Memberships*, for several people with the bulk action *End membership on …* of the list of people
(see above) –, best at the end of the last period paid: paid for 2026 but not for 2027, *End membership on 31.12.2026*.

The **income account** is required (since package 16): a new type has *Membership fees* preselected, and an empty income account
is not accepted – in the admin interface and by REST (422); MCP leaves an empty value out, so the account stays. A type created
over REST or MCP without `revenue_account` gets *Membership fees*. The update to package 16 sets every type without an income
account (or with one that no longer exists) to *Membership fees*; such types were booked on *Membership fees* before as well, so
the bookings do not change. Deleting an income account later (only one without bookings can be deleted) does the same for the
types that used it: they get *Membership fees* again. Example: the type *Supporting member* books on the account *Supporting
members*; that account is deleted before anything was booked on it → the type books on *Membership fees* from then on. The joining
fee is booked on the same account – the field is also shown for a type that has only a joining fee.

### The fee interval

Since package 17 every open-ended type has a **fee interval**: *monthly*, *quarterly*, *half-yearly* or *yearly* (the default;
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
every invoice ([Invoices](invoices.md)) and count from the due date of the invoice of the period.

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

Whether the invoices wait for an approval is a **switch of the type** since package 17b (148B): *Approve the invoices before they
are sent* (shown with *by itself …*, on for every type – also after the update). On, nothing of this type is invoiced before an
approver decides; each paying person is an item that can be left out, and **an item left out is not proposed again** (152B, see
[Automations](automations.md#approval-by-e-mail)). Off, the invoices of the type are made and sent at once. The automation
*Membership fees per period* therefore runs in the mode *automatic* (the update moves it there; with *approval required* set by hand
it still asks for everything); in one run the types without approval are invoiced and those with approval wait in one request.
More than *Maximum actions without approval* invoices in a run all wait for an approval.

```text
Type "Youth" quarterly, approval on · type "Adult" quarterly, approval off · run on 1 April

 01 Apr 06:30  Adult: 12 invoices "quarter 2", sent at once
               Youth: 30 paying people ──▶ one approval request
 02 Apr        the board approves, leaves out Kim ──▶ 29 invoices; Kim is not proposed again for quarter 2
```

An approval request keeps its periods also after the turn of the year: the list of 28 December with *Membership fee December
2027*, approved on 3 January, still invoices December (from the previous calendar year at most; a request expires after the days
of the approvals). Since package 18 (153B) the run in **January** also looks at the **last period of the previous year**, but only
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

Since package 17b (147C) the type chooses it: *Joining in the middle of a period* = *by months* (above, the default and the rule of
every type from before) or *full first period* – the first period is charged in full, whatever the day of joining (quarterly 30.00,
joining on 15 May: 30.00 for quarter 2). Months that another fee of the person covers are never charged twice either way.

All further periods are charged in full. Amounts are rounded to the cent (quarterly 25.00, 2 of 3 months: 16.67).

### Never twice

A day is paid once at most. A period only owes its months that are **not covered** yet:

- by a valid invoice of a membership fee of the person – of any type and interval, also a yearly fee invoiced before package 17
  and the fee as an instalment of an event (a cancelled invoice no longer covers: its period is due again);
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
| no fee in the year of joining (from the next full year) | nothing; the first fee is the one of the next year (since package 17) | joining on 15 March 2027: nothing for 2027, 60.00 for 2028 |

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

A type can have a **joining fee** – with its own switch *Charge a joining fee*, **independent of the membership fee** (since
package 17; a type without membership fee can have one as well). Its fields (amount, instalments, payment term) are shown only
when the switch is on; switched off the joining fee is 0. It is charged once when somebody joins, **in one or in up to 20
instalments**; the instalments are equal, the cents that do not divide go into the first one.

**The invoice comes at once** (since package 17): the standard automation *Joining fee invoice* (trigger *New membership*, mode
*automatic*; active on a new installation – an installation updated to package 17 gets it **switched off** (151B), so that the
update changes nothing by itself: switch it on under *Events → Automations*) makes an invoice of its own for the joining fee as soon as the membership is added – on the person page, by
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
- **Switched off** (*Events → Automations → Joining fee invoice*): the first instalment comes with the first invoice of the
  membership fees, as before package 17. Started by its button, the automation lists every membership whose first instalment is
  not invoiced yet and invoices them after the confirmation.
- **What a membership owes is fixed when it is added**: the membership takes the joining fee and the number of instalments of its
  type as they are that day. Changing the type later changes nothing for existing memberships. On *Add membership* (and in the
  API) the amount can be changed for this membership or set to 0, e.g. for somebody who joins again or for an honorary member.
  A [change of the type](#a-change-of-the-type) owes none.
- **Memberships from before version 0.34 and imported memberships owe no joining fee** – they joined before. The update to package
  17 sets the joining fee of types without membership fee to 0: they never charged one before. The same for the memberships of
  such a type that still had a joining fee of their own (from when the type had a membership fee, or typed in): 0, or – where
  instalments were invoiced already – no further instalment. Example: *Honorary* without membership fee, Una with 40.00 never
  invoiced → 0; Vic with 30.00 in 3 instalments, the first invoiced in 2025 → no second one. Nothing is invoiced after the update
  that was not invoiced before it.
- Somebody who leaves before all instalments are invoiced does not get the remaining instalments automatically: the year of leaving
  still gets its instalment, the years after it none. Charge the rest with a single invoice if the statutes say so.

### Payment terms per type

*Payment term of the membership fee* and *Payment term of the joining fee* (days until the invoice is due, 0–365) are set per type
and preset from the setting of the invoices (*Finance → Settings → Invoices*, *Payment term (days)*); empty means that setting.
Reminders and dunning count from the due date ([Invoices](invoices.md)). Example: membership fee 14 days, joining fee 30 days –
joining on 1 April: the joining fee invoice is due on 1 May, the April fee on 15 April. As every type has an invoice of its own
(150B), each invoice is due after the term of its type.

### The fees in the accounting

With the accounting on, a fee is income of the **accounting period of its fee period**: an invoice made before its period
whose period lies in a later accounting period – the January fee invoiced on 27 December, the yearly fee of 2028 invoiced in
autumn 2027 – books the income on *Deferred income* and moves it onto the income account on the first day of that accounting
period, like a deposit for a later event (see [Accounting](accounting.md#membership-fees-for-a-later-period)). Fees whose period lies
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

(Package 18.) A member who does not pay is reminded as with every invoice ([Invoices](invoices.md#5-reminders-deadlines-credit-notes)).
With **End on non-payment after … days after the last reminder** in the section *Membership fee* of a type, Kasmin proposes to end
the membership when an invoice of its fee is still unpaid that many days after its last reminder. Empty or 0 = off. A new type
suggests 14 days; the types of an installation from before package 18 are off until you enter days.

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
the due date* in the invoice settings ([Invoices](invoices.md#5-reminders-deadlines-credit-notes)). Without reminders after the due
date in the settings they count from the due date. A due date moved later (*Extend deadline*, e.g. for an agreed instalment plan)
resets the reminders after the due date (follow-up N1): nothing ends until the last reminder was sent **again** after the new due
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
note – the same way as *Cancel (credit note)* ([Invoices](invoices.md#credit-notes)): the credit note mirrors the invoice and is
booked on the cost centres its lines are on now, so moves of cost centres in between are followed as with every cancellation.
Also cancelled: the reminder fees of these invoices, and for a membership that never paid the unpaid invoice of its joining fee.
Example, monthly fee 10.00, 5 days: January paid, February unpaid (last reminder 22 February), the list of 27 February names
February; March is invoiced on 1 March, the approval comes on 2 March → last day 31 January, February and March are cancelled.

**Never came into effect in the form** (follow-up N1, 165B). A membership ended on the day before its first day can be edited and
saved as it is – e.g. first day 1 February, last day 31 January. The form allows exactly that day as the earliest last day of an
existing membership (*The last day can be the day before the first day at the earliest*); a new membership still needs a last day
on or after its first day. The same over REST (`PATCH /people/{id}/memberships/{number}`).

**Joining fee paid, fee never paid** (follow-up N1, 164B). A joining fee that is paid – in full or in part – counts as a payment: it
is never cancelled, and the membership is not quietly treated as "never came into effect". It is still listed, with a hint in its
line: *⚠ joining fee R-2027-0031 paid – it counts as a payment …*. A human decides: approve it (the membership never came into
effect, its last day is the day before its first day, the joining fee paid stays – refund it by hand if wanted), or leave it out
and decide by hand, e.g. end it on another day in the form of the membership. Example: joined on 15 January, joining fee 20.00
paid, January fee 10.00 never paid → the list names the member with the hint; approved, only the January invoice is cancelled.

**Not affected** – Kasmin checks it, such memberships are never on the list:

- an invoice with a **payment** – also a partial payment, also one on a later period: the member pays something, a human decides;
- **instalment plans**: the fee as an instalment of an event and the instalments of the joining fee never start it, and an invoice
  whose due date was moved counts from the new due date (above);
- **waived fees**: a cancelled invoice is not open. Cancelling an invoice of membership fees asks (152B): *invoice again* – the
  period is owed again and invoiced again – or *waive the fee* – the period counts as paid and is never invoiced or proposed again,
  also not as the instalment *membership fee* of an event ([Invoices](invoices.md#credit-notes));
- an **unclear payment** of the bank import that is **suggested** for one of these invoices (*Finance → Payments*): it may be the
  fee. The membership waits until the payment is assigned (then it is paid) or booked elsewhere – the next list shows how it is; on
  a list already, the approval ends nothing ("skipped: changed meanwhile");
- a membership that has **ended already** (last day before today, e.g. the member resigned at the end of January and still owes the
  fee of the year): its last day is not moved back and its invoices are not cancelled – the claim stays, a human decides. A last day
  in the future (resigned for 31 December) does not hold it;
- invoices of events and single invoices.

**The approval list.** The automation *End memberships on non-payment* (*Events → Automations*, daily 09:45, active) lists every
membership with its last day, the unpaid invoice with its open amount, the day it counts from and what is cancelled. The approvers
decide as for the payment reminders ([Automations](automations.md)): one click ends all of them, single ones can be left out – and
a membership left out is remembered and not proposed again while the item reads the same – the same last day, the same unpaid
invoice, the same invoices to cancel (152B). A further unpaid invoice (next year, next month) is another item and comes again. It
**never runs without an approval** – the mode *automatic* is not offered (REST/MCP: 422 on `mode`). Who may approve and presses *Run
now* sees the list first and decides with it; started over REST/MCP without the scope `approvals:decide` the run waits for the
approvers.

**Siblings on one invoice.** Two children of one legal guardian are on one invoice and both on the list. Approved together, both
end and the invoice is cancelled once. If one is left out, it stays a member and its fee is owed again – invoiced again by the
automation *Membership fees per period*, or with the next run of the year by hand. The list names them: "also on these invoices:
Jon Example, Kai Example (their fee is invoiced again)".

**Mails and log.** The member gets the mail *Membership ended on non-payment* (standard template of the group *Membership and
groups*, editable, see [Mail](mail.md#templates)), a child its legal guardians – by post for people who get letters. The
administrators get one summary per run (notification *Memberships ended (non-payment)*, by default at once, see
[Mail](mail.md#notifications-for-administrators)). The audit log has `membership.ended_on_nonpayment` per membership with the old and
the new last day, the invoice, the day it counted from, the days of the type and the cancelled invoices.

**After the end.** No run invoices the ended membership again: the yearly run by hand and *Membership fees per period* only invoice
periods in which a membership runs. If the money comes after all: set the last day back on the person page (*Memberships*, empty =
open) and invoice the fee again (run of the year or the automation of the periods); a payment of a cancelled invoice becomes a
credit of the paying person with a refund proposal.

**Changed meanwhile.** Between the list and the approval a payment may come in. Every entry is computed again under locks when it is
executed (the people first, as the runs of the fees do, then the invoices, as a payment does); with a payment or another last day it
is skipped ("skipped: changed meanwhile") and the next list shows the current state. An invoice of a later period made since the
list (the monthly fee of the 1st) is cancelled with it.

**After the update to package 18** nothing ends: existing types have no days. When you enter days for a type, the next list holds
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

Scopes `people:read` / `people:write`:

- `GET /people/{id}/memberships` – all memberships of a person with `status` (`running`, `future`, `ended`), `joining_fee` and
  `joining_fee_installments`.
- `POST /people/{id}/memberships` (`type` = id or name, `starts_on` default today, `ends_on`, optional `joining_fee` and
  `joining_fee_installments`; default those of the type, `0` waives it). A running membership of another type ends the day
  before (change of the type; the answer lists it with its new `ends_on`); the same type again or a membership that begins on
  or after `starts_on` answers 422 (field `type`).
- `PATCH /people/{id}/memberships/{number}` (`ends_on` = the last day, `null` lets it run again; `starts_on` corrects the first
  day; an overlap with any other membership answers 422), `DELETE /people/{id}/memberships/{number}` (a membership entered by
  mistake).
- `POST /memberships/end` (`people` = list of person ids, `ends_on`, optional `type`): *End membership on …*; the answer counts
  `ended`, `later` and `people`.
- Membership types: `joining_fee`, `joining_fee_installments`, `first_year` (`full`, `cutoff`, `monthly`, `none`), `first_year_from`
  (`MM-DD`, e.g. `07-01`) and `first_year_percent` in `GET|POST /membership-types` and `PATCH /membership-types/{type}`; since
  package 17 `fee_interval` (`month`, `quarter`, `half_year`, `year`), `fee_run` (`manual` – only yearly –, `start`, `before`),
  `fee_run_days`, `fee_due_days` and `joining_fee_due_days` (`null` = the setting of the invoices). `fee_run` `manual` with a
  shorter interval answers 422 (field `fee_run`), `before` without days 422 (field `fee_run_days`). Example:
  `PATCH /membership-types/Member` with `{"fee_interval": "quarter", "fee": 30, "fee_run": "before", "fee_run_days": 14,
  "fee_due_days": 21}` – a fee of 30.00 per quarter, invoiced 14 days before each quarter, due after 21 days.
  Package 18: `nonpayment_end_days` – days after the last reminder until an unpaid fee ends the membership (1–365, with approval);
  `null` or `0` = off, also the default of a type created over REST/MCP (the form suggests 14). MCP switches it off with `0`.
  Only for open-ended types with a membership fee; otherwise it is saved as `null`. Package 17b: `first_period` (`months`,
  `full`; 422 for anything else) and `fee_approval` (boolean).
- Automations (scope `automations:write`): the standard automations *Membership fees per period* (`membership_period_invoices`,
  setting `send`) and *Joining fee invoice* (`joining_fee_invoices`, trigger `on_membership_added`, setting `send`) are changed and
  started like every other ([Automations](automations.md)). *End memberships on non-payment* (`membership_nonpayment`, package
  18) has no settings and never runs without approval: `mode` `automatic` answers 422. The list: `POST
  /automations/membership_nonpayment/preview` (MCP `preview_automation`, scope `automations:read`), each item with `key`
  (`membership:<id>:<last day>`), `label` (name – type) and `details`; started with `POST /automations/membership_nonpayment/run`
  (`automations:run`); approved with `POST /automation-runs/{id}/decision` with `{"decision": "approve", "excluded":
  ["membership:17:2026-12-31"]}` (scope `approvals:decide`, MCP `decide_approval`) – everything but the excluded items ends.
- MCP: `list_memberships`, `add_membership`, `update_membership`, `delete_membership`, `end_memberships`,
  `list_membership_types`, `create_membership_type`, `update_membership_type`.

Example: `POST /memberships/end` with `{"people": ["01J…", "01K…"], "ends_on": "2027-12-31", "type": "Member"}`.

Example of a change of the type: `POST /people/01J…/memberships` with `{"type": "Honorary member", "starts_on": "2027-04-01"}`
on 15 March 2027 answers 201 with

```json
{"data": [
  {"id": 42, "name": "Honorary member", "starts_on": "2027-04-01", "ends_on": null, "status": "future"},
  {"id": 17, "name": "Member", "starts_on": "2020-01-01", "ends_on": "2027-03-31", "status": "running"}
]}
```

(shortened: every item has all the fields of `GET`).

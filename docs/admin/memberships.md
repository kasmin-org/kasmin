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

The filter **Membership** finds people by the state of their membership **on a day** (empty = today), of one type or of any:

| State | Who is found |
|---|---|
| running | a membership runs on the day |
| ended | a membership ended before the day, and none runs on it |
| begins later | a membership begins after the day |
| no membership | no membership runs on the day (also people who never had one) |

Example: *running · Member · 31.12.2026* lists everybody who was a member at the end of 2026 – also those who left since.

### End membership on …

Select people in the list, *Bulk actions → End membership on …*: a day and optionally a type. Every membership that still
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

*People → Membership types*: the name (unique), the **duration**, whether members of the type pay a fee (**Membership fee**), the
**yearly fee**, what it is booked on (the **income account** and the cost centre, see [Accounting](accounting.md)), the **fee in
the year of joining** and the **joining fee**.
The automation *Membership fees* (*Events → Automations*, run by hand with a confirmation) makes one invoice per paying
person (for a child its legal guardian, see [Families](families.md), otherwise the member) for a year with every fee
that is due and not invoiced yet – two children of the same legal guardian are on one invoice. It can be run again
at any time during the year: it only invoices what is still missing (e.g. members who joined since the last run).

The **duration** of a type is *open-ended* or *for the duration of an event* (since package 16; until then the field was called
*Valid for*, with the options *a calendar year* and *the duration of an event* – the types and their memberships stay as they
were). An **open-ended** membership runs until it is ended (everything in this section); with *Membership fee* on, one fee per
calendar year is charged in the yearly run of the fees. Members of a type **for the duration of an event** (since 0.38) come only
from registrations, for the days of one event, never in the yearly run and without a joining fee – see
[Membership for the duration of an event](event-memberships.md). The duration cannot be changed once the type has memberships.
The filter *Membership* of the list of people can leave them out (*Kind of membership*: *open-ended only*).

**Membership fee** (since package 16; until then *Pays a fee*): members of the type pay a fee – for an open-ended type one per
calendar year in the yearly run, for a type for the duration of an event one per event. Who does not pay **stays a member**:
Kasmin reminds as with every invoice ([Invoices](invoices.md)), but does not end the membership by itself. End it by hand – on
the person page under *Memberships*, for several people with the bulk action *End membership on …* of the list of people (see
above) –, best at the end of the last year paid: paid for 2026 but not for 2027, *End membership on 31.12.2026*.

The **income account** is required (since package 16): a new type has *Membership fees* preselected, and an empty income account
is not accepted – in the admin interface and by REST (422); MCP leaves an empty value out, so the account stays. A type created
over REST or MCP without `revenue_account` gets *Membership fees*. The update to package 16 sets every type without an income
account (or with one that no longer exists) to *Membership fees*; such types were booked on *Membership fees* before as well, so
the bookings do not change. Deleting an income account later (only one without bookings can be deleted) does the same for the
types that used it: they get *Membership fees* again. Example: the type *Supporting member* books on the account *Supporting
members*; that account is deleted before anything was booked on it → the type books on *Membership fees* from then on.

### The fee in the year of joining

The rule of the type decides what somebody pays for the year in which the membership **begins** (its first day). All later years
pay the full yearly fee. The last day of a membership does not change the fee: a fee is per started year.

| Rule | In the year of joining | Example: yearly fee 60.00 |
|---|---|---|
| full fee | the whole fee | joining on 20 November: 60.00 |
| a part from a day of the year | from that day on the share in percent, before it the full fee | *50 % from 01.07*: joining on 30 June: 60.00 · on 1 July: 30.00 · on 15 December: 30.00 |
| by months | the months from the month of joining to December | joining on 20 January: 12/12 = 60.00 · on 15 March: 10/12 = 50.00 · on 1 December: 1/12 = 5.00 |

The share from a day can also be 0 %: *0 % from 01.10* means that whoever joins in the last quarter pays nothing for that year.
Amounts are rounded to the cent: a yearly fee of 50.00 by months from March is 10/12 × 50.00 = 41.67. The invoice line names
the share: *Membership fee 2027 – Kim Example (50 % from 1 July)* or *(10 of 12 months)*.

**Months or a day?** Monthly is the fairest and needs no decision about a day; a day (often "half from 1 July") is easier to
explain at the general assembly and is what many statutes say. Both can be chosen per type.

### The joining fee

A type can have a **joining fee**: an amount charged once when somebody joins, **in one or in up to 20 yearly instalments**. The
instalments are equal; the cents that do not divide go into the first one:

```
joining fee 2,500.00 in 3 yearly instalments (first day of the membership: 1 April 2027)

  yearly run 2027 ──▶ Membership fee 2027 ................  60.00
                      Joining fee (instalment 1 of 3) .... 833.34
  yearly run 2028 ──▶ Membership fee 2028 ................  60.00
                      Joining fee (instalment 2 of 3) .... 833.33
  yearly run 2029 ──▶ Membership fee 2029 ................  60.00
                      Joining fee (instalment 3 of 3) .... 833.33
  yearly run 2030 ──▶ Membership fee 2030 ................  60.00      (joining fee paid off: 2,500.00)
```

- The joining fee is a **line of its own** on the invoice of the membership fees (kind *joining fee*), booked on the income
  account and the cost centre of the type – the same as the yearly fee. A joining fee without a yearly fee (yearly fee 0) works
  as well: the invoice then has only the joining fee.
- **At most one instalment per year.** If the run of a year was skipped, the next run charges the next instalment – nothing is
  lost, it only takes a year longer. A cancelled invoice (credit note) makes its instalment due again.
- **What a membership owes is fixed when it is added**: the membership takes the joining fee and the number of instalments of its
  type as they are that day. Changing the type later changes nothing for existing memberships. On *Add membership* (and in the
  API) the amount can be changed for this membership or set to 0, e.g. for somebody who joins again or for an honorary member.
  A [change of the type](#a-change-of-the-type) owes none.
- **Memberships from before version 0.34 and imported memberships owe no joining fee** – they joined before. A type without fee
  (*Membership fee* off) charges no joining fee either.
- Somebody who leaves before all instalments are invoiced does not get the remaining instalments automatically: the run of a
  year invoices the memberships that run on at least one day of that year – the year of leaving still gets its instalment, the
  years after it none. Charge the rest with a single invoice if the statutes say so.

### Example of a whole year

Type *Member*: yearly fee 40.00, *50 % from 01.07*, joining fee 30.00 in one instalment. The run of 2027 in October finds:

| Person | First day | Lines of the invoice 2027 |
|---|---|---|
| Alex (member since 2019) | 2019-03-01 | Membership fee 2027: 40.00 |
| Bo (joined in spring) | 2027-04-15 | Membership fee 2027: 40.00 · Joining fee: 30.00 |
| Cleo (joined in summer) | 2027-08-01 | Membership fee 2027 (50 % from 1 July): 20.00 · Joining fee: 30.00 |
| Dana (joins next year) | 2028-01-01 | – (the membership has not begun in 2027) |

In 2028 all four pay 40.00, Dana also the joining fee of 30.00.

### Limits

- The fees of a year count **one yearly fee per person**: the one of the membership that began first among those whose type has
  a yearly fee. Somebody who changes from *Child* to *Member* in the middle of the year pays the fee of the first type for that
  year, and the new type from the next year on. A membership without a yearly fee (e.g. *paid for life*) never hides the fee of
  another type. A **joining fee** is owed by each membership that has one, also by a second membership of the year.
- The fee as an instalment of an event (*kind: membership fee* in the instalments of an event) is always the full yearly fee; the
  rule of the first year and the joining fee belong to the yearly run.
- Kasmin does not end memberships by itself (e.g. after an unpaid fee) – only a [change of the type](#a-change-of-the-type) ends
  the running membership; use *End membership on …*.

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
- Membership types: `joining_fee`, `joining_fee_installments`, `first_year` (`full`, `cutoff`, `monthly`), `first_year_from`
  (`MM-DD`, e.g. `07-01`) and `first_year_percent` in `GET|POST /membership-types` and `PATCH /membership-types/{type}`.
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

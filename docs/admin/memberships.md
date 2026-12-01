# Memberships

*People → person → Memberships* and *People → Membership types*. A membership says that a person is a member of a
**membership type** (e.g. *Member*, *Supporting member*, *Board*) from a first day to a last day. Memberships decide who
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

Two memberships **of the same type** never overlap. Somebody who leaves on 30 June and comes back on 1 September has two
memberships of the type: 2020-01-01 to 2027-06-30 and from 2027-09-01. Memberships of **different** types may run at the
same time (*Member* and *Board*). An overlap is refused with a message in the admin interface and with 422 (field `type`)
in the API.

## On the person page

The tab *Memberships* lists every membership with type, first day, last day and its status (running, begins later,
ended). Who may see people (view) sees it; who may change people (edit) can

| Action | What happens |
|---|---|
| *Add membership* | type, first day (default today), optional last day and – for types with a joining fee – the joining fee of this membership (see below) |
| *End membership* | the last day, default today; shown while a membership has no last day or one in the future |
| *Edit* | corrects the first or the last day (an empty last day lets an ended membership run again – if no other one of the type follows) |
| *Delete* | for a membership entered by mistake; it disappears from the history. To end a membership, give it a last day |

Every change is in the audit log (*Membership.created*, *.updated*, *.deleted*).

A **member number** is a custom field of the type *Automatic number*; given out *with the first yearly membership* (the default), a
person gets the next number when its first membership of a yearly type is added – on the person page, by the API, MCP or an import alike (see
[Custom fields](person-fields.md), section *Automatic numbers*).

## In the list of people

*People → People* shows three columns, which can be hidden: **Membership** (the type; *(ended)* or *(begins later)* when it
is not running), **Member since** and **Member until**. A row shows one membership: the running one (of several, the one that
began first), else the one that begins next, else the last one that ended.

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
membership began next month was already in the group). Groups by rules are recalculated every hour, when they are saved and
before every mailing – a membership that begins on 1 January puts the person into the group on 1 January.

## Membership types and fees

*People → Membership types*: the name (unique), whether members of the type pay a fee, the **yearly fee**, what it is booked on
(income account and cost centre, see [Accounting](accounting.md)), the **fee in the year of joining** and the **joining fee**.
The automation *Membership fees* (*Events → Automations*, run by hand with a confirmation) makes one invoice per paying
person (for a child its paying legal guardian, see [Families](families.md), otherwise the member) for a year with every fee
that is due and not invoiced yet – two children with the same paying legal guardian are on one invoice. It can be run again
at any time during the year: it only invoices what is still missing (e.g. members who joined since the last run).

A type is **valid for** *a calendar year* (everything in this section) or *the duration of an event* (since 0.38): members of such
a type come only from registrations, for the days of one event, never in the yearly run and without a joining fee – see
[Membership for the duration of an event](event-memberships.md). *Valid for* cannot be changed once the type has memberships.
The filter *Membership* of the list of people can leave them out (*Kind of membership*).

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
- **Memberships from before version 0.34 and imported memberships owe no joining fee** – they joined before. A type without fee
  (*Pays a fee* off) charges no joining fee either.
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
- Kasmin does not end memberships by itself (e.g. after an unpaid fee); use *End membership on …*.

## REST API and MCP

Scopes `people:read` / `people:write`:

- `GET /people/{id}/memberships` – all memberships of a person with `status` (`running`, `future`, `ended`), `joining_fee` and
  `joining_fee_installments`.
- `POST /people/{id}/memberships` (`type` = id or name, `starts_on` default today, `ends_on`, optional `joining_fee` and
  `joining_fee_installments`; default those of the type, `0` waives it). An overlap with a membership of the same type answers 422.
- `PATCH /people/{id}/memberships/{number}` (`ends_on` = the last day, `null` lets it run again; `starts_on` corrects the first
  day), `DELETE /people/{id}/memberships/{number}` (a membership entered by mistake).
- `POST /memberships/end` (`people` = list of person ids, `ends_on`, optional `type`): *End membership on …*; the answer counts
  `ended`, `later` and `people`.
- Membership types: `joining_fee`, `joining_fee_installments`, `first_year` (`full`, `cutoff`, `monthly`), `first_year_from`
  (`MM-DD`, e.g. `07-01`) and `first_year_percent` in `GET|POST /membership-types` and `PATCH /membership-types/{type}`.
- MCP: `list_memberships`, `add_membership`, `update_membership`, `delete_membership`, `end_memberships`,
  `list_membership_types`, `create_membership_type`, `update_membership_type`.

Example: `POST /memberships/end` with `{"people": ["01J…", "01K…"], "ends_on": "2027-12-31", "type": "Member"}`.

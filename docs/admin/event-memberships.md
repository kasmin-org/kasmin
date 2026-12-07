# Membership for the duration of an event

Many clubs let people who are not members take part in an event – a vision quest, an open evening, a course – but for legal
reasons the participants have to be members **for the duration of the event**, often for a small fee. Kasmin makes them members
automatically, for exactly the days of the event, and keeps their consent, instead of a list on paper and an end date typed in
by hand afterwards.

## How it works in short

1. *People → Membership types*: a type with **Duration: for the duration of an event** (until package 16 *Valid for*), e.g.
   *Extraordinary member (event)*, with its fee (e.g. 5.00), the income account and cost centre of the fee, and the **text of the
   consent**.
2. *Events → edit event → Roles*: per role, **Membership for the duration** = this type. Who is **no member on the first day** of
   the event (no running open-ended membership – honorary members without a fee count as members too) becomes a member of
   the type from the first to the last day.
3. Per event, **Fee of the membership for the duration**: *part of the price* (the rest of the price is price − fee) or *in
   addition to the price*.
4. The registration form asks for the **consent** (required); the fee is a line of its own on the invoice of the **first
   instalment**.

```
registration          invoice of the          first day                 last day
accepted              first instalment        of the event              of the event
   │                      │                       │                          │
───●──────────────────────●───────────────────────●══════ member ════════════●──────────▶ time
   │ the membership is    │ "Membership fee for   │ the membership           │ it ends with
   │ made (begins later)  │  the duration … 5.00" │ applies                  │ the event
```

## When the membership comes, moves and goes

| What happens | The membership |
|---|---|
| The registration is **accepted** (registered, confirmed) | is made at once, from the first to the last day of the event; until the first day it *begins later* |
| On the **waitlist**, an **offer**, an open **request** | none yet – it comes when the place is taken or the request confirmed |
| **Cancelled before** the first day | is **deleted** (it never applied) |
| **Cancelled on or after** the first day | **ends on the day of the cancellation** |
| The event is **moved** | moves with it (first and last day); if the person is a member on the new first day and the event has not begun, it is deleted; if another membership begins during the new days, it ends the day before |
| Another membership of the person **begins during the event** (also one that already existed when the registration was accepted) | ends the day before; when the other one goes again, it runs on to the last day – also while the event is running (84B), see below |
| The person becomes a member of an open-ended type **before** the event (on or before its first day) | is deleted: a member needs none |
| The person becomes a member of an open-ended type **during** the event (it has begun) | ends the day before the open-ended membership begins – a [change of the type](memberships.md#a-change-of-the-type) |
| The role gets another type, or none | follows for every registration of the role |
| The person comes to **another event** | gets another membership: every event makes its own (and its own fee) |

Every membership is in the audit log (*Membership.created*, *membership.for_event*, *.updated*, *.deleted*). The person page
shows it in the tab *Memberships* with *for &lt;event&gt;*; such a type cannot be chosen there by hand – memberships of it only come
from registrations (an application form and the import of people take open-ended types only).

Memberships for the duration of an event are **never** part of the yearly run of the membership fees, owe **no joining fee**
(the type has none) and do **not** count as the *first open-ended membership* for an automatic member number (they do with
the setting *first membership, also for the duration of an event*, see [Custom fields](person-fields.md)).

**One membership at a time.** A person has at most one membership on any day, whatever its type (see
[Memberships](memberships.md#one-membership-at-a-time)). A membership for the duration of an event is therefore **not made when
another membership covers the first day** – of an open-ended type or for another event, also of another type: somebody at two events
on the same days gets one membership (and pays the fee of each event). **Another membership that begins during the event ends it
on the day before** – when it is made, when the event is moved and when the other membership is added; when the other one goes
again, it runs to the last day of the event again – also when the other one is the membership of another event that is
cancelled or moved away, and (since 0.65, 84B) also when the event **is running already**. The audit log records
*membership.ended_before_other* with the last day, the other membership and the event. Example with numbers:

```text
Robin, no member; two events with a membership for their duration
  Vision quest  2027-06-10 – 2027-06-13   type "Extraordinary (event)"  → membership 2027-06-10 – 2027-06-13, fee 5.00
  Course        2027-06-12 – 2027-06-14   type "Course guest (event)"   → no membership (12 and 13 June are covered), fee 3.00
Robin becomes a Member from 2027-06-12 (during the vision quest, which has begun)
                                                                        → the event membership ends on 2027-06-11
```

An event moved over an open-ended membership that begins in its middle keeps its membership for the duration up to the day before:

```text
Sam, registered for the camp 2027-07-10 – 2027-07-20  → membership for the duration 2027-07-10 – 2027-07-20
Sam becomes a Member from 2027-09-01
The camp is moved to 2027-08-25 – 2027-09-05           → membership for the duration 2027-08-25 – 2027-08-31
                                                         (audit log: membership.ended_before_other)
The camp is moved back to July                         → 2027-07-10 – 2027-07-20 again
```

**While the event is running (84B, since 0.65).** Until 0.64 only an event that had not begun followed when the other
membership went away: once the event was running, the membership stayed cut, and the person took part for the rest of the
event without a membership (no insurance cover of the members, for example). Now the cut is taken back as well – the
membership runs to the last day of the event again, or to the day before a membership that still begins during the event.
The audit log records *membership.cut_taken_back* with the new and the old last day and the event.

```text
Kim, no member; camp 2027-07-10 – 2027-07-20 with a membership for its duration
  2027-07-12  (camp running) an administrator adds "Member" from 2027-07-12
                → camp membership 2027-07-10 – 2027-07-11 (change of the type)
  2027-07-13  the open-ended membership was a mistake and is deleted
                → camp membership 2027-07-10 – 2027-07-20 again (membership.cut_taken_back)

Lou, "Member" from 2027-07-15; camp 2027-07-10 – 2027-07-20
  registered      → camp membership 2027-07-10 – 2027-07-14 (membership.ended_before_other)
  2027-07-12      the open-ended membership is moved to begin on 2027-07-18
                  → camp membership 2027-07-10 – 2027-07-17
```

Limits – only a **cut** is taken back. Kasmin takes back an end only when the membership ends exactly where the last cut by
another membership left it (audit log *membership.ended_before_other* or *membership.type_changed*):

- A membership an administrator **ended by hand** during the event stays ended.
- A registration **cancelled** during the event keeps its end on the day of the cancellation.
- An event that **is over** is not changed afterwards: the history of the memberships stays as it was on the last day.
- Nothing is made, deleted or moved to other days while the event is running; other overlaps appear on the system status page.

Older versions kept such overlaps; the update that brings this rule ends each of them the same way and names the number in the report
of the update (*Memberships for the duration of an event that overlapped a membership beginning during the event: 3 now end on
the day before it begins*). Overlaps of other kinds stay on the system status page
([Memberships at the same time](memberships.md#memberships-at-the-same-time-from-older-versions)) and are corrected by hand.

## The fee on the invoice

The fee of the type is a **line of its own on the invoice of the first instalment** of the payment plan, below the line of the
person, booked on the **income account and cost centre of the membership type** (not on those of the instalment):

```
Vision quest 2027: price 150.00, deposit 50.00 (first instalment), balance = the rest; membership fee 5.00

                                 part of the price             in addition to the price
Invoice "Deposit"
  Deposit – Robin Quest ............ 50.00 ..................... 50.00
  Membership fee for the duration
  of the event – Robin Quest ........ 5.00 ...................... 5.00
                                    ─────                       ─────
                                     55.00                       55.00
Invoice "Balance"
  Balance – Robin Quest ............ 95.00   (150 − 5 − 50) ..... 100.00  (150 − 50)
                                   ═══════                     ═══════
Robin pays in all                   150.00                      155.00
```

- **No line for members**: who is a member on the first day pays the price only (*part of the price*: the balance is then
  100.00).
- **No line for a place of 0** – a role with price 0, or a reduced place of 0 (e.g. a fund pays): the person is a member for the
  duration all the same.
- A free evening with a fee of 5.00: price of the role 5.00, *part of the price*, one instalment *rest*: the invoice holds only
  the membership fee (5.00).
- *Part of the price* is **never more than the price**: a reduced place of 3.00 with a fee of 5.00 costs 3.00, all of it the fee
  (deposit 0.00, fee 3.00). *In addition to the price* it is always the fee of the type (3.00 + 5.00).
- **Cancelled before the first day** (RL7, package 09): the membership is deleted, and its line **goes with it** – also from a
  first instalment that is not paid back. The correction of the invoice (proposed under *Automations*) holds the instalment
  without the fee: a deposit of 50.00 + 5.00 becomes 50.00.
- **Cancelled on or after the first day**: the membership applied, the line stays as long as the instalment is not paid back;
  with a refundable first instalment it goes with it.
- The fee of a type is changed in *Membership types*; lines already invoiced stay.

## The consent

The text of the type (empty = the standard text *By registering I am a member of the club for the duration of the event
(…). I have received the statutes.*) is a **required checkbox** wherever somebody registers who is no member on the first day:

- in the **portal** (registering oneself or a child – then the legal guardian consents),
- in **public forms** of the kind *Event* – always, because the person is not known yet; for somebody who turns out to be a
  member, no consent is kept (and no membership made),
- in the public API (`GET /public/forms/{slug}` shows `membership_consent`, `POST` needs `"membership_consent": true`).

Kasmin keeps with the registration **when** the consent was given (for a public form: when the form was sent), **by whom** and
the **text as it was shown**. When the team registers somebody in the admin interface or via the API, *The person consented
(e.g. on paper)* records it the same way.

The list **Members for the duration of the event** (*Events → Lists*) shows everybody in such a role: name, role, the membership
(type, first and last day – or *member already*), when and by whom the consent was given, and its text. It replaces the list on
paper; it can be exported as PDF, XLSX or CSV like every list.

**Consent missing** (review of the roles, RL8; package 09): a membership can come without a consent in special cases – the
open-ended membership ends before the first day, the role gets its type after the registrations, the team registers without the tick
*The person consented*, a place offered is accepted, the role is changed. The list then shows *Consent missing* in the column
*Consented on*. Ask the person (or its legal guardians) and record the consent with *Record the consent* in the menu of the
registration (*Events → Participants*; REST `PATCH /participations/{id}` with `membership_consent: true`, MCP
`update_participation_status`): the text of the type, now, by you. A request for the consent in the portal or by mail is not
built yet.

## Leaving them out of lists and figures

- *People → People*, filter **Membership**: *Kind of membership* = *open-ended only* leaves members for the duration of
  an event out (or shows only them).
- *Statistics → Members on a day*: members by type on a day; members for the duration of an event only with *Count members for the
  duration of an event*.
- The group rule *Membership* is about one type: choose an open-ended type, and members for the duration are not in the group.

## REST API and MCP

- Membership types: `validity` – the field *Duration* – (`year` = open-ended, `event` = for the duration of an event; fixed once
  the type has memberships), `consent_text` and the shown `consent` in `GET|POST /membership-types`,
  `PATCH /membership-types/{type}`; MCP `create_membership_type`, `update_membership_type`.
- Events: `membership_fee` (`included`, `extra`) and per role `event_membership_type` (id or exact name of such a type) in
  `GET|POST /events`, `PATCH /events/{id}`; MCP `create_event`, `update_event`.
- `GET /people/{id}/memberships` shows `validity`, `participation`, `event` and `event_title`; `POST` refuses a type for the
  duration of an event (422).
- `POST /events/{id}/registrations` with `"membership_consent": true` records a consent given elsewhere; participations show
  `membership_consent_at`. MCP `register_participant` (`membership_consent`).
- `GET /events/{id}/lists/event_members` (MCP `get_event_list` with `event_members`); `GET /statistics` with `members_on` and
  `event_members` (`people:read`; MCP `get_statistics`).
- Invoice lines of the fee have `kind` = `event_membership`.

## Example: vision quest

A club holds a vision quest of four days (10–13 June 2027) for 150.00; whoever is not a member pays 5.00 of it as the fee of an
extraordinary membership for the duration.

1. Membership type *Extraordinary (event)*: for the duration of an event, fee 5.00, income account *Extraordinary members*,
   consent *By registering I am an extraordinary member of the club for the duration of the vision quest. I have received the
   statutes.*
2. Event *Vision quest 2027*: role *Vision seekers* (registers itself, 150.00, *Membership for the duration* = *Extraordinary
   (event)*), role *Team* (team only, no type); fee *part of the price*; payment plan deposit 50.00 and the rest.
3. Robin (no member) registers in the public form, ticks the consent and confirms the address: Robin is a member from 10 to 13
   June; the deposit invoice holds 50.00 + 5.00, the balance 95.00. Ann (a member of the club) pays 50.00 and 100.00 and gets no
   membership.
4. Robin cancels on 11 June: the membership ends on 11 June, the fee of 5.00 stays on the deposit invoice. Had Robin cancelled
   in May, the membership would have been deleted and the correction of the deposit invoice would hold 50.00 without the fee.

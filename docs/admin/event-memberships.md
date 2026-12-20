# Membership for the duration of an event

Many clubs let people who are not members take part in an event – a camp, an open evening, a course – but for legal reasons
the participants have to be members **for the duration of the event**, often for a small fee. Kasmin makes them members
automatically, for exactly the days of the event, and keeps their consent.

## How it works in short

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

## When the membership comes, moves and goes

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

A person has at most one membership on any day ([Memberships](memberships.md#one-membership-at-a-time)): somebody at two
events on the same days gets one membership and pays the fee of each event. The person page lists the membership with the
name of the event; it is changed through the registration, not by hand. An event that is over is not changed afterwards.

## The fee on the invoice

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

## The consent

The text comes from the membership type (*Add more functions → Text of the consent for events*; empty = the standard text).
It is a **required checkbox** wherever somebody registers who is no member on the first day: in the portal (for a child the
legal guardian consents) and in public forms of the kind *Event*. Kasmin keeps with the registration when the consent was
given, by whom, and the text as it was shown. When the team registers somebody, *The person consented to the membership for
the duration (e.g. on paper)* records it the same way.

The list **Members for the duration of the event** (tab *Lists* of the event) shows everybody in such a role: the
membership, when and by whom the consent was given, and its text. *Consent missing* there means the membership came without
one (e.g. the role got its type after the registrations); record it with *Record the consent* in the menu of the
registration.

## Telling them apart in lists and figures

- *People → People*, filter **Membership**: *Memberships for the duration of an event* count, are left out, or are shown
  alone; the column names the event. With a period the filter answers "who was a member in 2015?"
  ([Memberships](memberships.md#in-the-list-of-people)).
- *Events → Statistics*, block *Members*: rows of their own, and a row for who was a member only for the duration of an event.
- Groups by the rule *Membership* never contain them.

## REST API and MCP

- Events: `membership_fee` (`included`, `extra`) and per role `event_membership_type` (id or exact name of a membership
  type) and `event_membership_fee` in `GET|POST /events`, `PATCH /events/{id}`; MCP `create_event`, `update_event`.
- Membership types: `consent_text` and the shown `consent`.
- `GET /people/{id}/memberships` shows `participation`, `event` and `event_title` for such a membership.
- `POST /events/{id}/registrations` with `"membership_consent": true` records a consent given elsewhere; `PATCH
  /participations/{id}` with `membership_consent: true` records one later.
- `GET /events/{id}/lists/event_members`; `GET /statistics` with `members_on` and `event_members`.
- Invoice lines of the fee have `kind` = `event_membership`.

## Example: holiday camp

A club holds a camp of eight days (1–8 August 2027) for 150.00; whoever is no member pays 5.00 of it as the fee of an
associate membership for the duration.

1. Event *Holiday camp 2027*: role *Children* (150.00); *Membership for the duration of the event*: type *Associate member*,
   fee 5.00, *part of the price*; payment plan deposit 50.00 and the rest.
2. Robin (no member) is registered, the legal guardian ticks the consent: Robin is an associate member from 1 to 8 August;
   the deposit invoice holds 50.00 + 5.00, the balance 95.00. Ann, a regular member, pays 50.00 and 100.00 and gets no
   membership.
3. Years later the list of people still answers who was a member in 2027: Robin is found, with *Associate member – Holiday
   camp 2027*.

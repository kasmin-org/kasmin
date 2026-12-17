# Choosing people: the one field

The short version is in [Groups → Choosing people in forms](../admin/groups.md#choosing-people-in-forms). This page explains
what the field lists, whom it shows to whom, and why it stays fast with thousands of people.

## 1. Where it is used

Every field of the administration that asks for people uses it: payer of a single invoice, person of an advance, of an
expense claim, of a flat rate and of an overpayment, the person of a booking in the journal, participants (add, offer a
place), members and waitlist of a group, legal guardians and children, the organiser of an event, and the single
recipients of a mailing. Only the last one chooses several people; there the field also offers the events.

## 2. What it lists

```text
 field opened, nothing typed                       typing "ma"
 ┌─────────────────────────────────────┐           ┌──────────────────────────────────────────┐
 │ EVENTS (choosing several only)      │           │ Event: Holiday camp 2027 · 48 participants│
 │  Holiday camp 2027 · 48 participants ▸│           │ Ben _Ma_ier · Board, Counsellors         │
 │ Board                 choose all 7  │           │ _Ma_ra Ash                               │
 │  ✓ Ben Maier                        │           └──────────────────────────────────────────┘
 │    Ann Zed                          │             every person once, groups in grey,
 │ Counsellors           choose all 12 │             the found part underlined
 │  ✓ Ben Maier   (in both groups)     │
 │ No group                            │
 │    Dan Moor … show 100 more …       │
 └─────────────────────────────────────┘
```

- **Headings are the groups kept by hand** (kind *manual*, not belonging to an event), sorted by name. Groups with rules and
  groups of an event are no headings: groups with rules can be large and overlap with everything; groups of an event appear
  under the event.
- **Within a group** people are sorted by last name, then first name. A person in several groups appears in each; a chosen
  person is ticked wherever it appears. *No group* holds everybody without a group by hand.
- **Per group 20 people**, then *show N more …* adds up to 100 at a time.
- **The search** looks for every word in the first name, the last name or the e-mail address (all words must match:
  "ann mai" finds Anna Maier, not every Anna). At most 30 people; more hits say "please search more precisely".
- **Events** (only when choosing several people): running ones first, then coming ones, then those that ended in the last 12
  months (newest first), at most 30. The search finds older events as well ("Event: …"). The number counts participants with
  the statuses registered, confirmed and attended. The arrow shows the statuses that occur (with their number, including
  waitlist or cancelled) and the groups of the event.

## 3. A fixed list – and the dynamic fields of a mailing

A click on a group, an event, a status or a group of an event takes the people who are in it **at that moment**, one by one.
Who joins the group later is not added; everybody taken can be removed again on its own.

The mailing form keeps its dynamic fields: *Groups*, *Event* and *Status* (with OR/AND) work out the recipients only when the
mailing is prepared and sent ([Mailings](mailings.md)). The field *Single people* adds people on top:

| Way | When the recipients are worked out | Example |
|---|---|---|
| *Groups* / *Event* / *Status* | when preparing and sending | a registration made tomorrow still gets the mailing |
| *Single people* (also by clicking a group or event in it) | at the click | the 48 participants of today, nobody added later |

## 4. Rights: no names and no numbers beyond them

- A role with *People: view* sees everybody. Fields of other areas also show everybody to a role with full access to that
  area: the finance fields (invoices, advances, expense claims, overpayments, journal) with *Finance*, the organiser of an
  event with *Events*, the mailing recipients with *Mailings* – as before this field existed.
- Every other role sees the people of its own events (the same rule as the list of people) and itself.
- Flat rates: who may not see people chooses only from the team of the event.
- Groups and events count only the people the role may see. A group without any of them is left out entirely – its name
  would already tell something. Events are only those the role may see (as in the list of events).
- Anonymised people are never offered.
- The browser only sends ids. When the form is saved, every id is checked against the same rules again; a forged id is
  refused with "The choice contains people you may not choose here".

## 5. Safe display

Names, groups and event titles are always shown as text (Alpine `x-text`), never as HTML. The underlined part of a hit comes
from the server as a separate piece of text with a flag; the browser only underlines it. A person called `<b>Jürgen</b>`
is shown exactly like that.

## 6. Speed with many people

Simple hosting allows 30 seconds and 128 MB per request; the field needs far less, whatever the number of groups:

| Request | Queries | What is loaded |
|---|---|---|
| open (no search) | 4 + 2 for events | ids of the people in alphabetical order; the groups by hand; the memberships of today (two numbers per row); names only of the people shown (at most 20 per group); events with their number of participants in one query |
| show N more | 4 | as above, names only of the next 100 |
| search | 3 + 1 for events | at most 31 people with their groups and e-mail address, each in one query |
| whole group / event | 3–4 | ids, then the names of these people |

Example: 3,000 people in 25 groups load 3,000 ids and about 4,500 pairs of numbers (a few hundred kilobytes) and the names of
at most 500 people. Nothing is loaded per group, person or event; a test makes sure the number of queries does not grow with
the number of groups and people.

## 7. Keyboard, screen readers, phone

- The search field is a combo box with a panel of buttons. Arrow down opens the panel and moves to the first entry; arrow
  up and down move through it, arrow up on the first entry returns to the field; Enter or space chooses; Escape closes and
  returns to the field.
- Chosen people appear above the field, each with a button *Remove: name*. People in the list say whether they are chosen
  (`aria-pressed`). Added, removed and the number of hits are announced (`aria-live`).
- Every entry is at least 44 pixels high; the panel scrolls within 60 % of the screen height.
